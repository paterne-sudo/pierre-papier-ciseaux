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
ini_set('log_errors', '1');

require __DIR__ . '/db.php';
require __DIR__ . '/fonctions.php';
require __DIR__ . '/securite.php';
require __DIR__ . '/temps_reel.php';

// Erreur inattendue : rien de technique n'est montré au joueur en production, tout va dans le journal.
set_exception_handler(function (Throwable $e): void {
    journal('ERREUR ' . get_class($e) . ' : ' . $e->getMessage() . ' (' . $e->getFile() . ':' . $e->getLine() . ')');
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
    }
    echo config('env') === 'dev' ? (string) $e : 'Une erreur est survenue. Réessaie dans un instant.';
});

forcer_https();
entetes_securite();

/* ---------- Session ---------- */
ini_set('session.use_strict_mode', '1');     // refuse les identifiants de session inventés
ini_set('session.use_only_cookies', '1');    // jamais d'identifiant dans l'adresse
ini_set('session.use_trans_sid', '0');
ini_set('session.sid_length', '48');
ini_set('session.sid_bits_per_character', '6');
$https = en_https();
session_name($https ? '__Host-ppc' : 'ppc_session'); // __Host- : cookie lié au domaine exact, HTTPS seulement
session_set_cookie_params([
    'lifetime' => 0,
    'path'     => '/',
    'secure'   => $https,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Expiration : après 30 min d'inactivité ou 12 h au total, il faut se reconnecter.
$maintenant = time();
if (!empty($_SESSION['uid'])) {
    $inactivite = (int) config('securite.session_inactivite', 1800);
    $maxi = (int) config('securite.session_duree_max', 43200);
    if ($maintenant - (int) ($_SESSION['vu_le'] ?? $maintenant) > $inactivite
        || $maintenant - (int) ($_SESSION['connecte_le'] ?? $maintenant) > $maxi) {
        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['session_expiree'] = true;
    } elseif ($maintenant - (int) ($_SESSION['regenere_le'] ?? $maintenant) > 900) {
        session_regenerate_id(true);                // nouvel identifiant toutes les 15 min
        $_SESSION['regenere_le'] = $maintenant;
    }
}
// Les vérifications automatiques (cloche des notifications) ne comptent pas comme une activité :
// sinon un onglet resté ouvert garderait la session ouverte indéfiniment.
if (!defined('SANS_ACTIVITE') || !isset($_SESSION['vu_le'])) {
    $_SESSION['vu_le'] = $maintenant;
}

require __DIR__ . '/auth.php';
require __DIR__ . '/vues.php';
require __DIR__ . '/messages.php';
require __DIR__ . '/caisse.php';

limites_menage();
