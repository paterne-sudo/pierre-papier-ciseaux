<?php
/** Suivi d'un retrait : envoyé, en cours, ou échoué (et remboursé). */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/retraits.php';

$u = exiger_connexion();
$r = retrait_trouver((int) ($_GET['r'] ?? 0));
if (!$r || (int) $r['user_id'] !== (int) $u['id']) {
    http_response_code(404);
    exit('Retrait introuvable.');
}
try {
    $r = retrait_synchroniser($r);
} catch (Throwable $e) {
    journal('Suivi retrait #' . $r['id'] . ' : ' . $e->getMessage());
}
$u = utilisateur();

page_debut('Retrait', 'page-retrait');
?>
<main class="page recharge">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <section class="result" aria-live="polite">
    <?php if ($r['statut'] === FEDAPAY_PAYOUT_ENVOYE): ?>
      <div class="okc"><svg viewBox="0 0 24 24" fill="none" stroke="#1b1b1b" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" width="30" height="30"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
      <h1>Retrait envoyé</h1>
      <p><?= e(f_cfa((int) $r['montant'])) ?> envoyés sur le <?= e(tel_affichage($r['telephone'])) ?>.</p>
      <p>Solde restant : <b><?= e(f_cfa((int) $u['solde'])) ?></b></p>
      <a class="play" href="jeu.php">Retour au jeu</a>
    <?php elseif ($r['rembourse_le'] !== null): ?>
      <div class="koc">!</div>
      <h1>Retrait non abouti</h1>
      <p>L’envoi sur le <?= e(tel_affichage($r['telephone'])) ?> a échoué. Les <?= e(f_cfa((int) $r['montant'])) ?> ont été remis sur ton solde.</p>
      <p>Solde : <b><?= e(f_cfa((int) $u['solde'])) ?></b></p>
      <a class="play" href="retrait.php">Réessayer</a>
      <a class="play secondary" href="jeu.php">Retour au jeu</a>
    <?php else: ?>
      <div class="spin waitc"></div>
      <h1>Envoi en cours</h1>
      <p><?= e(f_cfa((int) $r['montant'])) ?> vers le <?= e(tel_affichage($r['telephone'])) ?>. Cela prend en général moins d’une minute.</p>
      <a class="play" href="retrait-suivi.php?r=<?= (int) $r['id'] ?>">Actualiser</a>
      <a class="play secondary" href="jeu.php">Retour au jeu</a>
    <?php endif; ?>
  </section>
</main>
<?php page_fin();
