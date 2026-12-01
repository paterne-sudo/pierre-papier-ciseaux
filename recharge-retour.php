<?php
/**
 * Retour du joueur après la page de paiement FedaPay : ?id=<id FedaPay>&status=...
 * On ne croit PAS le statut de l'adresse : on relit le paiement chez FedaPay avant de créditer.
 */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/recharges.php';

$u = exiger_connexion();
$recharge = null;
$probleme = false;

if (isset($_GET['simulation'])) {
    // Retour depuis la page de paiement simulée (mode dev uniquement)
    $r = recharge_trouver((int) $_GET['simulation']);
    if ($r && (int) $r['user_id'] === (int) $u['id']) {
        $recharge = $r;
    }
} else {
    $fedapayId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['id'] ?? ''));
    $r = $fedapayId !== '' ? recharge_par_fedapay($fedapayId) : null;
    if ($r && (int) $r['user_id'] === (int) $u['id']) {
        try {
            $recharge = recharge_synchroniser($fedapayId);
        } catch (Throwable $e) {
            journal('Retour recharge ' . $fedapayId . ' : ' . $e->getMessage());
            $recharge = $r;
            $probleme = true;
        }
    }
}

$u = utilisateur(); // solde à jour
$statut = $recharge['statut'] ?? 'inconnu';

page_debut('Recharge', 'page-recharge');
?>
<main class="page recharge">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <section class="result" aria-live="polite">
    <?php if ($recharge && $recharge['creditee_le'] !== null): ?>
      <div class="okc"><svg viewBox="0 0 24 24" fill="none" stroke="#1b1b1b" stroke-width="3.5" stroke-linecap="round" stroke-linejoin="round" width="30" height="30"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg></div>
      <h1>Recharge réussie</h1>
      <p>+<?= e(f_cfa((int) $recharge['montant'])) ?> ajoutés.</p>
      <p>Nouveau solde : <b><?= e(f_cfa((int) ($u['solde'] ?? 0))) ?></b></p>
      <a class="play" href="jeu.php">Jouer maintenant</a>
    <?php elseif ($recharge && $statut === 'pending'): ?>
      <div class="spin waitc"></div>
      <h1>Paiement en attente</h1>
      <p>Valide le paiement sur ton téléphone avec ton code secret, puis actualise cette page.</p>
      <?php if ($probleme): ?><p>Nous n’avons pas pu joindre le service de paiement pour vérifier.</p><?php endif; ?>
      <a class="play" href="<?= e($_SERVER['REQUEST_URI'] ?? 'recharge-retour.php') ?>">Actualiser</a>
      <a class="play secondary" href="jeu.php">Retour au jeu</a>
    <?php else: ?>
      <div class="koc">!</div>
      <h1>Paiement non abouti</h1>
      <p><?= $statut === 'canceled' ? 'Tu as annulé le paiement.' : 'Le paiement n’a pas été validé. Aucun montant n’a été ajouté.' ?></p>
      <a class="play" href="recharge.php">Réessayer</a>
      <a class="play secondary" href="jeu.php">Retour au jeu</a>
    <?php endif; ?>
  </section>
</main>
<?php page_fin();
