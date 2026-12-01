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

/**
 * Condition SQL des lignes de `fonds` qui comptent : un apport compte seulement une fois payé
 * (« ok » ou « approved ») ; un retrait compte dès qu'il est demandé, sauf s'il a échoué.
 */
const FONDS_COMPTE = "((montant > 0 AND statut IN ('ok', 'approved')) OR (montant < 0 AND statut <> 'failed'))";

/** Apports − retraits de l'admin. */
function caisse_apports_net(): int
{
    return caisse_somme('SELECT COALESCE(SUM(montant), 0) FROM fonds WHERE ' . FONDS_COMPTE);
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
        'apports'       => caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM fonds WHERE montant > 0 AND statut IN ('ok', 'approved')"),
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
    $req = db()->prepare('SELECT * FROM fonds WHERE fedapay_id = ? AND montant < 0');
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

/* ---------- Dépôts dans la caisse par Mobile Money (paiement FedaPay, comme une recharge joueur) ---------- */

function admin_depot_creer(int $adminId, int $montant, string $tel): int
{
    $min = (int) config('admin.depot_min', 100);
    $max = (int) config('admin.depot_max', 2000000);
    if ($montant < $min) {
        throw new InvalidArgumentException('Dépôt minimum : ' . f_cfa($min) . '.');
    }
    if ($montant > $max) {
        throw new InvalidArgumentException('Dépôt maximum : ' . f_cfa($max) . ' par paiement.');
    }
    $now = db_maintenant();
    db()->prepare("INSERT INTO fonds (admin_id, montant, motif, statut, telephone, cree_le, maj_le) VALUES (?, ?, ?, 'pending', ?, ?, ?)")
        ->execute([$adminId, $montant, 'Dépôt Mobile Money depuis ' . tel_affichage($tel), $tel, $now, $now]);
    return (int) db()->lastInsertId();
}

function admin_depot_trouver(int $id): ?array
{
    $req = db()->prepare('SELECT * FROM fonds WHERE id = ? AND montant > 0');
    $req->execute([$id]);
    return $req->fetch() ?: null;
}

function admin_depot_par_fedapay(string $fedapayId): ?array
{
    $req = db()->prepare('SELECT * FROM fonds WHERE fedapay_id = ? AND montant > 0');
    $req->execute([$fedapayId]);
    return $req->fetch() ?: null;
}

function admin_depot_lier(int $id, string $fedapayId): void
{
    db()->prepare('UPDATE fonds SET fedapay_id = ?, maj_le = ? WHERE id = ?')->execute([$fedapayId, db_maintenant(), $id]);
}

/**
 * Enregistre le statut du paiement. La caisse n'est créditée qu'une fois, et seulement si FedaPay
 * confirme le paiement du bon montant. Sans danger si appelé plusieurs fois (retour + webhook).
 */
function admin_depot_statut(int $id, string $statut, ?int $montantPaye = null): array
{
    return db_transaction(function () use ($id, $statut, $montantPaye): array {
        $req = db()->prepare('SELECT * FROM fonds WHERE id = ?' . db_verrou());
        $req->execute([$id]);
        $f = $req->fetch();
        if (!$f || (int) $f['montant'] <= 0) {
            throw new RuntimeException('Dépôt introuvable.');
        }
        if (in_array($f['statut'], ['ok', 'approved'], true)) {
            return $f; // déjà dans la caisse
        }
        $paye = in_array($statut, FEDAPAY_STATUTS_PAYES, true);
        if ($paye && $montantPaye !== null && $montantPaye !== (int) $f['montant']) {
            journal("Dépôt caisse #$id : montant payé $montantPaye ≠ montant attendu {$f['montant']}");
            $statut = 'error';
            $paye = false;
        }
        db()->prepare('UPDATE fonds SET statut = ?, maj_le = ? WHERE id = ?')->execute([$paye ? 'approved' : $statut, db_maintenant(), $id]);
        if ($paye) {
            journal("Dépôt caisse #$id payé : {$f['montant']} F ajoutés à la caisse");
        }
        $req = db()->prepare('SELECT * FROM fonds WHERE id = ?');
        $req->execute([$id]);
        return $req->fetch();
    });
}

/** Relit le paiement chez FedaPay puis met à jour le dépôt. */
function admin_depot_synchroniser(string $fedapayId): ?array
{
    $f = admin_depot_par_fedapay($fedapayId);
    if ($f === null) {
        return null;
    }
    $t = fedapay_lire_transaction($fedapayId);
    return admin_depot_statut((int) $f['id'], (string) ($t['status'] ?? 'pending'), isset($t['amount']) ? (int) $t['amount'] : null);
}

/**
 * Tous les chiffres de l'argent de la plateforme (tableau de bord, mis à jour toutes les 3 s).
 * Argent total sur la plateforme = recharges des joueurs + mes dépôts − retraits des joueurs − mes retraits
 *                                = soldes des joueurs (leur argent) + caisse (mon argent).
 */
function plateforme_chiffres(): array
{
    $d = caisse_detail();
    $d['recharges'] = caisse_somme('SELECT COALESCE(SUM(montant), 0) FROM recharges WHERE creditee_le IS NOT NULL');
    $d['retraits_joueurs'] = caisse_somme("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE statut <> 'failed'");
    $d['mes_retraits'] = $d['retire'] + $d['en_cours'];
    $d['soldes'] = caisse_somme('SELECT COALESCE(SUM(solde), 0) FROM users');
    $d['total'] = $d['recharges'] + $d['apports'] - $d['retraits_joueurs'] - $d['mes_retraits'];
    // Montants affichés en négatif dans les tableaux
    foreach (['retraits_joueurs', 'mes_retraits', 'victoires', 'offert', 'ajustements'] as $k) {
        $d[$k . '_moins'] = -$d[$k];
    }
    return $d;
}
