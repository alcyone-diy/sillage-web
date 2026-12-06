<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class TripCrew {
    public const ROLES = ['crew', 'skipper'];

    public int $id;
    public int $trip_id;
    public ?int $user_id = null;
    public string $name;
    public string $role = 'crew';
    public string $created_at;

    public function isSkipper(): bool {
        return $this->role === 'skipper';
    }

    public function isLinkedUser(): bool {
        return $this->user_id !== null;
    }

    public static function sanitizeRole(mixed $role): string {
        return ($role === 'skipper') ? 'skipper' : 'crew';
    }

    /**
     * @return TripCrew[]
     */
    public static function findByTripId(int $tripId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT
                tc.id,
                tc.trip_id,
                tc.user_id,
                COALESCE(u.username, tc.name) AS name,
                tc.role,
                tc.created_at
            FROM trip_crew tc
            LEFT JOIN users u ON u.id = tc.user_id
            WHERE tc.trip_id = :trip_id
            ORDER BY
                CASE WHEN tc.role = \'skipper\' THEN 0 ELSE 1 END ASC,
                tc.id ASC
        ');
        $stmt->execute(['trip_id' => $tripId]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function isMember(int $tripId, int $userId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT 1 FROM trip_crew WHERE trip_id = :trip_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            'trip_id' => $tripId,
            'user_id' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public static function getRoleForUser(int $tripId, int $userId): ?string {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT role FROM trip_crew WHERE trip_id = :trip_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            'trip_id' => $tripId,
            'user_id' => $userId,
        ]);
        $role = $stmt->fetchColumn();
        return is_string($role) ? $role : null;
    }

    /**
     * Replaces all crew entries for a trip. Matches Sillage accounts automatically
     * by username or email, and stores non-account participants as free-text names.
     *
     * @param array<int, array{identifier: string, role?: string}> $entries
     */
    public static function replaceForTrip(int $tripId, int $creatorUserId, array $entries): void {
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }

        try {
            $delStmt = $pdo->prepare('DELETE FROM trip_crew WHERE trip_id = :trip_id');
            $delStmt->execute(['trip_id' => $tripId]);

            $insStmt = $pdo->prepare('
                INSERT INTO trip_crew (trip_id, user_id, name, role)
                VALUES (:trip_id, :user_id, :name, :role)
            ');

            $seenUserIds = [$creatorUserId => true];
            $seenNames = [];

            foreach ($entries as $entry) {
                $rawIdentifier = isset($entry['identifier']) ? trim((string)$entry['identifier']) : '';
                if ($rawIdentifier === '') {
                    continue;
                }
                $role = self::sanitizeRole($entry['role'] ?? 'crew');

                $matchedUser = User::findByUsernameOrEmail($rawIdentifier);
                if ($matchedUser !== null) {
                    if (isset($seenUserIds[$matchedUser->id])) {
                        continue;
                    }
                    $seenUserIds[$matchedUser->id] = true;
                    $insStmt->execute([
                        'trip_id' => $tripId,
                        'user_id' => $matchedUser->id,
                        'name' => $matchedUser->username,
                        'role' => $role,
                    ]);
                } else {
                    $nameKey = strtolower($rawIdentifier) . '|' . $role;
                    if (isset($seenNames[$nameKey])) {
                        continue;
                    }
                    $seenNames[$nameKey] = true;
                    $insStmt->execute([
                        'trip_id' => $tripId,
                        'user_id' => null,
                        'name' => substr($rawIdentifier, 0, 255),
                        'role' => $role,
                    ]);
                }
            }

            if ($started) {
                $pdo->commit();
            }
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Returns usernames of co-owners across all boats accessible to $userId
     * for 1-click quick-add suggestions in the trip form.
     *
     * @return string[]
     */
    public static function getSuggestedCoownersForUser(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT DISTINCT u.username
            FROM users u
            WHERE u.id != :uid_self
              AND (
                  u.id IN (
                      SELECT bc.user_id
                      FROM boat_coowners bc
                      JOIN boats b ON b.id = bc.boat_id
                      WHERE b.user_id = :uid_owner
                         OR EXISTS (SELECT 1 FROM boat_coowners bc2 WHERE bc2.boat_id = b.id AND bc2.user_id = :uid_coowner1)
                  )
                  OR u.id IN (
                      SELECT b.user_id
                      FROM boats b
                      JOIN boat_coowners bc ON bc.boat_id = b.id
                      WHERE bc.user_id = :uid_coowner2
                  )
              )
            ORDER BY u.username ASC
        ');
        $stmt->execute([
            'uid_self' => $userId,
            'uid_owner' => $userId,
            'uid_coowner1' => $userId,
            'uid_coowner2' => $userId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }
}
