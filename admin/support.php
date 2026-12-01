<?php
/** Support : conversations avec les joueurs, réponses de l'administrateur. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

$admin = exiger_admin();
$joueurId = (int) ($_GET['joueur'] ?? 0);
$erreur = '';

if ($joueurId > 0) {
    $req = db()->prepare('SELECT id, nom, telephone, solde, bloque_le FROM users WHERE id = ?');
    $req->execute([$joueurId]);
    $j = $req->fetch();
    if (!$j) {
        http_response_code(404);
        exit('Joueur introuvable.');
    }
    if (est_post()) {
        csrf_exiger();
        try {
            support_envoyer($joueurId, 'admin', (string) ($_POST['message'] ?? ''), (int) $admin['id']);
            rediriger('support.php?joueur=' . $joueurId . '#fin');
        } catch (InvalidArgumentException $e) {
            $erreur = $e->getMessage();
        }
    }
    $messages = support_conversation($joueurId, 200);
    support_marquer_lus($joueurId, 'admin');

    admin_debut('Support · ' . $j['nom'], 'support', $admin);
    ?>
<section class="carte fiche-tete">
  <div><p style="margin:0;font-weight:800"><a href="joueur.php?id=<?= (int) $j['id'] ?>"><?= e($j['nom']) ?></a> · <?= e(tel_affichage($j['telephone'])) ?></p>
  <p class="aide" style="margin-top:4px">Solde : <?= e(f_cfa((int) $j['solde'])) ?><?= $j['bloque_le'] ? ' · compte bloqué' : '' ?></p></div>
  <a class="btn btn-blanc btn-petit" href="support.php">← Toutes les conversations</a>
</section>
<section class="carte">
  <div class="fil">
    <?php if (!$messages): ?><p class="vide">Aucun message. Tu peux écrire le premier.</p><?php endif; ?>
    <?php foreach ($messages as $m): ?>
      <div class="bulle <?= e($m['auteur']) ?>"><p><?= texte_html($m['message']) ?></p>
      <small><?= $m['auteur'] === 'admin' ? 'Toi' : e($j['nom']) ?> · <?= e(date_fr($m['cree_le'])) ?><?= $m['auteur'] === 'admin' ? ($m['lu_le'] ? ' · Lu' : ' · Pas encore lu') : '' ?></small></div>
    <?php endforeach; ?>
    <span id="fin"></span>
  </div>
  <form class="fadm" method="post" action="support.php?joueur=<?= (int) $joueurId ?>" style="margin-top:14px">
    <?= csrf_champ() ?>
    <label>Ta réponse<textarea class="champ" name="message" maxlength="<?= MESSAGE_MAX ?>" rows="3" required></textarea></label>
    <p class="err" role="alert"><?= e($erreur) ?></p>
    <button class="btn btn-noir" type="submit">Envoyer la réponse</button>
    <p class="aide">Le joueur voit ta réponse dans « Contacter le support », avec un compteur sur la cloche du jeu.</p>
  </form>
</section>
<?php
    admin_fin($admin, ['admin.js']);
    exit;
}

// Liste des conversations, la plus récente d'abord
$filtre = (string) ($_GET['filtre'] ?? 'tous');
$convs = db()->query(
    "SELECT u.id, u.nom, u.telephone,
            MAX(s.id) AS dernier_id, MAX(s.cree_le) AS derniere,
            SUM(CASE WHEN s.auteur = 'joueur' AND s.lu_le IS NULL THEN 1 ELSE 0 END) AS non_lus
     FROM support_messages s JOIN users u ON u.id = s.user_id
     GROUP BY u.id, u.nom, u.telephone ORDER BY dernier_id DESC LIMIT 200"
)->fetchAll();
if ($filtre === 'non_lus') {
    $convs = array_values(array_filter($convs, fn ($c) => (int) $c['non_lus'] > 0));
}
$apercu = db()->prepare('SELECT auteur, message FROM support_messages WHERE id = ?');

admin_debut('Support', 'support', $admin);
?>
<section class="carte">
  <form class="filtres" method="get">
    <label>Afficher<select class="champ" name="filtre">
      <option value="tous"<?= $filtre === 'tous' ? ' selected' : '' ?>>Toutes les conversations</option>
      <option value="non_lus"<?= $filtre === 'non_lus' ? ' selected' : '' ?>>Non lues</option>
    </select></label>
    <button class="btn btn-noir" type="submit">Filtrer</button>
  </form>
</section>
<section class="carte">
  <h2><?= count($convs) ?> conversation(s)</h2>
  <?php if (!$convs): ?><p class="vide">Aucun message de joueur pour l’instant.</p><?php else: ?>
  <div class="convs">
    <?php foreach ($convs as $c): $apercu->execute([$c['dernier_id']]); $d = $apercu->fetch(); ?>
      <a class="conv<?= (int) $c['non_lus'] ? ' nonlu' : '' ?>" href="support.php?joueur=<?= (int) $c['id'] ?>">
        <b><?= e($c['nom']) ?> <?= (int) $c['non_lus'] ? badge($c['non_lus'] . ' non lu(s)', 'mauvais') : '' ?></b>
        <small><?= e(date_fr($c['derniere'])) ?></small>
        <p class="apercu"><?= $d['auteur'] === 'admin' ? 'Toi : ' : '' ?><?= e(mb_substr(str_replace("\n", ' ', $d['message']), 0, 140)) ?></p>
      </a>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>
<?php admin_fin($admin, ['admin.js']);
