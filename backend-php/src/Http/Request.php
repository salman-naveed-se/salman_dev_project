<?php

declare(strict_types=1);

namespace App\Http;

/** Immutable HTTP request: built from PHP globals in production, or by hand in tests. */
final class Request
{
    /**
     * @param array<string, string>  $query
     * @param array<string, string>  $headers lower-case header names
     * @param array<array-key, mixed>|null $body decoded JSON body
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query = [],
        public readonly array $headers = [],
        public readonly ?array $body = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (is_string($value) && str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        $raw = (string) file_get_contents('php://input');
        $body = $raw === '' ? null : json_decode($raw, true);
        $uri = is_string($_SERVER['REQUEST_URI'] ?? null) ? $_SERVER['REQUEST_URI'] : '/';
        $query = [];
        foreach ($_GET as $k => $v) {
            if (is_string($v)) {
                $query[(string) $k] = $v;
            }
        }

        return new self(
            strtoupper(is_string($_SERVER['REQUEST_METHOD'] ?? null) ? $_SERVER['REQUEST_METHOD'] : 'GET'),
            (string) parse_url($uri, PHP_URL_PATH),
            $query,
            $headers,
            is_array($body) ? $body : null,
        );
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }

    /** Bearer token from "Authorization: Bearer <token>", or null. */
    public function bearerToken(): ?string
    {
        $auth = $this->header('authorization') ?? '';

        return preg_match('/^Bearer\s+([A-Za-z0-9]+)$/', $auth, $m) === 1 ? $m[1] : null;
    }
}
