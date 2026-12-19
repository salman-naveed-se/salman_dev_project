<?php

declare(strict_types=1);

namespace App\Model;

use App\Http\HttpException;

/** Loads the exported JSON models from MODELS_DIR once per process and hands them out by key. */
final class ModelRegistry
{
    public const DEFAULT_MODEL = 'proposed_tree';

    /** @var array<string, Classifier> */
    private array $loaded = [];

    public function __construct(private readonly string $dir)
    {
    }

    /** @return list<string> keys of the available models, e.g. ["decision_tree", ...] */
    public function keys(): array
    {
        $files = glob($this->dir . '/*.json') ?: [];
        $keys = array_map(static fn (string $f): string => basename($f, '.json'), $files);
        sort($keys);

        return $keys;
    }

    public function get(string $key): Classifier
    {
        if (!preg_match('/^[a-z_]+$/', $key) || !is_file("{$this->dir}/{$key}.json")) {
            throw new HttpException("Unknown model: {$key}", 400);
        }

        return $this->loaded[$key] ??= self::fromArray($this->loadArray("{$this->dir}/{$key}.json"));
    }

    /** Build a Classifier from the JSON written by research/train_model.py. */
    public static function fromJson(string $json): Classifier
    {
        /** @var array<string, mixed> $d */
        $d = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

        return self::fromArray($d);
    }

    /**
     * Decoding a 1.5 MB JSON tree on every request costs ~60 ms. The first request therefore
     * compiles the JSON into a PHP file ("return [...];"); OPcache then keeps that array in
     * shared memory, so later requests load the model almost for free.
     *
     * @return array<string, mixed>
     */
    private function loadArray(string $jsonPath): array
    {
        $cacheDir = sys_get_temp_dir() . '/covertype-model-cache';
        $cacheFile = sprintf('%s/%s-%d-%d.php', $cacheDir, basename($jsonPath, '.json'), filemtime($jsonPath), filesize($jsonPath));
        if (is_file($cacheFile)) {
            /** @var array<string, mixed> $cached */
            $cached = require $cacheFile;

            return $cached;
        }
        /** @var array<string, mixed> $data */
        $data = json_decode((string) file_get_contents($jsonPath), true, 512, JSON_THROW_ON_ERROR);
        if (is_dir($cacheDir) || @mkdir($cacheDir, 0775, true)) {
            $tmp = $cacheFile . '.' . bin2hex(random_bytes(4));
            if (@file_put_contents($tmp, '<?php return ' . var_export($data, true) . ';') !== false) {
                @rename($tmp, $cacheFile);   // atomic: other requests never read a half-written file
            }
        }

        return $data;
    }

    /** @param array<string, mixed> $d */
    private static function fromArray(array $d): Classifier
    {
        /** @var list<string> $features */
        $features = $d['features'];
        /** @var list<int> $classes */
        $classes = $d['classes'];
        $meta = ['key' => $d['key'] ?? '', 'label' => $d['label'] ?? '', 'metrics' => $d['metrics'] ?? [], 'type' => $d['type']];

        return match ($d['type']) {
            'decision_tree' => new DecisionTree(
                $features, $classes, $meta + ['depth' => $d['depth'] ?? null, 'leaves' => $d['leaves'] ?? null],
                self::ints($d['left']), self::ints($d['right']), self::ints($d['feature']),
                self::floats($d['threshold']), self::leafValues($d['value']),
            ),
            'gaussian_nb' => new GaussianNaiveBayes(
                $features, $classes, $meta,
                self::floats($d['prior']), self::matrix($d['theta']), self::matrix($d['var']),
            ),
            default => throw new \UnexpectedValueException('Unsupported model type.'),
        };
    }

    /** @return list<int> */
    private static function ints(mixed $v): array
    {
        return array_map('intval', array_values((array) $v));
    }

    /** @return list<float> */
    private static function floats(mixed $v): array
    {
        return array_map('floatval', array_values((array) $v));
    }

    /** @return list<list<float>> */
    private static function matrix(mixed $v): array
    {
        return array_map(static fn (mixed $row): array => self::floats($row), array_values((array) $v));
    }

    /** @return list<list<float>|null> */
    private static function leafValues(mixed $v): array
    {
        return array_map(static fn (mixed $row): ?array => $row === null ? null : self::floats($row), array_values((array) $v));
    }
}
