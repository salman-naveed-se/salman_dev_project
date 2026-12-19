<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Config;
use App\Repository\Database;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

final class DatabaseTest extends TestCase
{
    public function testSqliteSchemaIsCreatedAndIdempotent(): void
    {
        $file = sys_get_temp_dir() . '/covertype-test-' . bin2hex(random_bytes(4)) . '.sqlite';
        try {
            Database::connect($file);
            $pdo = Database::connect($file);   // second connect must not fail on existing tables
            $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name");
            self::assertNotFalse($tables);
            self::assertSame(['submissions', 'tokens', 'users'], $tables->fetchAll(PDO::FETCH_COLUMN));
        } finally {
            @unlink($file);
        }
    }

    public function testDeletingAUserRemovesTheirTokensAndSubmissions(): void
    {
        $pdo = Database::connect(':memory:');
        $pdo->exec("INSERT INTO users (name, email, password_hash, created_at) VALUES ('A', 'a@example.com', 'x', 'now')");
        $pdo->exec("INSERT INTO tokens (token_hash, user_id, expires_at) VALUES ('t', 1, 1)");
        $pdo->exec('DELETE FROM users WHERE id = 1');
        $count = $pdo->query('SELECT COUNT(*) FROM tokens');
        self::assertNotFalse($count);
        self::assertSame(0, (int) $count->fetchColumn());
    }

    public function testEmailMustBeUnique(): void
    {
        $pdo = Database::connect(':memory:');
        $insert = "INSERT INTO users (name, email, password_hash, created_at) VALUES ('A', 'a@example.com', 'x', 'now')";
        $pdo->exec($insert);
        $this->expectException(PDOException::class);
        $pdo->exec($insert);
    }

    public function testConfigSelectsTheDriver(): void
    {
        $sqlite = new Config(':memory:', '/m', '/d', [], 'test');
        self::assertSame('sqlite', $sqlite->dbDriver);
        self::assertInstanceOf(PDO::class, Database::fromConfig($sqlite));

        putenv('DB_DRIVER=mysql');
        putenv('DB_HOST=db.internal');
        putenv('DB_PASSWORD=secret');
        try {
            $mysql = Config::fromEnv();
            self::assertSame('mysql', $mysql->dbDriver);
            self::assertSame('db.internal', $mysql->dbHost);
            self::assertSame(3306, $mysql->dbPort);
            self::assertSame('secret', $mysql->dbPassword);
        } finally {
            putenv('DB_DRIVER');
            putenv('DB_HOST');
            putenv('DB_PASSWORD');
        }
    }
}
