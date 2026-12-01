<?php
/** Contacter le support : conversation entre le joueur et l'administrateur. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

$u = exiger_connexion();
$erreur = '';
$brouillon = '';
if (est_post()) {
    csrf_exiger();
    $brouillon = (string) ($_POST['message'] ?? '');
    $cle = 'support:user:' . $u['id'];
    if (($attente = limite_attente($cle)) > 0) {
        $erreur = 'Tu as envoyé beaucoup de messages. Réessaie dans ' . duree_lisible($attente) . '.';
    } else {
        try {
            support_envoyer((int) $u['id'], 'joueur', $brouillon);
            limite_compter($cle, 10, 3600, 3600); // 10 messages par heure maximum
            rediriger('support.php#fin');
        } catch (InvalidArgumentException $e) {
            $erreur = $e->getMessage();
        }
    }
}
$messages = support_conversation((int) $u['id']);
support_marquer_lus((int) $u['id'], 'joueur');

page_debut('Support', 'page-recharge');
?>
<main class="page recharge support">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <h1 class="ttl">Contacter le support</h1>
  <p class="cur">Une question sur une recharge, un retrait ou ton compte ? Écris-nous, nous te répondons ici.</p>
  <div class="fil" aria-live="polite">
    <?php if (!$messages): ?><p class="fil-vide">Aucun message pour l’instant.</p><?php endif; ?>
    <?php foreach ($messages as $m): ?>
      <div class="bulle <?= $m['auteur'] === 'joueur' ? 'moi' : 'eux' ?>">
        <p><?= texte_html($m['message']) ?></p>
        <small><?= $m['auteur'] === 'joueur' ? 'Toi' : 'Support' ?> · <?= e(date('d/m H:i', strtotime($m['cree_le']))) ?><?= $m['auteur'] === 'joueur' && $m['lu_le'] ? ' · Lu' : '' ?></small>
      </div>
    <?php endforeach; ?>
    <span id="fin"></span>
  </div>
  <form class="form" method="post" action="support.php">
    <?= csrf_champ() ?>
    <label>Ton message<textarea class="inp zone" name="message" maxlength="<?= MESSAGE_MAX ?>" rows="3" required placeholder="Ex. : ma recharge de 2 000 F n’est pas arrivée."><?= e($brouillon) ?></textarea></label>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" type="submit">Envoyer</button>
  </form>
</main>
<?php page_fin();
