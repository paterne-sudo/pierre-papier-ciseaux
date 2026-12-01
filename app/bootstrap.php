<?php
/**
 * Point d'entrée commun : chargé en premier par chaque page.
 * Configuration, session sécurisée, base de données et fonctions utiles.
 */
declare(strict_types=1);

define('RACINE', dirname(__DIR__));

$fichierConfig = RACINE . '/config/config.php';
if (!is_file($fichierConfig)) {
    http_response_code(500);
    exit('Configuration manquante : copie config/config.example.php en config/config.php puis remplis-le.');
}
$GLOBALS['CONFIG'] = require $fichierConfig;

function config(string $chemin, $defaut = null)
{
    $valeur = $GLOBALS['CONFIG'];
    foreach (explode('.', $chemin) as $cle) {
        if (!is_array($valeur) || !array_key_exists($cle, $valeur)) {
            return $defaut;
        }
        $valeur = $valeur[$cle];
    }
    return $valeur;
}

date_default_timezone_set('Africa/Porto-Novo');
error_reporting(E_ALL);
ini_set('display_errors', config('env') === 'dev' ? '1' : '0');

// En-têtes de sécurité de base
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: frame-ancestors 'self'");

// Session : cookie inaccessible au JavaScript, envoyé seulement en HTTPS quand le site est en HTTPS
$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_name('ppc_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require __DIR__ . '/db.php';
require __DIR__ . '/fonctions.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/vues.php';
