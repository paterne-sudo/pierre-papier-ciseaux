<?php
/** Autorise l'administratrice à écouter le canal « private-admin » (appelé par pusher-js). Ne prolonge pas la session. */
declare(strict_types=1);
define('SANS_ACTIVITE', true);
require dirname(__DIR__) . '/app/admin_init.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
if (!admin_ip_autorisee()) {
    json_reponse(['ok' => false], 403);
}
if (admin_courant() === null) {
    json_reponse(['ok' => false], 401);
}
temps_reel_repondre_autorisation(['private-admin']);
