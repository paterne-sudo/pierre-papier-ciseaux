<?php
/** Autorise un joueur connecté à écouter ses canaux temps réel (appelé par pusher-js). Ne prolonge pas la session. */
declare(strict_types=1);
define('SANS_ACTIVITE', true);
require dirname(__DIR__) . '/app/bootstrap.php';

header('Cache-Control: no-store');
$u = utilisateur();
if ($u === null) {
    json_reponse(['ok' => false], 401);
}
temps_reel_repondre_autorisation(['private-joueurs', 'private-joueur-' . $u['id']]);
