<?php

declare(strict_types=1);

namespace App\Http;

/** Thrown by handlers to return a JSON error with a given HTTP status. */
final class HttpException extends \RuntimeException
{
    public function __construct(string $message, public readonly int $status)
    {
        parent::__construct($message);
    }
}
