<?php
/**
 * Comptes joueurs : inscription, connexion, déconnexion.
 */
declare(strict_types=1);

function utilisateur(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $id = $_SESSION['uid'] ?? null;
    if (!$id) {
        return $cache = null;
    }
    $req = db()->prepare('SELECT id, nom, telephone, solde FROM users WHERE id = ?');
    $req->execute([$id]);
    $u = $req->fetch() ?: null;
    if ($u === null) {
        unset($_SESSION['uid']);
    } else {
        $u['solde'] = (int) $u['solde'];
    }
    return $cache = $u;
}

function exiger_connexion(): array
{
    $u = utilisateur();
    if ($u === null) {
        flash('info', 'Connecte-toi pour jouer.');
        rediriger('connexion.php');
    }
    return $u;
}

function ouvrir_session(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    unset($_SESSION['echecs_connexion'], $_SESSION['bloque_jusqua']);
}

function fermer_session(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

/**
 * Crée un compte. Renvoie [id, null] ou [null, message d'erreur].
 */
function inscrire(string $nom, string $telSaisi, string $motDePasse, bool $majeur): array
{
    $nom = trim(preg_replace('/\s+/u', ' ', $nom) ?? '');
    if (mb_strlen($nom) < 2 || mb_strlen($nom) > 24) {
        return [null, 'Entre ton nom ou un pseudo (2 à 24 caractères).'];
    }
    $tel = tel_normaliser($telSaisi);
    if ($tel === null) {
        return [null, 'Entre un numéro valide (8 ou 10 chiffres).'];
    }
    if (strlen($motDePasse) < 6) {
        return [null, 'Le mot de passe doit avoir au moins 6 caractères.'];
    }
    if (!$majeur) {
        return [null, 'Tu dois avoir 18 ans ou plus pour jouer.'];
    }
    $existe = db()->prepare('SELECT 1 FROM users WHERE telephone = ?');
    $existe->execute([$tel]);
    if ($existe->fetchColumn()) {
        return [null, 'Ce numéro a déjà un compte. Connecte-toi.'];
    }
    $req = db()->prepare('INSERT INTO users (nom, telephone, mot_de_passe, solde, cree_le) VALUES (?, ?, ?, 0, ?)');
    $req->execute([$nom, $tel, password_hash($motDePasse, PASSWORD_DEFAULT), db_maintenant()]);
    return [(int) db()->lastInsertId(), null];
}

/**
 * Vérifie numéro + mot de passe. Bloque 60 s après 5 échecs.
 * Renvoie [id, null] ou [null, message d'erreur].
 */
function connecter(string $telSaisi, string $motDePasse): array
{
    $bloque = (int) ($_SESSION['bloque_jusqua'] ?? 0);
    if ($bloque > time()) {
        return [null, 'Trop d’essais. Réessaie dans ' . ($bloque - time()) . ' secondes.'];
    }
    $tel = tel_normaliser($telSaisi);
    if ($tel === null) {
        return [null, 'Entre un numéro valide (8 ou 10 chiffres).'];
    }
    $req = db()->prepare('SELECT id, mot_de_passe FROM users WHERE telephone = ?');
    $req->execute([$tel]);
    $u = $req->fetch();
    if (!$u || !password_verify($motDePasse, $u['mot_de_passe'])) {
        $_SESSION['echecs_connexion'] = ($_SESSION['echecs_connexion'] ?? 0) + 1;
        if ($_SESSION['echecs_connexion'] >= 5) {
            $_SESSION['bloque_jusqua'] = time() + 60;
            $_SESSION['echecs_connexion'] = 0;
        }
        return [null, $u ? 'Mot de passe incorrect.' : 'Aucun compte avec ce numéro. Inscris-toi.'];
    }
    if (password_needs_rehash($u['mot_de_passe'], PASSWORD_DEFAULT)) {
        db()->prepare('UPDATE users SET mot_de_passe = ? WHERE id = ?')
            ->execute([password_hash($motDePasse, PASSWORD_DEFAULT), $u['id']]);
    }
    return [(int) $u['id'], null];
}
