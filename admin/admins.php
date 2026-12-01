<?php
/** Administrateurs : changer son mot de passe ; le super admin crée et désactive les comptes. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$estSuper = $admin['role'] === 'super';
$erreurMdp = $erreurNouveau = '';

if (est_post()) {
    csrf_exiger();
    $action = (string) ($_POST['action'] ?? '');
    $mdpOk = admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''));

    if ($action === 'mon_mdp') {
        $nouveau = (string) ($_POST['nouveau'] ?? '');
        if (!$mdpOk) {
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
    } elseif ($action === 'creer' && $estSuper) {
        if (!$mdpOk) {
            $erreurNouveau = 'Ton mot de passe est incorrect.';
        } else {
            [$id, $erreurNouveau] = admin_creer((string) ($_POST['identifiant'] ?? ''), (string) ($_POST['nom'] ?? ''), (string) ($_POST['mdp_nouvel_admin'] ?? ''), (string) ($_POST['role'] ?? 'agent'));
            if ($id !== null) {
                admin_journal((int) $admin['id'], 'creation_admin', 'Admin #' . $id . ' « ' . ($_POST['identifiant'] ?? '') . ' » (' . ($_POST['role'] ?? 'agent') . ')');
                flash('ok', 'Administrateur créé.');
                rediriger('admins.php');
            }
        }
    } elseif ($action === 'activer' && $estSuper) {
        $cible = (int) ($_POST['id'] ?? 0);
        if ($cible === (int) $admin['id']) {
            flash('erreur', 'Tu ne peux pas te désactiver toi-même.');
        } elseif (!$mdpOk) {
            flash('erreur', 'Ton mot de passe est incorrect.');
        } else {
            $actif = (int) ($_POST['actif'] ?? 0) === 1 ? 1 : 0;
            db()->prepare('UPDATE admins SET actif = ? WHERE id = ?')->execute([$actif, $cible]);
            admin_journal((int) $admin['id'], $actif ? 'admin_active' : 'admin_desactive', 'Admin #' . $cible);
            flash('ok', $actif ? 'Administrateur réactivé.' : 'Administrateur désactivé : il ne peut plus se connecter.');
        }
        rediriger('admins.php');
    }
}

$admins = db()->query('SELECT id, identifiant, nom, role, actif, cree_le, derniere_connexion FROM admins ORDER BY id')->fetchAll();
admin_debut('Administrateurs', 'admins', $admin);
?>
<section class="carte">
  <h2>Comptes administrateurs</h2>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Nom</th><th>Identifiant</th><th>Rôle</th><th>Dernière connexion</th><th>Statut</th><?php if ($estSuper): ?><th></th><?php endif; ?></tr></thead>
    <tbody><?php foreach ($admins as $a): ?>
      <tr><td><?= e($a['nom']) ?></td><td><?= e($a['identifiant']) ?></td><td><?= $a['role'] === 'super' ? 'Super admin' : 'Agent' ?></td><td><?= e(date_fr($a['derniere_connexion'])) ?></td>
      <td><?= (int) $a['actif'] ? badge('Actif', 'bon') : badge('Désactivé', 'mauvais') ?></td>
      <?php if ($estSuper): ?><td><?php if ((int) $a['id'] !== (int) $admin['id']): ?>
        <form class="filtres" method="post" data-confirmer="<?= (int) $a['actif'] ? 'Désactiver cet administrateur ?' : 'Réactiver cet administrateur ?' ?>">
          <?= csrf_champ() ?><input type="hidden" name="action" value="activer"><input type="hidden" name="id" value="<?= (int) $a['id'] ?>"><input type="hidden" name="actif" value="<?= (int) $a['actif'] ? 0 : 1 ?>">
          <input class="champ" type="password" name="mot_de_passe" placeholder="Ton mot de passe" aria-label="Ton mot de passe" required style="width:160px;height:36px">
          <button class="btn btn-petit <?= (int) $a['actif'] ? 'btn-rouge' : 'btn-vert' ?>" type="submit"><?= (int) $a['actif'] ? 'Désactiver' : 'Réactiver' ?></button>
        </form>
      <?php endif; ?></td><?php endif; ?></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p class="aide" style="margin-top:10px">Agent : voit tout et peut créditer, débiter et bloquer des joueurs. Super admin : peut en plus verser le cashback en masse et gérer les administrateurs.</p>
</section>

<div class="deux">
  <section class="carte">
    <h2>Changer mon mot de passe</h2>
    <form class="fadm" method="post">
      <?= csrf_champ() ?><input type="hidden" name="action" value="mon_mdp">
      <label>Mot de passe actuel<span class="pwd"><input class="champ" type="password" name="mot_de_passe" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <label>Nouveau mot de passe (12 caractères minimum)<span class="pwd"><input class="champ" type="password" name="nouveau" autocomplete="new-password" minlength="12" required><?= bouton_oeil() ?></span></label>
      <label>Répète le nouveau mot de passe<span class="pwd"><input class="champ" type="password" name="confirmation" autocomplete="new-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurMdp) ?></p>
      <button class="btn btn-noir" type="submit">Changer</button>
    </form>
  </section>
  <?php if ($estSuper): ?>
  <section class="carte">
    <h2>Ajouter un administrateur</h2>
    <form class="fadm" method="post">
      <?= csrf_champ() ?><input type="hidden" name="action" value="creer">
      <div class="ligne">
        <label>Identifiant<input class="champ" name="identifiant" autocomplete="off" required></label>
        <label>Nom<input class="champ" name="nom" required></label>
      </div>
      <div class="ligne">
        <label>Mot de passe (12 car. min.)<span class="pwd"><input class="champ" type="password" name="mdp_nouvel_admin" autocomplete="new-password" minlength="12" required><?= bouton_oeil() ?></span></label>
        <label>Rôle<select class="champ" name="role"><option value="agent">Agent</option><option value="super">Super admin</option></select></label>
      </div>
      <label>Ton mot de passe (confirmation)<span class="pwd"><input class="champ" type="password" name="mot_de_passe" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurNouveau) ?></p>
      <button class="btn btn-noir" type="submit">Créer le compte</button>
    </form>
  </section>
  <?php endif; ?>
</div>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
