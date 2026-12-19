<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->add('GET', '/api/items/{id}', static fn (Request $r, array $p) => Response::json(['id' => $p['id']]));
    }

    public function testMatchesPathParameter(): void
    {
        $res = $this->router->dispatch(new Request('GET', '/api/items/42'));
        self::assertSame(200, $res->status);
        self::assertSame(['id' => '42'], $res->data);
    }

    public function testTrailingSlashIsIgnored(): void
    {
        self::assertSame(200, $this->router->dispatch(new Request('GET', '/api/items/7/'))->status);
    }

    public function testUnknownPathIs404AndWrongMethodIs405(): void
    {
        self::assertSame(404, $this->router->dispatch(new Request('GET', '/api/nothing'))->status);
        self::assertSame(405, $this->router->dispatch(new Request('POST', '/api/items/1'))->status);
    }

    public function testBearerTokenParsing(): void
    {
        self::assertSame('abc123', (new Request('GET', '/', [], ['authorization' => 'Bearer abc123']))->bearerToken());
        self::assertNull((new Request('GET', '/', [], ['authorization' => 'Basic xyz']))->bearerToken());
    }
}
