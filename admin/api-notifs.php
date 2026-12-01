<?php
/**
 * API admin : nombre de messages de joueurs non lus (badge Support et sonnerie).
 * Appelée automatiquement toutes les 20 s par assets/js/notif.js. Ne prolonge pas la session admin.
 */
declare(strict_types=1);
define('SANS_ACTIVITE', true);
require dirname(__DIR__) . '/app/admin_init.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
if (!admin_ip_autorisee() || !in_array($site, ['same-origin', 'none'], true)) {
    json_reponse(['ok' => false], 403);
}
if (admin_courant() === null) {
    json_reponse(['ok' => false], 401);
}
$s = support_non_lus_admin();
json_reponse(['ok' => true, 'support' => $s, 'total' => $s]);
