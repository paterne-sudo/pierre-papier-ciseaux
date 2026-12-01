<?php
/**
 * Ma caisse : fonds de roulement de la plateforme, mes gains, retraits vers mon Mobile Money.
 * Les calculs sont dans app/caisse.php.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$erreurs = ['apport' => '', 'retrait' => ''];
$action = (string) ($_POST['action'] ?? '');

if (est_post() && $action === 'verifier') {
    csrf_exiger();
    $id = (int) ($_POST['id'] ?? 0);
    $depot = admin_depot_trouver($id);
    if ($depot && $depot['fedapay_id'] !== null && !in_array($depot['statut'], ['ok', 'approved'], true)) {
        try {
            $depot = admin_depot_synchroniser((string) $depot['fedapay_id']);
            flash('ok', 'Dépôt #' . $id . ' vérifié chez FedaPay : ' . ($depot['statut'] === 'approved' ? 'payé, ajouté à la caisse' : $depot['statut']) . '.');
        } catch (Throwable $e) {
            flash('erreur', 'FedaPay ne répond pas : ' . $e->getMessage());
        }
        rediriger('caisse.php');
    }
    $f = admin_retrait_trouver($id);
    if ($f && !admin_retrait_termine($f)) {
        try {
            $f = admin_retrait_synchroniser($f);
            flash('ok', 'Retrait #' . $f['id'] . ' vérifié chez FedaPay : ' . $f['statut'] . '.');
        } catch (Throwable $e) {
            flash('erreur', 'FedaPay ne répond pas : ' . $e->getMessage());
        }
    }
    rediriger('caisse.php');
} elseif (est_post() && isset($erreurs[$action])) {
    csrf_exiger();
    $montant = abs((int) ($_POST['montant'] ?? 0));
    if (!admin_mdp_correct($admin, (string) ($_POST['mot_de_passe'] ?? ''))) {
        $erreurs[$action] = 'Mot de passe administrateur incorrect.';
    } else {
        try {
            if ($action === 'apport' && ($_POST['mode'] ?? '') === 'manuel') {
                $solde = caisse_mouvement((int) $admin['id'], $montant, (string) ($_POST['motif'] ?? ''));
                flash('ok', 'Caisse alimentée de ' . f_cfa($montant) . '. Elle contient maintenant ' . f_cfa($solde) . '.');
            } elseif ($action === 'apport') {
                // Dépôt par Mobile Money : paiement FedaPay, la caisse est créditée une fois le paiement confirmé
                $tel = tel_normaliser((string) ($_POST['telephone'] ?? ''));
                if ($tel === null) {
                    throw new InvalidArgumentException('Numéro Mobile Money invalide (ex. : 01 97 00 00 00).');
                }
                $depotId = admin_depot_creer((int) $admin['id'], $montant, $tel);
                admin_journal((int) $admin['id'], 'fonds_depot', "Dépôt #$depotId : $montant F depuis " . tel_affichage($tel));
                if (fedapay_mode() === 'simulation') {
                    rediriger('caisse-retour.php?simulation=' . $depotId);
                }
                try {
                    [$fedapayId, $urlPaiement] = fedapay_creer_paiement(
                        $montant,
                        'Dépôt caisse Pierre Papier Ciseaux #' . $depotId,
                        rtrim((string) config('app_url'), '/') . '/admin/caisse-retour.php',
                        [
                            'firstname'    => (string) $admin['nom'],
                            'lastname'     => 'Administratrice',
                            'phone_number' => ['number' => '+229' . $tel, 'country' => 'bj'],
                        ]
                    );
                    admin_depot_lier($depotId, $fedapayId);
                    rediriger($urlPaiement);
                } catch (Throwable $e) {
                    journal("Dépôt caisse #$depotId : " . $e->getMessage());
                    admin_depot_statut($depotId, 'error');
                    throw new InvalidArgumentException('Le service de paiement ne répond pas. Réessaie dans un instant.' . (config('env') === 'dev' ? ' (' . $e->getMessage() . ')' : ''));
                }
            } elseif (($_POST['mode'] ?? '') === 'manuel') {
                $solde = caisse_mouvement((int) $admin['id'], -$montant, 'Retrait fait depuis FedaPay' . (trim((string) ($_POST['motif'] ?? '')) !== '' ? ' — ' . trim((string) $_POST['motif']) : ''));
                flash('ok', 'Retrait de ' . f_cfa($montant) . ' enregistré. La caisse contient maintenant ' . f_cfa($solde) . '.');
            } else {
                $tel = tel_normaliser((string) ($_POST['telephone'] ?? ''));
                if ($tel === null) {
                    throw new InvalidArgumentException('Numéro Mobile Money invalide (ex. : 01 97 00 00 00).');
                }
                $f = admin_retrait_demander((int) $admin['id'], $montant, $tel);
                match ($f['statut']) {
                    FEDAPAY_PAYOUT_ENVOYE => flash('ok', f_cfa($montant) . ' envoyés sur ' . tel_affichage($tel) . '.'),
                    FEDAPAY_PAYOUT_ECHEC  => flash('erreur', 'L’envoi a échoué (FedaPay a refusé ou le solde FedaPay est insuffisant). L’argent est resté dans la caisse.'),
                    default               => flash('ok', 'Retrait de ' . f_cfa($montant) . ' en cours d’envoi. Clique sur « Vérifier » dans l’historique pour suivre.'),
                };
            }
            rediriger('caisse.php');
        } catch (InvalidArgumentException $e) {
            $erreurs[$action] = $e->getMessage();
        }
    }
}

$d = caisse_detail();
$miseMax = (int) config('jeu.mise_max', 50000);
$telDefaut = (string) ($_POST['telephone'] ?? '');
if ($telDefaut === '') {
    $dernier = db()->query("SELECT telephone FROM fonds WHERE telephone IS NOT NULL ORDER BY id DESC LIMIT 1")->fetchColumn();
    $telDefaut = $dernier ? (string) $dernier : (string) config('admin.telephone', '');
}
$historique = db()->query('SELECT * FROM fonds ORDER BY id DESC LIMIT 30')->fetchAll();
$champMdp = '<label>Ton mot de passe administrateur<span class="pwd"><input class="champ" name="mot_de_passe" type="password" autocomplete="current-password" required>' . bouton_oeil() . '</span></label>';

admin_debut('Ma caisse', 'caisse', $admin);
?>
<?php if ($d['caisse'] < $miseMax): ?>
  <p class="alerte"><?= $d['caisse'] <= 0
      ? 'La caisse est vide : aucune partie ne peut être jouée tant que tu ne l’as pas alimentée.'
      : 'La caisse (' . e(f_cfa($d['caisse'])) . ') est plus petite que la mise maximum (' . e(f_cfa($miseMax)) . ') : les mises plus grosses que la caisse sont refusées.' ?></p>
<?php endif; ?>

<div class="hero">
  <div class="tuile tuile-<?= $d['caisse'] > 0 ? 'neutre' : 'mauvais' ?>"><span class="tl">Caisse (fonds de roulement)</span><b><?= e(f_cfa($d['caisse'])) ?></b><small>Dont ton capital <?= e(f_cfa($d['capital'])) ?> et tes gains pas encore retirés <?= e(f_cfa($d['gains_a_retirer'])) ?></small></div>
  <div class="tuile tuile-<?= $d['gains'] >= 0 ? 'bon' : 'mauvais' ?>"><span class="tl">Mes gains depuis le début</span><b><?= e(signe_cfa($d['gains'])) ?></b><small>Ce que la plateforme t’a rapporté (détail plus bas)</small></div>
  <div class="tuile tuile-info"><span class="tl">Déjà retiré</span><b><?= e(f_cfa($d['retire'])) ?></b><small><?= $d['en_cours'] ? e(f_cfa($d['en_cours'])) . ' en cours d’envoi · ' : '' ?>Apporté au total : <?= e(f_cfa($d['apports'])) ?></small></div>
</div>

<div class="deux">
  <section class="carte">
    <h2>Retirer mes fonds</h2>
    <p class="aide" style="margin-bottom:12px">Tu peux retirer <b><?= e(f_cfa(max(0, $d['caisse']))) ?></b> au maximum, dont <b><?= e(f_cfa($d['gains_a_retirer'])) ?></b> de gains. Au-delà de tes gains, tu reprends une partie de ton capital.
      Garde de l’argent dans la caisse : une mise n’est acceptée que si la caisse peut payer le gain du joueur.</p>
    <div class="quick" style="margin:0 0 10px;display:flex;gap:8px;flex-wrap:wrap">
      <?php if ($d['gains_a_retirer'] > 0): ?><button class="btn btn-blanc btn-petit" type="button" data-remplir="<?= (int) $d['gains_a_retirer'] ?>">Tous mes gains (<?= e(f_cfa($d['gains_a_retirer'])) ?>)</button><?php endif; ?>
    </div>
    <form class="fadm" method="post" action="caisse.php" data-confirmer="Retirer cet argent de la caisse ?">
      <?= csrf_champ() ?><input type="hidden" name="action" value="retrait">
      <div class="ligne">
        <label>Montant (F)<input class="champ" id="montantRetrait" name="montant" type="number" min="1" step="1" inputmode="numeric" required value="<?= e((string) ($action === 'retrait' ? (int) ($_POST['montant'] ?? 0) : '')) ?>"></label>
        <label>Mon numéro Mobile Money<input class="champ" name="telephone" inputmode="tel" autocomplete="tel" placeholder="01 97 00 00 00" value="<?= e($telDefaut) ?>"></label>
      </div>
      <label>Comment<select class="champ" name="mode">
        <option value="fedapay">Envoyer sur mon Mobile Money (par FedaPay)</option>
        <option value="manuel">Je l’ai déjà retiré moi-même depuis FedaPay (enregistrer seulement)</option>
      </select></label>
      <?= $champMdp ?>
      <p class="err" role="alert"><?= e($erreurs['retrait']) ?></p>
      <button class="btn btn-vert" type="submit">Retirer</button>
    </form>
  </section>

  <section class="carte">
    <h2>D’où viennent mes gains</h2>
    <div class="tab-wrap"><table class="t">
      <tbody>
        <tr><td>Mises perdues par les joueurs</td><td class="n vplus"><?= e(signe_cfa($d['defaites'])) ?></td></tr>
        <tr><td>Égalités (moitié de la mise)</td><td class="n vplus"><?= e(signe_cfa($d['egalites'])) ?></td></tr>
        <tr><td>Gains payés aux joueurs</td><td class="n vmoins"><?= e(signe_cfa(-$d['victoires'])) ?></td></tr>
        <tr><td>Cashback et bonus offerts</td><td class="n vmoins"><?= e(signe_cfa(-$d['offert'])) ?></td></tr>
        <?php if ($d['ajustements']): ?><tr><td>Corrections et ajustements sur les soldes</td><td class="n <?= $d['ajustements'] > 0 ? 'vmoins' : 'vplus' ?>"><?= e(signe_cfa(-$d['ajustements'])) ?></td></tr><?php endif; ?>
        <tr><th>Mes gains</th><th class="n <?= $d['gains'] >= 0 ? 'vplus' : 'vmoins' ?>"><?= e(signe_cfa($d['gains'])) ?></th></tr>
      </tbody>
    </table></div>
    <p class="aide" style="margin-top:10px">Caisse = apports (<?= e(f_cfa($d['apports'])) ?>) − retraits (<?= e(f_cfa($d['retire'] + $d['en_cours'])) ?>) + mes gains (<?= e(signe_cfa($d['gains'])) ?>).</p>
  </section>
</div>

<div class="deux">
  <section class="carte">
    <h2 id="deposer">Déposer dans la caisse</h2>
    <p class="aide" style="margin-bottom:12px">Paie avec ton Mobile Money (MTN, Moov, Celtiis) sur la page sécurisée de FedaPay : l’argent arrive sur ton compte FedaPay et la caisse est créditée dès que FedaPay confirme le paiement. C’est dans la caisse que sont pris les gains des joueurs, le cashback et les bonus.</p>
    <form class="fadm" method="post" action="caisse.php">
      <?= csrf_champ() ?><input type="hidden" name="action" value="apport">
      <div class="ligne">
        <label>Montant (F)<input class="champ" name="montant" type="number" min="1" step="1" inputmode="numeric" required value="<?= e($action === 'apport' ? (string) (int) ($_POST['montant'] ?? 0) : '') ?>"></label>
        <label>Mon numéro Mobile Money<input class="champ" name="telephone" inputmode="tel" autocomplete="tel" placeholder="01 97 00 00 00" value="<?= e($telDefaut) ?>"></label>
      </div>
      <label>Comment<select class="champ" name="mode">
        <option value="fedapay">Payer maintenant avec mon Mobile Money (FedaPay)</option>
        <option value="manuel"<?= ($_POST['mode'] ?? '') === 'manuel' && $action === 'apport' ? ' selected' : '' ?>>J’ai déjà versé l’argent sur FedaPay autrement (enregistrer seulement)</option>
      </select></label>
      <label>Motif (facultatif pour un paiement)<input class="champ" name="motif" maxlength="200" placeholder="Ex. : mise de départ"></label>
      <?= $champMdp ?>
      <p class="err" role="alert"><?= e($erreurs['apport']) ?></p>
      <button class="btn btn-noir" type="submit">Déposer</button>
    </form>
  </section>

  <section class="carte">
    <h2>Mes apports et retraits</h2>
    <?php if (!$historique): ?><p class="vide">Rien pour l’instant. Commence par alimenter la caisse.</p><?php else: ?>
    <div class="tab-wrap"><table class="t stack">
      <thead><tr><th>Date</th><th>Mouvement</th><th class="n">Montant</th><th>Statut</th></tr></thead>
      <tbody><?php foreach ($historique as $h): $m = (int) $h['montant']; ?>
        <tr>
          <td><?= e(date_fr($h['cree_le'])) ?></td>
          <td><?= e(($m > 0 ? 'Dépôt : ' : 'Retrait : ') . $h['motif']) ?></td>
          <?php $compte = $m > 0 ? in_array($h['statut'], ['ok', 'approved'], true) : $h['statut'] !== FEDAPAY_PAYOUT_ECHEC; ?>
          <td class="n <?= !$compte ? 'vbarre' : ($m > 0 ? 'vplus' : 'vmoins') ?>"><?= e(signe_cfa($m)) ?></td>
          <td><?php if ($h['statut'] === 'ok'): ?><?= badge('Enregistré', 'neutre') ?>
            <?php elseif ($m > 0 && $h['statut'] === 'approved'): ?><?= badge('Payé', 'bon') ?>
            <?php elseif ($m > 0): ?><?= badge($h['statut'] === 'pending' ? 'Paiement en attente' : 'Non payé', $h['statut'] === 'pending' ? 'info' : 'mauvais') ?>
              <?php if ($h['statut'] === 'pending' && $h['fedapay_id'] !== null && fedapay_mode() !== 'simulation'): ?>
                <form method="post" style="display:inline"><?= csrf_champ() ?><input type="hidden" name="action" value="verifier"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn btn-blanc btn-petit" type="submit">Vérifier</button></form>
              <?php endif; ?>
            <?php elseif ($h['statut'] === FEDAPAY_PAYOUT_ECHEC): ?><?= badge('Échoué, resté en caisse', 'mauvais') ?>
            <?php else: ?><?= badge_statut((string) $h['statut']) ?>
              <?php if (!admin_retrait_termine($h) && fedapay_mode() !== 'simulation'): ?>
                <form method="post" style="display:inline"><?= csrf_champ() ?><input type="hidden" name="action" value="verifier"><input type="hidden" name="id" value="<?= (int) $h['id'] ?>"><button class="btn btn-blanc btn-petit" type="submit">Vérifier</button></form>
              <?php endif; ?>
            <?php endif; ?></td>
        </tr>
      <?php endforeach; ?></tbody>
    </table></div>
    <?php endif; ?>
  </section>
</div>
<?php admin_fin($admin, ['admin.js', 'mdp.js']);
