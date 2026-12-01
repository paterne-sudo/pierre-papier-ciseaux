<?php
/**
 * Crée un compte administrateur (le premier est « super » : il peut créer les autres).
 *     php database/creer-admin.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('À lancer en ligne de commande.');
}
require dirname(__DIR__) . '/app/bootstrap.php';
require RACINE . '/app/admin.php';

$demander = function (string $question, bool $cache = false): string {
    echo $question;
    if ($cache && DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        system('stty -echo');
    }
    $r = trim((string) fgets(STDIN));
    if ($cache && DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN)) {
        system('stty echo');
        echo PHP_EOL;
    }
    return $r;
};

$premier = stat_sql('SELECT COUNT(*) FROM admins') === 0;
$identifiant = $demander('Identifiant (ex. : carmelle) : ');
$nom = $demander('Nom affiché : ');
$mdp = $demander('Mot de passe (12 caractères minimum) : ', true);
if ($mdp !== $demander('Répète le mot de passe : ', true)) {
    exit("Les deux mots de passe sont différents.\n");
}
$role = $premier ? 'super' : (strtolower($demander('Super administrateur ? (o/N) : ')) === 'o' ? 'super' : 'agent');
[$id, $erreur] = admin_creer($identifiant, $nom, $mdp, $role);
if ($id === null) {
    exit($erreur . PHP_EOL);
}
admin_journal($id, 'creation_admin', 'Créé en ligne de commande (' . $role . ')');
echo "Administrateur #$id créé ($role). Connecte-toi sur /admin/" . PHP_EOL;
