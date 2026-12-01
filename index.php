<?php
/** Page d'accueil animée. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$u = utilisateur();
$cible = $u ? 'jeu.php' : 'connexion.php';
$mots1 = ['Affronte', 'le', 'robot.'];
$mots2 = ['Double', 'ta', 'mise.'];
$bandeau = ['Mise dès 10 F', 'Gain ×2', 'MTN MoMo', 'Moov Money', 'Celtiis Cash', 'Tirage 100 % aléatoire', 'Une partie en 3 secondes'];

page_debut('Accueil');
?>
<main class="page home">
  <div class="brand" style="--d:0"><i><img src="assets/img/mains/pierre.webp" alt=""></i>Pierre Papier Ciseaux</div>
  <h1 class="headline" style="--d:1">
    <span class="l1"><?php foreach ($mots1 as $i => $m): ?><span class="w" style="--i:<?= $i ?>"><?= e($m) ?></span> <?php endforeach; ?></span>
    <em><?php foreach ($mots2 as $i => $m): ?><span class="w" style="--i:<?= $i + 3 ?>"><?= e($m) ?></span> <?php endforeach; ?></em>
  </h1>
  <section class="arena" id="demo" aria-label="Exemple de partie" style="--d:2">
    <div class="rays" aria-hidden="true"></div>
    <div class="hands">
      <div><div class="who">Toi</div><div class="hbox" id="dMe"></div><div class="lbl" id="dLMe"></div></div>
      <div><div class="who">Robot</div><div class="hbox mirror" id="dBot"></div><div class="lbl" id="dLBot"></div></div>
    </div>
    <div class="verdict" id="dV" aria-live="polite">Gagné ! +10 F</div>
  </section>
  <div class="ticker" aria-hidden="true" style="--d:3"><div class="track">
    <?php for ($n = 0; $n < 2; $n++) foreach ($bandeau as $t) echo '<span>' . e($t) . '</span>'; ?>
  </div></div>
  <a class="play cta-lg" data-start href="<?= e($cible) ?>" style="--d:4"><?= $u ? 'Continuer à jouer' : 'Commencer à jouer' ?></a>
  <p class="fine" style="--d:5">Réservé aux 18 ans et plus. Joue avec modération.</p>
</main>
<?php page_fin(['commun.js', 'accueil.js']);
