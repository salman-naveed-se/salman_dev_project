<?php

declare(strict_types=1);

namespace App\Repository;

use App\Config;
use PDO;
use PDOException;

/**
 * Database connection + schema, through PDO.
 *
 * - mysql  : the MySQL-compatible container (MariaDB) started by Docker Compose (Docker Desktop / EC2).
 * - sqlite : a single file or ":memory:" (PHPUnit tests and running without Docker).
 *
 * The tables are created on first use (idempotent), so no manual import step is needed.
 */
final class Database
{
    /** Opens the database selected by DB_DRIVER and makes sure the tables exist. */
    public static function fromConfig(Config $config): PDO
    {
        return $config->dbDriver === 'mysql'
            ? self::connectMysql($config->dbHost, $config->dbPort, $config->dbName, $config->dbUser, $config->dbPassword)
            : self::connect($config->dbPath);
    }

    /** SQLite file (or ":memory:"). */
    public static function connect(string $path): PDO
    {
        if ($path !== ':memory:' && !is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, self::options());
        $pdo->exec('PRAGMA foreign_keys = ON');
        $pdo->exec('PRAGMA busy_timeout = 5000');
        self::migrate($pdo, self::sqliteSchema());

        return $pdo;
    }

    /** MySQL server; retries for a few seconds while the database container is still starting. */
    public static function connectMysql(string $host, int $port, string $name, string $user, string $password, int $attempts = 10): PDO
    {
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
        for ($try = 1; ; $try++) {
            try {
                $pdo = new PDO($dsn, $user, $password, self::options() + [PDO::ATTR_EMULATE_PREPARES => false]);
                break;
            } catch (PDOException $e) {
                if ($try >= $attempts) {
                    throw $e;
                }
                usleep(500_000);
            }
        }
        self::migrate($pdo, self::mysqlSchema());

        return $pdo;
    }

    /** @return array<int, int> */
    private static function options(): array
    {
        return [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ];
    }

    /** @param list<string> $statements */
    private static function migrate(PDO $pdo, array $statements): void
    {
        foreach ($statements as $sql) {
            $pdo->exec($sql);
        }
    }

    /** @return list<string> */
    private static function sqliteSchema(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                created_at TEXT NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS tokens (
                token_hash TEXT PRIMARY KEY,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                expires_at INTEGER NOT NULL
            )',
            'CREATE TABLE IF NOT EXISTS submissions (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                user_id INTEGER NOT NULL REFERENCES users(id) ON DELETE CASCADE,
                model_key TEXT NOT NULL,
                input_json TEXT NOT NULL,
                predicted_class INTEGER NOT NULL,
                predicted_name TEXT NOT NULL,
                confidence REAL NOT NULL,
                probabilities_json TEXT NOT NULL,
                note TEXT NOT NULL DEFAULT \'\',
                created_at TEXT NOT NULL
            )',
            'CREATE INDEX IF NOT EXISTS idx_submissions_user ON submissions(user_id)',
        ];
    }

    /** @return list<string> the same three tables in MySQL (InnoDB, utf8mb4) */
    private static function mysqlSchema(): array
    {
        return [
            'CREATE TABLE IF NOT EXISTS users (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(80) NOT NULL,
                email VARCHAR(190) NOT NULL UNIQUE,
                password_hash VARCHAR(255) NOT NULL,
                created_at VARCHAR(40) NOT NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS tokens (
                token_hash CHAR(64) NOT NULL PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                expires_at BIGINT NOT NULL,
                CONSTRAINT fk_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
            'CREATE TABLE IF NOT EXISTS submissions (
                id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
                user_id INT UNSIGNED NOT NULL,
                model_key VARCHAR(40) NOT NULL,
                input_json TEXT NOT NULL,
                predicted_class TINYINT UNSIGNED NOT NULL,
                predicted_name VARCHAR(60) NOT NULL,
                confidence DOUBLE NOT NULL,
                probabilities_json TEXT NOT NULL,
                note VARCHAR(200) NOT NULL DEFAULT \'\',
                created_at VARCHAR(40) NOT NULL,
                INDEX idx_submissions_user (user_id),
                CONSTRAINT fk_submissions_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4',
        ];
    }
}
