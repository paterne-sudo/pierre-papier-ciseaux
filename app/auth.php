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
    $req = db()->prepare('SELECT id, nom, telephone, solde, bloque_le, notif_lue, cree_le FROM users WHERE id = ?');
    $req->execute([$id]);
    $u = $req->fetch() ?: null;
    if ($u !== null && $u['bloque_le'] !== null) {
        $u = null; // compte suspendu par un administrateur : déconnexion immédiate
        $_SESSION['compte_suspendu'] = true;
    }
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
        if (!empty($_SESSION['compte_suspendu'])) {
            unset($_SESSION['compte_suspendu']);
            flash('erreur', 'Ton compte est suspendu. Contacte le support.');
        } elseif (!empty($_SESSION['session_expiree'])) {
            unset($_SESSION['session_expiree']);
            flash('info', 'Ta session a expiré. Reconnecte-toi.');
        } else {
            flash('info', 'Connecte-toi pour jouer.');
        }
        rediriger('connexion.php');
    }
    return $u;
}

function ouvrir_session(int $userId): void
{
    session_regenerate_id(true);
    $_SESSION['uid'] = $userId;
    $_SESSION['connecte_le'] = $_SESSION['regenere_le'] = $_SESSION['vu_le'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32)); // nouveau jeton à chaque connexion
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

/** Algorithme de hachage : Argon2id si le serveur le propose, sinon bcrypt. */
function algo_mdp(): string|int|null
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

/** Renvoie un message si le mot de passe est trop faible, sinon null. */
function mdp_faible(string $mdp, string $tel): ?string
{
    if (strlen($mdp) < 8) {
        return 'Le mot de passe doit avoir au moins 8 caractères.';
    }
    if (strlen($mdp) > 128) {
        return 'Le mot de passe est trop long (128 caractères maximum).';
    }
    $simple = strtolower($mdp);
    $interdits = ['12345678', '123456789', '1234567890', '87654321', '00000000', '11111111', 'azertyui', 'azertyuiop',
        'qwertyui', 'password', 'motdepasse', 'iloveyou', 'benin229', 'cotonou1', 'abcdefgh', 'aaaaaaaa'];
    if (in_array($simple, $interdits, true) || preg_match('/^(.)\1+$/', $mdp) || str_contains($mdp, $tel)) {
        return 'Ce mot de passe est trop facile à deviner. Choisis-en un autre.';
    }
    return null;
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
    if ($faible = mdp_faible($motDePasse, $tel)) {
        return [null, $faible];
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
    $req->execute([$nom, $tel, password_hash($motDePasse, algo_mdp()), db_maintenant()]);
    return [(int) db()->lastInsertId(), null];
}

/**
 * Vérifie numéro + mot de passe. Renvoie [id, null] ou [null, message d'erreur].
 * Limites stockées en base (effacer ses cookies ne sert à rien) :
 *  - 5 échecs sur un même numéro en 15 min  → ce numéro est bloqué 15 min
 *  - 20 échecs depuis une même IP en 15 min → cette IP est bloquée 15 min
 * Le message d'erreur est le même que le compte existe ou non (on ne révèle pas qui est inscrit).
 */
function connecter(string $telSaisi, string $motDePasse): array
{
    $tel = tel_normaliser($telSaisi);
    if ($tel === null) {
        return [null, 'Entre un numéro valide (8 ou 10 chiffres).'];
    }
    $cleTel = 'connexion:tel:' . $tel;
    $cleIp = 'connexion:ip:' . ip_client();
    $attente = max(limite_attente($cleTel), limite_attente($cleIp));
    if ($attente > 0) {
        return [null, 'Trop d’essais. Réessaie dans ' . duree_lisible($attente) . '.'];
    }

    $req = db()->prepare('SELECT id, mot_de_passe, bloque_le FROM users WHERE telephone = ?');
    $req->execute([$tel]);
    $u = $req->fetch();
    // Même temps de calcul que le compte existe ou non
    $hash = $u['mot_de_passe'] ?? '$2y$10$YU7GkuoyhPcA8z7fCb7leOyJ2O1Y9ThQYc0lOmDdxfGbvJtFGfue6';
    $ok = password_verify($motDePasse, $hash) && $u;

    if (!$ok) {
        $bloque = limite_compter($cleTel, 5, 900, 900);
        $bloque = limite_compter($cleIp, 20, 900, 900) || $bloque;
        journal('Échec de connexion pour ' . $tel . ' depuis ' . ip_client());
        return [null, $bloque ? 'Trop d’essais. Réessaie dans 15 min.' : 'Numéro ou mot de passe incorrect.'];
    }
    limite_effacer($cleTel);
    if ($u['bloque_le'] !== null) {
        return [null, 'Ton compte est suspendu. Contacte le support.'];
    }
    if (password_needs_rehash($u['mot_de_passe'], algo_mdp())) {
        db()->prepare('UPDATE users SET mot_de_passe = ? WHERE id = ?')
            ->execute([password_hash($motDePasse, algo_mdp()), $u['id']]);
    }
    return [(int) $u['id'], null];
}

/**
 * Vérifie le mot de passe d'un joueur déjà connecté (ex. avant un retrait), avec les mêmes limites.
 * Renvoie null si correct, sinon un message d'erreur.
 */
function verifier_mdp_joueur(array $u, string $motDePasse): ?string
{
    $cle = 'connexion:tel:' . $u['telephone'];
    if (($attente = limite_attente($cle)) > 0) {
        return 'Trop d’essais. Réessaie dans ' . duree_lisible($attente) . '.';
    }
    $req = db()->prepare('SELECT mot_de_passe FROM users WHERE id = ?');
    $req->execute([$u['id']]);
    if (password_verify($motDePasse, (string) $req->fetchColumn())) {
        return null;
    }
    $bloque = limite_compter($cle, 5, 900, 900);
    journal('Mot de passe faux (confirmation) pour le joueur #' . $u['id'] . ' depuis ' . ip_client());
    return $bloque ? 'Trop d’essais. Réessaie dans 15 min.' : 'Mot de passe incorrect.';
}
