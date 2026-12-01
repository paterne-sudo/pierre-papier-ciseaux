<?php
/**
 * Connexion à la base (MySQL/MariaDB en ligne, SQLite possible pour tester).
 */
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $pdo = new PDO(
        (string) config('db.dsn'),
        config('db.user'),
        config('db.pass'),
        [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]
    );
    if (db_est_sqlite($pdo)) {
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
    }
    return $pdo;
}

function db_est_sqlite(?PDO $pdo = null): bool
{
    return ($pdo ?? db())->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite';
}

/** « FOR UPDATE » verrouille la ligne en MySQL ; SQLite verrouille déjà toute la base (BEGIN IMMEDIATE). */
function db_verrou(): string
{
    return db_est_sqlite() ? '' : ' FOR UPDATE';
}

/** Maintenant, au format SQL. */
function db_maintenant(): string
{
    return date('Y-m-d H:i:s');
}

/**
 * Exécute $travail dans une transaction : tout est enregistré, ou rien en cas d'erreur.
 * @template T
 * @param callable():T $travail
 * @return T
 */
function db_transaction(callable $travail)
{
    $pdo = db();
    if (db_est_sqlite($pdo)) {
        $pdo->exec('BEGIN IMMEDIATE');
    } else {
        $pdo->beginTransaction();
    }
    try {
        $resultat = $travail();
        if (db_est_sqlite($pdo)) {
            $pdo->exec('COMMIT');
        } else {
            $pdo->commit();
        }
        return $resultat;
    } catch (Throwable $e) {
        if (db_est_sqlite($pdo)) {
            $pdo->exec('ROLLBACK');
        } elseif ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}
