<?php
/** Recharges : liste filtrable, vérification d'un paiement chez FedaPay. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
if (est_post()) {
    csrf_exiger();
    $r = recharge_trouver((int) ($_POST['id'] ?? 0));
    if ($r && $r['fedapay_id'] && $r['creditee_le'] === null && fedapay_mode() !== 'simulation') {
        try {
            $r = recharge_synchroniser((string) $r['fedapay_id']);
            admin_journal((int) $admin['id'], 'verif_recharge', 'Recharge #' . $r['id'] . ' → ' . $r['statut']);
            flash('ok', 'Recharge #' . $r['id'] . ' vérifiée chez FedaPay : ' . $r['statut'] . '.');
        } catch (Throwable $e) {
            flash('erreur', 'FedaPay ne répond pas : ' . $e->getMessage());
        }
    }
    rediriger('recharges.php?' . http_build_query(['statut' => $_GET['statut'] ?? 'tous']));
}

$statut = (string) ($_GET['statut'] ?? 'tous');
$where = match ($statut) {
    'payees'     => 'WHERE r.creditee_le IS NOT NULL',
    'en_attente' => "WHERE r.statut = 'pending'",
    'echouees'   => "WHERE r.statut NOT IN ('pending', 'approved')",
    default      => '',
};
$total = stat_sql("SELECT COUNT(*) FROM recharges r $where");
[$limite, $decalage, $page, $pages] = pagination($total, 30);
$lignes = db()->query("SELECT r.*, u.nom FROM recharges r JOIN users u ON u.id = r.user_id $where ORDER BY r.id DESC LIMIT $limite OFFSET $decalage")->fetchAll();
$somme = stat_sql("SELECT COALESCE(SUM(r.montant), 0) FROM recharges r $where");

admin_debut('Recharges', 'recharges', $admin);
?>
<section class="carte">
  <form class="filtres" method="get">
    <label>Statut<select class="champ" name="statut">
      <?php foreach (['tous' => 'Toutes', 'payees' => 'Payées', 'en_attente' => 'En attente', 'echouees' => 'Annulées / refusées'] as $v => $l): ?><option value="<?= $v ?>"<?= $statut === $v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></label>
    <button class="btn btn-noir" type="submit">Filtrer</button>
  </form>
</section>
<section class="carte">
  <h2><?= number_format($total, 0, ',', ' ') ?> recharge(s) · <?= e(f_cfa($somme)) ?></h2>
  <?php if (!$lignes): ?><p class="vide">Aucune recharge.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>#</th><th>Date</th><th>Joueur</th><th>Numéro</th><th class="n">Montant</th><th>Statut</th><th>Réf. FedaPay</th><th></th></tr></thead>
    <tbody><?php foreach ($lignes as $r): ?>
      <tr>
        <td><?= (int) $r['id'] ?></td><td><?= e(date_fr($r['creee_le'])) ?></td>
        <td><a href="joueur.php?id=<?= (int) $r['user_id'] ?>"><?= e($r['nom']) ?></a></td>
        <td><?= e(tel_affichage($r['telephone'])) ?></td><td class="n"><?= e(f_cfa((int) $r['montant'])) ?></td>
        <td><?= badge_statut((string) $r['statut']) ?></td><td><?= e($r['fedapay_id'] ?? '—') ?></td>
        <td><?php if ($r['statut'] === 'pending' && $r['fedapay_id'] && fedapay_mode() !== 'simulation'): ?>
          <form method="post"><?= csrf_champ() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-blanc btn-petit" type="submit">Vérifier chez FedaPay</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= liens_pagination($page, $pages, ['statut' => $statut]) ?>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
