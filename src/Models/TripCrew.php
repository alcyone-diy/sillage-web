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

    public static function countLinkedMembers(int $tripId): int {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT COUNT(*) FROM trip_crew WHERE trip_id = :trip_id AND user_id IS NOT NULL');
        $stmt->execute(['trip_id' => $tripId]);
        return (int)$stmt->fetchColumn();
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

    public static function upsertMember(int $tripId, int $userId, string $role = 'crew'): void {
        $role = self::sanitizeRole($role);
        $pdo = Database::getConnection();

        $check = $pdo->prepare('SELECT id FROM trip_crew WHERE trip_id = :trip_id AND user_id = :user_id LIMIT 1');
        $check->execute(['trip_id' => $tripId, 'user_id' => $userId]);
        $existingId = $check->fetchColumn();

        if ($existingId) {
            $upd = $pdo->prepare('UPDATE trip_crew SET role = :role WHERE id = :id');
            $upd->execute(['role' => $role, 'id' => (int)$existingId]);
            return;
        }

        $user = User::findById($userId);
        $name = $user ? $user->username : ('User #' . $userId);
        $ins = $pdo->prepare('
            INSERT INTO trip_crew (trip_id, user_id, name, role)
            VALUES (:trip_id, :user_id, :name, :role)
        ');
        $ins->execute([
            'trip_id' => $tripId,
            'user_id' => $userId,
            'name' => $name,
            'role' => $role,
        ]);
    }

    public static function removeMember(int $tripId, int $userId): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trip_crew WHERE trip_id = :trip_id AND user_id = :user_id');
        $stmt->execute([
            'trip_id' => $tripId,
            'user_id' => $userId,
        ]);
    }

    /**
     * Synchronizes crew entries for a trip while preserving the current acting user
     * and preventing unilateral removal of other linked Sillage members
     * (each Sillage member leaves voluntarily via leaveTrip).
     *
     * Entries with type='guest' (default) are always stored as free-text (user_id = NULL)
     * so typing a first name can never accidentally link an unrelated Sillage account.
     * Entries with type='sillage' link either an authorized user_id (already on trip or
     * boat co-owner of actingUserId) or look up a Sillage account strictly by email.
     *
     * @param array<int, array{type?: string, identifier?: string, user_id?: int|null, role?: string}> $entries
     * @return array{not_found: string[]}
     */
    public static function syncForTrip(int $tripId, int $actingUserId, string $actingUserRole, array $entries): array {
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }

        $notFound = [];

        try {
            // Preserve existing linked Sillage members so nobody can expel another account via edit
            $existingLinked = [];
            $stmtExisting = $pdo->prepare('SELECT user_id, name, role FROM trip_crew WHERE trip_id = :trip_id AND user_id IS NOT NULL');
            $stmtExisting->execute(['trip_id' => $tripId]);
            foreach ($stmtExisting->fetchAll() as $row) {
                $uid = (int)$row['user_id'];
                if ($uid !== $actingUserId) {
                    $existingLinked[$uid] = [
                        'name' => (string)$row['name'],
                        'role' => self::sanitizeRole($row['role']),
                    ];
                }
            }

            // Build set of user IDs authorized to be linked directly by ID (existing members + boat co-owners)
            $allowedById = [];
            foreach ($existingLinked as $uid => $_info) {
                $allowedById[$uid] = true;
            }
            foreach (self::getSuggestedCoownersForUser($actingUserId) as $co) {
                $allowedById[(int)$co['id']] = true;
            }

            // Update acting user's own role and clear free-text / non-acting rows before re-inserting
            self::upsertMember($tripId, $actingUserId, $actingUserRole);

            $delStmt = $pdo->prepare('DELETE FROM trip_crew WHERE trip_id = :trip_id AND (user_id IS NULL OR user_id != :acting_uid)');
            $delStmt->execute([
                'trip_id' => $tripId,
                'acting_uid' => $actingUserId,
            ]);

            $insStmt = $pdo->prepare('
                INSERT INTO trip_crew (trip_id, user_id, name, role)
                VALUES (:trip_id, :user_id, :name, :role)
            ');

            $seenUserIds = [$actingUserId => true];
            $seenNames = [];

            foreach ($entries as $entry) {
                $type = (($entry['type'] ?? 'guest') === 'sillage') ? 'sillage' : 'guest';
                $rawIdentifier = isset($entry['identifier']) ? trim((string)$entry['identifier']) : '';
                $rawUserId = isset($entry['user_id']) && is_numeric($entry['user_id']) ? (int)$entry['user_id'] : 0;
                $role = self::sanitizeRole($entry['role'] ?? 'crew');

                if ($type === 'sillage') {
                    $matchedUser = null;
                    if ($rawUserId > 0 && isset($allowedById[$rawUserId])) {
                        $matchedUser = User::findById($rawUserId);
                    } elseif ($rawIdentifier !== '') {
                        $matchedUser = User::findByEmail($rawIdentifier);
                    } else {
                        continue;
                    }

                    if ($matchedUser === null) {
                        if ($rawIdentifier !== '') {
                            $notFound[] = $rawIdentifier;
                        }
                        continue;
                    }

                    if (isset($seenUserIds[$matchedUser->id])) {
                        continue;
                    }
                    $seenUserIds[$matchedUser->id] = true;
                    unset($existingLinked[$matchedUser->id]);
                    $insStmt->execute([
                        'trip_id' => $tripId,
                        'user_id' => $matchedUser->id,
                        'name' => $matchedUser->username,
                        'role' => $role,
                    ]);
                } else {
                    if ($rawIdentifier === '') {
                        continue;
                    }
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

            // Re-insert any previously linked Sillage members that weren't in the submitted form
            foreach ($existingLinked as $uid => $info) {
                if (isset($seenUserIds[$uid])) {
                    continue;
                }
                $insStmt->execute([
                    'trip_id' => $tripId,
                    'user_id' => $uid,
                    'name' => $info['name'],
                    'role' => $info['role'],
                ]);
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

        return ['not_found' => array_values(array_unique($notFound))];
    }

    /**
     * Returns boat co-owners (id + username) across all boats accessible to $userId
     * for 1-click quick-add suggestions in the trip form.
     *
     * @return array<int, array{id: int, username: string}>
     */
    public static function getSuggestedCoownersForUser(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT DISTINCT u.id, u.username
            FROM boat_coowners bc_other
            JOIN boat_coowners bc_me ON bc_me.boat_id = bc_other.boat_id
            JOIN users u ON u.id = bc_other.user_id
            WHERE bc_me.user_id = :uid_me
              AND bc_other.user_id != :uid_self
            ORDER BY u.username ASC
        ');
        $stmt->execute([
            'uid_me' => $userId,
            'uid_self' => $userId,
        ]);
        $rows = [];
        foreach ($stmt->fetchAll() as $row) {
            $rows[] = [
                'id' => (int)$row['id'],
                'username' => (string)$row['username'],
            ];
        }
        return $rows;
    }
}
