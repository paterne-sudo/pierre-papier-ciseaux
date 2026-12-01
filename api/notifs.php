<?php
/**
 * API : nombre de notifications et de réponses du support non lues (pour la cloche et la sonnerie).
 * Appelée automatiquement toutes les 20 s par assets/js/notif.js. Ne prolonge pas la session.
 * Sortie : {"ok": true, "notifications": 1, "support": 0, "total": 1}
 */
declare(strict_types=1);
define('SANS_ACTIVITE', true);
require dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store');
$site = $_SERVER['HTTP_SEC_FETCH_SITE'] ?? 'same-origin';
if (!in_array($site, ['same-origin', 'none'], true)) {
    json_reponse(['ok' => false], 403);
}
$u = utilisateur();
if ($u === null) {
    json_reponse(['ok' => false], 401);
}
$n = notifications_non_lues($u);
$s = support_non_lus_joueur((int) $u['id']);
json_reponse(['ok' => true, 'notifications' => $n, 'support' => $s, 'total' => $n + $s]);
