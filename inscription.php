<?php
/** Création d'un compte joueur. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if (utilisateur()) {
    rediriger('jeu.php');
}

$erreur = '';
$nom = '';
$tel = '';
if (est_post()) {
    csrf_exiger();
    $nom = (string) ($_POST['nom'] ?? '');
    $tel = (string) ($_POST['telephone'] ?? '');
    $cleIp = 'inscription:ip:' . ip_client();
    if (($attente = limite_attente($cleIp)) > 0) {
        [$id, $erreur] = [null, 'Trop de comptes créés depuis cette connexion. Réessaie dans ' . duree_lisible($attente) . '.'];
    } else {
        [$id, $erreur] = inscrire($nom, $tel, (string) ($_POST['mot_de_passe'] ?? ''), !empty($_POST['majeur']));
    }
    if ($id !== null) {
        limite_compter($cleIp, 5, 3600, 3600); // 5 comptes maximum par heure et par IP
        journal('Nouveau compte #' . $id . ' depuis ' . ip_client());
        ouvrir_session($id);
        flash('ok', 'Bienvenue ' . trim($nom) . ' ! Recharge ton compte pour commencer à jouer.');
        rediriger('recharge.php');
    }
}

page_debut('Inscription');
?>
<main class="page auth">
  <?= barre_retour('index.php', 'Retour à l’accueil') ?>
  <h1 class="ttl">Crée ton compte</h1>
  <nav class="tabs" aria-label="Connexion ou inscription">
    <a href="connexion.php">Se connecter</a>
    <a href="inscription.php" aria-current="page">S’inscrire</a>
  </nav>
  <form class="form" method="post" action="inscription.php" novalidate>
    <?= csrf_champ() ?>
    <label>Nom ou pseudo<input class="inp" name="nom" autocomplete="nickname" maxlength="24" placeholder="Ex. : Koffi" value="<?= e($nom) ?>" required></label>
    <label>Numéro de téléphone
      <span class="tel"><span>+229</span><input name="telephone" type="tel" inputmode="numeric" autocomplete="tel-national" placeholder="01 97 00 00 00" value="<?= e($tel) ?>" required></span>
    </label>
    <label>Mot de passe <small style="font-weight:700">(8 caractères minimum)</small><span class="pwd"><input class="inp" name="mot_de_passe" type="password" autocomplete="new-password" minlength="8" maxlength="128" required><?= bouton_oeil() ?></span></label>
    <label class="check"><input type="checkbox" name="majeur" value="1" required><span>J’ai 18 ans ou plus</span></label>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" type="submit">Créer mon compte</button>
    <p class="swap">Déjà un compte ? <a class="link" href="connexion.php">Connecte-toi</a></p>
  </form>
</main>
<?php page_fin(['mdp.js']);
