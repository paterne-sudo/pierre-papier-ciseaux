<?php
/** Retraits : liste filtrable, vérification d'un envoi chez FedaPay. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
if (est_post()) {
    csrf_exiger();
    $r = retrait_trouver((int) ($_POST['id'] ?? 0));
    if ($r && !retrait_est_termine($r)) {
        try {
            $r = retrait_synchroniser($r);
            admin_journal((int) $admin['id'], 'verif_retrait', 'Retrait #' . $r['id'] . ' → ' . $r['statut']);
            flash('ok', 'Retrait #' . $r['id'] . ' vérifié chez FedaPay : ' . $r['statut'] . '.');
        } catch (Throwable $e) {
            flash('erreur', 'FedaPay ne répond pas : ' . $e->getMessage());
        }
    }
    rediriger('retraits.php?' . http_build_query(['statut' => $_GET['statut'] ?? 'tous']));
}

$statut = (string) ($_GET['statut'] ?? 'tous');
$where = match ($statut) {
    'envoyes' => "WHERE w.statut = 'sent'",
    'en_cours' => "WHERE w.statut NOT IN ('sent', 'failed')",
    'echoues' => "WHERE w.statut = 'failed'",
    default   => '',
};
$total = stat_sql("SELECT COUNT(*) FROM retraits w $where");
[$limite, $decalage, $page, $pages] = pagination($total, 30);
$lignes = db()->query("SELECT w.*, u.nom FROM retraits w JOIN users u ON u.id = w.user_id $where ORDER BY w.id DESC LIMIT $limite OFFSET $decalage")->fetchAll();
$somme = stat_sql("SELECT COALESCE(SUM(w.montant), 0) FROM retraits w $where");

admin_debut('Retraits', 'retraits', $admin);
?>
<section class="carte">
  <form class="filtres" method="get">
    <label>Statut<select class="champ" name="statut">
      <?php foreach (['tous' => 'Tous', 'en_cours' => 'En cours', 'envoyes' => 'Envoyés', 'echoues' => 'Échoués (remboursés)'] as $v => $l): ?><option value="<?= $v ?>"<?= $statut === $v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></label>
    <button class="btn btn-noir" type="submit">Filtrer</button>
  </form>
  <p class="aide" style="margin-top:10px">Les retraits partent du solde de ton compte FedaPay. S’il est insuffisant, l’envoi échoue et le joueur est remboursé automatiquement.</p>
</section>
<section class="carte">
  <h2><?= number_format($total, 0, ',', ' ') ?> retrait(s) · <?= e(f_cfa($somme)) ?></h2>
  <?php if (!$lignes): ?><p class="vide">Aucun retrait.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>#</th><th>Date</th><th>Joueur</th><th>Numéro</th><th class="n">Montant</th><th>Statut</th><th>Réf. FedaPay</th><th></th></tr></thead>
    <tbody><?php foreach ($lignes as $r): ?>
      <tr>
        <td><?= (int) $r['id'] ?></td><td><?= e(date_fr($r['creee_le'])) ?></td>
        <td><a href="joueur.php?id=<?= (int) $r['user_id'] ?>"><?= e($r['nom']) ?></a></td>
        <td><?= e(tel_affichage($r['telephone'])) ?></td><td class="n"><?= e(f_cfa((int) $r['montant'])) ?></td>
        <td><?= badge_statut((string) $r['statut'], $r['rembourse_le'] !== null) ?></td><td><?= e($r['fedapay_id'] ?? '—') ?></td>
        <td><?php if (!retrait_est_termine($r) && fedapay_mode() !== 'simulation'): ?>
          <form method="post"><?= csrf_champ() ?><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn btn-blanc btn-petit" type="submit">Vérifier chez FedaPay</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= liens_pagination($page, $pages, ['statut' => $statut]) ?>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
