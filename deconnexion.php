<?php
/** Déconnexion (formulaire POST protégé, pour qu'un simple lien ne puisse pas déconnecter le joueur). */
declare(strict_types=1);
require __DIR__ . '/app/bootstrap.php';

if (est_post()) {
    csrf_exiger();
    fermer_session();
}
rediriger('index.php');
