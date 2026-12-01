<?php
/**
 * Crée le compte administrateur (un seul administrateur sur la plateforme).
 * S'il existe déjà, permet de lui définir un nouveau mot de passe (mot de passe oublié).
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
    $tty = DIRECTORY_SEPARATOR === '/' && stream_isatty(STDIN);
    if ($cache && $tty) {
        system('stty -echo');
    }
    $r = trim((string) fgets(STDIN));
    if ($cache && $tty) {
        system('stty echo');
        echo PHP_EOL;
    }
    return $r;
};
$motDePasse = function () use ($demander): string {
    $mdp = $demander('Mot de passe (12 caractères minimum) : ', true);
    if ($mdp !== $demander('Répète le mot de passe : ', true)) {
        exit("Les deux mots de passe sont différents.\n");
    }
    if (strlen($mdp) < 12) {
        exit("Le mot de passe doit avoir au moins 12 caractères.\n");
    }
    return $mdp;
};

$existant = db()->query('SELECT id, identifiant FROM admins ORDER BY id LIMIT 1')->fetch();
if ($existant) {
    echo "Le compte administrateur « {$existant['identifiant']} » existe déjà. Nouveau mot de passe :" . PHP_EOL;
    $mdp = $motDePasse();
    db()->prepare('UPDATE admins SET mot_de_passe = ?, actif = 1 WHERE id = ?')->execute([password_hash($mdp, algo_mdp()), $existant['id']]);
    db()->prepare("DELETE FROM limites WHERE cle LIKE 'admin:%'")->execute();
    admin_journal((int) $existant['id'], 'mdp_reinit', 'Mot de passe redéfini en ligne de commande');
    exit('Mot de passe mis à jour. Connecte-toi sur /admin/' . PHP_EOL);
}

$identifiant = $demander('Identifiant (ex. : carmelle) : ');
$nom = $demander('Nom affiché : ');
[$id, $erreur] = admin_creer($identifiant, $nom, $motDePasse(), 'super');
if ($id === null) {
    exit($erreur . PHP_EOL);
}
admin_journal($id, 'creation_admin', 'Compte administrateur créé en ligne de commande');
echo "Administrateur créé. Connecte-toi sur /admin/" . PHP_EOL;
