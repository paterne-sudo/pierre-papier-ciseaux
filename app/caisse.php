<?php
/**
 * Caisse de la plateforme (fonds de roulement) et gains de l'administratrice.
 *
 * - Caisse = argent apporté − argent retiré par l'admin + résultat du jeu − cashback/bonus/corrections.
 *   Quand un joueur perd (ou fait égalité), sa mise va dans la caisse ; quand il gagne, son gain est pris dans la caisse.
 *   C'est exactement l'argent présent sur FedaPay qui n'appartient pas aux joueurs (hors frais FedaPay).
 * - Mes gains = résultat du jeu − cashback/bonus/corrections, depuis le début.
 * - Caisse = apports − retraits + mes gains.
 */
declare(strict_types=1);

require_once __DIR__ . '/fedapay.php';

function caisse_somme(string $sql, array $params = []): int
{
    $req = db()->prepare($sql);
    $req->execute($params);
    return (int) $req->fetchColumn();
}

/** Résultat du jeu pour la plateforme : mises perdues + demi-mises des égalités − gains des joueurs. */
function caisse_resultat_jeu(): int
{
    return caisse_somme('SELECT COALESCE(-SUM(variation), 0) FROM parties');
}

/** Mes gains depuis le début : jeu − tout ce qui a été crédité (ou + débité) aux joueurs par l'admin. */
function mes_gains(): int
{
    return caisse_resultat_jeu() - caisse_somme('SELECT COALESCE(SUM(montant), 0) FROM mouvements');
}

/** Apports − retraits de l'admin (un retrait en cours compte déjà, un retrait échoué ne compte pas). */
function caisse_apports_net(): int
{
    return caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM fonds WHERE statut <> 'failed'");
}

/** Argent disponible dans la caisse. */
function caisse_solde(): int
{
    return caisse_apports_net() + mes_gains();
}

/** Détail pour le tableau de bord et la page « Ma caisse ». */
function caisse_detail(): array
{
    $d = [
        'caisse'        => caisse_solde(),
        'gains'         => mes_gains(),
        'apports'       => caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM fonds WHERE montant > 0"),
        'retire'        => caisse_somme("SELECT COALESCE(-SUM(montant), 0) FROM fonds WHERE montant < 0 AND statut IN ('ok', 'sent')"),
        'en_cours'      => caisse_somme("SELECT COALESCE(-SUM(montant), 0) FROM fonds WHERE montant < 0 AND statut NOT IN ('ok', 'sent', 'failed')"),
        'nb_en_cours'   => caisse_somme("SELECT COUNT(*) FROM fonds WHERE montant < 0 AND statut NOT IN ('ok', 'sent', 'failed')"),
        'defaites'      => caisse_somme("SELECT COALESCE(SUM(mise), 0) FROM parties WHERE resultat = 'perdu'"),
        'egalites'      => caisse_somme("SELECT COALESCE(-SUM(variation), 0) FROM parties WHERE resultat = 'egalite'"),
        'victoires'     => caisse_somme("SELECT COALESCE(SUM(variation), 0) FROM parties WHERE resultat = 'gagne'"),
        'offert'        => caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type IN ('cashback', 'bonus')"),
        'ajustements'   => caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type NOT IN ('cashback', 'bonus')"),
    ];
    // Gains pas encore retirés (les retraits sont pris d'abord sur les gains, puis sur le capital apporté)
    $d['gains_a_retirer'] = max(0, min($d['caisse'], $d['gains'] - $d['retire'] - $d['en_cours']));
    $d['capital'] = $d['caisse'] - $d['gains_a_retirer'];
    return $d;
}

/* ---------- Retraits de l'administratrice vers son Mobile Money ---------- */

function admin_retrait_trouver(int $id): ?array
{
    $req = db()->prepare('SELECT * FROM fonds WHERE id = ? AND montant < 0');
    $req->execute([$id]);
    return $req->fetch() ?: null;
}

function admin_retrait_par_fedapay(string $fedapayId): ?array
{
    $req = db()->prepare('SELECT * FROM fonds WHERE fedapay_id = ?');
    $req->execute([$fedapayId]);
    return $req->fetch() ?: null;
}

function admin_retrait_termine(array $f): bool
{
    return in_array($f['statut'], ['ok', FEDAPAY_PAYOUT_ENVOYE, FEDAPAY_PAYOUT_ECHEC], true);
}

/**
 * Met à jour le statut d'un retrait de l'admin. « failed » remet automatiquement l'argent dans la caisse
 * (la ligne ne compte plus). Sans danger si appelé plusieurs fois (page « Ma caisse » + webhook).
 */
function admin_retrait_statut(int $id, string $statut, ?string $fedapayId = null): array
{
    return db_transaction(function () use ($id, $statut, $fedapayId): array {
        $req = db()->prepare('SELECT * FROM fonds WHERE id = ?' . db_verrou());
        $req->execute([$id]);
        $f = $req->fetch();
        if (!$f || (int) $f['montant'] >= 0) {
            throw new RuntimeException('Retrait introuvable.');
        }
        if (admin_retrait_termine($f)) {
            return $f;
        }
        if ($fedapayId !== null && $f['fedapay_id'] === null) {
            db()->prepare('UPDATE fonds SET fedapay_id = ? WHERE id = ?')->execute([$fedapayId, $id]);
        }
        db()->prepare('UPDATE fonds SET statut = ?, maj_le = ? WHERE id = ?')->execute([$statut, db_maintenant(), $id]);
        if ($statut === FEDAPAY_PAYOUT_ECHEC || $statut === FEDAPAY_PAYOUT_ENVOYE) {
            journal('Retrait admin #' . $id . ($statut === FEDAPAY_PAYOUT_ENVOYE ? ' envoyé : ' : ' échoué, remis dans la caisse : ') . -$f['montant'] . ' F');
        }
        $req = db()->prepare('SELECT * FROM fonds WHERE id = ?');
        $req->execute([$id]);
        return $req->fetch();
    });
}

/** Relit le retrait chez FedaPay. Jamais démarré après 15 min → échoué (l'argent revient dans la caisse). */
function admin_retrait_synchroniser(array $f): array
{
    if (admin_retrait_termine($f) || fedapay_mode() === 'simulation') {
        return $f;
    }
    $vieux = strtotime((string) $f['cree_le']) < time() - 900;
    if ($f['fedapay_id'] === null) {
        return $vieux ? admin_retrait_statut((int) $f['id'], FEDAPAY_PAYOUT_ECHEC) : $f;
    }
    $p = fedapay_lire_retrait((string) $f['fedapay_id']);
    $statut = (string) ($p['status'] ?? $f['statut']);
    if ($statut === 'pending' && $vieux) {
        $statut = FEDAPAY_PAYOUT_ECHEC;
    }
    return admin_retrait_statut((int) $f['id'], $statut);
}
