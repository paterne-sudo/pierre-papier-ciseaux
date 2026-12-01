<?php
/**
 * Crée les tables. À lancer une seule fois, en ligne de commande :
 *     php database/install.php
 * (Sur un hébergement sans terminal : importe schema.mysql.sql dans phpMyAdmin.)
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
$fichier = __DIR__ . ($sqlite ? '/schema.sqlite.sql' : '/schema.mysql.sql');
$sql = file_get_contents($fichier);

// Retire les commentaires puis exécute chaque instruction
$sql = preg_replace('/^\s*--.*$/m', '', $sql);
foreach (array_filter(array_map('trim', explode(';', $sql))) as $instruction) {
    $pdo->exec($instruction);
}
echo 'Tables créées (' . ($sqlite ? 'SQLite' : 'MySQL') . ').' . PHP_EOL;
