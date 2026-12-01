<?php
/**
 * Temps réel avec Pusher Channels (https://pusher.com, offre gratuite « Sandbox »).
 *
 * Quand l'admin envoie une notification ou qu'un message arrive au support, le serveur prévient tout de suite
 * le navigateur concerné, qui fait sonner la sonnerie à l'instant. Sans Pusher configuré, le navigateur vérifie
 * simplement toutes les 10 s (voir assets/js/notif.js).
 *
 * Canaux privés (le serveur doit signer chaque abonnement, voir temps_reel_signer()) :
 *   private-joueurs        tous les joueurs connectés (notification à tous)
 *   private-joueur-{id}    un joueur (notification individuelle, réponse du support)
 *   private-admin          l'administratrice (message d'un joueur au support)
 * Les messages envoyés ne contiennent rien de privé : seulement « il y a du nouveau ».
 */
declare(strict_types=1);

function temps_reel_config(): ?array
{
    $c = (array) config('temps_reel', []);
    foreach (['app_id', 'cle', 'secret', 'cluster'] as $k) {
        if (trim((string) ($c[$k] ?? '')) === '') {
            return null;
        }
    }
    if (!preg_match('/^[a-z0-9-]+$/', (string) $c['cluster'])) {
        return null;
    }
    return $c;
}

function temps_reel_actif(): bool
{
    return temps_reel_config() !== null;
}

/**
 * Envoie un évènement à un ou plusieurs canaux. Ne bloque jamais l'action en cours :
 * en cas d'échec, l'erreur est notée dans le journal et la vérification régulière prend le relais.
 */
function temps_reel_envoyer(array $canaux, string $evenement, array $donnees = []): bool
{
    $c = temps_reel_config();
    if ($c === null || $canaux === []) {
        return false;
    }
    $corps = json_encode([
        'name'     => $evenement,
        'channels' => array_values($canaux),
        'data'     => json_encode($donnees ?: new stdClass()),
    ], JSON_UNESCAPED_SLASHES);
    $chemin = '/apps/' . rawurlencode((string) $c['app_id']) . '/events';
    $params = [
        'auth_key'       => (string) $c['cle'],
        'auth_timestamp' => (string) time(),
        'auth_version'   => '1.0',
        'body_md5'       => md5($corps),
    ];
    ksort($params);
    $requete = http_build_query($params, '', '&', PHP_QUERY_RFC3986);
    $params['auth_signature'] = hash_hmac('sha256', "POST\n$chemin\n$requete", (string) $c['secret']);
    $url = (string) ($c['api_base'] ?? '') !== ''
        ? rtrim((string) $c['api_base'], '/') // réservé aux tests automatiques
        : 'https://api-' . $c['cluster'] . '.pusher.com';
    $url .= $chemin . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $corps,
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 2,
        CURLOPT_TIMEOUT        => 3,
    ]);
    $reponse = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $erreur = curl_error($ch);
    curl_close($ch);
    if ($reponse === false || $code !== 200) {
        journal('Temps réel (Pusher) : envoi refusé ' . ($erreur ?: 'HTTP ' . $code . ' ' . mb_substr((string) $reponse, 0, 200)));
        return false;
    }
    return true;
}

/** Signature d'abonnement à un canal privé : « clé:hmac(socket_id:canal) ». */
function temps_reel_signer(string $socketId, string $canal): ?string
{
    $c = temps_reel_config();
    if ($c === null || !preg_match('/^\d+\.\d+$/', $socketId)) {
        return null;
    }
    return $c['cle'] . ':' . hash_hmac('sha256', $socketId . ':' . $canal, (string) $c['secret']);
}

/**
 * Réponse de la route d'autorisation (appelée par pusher-js). $canauxPermis : canaux auxquels
 * la personne connectée a droit. Tout autre canal est refusé.
 */
function temps_reel_repondre_autorisation(array $canauxPermis): never
{
    $site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
    if (!est_post() || !in_array($site, ['same-origin', 'none'], true)) {
        json_reponse(['ok' => false], 403);
    }
    $socketId = (string) ($_POST['socket_id'] ?? '');
    $canal = (string) ($_POST['channel_name'] ?? '');
    if (!in_array($canal, $canauxPermis, true)) {
        json_reponse(['ok' => false], 403);
    }
    $signature = temps_reel_signer($socketId, $canal);
    if ($signature === null) {
        json_reponse(['ok' => false], 400);
    }
    json_reponse(['auth' => $signature]);
}

/** Bloc lu par assets/js/notif.js : clé publique, cluster et canaux à écouter (rien de secret). */
function temps_reel_balise(array $canaux, string $urlAutorisation): string
{
    $c = temps_reel_config();
    if ($c === null) {
        return '';
    }
    return '<div id="ppc-temps-reel" hidden data-cle="' . e((string) $c['cle']) . '" data-cluster="' . e((string) $c['cluster'])
        . '" data-auth="' . e($urlAutorisation) . '" data-canaux="' . e(implode(',', $canaux)) . '"></div>' . "\n";
}
