<?php
/** Retrait des gains vers le Mobile Money du joueur (numéro du compte uniquement, confirmation par mot de passe). */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';
require RACINE . '/app/retraits.php';

$u = exiger_connexion();
$min = (int) config('jeu.retrait_min', 500);
$max = (int) config('jeu.retrait_max', 200000);
$erreur = '';
$montant = min(max($min, $u['solde']), $max);

if (est_post()) {
    csrf_exiger();
    $montant = (int) ($_POST['montant'] ?? 0);
    if ($erreurMdp = verifier_mdp_joueur($u, (string) ($_POST['mot_de_passe'] ?? ''))) {
        $erreur = $erreurMdp;
    } else {
        try {
            $retraitId = retrait_demander((int) $u['id'], $montant, $u['telephone']);
            retrait_envoyer($retraitId, $u);
            rediriger('retrait-suivi.php?r=' . $retraitId);
        } catch (InvalidArgumentException $e) {
            $erreur = $e->getMessage();
        }
    }
}

$peutRetirer = $u['solde'] >= $min;
$resteAMiser = mise_restante_avant_retrait((int) $u['id']);
page_debut('Retirer mes gains', 'page-retrait');
?>
<main class="page recharge retrait">
  <?= barre_retour('jeu.php', 'Retour au jeu') ?>
  <h1 class="ttl">Retirer mes gains</h1>
  <?= messages_flash() ?>
  <p class="cur">Solde disponible : <b><?= e(f_cfa($u['solde'])) ?></b></p>

  <?php if (!$peutRetirer): ?>
    <section class="result">
      <h1>Pas encore assez</h1>
      <p>Le retrait minimum est de <?= e(f_cfa($min)) ?>. Continue à jouer pour atteindre ce montant.</p>
      <a class="play" href="jeu.php">Retour au jeu</a>
    </section>
  <?php elseif ($resteAMiser > 0): ?>
    <section class="result">
      <h1>Encore un peu de jeu</h1>
      <p>Pour retirer, tes recharges et les cadeaux reçus (cashback, bonus) doivent d’abord être joués au moins une fois.</p>
      <p>Il te reste <b><?= e(f_cfa($resteAMiser)) ?></b> à miser.</p>
      <a class="play" href="jeu.php">Jouer</a>
    </section>
  <?php else: ?>
  <form class="form" id="fRetrait" method="post" action="retrait.php" novalidate>
    <?= csrf_champ() ?>
    <div>
      <p class="step">1. Montant à retirer</p>
      <div class="quick" id="rQuick" style="margin:0 0 8px">
        <?php foreach ([1000, 5000, 10000] as $v): ?><button type="button" data-v="<?= $v ?>"><?= e(number_format($v, 0, ',', ' ')) ?></button><?php endforeach; ?>
        <button type="button" data-v="<?= (int) min($u['solde'], $max) ?>">Tout</button>
      </div>
      <label class="amount"><input type="number" id="rAmt" name="montant" min="<?= $min ?>" max="<?= (int) min($u['solde'], $max) ?>" step="100" value="<?= (int) $montant ?>" inputmode="numeric" aria-label="Montant à retirer"><span>F</span></label>
    </div>
    <div>
      <p class="step">2. Envoyé sur ton numéro</p>
      <p class="numfixe"><?= e(tel_affichage($u['telephone'])) ?></p>
      <p class="fine" style="text-align:left">Pour ta sécurité, l’argent est envoyé uniquement sur le numéro de ton compte (MTN MoMo ou Moov Money).</p>
    </div>
    <div>
      <p class="step">3. Confirme avec ton mot de passe</p>
      <span class="pwd"><input class="inp" name="mot_de_passe" type="password" autocomplete="current-password" aria-label="Mot de passe" required><?= bouton_oeil() ?></span>
    </div>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="play" id="pay" data-libelle="Retirer" type="submit">Retirer <?= e(f_cfa($montant)) ?></button>
    <p class="fine">Retrait de <?= e(f_cfa($min)) ?> à <?= e(f_cfa($max)) ?>. <?= fedapay_mode() === 'live' ? '' : 'Mode test : aucun argent réel n’est envoyé.' ?></p>
  </form>
  <?php endif; ?>
</main>
<?php page_fin(['commun.js', 'recharge.js', 'mdp.js']);
