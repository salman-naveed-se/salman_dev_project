<?php

declare(strict_types=1);

namespace App\Http;

/** JSON HTTP response. */
final class Response
{
    /**
     * @param array<array-key, mixed> $data
     * @param array<string, string>   $headers
     */
    public function __construct(
        public readonly int $status,
        public readonly array $data,
        public array $headers = [],
    ) {
    }

    /** @param array<array-key, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self($status, $data);
    }

    public static function error(string $message, int $status): self
    {
        return new self($status, ['error' => $message]);
    }

    public function withHeader(string $name, string $value): self
    {
        $copy = clone $this;
        $copy->headers[$name] = $value;

        return $copy;
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($this->status !== 204) {
            echo json_encode($this->data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        }
    }
}
