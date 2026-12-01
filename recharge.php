<?php
/** Recharge du compte par Mobile Money : on crée le paiement chez FedaPay puis on envoie le joueur sur sa page de paiement. */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/recharges.php';

$u = exiger_connexion();
$min = (int) config('jeu.recharge_min', 100);
$max = (int) config('jeu.recharge_max', 500000);
$erreur = '';
$montant = 1000;
$tel = $u['telephone'];

if (est_post()) {
    csrf_exiger();
    $montant = (int) ($_POST['montant'] ?? 0);
    $telSaisi = (string) ($_POST['telephone'] ?? '');
    $telNorm = tel_normaliser($telSaisi);
    $tel = $telNorm ?? $telSaisi;

    if ($montant < $min) {
        $erreur = 'Montant minimum : ' . f_cfa($min) . '.';
    } elseif ($montant > $max) {
        $erreur = 'Montant maximum : ' . f_cfa($max) . '.';
    } elseif ($telNorm === null) {
        $erreur = 'Entre un numéro Mobile Money valide (8 ou 10 chiffres).';
    } elseif (($attente = limite_attente('recharge:user:' . $u['id'])) > 0) {
        $erreur = 'Trop de demandes de recharge. Réessaie dans ' . duree_lisible($attente) . '.';
    } else {
        limite_compter('recharge:user:' . $u['id'], (int) config('jeu.recharges_par_heure', 10), 3600, 3600);
        $rechargeId = recharge_creer((int) $u['id'], $montant, $telNorm);

        if (fedapay_mode() === 'simulation') {
            rediriger('paiement-simule.php?r=' . $rechargeId);
        }
        try {
            [$fedapayId, $urlPaiement] = fedapay_creer_paiement(
                $montant,
                'Recharge Pierre Papier Ciseaux #' . $rechargeId,
                rtrim((string) config('app_url'), '/') . '/recharge-retour.php',
                [
                    'firstname'    => $u['nom'],
                    'lastname'     => 'Joueur #' . $u['id'],
                    'phone_number' => ['number' => '+229' . $telNorm, 'country' => 'bj'],
                ]
            );
            recharge_lier_fedapay($rechargeId, $fedapayId);
            rediriger($urlPaiement);
        } catch (Throwable $e) {
            journal("Recharge #$rechargeId : " . $e->getMessage());
            recharge_appliquer_statut($rechargeId, 'error');
            $erreur = 'Le service de paiement ne répond pas. Réessaie dans un instant.';
            if (config('env') === 'dev') {
                $erreur .= ' (' . $e->getMessage() . ')';
            }
        }
    }
}

page_debut('Recharger', 'page-recharge');
?>
<main class="page recharge">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <h1 class="ttl">Recharger mon compte</h1>
  <?= messages_flash() ?>
  <p class="cur">Solde actuel : <b><?= e(f_cfa($u['solde'])) ?></b></p>

  <form class="form" id="fRecharge" method="post" action="recharge.php" novalidate>
    <?= csrf_champ() ?>
    <div>
      <p class="step">1. Montant</p>
      <div class="quick" id="rQuick" style="margin:0 0 8px">
        <?php foreach ([500, 1000, 2000, 5000] as $v): ?><button type="button" data-v="<?= $v ?>"><?= e(number_format($v, 0, ',', ' ')) ?></button><?php endforeach; ?>
      </div>
      <label class="amount"><input type="number" id="rAmt" name="montant" min="<?= $min ?>" max="<?= $max ?>" step="100" value="<?= (int) $montant ?>" inputmode="numeric" aria-label="Montant de la recharge"><span>F</span></label>
    </div>
    <div>
      <p class="step">2. Numéro Mobile Money</p>
      <span class="tel"><span>+229</span><input name="telephone" type="tel" inputmode="numeric" autocomplete="tel-national" value="<?= e($tel) ?>" aria-label="Numéro Mobile Money"></span>
    </div>
    <div>
      <p class="step">3. Paiement sécurisé</p>
      <div class="opsinfo">
        <span><i style="--c:#ffcb05;--t:#1b1b1b">M</i>MTN MoMo</span>
        <span><i style="--c:#0b5fae">M</i>Moov Money</span>
        <span><i style="--c:#7a2c8f">C</i>Celtiis Cash</span>
      </div>
    </div>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" id="pay" type="submit">Payer <?= e(f_cfa($montant)) ?></button>
    <p class="fine">Tu choisis ton opérateur et valides avec ton code secret sur la page de paiement FedaPay. <?= fedapay_mode() === 'live' ? '' : 'Mode test : aucun argent réel n’est débité.' ?></p>
  </form>
</main>
<?php page_fin(['commun.js', 'recharge.js']);
