<?php
/** Journal des actions des administrateurs (connexions, crédits, blocages, cashback…). */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$total = stat_sql('SELECT COUNT(*) FROM admin_actions');
[$limite, $decalage, $page, $pages] = pagination($total, 50);
$lignes = db()->query("SELECT j.*, a.nom FROM admin_actions j LEFT JOIN admins a ON a.id = j.admin_id ORDER BY j.id DESC LIMIT $limite OFFSET $decalage")->fetchAll();
$LIBELLES = [
    'connexion' => ['Connexion', 'info'], 'connexion_refusee' => ['Connexion refusée', 'mauvais'], 'deconnexion' => ['Déconnexion', 'neutre'],
    'credit' => ['Crédit', 'bon'], 'debit' => ['Débit', 'mauvais'], 'blocage' => ['Blocage', 'mauvais'], 'deblocage' => ['Déblocage', 'bon'],
    'cashback_masse' => ['Cashback en masse', 'bon'], 'mdp_refuse' => ['Mot de passe refusé', 'mauvais'],
    'creation_admin' => ['Nouvel admin', 'info'], 'admin_active' => ['Admin réactivé', 'info'], 'admin_desactive' => ['Admin désactivé', 'mauvais'],
    'mdp_change' => ['Mot de passe changé', 'info'], 'fonds_apport' => ['Apport en caisse', 'bon'], 'fonds_depot' => ['Dépôt en caisse', 'bon'], 'notification' => ['Notification', 'info'], 'fonds_retrait' => ['Retrait de la caisse', 'info'], 'mdp_reinit' => ['Mot de passe réinitialisé', 'info'], 'verif_recharge' => ['Vérif. recharge', 'neutre'], 'verif_retrait' => ['Vérif. retrait', 'neutre'],
];

admin_debut('Journal', 'journal', $admin);
?>
<section class="carte">
  <h2><?= number_format($total, 0, ',', ' ') ?> action(s) enregistrée(s)</h2>
  <p class="aide" style="margin-bottom:10px">Toutes les actions des administrateurs sont enregistrées et ne peuvent pas être modifiées depuis l’admin.</p>
  <?php if (!$lignes): ?><p class="vide">Rien pour l’instant.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Date</th><th>Administrateur</th><th>Action</th><th>Détails</th><th>IP</th></tr></thead>
    <tbody><?php foreach ($lignes as $l): [$lib, $ton] = $LIBELLES[$l['action']] ?? [$l['action'], 'neutre']; ?>
      <tr><td><?= e(date_fr($l['cree_le'])) ?></td><td><?= e($l['nom'] ?? '—') ?></td><td><?= badge($lib, $ton) ?></td><td><?= e($l['details']) ?></td><td><?= e($l['ip']) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= liens_pagination($page, $pages) ?>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
