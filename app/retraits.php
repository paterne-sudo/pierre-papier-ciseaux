<?php
/**
 * Retraits des gains vers Mobile Money (via FedaPay).
 *
 * 1. À la demande, le solde est DÉBITÉ tout de suite (le joueur ne peut pas rejouer cet argent pendant l'envoi).
 * 2. FedaPay envoie l'argent sur le numéro du joueur.
 * 3. Si l'envoi échoue, le montant est REMBOURSÉ sur le solde, une seule fois.
 */
declare(strict_types=1);

require_once __DIR__ . '/fedapay.php';

/** Total déjà retiré (ou en cours) par le joueur sur les dernières 24 h. */
function retraits_dernieres_24h(int $userId): int
{
    $req = db()->prepare("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE user_id = ? AND creee_le >= ? AND statut <> 'failed'");
    $req->execute([$userId, date('Y-m-d H:i:s', time() - 86400)]);
    return (int) $req->fetchColumn();
}

/**
 * Montant qu'il reste à miser avant de pouvoir retirer (0 = retrait possible).
 * Règle : total misé ≥ retrait_mise_requise × total rechargé.
 */
function mise_restante_avant_retrait(int $userId): int
{
    $ratio = (float) config('jeu.retrait_mise_requise', 1.0);
    if ($ratio <= 0) {
        return 0;
    }
    // Recharges + cashback/bonus offerts : tout doit être joué au moins une fois avant de pouvoir être retiré
    $r = db()->prepare("SELECT COALESCE(SUM(montant), 0) FROM recharges WHERE user_id = ? AND creditee_le IS NOT NULL");
    $r->execute([$userId]);
    $o = db()->prepare("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE user_id = ? AND montant > 0 AND type IN ('cashback', 'bonus')");
    $o->execute([$userId]);
    $m = db()->prepare('SELECT COALESCE(SUM(mise), 0) FROM parties WHERE user_id = ?');
    $m->execute([$userId]);
    return max(0, (int) ceil(((int) $r->fetchColumn() + (int) $o->fetchColumn()) * $ratio) - (int) $m->fetchColumn());
}

/**
 * Enregistre la demande et débite le solde. Renvoie l'id du retrait.
 * Lève InvalidArgumentException si la demande n'est pas valable.
 */
function retrait_demander(int $userId, int $montant, string $tel): int
{
    $min = (int) config('jeu.retrait_min', 500);
    $max = (int) config('jeu.retrait_max', 200000);
    $maxJour = (int) config('jeu.retrait_max_jour', 500000);
    if ($montant < $min) {
        throw new InvalidArgumentException('Retrait minimum : ' . f_cfa($min) . '.');
    }
    if ($montant > $max) {
        throw new InvalidArgumentException('Retrait maximum : ' . f_cfa($max) . ' par opération.');
    }

    return db_transaction(function () use ($userId, $montant, $tel, $maxJour): int {
        $req = db()->prepare('SELECT solde FROM users WHERE id = ?' . db_verrou());
        $req->execute([$userId]);
        $solde = (int) $req->fetchColumn();
        if ($montant > $solde) {
            throw new InvalidArgumentException('Ton solde (' . f_cfa($solde) . ') est insuffisant.');
        }
        $reste = mise_restante_avant_retrait($userId);
        if ($reste > 0) {
            throw new InvalidArgumentException('Avant de retirer, mise encore ' . f_cfa($reste) . ' (tes recharges doivent être jouées au moins une fois).');
        }
        $deja = retraits_dernieres_24h($userId);
        if ($deja + $montant > $maxJour) {
            throw new InvalidArgumentException('Limite de ' . f_cfa($maxJour) . ' de retraits par 24 h atteinte (reste ' . f_cfa(max(0, $maxJour - $deja)) . ').');
        }
        $now = db_maintenant();
        db()->prepare('UPDATE users SET solde = solde - ? WHERE id = ?')->execute([$montant, $userId]);
        db()->prepare('INSERT INTO retraits (user_id, montant, telephone, statut, creee_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $montant, $tel, 'pending', $now, $now]);
        return (int) db()->lastInsertId();
    });
}

function retrait_trouver(int $id): ?array
{
    $req = db()->prepare('SELECT * FROM retraits WHERE id = ?');
    $req->execute([$id]);
    return $req->fetch() ?: null;
}

function retrait_par_fedapay(string $fedapayId): ?array
{
    $req = db()->prepare('SELECT * FROM retraits WHERE fedapay_id = ?');
    $req->execute([$fedapayId]);
    return $req->fetch() ?: null;
}

function retrait_est_termine(array $r): bool
{
    return $r['statut'] === FEDAPAY_PAYOUT_ENVOYE || $r['rembourse_le'] !== null;
}

/**
 * Met à jour le statut d'un retrait. En cas d'échec, rembourse le joueur (une seule fois).
 * Sans danger si appelé plusieurs fois (page de suivi + webhook).
 */
function retrait_appliquer_statut(int $retraitId, string $statut, ?string $fedapayId = null): array
{
    return db_transaction(function () use ($retraitId, $statut, $fedapayId): array {
        $req = db()->prepare('SELECT * FROM retraits WHERE id = ?' . db_verrou());
        $req->execute([$retraitId]);
        $r = $req->fetch();
        if (!$r) {
            throw new RuntimeException('Retrait introuvable.');
        }
        if (retrait_est_termine($r)) {
            return $r; // déjà envoyé ou déjà remboursé : on ne touche plus à rien
        }
        $now = db_maintenant();
        if ($fedapayId !== null && $r['fedapay_id'] === null) {
            db()->prepare('UPDATE retraits SET fedapay_id = ? WHERE id = ?')->execute([$fedapayId, $retraitId]);
        }
        if ($statut === FEDAPAY_PAYOUT_ECHEC) {
            db()->prepare('UPDATE retraits SET statut = ?, rembourse_le = ?, maj_le = ? WHERE id = ?')
                ->execute([FEDAPAY_PAYOUT_ECHEC, $now, $now, $retraitId]);
            db()->prepare('UPDATE users SET solde = solde + ? WHERE id = ?')
                ->execute([(int) $r['montant'], (int) $r['user_id']]);
            journal("Retrait #$retraitId échoué : {$r['montant']} F remboursés au joueur #{$r['user_id']}");
        } else {
            db()->prepare('UPDATE retraits SET statut = ?, maj_le = ? WHERE id = ?')->execute([$statut, $now, $retraitId]);
            if ($statut === FEDAPAY_PAYOUT_ENVOYE) {
                journal("Retrait #$retraitId envoyé : {$r['montant']} F au joueur #{$r['user_id']}");
            }
        }
        $req = db()->prepare('SELECT * FROM retraits WHERE id = ?');
        $req->execute([$retraitId]);
        return $req->fetch();
    });
}

/**
 * Envoie le retrait chez FedaPay (ou le simule en dev).
 * On ne rembourse que si l'on est SÛR que l'argent n'est pas parti ; dans le doute, le statut reste
 * « processing » et la page de suivi ou le webhook trancheront (évite de payer deux fois).
 */
function retrait_envoyer(int $retraitId, array $joueur): array
{
    $r = retrait_trouver($retraitId);
    if (fedapay_mode() === 'simulation') {
        return retrait_appliquer_statut($retraitId, FEDAPAY_PAYOUT_ENVOYE, 'simulation-' . $retraitId);
    }
    // 1. Création : si elle échoue, rien n'existe chez FedaPay → remboursement
    try {
        $fedapayId = fedapay_creer_retrait(
            (int) $r['montant'],
            'Retrait Pierre Papier Ciseaux #' . $retraitId,
            [
                'firstname'    => $joueur['nom'],
                'lastname'     => 'Joueur #' . $joueur['id'],
                'phone_number' => ['number' => '+229' . $r['telephone'], 'country' => 'bj'],
            ]
        );
    } catch (Throwable $e) {
        journal("Retrait #$retraitId (création) : " . $e->getMessage());
        return retrait_appliquer_statut($retraitId, FEDAPAY_PAYOUT_ECHEC);
    }
    retrait_appliquer_statut($retraitId, 'pending', $fedapayId);

    // 2. Démarrage de l'envoi
    try {
        return retrait_appliquer_statut($retraitId, fedapay_demarrer_retrait($fedapayId));
    } catch (Throwable $e) {
        journal("Retrait #$retraitId (envoi) : " . $e->getMessage());
        try {
            $p = fedapay_lire_retrait($fedapayId);
            if (($p['status'] ?? '') === 'pending') {
                return retrait_appliquer_statut($retraitId, FEDAPAY_PAYOUT_ECHEC); // jamais parti → remboursement
            }
            return retrait_appliquer_statut($retraitId, (string) ($p['status'] ?? 'processing'));
        } catch (Throwable $e2) {
            return retrait_appliquer_statut($retraitId, 'processing'); // statut inconnu : on vérifiera plus tard
        }
    }
}

/**
 * Relit le retrait chez FedaPay et met à jour son statut.
 * Un retrait resté « pending » (jamais démarré) plus de 15 minutes est annulé et remboursé.
 */
function retrait_synchroniser(array $r): array
{
    if (retrait_est_termine($r) || fedapay_mode() === 'simulation') {
        return $r;
    }
    if ($r['fedapay_id'] === null) {
        // Jamais créé chez FedaPay (serveur interrompu entre le débit et l'envoi) : remboursé après 15 min
        return strtotime((string) $r['creee_le']) < time() - 900
            ? retrait_appliquer_statut((int) $r['id'], FEDAPAY_PAYOUT_ECHEC)
            : $r;
    }
    $p = fedapay_lire_retrait((string) $r['fedapay_id']);
    $statut = (string) ($p['status'] ?? $r['statut']);
    if ($statut === 'pending' && strtotime((string) $r['creee_le']) < time() - 900) {
        $statut = FEDAPAY_PAYOUT_ECHEC;
    }
    return retrait_appliquer_statut((int) $r['id'], $statut);
}
