<?php
/** Déconnexion administrateur. */
declare(strict_types=1);
require dirname(__DIR__) . '/app/admin_init.php';

if (est_post()) {
    csrf_exiger();
    if ($a = admin_courant()) {
        admin_journal((int) $a['id'], 'deconnexion', 'Déconnexion');
    }
    unset($_SESSION['admin_id'], $_SESSION['admin_vu_le']);
    session_regenerate_id(true);
}
rediriger('connexion.php');
