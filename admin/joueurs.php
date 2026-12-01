<?php
/** Liste des joueurs : recherche, filtre, tri. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$q = trim((string) ($_GET['q'] ?? ''));
$statut = (string) ($_GET['statut'] ?? 'tous');
$tri = (string) ($_GET['tri'] ?? 'recent');

$where = [];
$params = [];
if ($q !== '') {
    $chiffres = preg_replace('/\D+/', '', $q) ?? '';
    if ($chiffres !== '') {
        $where[] = '(u.nom LIKE ? OR u.telephone LIKE ?)';
        array_push($params, '%' . $q . '%', '%' . $chiffres . '%');
    } else {
        $where[] = 'u.nom LIKE ?';
        $params[] = '%' . $q . '%';
    }
}
if ($statut === 'bloques') {
    $where[] = 'u.bloque_le IS NOT NULL';
} elseif ($statut === 'actifs') {
    $where[] = 'u.bloque_le IS NULL';
}
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';
$ordre = match ($tri) {
    'solde'   => 'u.solde DESC',
    'ancien'  => 'u.id ASC',
    default   => 'u.id DESC',
};

$total = stat_sql("SELECT COUNT(*) FROM users u $sqlWhere", $params);
[$limite, $decalage, $page, $pages] = pagination($total);
$req = db()->prepare(
    "SELECT u.id, u.nom, u.telephone, u.solde, u.cree_le, u.bloque_le,
            (SELECT COUNT(*) FROM parties p WHERE p.user_id = u.id) AS nb_parties,
            (SELECT COALESCE(-SUM(p.variation), 0) FROM parties p WHERE p.user_id = u.id) AS perte
     FROM users u $sqlWhere ORDER BY $ordre LIMIT $limite OFFSET $decalage"
);
$req->execute($params);
$joueurs = $req->fetchAll();

admin_debut('Joueurs', 'joueurs', $admin);
?>
<section class="carte">
  <form class="filtres" method="get" action="joueurs.php">
    <label style="flex:1 1 220px">Rechercher (nom ou téléphone)<input class="champ" name="q" value="<?= e($q) ?>" placeholder="Ex. : Koffi ou 0197…"></label>
    <label>Statut<select class="champ" name="statut">
      <?php foreach (['tous' => 'Tous', 'actifs' => 'Actifs', 'bloques' => 'Bloqués'] as $v => $l): ?><option value="<?= $v ?>"<?= $statut === $v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></label>
    <label>Trier par<select class="champ" name="tri">
      <?php foreach (['recent' => 'Plus récents', 'ancien' => 'Plus anciens', 'solde' => 'Plus gros solde'] as $v => $l): ?><option value="<?= $v ?>"<?= $tri === $v ? ' selected' : '' ?>><?= $l ?></option><?php endforeach; ?>
    </select></label>
    <button class="btn btn-noir" type="submit">Filtrer</button>
  </form>
</section>

<section class="carte">
  <h2><?= number_format($total, 0, ',', ' ') ?> joueur(s)</h2>
  <?php if (!$joueurs): ?><p class="vide">Aucun joueur ne correspond.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>#</th><th>Joueur</th><th>Téléphone</th><th class="n">Solde</th><th class="n">Parties</th><th class="n">Résultat joueur</th><th>Inscrit le</th><th>Statut</th></tr></thead>
    <tbody>
    <?php foreach ($joueurs as $j): $res = -(int) $j['perte']; ?>
      <tr>
        <td><?= (int) $j['id'] ?></td>
        <td><a href="joueur.php?id=<?= (int) $j['id'] ?>"><?= e($j['nom']) ?></a></td>
        <td><?= e(tel_affichage($j['telephone'])) ?></td>
        <td class="n"><?= e(f_cfa((int) $j['solde'])) ?></td>
        <td class="n"><?= number_format((int) $j['nb_parties'], 0, ',', ' ') ?></td>
        <td class="n <?= $res > 0 ? 'vplus' : ($res < 0 ? 'vmoins' : '') ?>"><?= e(signe_cfa($res)) ?></td>
        <td><?= e(date_fr($j['cree_le'], false)) ?></td>
        <td><?= $j['bloque_le'] ? badge('Bloqué', 'mauvais') : badge('Actif', 'bon') ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?= liens_pagination($page, $pages, ['q' => $q, 'statut' => $statut, 'tri' => $tri]) ?>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
