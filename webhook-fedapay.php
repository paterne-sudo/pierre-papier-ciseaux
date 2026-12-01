<?php
/**
 * Webhook FedaPay : FedaPay prévient le serveur quand un paiement change de statut,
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

if ($fedapayId !== '' && str_starts_with((string) ($evenement['name'] ?? $evenement['type'] ?? 'transaction'), 'transaction')) {
    try {
        // On relit toujours le paiement chez FedaPay avant de créditer.
        recharge_synchroniser($fedapayId);
    } catch (Throwable $e) {
        journal('Webhook FedaPay ' . $fedapayId . ' : ' . $e->getMessage());
        http_response_code(500); // FedaPay réessaiera plus tard
        exit;
    }
}
http_response_code(200);
echo 'ok';
