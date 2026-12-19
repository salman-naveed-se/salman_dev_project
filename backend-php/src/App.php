<?php

declare(strict_types=1);

namespace App;

use App\Http\HttpException;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Model\FeatureBuilder;
use App\Model\ModelRegistry;
use App\Repository\AuthService;
use App\Repository\CatalogRepository;
use App\Repository\Database;
use App\Repository\SubmissionRepository;
use PDO;

/**
 * The REST API. handle() turns a Request into a Response, so PHPUnit can call it
 * directly (no web server needed); public/index.php calls it for real HTTP traffic.
 */
final class App
{
    private readonly Router $router;
    private readonly AuthService $auth;
    private readonly CatalogRepository $catalog;
    private readonly SubmissionRepository $submissions;
    private readonly ModelRegistry $models;

    public function __construct(private readonly Config $config, ?PDO $db = null)
    {
        $db ??= Database::fromConfig($config);
        $this->auth = new AuthService($db, $config->tokenTtlSeconds);
        $this->catalog = new CatalogRepository($config->dataDir);
        $this->submissions = new SubmissionRepository($db);
        $this->models = new ModelRegistry($config->modelsDir);
        $this->router = new Router();
        $this->routes();
    }

    public function handle(Request $request): Response
    {
        // Browser CORS preflight: answer without running any handler.
        if ($request->method === 'OPTIONS') {
            return $this->withCors($request, new Response(204, []));
        }
        try {
            $response = $this->router->dispatch($request);
        } catch (HttpException $e) {
            $response = Response::error($e->getMessage(), $e->status);
        } catch (\Throwable $e) {
            error_log((string) $e);
            $response = Response::error('Internal server error.', 500);
        }

        return $this->withCors($request, $response);
    }

    private function routes(): void
    {
        $r = $this->router;

        $r->add('GET', '/api/health', fn () => Response::json([
            'status' => 'ok',
            'service' => 'backend-php',
            'php' => PHP_VERSION,
            'version' => $this->config->version,
            'database' => $this->config->dbDriver,
            'models' => $this->models->keys(),
        ]));

        // --- Users and sessions -------------------------------------------------
        $r->add('POST', '/api/auth/register', fn (Request $q) => Response::json(['user' => $this->auth->register($q->body)], 201));
        $r->add('POST', '/api/auth/login', fn (Request $q) => Response::json($this->auth->login($q->body)));
        $r->add('GET', '/api/auth/me', fn (Request $q) => Response::json(['user' => $this->auth->userFromToken($q->bearerToken())]));
        $r->add('POST', '/api/auth/logout', function (Request $q): Response {
            $this->auth->logout($q->bearerToken());

            return Response::json(['status' => 'logged out']);
        });

        // --- Research catalog: cover types and dataset records ------------------
        $r->add('GET', '/api/cover-types', fn () => Response::json(['items' => $this->catalog->coverTypes()]));
        $r->add('GET', '/api/cover-types/{id}', fn (Request $q, array $p) => Response::json($this->catalog->coverType(self::id($p))));
        $r->add('GET', '/api/records', fn (Request $q) => Response::json($this->catalog->records(
            isset($q->query['cover_type']) && $q->query['cover_type'] !== '' ? (int) $q->query['cover_type'] : null,
            (int) ($q->query['page'] ?? 1),
            (int) ($q->query['per_page'] ?? 20),
        )));
        $r->add('GET', '/api/records/{id}', fn (Request $q, array $p) => Response::json($this->catalog->record(self::id($p))));
        $r->add('GET', '/api/dataset', fn () => Response::json($this->catalog->stats()));

        // --- Research results and inference -------------------------------------
        $r->add('GET', '/api/models', fn () => Response::json(['default' => ModelRegistry::DEFAULT_MODEL, 'items' => array_map(
            fn (string $k): array => $this->models->get($k)->meta,
            $this->models->keys(),
        )]));
        $r->add('GET', '/api/results', fn () => Response::json($this->results()));
        $r->add('POST', '/api/predict', function (Request $q): Response {
            $model = $this->models->get(self::modelKey($q->body));

            return Response::json(['model' => $model->meta['key']] + $model->predict(FeatureBuilder::build($q->body)));
        });

        // --- Submissions: a logged-in user's saved predictions ------------------
        $r->add('POST', '/api/submissions', function (Request $q): Response {
            $user = $this->auth->userFromToken($q->bearerToken());
            $input = is_array($q->body['input'] ?? null) ? $q->body['input'] : null;
            $key = self::modelKey($q->body);
            $result = $this->models->get($key)->predict(FeatureBuilder::build($input));
            $note = is_string($q->body['note'] ?? null) ? mb_substr($q->body['note'], 0, 200) : '';
            /** @var array<string, mixed> $input */

            return Response::json($this->submissions->create($user['id'], $key, $input, $result, $note), 201);
        });
        $r->add('GET', '/api/submissions', fn (Request $q) => Response::json([
            'items' => $this->submissions->forUser($this->auth->userFromToken($q->bearerToken())['id']),
        ]));
        $r->add('GET', '/api/submissions/{id}', fn (Request $q, array $p) => Response::json(
            $this->submissions->find($this->auth->userFromToken($q->bearerToken())['id'], self::id($p)),
        ));
    }

    /** @return array<string, mixed> every model's metrics + the paper baseline comparison */
    private function results(): array
    {
        /** @var array{citation: string, dataset: string, model: string, metrics: array<string, float|null>, note: string} $paper */
        $paper = json_decode((string) file_get_contents($this->config->dataDir . '/paper_baseline.json'), true, 512, JSON_THROW_ON_ERROR);
        $rows = array_map(fn (string $k): array => $this->models->get($k)->meta, $this->models->keys());
        $comparison = [];
        foreach ($rows as $row) {
            /** @var array<string, float> $m */
            $m = $row['metrics'];
            foreach ($paper['metrics'] as $metric => $paperValue) {
                $ours = $m[$metric] ?? null;
                $comparison[$row['key']][$metric] = [
                    'ours' => $ours,
                    'paper' => $paperValue,
                    'delta' => $ours === null || $paperValue === null ? null : round($ours - $paperValue, 4),
                ];
            }
        }

        return ['models' => $rows, 'paper' => $paper, 'comparison' => $comparison];
    }

    private function withCors(Request $request, Response $response): Response
    {
        $origin = $request->header('origin');
        if ($origin === null || !in_array($origin, $this->config->corsOrigins, true)) {
            return $response;   // same-origin or not allowed: no CORS headers
        }

        return $response
            ->withHeader('Access-Control-Allow-Origin', $origin)
            ->withHeader('Vary', 'Origin')
            ->withHeader('Access-Control-Allow-Methods', 'GET, POST, OPTIONS')
            ->withHeader('Access-Control-Allow-Headers', 'Content-Type, Authorization')
            ->withHeader('Access-Control-Max-Age', '600');
    }

    /** @param array<string, string> $params */
    private static function id(array $params): int
    {
        $id = $params['id'] ?? '';
        if (!ctype_digit($id)) {
            throw new HttpException('Id must be a positive integer.', 400);
        }

        return (int) $id;
    }

    /** @param array<array-key, mixed>|null $body */
    private static function modelKey(?array $body): string
    {
        $key = $body['model'] ?? ModelRegistry::DEFAULT_MODEL;

        return is_string($key) ? $key : ModelRegistry::DEFAULT_MODEL;
    }
}
