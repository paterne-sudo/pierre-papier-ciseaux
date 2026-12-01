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
        'mise_max'       => 50000,    // F CFA : limite le risque qu'un gros parieur chanceux vide la caisse
        'recharge_min'   => 100,      // F CFA
        'recharge_max'   => 500000,   // F CFA
        'delai_parties'  => 1.0,      // secondes minimum entre deux parties (anti-robot)
        'retrait_min'      => 500,     // F CFA
        'retrait_max'      => 200000,  // F CFA par retrait
        'retrait_max_jour' => 500000,  // F CFA retirés au maximum par joueur et par 24 h
        // Avant de retirer, le joueur doit avoir misé au moins ce multiple de ses recharges (1.0 = 100 %).
        // Empêche « recharger puis retirer sans jouer » (frais FedaPay à ta charge, blanchiment).
        'retrait_mise_requise' => 1.0,
        'recharges_par_heure'  => 10,  // demandes de recharge maximum par joueur et par heure
    ],

    'securite' => [
        // Redirige tout le trafic HTTP vers HTTPS. null = automatique (oui quand env = 'prod').
        'https_obligatoire'  => null,
        // true seulement si le site est derrière Cloudflare / un proxy qui envoie X-Forwarded-For et X-Forwarded-Proto.
        'proxy_de_confiance' => false,
        'session_inactivite' => 1800,   // secondes sans activité avant déconnexion (30 min)
        'session_duree_max'  => 43200,  // durée maximum d'une session (12 h)
    ],

    'admin' => [
        // Adresses IP autorisées à ouvrir /admin (vide = toutes). Ex. : ['41.85.162.10']
        'ips'                => [],
        'session_inactivite' => 1200,     // 20 min
        'mouvement_max'      => 500000,   // crédit ou débit maximum par opération (F CFA)
        'telephone'          => '',       // ton numéro Mobile Money pour retirer l'argent de la caisse (pré-rempli)
        'depot_min'          => 100,      // dépôt dans la caisse par Mobile Money : minimum
        'depot_max'          => 2000000,  // dépôt dans la caisse par Mobile Money : maximum par paiement
        'retrait_min'        => 100,      // retrait de la caisse : minimum par opération
        'retrait_max'        => 1000000,  // retrait de la caisse : maximum par opération
    ],

    // Sonnerie INSTANTANÉE des notifications (facultatif) : crée une app gratuite sur https://pusher.com
    // (Channels, offre Sandbox), puis copie ici « App Keys ». Vide = vérification toutes les 10 s.
    'temps_reel' => [
        'app_id'  => '',
        'cle'     => '',      // « key »
        'secret'  => '',      // « secret » : ne le montre à personne
        'cluster' => '',      // ex. : 'eu' ou 'mt1'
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
