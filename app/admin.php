<?php
/**
 * Espace d'administration : comptes administrateurs, journal, statistiques,
 * crédits/débits des joueurs (cashback, bonus, correction), blocage, cashback en masse.
 */
declare(strict_types=1);

require_once __DIR__ . '/recharges.php';
require_once __DIR__ . '/retraits.php';

const TYPES_MOUVEMENT = ['cashback' => 'Cashback', 'bonus' => 'Bonus', 'correction' => 'Correction'];

/* ---------- Accès ---------- */

/** Liste d'IP autorisées pour l'admin (vide = toutes). */
function admin_ip_autorisee(): bool
{
    $ips = (array) config('admin.ips', []);
    return $ips === [] || in_array(ip_client(), $ips, true);
}

function admin_courant(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) {
        return $cache = null;
    }
    // Session admin plus courte : 20 min d'inactivité
    if (time() - (int) ($_SESSION['admin_vu_le'] ?? 0) > (int) config('admin.session_inactivite', 1200)) {
        unset($_SESSION['admin_id'], $_SESSION['admin_vu_le']);
        return $cache = null;
    }
    $req = db()->prepare('SELECT id, identifiant, nom, role, actif FROM admins WHERE id = ?');
    $req->execute([$id]);
    $a = $req->fetch() ?: null;
    if (!$a || !(int) $a['actif']) {
        unset($_SESSION['admin_id']);
        return $cache = null;
    }
    $_SESSION['admin_vu_le'] = time();
    return $cache = $a;
}

function exiger_admin(bool $super = false): array
{
    if (!admin_ip_autorisee()) {
        http_response_code(404);
        exit('Page introuvable.');
    }
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    $a = admin_courant();
    if ($a === null) {
        rediriger('connexion.php');
    }
    if ($super && $a['role'] !== 'super') {
        http_response_code(403);
        exit('Réservé au super administrateur.');
    }
    return $a;
}

/** Connexion admin : mêmes limites que les joueurs, mais plus strictes (3 essais). */
function admin_connecter(string $identifiant, string $mdp): array
{
    $identifiant = strtolower(trim($identifiant));
    $cleId = 'admin:id:' . $identifiant;
    $cleIp = 'admin:ip:' . ip_client();
    $attente = max(limite_attente($cleId), limite_attente($cleIp));
    if ($attente > 0) {
        return [null, 'Trop d’essais. Réessaie dans ' . duree_lisible($attente) . '.'];
    }
    $req = db()->prepare('SELECT id, mot_de_passe, actif FROM admins WHERE identifiant = ?');
    $req->execute([$identifiant]);
    $a = $req->fetch();
    $hash = $a['mot_de_passe'] ?? '$2y$10$YU7GkuoyhPcA8z7fCb7leOyJ2O1Y9ThQYc0lOmDdxfGbvJtFGfue6';
    if (!password_verify($mdp, $hash) || !$a || !(int) $a['actif']) {
        limite_compter($cleId, 3, 1800, 1800);
        limite_compter($cleIp, 10, 1800, 3600);
        admin_journal(null, 'connexion_refusee', 'Identifiant « ' . mb_substr($identifiant, 0, 40) . ' »');
        return [null, 'Identifiant ou mot de passe incorrect.'];
    }
    limite_effacer($cleId);
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $a['id'];
    $_SESSION['admin_vu_le'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    db()->prepare('UPDATE admins SET derniere_connexion = ? WHERE id = ?')->execute([db_maintenant(), $a['id']]);
    if (password_needs_rehash($a['mot_de_passe'], algo_mdp())) {
        db()->prepare('UPDATE admins SET mot_de_passe = ? WHERE id = ?')->execute([password_hash($mdp, algo_mdp()), $a['id']]);
    }
    admin_journal((int) $a['id'], 'connexion', 'Connexion réussie');
    return [(int) $a['id'], null];
}

/** Vérifie le mot de passe de l'admin connecté (avant une action sensible). */
function admin_mdp_correct(array $admin, string $mdp): bool
{
    $cle = 'admin:id:' . $admin['identifiant'];
    if (limite_attente($cle) > 0) {
        return false;
    }
    $req = db()->prepare('SELECT mot_de_passe FROM admins WHERE id = ?');
    $req->execute([$admin['id']]);
    if (password_verify($mdp, (string) $req->fetchColumn())) {
        return true;
    }
    limite_compter($cle, 3, 1800, 1800);
    admin_journal((int) $admin['id'], 'mdp_refuse', 'Mot de passe faux lors d’une action sensible');
    return false;
}

function admin_creer(string $identifiant, string $nom, string $mdp, string $role): array
{
    $identifiant = strtolower(trim($identifiant));
    if (!preg_match('/^[a-z0-9._-]{3,40}$/', $identifiant)) {
        return [null, 'Identifiant : 3 à 40 caractères (lettres, chiffres, . _ -).'];
    }
    if (mb_strlen(trim($nom)) < 2) {
        return [null, 'Entre un nom.'];
    }
    if (strlen($mdp) < 12) {
        return [null, 'Le mot de passe administrateur doit avoir au moins 12 caractères.'];
    }
    $existe = db()->prepare('SELECT 1 FROM admins WHERE identifiant = ?');
    $existe->execute([$identifiant]);
    if ($existe->fetchColumn()) {
        return [null, 'Cet identifiant existe déjà.'];
    }
    db()->prepare('INSERT INTO admins (identifiant, nom, mot_de_passe, role, actif, cree_le) VALUES (?, ?, ?, ?, 1, ?)')
        ->execute([$identifiant, trim($nom), password_hash($mdp, algo_mdp()), 'super', db_maintenant()]);
    return [(int) db()->lastInsertId(), null];
}

function admin_journal(?int $adminId, string $action, string $details): void
{
    db()->prepare('INSERT INTO admin_actions (admin_id, action, details, ip, cree_le) VALUES (?, ?, ?, ?, ?)')
        ->execute([$adminId, $action, mb_substr($details, 0, 500), ip_client(), db_maintenant()]);
}

/* ---------- Fonds de cashback (fonds de roulement) ---------- */

/** Solde du fonds : apports − retraits du fonds − cashback et bonus versés aux joueurs. */
function fonds_solde(): int
{
    return stat_sql('SELECT COALESCE(SUM(montant), 0) FROM fonds')
        - stat_sql("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type IN ('cashback', 'bonus')");
}

/** Alimente (montant > 0) ou retire (montant < 0) de l'argent du fonds. */
function fonds_mouvement(int $adminId, int $montant, string $motif): int
{
    $motif = trim($motif);
    if ($montant === 0) {
        throw new InvalidArgumentException('Le montant ne peut pas être nul.');
    }
    if (mb_strlen($motif) < 3) {
        throw new InvalidArgumentException('Indique un motif (3 caractères minimum).');
    }
    return db_transaction(function () use ($adminId, $montant, $motif): int {
        if ($montant < 0 && fonds_solde() + $montant < 0) {
            throw new InvalidArgumentException('Le fonds ne contient que ' . f_cfa(fonds_solde()) . '.');
        }
        db()->prepare('INSERT INTO fonds (admin_id, montant, motif, cree_le) VALUES (?, ?, ?, ?)')
            ->execute([$adminId, $montant, mb_substr($motif, 0, 200), db_maintenant()]);
        admin_journal($adminId, $montant > 0 ? 'fonds_apport' : 'fonds_retrait', ($montant > 0 ? '+' : '') . $montant . ' F — ' . $motif);
        return fonds_solde();
    });
}

/* ---------- Actions sur les joueurs ---------- */

/**
 * Crédite (montant > 0) ou débite (montant < 0) un joueur. Renvoie le nouveau solde.
 * Un débit ne peut pas rendre le solde négatif.
 */
function admin_mouvement(int $adminId, int $userId, string $type, int $montant, string $motif, ?int $cashbackId = null): int
{
    if (!isset(TYPES_MOUVEMENT[$type])) {
        throw new InvalidArgumentException('Type de mouvement inconnu.');
    }
    $motif = trim($motif);
    if ($montant === 0) {
        throw new InvalidArgumentException('Le montant ne peut pas être nul.');
    }
    if (mb_strlen($motif) < 3) {
        throw new InvalidArgumentException('Indique un motif (3 caractères minimum).');
    }
    $max = (int) config('admin.mouvement_max', 500000);
    if (abs($montant) > $max) {
        throw new InvalidArgumentException('Montant maximum par opération : ' . f_cfa($max) . '.');
    }
    return db_transaction(fn (): int => admin_mouvement_sans_transaction($adminId, $userId, $type, $montant, $motif, $cashbackId));
}

/** Corps de admin_mouvement(), à appeler à l'intérieur d'une transaction déjà ouverte. */
function admin_mouvement_sans_transaction(int $adminId, int $userId, string $type, int $montant, string $motif, ?int $cashbackId): int
{
        $req = db()->prepare('SELECT solde FROM users WHERE id = ?' . db_verrou());
        $req->execute([$userId]);
        $solde = $req->fetchColumn();
        if ($solde === false) {
            throw new InvalidArgumentException('Joueur introuvable.');
        }
        if (in_array($type, ['cashback', 'bonus'], true) && $montant > 0 && $montant > fonds_solde()) {
            throw new InvalidArgumentException('Fonds de cashback insuffisant (' . f_cfa(fonds_solde()) . '). Alimente le fonds d’abord.');
        }
        $nouveau = (int) $solde + $montant;
        if ($nouveau < 0) {
            throw new InvalidArgumentException('Débit impossible : le solde du joueur est de ' . f_cfa((int) $solde) . '.');
        }
        db()->prepare('UPDATE users SET solde = ? WHERE id = ?')->execute([$nouveau, $userId]);
        db()->prepare('INSERT INTO mouvements (user_id, admin_id, type, montant, motif, cashback_id, solde_apres, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$userId, $adminId, $type, $montant, mb_substr($motif, 0, 200), $cashbackId, $nouveau, db_maintenant()]);
        admin_journal($adminId, $montant > 0 ? 'credit' : 'debit',
            TYPES_MOUVEMENT[$type] . ' ' . ($montant > 0 ? '+' : '') . $montant . ' F joueur #' . $userId . ' — ' . $motif);
        return $nouveau;
}

function admin_bloquer(int $adminId, int $userId, bool $bloquer, string $motif = ''): void
{
    if ($bloquer) {
        db()->prepare('UPDATE users SET bloque_le = ?, motif_blocage = ? WHERE id = ?')
            ->execute([db_maintenant(), mb_substr(trim($motif) ?: 'Sans motif', 0, 200), $userId]);
    } else {
        db()->prepare('UPDATE users SET bloque_le = NULL, motif_blocage = NULL WHERE id = ?')->execute([$userId]);
    }
    admin_journal($adminId, $bloquer ? 'blocage' : 'deblocage', 'Joueur #' . $userId . ($bloquer ? ' — ' . $motif : ''));
}

/* ---------- Cashback en masse : X % des pertes nettes sur une période ---------- */

/**
 * Calcule le cashback de chaque joueur sur la période : pertes nettes × pourcentage.
 * Perte nette = − somme des variations des parties (seuls les joueurs perdants reçoivent un cashback).
 * @return list<array{id:int, nom:string, telephone:string, perte:int, cashback:int}>
 */
function cashback_apercu(string $debut, string $fin, float $pourcentage, int $minimum): array
{
    $req = db()->prepare(
        'SELECT u.id, u.nom, u.telephone, -SUM(p.variation) AS perte
         FROM parties p JOIN users u ON u.id = p.user_id
         WHERE p.jouee_le >= ? AND p.jouee_le < ? AND u.bloque_le IS NULL
         GROUP BY u.id, u.nom, u.telephone
         HAVING -SUM(p.variation) > 0
         ORDER BY perte DESC'
    );
    $req->execute([$debut, $fin]);
    $liste = [];
    foreach ($req->fetchAll() as $l) {
        $cb = (int) floor((int) $l['perte'] * $pourcentage / 100);
        if ($cb >= $minimum) {
            $liste[] = ['id' => (int) $l['id'], 'nom' => $l['nom'], 'telephone' => $l['telephone'], 'perte' => (int) $l['perte'], 'cashback' => $cb];
        }
    }
    return $liste;
}

/** Une campagne existe-t-elle déjà sur une période qui chevauche celle-ci ? */
function cashback_chevauchement(string $debut, string $fin): ?array
{
    $req = db()->prepare('SELECT * FROM cashbacks WHERE debut < ? AND fin > ? ORDER BY id DESC LIMIT 1');
    $req->execute([$fin, $debut]);
    return $req->fetch() ?: null;
}

function cashback_appliquer(int $adminId, string $debut, string $fin, float $pourcentage, int $minimum): array
{
    if (cashback_chevauchement($debut, $fin)) {
        throw new InvalidArgumentException('Un cashback a déjà été versé sur une partie de cette période.');
    }
    $liste = cashback_apercu($debut, $fin, $pourcentage, $minimum);
    if ($liste === []) {
        throw new InvalidArgumentException('Aucun joueur ne reçoit de cashback avec ces réglages.');
    }
    $total = array_sum(array_column($liste, 'cashback'));
    if ($total > fonds_solde()) {
        throw new InvalidArgumentException('Fonds de cashback insuffisant : il faut ' . f_cfa($total) . ', le fonds contient ' . f_cfa(fonds_solde()) . '.');
    }
    $motif = 'Cashback ' . rtrim(rtrim(number_format($pourcentage, 2, ',', ''), '0'), ',') . ' % des pertes du '
        . date('d/m/Y', strtotime($debut)) . ' au ' . date('d/m/Y', strtotime($fin) - 1);
    // Tout ou rien : si un crédit échoue, aucun joueur n'est crédité
    $campagne = db_transaction(function () use ($adminId, $debut, $fin, $pourcentage, $liste, $total, $motif): int {
        db()->prepare('INSERT INTO cashbacks (admin_id, debut, fin, pourcentage, nb_joueurs, total, cree_le) VALUES (?, ?, ?, ?, ?, ?, ?)')
            ->execute([$adminId, $debut, $fin, $pourcentage, count($liste), $total, db_maintenant()]);
        $id = (int) db()->lastInsertId();
        foreach ($liste as $l) {
            admin_mouvement_sans_transaction($adminId, $l['id'], 'cashback', $l['cashback'], $motif, $id);
        }
        return $id;
    });
    admin_journal($adminId, 'cashback_masse', "Campagne #$campagne : " . count($liste) . " joueurs, $total F");
    return ['campagne' => $campagne, 'nb' => count($liste), 'total' => $total];
}

/* ---------- Statistiques ---------- */

function stat_sql(string $sql, array $params = []): int
{
    $req = db()->prepare($sql);
    $req->execute($params);
    return (int) $req->fetchColumn();
}

function stats_tableau_de_bord(): array
{
    $h24 = date('Y-m-d H:i:s', time() - 86400);
    $j7 = date('Y-m-d H:i:s', time() - 7 * 86400);
    $s = [
        'joueurs'          => stat_sql('SELECT COUNT(*) FROM users'),
        'joueurs_24h'      => stat_sql('SELECT COUNT(*) FROM users WHERE cree_le >= ?', [$h24]),
        'joueurs_7j'       => stat_sql('SELECT COUNT(*) FROM users WHERE cree_le >= ?', [$j7]),
        'joueurs_actifs_7j'=> stat_sql('SELECT COUNT(DISTINCT user_id) FROM parties WHERE jouee_le >= ?', [$j7]),
        'bloques'          => stat_sql('SELECT COUNT(*) FROM users WHERE bloque_le IS NOT NULL'),
        'soldes'           => stat_sql('SELECT COALESCE(SUM(solde), 0) FROM users'),
        'recharges'        => stat_sql('SELECT COALESCE(SUM(montant), 0) FROM recharges WHERE creditee_le IS NOT NULL'),
        'recharges_24h'    => stat_sql('SELECT COALESCE(SUM(montant), 0) FROM recharges WHERE creditee_le >= ?', [$h24]),
        'retraits'         => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE statut = 'sent'"),
        'retraits_24h'     => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE statut = 'sent' AND maj_le >= ?", [$h24]),
        'retraits_en_cours'=> stat_sql("SELECT COALESCE(SUM(montant), 0) FROM retraits WHERE statut NOT IN ('sent', 'failed')"),
        'nb_retraits_en_cours' => stat_sql("SELECT COUNT(*) FROM retraits WHERE statut NOT IN ('sent', 'failed')"),
        'parties'          => stat_sql('SELECT COUNT(*) FROM parties'),
        'parties_24h'      => stat_sql('SELECT COUNT(*) FROM parties WHERE jouee_le >= ?', [$h24]),
        'mises'            => stat_sql('SELECT COALESCE(SUM(mise), 0) FROM parties'),
        'gain_jeu'         => stat_sql('SELECT COALESCE(-SUM(variation), 0) FROM parties'),
        'gain_jeu_24h'     => stat_sql('SELECT COALESCE(-SUM(variation), 0) FROM parties WHERE jouee_le >= ?', [$h24]),
        'gain_jeu_7j'      => stat_sql('SELECT COALESCE(-SUM(variation), 0) FROM parties WHERE jouee_le >= ?', [$j7]),
        'cashback'         => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type = 'cashback'"),
        'cashback_7j'      => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type = 'cashback' AND cree_le >= ?", [$j7]),
        'bonus'            => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type = 'bonus'"),
        'corrections'      => stat_sql("SELECT COALESCE(SUM(montant), 0) FROM mouvements WHERE type = 'correction'"),
    ];
    $s['gain_net'] = $s['gain_jeu'] - $s['cashback'] - $s['bonus'] - $s['corrections'];
    $s['fonds'] = fonds_solde();
    $s['fonds_apports'] = stat_sql('SELECT COALESCE(SUM(montant), 0) FROM fonds WHERE montant > 0');
    $s['fonds_net'] = stat_sql('SELECT COALESCE(SUM(montant), 0) FROM fonds'); // apports − retraits du fonds
    // Argent réel qui doit se trouver sur le compte FedaPay (hors frais FedaPay) :
    // recharges des joueurs + argent mis dans le fonds − retraits
    $s['caisse'] = $s['recharges'] + $s['fonds_net'] - $s['retraits'] - $s['retraits_en_cours'];
    // Ce qui est à toi et que tu peux retirer : caisse − ce que tu dois aux joueurs − fonds de cashback restant
    $s['marge'] = $s['caisse'] - $s['soldes'] - $s['fonds'];
    $s['joueurs_avec_solde'] = stat_sql('SELECT COUNT(*) FROM users WHERE solde > 0');
    return $s;
}

/** Gain de la plateforme par jour (jeu − cashback/bonus), sur les $jours derniers jours. */
function stats_par_jour(int $jours = 14): array
{
    $debut = date('Y-m-d', time() - ($jours - 1) * 86400);
    $jeu = db()->prepare('SELECT SUBSTR(jouee_le, 1, 10) AS j, -SUM(variation) AS g, COUNT(*) AS n FROM parties WHERE jouee_le >= ? GROUP BY SUBSTR(jouee_le, 1, 10)');
    $jeu->execute([$debut]);
    $mv = db()->prepare("SELECT SUBSTR(cree_le, 1, 10) AS j, SUM(montant) AS m FROM mouvements WHERE cree_le >= ? AND type IN ('cashback', 'bonus') GROUP BY SUBSTR(cree_le, 1, 10)");
    $mv->execute([$debut]);
    $parJour = [];
    for ($i = $jours - 1; $i >= 0; $i--) {
        $parJour[date('Y-m-d', time() - $i * 86400)] = ['gain' => 0, 'parties' => 0, 'offert' => 0];
    }
    foreach ($jeu->fetchAll() as $l) {
        if (isset($parJour[$l['j']])) {
            $parJour[$l['j']]['gain'] = (int) $l['g'];
            $parJour[$l['j']]['parties'] = (int) $l['n'];
        }
    }
    foreach ($mv->fetchAll() as $l) {
        if (isset($parJour[$l['j']])) {
            $parJour[$l['j']]['offert'] = (int) $l['m'];
        }
    }
    return $parJour;
}

/** Pagination simple : renvoie [limite, décalage, page, nb pages]. */
function pagination(int $total, int $parPage = 25): array
{
    $pages = max(1, (int) ceil($total / $parPage));
    $page = min($pages, max(1, (int) ($_GET['page'] ?? 1)));
    return [$parPage, ($page - 1) * $parPage, $page, $pages];
}

function date_fr(?string $d, bool $heure = true): string
{
    if (!$d) {
        return '—';
    }
    return date($heure ? 'd/m/Y H:i' : 'd/m/Y', strtotime($d));
}
