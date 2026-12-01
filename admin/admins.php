<?php
/** Mon compte : changer son mot de passe, voir les dernières connexions à l'admin. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$erreurMdp = '';

if (est_post()) {
    csrf_exiger();
    $nouveau = (string) ($_POST['nouveau'] ?? '');
    if (!admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''))) {
        $erreurMdp = 'Mot de passe actuel incorrect.';
    } elseif (strlen($nouveau) < 12) {
        $erreurMdp = 'Le nouveau mot de passe doit avoir au moins 12 caractères.';
    } elseif ($nouveau !== (string) ($_POST['confirmation'] ?? '')) {
        $erreurMdp = 'Les deux nouveaux mots de passe sont différents.';
    } else {
        db()->prepare('UPDATE admins SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($nouveau, algo_mdp()), $admin['id']]);
        admin_journal((int) $admin['id'], 'mdp_change', 'Mot de passe changé');
        session_regenerate_id(true);
        flash('ok', 'Mot de passe changé.');
        rediriger('admins.php');
    }
}

$connexions = db()->query("SELECT action, ip, cree_le FROM admin_actions WHERE action IN ('connexion', 'connexion_refusee') ORDER BY id DESC LIMIT 15")->fetchAll();
admin_debut('Mon compte', 'admins', $admin);
?>
<div class="deux">
  <section class="carte">
    <h2>Changer mon mot de passe</h2>
    <form class="fadm" method="post">
      <?= csrf_champ() ?>
      <label>Mot de passe actuel<span class="pwd"><input class="champ" type="password" name="mot_de_passe" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <label>Nouveau mot de passe (12 caractères minimum)<span class="pwd"><input class="champ" type="password" name="nouveau" autocomplete="new-password" minlength="12" required><?= bouton_oeil() ?></span></label>
      <label>Répète le nouveau mot de passe<span class="pwd"><input class="champ" type="password" name="confirmation" autocomplete="new-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurMdp) ?></p>
      <button class="btn btn-noir" type="submit">Changer</button>
    </form>
    <p class="aide" style="margin-top:12px">Mot de passe oublié : sur le serveur, lance <code>php database/creer-admin.php</code> pour en définir un nouveau.</p>
  </section>
  <section class="carte">
    <h2>Dernières tentatives de connexion</h2>
    <div class="tab-wrap"><table class="t stack">
      <thead><tr><th>Date</th><th>Résultat</th><th>IP</th></tr></thead>
      <tbody><?php foreach ($connexions as $c): ?>
        <tr><td><?= e(date_fr($c['cree_le'])) ?></td><td><?= $c['action'] === 'connexion' ? badge('Réussie', 'bon') : badge('Refusée', 'mauvais') ?></td><td><?= e($c['ip']) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <p class="aide" style="margin-top:10px">Une connexion réussie depuis une IP que tu ne reconnais pas ? Change ton mot de passe tout de suite.</p>
  </section>
</div>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
