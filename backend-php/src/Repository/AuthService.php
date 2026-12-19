<?php

declare(strict_types=1);

namespace App\Repository;

use App\Http\HttpException;
use PDO;

/**
 * Registration, login and bearer-token sessions.
 * Passwords: password_hash() (bcrypt/argon). Tokens: 64 random hex chars; only their SHA-256 is stored.
 */
final class AuthService
{
    public function __construct(private readonly PDO $db, private readonly int $ttlSeconds)
    {
    }

    /**
     * @param array<array-key, mixed>|null $body {name, email, password}
     * @return array{id: int, name: string, email: string}
     */
    public function register(?array $body): array
    {
        $name = trim(self::str($body, 'name'));
        $email = strtolower(trim(self::str($body, 'email')));
        $password = self::str($body, 'password');
        if ($name === '' || mb_strlen($name) > 80) {
            throw new HttpException('Name is required (max 80 characters).', 422);
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new HttpException('A valid email is required.', 422);
        }
        if (strlen($password) < 8) {
            throw new HttpException('Password must be at least 8 characters.', 422);
        }
        $exists = $this->db->prepare('SELECT 1 FROM users WHERE email = ?');
        $exists->execute([$email]);
        if ($exists->fetchColumn() !== false) {
            throw new HttpException('This email is already registered.', 409);
        }
        $this->db->prepare('INSERT INTO users (name, email, password_hash, created_at) VALUES (?, ?, ?, ?)')
            ->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT), gmdate('c')]);

        return ['id' => (int) $this->db->lastInsertId(), 'name' => $name, 'email' => $email];
    }

    /**
     * @param array<array-key, mixed>|null $body {email, password}
     * @return array{token: string, expires_in: int, user: array{id: int, name: string, email: string}}
     */
    public function login(?array $body): array
    {
        $email = strtolower(trim(self::str($body, 'email')));
        $stmt = $this->db->prepare('SELECT id, name, email, password_hash FROM users WHERE email = ?');
        $stmt->execute([$email]);
        /** @var array{id: int|string, name: string, email: string, password_hash: string}|false $user */
        $user = $stmt->fetch();
        if ($user === false || !password_verify(self::str($body, 'password'), $user['password_hash'])) {
            throw new HttpException('Invalid email or password.', 401);
        }
        $token = bin2hex(random_bytes(32));
        $this->db->prepare('INSERT INTO tokens (token_hash, user_id, expires_at) VALUES (?, ?, ?)')
            ->execute([hash('sha256', $token), (int) $user['id'], time() + $this->ttlSeconds]);

        return [
            'token' => $token,
            'expires_in' => $this->ttlSeconds,
            'user' => ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email']],
        ];
    }

    /** @return array{id: int, name: string, email: string} the logged-in user, or 401 */
    public function userFromToken(?string $token): array
    {
        if ($token === null) {
            throw new HttpException('Login required.', 401);
        }
        $stmt = $this->db->prepare(
            'SELECT u.id, u.name, u.email FROM tokens t JOIN users u ON u.id = t.user_id
             WHERE t.token_hash = ? AND t.expires_at > ?'
        );
        $stmt->execute([hash('sha256', $token), time()]);
        /** @var array{id: int|string, name: string, email: string}|false $user */
        $user = $stmt->fetch();
        if ($user === false) {
            throw new HttpException('Session expired or invalid. Please log in again.', 401);
        }

        return ['id' => (int) $user['id'], 'name' => $user['name'], 'email' => $user['email']];
    }

    public function logout(?string $token): void
    {
        if ($token !== null) {
            $this->db->prepare('DELETE FROM tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
        }
    }

    /** @param array<array-key, mixed>|null $body */
    private static function str(?array $body, string $key): string
    {
        $v = $body[$key] ?? '';

        return is_string($v) ? $v : '';
    }
}
