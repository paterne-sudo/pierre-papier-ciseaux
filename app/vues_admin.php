<?php
/**
 * Gabarit des pages d'administration (menu latéral sur ordinateur, barre défilante sur téléphone).
 */
declare(strict_types=1);

const MENU_ADMIN = [
    'index'     => ['Tableau de bord', 'index.php'],
    'caisse'    => ['Ma caisse', 'caisse.php'],
    'joueurs'   => ['Joueurs', 'joueurs.php'],
    'recharges' => ['Recharges', 'recharges.php'],
    'retraits'  => ['Retraits', 'retraits.php'],
    'parties'   => ['Parties', 'parties.php'],
    'support'   => ['Support', 'support.php'],
    'notifications' => ['Notifications', 'notifications.php'],
    'cashback'  => ['Cashback', 'cashback.php'],
    'journal'   => ['Journal', 'journal.php'],
    'admins'    => ['Mon compte', 'admins.php'],
];

function admin_debut(string $titre, string $actif, ?array $admin): void
{
    $v = fn (string $f) => '?v=' . (string) @filemtime(RACINE . '/assets/css/' . $f);
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($titre) ?> · Admin Pierre Papier Ciseaux</title>
<link rel="icon" href="../assets/img/mains/pierre.webp">
<link href="https://fonts.googleapis.com/css2?family=Baloo+2:wght@600;800&family=Nunito:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../assets/css/app.css<?= e($v('app.css')) ?>">
<link rel="stylesheet" href="../assets/css/admin.css<?= e($v('admin.css')) ?>">
</head>
<body class="admin">
<?php if ($admin): ?>
<div class="adm">
  <aside class="adm-side">
    <a class="adm-logo" href="index.php"><i><img src="../assets/img/mains/pierre.webp" alt=""></i><span>Admin<small>Pierre Papier Ciseaux</small></span></a>
    <nav class="adm-nav" aria-label="Administration">
      <?php $nonLus = support_non_lus_admin(); foreach (MENU_ADMIN as $cle => [$libelle, $lien]): ?>
        <a href="<?= e($lien) ?>"<?= $cle === $actif ? ' aria-current="page"' : '' ?>><?= e($libelle) ?><?php if ($cle === 'support' && $nonLus): ?><span class="nb"><?= $nonLus ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="adm-moi">
      <span><?= e($admin['nom']) ?> <small>Administrateur</small></span>
      <form method="post" action="deconnexion.php"><?= csrf_champ() ?><button type="submit">Se déconnecter</button></form>
    </div>
  </aside>
  <main class="adm-main">
    <h1 class="adm-titre"><?= e($titre) ?></h1>
    <?= messages_flash() ?>
<?php else: ?>
<main class="page auth">
<?php endif;
}

function admin_fin(?array $admin, array $scripts = []): void
{
    echo $admin ? "  </main>\n</div>\n" : "</main>\n";
    if ($admin) {
        // badge Support à jour et sonnerie quand un joueur écrit (instantanée si Pusher est configuré)
        $balise = temps_reel_balise(['private-admin'], 'temps-reel.php');
        if ($balise !== '') {
            echo $balise;
            $scripts[] = 'vendor/pusher.min.js';
        }
        $scripts[] = 'notif.js';
    }
    foreach ($scripts as $s) {
        echo '<script src="../assets/js/' . e($s) . '?v=' . (int) @filemtime(RACINE . '/assets/js/' . $s) . '" defer></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

/** Tuile de chiffre clé. $ton : neutre | bon | mauvais | info */
function tuile(string $libelle, string $valeur, string $detail = '', string $ton = 'neutre'): string
{
    return '<div class="tuile tuile-' . e($ton) . '"><span class="tl">' . e($libelle) . '</span><b>' . e($valeur) . '</b>'
        . ($detail !== '' ? '<small>' . e($detail) . '</small>' : '') . '</div>';
}

/** Grande tuile cliquable (haut du tableau de bord). */
function tuile_lien(string $lien, string $libelle, string $valeur, string $detail, string $ton): string
{
    return '<a class="tuile tuile-' . e($ton) . '" href="' . e($lien) . '"><span class="tl">' . e($libelle) . '</span><b>' . e($valeur) . '</b><small>' . e($detail) . '</small></a>';
}

function badge(string $texte, string $ton = 'neutre'): string
{
    return '<span class="badge badge-' . e($ton) . '">' . e($texte) . '</span>';
}

function badge_statut(string $statut, bool $rembourse = false): string
{
    return match ($statut) {
        'approved', 'sent' => badge($statut === 'sent' ? 'Envoyé' : 'Payée', 'bon'),
        'pending'          => badge('En attente', 'info'),
        'started', 'processing' => badge('En cours', 'info'),
        'failed'           => badge($rembourse ? 'Échoué · remboursé' : 'Échoué', 'mauvais'),
        'canceled'         => badge('Annulée', 'neutre'),
        'declined'         => badge('Refusée', 'mauvais'),
        default            => badge($statut, 'neutre'),
    };
}

function liens_pagination(int $page, int $pages, array $params = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $lien = fn (int $p) => '?' . http_build_query(array_merge($params, ['page' => $p]));
    $html = '<nav class="pagin" aria-label="Pages">';
    if ($page > 1) {
        $html .= '<a href="' . e($lien($page - 1)) . '">← Précédent</a>';
    }
    $html .= '<span>Page ' . $page . ' / ' . $pages . '</span>';
    if ($page < $pages) {
        $html .= '<a href="' . e($lien($page + 1)) . '">Suivant →</a>';
    }
    return $html . '</nav>';
}

function signe_cfa(int $montant): string
{
    return ($montant > 0 ? '+' : ($montant < 0 ? '−' : '')) . f_cfa(abs($montant));
}
