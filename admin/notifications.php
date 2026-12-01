<?php
/** Notifications : envoyer un message à tous les joueurs (ou à un seul depuis sa fiche). */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$erreur = '';
$titre = $message = '';
if (est_post()) {
    csrf_exiger();
    $titre = (string) ($_POST['titre'] ?? '');
    $message = (string) ($_POST['message'] ?? '');
    try {
        notifier((int) $admin['id'], null, $titre, $message);
        admin_journal((int) $admin['id'], 'notification', 'À tous les joueurs : ' . mb_substr(trim($titre), 0, 80));
        flash('ok', 'Notification envoyée à tous les joueurs.');
        rediriger('notifications.php');
    } catch (InvalidArgumentException $e) {
        $erreur = $e->getMessage();
    }
}
$total = stat_sql('SELECT COUNT(*) FROM notifications');
[$limite, $decalage, $page, $pages] = pagination($total, 20);
$liste = db()->query("SELECT n.*, u.nom FROM notifications n LEFT JOIN users u ON u.id = n.user_id ORDER BY n.id DESC LIMIT $limite OFFSET $decalage")->fetchAll();
$nbJoueurs = stat_sql('SELECT COUNT(*) FROM users WHERE bloque_le IS NULL');

admin_debut('Notifications', 'notifications', $admin);
?>
<div class="deux">
  <section class="carte">
    <h2>Envoyer à tous les joueurs</h2>
    <form class="fadm" method="post" action="notifications.php" data-confirmer="Envoyer cette notification à tous les joueurs ?">
      <?= csrf_champ() ?>
      <label>Titre<input class="champ" name="titre" maxlength="80" value="<?= e($titre) ?>" placeholder="Ex. : Cashback de la semaine versé !" required></label>
      <label>Message<textarea class="champ" name="message" maxlength="<?= MESSAGE_MAX ?>" rows="4" required placeholder="Ex. : 10 % de tes pertes de la semaine ont été ajoutés à ton solde. Bonne chance !"><?= e($message) ?></textarea></label>
      <p class="err" role="alert"><?= e($erreur) ?></p>
      <button class="btn btn-noir" type="submit">Envoyer à <?= number_format($nbJoueurs, 0, ',', ' ') ?> joueur(s)</button>
      <p class="aide">Les joueurs voient un compteur rouge sur la cloche du jeu et lisent le message dans « Notifications ». Pour écrire à un seul joueur, ouvre sa fiche.</p>
    </form>
  </section>
  <section class="carte">
    <h2>Notifications envoyées (<?= number_format($total, 0, ',', ' ') ?>)</h2>
    <?php if (!$liste): ?><p class="vide">Aucune pour l’instant.</p><?php else: ?>
    <div class="convs">
      <?php foreach ($liste as $n): ?>
        <div class="conv" style="cursor:default">
          <b><?= e($n['titre']) ?></b><small><?= e(date_fr($n['cree_le'])) ?></small>
          <p class="apercu" style="white-space:normal"><?= $n['user_id'] ? 'À ' . e($n['nom'] ?? '#' . $n['user_id']) . ' : ' : 'À tous : ' ?><?= e(mb_substr($n['message'], 0, 200)) ?></p>
        </div>
      <?php endforeach; ?>
    </div>
    <?= liens_pagination($page, $pages) ?>
    <?php endif; ?>
  </section>
</div>
<?php admin_fin($admin, ['admin.js']);
