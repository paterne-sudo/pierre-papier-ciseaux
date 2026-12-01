<?php
/**
 * Routeur du serveur de développement PHP (les règles .htaccess ne s'appliquent qu'avec Apache).
 * Lancer le site en local avec :
 *     php -S localhost:8000 router.php
 * Bloque les dossiers internes et les fichiers cachés, puis laisse le serveur servir le reste.
 */
declare(strict_types=1);

function chemin_interdit(string $chemin): bool
{
    $chemin = '/' . ltrim(preg_replace('#[/\\\\]+#', '/', $chemin) ?? '', '/');
    return (bool) preg_match('#^/(app|config|database|docs|storage|tests)(/|$)#i', $chemin)
        || (bool) preg_match('#(^|/)\.#', $chemin)            // .htaccess, .git, .gitignore…
        || strcasecmp($chemin, '/router.php') === 0;
}

// 1) Le chemin demandé (sans parse_url, qui lirait « //app/… » comme un nom de domaine)
$uri = explode('?', (string) ($_SERVER['REQUEST_URI'] ?? '/'), 2)[0];
$interdit = chemin_interdit(rawurldecode($uri));

// 2) Le fichier réellement visé sur le disque
$fichier = realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? ''));
if ($fichier !== false && str_starts_with($fichier, __DIR__ . DIRECTORY_SEPARATOR)) {
    $interdit = $interdit || chemin_interdit(substr($fichier, strlen(__DIR__)));
}

if ($interdit) {
    http_response_code(403);
    header('Content-Type: text/plain; charset=utf-8');
    exit('Accès interdit.');
}

return false; // fichier public : le serveur intégré le sert normalement
