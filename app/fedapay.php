<?php
/**
 * Petit client de l'API FedaPay (Mobile Money : MTN MoMo, Moov Money, Celtiis Cash…).
 * Aucune dépendance : appels HTTPS avec cURL, comme le SDK officiel fedapay/fedapay-php.
 * Docs : https://docs.fedapay.com
 */
declare(strict_types=1);

const FEDAPAY_STATUTS_PAYES = ['approved', 'transferred'];

function fedapay_mode(): string
{
    $mode = (string) config('fedapay.mode', 'sandbox');
    if ($mode === 'simulation' && config('env') !== 'dev') {
        // Par sécurité, la simulation est interdite en production.
        return 'sandbox';
    }
    return $mode;
}

function fedapay_url_api(): string
{
    $base = (string) config('fedapay.api_base', ''); // réservé aux tests automatiques
    if ($base !== '') {
        return rtrim($base, '/');
    }
    return fedapay_mode() === 'live' ? 'https://api.fedapay.com/v1' : 'https://sandbox-api.fedapay.com/v1';
}

/**
 * Appel à l'API. Renvoie la réponse JSON décodée, ou lève RuntimeException.
 */
function fedapay_requete(string $methode, string $chemin, ?array $corps = null): array
{
    $cle = (string) config('fedapay.secret_key', '');
    if ($cle === '') {
        throw new RuntimeException('Clé secrète FedaPay manquante dans config/config.php.');
    }
    $ch = curl_init(fedapay_url_api() . $chemin);
    $entetes = [
        'Authorization: Bearer ' . $cle,
        'Accept: application/json',
        'X-FedaPay-Lib: PierrePapierCiseaux-PHP',
    ];
    if ($corps !== null) {
        $entetes[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($corps, JSON_UNESCAPED_UNICODE));
    }
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => strtoupper($methode),
        CURLOPT_HTTPHEADER     => $entetes,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_CONNECTTIMEOUT => 10,
    ]);
    $brut = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erreur = curl_error($ch);
    curl_close($ch);

    if ($brut === false) {
        throw new RuntimeException('FedaPay injoignable : ' . $erreur);
    }
    $json = json_decode((string) $brut, true);
    if ($code < 200 || $code >= 300 || !is_array($json)) {
        $msg = is_array($json) ? ($json['message'] ?? json_encode($json)) : substr((string) $brut, 0, 200);
        throw new RuntimeException("FedaPay a répondu $code : $msg");
    }
    return $json;
}

/** Les réponses FedaPay rangent l'objet sous « v1/transaction ». */
function fedapay_extraire_transaction(array $reponse): array
{
    $t = $reponse['v1/transaction'] ?? $reponse['transaction'] ?? $reponse;
    if (!isset($t['id'])) {
        throw new RuntimeException('Réponse FedaPay inattendue.');
    }
    return $t;
}

/**
 * Crée une transaction de paiement et renvoie [id FedaPay, url de la page de paiement].
 */
function fedapay_creer_paiement(int $montant, string $description, string $urlRetour, array $client): array
{
    $transaction = fedapay_extraire_transaction(fedapay_requete('POST', '/transactions', [
        'description'  => $description,
        'amount'       => $montant,
        'currency'     => ['iso' => 'XOF'],
        'callback_url' => $urlRetour,
        'customer'     => $client,
    ]));
    $jeton = fedapay_requete('POST', '/transactions/' . rawurlencode((string) $transaction['id']) . '/token');
    if (empty($jeton['url'])) {
        throw new RuntimeException('FedaPay n’a pas renvoyé de lien de paiement.');
    }
    return [(string) $transaction['id'], (string) $jeton['url']];
}

/** Relit une transaction directement chez FedaPay (seule source fiable du statut). */
function fedapay_lire_transaction(string $id): array
{
    return fedapay_extraire_transaction(fedapay_requete('GET', '/transactions/' . rawurlencode($id)));
}

/* ---------- Retraits (payouts) : envoi d'argent du compte FedaPay vers le Mobile Money du joueur ---------- */

const FEDAPAY_PAYOUT_ENVOYE = 'sent';
const FEDAPAY_PAYOUT_ECHEC = 'failed';

function fedapay_extraire_payout(array $reponse): array
{
    $p = $reponse['v1/payout'] ?? $reponse['payout'] ?? null;
    if ($p === null) {
        $liste = $reponse['v1/payouts'] ?? $reponse['payouts'] ?? null;
        $p = is_array($liste) && isset($liste[0]) ? $liste[0] : $reponse;
    }
    if (!isset($p['id'])) {
        throw new RuntimeException('Réponse FedaPay (retrait) inattendue.');
    }
    return $p;
}

/** Crée le retrait chez FedaPay (rien n'est encore envoyé). Renvoie l'id FedaPay. */
function fedapay_creer_retrait(int $montant, string $description, array $client): string
{
    $payout = fedapay_extraire_payout(fedapay_requete('POST', '/payouts', [
        'amount'      => $montant,
        'currency'    => ['iso' => 'XOF'],
        'description' => $description,
        'customer'    => $client, // l'opérateur (MTN, Moov…) est détecté par FedaPay à partir du numéro
    ]));
    return (string) $payout['id'];
}

/** Lance l'envoi immédiat d'un retrait déjà créé. Renvoie le statut (started, processing, sent…). */
function fedapay_demarrer_retrait(string $id): string
{
    $p = fedapay_extraire_payout(fedapay_requete('PUT', '/payouts/start', [
        'payouts' => [['id' => ctype_digit($id) ? (int) $id : $id]],
    ]));
    return (string) ($p['status'] ?? 'started');
}

function fedapay_lire_retrait(string $id): array
{
    return fedapay_extraire_payout(fedapay_requete('GET', '/payouts/' . rawurlencode($id)));
}

/**
 * Vérifie l'en-tête X-FEDAPAY-SIGNATURE d'un webhook : « t=horodatage,s=signature ».
 * La signature est un HMAC-SHA256 de « horodatage.corps » avec le secret du webhook.
 */
function fedapay_signature_valide(string $corps, string $entete, string $secret, int $tolerance = 300): bool
{
    if ($secret === '' || $entete === '') {
        return false;
    }
    $horodatage = null;
    $signatures = [];
    foreach (explode(',', $entete) as $morceau) {
        [$cle, $valeur] = array_pad(explode('=', trim($morceau), 2), 2, '');
        if ($cle === 't' && ctype_digit($valeur)) {
            $horodatage = (int) $valeur;
        } elseif ($cle === 's') {
            $signatures[] = $valeur;
        }
    }
    if ($horodatage === null || !$signatures || abs(time() - $horodatage) > $tolerance) {
        return false;
    }
    $attendue = hash_hmac('sha256', $horodatage . '.' . $corps, $secret);
    foreach ($signatures as $s) {
        if (hash_equals($attendue, $s)) {
            return true;
        }
    }
    return false;
}
