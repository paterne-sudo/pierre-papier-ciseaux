<?php
/**
 * Page de paiement SIMULÉE, pour tester sans FedaPay sur ton ordinateur.
 * Active seulement si config : env = 'dev' et fedapay.mode = 'simulation'.
 */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/recharges.php';

if (fedapay_mode() !== 'simulation') {
    http_response_code(404);
    exit('Page indisponible.');
}
$u = exiger_connexion();
$r = recharge_trouver((int) ($_GET['r'] ?? $_POST['r'] ?? 0));
if (!$r || (int) $r['user_id'] !== (int) $u['id']) {
    http_response_code(404);
    exit('Recharge introuvable.');
}

if (est_post()) {
    csrf_exiger();
    recharge_appliquer_statut((int) $r['id'], ($_POST['action'] ?? '') === 'payer' ? 'approved' : 'canceled', (int) $r['montant']);
    rediriger('recharge-retour.php?simulation=' . (int) $r['id']);
}

page_debut('Paiement (simulation)', 'page-recharge');
?>
<main class="page recharge">
  <?= barre_retour('recharge.php', 'Retour') ?>
  <section class="result">
    <h1>Paiement simulé</h1>
    <p>Recharge de <b><?= e(f_cfa((int) $r['montant'])) ?></b> depuis le <?= e(tel_affichage($r['telephone'])) ?>.</p>
    <p class="simu">Mode développement : en ligne, le joueur verra ici la page de paiement FedaPay (MTN MoMo, Moov Money, Celtiis Cash).</p>
    <form method="post" style="display:grid;gap:10px;width:100%">
      <?= csrf_champ() ?>
      <input type="hidden" name="r" value="<?= (int) $r['id'] ?>">
      <button class="play" name="action" value="payer" type="submit">Confirmer le paiement</button>
      <button class="play secondary" name="action" value="annuler" type="submit">Annuler</button>
    </form>
  </section>
</main>
<?php page_fin();
