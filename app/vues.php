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
