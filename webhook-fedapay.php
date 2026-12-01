<?php
/**
 * Webhook FedaPay : FedaPay prévient le serveur quand un paiement (recharge) ou un retrait change de statut,
 * même si le joueur ferme son navigateur avant de revenir sur le site.
 * À déclarer dans le tableau de bord FedaPay > Webhooks : https://TON-SITE/webhook-fedapay.php
 */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/recharges.php';

if (!est_post()) {
    http_response_code(405);
    exit;
}

$corps = (string) file_get_contents('php://input');
$signature = (string) ($_SERVER['HTTP_X_FEDAPAY_SIGNATURE'] ?? '');
$secret = (string) config('fedapay.webhook_secret', '');

if ($secret === '' || !fedapay_signature_valide($corps, $signature, $secret)) {
    journal('Webhook FedaPay refusé : signature absente ou invalide.');
    http_response_code(400);
    exit;
}

$evenement = json_decode($corps, true);
$entite = is_array($evenement) ? ($evenement['entity'] ?? []) : [];
$fedapayId = (string) ($entite['id'] ?? $evenement['object_id'] ?? '');

$nomEvenement = (string) ($evenement['name'] ?? $evenement['type'] ?? '');
if ($fedapayId !== '') {
    try {
        // On relit toujours l'opération chez FedaPay avant de créditer ou de rembourser.
        if (str_starts_with($nomEvenement, 'payout')) {
            require_once RACINE . '/app/retraits.php';
            $r = retrait_par_fedapay($fedapayId);
            if ($r !== null) {
                retrait_synchroniser($r);
            } elseif (($f = admin_retrait_par_fedapay($fedapayId)) !== null) {
                admin_retrait_synchroniser($f); // retrait de l'administratrice
            }
        } elseif (str_starts_with($nomEvenement, 'transaction')) {
            if (recharge_synchroniser($fedapayId) === null) {
                admin_depot_synchroniser($fedapayId); // dépôt de l'administratrice dans la caisse
            }
        }
    } catch (Throwable $e) {
        journal('Webhook FedaPay ' . $nomEvenement . ' ' . $fedapayId . ' : ' . $e->getMessage());
        http_response_code(500); // FedaPay réessaiera plus tard
        exit;
    }
}
http_response_code(200);
echo 'ok';
