<?php

declare(strict_types=1);

namespace App;

/** Runtime configuration, read from environment variables (set in .env / compose.yaml). */
final class Config
{
    /** @param list<string> $corsOrigins */
    public function __construct(
        public readonly string $dbPath,
        public readonly string $modelsDir,
        public readonly string $dataDir,
        public readonly array $corsOrigins,
        public readonly string $version,
        public readonly int $tokenTtlSeconds = 86400,
        public readonly string $dbDriver = 'sqlite',
        public readonly string $dbHost = 'db',
        public readonly int $dbPort = 3306,
        public readonly string $dbName = 'covertype',
        public readonly string $dbUser = 'covertype',
        public readonly string $dbPassword = '',
    ) {
    }

    public static function fromEnv(): self
    {
        $root = dirname(__DIR__);
        $env = static fn (string $k, string $default): string => ($v = getenv($k)) !== false && $v !== '' ? $v : $default;

        return new self(
            dbPath: $env('DB_PATH', $root . '/storage/app.sqlite'),
            modelsDir: $env('MODELS_DIR', $root . '/models'),
            dataDir: $env('DATA_DIR', $root . '/data'),
            corsOrigins: array_values(array_filter(array_map('trim', explode(',', $env('CORS_ORIGINS', 'http://localhost:4200'))))),
            version: $env('APP_VERSION', 'dev'),
            tokenTtlSeconds: (int) $env('TOKEN_TTL_SECONDS', '86400'),
            dbDriver: strtolower($env('DB_DRIVER', 'sqlite')) === 'mysql' ? 'mysql' : 'sqlite',
            dbHost: $env('DB_HOST', 'db'),
            dbPort: (int) $env('DB_PORT', '3306'),
            dbName: $env('DB_NAME', 'covertype'),
            dbUser: $env('DB_USER', 'covertype'),
            dbPassword: $env('DB_PASSWORD', ''),
        );
    }
}
