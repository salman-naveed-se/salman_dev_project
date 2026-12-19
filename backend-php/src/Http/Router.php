<?php

declare(strict_types=1);

namespace App\Http;

/** Minimal router: "GET /api/records/{id}" style patterns mapped to callables. */
final class Router
{
    /** @var list<array{string, string, callable(Request, array<string, string>): Response}> */
    private array $routes = [];

    /** @param callable(Request, array<string, string>): Response $handler */
    public function add(string $method, string $pattern, callable $handler): void
    {
        $regex = '#^' . preg_replace('#\{(\w+)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $regex, $handler];
    }

    public function dispatch(Request $request): Response
    {
        $pathMatched = false;
        foreach ($this->routes as [$method, $regex, $handler]) {
            if (preg_match($regex, rtrim($request->path, '/') ?: '/', $m) !== 1) {
                continue;
            }
            $pathMatched = true;
            if ($method === $request->method) {
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);

                return $handler($request, $params);
            }
        }

        return $pathMatched
            ? Response::error('Method not allowed.', 405)
            : Response::error('Not found.', 404);
    }
}
