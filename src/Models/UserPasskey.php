<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class UserPasskey {
    public int $id;
    public int $user_id;
    public string $name;
    public string $credential_id;
    public ?string $last_used_at = null;
    public string $created_at;

    /**
     * @return UserPasskey[]
     */
    public static function findByUserId(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare(
            'SELECT id, user_id, name, credential_id, created_at, last_used_at
             FROM user_passkeys
             WHERE user_id = ?
             ORDER BY created_at DESC'
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function rename(int $passkeyId, int $userId, string $newName): bool {
        $newName = trim($newName);
        if ($passkeyId <= 0 || $newName === '') {
            return false;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE user_passkeys SET name = ? WHERE id = ? AND user_id = ?');
        return $stmt->execute([$newName, $passkeyId, $userId]);
    }

    public static function delete(int $passkeyId, int $userId): bool {
        if ($passkeyId <= 0) {
            return false;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM user_passkeys WHERE id = ? AND user_id = ?');
        return $stmt->execute([$passkeyId, $userId]);
    }
}
