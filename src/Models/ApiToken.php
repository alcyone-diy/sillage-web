<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class ApiToken {
    private const HASH_PREFIX = 'sha256:';

    public $id;
    public $user_id;
    public $token;
    public $device_name;
    public $last_used_at;
    public $created_at;

    public static function hash(string $plainToken): string {
        return self::HASH_PREFIX . hash('sha256', $plainToken);
    }

    public static function isHashed(string $storedToken): bool {
        return str_starts_with($storedToken, self::HASH_PREFIX);
    }

    public static function create($userId, $deviceName) {
        $pdo = Database::getConnection();
        // Generate a 64-character hex token, store only its SHA-256 hash
        $plainToken = bin2hex(random_bytes(32));
        $hashedToken = self::hash($plainToken);

        $stmt = $pdo->prepare('INSERT INTO api_tokens (user_id, token, device_name) VALUES (?, ?, ?)');
        if ($stmt->execute([$userId, $hashedToken, $deviceName])) {
            return $plainToken;
        }
        return false;
    }

    /**
     * Looks up an API token by its plaintext Bearer value.
     * Transparently upgrades any legacy plaintext row to SHA-256 on first use.
     */
    public static function findByPlainToken(string $plainToken): ?object {
        if ($plainToken === '') {
            return null;
        }

        $pdo = Database::getConnection();
        $hashed = self::hash($plainToken);

        $stmt = $pdo->prepare('SELECT id, user_id FROM api_tokens WHERE token = ? LIMIT 1');
        $stmt->execute([$hashed]);
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        if ($row) {
            return $row;
        }

        // Legacy fallback: plaintext token stored before SHA-256 hashing was introduced
        if (!self::isHashed($plainToken)) {
            $legacyStmt = $pdo->prepare('SELECT id, user_id FROM api_tokens WHERE token = ? LIMIT 1');
            $legacyStmt->execute([$plainToken]);
            $legacyRow = $legacyStmt->fetch(PDO::FETCH_OBJ);
            if ($legacyRow) {
                $upgradeStmt = $pdo->prepare('UPDATE api_tokens SET token = ? WHERE id = ?');
                $upgradeStmt->execute([$hashed, $legacyRow->id]);
                return $legacyRow;
            }
        }

        return null;
    }

    /**
     * Hashes all remaining legacy plaintext tokens in place (idempotent).
     */
    public static function hashAllLegacyTokens(): int {
        $pdo = Database::getConnection();
        $stmt = $pdo->query("SELECT id, token FROM api_tokens WHERE token NOT LIKE 'sha256:%'");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (empty($rows)) {
            return 0;
        }

        $updateStmt = $pdo->prepare('UPDATE api_tokens SET token = ? WHERE id = ?');
        $count = 0;
        foreach ($rows as $row) {
            $updateStmt->execute([self::hash((string)$row['token']), $row['id']]);
            $count++;
        }
        return $count;
    }

    public static function findByUserId($userId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT id, user_id, device_name, last_used_at, created_at FROM api_tokens WHERE user_id = ? ORDER BY created_at DESC');
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function delete($tokenId, $userId) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM api_tokens WHERE id = ? AND user_id = ?');
        return $stmt->execute([$tokenId, $userId]);
    }

    public static function deleteByDeviceName(int $userId, string $deviceName): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM api_tokens WHERE user_id = ? AND device_name = ?');
        return $stmt->execute([$userId, $deviceName]);
    }

    public static function nameExists($userId, $deviceName) {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM api_tokens WHERE user_id = ? AND device_name = ?');
        $stmt->execute([$userId, $deviceName]);
        return $stmt->fetchColumn() > 0;
    }
}
