<?php
/**
 * Petites fonctions utilisées partout : échappement, CSRF, redirections, formats.
 */
declare(strict_types=1);

/** Échappe un texte avant de l'afficher dans le HTML (protège contre le XSS). */
function e($texte): string
{
    return htmlspecialchars((string) $texte, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Montant lisible : 12500 → « 12 500 F ». */
function f_cfa(int $montant): string
{
    return number_format($montant, 0, ',', "\u{202F}") . "\u{00A0}F";
}

function rediriger(string $url): never
{
    header('Location: ' . $url, true, 303);
    exit;
}

function est_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/* ---------- Protection CSRF ---------- */

function csrf_jeton(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_champ(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_jeton()) . '">';
}

function csrf_valide(?string $jeton): bool
{
    return is_string($jeton) && $jeton !== '' && hash_equals(csrf_jeton(), $jeton);
}

function csrf_exiger(): void
{
    if (!csrf_valide($_POST['csrf'] ?? null)) {
        http_response_code(400);
        exit('Session expirée. Recharge la page et réessaie.');
    }
}

/* ---------- Messages d'une page à l'autre ---------- */

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function flashs(): array
{
    $liste = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $liste;
}

/* ---------- Téléphone béninois ---------- */

/**
 * Garde seulement les chiffres et retire l'indicatif 229.
 * Accepte les anciens numéros à 8 chiffres et les nouveaux à 10 chiffres (01 XX XX XX XX).
 */
function tel_normaliser(string $saisie): ?string
{
    $chiffres = preg_replace('/\D+/', '', $saisie) ?? '';
    if (str_starts_with($chiffres, '00229')) {
        $chiffres = substr($chiffres, 5);
    } elseif (str_starts_with($chiffres, '229') && strlen($chiffres) > 10) {
        $chiffres = substr($chiffres, 3);
    }
    return (strlen($chiffres) === 8 || strlen($chiffres) === 10) ? $chiffres : null;
}

function tel_affichage(string $tel): string
{
    return '+229 ' . trim(chunk_split($tel, 2, ' '));
}

/* ---------- Réponses JSON (pour l'API du jeu) ---------- */

function json_reponse(array $donnees, int $code = 200): never
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($donnees, JSON_UNESCAPED_UNICODE);
    exit;
}

function journal(string $message): void
{
    $ligne = '[' . date('c') . '] ' . $message . PHP_EOL;
    @file_put_contents(RACINE . '/storage/journal.log', $ligne, FILE_APPEND | LOCK_EX);
}
