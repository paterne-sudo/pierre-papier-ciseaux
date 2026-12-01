<?php
/**
 * Crée les tables (et ajoute les colonnes manquantes lors d'une mise à jour).
 * À lancer en ligne de commande, autant de fois que nécessaire :
 *     php database/install.php
 * (Sur un hébergement sans terminal : importe schema.mysql.sql dans phpMyAdmin,
 *  puis exécute les ALTER TABLE indiqués dans le README pour une mise à jour.)
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('À lancer en ligne de commande : php database/install.php');
}

$config = require dirname(__DIR__) . '/config/config.php';
$pdo = new PDO($config['db']['dsn'], $config['db']['user'] ?? null, $config['db']['pass'] ?? null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
]);
$sqlite = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
$sql = file_get_contents(__DIR__ . ($sqlite ? '/schema.sqlite.sql' : '/schema.mysql.sql'));
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $instruction) {
    $pdo->exec($instruction);
}

// Colonnes ajoutées après la première version
$colonnes = [
    ['users', 'bloque_le', $sqlite ? 'TEXT NULL' : 'DATETIME NULL'],
    ['users', 'motif_blocage', $sqlite ? 'TEXT NULL' : 'VARCHAR(200) NULL'],
    ['users', 'notif_lue', $sqlite ? 'INTEGER NOT NULL DEFAULT 0' : 'BIGINT NOT NULL DEFAULT 0'],
    ['fonds', 'statut', $sqlite ? "TEXT NOT NULL DEFAULT 'ok'" : "VARCHAR(20) NOT NULL DEFAULT 'ok'"],
    ['fonds', 'telephone', $sqlite ? 'TEXT NULL' : 'VARCHAR(20) NULL'],
    ['fonds', 'fedapay_id', $sqlite ? 'TEXT NULL' : 'VARCHAR(64) NULL'],
    ['fonds', 'maj_le', $sqlite ? 'TEXT NULL' : 'DATETIME NULL'],
];
foreach ($colonnes as [$table, $colonne, $type]) {
    $existantes = $sqlite
        ? array_column($pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_ASSOC), 'name')
        : $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array($colonne, $existantes, true)) {
        $pdo->exec("ALTER TABLE $table ADD COLUMN $colonne $type");
        echo "Colonne ajoutée : $table.$colonne" . PHP_EOL;
    }
}
echo 'Base prête (' . ($sqlite ? 'SQLite' : 'MySQL') . ').' . PHP_EOL;
echo 'Premier administrateur : php database/creer-admin.php' . PHP_EOL;
