<?php
/** Tableau de bord : argent, joueurs, activité, cashback. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$s = stats_tableau_de_bord();
$jours = stats_par_jour(14);
$maxJour = max(1, ...array_values(array_map(fn ($j) => abs($j["gain"] - $j["offert"]), $jours)));
$avantage = $s['mises'] > 0 ? round(100 * $s['gain_jeu'] / $s['mises'], 1) : 0;

$derniersJoueurs = db()->query('SELECT id, nom, telephone, solde, cree_le FROM users ORDER BY id DESC LIMIT 6')->fetchAll();
$derniersMvt = db()->query(
    "SELECT 'Recharge' AS quoi, r.montant, r.statut, r.creditee_le AS rembourse, r.maj_le AS quand, u.id AS uid, u.nom FROM recharges r JOIN users u ON u.id = r.user_id WHERE r.statut <> 'pending'
     UNION ALL
     SELECT 'Retrait', w.montant, w.statut, w.rembourse_le, w.maj_le, u.id, u.nom FROM retraits w JOIN users u ON u.id = w.user_id
     ORDER BY quand DESC LIMIT 8"
)->fetchAll();

admin_debut('Tableau de bord', 'index', $admin);
?>
<?php if ($s['nb_retraits_en_cours'] > 0): ?>
  <p class="alerte"><?= (int) $s['nb_retraits_en_cours'] ?> retrait(s) en cours (<?= e(f_cfa($s['retraits_en_cours'])) ?>). <a href="retraits.php?statut=en_cours">Voir les retraits</a></p>
<?php endif; ?>

<p class="groupe-titre">Argent</p>
<div class="grille">
  <?= tuile('Soldes des joueurs', f_cfa($s['soldes']), 'Ce que tu dois aux joueurs', 'info') ?>
  <?= tuile('Argent attendu sur FedaPay', f_cfa($s['caisse']), 'Recharges − retraits (hors frais FedaPay)', 'neutre') ?>
  <?= tuile('Marge disponible', signe_cfa($s['marge']), 'Attendu sur FedaPay − soldes joueurs', $s['marge'] >= 0 ? 'bon' : 'mauvais') ?>
  <?= tuile('Gain net de la plateforme', signe_cfa($s['gain_net']), 'Jeu − cashback − bonus − corrections', $s['gain_net'] >= 0 ? 'bon' : 'mauvais') ?>
</div>

<p class="groupe-titre">Flux</p>
<div class="grille">
  <?= tuile('Recharges reçues', f_cfa($s['recharges']), '24 h : ' . f_cfa($s['recharges_24h']), 'bon') ?>
  <?= tuile('Retraits envoyés', f_cfa($s['retraits']), '24 h : ' . f_cfa($s['retraits_24h']), 'info') ?>
  <?= tuile('Cashback distribué', f_cfa($s['cashback']), '7 jours : ' . f_cfa($s['cashback_7j']), 'neutre') ?>
  <?= tuile('Bonus offerts', f_cfa($s['bonus']), 'Corrections : ' . signe_cfa($s['corrections']), 'neutre') ?>
</div>

<p class="groupe-titre">Joueurs et jeu</p>
<div class="grille">
  <?= tuile('Joueurs inscrits', number_format($s['joueurs'], 0, ',', ' '), '+' . $s['joueurs_24h'] . ' en 24 h · +' . $s['joueurs_7j'] . ' en 7 j', 'info') ?>
  <?= tuile('Joueurs actifs (7 j)', number_format($s['joueurs_actifs_7j'], 0, ',', ' '), $s['bloques'] . ' compte(s) bloqué(s)', 'neutre') ?>
  <?= tuile('Parties jouées', number_format($s['parties'], 0, ',', ' '), '24 h : ' . number_format($s['parties_24h'], 0, ',', ' '), 'neutre') ?>
  <?= tuile('Gain du jeu', signe_cfa($s['gain_jeu']), '24 h : ' . signe_cfa($s['gain_jeu_24h']) . ' · avantage réel ' . $avantage . ' %', $s['gain_jeu'] >= 0 ? 'bon' : 'mauvais') ?>
</div>

<div class="deux">
  <section class="carte">
    <h2>Gain net par jour (14 jours)</h2>
    <div class="jours">
      <?php foreach ($jours as $jour => $j): $net = $j['gain'] - $j['offert']; ?>
        <div class="jour" title="<?= (int) $j['parties'] ?> parties">
          <span><?= e(date('d/m', strtotime($jour))) ?></span>
          <span class="barre"><i class="<?= $net < 0 ? 'neg' : '' ?>" style="width:<?= round(100 * abs($net) / $maxJour, 1) ?>%"></i></span>
          <span class="val <?= $net < 0 ? 'vmoins' : '' ?>"><?= e(signe_cfa($net)) ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <p class="aide" style="margin-top:10px">Gain du jeu moins cashback et bonus offerts ce jour-là. En rouge : les joueurs ont gagné plus que la plateforme.</p>
  </section>

  <section class="carte">
    <h2>Derniers inscrits</h2>
    <?php if (!$derniersJoueurs): ?><p class="vide">Aucun joueur pour l’instant.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack">
      <thead><tr><th>Joueur</th><th>Téléphone</th><th class="n">Solde</th><th>Inscrit le</th></tr></thead>
      <tbody>
      <?php foreach ($derniersJoueurs as $j): ?>
        <tr><td><a href="joueur.php?id=<?= (int) $j['id'] ?>"><?= e($j['nom']) ?></a></td><td><?= e(tel_affichage($j['telephone'])) ?></td><td class="n"><?= e(f_cfa((int) $j['solde'])) ?></td><td><?= e(date_fr($j['cree_le'])) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <p style="margin:12px 0 0"><a class="btn btn-blanc btn-petit" href="joueurs.php">Tous les joueurs</a></p>
  </section>
</div>

<section class="carte">
  <h2>Derniers mouvements d’argent</h2>
  <?php if (!$derniersMvt): ?><p class="vide">Aucune recharge ni aucun retrait pour l’instant.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Type</th><th>Joueur</th><th class="n">Montant</th><th>Statut</th><th>Date</th></tr></thead>
    <tbody>
    <?php foreach ($derniersMvt as $m): ?>
      <tr><td><?= e($m['quoi']) ?></td><td><a href="joueur.php?id=<?= (int) $m['uid'] ?>"><?= e($m['nom']) ?></a></td><td class="n"><?= e(f_cfa((int) $m['montant'])) ?></td>
      <td><?= badge_statut((string) $m['statut'], $m['quoi'] === 'Retrait' && $m['rembourse'] !== null) ?></td><td><?= e(date_fr($m['quand'])) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
