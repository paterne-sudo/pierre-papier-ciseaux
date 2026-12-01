<?php
/**
 * API : joue une partie.
 * Entrée (POST JSON) : {"choix": "pierre|papier|ciseaux", "mise": 100}  + en-tête X-CSRF-Token
 * Sortie : {"ok": true, "choix", "robot", "resultat": "gagne|egalite|perdu", "variation", "solde"}
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/bootstrap.php';
require RACINE . '/app/jeu.php';

if (!est_post()) {
    json_reponse(['ok' => false, 'erreur' => 'Méthode non autorisée.'], 405);
}
$u = utilisateur();
if ($u === null) {
    json_reponse(['ok' => false, 'erreur' => 'Connecte-toi pour jouer.'], 401);
}
// La requête doit venir du site lui-même (en plus du jeton CSRF)
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
if (!in_array($site, ['same-origin', 'none'], true)) {
    json_reponse(['ok' => false, 'erreur' => 'Requête refusée.'], 403);
}
if (!str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'application/json')) {
    json_reponse(['ok' => false, 'erreur' => 'Requête refusée.'], 415);
}
if (!csrf_valide($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null)) {
    json_reponse(['ok' => false, 'erreur' => 'Session expirée. Recharge la page.'], 403);
}

// Anti-robot : un délai minimum entre deux parties
$delai = (float) config('jeu.delai_parties', 1.0);
$derniere = (float) ($_SESSION['derniere_partie'] ?? 0);
if (microtime(true) - $derniere < $delai) {
    json_reponse(['ok' => false, 'erreur' => 'Doucement ! Attends une seconde.'], 429);
}

$brut = (string) file_get_contents('php://input', false, null, 0, 1024); // corps limité à 1 Ko
$entree = json_decode($brut, true);
$choix = is_array($entree) ? (string) ($entree['choix'] ?? '') : '';
$mise = is_array($entree) && is_numeric($entree['mise'] ?? null) ? (int) $entree['mise'] : 0;

try {
    $_SESSION['derniere_partie'] = microtime(true);
    $partie = jouer_partie((int) $u['id'], $choix, $mise);
    json_reponse(['ok' => true] + $partie);
} catch (InvalidArgumentException $e) {
    json_reponse(['ok' => false, 'erreur' => $e->getMessage()], 422);
} catch (Throwable $e) {
    journal('Erreur partie joueur #' . $u['id'] . ' : ' . $e->getMessage());
    json_reponse(['ok' => false, 'erreur' => 'Erreur du serveur. Réessaie.'], 500);
}
