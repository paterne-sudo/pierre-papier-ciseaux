<?php
/**
 * Sécurité transversale : HTTPS, en-têtes, adresse IP, limites d'essais stockées en base.
 */
declare(strict_types=1);

/** Le site est-il servi en HTTPS ? (n'écoute X-Forwarded-Proto que derrière un proxy de confiance) */
function en_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') {
        return true;
    }
    return config('securite.proxy_de_confiance', false)
        && strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
}

/** Adresse IP du visiteur (X-Forwarded-For seulement derrière un proxy de confiance). */
function ip_client(): string
{
    if (config('securite.proxy_de_confiance', false) && !empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $ip = trim(explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR'])[0]);
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

/** En production : redirige tout le trafic HTTP vers HTTPS. */
function forcer_https(): void
{
    $obligatoire = config('securite.https_obligatoire') ?? (config('env') === 'prod');
    if (PHP_SAPI === 'cli' || en_https() || !$obligatoire) {
        return;
    }
    $hote = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? ''));
    if ($hote === '') {
        return;
    }
    header('Location: https://' . $hote . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

/** En-têtes de sécurité envoyés avec chaque page PHP. */
function entetes_securite(): void
{
    if (PHP_SAPI === 'cli' || headers_sent()) {
        return;
    }
    header_remove('X-Powered-By');
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: same-origin');
    header('Cross-Origin-Opener-Policy: same-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=()');
    // Temps réel (Pusher) : seule la connexion WebSocket vers le cluster configuré est ajoutée
    $tr = temps_reel_config();
    $connect = "'self'" . ($tr ? ' wss://ws-' . $tr['cluster'] . '.pusher.com' : '');
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; "
        . "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com; font-src 'self' https://fonts.gstatic.com; "
        . "img-src 'self' data:; media-src 'self'; connect-src $connect; object-src 'none'; base-uri 'none'; "
        . "frame-ancestors 'none'; form-action 'self' https://fedapay.com https://*.fedapay.com");
    if (en_https()) {
        header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
    }
}

/* ---------- Limites d'essais (stockées en base : impossibles à contourner en effaçant ses cookies) ---------- */

/**
 * Renvoie le nombre de secondes de blocage restantes pour cette clé (0 = autorisé).
 */
function limite_attente(string $cle): int
{
    $req = db()->prepare('SELECT bloque_jusqua FROM limites WHERE cle = ?');
    $req->execute([$cle]);
    $jusqua = (int) $req->fetchColumn();
    return max(0, $jusqua - time());
}

/**
 * Compte un événement (échec de connexion, inscription, recharge…).
 * Au-delà de $max événements dans la fenêtre de $fenetre secondes, la clé est bloquée $blocage secondes.
 * Renvoie true si la clé vient d'être (ou est) bloquée.
 */
function limite_compter(string $cle, int $max, int $fenetre, int $blocage): bool
{
    return db_transaction(function () use ($cle, $max, $fenetre, $blocage): bool {
        $now = time();
        $req = db()->prepare('SELECT compteur, debut, bloque_jusqua FROM limites WHERE cle = ?' . db_verrou());
        $req->execute([$cle]);
        $l = $req->fetch();
        if (!$l) {
            db()->prepare('INSERT INTO limites (cle, compteur, debut, bloque_jusqua) VALUES (?, 0, ?, 0)')->execute([$cle, $now]);
            $l = ['compteur' => 0, 'debut' => $now, 'bloque_jusqua' => 0];
        }
        $compteur = (int) $l['compteur'];
        $debut = (int) $l['debut'];
        if ($now - $debut > $fenetre) {
            $compteur = 0;
            $debut = $now;
        }
        $compteur++;
        $bloque = $compteur >= $max ? $now + $blocage : (int) $l['bloque_jusqua'];
        if ($compteur >= $max) {
            $compteur = 0;
            $debut = $now;
        }
        db()->prepare('UPDATE limites SET compteur = ?, debut = ?, bloque_jusqua = ? WHERE cle = ?')
            ->execute([$compteur, $debut, $bloque, $cle]);
        return $bloque > $now;
    });
}

function limite_effacer(string $cle): void
{
    db()->prepare('DELETE FROM limites WHERE cle = ?')->execute([$cle]);
}

/** « 4 min » / « 30 s » */
function duree_lisible(int $secondes): string
{
    return $secondes >= 60 ? (int) ceil($secondes / 60) . ' min' : $secondes . ' s';
}

/** Ménage occasionnel des vieilles limites (1 requête sur 100). */
function limites_menage(): void
{
    if (random_int(1, 100) === 1) {
        db()->prepare('DELETE FROM limites WHERE bloque_jusqua < ? AND debut < ?')->execute([time(), time() - 86400]);
    }
}
