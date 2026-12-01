<?php
/** Connexion à l'espace d'administration. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

if (!admin_ip_autorisee()) {
    http_response_code(404);
    exit('Page introuvable.');
}
header('X-Robots-Tag: noindex, nofollow');
if (admin_courant()) {
    rediriger('index.php');
}
$erreur = '';
$identifiant = '';
if (est_post()) {
    csrf_exiger();
    $identifiant = (string) ($_POST['identifiant'] ?? '');
    [$id, $erreur] = admin_connecter($identifiant, (string) ($_POST['mot_de_passe'] ?? ''));
    if ($id !== null) {
        rediriger('index.php');
    }
}
admin_debut('Connexion administrateur', '', null);
?>
  <div class="bar"><span class="brand"><i><img src="../assets/img/mains/pierre.webp" alt=""></i>Administration</span></div>
  <h1 class="ttl">Espace administrateur</h1>
  <form class="form" method="post" action="connexion.php" novalidate>
    <?= csrf_champ() ?>
    <label>Identifiant<input class="inp" name="identifiant" autocomplete="username" value="<?= e($identifiant) ?>" required></label>
    <label>Mot de passe<span class="pwd"><input class="inp" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" type="submit">Se connecter</button>
  </form>
  <p class="fine">Accès réservé. Chaque connexion est enregistrée.</p>
<?php admin_fin(null, ['mdp.js']);
