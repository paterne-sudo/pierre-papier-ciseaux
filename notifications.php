<?php
/** Notifications reçues de l'administrateur. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$u = exiger_connexion();
$liste = notifications_joueur($u);
$nonLues = notifications_non_lues($u);
notifications_marquer_lues($u);

page_debut('Notifications', 'page-recharge');
?>
<main class="page recharge">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <h1 class="ttl">Notifications</h1>
  <?php if (!$liste): ?>
    <section class="result"><h1>Aucune notification</h1><p>Les messages de l’équipe Pierre Papier Ciseaux apparaîtront ici.</p><a class="play" href="jeu.php">Retour au jeu</a></section>
  <?php else: ?>
    <div class="notifs">
      <?php foreach ($liste as $i => $n): ?>
        <article class="notif<?= $i < $nonLues ? ' nouvelle' : '' ?>">
          <header><b><?= e($n['titre']) ?></b><?php if ($i < $nonLues): ?> <span class="pastille">Nouveau</span><?php endif; ?><time><?= e(date('d/m/Y H:i', strtotime($n['cree_le']))) ?></time></header>
          <p><?= texte_html($n['message']) ?></p>
        </article>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <a class="play secondary" href="support.php">Contacter le support</a>
</main>
<?php page_fin();
