<?php
/** Cashback en masse : rendre un pourcentage des pertes nettes des joueurs sur une période. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$debut = (string) ($_REQUEST['debut'] ?? date('Y-m-d', strtotime('monday last week')));
$fin = (string) ($_REQUEST['fin'] ?? date('Y-m-d', strtotime('sunday last week')));
$pourcentage = (float) str_replace(',', '.', (string) ($_REQUEST['pourcentage'] ?? '10'));
$minimum = max(1, (int) ($_REQUEST['minimum'] ?? 50));
$erreur = '';

$dateValide = fn (string $d) => (bool) preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d) !== false;
$reglagesValides = true;
if (!$dateValide($debut) || !$dateValide($fin) || $fin < $debut) {
    $erreur = 'Période invalide.';
    $reglagesValides = false;
    $debut = $fin = date('Y-m-d');
} elseif ($pourcentage <= 0 || $pourcentage > 50) {
    $erreur = 'Pourcentage entre 0,1 et 50.';
    $reglagesValides = false;
}
// Période SQL : du début du jour « début » au début du lendemain de « fin »
$sqlDebut = $debut . ' 00:00:00';
$sqlFin = date('Y-m-d', strtotime($fin . ' +1 day')) . ' 00:00:00';

$erreurFonds = '';
if (est_post() && ($_POST['action'] ?? '') === 'fonds') {
    csrf_exiger();
    $montant = abs((int) ($_POST['montant'] ?? 0));
    $sens = ($_POST['sens'] ?? 'apport') === 'retrait' ? -1 : 1;
    if (!admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''))) {
        $erreurFonds = 'Mot de passe administrateur incorrect.';
    } else {
        try {
            $solde = fonds_mouvement((int) $admin['id'], $sens * $montant, (string) ($_POST['motif'] ?? ''));
            flash('ok', ($sens > 0 ? 'Fonds alimenté de ' : 'Retrait du fonds de ') . f_cfa($montant) . '. Solde du fonds : ' . f_cfa($solde) . '.');
            rediriger('cashback.php');
        } catch (InvalidArgumentException $e) {
            $erreurFonds = $e->getMessage();
        }
    }
} elseif (est_post() && $reglagesValides) {
    csrf_exiger();
    if (!admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''))) {
        $erreur = 'Mot de passe administrateur incorrect.';
    } elseif ($sqlFin > db_maintenant()) {
        $erreur = 'La période doit être terminée avant de verser le cashback.';
    } else {
        try {
            $r = cashback_appliquer((int) $admin['id'], $sqlDebut, $sqlFin, $pourcentage, $minimum);
            flash('ok', 'Cashback versé : ' . f_cfa($r['total']) . ' à ' . $r['nb'] . ' joueur(s).');
            rediriger('cashback.php');
        } catch (InvalidArgumentException $e) {
            $erreur = $e->getMessage();
        }
    }
}

$apercu = $reglagesValides ? cashback_apercu($sqlDebut, $sqlFin, $pourcentage, $minimum) : [];
$totalApercu = array_sum(array_column($apercu, 'cashback'));
$deja = $reglagesValides ? cashback_chevauchement($sqlDebut, $sqlFin) : null;
$soldeFonds = fonds_solde();
$historiqueFonds = db()->query(
    "SELECT 'fonds' AS src, montant, motif, cree_le FROM fonds
     UNION ALL
     SELECT 'mvt', -montant, motif, cree_le FROM mouvements WHERE type IN ('cashback', 'bonus')
     ORDER BY cree_le DESC LIMIT 15"
)->fetchAll();
$campagnes = db()->query('SELECT c.*, a.nom AS admin_nom FROM cashbacks c LEFT JOIN admins a ON a.id = c.admin_id ORDER BY c.id DESC LIMIT 20')->fetchAll();

admin_debut('Cashback & fonds', 'cashback', $admin);
?>
<div class="deux">
  <section class="carte">
    <h2>Fonds de cashback</h2>
    <p class="fonds-solde <?= $soldeFonds > 0 ? 'vplus' : 'vmoins' ?>"><?= e(f_cfa($soldeFonds)) ?></p>
    <p class="aide">Ton fonds de roulement pour le cashback et les bonus. Chaque cashback ou bonus versé à un joueur est pris sur ce fonds ; s’il ne suffit pas, le versement est refusé.</p>
    <form class="fadm" method="post" action="cashback.php" style="margin-top:12px" data-confirmer="Confirmer ce mouvement du fonds ?">
      <?= csrf_champ() ?><input type="hidden" name="action" value="fonds">
      <div class="ligne">
        <label>Opération<select class="champ" name="sens"><option value="apport">Alimenter (+)</option><option value="retrait">Retirer (−)</option></select></label>
        <label>Montant (F)<input class="champ" name="montant" type="number" min="1" step="1" inputmode="numeric" required></label>
      </div>
      <label>Motif<input class="champ" name="motif" maxlength="200" placeholder="Ex. : fonds cashback de décembre" required></label>
      <label>Ton mot de passe administrateur<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurFonds) ?></p>
      <button class="btn btn-noir" type="submit">Valider</button>
    </form>
  </section>
  <section class="carte">
    <h2>Mouvements du fonds</h2>
    <?php if (!$historiqueFonds): ?><p class="vide">Aucun mouvement. Commence par alimenter le fonds.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack">
      <thead><tr><th>Date</th><th>Mouvement</th><th class="n">Montant</th></tr></thead>
      <tbody><?php foreach ($historiqueFonds as $h): $m = (int) $h['montant']; ?>
        <tr><td><?= e(date_fr($h['cree_le'])) ?></td><td><?= e($h['src'] === 'fonds' ? ($m > 0 ? 'Apport : ' : 'Retrait : ') . $h['motif'] : $h['motif']) ?></td><td class="n <?= $m > 0 ? 'vplus' : 'vmoins' ?>"><?= e(signe_cfa($m)) ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<section class="carte">
  <h2>Verser un cashback sur les pertes</h2>
  <p class="aide" style="margin-bottom:12px">Chaque joueur qui a perdu de l’argent sur la période reçoit le pourcentage choisi de sa perte nette. Pour un cashback à une seule personne, passe par sa fiche joueur.</p>
  <form class="filtres" method="get" action="cashback.php">
    <label>Du<input class="champ" type="date" name="debut" value="<?= e($debut) ?>"></label>
    <label>Au<input class="champ" type="date" name="fin" value="<?= e($fin) ?>"></label>
    <label>Pourcentage<input class="champ" type="number" name="pourcentage" min="0.1" max="50" step="0.1" value="<?= e((string) $pourcentage) ?>" style="width:110px"></label>
    <label>Minimum par joueur (F)<input class="champ" type="number" name="minimum" min="1" step="1" value="<?= (int) $minimum ?>" style="width:130px"></label>
    <button class="btn btn-noir" type="submit">Calculer l’aperçu</button>
  </form>
  <?php if ($erreur): ?><p class="err" role="alert" style="margin-top:12px"><?= e($erreur) ?></p><?php endif; ?>
</section>

<?php if ($reglagesValides): ?>
<section class="carte">
  <h2>Aperçu : <?= count($apercu) ?> joueur(s) · <?= e(f_cfa($totalApercu)) ?></h2>
  <?php if ($deja): ?><p class="alerte">Un cashback a déjà été versé du <?= e(date_fr($deja['debut'], false)) ?> au <?= e(date_fr(date('Y-m-d', strtotime($deja['fin']) - 1), false)) ?> : impossible de verser deux fois sur la même période.</p><?php endif; ?>
  <?php if (!$apercu): ?><p class="vide">Aucun joueur perdant sur cette période (ou cashback sous le minimum).</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Joueur</th><th>Téléphone</th><th class="n">Perte nette</th><th class="n">Cashback</th></tr></thead>
    <tbody><?php foreach (array_slice($apercu, 0, 100) as $l): ?>
      <tr><td><a href="joueur.php?id=<?= $l['id'] ?>"><?= e($l['nom']) ?></a></td><td><?= e(tel_affichage($l['telephone'])) ?></td><td class="n"><?= e(f_cfa($l['perte'])) ?></td><td class="n vplus">+<?= e(f_cfa($l['cashback'])) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php if (count($apercu) > 100): ?><p class="aide">… et <?= count($apercu) - 100 ?> autres joueurs.</p><?php endif; ?>
  <?php if (!$deja): ?>
  <form class="fadm" method="post" action="cashback.php" style="margin-top:16px;max-width:460px" data-confirmer="Verser <?= e(f_cfa($totalApercu)) ?> de cashback à <?= count($apercu) ?> joueur(s) ?">
    <?= csrf_champ() ?>
    <input type="hidden" name="debut" value="<?= e($debut) ?>"><input type="hidden" name="fin" value="<?= e($fin) ?>">
    <input type="hidden" name="pourcentage" value="<?= e((string) $pourcentage) ?>"><input type="hidden" name="minimum" value="<?= (int) $minimum ?>">
    <label>Ton mot de passe administrateur<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
    <button class="btn btn-vert" type="submit">Verser <?= e(f_cfa($totalApercu)) ?></button>
  </form>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>

<section class="carte">
  <h2>Cashbacks déjà versés</h2>
  <?php if (!$campagnes): ?><p class="vide">Aucun pour l’instant.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Versé le</th><th>Période</th><th class="n">Taux</th><th class="n">Joueurs</th><th class="n">Total</th><th>Par</th></tr></thead>
    <tbody><?php foreach ($campagnes as $c): ?>
      <tr><td><?= e(date_fr($c['cree_le'])) ?></td><td><?= e(date_fr($c['debut'], false)) ?> → <?= e(date_fr(date('Y-m-d', strtotime($c['fin']) - 1), false)) ?></td><td class="n"><?= e(rtrim(rtrim(number_format((float) $c['pourcentage'], 2, ',', ''), '0'), ',')) ?> %</td><td class="n"><?= (int) $c['nb_joueurs'] ?></td><td class="n"><?= e(f_cfa((int) $c['total'])) ?></td><td><?= e($c['admin_nom'] ?? '—') ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
