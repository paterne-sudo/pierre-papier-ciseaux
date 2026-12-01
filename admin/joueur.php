<?php
/** Fiche d'un joueur : chiffres, historique, crédit/débit (cashback, bonus, correction), blocage. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$id = (int) ($_GET['id'] ?? 0);
$charger = function () use ($id): ?array {
    $req = db()->prepare('SELECT * FROM users WHERE id = ?');
    $req->execute([$id]);
    return $req->fetch() ?: null;
};
$j = $charger();
if (!$j) {
    http_response_code(404);
    exit('Joueur introuvable.');
}

$erreurMvt = $erreurBloc = $erreurNotif = '';
if (est_post()) {
    csrf_exiger();
    $action = (string) ($_POST['action'] ?? '');
    $mdpOk = $action === 'notification' ? true : admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''));
    if ($action === 'mouvement') {
        $montant = abs((int) ($_POST['montant'] ?? 0));
        $sens = ($_POST['sens'] ?? 'credit') === 'debit' ? -1 : 1;
        if (!$mdpOk) {
            $erreurMvt = 'Mot de passe administrateur incorrect.';
        } else {
            try {
                $nouveau = admin_mouvement((int) $admin['id'], $id, (string) ($_POST['type'] ?? ''), $sens * $montant, (string) ($_POST['motif'] ?? ''));
                flash('ok', ($sens > 0 ? 'Crédit' : 'Débit') . ' de ' . f_cfa($montant) . ' effectué. Nouveau solde : ' . f_cfa($nouveau) . '.');
                rediriger('joueur.php?id=' . $id);
            } catch (InvalidArgumentException $e) {
                $erreurMvt = $e->getMessage();
            }
        }
    } elseif ($action === 'notification') {
        try {
            notifier((int) $admin['id'], $id, (string) ($_POST['titre'] ?? ''), (string) ($_POST['message'] ?? ''));
            admin_journal((int) $admin['id'], 'notification', 'Au joueur #' . $id . ' : ' . mb_substr(trim((string) ($_POST['titre'] ?? '')), 0, 80));
            flash('ok', 'Notification envoyée à ' . $j['nom'] . '.');
            rediriger('joueur.php?id=' . $id);
        } catch (InvalidArgumentException $e) {
            $erreurNotif = $e->getMessage();
        }
    } elseif ($action === 'blocage') {
        if (!$mdpOk) {
            $erreurBloc = 'Mot de passe administrateur incorrect.';
        } else {
            $bloquer = $j['bloque_le'] === null;
            admin_bloquer((int) $admin['id'], $id, $bloquer, (string) ($_POST['motif'] ?? ''));
            flash('ok', $bloquer ? 'Compte bloqué : le joueur est déconnecté et ne peut plus jouer ni retirer.' : 'Compte débloqué.');
            rediriger('joueur.php?id=' . $id);
        }
    }
}

$somme = fn (string $sql) => stat_sql($sql, [$id]);
$chiffres = [
    'recharge' => $somme('SELECT COALESCE(SUM(montant), 0) FROM recharges WHERE user_id = ? AND creditee_le IS NOT NULL'),
    'retire'   => $somme("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE user_id = ? AND statut = 'sent'"),
    'mise'     => $somme('SELECT COALESCE(SUM(mise), 0) FROM parties WHERE user_id = ?'),
    'resultat' => $somme('SELECT COALESCE(SUM(variation), 0) FROM parties WHERE user_id = ?'),
    'parties'  => $somme('SELECT COUNT(*) FROM parties WHERE user_id = ?'),
    'offert'   => $somme('SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE user_id = ?'),
];
$resteAMiser = mise_restante_avant_retrait($id);

$liste = function (string $sql) use ($id): array {
    $req = db()->prepare($sql);
    $req->execute([$id]);
    return $req->fetchAll();
};
$mouvements = $liste('SELECT m.*, a.nom AS admin_nom FROM mouvements m LEFT JOIN admins a ON a.id = m.admin_id WHERE m.user_id = ? ORDER BY m.id DESC LIMIT 20');
$recharges = $liste('SELECT * FROM recharges WHERE user_id = ? ORDER BY id DESC LIMIT 10');
$retraits = $liste('SELECT * FROM retraits WHERE user_id = ? ORDER BY id DESC LIMIT 10');
$parties = $liste('SELECT * FROM parties WHERE user_id = ? ORDER BY id DESC LIMIT 15');
$NOM = ['pierre' => 'Pierre', 'papier' => 'Papier', 'ciseaux' => 'Ciseaux'];
$RES = ['gagne' => 'Gagné', 'egalite' => 'Égalité', 'perdu' => 'Perdu'];

admin_debut($j['nom'], 'joueurs', $admin);
?>
<section class="carte fiche-tete">
  <div>
    <p style="margin:0;font-weight:800"><?= e(tel_affichage($j['telephone'])) ?> · joueur #<?= (int) $j['id'] ?> · inscrit le <?= e(date_fr($j['cree_le'])) ?></p>
    <p style="margin:6px 0 0"><?= $j['bloque_le'] ? badge('Bloqué depuis le ' . date_fr($j['bloque_le']), 'mauvais') . ' <span class="aide" style="display:inline">' . e($j['motif_blocage']) . '</span>' : badge('Actif', 'bon') ?></p>
  </div>
  <div style="text-align:right"><span class="aide">Solde</span><div class="gros"><?= e(f_cfa((int) $j['solde'])) ?></div></div>
</section>

<div class="grille">
  <?= tuile('Rechargé', f_cfa($chiffres['recharge']), '', 'bon') ?>
  <?= tuile('Retiré', f_cfa($chiffres['retire']), '', 'info') ?>
  <?= tuile('Misé', f_cfa($chiffres['mise']), $chiffres['parties'] . ' parties', 'neutre') ?>
  <?= tuile('Résultat au jeu', signe_cfa($chiffres['resultat']), $chiffres['resultat'] > 0 ? 'Le joueur gagne' : 'La plateforme gagne', $chiffres['resultat'] > 0 ? 'mauvais' : 'bon') ?>
  <?= tuile('Cashback / bonus / corrections', signe_cfa($chiffres['offert']), $resteAMiser > 0 ? 'Reste à miser avant retrait : ' . f_cfa($resteAMiser) : 'Peut retirer', 'neutre') ?>
</div>

<div class="deux">
  <section class="carte">
    <h2>Créditer ou débiter</h2>
    <form class="fadm" method="post" action="joueur.php?id=<?= (int) $id ?>" data-confirmer="Confirmer cette opération sur le solde du joueur ?">
      <?= csrf_champ() ?><input type="hidden" name="action" value="mouvement">
      <div class="ligne">
        <label>Opération<select class="champ" name="sens"><option value="credit">Créditer (+)</option><option value="debit">Débiter (−)</option></select></label>
        <label>Type<select class="champ" name="type"><?php foreach (TYPES_MOUVEMENT as $v => $l): ?><option value="<?= $v ?>"><?= $l ?></option><?php endforeach; ?></select></label>
        <label>Montant (F)<input class="champ" name="montant" type="number" min="1" step="1" inputmode="numeric" required></label>
      </div>
      <label>Motif (visible dans le journal)<input class="champ" name="motif" maxlength="200" placeholder="Ex. : cashback fidélité, geste commercial, erreur de paiement…" required></label>
      <label>Ton mot de passe administrateur<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurMvt) ?></p>
      <button class="btn btn-noir" type="submit">Valider l’opération</button>
      <p class="aide">Le cashback et les bonus doivent être joués une fois avant de pouvoir être retirés.</p>
    </form>
  </section>

  <section class="carte">
    <h2><?= $j['bloque_le'] ? 'Débloquer le compte' : 'Bloquer le compte' ?></h2>
    <form class="fadm" method="post" action="joueur.php?id=<?= (int) $id ?>" data-confirmer="<?= $j['bloque_le'] ? 'Débloquer ce compte ?' : 'Bloquer ce compte ? Le joueur sera déconnecté.' ?>">
      <?= csrf_champ() ?><input type="hidden" name="action" value="blocage">
      <?php if (!$j['bloque_le']): ?><label>Motif<input class="champ" name="motif" maxlength="200" placeholder="Ex. : fraude suspectée, demande du joueur…" required></label><?php endif; ?>
      <label>Ton mot de passe administrateur<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required><?= bouton_oeil() ?></span></label>
      <p class="err" role="alert"><?= e($erreurBloc) ?></p>
      <button class="btn <?= $j['bloque_le'] ? 'btn-vert' : 'btn-rouge' ?>" type="submit"><?= $j['bloque_le'] ? 'Débloquer' : 'Bloquer' ?></button>
      <p class="aide">Un compte bloqué ne peut plus se connecter, jouer, recharger ni retirer. Son solde est conservé.</p>
    </form>
  </section>
</div>

<div class="deux">
  <section class="carte">
    <h2>Envoyer une notification à <?= e($j['nom']) ?></h2>
    <form class="fadm" method="post" action="joueur.php?id=<?= (int) $id ?>">
      <?= csrf_champ() ?><input type="hidden" name="action" value="notification">
      <label>Titre<input class="champ" name="titre" maxlength="80" required></label>
      <label>Message<textarea class="champ" name="message" maxlength="<?= MESSAGE_MAX ?>" rows="3" required></textarea></label>
      <p class="err" role="alert"><?= e($erreurNotif) ?></p>
      <button class="btn btn-noir" type="submit">Envoyer</button>
    </form>
  </section>
  <section class="carte">
    <h2>Support</h2>
    <?php $nbMsg = stat_sql('SELECT COUNT(*) FROM support_messages WHERE user_id = ?', [$id]); $nbNonLus = stat_sql("SELECT COUNT(*) FROM support_messages WHERE user_id = ? AND auteur = 'joueur' AND lu_le IS NULL", [$id]); ?>
    <p style="margin:0 0 12px;font-weight:700"><?= $nbMsg ? $nbMsg . ' message(s) échangé(s)' . ($nbNonLus ? ', dont ' . $nbNonLus . ' non lu(s)' : '') : 'Aucun échange avec ce joueur.' ?></p>
    <a class="btn btn-noir" href="support.php?joueur=<?= (int) $id ?>"><?= $nbMsg ? 'Ouvrir la conversation' : 'Écrire au joueur' ?></a>
  </section>
</div>

<section class="carte">
  <h2>Cashback, bonus et corrections</h2>
  <?php if (!$mouvements): ?><p class="vide">Aucun.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Date</th><th>Type</th><th class="n">Montant</th><th>Motif</th><th>Par</th><th class="n">Solde après</th></tr></thead>
    <tbody><?php foreach ($mouvements as $m): ?>
      <tr><td><?= e(date_fr($m['cree_le'])) ?></td><td><?= e(TYPES_MOUVEMENT[$m['type']] ?? $m['type']) ?></td><td class="n <?= (int) $m['montant'] > 0 ? 'vplus' : 'vmoins' ?>"><?= e(signe_cfa((int) $m['montant'])) ?></td><td><?= e($m['motif']) ?></td><td><?= e($m['admin_nom'] ?? '—') ?></td><td class="n"><?= e(f_cfa((int) $m['solde_apres'])) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <?php endif; ?>
</section>

<div class="deux">
  <section class="carte">
    <h2>Recharges</h2>
    <?php if (!$recharges): ?><p class="vide">Aucune.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack"><thead><tr><th>Date</th><th class="n">Montant</th><th>Statut</th></tr></thead><tbody>
      <?php foreach ($recharges as $r): ?><tr><td><?= e(date_fr($r['creee_le'])) ?></td><td class="n"><?= e(f_cfa((int) $r['montant'])) ?></td><td><?= badge_statut((string) $r['statut']) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>
  <section class="carte">
    <h2>Retraits</h2>
    <?php if (!$retraits): ?><p class="vide">Aucun.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack"><thead><tr><th>Date</th><th class="n">Montant</th><th>Statut</th></tr></thead><tbody>
      <?php foreach ($retraits as $r): ?><tr><td><?= e(date_fr($r['creee_le'])) ?></td><td class="n"><?= e(f_cfa((int) $r['montant'])) ?></td><td><?= badge_statut((string) $r['statut'], $r['rembourse_le'] !== null) ?></td></tr><?php endforeach; ?>
    </tbody></table></div>
    <?php endif; ?>
  </section>
</div>

<section class="carte">
  <h2>Dernières parties</h2>
  <?php if (!$parties): ?><p class="vide">Aucune partie.</p><?php else: ?>
  <div class="tab-wrap"><table class="t stack">
    <thead><tr><th>Date</th><th>Joueur</th><th>Robot</th><th class="n">Mise</th><th>Résultat</th><th class="n">Variation</th><th class="n">Solde après</th></tr></thead>
    <tbody><?php foreach ($parties as $p): ?>
      <tr><td><?= e(date_fr($p['jouee_le'])) ?></td><td><?= e($NOM[$p['choix']] ?? $p['choix']) ?></td><td><?= e($NOM[$p['robot']] ?? $p['robot']) ?></td><td class="n"><?= e(f_cfa((int) $p['mise'])) ?></td><td><?= e($RES[$p['resultat']] ?? $p['resultat']) ?></td><td class="n <?= (int) $p['variation'] > 0 ? 'vplus' : 'vmoins' ?>"><?= e(signe_cfa((int) $p['variation'])) ?></td><td class="n"><?= e(f_cfa((int) $p['solde_apres'])) ?></td></tr>
    <?php endforeach; ?></tbody>
  </table></div>
  <p style="margin:12px 0 0"><a class="btn btn-blanc btn-petit" href="parties.php?joueur=<?= (int) $id ?>">Toutes ses parties</a></p>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
