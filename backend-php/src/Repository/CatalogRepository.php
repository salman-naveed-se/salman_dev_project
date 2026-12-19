<?php

declare(strict_types=1);

namespace App\Repository;

use App\Http\HttpException;
use App\Model\CoverTypes;

/**
 * Read-only research catalog: the 7 cover types (with dataset statistics) and
 * the 700 sample land-cell records from dataset/sample_records.csv.
 */
final class CatalogRepository
{
    /** @var list<array<string, int>>|null */
    private ?array $records = null;

    public function __construct(private readonly string $dataDir)
    {
    }

    /** @return list<array<string, mixed>> */
    public function coverTypes(): array
    {
        $stats = $this->stats();
        $out = [];
        foreach (CoverTypes::NAMES as $id => $name) {
            /** @var array{count?: int, share?: float, means?: array<string, float>} $s */
            $s = $stats['classes'][(string) $id] ?? [];
            $out[] = [
                'id' => $id,
                'name' => $name,
                'description' => CoverTypes::DESCRIPTIONS[$id],
                'count' => $s['count'] ?? 0,
                'share' => $s['share'] ?? 0.0,
                'means' => $s['means'] ?? [],
            ];
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function coverType(int $id): array
    {
        foreach ($this->coverTypes() as $type) {
            if ($type['id'] === $id) {
                return $type + ['sample_records' => array_slice($this->recordsOfClass($id), 0, 10)];
            }
        }
        throw new HttpException('Cover type not found.', 404);
    }

    /**
     * Paginated record list, optionally filtered by cover type.
     *
     * @return array{items: list<array<string, mixed>>, page: int, per_page: int, total: int}
     */
    public function records(?int $class, int $page, int $perPage): array
    {
        $rows = $class === null ? $this->allRecords() : $this->recordsOfClass($class);
        $perPage = max(1, min(100, $perPage));
        $page = max(1, $page);

        return [
            'items' => array_map([$this, 'summary'], array_slice($rows, ($page - 1) * $perPage, $perPage)),
            'page' => $page,
            'per_page' => $perPage,
            'total' => count($rows),
        ];
    }

    /** @return array<string, mixed> one record with all 55 columns plus the form-ready input */
    public function record(int $id): array
    {
        foreach ($this->allRecords() as $row) {
            if ($row['record_id'] === $id) {
                return $this->summary($row) + ['columns' => $row, 'form_input' => self::formInput($row)];
            }
        }
        throw new HttpException('Record not found.', 404);
    }

    /** @return array<string, mixed> */
    public function stats(): array
    {
        /** @var array<string, mixed> $s */
        $s = json_decode((string) file_get_contents($this->dataDir . '/dataset_stats.json'), true, 512, JSON_THROW_ON_ERROR);

        return $s;
    }

    /**
     * Convert a one-hot dataset row back to the prediction form (10 numbers + 2 indexes).
     *
     * @param array<string, int> $row
     * @return array<string, int>
     */
    public static function formInput(array $row): array
    {
        $input = [];
        foreach (array_keys(\App\Model\FeatureBuilder::RANGES) as $name) {
            $input[$name] = $row[$name];
        }
        foreach (['Wilderness_Area' => 4, 'Soil_Type' => 40] as $key => $size) {
            for ($i = 0; $i < $size; $i++) {
                if (($row["{$key}_{$i}"] ?? 0) === 1) {
                    $input[$key] = $i;
                }
            }
        }

        return $input;
    }

    /**
     * @param array<string, int> $row
     * @return array<string, mixed>
     */
    private function summary(array $row): array
    {
        return [
            'record_id' => $row['record_id'],
            'cover_type' => $row['Cover_Type'],
            'cover_name' => CoverTypes::name($row['Cover_Type']),
            'elevation' => $row['Elevation'],
            'slope' => $row['Slope'],
            'distance_to_water' => $row['Horizontal_Distance_To_Hydrology'],
        ];
    }

    /** @return list<array<string, int>> */
    private function recordsOfClass(int $class): array
    {
        return array_values(array_filter($this->allRecords(), static fn (array $r): bool => $r['Cover_Type'] === $class));
    }

    /** @return list<array<string, int>> */
    private function allRecords(): array
    {
        if ($this->records !== null) {
            return $this->records;
        }
        $fh = fopen($this->dataDir . '/sample_records.csv', 'r');
        if ($fh === false) {
            throw new \RuntimeException('sample_records.csv is missing; run dataset/preprocess.py.');
        }
        $header = fgetcsv($fh, escape: '');
        $rows = [];
        while ($header !== false && ($line = fgetcsv($fh, escape: '')) !== false) {
            $rows[] = array_combine(
                array_map('strval', $header),
                array_map('intval', $line),
            );
        }
        fclose($fh);

        return $this->records = $rows;
    }
}
