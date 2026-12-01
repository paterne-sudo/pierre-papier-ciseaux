<?php
/**
 * Morceaux de HTML communs à toutes les pages.
 */
declare(strict_types=1);

function page_debut(string $titre, string $classe = ''): void
{
    $v = '?v=' . (string) @filemtime(RACINE . '/assets/css/app.css');
    ?><!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="theme-color" content="#ffd23f">
<title><?= e($titre) ?> · Pierre Papier Ciseaux</title>
<link rel="icon" href="assets/img/mains/pierre.webp">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Lilita+One&family=Baloo+2:wght@600;800&family=Nunito:wght@700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="assets/css/app.css<?= e($v) ?>">
</head>
<body class="<?= e($classe) ?>">
<?php
}

function page_fin(array $scripts = []): void
{
    if (($moi = utilisateur()) !== null) {
        // joueur connecté : cloche à jour et sonnerie des notifications (instantanée si Pusher est configuré)
        $balise = temps_reel_balise(['private-joueurs', 'private-joueur-' . $moi['id']], 'api/temps-reel.php');
        if ($balise !== '') {
            echo $balise;
            $scripts[] = 'vendor/pusher.min.js';
        }
        $scripts[] = 'notif.js';
    }
    foreach ($scripts as $s) {
        $v = '?v=' . (string) @filemtime(RACINE . '/assets/js/' . $s);
        echo '<script src="assets/js/' . e($s) . e($v) . '" defer></script>' . "\n";
    }
    echo "</body>\n</html>\n";
}

function marque(): string
{
    return '<a class="brand" href="index.php"><i><img src="assets/img/mains/pierre.webp" alt=""></i>Pierre Papier Ciseaux</a>';
}

function barre_retour(string $lien, string $libelle): string
{
    return '<div class="bar"><a class="back" href="' . e($lien) . '" aria-label="' . e($libelle) . '">'
        . '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>'
        . '</a>' . marque() . '</div>';
}

function messages_flash(): string
{
    $html = '';
    foreach (flashs() as $f) {
        $html .= '<p class="flash flash-' . e($f['type']) . '" role="status">' . e($f['message']) . '</p>';
    }
    return $html;
}

/** Bouton œil placé dans un champ mot de passe (voir assets/js/mdp.js). */
function bouton_oeil(): string
{
    return '<button type="button" class="eye" aria-pressed="false" aria-label="Afficher le mot de passe">'
        . '<svg class="ouvert" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>'
        . '<svg class="ferme" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.6 10.6 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.1M6.6 6.6C3.7 8.4 2 12 2 12s3.6 7 10 7a9.8 9.8 0 0 0 5.4-1.6"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>'
        . '</button>';
}
