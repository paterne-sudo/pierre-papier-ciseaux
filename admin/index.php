<?php
/** Tableau de bord : argent, joueurs, activité, cashback. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$s = stats_tableau_de_bord();
$jours = stats_par_jour(14);
$maxJour = max(1, ...array_values(array_map(fn ($j) => abs($j["gain"] - $j["offert"]), $jours)));
$avantage = $s['mises'] > 0 ? round(100 * $s['gain_jeu'] / $s['mises'], 1) : 0;

$soldesJoueurs = db()->query('SELECT id, nom, telephone, solde, bloque_le FROM users WHERE solde > 0 ORDER BY solde DESC LIMIT 10')->fetchAll();
$derniersJoueurs = db()->query('SELECT id, nom, telephone, solde, cree_le FROM users ORDER BY id DESC LIMIT 6')->fetchAll();
$derniersMvt = db()->query(
    "SELECT 'Recharge' AS quoi, r.montant, r.statut, r.creditee_le AS rembourse, r.maj_le AS quand, u.id AS uid, u.nom FROM recharges r JOIN users u ON u.id = r.user_id WHERE r.statut <> 'pending'
     UNION ALL
     SELECT 'Retrait', w.montant, w.statut, w.rembourse_le, w.maj_le, u.id, u.nom FROM retraits w JOIN users u ON u.id = w.user_id
     ORDER BY quand DESC LIMIT 8"
)->fetchAll();

$telCaisse = (string) (db()->query('SELECT telephone FROM fonds WHERE telephone IS NOT NULL ORDER BY id DESC LIMIT 1')->fetchColumn() ?: config('admin.telephone', ''));

admin_debut('Tableau de bord', 'index', $admin);
?>
<?php if ($nbSupport = support_non_lus_admin()): ?>
  <p class="alerte"><?= $nbSupport ?> message(s) de joueurs non lu(s). <a href="support.php">Ouvrir le support</a></p>
<?php endif; ?>
<?php if ($s['nb_retraits_en_cours'] > 0): ?>
  <p class="alerte"><?= (int) $s['nb_retraits_en_cours'] ?> retrait(s) en cours (<?= e(f_cfa($s['retraits_en_cours'])) ?>). <a href="retraits.php?statut=en_cours">Voir les retraits</a></p>
<?php endif; ?>

<?php if ($s['caisse'] < (int) config('jeu.mise_max', 50000)): ?>
  <p class="alerte"><?= $s['caisse'] <= 0 ? 'Ta caisse est vide : aucune partie ne peut être jouée.' : 'Ta caisse est plus petite que la mise maximum : les grosses mises sont refusées.' ?> <a href="caisse.php">Alimenter la caisse</a></p>
<?php endif; ?>

<div class="hero">
  <?= tuile_lien('caisse.php', 'Caisse (fonds de roulement)', f_cfa($s['caisse']), 'Les gains des joueurs sont pris ici, leurs pertes y arrivent · apporté ' . f_cfa($s['apports']) . ', retiré ' . f_cfa($s['retire'] + $s['en_cours']), $s['caisse'] > 0 ? 'neutre' : 'mauvais') ?>
  <?= tuile_lien('caisse.php', 'Mes gains', signe_cfa($s['gains']), 'Pertes ' . signe_cfa($s['defaites']) . ' · égalités ' . signe_cfa($s['egalites']) . ' · gains joueurs ' . signe_cfa(-$s['victoires']) . ' · cashback/bonus ' . signe_cfa(-$s['offert']), $s['gains'] >= 0 ? 'bon' : 'mauvais') ?>
  <?= tuile_lien('joueurs.php?tri=solde', 'Soldes de tous les joueurs', f_cfa($s['soldes']), number_format($s['joueurs_avec_solde'], 0, ',', ' ') . ' joueur(s) avec un solde · l’argent des joueurs sur leur compte', 'info') ?>
</div>

<section class="carte depot-rapide">
  <h2>Recharger la caisse</h2>
  <form class="fadm" method="post" action="caisse.php">
    <?= csrf_champ() ?><input type="hidden" name="action" value="apport"><input type="hidden" name="mode" value="fedapay">
    <div class="ligne3">
      <label>Montant (F)<input class="champ" name="montant" type="number" min="1" step="1" inputmode="numeric" placeholder="Ex. : 50000" required></label>
      <label>Mon numéro Mobile Money<input class="champ" name="telephone" inputmode="tel" autocomplete="tel" placeholder="01 97 00 00 00" value="<?= e($telCaisse) ?>" required></label>
      <label>Mot de passe admin<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
    </div>
    <button class="btn btn-vert" type="submit">Payer avec Mobile Money</button>
    <p class="aide">Tu paies sur la page sécurisée de FedaPay ; la caisse est créditée dès que le paiement est confirmé.</p>
  </form>
</section>

<p class="groupe-titre">Argent</p>
<div class="grille">
  <a class="tuile tuile-bon" href="caisse.php"><span class="tl">Gains à retirer</span><b><?= e(f_cfa($s['gains_a_retirer'])) ?></b><small>Retirer mes fonds →</small></a>
  <?= tuile('Argent attendu sur FedaPay', f_cfa($s['fedapay_attendu']), 'Caisse + soldes des joueurs (hors frais FedaPay)', 'neutre') ?>
  <?= tuile('Gain du jeu (24 h)', signe_cfa($s['gain_jeu_24h']), '7 jours : ' . signe_cfa($s['gain_jeu_7j']), $s['gain_jeu_24h'] >= 0 ? 'bon' : 'mauvais') ?>
  <?= tuile('Retraits des joueurs en cours', f_cfa($s['retraits_en_cours']), $s['nb_retraits_en_cours'] . ' retrait(s)', 'info') ?>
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
    <h2>Soldes des joueurs · <?= e(f_cfa($s['soldes'])) ?></h2>
    <?php if (!$soldesJoueurs): ?><p class="vide">Aucun joueur n’a de solde.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack">
      <thead><tr><th>Joueur</th><th>Téléphone</th><th class="n">Solde</th><th class="n">Part</th></tr></thead>
      <tbody>
      <?php foreach ($soldesJoueurs as $j): ?>
        <tr><td><a href="joueur.php?id=<?= (int) $j['id'] ?>"><?= e($j['nom']) ?></a><?= $j['bloque_le'] ? ' ' . badge('Bloqué', 'mauvais') : '' ?></td><td><?= e(tel_affichage($j['telephone'])) ?></td><td class="n"><?= e(f_cfa((int) $j['solde'])) ?></td><td class="n"><?= $s['soldes'] > 0 ? round(100 * (int) $j['solde'] / $s['soldes'], 1) : 0 ?> %</td></tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
    <p style="margin:12px 0 0"><a class="btn btn-blanc btn-petit" href="joueurs.php?tri=solde">Tous les soldes (<?= number_format($s['joueurs_avec_solde'], 0, ',', ' ') ?>)</a></p>
  </section>
</div>

<div class="deux">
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
</div>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
