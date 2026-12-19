<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\App;
use App\Config;
use App\Http\Request;
use App\Http\Response;
use App\Repository\Database;
use PHPUnit\Framework\TestCase;
use Tests\Unit\FeatureBuilderTest;

/** Integration tests: the whole API with a fresh in-memory SQLite database per test. */
final class ApiTest extends TestCase
{
    private App $app;

    protected function setUp(): void
    {
        $root = dirname(__DIR__, 2);
        $config = new Config(':memory:', $root . '/models', $root . '/data', ['http://localhost:4200'], 'test');
        $this->app = new App($config, Database::connect(':memory:'));
    }

    /** @param array<string, mixed>|null $body */
    private function call(string $method, string $path, ?array $body = null, ?string $token = null, array $query = []): Response
    {
        $headers = $token === null ? [] : ['authorization' => 'Bearer ' . $token];

        return $this->app->handle(new Request($method, $path, $query, $headers, $body));
    }

    private function loginToken(): string
    {
        $this->call('POST', '/api/auth/register', ['name' => 'Ayesha', 'email' => 'ayesha@example.com', 'password' => 'secret123']);
        $res = $this->call('POST', '/api/auth/login', ['email' => 'ayesha@example.com', 'password' => 'secret123']);
        self::assertSame(200, $res->status);
        self::assertIsString($res->data['token']);

        return $res->data['token'];
    }

    public function testHealth(): void
    {
        $res = $this->call('GET', '/api/health');
        self::assertSame(200, $res->status);
        self::assertSame('ok', $res->data['status']);
        self::assertSame('sqlite', $res->data['database']);
        self::assertSame(['decision_tree', 'naive_bayes', 'proposed_tree'], $res->data['models']);
    }

    public function testRegisterLoginMeLogout(): void
    {
        $token = $this->loginToken();
        $me = $this->call('GET', '/api/auth/me', null, $token);
        self::assertSame(200, $me->status);
        self::assertSame('ayesha@example.com', $me->data['user']['email']);

        $this->call('POST', '/api/auth/logout', null, $token);
        self::assertSame(401, $this->call('GET', '/api/auth/me', null, $token)->status);
    }

    public function testRegistrationValidationAndDuplicates(): void
    {
        self::assertSame(422, $this->call('POST', '/api/auth/register', ['name' => 'A', 'email' => 'bad', 'password' => 'secret123'])->status);
        self::assertSame(422, $this->call('POST', '/api/auth/register', ['name' => 'A', 'email' => 'a@b.co', 'password' => 'short'])->status);
        self::assertSame(201, $this->call('POST', '/api/auth/register', ['name' => 'A', 'email' => 'a@b.co', 'password' => 'secret123'])->status);
        self::assertSame(409, $this->call('POST', '/api/auth/register', ['name' => 'A', 'email' => 'A@B.co', 'password' => 'secret123'])->status);
    }

    public function testWrongPasswordIsRejected(): void
    {
        $this->loginToken();
        self::assertSame(401, $this->call('POST', '/api/auth/login', ['email' => 'ayesha@example.com', 'password' => 'wrong-pass'])->status);
    }

    public function testCatalogListAndDetails(): void
    {
        $types = $this->call('GET', '/api/cover-types');
        self::assertCount(7, $types->data['items']);
        self::assertSame('Lodgepole Pine', $types->data['items'][1]['name']);

        $detail = $this->call('GET', '/api/cover-types/4');
        self::assertSame('Cottonwood/Willow', $detail->data['name']);
        self::assertCount(10, $detail->data['sample_records']);
        self::assertSame(404, $this->call('GET', '/api/cover-types/9')->status);
    }

    public function testRecordsPaginationFilterAndDetail(): void
    {
        $page = $this->call('GET', '/api/records', query: ['page' => '2', 'per_page' => '25']);
        self::assertSame(700, $page->data['total']);
        self::assertCount(25, $page->data['items']);

        $filtered = $this->call('GET', '/api/records', query: ['cover_type' => '7']);
        self::assertSame(100, $filtered->data['total']);

        $record = $this->call('GET', '/api/records/1');
        self::assertSame(200, $record->status);
        self::assertArrayHasKey('Soil_Type', $record->data['form_input']);
        self::assertSame(404, $this->call('GET', '/api/records/99999')->status);
        self::assertSame(400, $this->call('GET', '/api/records/abc')->status);
    }

    public function testPredictWithEveryModel(): void
    {
        foreach (['decision_tree', 'naive_bayes', 'proposed_tree'] as $key) {
            $res = $this->call('POST', '/api/predict', ['model' => $key] + FeatureBuilderTest::GOOD);
            self::assertSame(200, $res->status, $key);
            self::assertSame($key, $res->data['model']);
            self::assertGreaterThanOrEqual(1, $res->data['prediction']);
            self::assertCount(7, $res->data['probabilities']);
        }
        self::assertSame(400, $this->call('POST', '/api/predict', ['model' => 'nope'] + FeatureBuilderTest::GOOD)->status);
        self::assertSame(400, $this->call('POST', '/api/predict', ['Slope' => 999] + FeatureBuilderTest::GOOD)->status);
    }

    public function testSubmissionsRequireLoginAndAreSaved(): void
    {
        self::assertSame(401, $this->call('GET', '/api/submissions')->status);
        $token = $this->loginToken();

        $created = $this->call('POST', '/api/submissions', ['input' => FeatureBuilderTest::GOOD, 'note' => 'field plot A'], $token);
        self::assertSame(201, $created->status);
        self::assertSame('proposed_tree', $created->data['model']);
        self::assertSame('field plot A', $created->data['note']);

        $list = $this->call('GET', '/api/submissions', null, $token);
        self::assertCount(1, $list->data['items']);
        $one = $this->call('GET', '/api/submissions/' . $created->data['id'], null, $token);
        self::assertSame($created->data['prediction'], $one->data['prediction']);
    }

    public function testResultsIncludePaperComparison(): void
    {
        $res = $this->call('GET', '/api/results');
        self::assertCount(3, $res->data['models']);
        self::assertArrayHasKey('accuracy', $res->data['comparison']['proposed_tree']);
        self::assertGreaterThan(0.9, $res->data['comparison']['proposed_tree']['accuracy']['ours']);
    }

    public function testCorsForAllowedOriginOnly(): void
    {
        $ok = $this->app->handle(new Request('OPTIONS', '/api/predict', [], ['origin' => 'http://localhost:4200']));
        self::assertSame(204, $ok->status);
        self::assertSame('http://localhost:4200', $ok->headers['Access-Control-Allow-Origin']);

        $evil = $this->app->handle(new Request('GET', '/api/health', [], ['origin' => 'https://evil.example']));
        self::assertArrayNotHasKey('Access-Control-Allow-Origin', $evil->headers);
    }

    public function testUnknownRoute(): void
    {
        self::assertSame(404, $this->call('GET', '/api/unknown')->status);
        self::assertSame(405, $this->call('DELETE', '/api/health')->status);
    }
}
