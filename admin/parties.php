<?php
/** Parties : contrôle de l'équité du tirage et liste des parties. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$joueur = (int) ($_GET['joueur'] ?? 0);
$where = $joueur > 0 ? 'WHERE p.user_id = ?' : '';
$params = $joueur > 0 ? [$joueur] : [];

$total = stat_sql("SELECT COUNT(*) FROM parties p $where", $params);
[$limite, $decalage, $page, $pages] = pagination($total, 40);
$req = db()->prepare("SELECT p.*, u.nom FROM parties p JOIN users u ON u.id = p.user_id $where ORDER BY p.id DESC LIMIT $limite OFFSET $decalage");
$req->execute($params);
$lignes = $req->fetchAll();

$repart = function (string $col) use ($where, $params): array {
    $r = db()->prepare("SELECT $col AS k, COUNT(*) AS n FROM parties p $where GROUP BY $col");
    $r->execute($params);
    return array_column($r->fetchAll(), 'n', 'k');
};
$robot = $repart('p.robot');
$resultats = $repart('p.resultat');
$mises = stat_sql("SELECT COALESCE(SUM(mise), 0) FROM parties p $where", $params);
$gain = stat_sql("SELECT COALESCE(-SUM(variation), 0) FROM parties p $where", $params);
$NOM = ['pierre' => 'Pierre', 'papier' => 'Papier', 'ciseaux' => 'Ciseaux'];
$RES = ['gagne' => 'Gagné', 'egalite' => 'Égalité', 'perdu' => 'Perdu'];
$pct = fn (int $n) => $total > 0 ? round(100 * $n / $total, 1) : 0;

admin_debut($joueur ? 'Parties du joueur #' . $joueur : 'Parties', 'parties', $admin);
?>
<div class="grille">
  <?= tuile('Parties', number_format($total, 0, ',', ' '), '', 'neutre') ?>
  <?= tuile('Total misé', f_cfa($mises), '', 'info') ?>
  <?= tuile('Gain de la plateforme', signe_cfa($gain), 'Avantage réel : ' . ($mises > 0 ? round(100 * $gain / $mises, 1) : 0) . ' % (théorique 16,7 %)', $gain >= 0 ? 'bon' : 'mauvais') ?>
</div>
<div class="deux">
  <section class="carte">
    <h2>Coups du robot</h2>
    <div class="repart"><?php foreach ($NOM as $k => $l): $n = (int) ($robot[$k] ?? 0); ?>
      <div><span><?= $l ?></span><span class="barre"><i style="width:<?= $pct($n) ?>%"></i></span><span><?= $pct($n) ?> %</span></div>
    <?php endforeach; ?></div>
    <p class="aide" style="margin-top:10px">Avec un tirage équitable, chaque coup tend vers 33,3 % quand le nombre de parties augmente.</p>
  </section>
  <section class="carte">
    <h2>Résultats des joueurs</h2>
    <div class="repart"><?php foreach ($RES as $k => $l): $n = (int) ($resultats[$k] ?? 0); ?>
      <div><span><?= $l ?></span><span class="barre"><i style="width:<?= $pct($n) ?>%"></i></span><span><?= $pct($n) ?> %</span></div>
    <?php endforeach; ?></div>
  </section>
</div>
<section class="carte">
  <?php if ($joueur): ?><p style="margin:0 0 10px"><a class="btn btn-blanc btn-petit" href="parties.php">Toutes les parties</a> <a class="btn btn-blanc btn-petit" href="joueur.php?id=<?= $joueur ?>">Fiche du joueur</a></p><?php endif; ?>
  <?php if (!$lignes): ?><p class="vide">Aucune partie.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Date</th><th>Joueur</th><th>Choix</th><th>Robot</th><th class="n">Mise</th><th>Résultat</th><th class="n">Variation</th></tr></thead>
    <tbody><?php foreach ($lignes as $p): ?>
      <tr><td><?= e(date_fr($p['jouee_le'])) ?></td><td><a href="joueur.php?id=<?= (int) $p['user_id'] ?>"><?= e($p['nom']) ?></a></td><td><?= e($NOM[$p['choix']] ?? '') ?></td><td><?= e($NOM[$p['robot']] ?? '') ?></td><td class="n"><?= e(f_cfa((int) $p['mise'])) ?></td><td><?= e($RES[$p['resultat']] ?? '') ?></td><td class="n <?= (int) $p['variation'] > 0 ? 'vplus' : 'vmoins' ?>"><?= e(signe_cfa((int) $p['variation'])) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?= liens_pagination($page, $pages, $joueur ? ['joueur' => $joueur] : []) ?>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
