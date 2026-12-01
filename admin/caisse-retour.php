<?php
/**
 * Retour après le paiement FedaPay d'un dépôt dans la caisse : ?id=<id FedaPay>&status=...
 * On ne croit PAS le statut de l'adresse : on relit le paiement chez FedaPay avant de créditer la caisse.
 * En mode simulation (dev), cette page affiche aussi la fausse page de paiement.
 */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();

if (isset($_GET['simulation']) || isset($_POST['simulation'])) {
    if (fedapay_mode() !== 'simulation') {
        http_response_code(404);
        exit('Page indisponible.');
    }
    $depot = admin_depot_trouver((int) ($_GET['simulation'] ?? $_POST['simulation'] ?? 0));
    if (!$depot) {
        http_response_code(404);
        exit('Dépôt introuvable.');
    }
    if (est_post()) {
        csrf_exiger();
        $depot = admin_depot_statut((int) $depot['id'], ($_POST['choix'] ?? '') === 'payer' ? 'approved' : 'canceled', (int) $depot['montant']);
    } else {
        admin_debut('Paiement (simulation)', 'caisse', $admin);
        ?>
        <section class="carte" style="max-width:520px">
          <h2>Paiement simulé</h2>
          <p>Dépôt de <b><?= e(f_cfa((int) $depot['montant'])) ?></b> depuis le <?= e(tel_affichage((string) $depot['telephone'])) ?>.</p>
          <p class="aide">Mode développement : en ligne, tu verras ici la page de paiement FedaPay (MTN MoMo, Moov Money, Celtiis Cash).</p>
          <form method="post" class="fadm" style="margin-top:12px">
            <?= csrf_champ() ?><input type="hidden" name="simulation" value="<?= (int) $depot['id'] ?>">
            <button class="btn btn-vert" name="choix" value="payer" type="submit">Confirmer le paiement</button>
            <button class="btn btn-blanc" name="choix" value="annuler" type="submit">Annuler</button>
          </form>
        </section>
        <?php
        admin_fin($admin, ['admin.js']);
        exit;
    }
} else {
    $fedapayId = preg_replace('/[^A-Za-z0-9_-]/', '', (string) ($_GET['id'] ?? ''));
    $depot = $fedapayId !== '' ? admin_depot_par_fedapay($fedapayId) : null;
    if ($depot) {
        try {
            $depot = admin_depot_synchroniser($fedapayId);
        } catch (Throwable $e) {
            journal('Retour dépôt caisse ' . $fedapayId . ' : ' . $e->getMessage());
            flash('erreur', 'FedaPay ne répond pas pour l’instant. Le dépôt sera vérifié automatiquement (ou clique sur « Vérifier » dans l’historique).');
            rediriger('caisse.php');
        }
    }
}

if (!$depot) {
    flash('erreur', 'Dépôt introuvable.');
} elseif ($depot['statut'] === 'approved') {
    flash('ok', 'Paiement reçu : ' . f_cfa((int) $depot['montant']) . ' ajoutés à la caisse. Elle contient maintenant ' . f_cfa(caisse_solde()) . '.');
} elseif ($depot['statut'] === 'pending') {
    flash('ok', 'Paiement en attente de confirmation. La caisse sera créditée dès que FedaPay le confirme.');
} else {
    flash('erreur', 'Paiement non effectué (' . $depot['statut'] . ') : la caisse n’a pas changé.');
}
rediriger('caisse.php');
