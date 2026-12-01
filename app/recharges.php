<?php
/**
 * Recharges du compte joueur par Mobile Money (via FedaPay).
 * Le solde n'est crédité qu'une seule fois, et seulement après vérification du paiement chez FedaPay.
 */
declare(strict_types=1);

require_once __DIR__ . '/fedapay.php';

function recharge_creer(int $userId, int $montant, string $tel): int
{
    $now = db_maintenant();
    db()->prepare('INSERT INTO recharges (user_id, montant, telephone, statut, creee_le, maj_le) VALUES (?, ?, ?, ?, ?, ?)')
        ->execute([$userId, $montant, $tel, 'pending', $now, $now]);
    return (int) db()->lastInsertId();
}

function recharge_trouver(int $id): ?array
{
    $req = db()->prepare('SELECT * FROM recharges WHERE id = ?');
    $req->execute([$id]);
    return $req->fetch() ?: null;
}

function recharge_par_fedapay(string $fedapayId): ?array
{
    $req = db()->prepare('SELECT * FROM recharges WHERE fedapay_id = ?');
    $req->execute([$fedapayId]);
    return $req->fetch() ?: null;
}

function recharge_lier_fedapay(int $id, string $fedapayId): void
{
    db()->prepare('UPDATE recharges SET fedapay_id = ?, maj_le = ? WHERE id = ?')
        ->execute([$fedapayId, db_maintenant(), $id]);
}

/**
 * Enregistre le statut d'une recharge et crédite le joueur si le paiement est confirmé.
 * Sans danger si appelé plusieurs fois (retour navigateur + webhook) : le crédit ne se fait qu'une fois.
 * Renvoie la recharge à jour.
 */
function recharge_appliquer_statut(int $rechargeId, string $statut, ?int $montantPaye = null): array
{
    return db_transaction(function () use ($rechargeId, $statut, $montantPaye): array {
        $req = db()->prepare('SELECT * FROM recharges WHERE id = ?' . db_verrou());
        $req->execute([$rechargeId]);
        $r = $req->fetch();
        if (!$r) {
            throw new RuntimeException('Recharge introuvable.');
        }
        if ($r['creditee_le'] !== null) {
            return $r; // déjà créditée : on ne touche plus à rien
        }
        $paye = in_array($statut, FEDAPAY_STATUTS_PAYES, true);
        if ($paye && $montantPaye !== null && $montantPaye !== (int) $r['montant']) {
            journal("Recharge #$rechargeId : montant payé $montantPaye ≠ montant attendu {$r['montant']}");
            $statut = 'error';
            $paye = false;
        }
        $now = db_maintenant();
        if ($paye) {
            db()->prepare('UPDATE recharges SET statut = ?, creditee_le = ?, maj_le = ? WHERE id = ?')
                ->execute(['approved', $now, $now, $rechargeId]);
            db()->prepare('UPDATE users SET solde = solde + ? WHERE id = ?')
                ->execute([(int) $r['montant'], (int) $r['user_id']]);
            journal("Recharge #$rechargeId créditée : {$r['montant']} F au joueur #{$r['user_id']}");
        } else {
            db()->prepare('UPDATE recharges SET statut = ?, maj_le = ? WHERE id = ?')
                ->execute([$statut, $now, $rechargeId]);
        }
        $req = db()->prepare('SELECT * FROM recharges WHERE id = ?');
        $req->execute([$rechargeId]);
        return $req->fetch();
    });
}

/** Relit le paiement chez FedaPay puis met à jour la recharge correspondante. */
function recharge_synchroniser(string $fedapayId): ?array
{
    $r = recharge_par_fedapay($fedapayId);
    if ($r === null) {
        return null;
    }
    $t = fedapay_lire_transaction($fedapayId);
    return recharge_appliquer_statut((int) $r['id'], (string) ($t['status'] ?? 'pending'), isset($t['amount']) ? (int) $t['amount'] : null);
}
