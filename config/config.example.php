<?php
/**
 * Configuration de Pierre Papier Ciseaux.
 *
 * 1. Copie ce fichier en « config/config.php ».
 * 2. Remplis la base de données, l'adresse du site et les clés FedaPay.
 * Ne mets JAMAIS config.php sur GitHub (il est déjà ignoré par .gitignore).
 */
return [
    // 'dev' sur ton ordinateur, 'prod' sur le serveur en ligne.
    'env' => 'dev',

    // Adresse publique du site, sans « / » à la fin (sert pour le retour de paiement FedaPay).
    // Exemples : 'http://localhost:8000'  ou  'https://pierrepapierciseaux.bj'
    'app_url' => 'http://localhost:8000',

    'db' => [
        // MySQL / MariaDB (hébergement en ligne) :
        'dsn'  => 'mysql:host=localhost;dbname=pierre_papier_ciseaux;charset=utf8mb4',
        'user' => 'root',
        'pass' => '',
        // SQLite (pour tester vite sur ton ordinateur, sans MySQL) :
        // 'dsn' => 'sqlite:' . __DIR__ . '/../storage/jeu.sqlite',
    ],

    'jeu' => [
        'mise_min'       => 10,       // F CFA
        'recharge_min'   => 100,      // F CFA
        'recharge_max'   => 500000,   // F CFA
        'delai_parties'  => 1.0,      // secondes minimum entre deux parties (anti-robot)
        'retrait_min'      => 500,     // F CFA
        'retrait_max'      => 200000,  // F CFA par retrait
        'retrait_max_jour' => 500000,  // F CFA retirés au maximum par joueur et par 24 h
    ],

    'fedapay' => [
        // 'sandbox' = paiements de test, 'live' = vrais paiements.
        // 'simulation' = aucun appel à FedaPay (accepté seulement si env = 'dev').
        'mode'           => 'simulation',
        // Clé secrète : tableau de bord FedaPay > Paramètres > Clés API (sk_sandbox_... ou sk_live_...).
        'secret_key'     => '',
        // Secret du webhook : tableau de bord FedaPay > Webhooks > ton endpoint > « Click to reveal » (wh_sandbox_... ou wh_live_...).
        'webhook_secret' => '',
    ],
];
