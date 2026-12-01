<?php
/** Connexion d'un joueur qui a déjà un compte. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if (utilisateur()) {
    rediriger('jeu.php');
}

$erreur = '';
$tel = '';
if (est_post()) {
    csrf_exiger();
    $tel = (string) ($_POST['telephone'] ?? '');
    [$id, $erreur] = connecter($tel, (string) ($_POST['mot_de_passe'] ?? ''));
    if ($id !== null) {
        ouvrir_session($id);
        rediriger('jeu.php');
    }
}

page_debut('Connexion');
?>
<main class="page auth">
  <?= barre_retour('index.php', 'Retour à l’accueil') ?>
  <h1 class="ttl">Content de te revoir</h1>
  <nav class="tabs" aria-label="Connexion ou inscription">
    <a href="connexion.php" aria-current="page">Se connecter</a>
    <a href="inscription.php">S’inscrire</a>
  </nav>
  <?= messages_flash() ?>
  <form class="form" method="post" action="connexion.php" novalidate>
    <?= csrf_champ() ?>
    <label>Numéro de téléphone
      <span class="tel"><span>+229</span><input name="telephone" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="01 97 00 00 00" value="<?= e($tel) ?>" required></span>
    </label>
    <label>Mot de passe<span class="pwd"><input class="inp" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" type="submit">Se connecter</button>
    <p class="swap">Pas encore de compte ? <a class="link" href="inscription.php">Inscris-toi</a></p>
  </form>
</main>
<?php page_fin(['mdp.js']);
