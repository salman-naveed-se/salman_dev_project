<?php

declare(strict_types=1);

namespace App\Repository;

use App\Http\HttpException;
use PDO;

/** A user's saved prediction requests ("result submissions"). */
final class SubmissionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @param array{prediction: int, name: string, confidence: float, probabilities: list<array{class: int, name: string, probability: float}>} $result
     * @return array<string, mixed>
     */
    public function create(int $userId, string $modelKey, array $input, array $result, string $note): array
    {
        $this->db->prepare(
            'INSERT INTO submissions (user_id, model_key, input_json, predicted_class, predicted_name,
             confidence, probabilities_json, note, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $userId, $modelKey, json_encode($input, JSON_THROW_ON_ERROR), $result['prediction'], $result['name'],
            $result['confidence'], json_encode($result['probabilities'], JSON_THROW_ON_ERROR), $note, gmdate('c'),
        ]);

        return $this->find($userId, (int) $this->db->lastInsertId());
    }

    /** @return list<array<string, mixed>> newest first */
    public function forUser(int $userId): array
    {
        $stmt = $this->db->prepare('SELECT * FROM submissions WHERE user_id = ? ORDER BY id DESC');
        $stmt->execute([$userId]);
        /** @var list<array<string, mixed>> $rows */
        $rows = $stmt->fetchAll();

        return array_map([self::class, 'present'], $rows);
    }

    /** @return array<string, mixed> */
    public function find(int $userId, int $id): array
    {
        $stmt = $this->db->prepare('SELECT * FROM submissions WHERE id = ? AND user_id = ?');
        $stmt->execute([$id, $userId]);
        /** @var array<string, mixed>|false $row */
        $row = $stmt->fetch();
        if ($row === false) {
            throw new HttpException('Submission not found.', 404);
        }

        return self::present($row);
    }

    /**
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function present(array $row): array
    {
        return [
            'id' => (int) $row['id'],
            'model' => $row['model_key'],
            'input' => json_decode((string) $row['input_json'], true),
            'prediction' => (int) $row['predicted_class'],
            'name' => $row['predicted_name'],
            'confidence' => (float) $row['confidence'],
            'probabilities' => json_decode((string) $row['probabilities_json'], true),
            'note' => $row['note'],
            'created_at' => $row['created_at'],
        ];
    }
}
