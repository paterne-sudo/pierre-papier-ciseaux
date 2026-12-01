<?php
/**
 * Notifications (administrateur → joueurs) et support (conversation joueur ↔ administrateur).
 */
declare(strict_types=1);

const MESSAGE_MAX = 1000; // caractères

function texte_propre(string $t, int $max): string
{
    $t = str_replace(["\r\n", "\r"], "\n", trim($t));
    $t = preg_replace("/\n{3,}/", "\n\n", $t) ?? $t;
    return mb_substr($t, 0, $max);
}

/** Affiche un message en gardant les retours à la ligne (texte échappé). */
function texte_html(string $t): string
{
    return nl2br(e($t), false);
}

/* ---------- Notifications ---------- */

/** Envoie une notification à tous les joueurs ($userId = null) ou à un seul. Renvoie l'id. */
function notifier(int $adminId, ?int $userId, string $titre, string $message): int
{
    $titre = texte_propre($titre, 80);
    $message = texte_propre($message, MESSAGE_MAX);
    if (mb_strlen($titre) < 2) {
        throw new InvalidArgumentException('Indique un titre.');
    }
    if (mb_strlen($message) < 2) {
        throw new InvalidArgumentException('Écris un message.');
    }
    db()->prepare('INSERT INTO notifications (user_id, admin_id, titre, message, cree_le) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $adminId, $titre, $message, db_maintenant()]);
    $id = (int) db()->lastInsertId();
    // Sonnerie immédiate chez les joueurs connectés
    temps_reel_envoyer([$userId === null ? 'private-joueurs' : 'private-joueur-' . $userId], 'nouveau', ['type' => 'notification']);
    return $id;
}

/** Notifications d'un joueur (envoyées à tous depuis son inscription, ou à lui seul). */
function notifications_joueur(array $u, int $limite = 50): array
{
    $req = db()->prepare("SELECT * FROM notifications WHERE (user_id IS NULL AND cree_le >= ?) OR user_id = ? ORDER BY id DESC LIMIT $limite");
    $req->execute([$u['cree_le'], $u['id']]);
    return $req->fetchAll();
}

function notifications_non_lues(array $u): int
{
    $req = db()->prepare('SELECT COUNT(*) FROM notifications WHERE id > ? AND ((user_id IS NULL AND cree_le >= ?) OR user_id = ?)');
    $req->execute([(int) $u['notif_lue'], $u['cree_le'], $u['id']]);
    return (int) $req->fetchColumn();
}

function notifications_marquer_lues(array $u): void
{
    $max = (int) db()->query('SELECT COALESCE(MAX(id), 0) FROM notifications')->fetchColumn();
    db()->prepare('UPDATE users SET notif_lue = ? WHERE id = ?')->execute([$max, $u['id']]);
}

/* ---------- Support ---------- */

function support_envoyer(int $userId, string $auteur, string $message, ?int $adminId = null): void
{
    $message = texte_propre($message, MESSAGE_MAX);
    if (mb_strlen($message) < 2) {
        throw new InvalidArgumentException('Écris ton message.');
    }
    db()->prepare('INSERT INTO support_messages (user_id, auteur, admin_id, message, cree_le) VALUES (?, ?, ?, ?, ?)')
        ->execute([$userId, $auteur === 'admin' ? 'admin' : 'joueur', $adminId, $message, db_maintenant()]);
    // Sonnerie immédiate chez l'autre partie (le joueur si l'admin répond, l'admin si un joueur écrit)
    temps_reel_envoyer([$auteur === 'admin' ? 'private-joueur-' . $userId : 'private-admin'], 'nouveau', ['type' => 'support', 'joueur' => $userId]);
}

function support_conversation(int $userId, int $limite = 100): array
{
    $req = db()->prepare("SELECT * FROM (SELECT * FROM support_messages WHERE user_id = ? ORDER BY id DESC LIMIT $limite) t ORDER BY id ASC");
    $req->execute([$userId]);
    return $req->fetchAll();
}

/** Marque comme lus les messages écrits par l'autre partie. */
function support_marquer_lus(int $userId, string $lecteur): void
{
    $auteur = $lecteur === 'admin' ? 'joueur' : 'admin';
    db()->prepare('UPDATE support_messages SET lu_le = ? WHERE user_id = ? AND auteur = ? AND lu_le IS NULL')
        ->execute([db_maintenant(), $userId, $auteur]);
}

/** Réponses de l'admin pas encore lues par le joueur. */
function support_non_lus_joueur(int $userId): int
{
    $req = db()->prepare("SELECT COUNT(*) FROM support_messages WHERE user_id = ? AND auteur = 'admin' AND lu_le IS NULL");
    $req->execute([$userId]);
    return (int) $req->fetchColumn();
}

/** Messages de joueurs pas encore lus par l'admin (tous joueurs confondus). */
function support_non_lus_admin(): int
{
    return (int) db()->query("SELECT COUNT(*) FROM support_messages WHERE auteur = 'joueur' AND lu_le IS NULL")->fetchColumn();
}
