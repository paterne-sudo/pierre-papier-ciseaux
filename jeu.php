<?php
/** Page de jeu : la partie est animée en JavaScript, le résultat vient du serveur (api/jouer.php). */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$u = exiger_connexion();
$min = (int) config('jeu.mise_min', 10);
$max = (int) config('jeu.mise_max', 50000);
$miseDepart = max($min, min(100, $u['solde']));
$nbNotifs = notifications_non_lues($u);
$nbSupport = support_non_lus_joueur((int) $u['id']);

page_debut('Jouer', 'page-jeu');
?>
<canvas id="fx" aria-hidden="true"></canvas>
<main class="app" id="jeu" data-csrf="<?= e(csrf_jeton()) ?>" data-solde="<?= (int) $u['solde'] ?>" data-min="<?= $min ?>" data-max="<?= $max ?>">
  <div class="top">
    <button class="me" id="meBtn" type="button" aria-haspopup="true" aria-expanded="false" aria-controls="menu">
      <span class="av"><?= e(mb_strtoupper(mb_substr($u['nom'], 0, 1))) ?></span><span class="hi">Salut, <?= e($u['nom']) ?></span>
    </button>
    <div class="menu" id="menu" hidden>
      <p><b><?= e($u['nom']) ?></b></p><p class="muted"><?= e(tel_affichage($u['telephone'])) ?></p>
      <a href="recharge.php">Recharger mon compte</a>
      <a class="retrait-lien" href="retrait.php">Retirer mes gains</a>
      <a href="notifications.php">Notifications<?= $nbNotifs ? ' (' . $nbNotifs . ')' : '' ?></a>
      <a href="support.php">Contacter le support<?= $nbSupport ? ' (' . $nbSupport . ')' : '' ?></a>
      <form method="post" action="deconnexion.php"><?= csrf_champ() ?><button type="submit">Se déconnecter</button></form>
    </div>
    <div class="right">
      <a class="snd cloche" href="<?= $nbSupport && !$nbNotifs ? 'support.php' : 'notifications.php' ?>" aria-label="Notifications<?= $nbNotifs + $nbSupport ? ' : ' . ($nbNotifs + $nbSupport) . ' non lue(s)' : '' ?>">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg>
        <?php if ($nbNotifs + $nbSupport): ?><span class="compteur"><?= min(99, $nbNotifs + $nbSupport) ?></span><?php endif; ?>
      </a>
      <button class="snd" id="snd" type="button" aria-pressed="true" aria-label="Son activé">
        <svg class="on" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h4l5-4v14l-5-4H4z" fill="currentColor"/><path d="M16.5 8.5a5 5 0 0 1 0 7M19 6a8.5 8.5 0 0 1 0 12"/></svg>
        <svg class="off" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M4 9h4l5-4v14l-5-4H4z" fill="currentColor"/><path d="M17 9l5 6M22 9l-5 6"/></svg>
      </button>
      <a class="solde" href="recharge.php" aria-label="Solde — recharger"><small>Solde</small><span id="solde" aria-live="polite"><?= e(f_cfa($u['solde'])) ?></span><span class="plus" aria-hidden="true">+</span></a>
    </div>
  </div>

  <section class="arena" id="arena" aria-label="Arène">
    <div class="hands">
      <div><div class="who">Toi</div><div id="hMe"></div><div class="lbl" id="lMe"></div></div>
      <div class="bot"><div class="who">Robot</div><div id="hBot"></div><div class="lbl" id="lBot"></div></div>
    </div>
    <div class="verdict" id="verdict" aria-live="polite">Choisis, mise, lance !</div>
  </section>

  <section class="choix" aria-label="Ton choix">
    <p class="step">1. Ton choix</p>
    <div class="moves" id="moves"></div>
  </section>

  <section class="mise" aria-label="Ta mise">
    <p class="step">2. Ta mise (<?= e(f_cfa($min)) ?> à <?= e(f_cfa($max)) ?>)</p>
    <div class="bet">
      <button id="minus" type="button" aria-label="Moins 10">−</button>
      <label class="amount"><input type="number" id="mise" min="<?= $min ?>" max="<?= $max ?>" step="10" value="<?= $miseDepart ?>" inputmode="numeric" aria-label="Mise"><span>F</span></label>
      <button id="plus" type="button" aria-label="Plus 10">+</button>
    </div>
    <div class="quick" id="quick"><button type="button" data-v="10">10</button><button type="button" data-v="100">100</button><button type="button" data-v="500">500</button><button type="button" data-v="all">Tout</button></div>
  </section>

  <div class="foot">
    <p class="hint" id="hint"></p>
    <button class="play" id="play" type="button" disabled>Lancer</button>
  </div>
  <noscript><p>Active JavaScript pour jouer.</p></noscript>
</main>
<?php page_fin(['commun.js', 'jeu.js']);
