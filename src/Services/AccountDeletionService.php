<?php
namespace App\Services;

use App\Models\Boat;
use App\Models\Trip;
use App\Models\User;
use App\Utils\Database;
use App\Utils\RateLimiter;
use PDO;

/**
 * Atomic account deletion service shared between the web UI and the JSON API.
 *
 * Enforces GDPR erasure for solo resources and personal data while preserving
 * shared boats and shared trips for remaining co-owners and crew members.
 */
class AccountDeletionService {
    public const STATUS_DELETED = 'deleted';
    public const STATUS_NOT_FOUND = 'not_found';
    public const STATUS_LAST_ADMIN = 'last_admin';
    public const STATUS_RATE_LIMITED = 'rate_limited';
    public const STATUS_PASSWORD_REQUIRED = 'password_required';
    public const STATUS_INVALID_PASSWORD = 'invalid_password';

    public const RATE_LIMIT_ACTION = 'delete_account_user';

    /**
     * Per-user rate-limit bucket key following the repository convention (`user:<id>`).
     */
    public static function rateLimitKey(int $userId): string {
        return 'user:' . $userId;
    }

    /**
     * Enforces account-deletion security checks (last-admin guard, per-user rate limiting,
     * password re-authentication) and then executes the atomic deletion.
     *
     * Guard order is strict:
     * 1. Account existence check.
     * 2. Last-admin guard BEFORE checking or consuming any rate-limit attempt.
     * 3. Rate-limit check (`delete_account_user`, key `user:<id>`).
     * 4. Non-empty `current_password` check (missing password does not count as a failed guess).
     * 5. `password_verify()` against the stored hash; increments the rate limit ONLY on mismatch.
     * 6. Atomic `deleteUser($userId)` (re-verifies existence and last-admin under BEGIN IMMEDIATE).
     *
     * @return array{
     *     status: 'deleted'|'not_found'|'last_admin'|'rate_limited'|'password_required'|'invalid_password',
     *     retry_after?: int
     * }
     */
    public static function deleteWithPassword(int $userId, string $currentPassword, ?int $now = null): array {
        $user = User::findById($userId);
        if ($user === null) {
            return ['status' => self::STATUS_NOT_FOUND];
        }

        if ($user->isAdmin() && self::isLastAdmin($userId)) {
            return ['status' => self::STATUS_LAST_ADMIN];
        }

        $limitKey = self::rateLimitKey($userId);
        if (RateLimiter::tooManyAttempts(self::RATE_LIMIT_ACTION, $limitKey, $now)) {
            return [
                'status' => self::STATUS_RATE_LIMITED,
                'retry_after' => RateLimiter::retryAfter(self::RATE_LIMIT_ACTION, $limitKey, $now),
            ];
        }

        if ($currentPassword === '') {
            return ['status' => self::STATUS_PASSWORD_REQUIRED];
        }

        if (!password_verify($currentPassword, $user->password_hash)) {
            RateLimiter::hit(self::RATE_LIMIT_ACTION, $limitKey, $now);
            return ['status' => self::STATUS_INVALID_PASSWORD];
        }

        return self::deleteUser($userId);
    }

    /**
     * Returns true when $userId is an administrator and no other admin account exists.
     */
    public static function isLastAdmin(int $userId): bool {
        $pdo = Database::getConnection();
        return self::isLastAdminWithConnection($pdo, $userId);
    }

    /**
     * Computes the exact impact counters to display before confirming account deletion.
     *
     * @return array{
     *     solo_trips: int,
     *     shared_trips: int,
     *     solo_boats: int,
     *     shared_boats: int,
     *     passkeys: int,
     *     api_tokens: int,
     *     is_last_admin: bool
     * }
     */
    public static function getImpactSummary(int $userId): array {
        $pdo = Database::getConnection();

        $tripStmt = $pdo->prepare('
            SELECT
                COALESCE(SUM(CASE WHEN NOT EXISTS (
                    SELECT 1 FROM trip_crew tc_other
                    WHERE tc_other.trip_id = t.id
                      AND tc_other.user_id IS NOT NULL
                      AND tc_other.user_id != :user_id_solo
                ) THEN 1 ELSE 0 END), 0) AS solo_trips,
                COALESCE(SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM trip_crew tc_other
                    WHERE tc_other.trip_id = t.id
                      AND tc_other.user_id IS NOT NULL
                      AND tc_other.user_id != :user_id_shared
                ) THEN 1 ELSE 0 END), 0) AS shared_trips
            FROM trips t
            WHERE EXISTS (
                SELECT 1 FROM trip_crew tc
                WHERE tc.trip_id = t.id AND tc.user_id = :user_id
            )
        ');
        $tripStmt->execute([
            'user_id' => $userId,
            'user_id_solo' => $userId,
            'user_id_shared' => $userId,
        ]);
        $tripRow = $tripStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $boatStmt = $pdo->prepare('
            SELECT
                COALESCE(SUM(CASE WHEN NOT EXISTS (
                    SELECT 1 FROM boat_coowners bc_other
                    WHERE bc_other.boat_id = b.id
                      AND bc_other.user_id != :user_id_solo
                ) THEN 1 ELSE 0 END), 0) AS solo_boats,
                COALESCE(SUM(CASE WHEN EXISTS (
                    SELECT 1 FROM boat_coowners bc_other
                    WHERE bc_other.boat_id = b.id
                      AND bc_other.user_id != :user_id_shared
                ) THEN 1 ELSE 0 END), 0) AS shared_boats
            FROM boats b
            WHERE EXISTS (
                SELECT 1 FROM boat_coowners bc
                WHERE bc.boat_id = b.id AND bc.user_id = :user_id
            )
        ');
        $boatStmt->execute([
            'user_id' => $userId,
            'user_id_solo' => $userId,
            'user_id_shared' => $userId,
        ]);
        $boatRow = $boatStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $passkeyStmt = $pdo->prepare('SELECT COUNT(*) FROM user_passkeys WHERE user_id = :user_id');
        $passkeyStmt->execute(['user_id' => $userId]);

        $tokenStmt = $pdo->prepare('SELECT COUNT(*) FROM api_tokens WHERE user_id = :user_id');
        $tokenStmt->execute(['user_id' => $userId]);

        return [
            'solo_trips' => (int)($tripRow['solo_trips'] ?? 0),
            'shared_trips' => (int)($tripRow['shared_trips'] ?? 0),
            'solo_boats' => (int)($boatRow['solo_boats'] ?? 0),
            'shared_boats' => (int)($boatRow['shared_boats'] ?? 0),
            'passkeys' => (int)$passkeyStmt->fetchColumn(),
            'api_tokens' => (int)$tokenStmt->fetchColumn(),
            'is_last_admin' => self::isLastAdminWithConnection($pdo, $userId),
        ];
    }

    /**
     * Atomically deletes a user account and all its solo resources, leaves shared boats
     * and shared trips cleanly, purges user rate-limit buckets, and removes solo GPX/JSON
     * files from disk after the database transaction commits.
     *
     * @return array{status: 'deleted'|'not_found'|'last_admin'}
     */
    public static function deleteUser(int $userId): array {
        $pdo = Database::getConnection();
        if ($pdo->inTransaction()) {
            throw new \LogicException('AccountDeletionService::deleteUser() must not be called inside an active transaction.');
        }

        $filesToDelete = [];
        $dirsToClean = [];

        // Acquire the SQLite write lock upfront: under WAL mode, a DEFERRED transaction
        // that reads before writing fails immediately with "database is locked" on write
        // contention without waiting for busy_timeout.
        $pdo->exec('BEGIN IMMEDIATE');

        try {
            // 1. Re-verify account existence and last-admin guard atomically under the write lock
            $user = User::findById($userId);
            if ($user === null) {
                $pdo->exec('ROLLBACK');
                return ['status' => self::STATUS_NOT_FOUND];
            }

            if ($user->isAdmin()) {
                $adminCount = (int)$pdo->query('SELECT COUNT(*) FROM users WHERE is_admin = 1')->fetchColumn();
                if ($adminCount <= 1) {
                    $pdo->exec('ROLLBACK');
                    return ['status' => self::STATUS_LAST_ADMIN];
                }
            }

            // 2. Collect shared boats, solo boats, solo trips, and solo trip disk paths before mutations
            $sharedBoats = self::findSharedBoats($pdo, $userId);
            $soloBoats = self::findSoloBoats($pdo, $userId);
            $soloTrips = self::findSoloTrips($pdo, $userId);

            $soloTripIds = [];
            foreach ($soloTrips as $trip) {
                $soloTripIds[] = $trip->id;
                $collected = GpxTrackService::collectTripFiles($trip);
                foreach ($collected['files'] as $file) {
                    $filesToDelete[] = $file;
                }
                foreach ($collected['dirs'] as $dir) {
                    $dirsToClean[] = $dir;
                }
            }

            // 3. Leave shared boats first (before removing trip_crew rows so Boat::leaveCoownership()
            //    can unlink trips shared only with non-co-owners and promote boats.user_id)
            foreach ($sharedBoats as $boat) {
                $boat->leaveCoownership($userId);
            }

            // 4. Delete solo trips (cascades to trip_steps, trip_links, gpx_tracks, trip_crew, invitations)
            if (!empty($soloTripIds)) {
                foreach (array_chunk($soloTripIds, 500) as $chunk) {
                    $placeholders = implode(',', array_fill(0, count($chunk), '?'));
                    $delTripsStmt = $pdo->prepare("DELETE FROM trips WHERE id IN ({$placeholders})");
                    $delTripsStmt->execute($chunk);
                }
            }

            // 5. Leave shared trips completely so no residual username remains in trip_crew
            $leaveCrewStmt = $pdo->prepare('DELETE FROM trip_crew WHERE user_id = :user_id');
            $leaveCrewStmt->execute(['user_id' => $userId]);

            // 6. Delete solo boats via Boat::delete() so surviving shared trips keep boat_name before
            //    ON DELETE SET NULL unlinks boat_id, and equipment/provisions/invitations cascade
            foreach ($soloBoats as $boat) {
                $boat->delete();
            }

            // 7. Delete the user (cascades passkeys, api_tokens, oauth_auth_codes, received invitations;
            //    sets NULL on trips.user_id, boats.user_id, sent invitations) and purge rate_limits buckets
            $delUserStmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
            $delUserStmt->execute(['id' => $userId]);

            self::purgeUserRateLimits($pdo, $userId, $user->email);

            // 8. Commit database changes before touching the filesystem
            $pdo->exec('COMMIT');
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable $_) {
                }
            }
            throw $e;
        }

        // Post-commit disk cleanup: remove collected solo GPX/JSON files and empty directories,
        // including the legacy GPX_PATH/{user_id} folder if nothing remains inside it.
        $dirsToClean[] = GPX_PATH . '/' . $userId;
        GpxTrackService::deleteCollectedFiles($filesToDelete, $dirsToClean);

        return ['status' => self::STATUS_DELETED];
    }

    private static function isLastAdminWithConnection(PDO $pdo, int $userId): bool {
        $stmt = $pdo->prepare('
            SELECT
                CASE
                    WHEN EXISTS (SELECT 1 FROM users WHERE id = :id AND is_admin = 1)
                     AND (SELECT COUNT(*) FROM users WHERE is_admin = 1) <= 1
                    THEN 1
                    ELSE 0
                END
        ');
        $stmt->execute(['id' => $userId]);
        return (int)$stmt->fetchColumn() === 1;
    }

    /**
     * @return Boat[]
     */
    private static function findSharedBoats(PDO $pdo, int $userId): array {
        $stmt = $pdo->prepare('
            SELECT b.*
            FROM boats b
            WHERE EXISTS (
                SELECT 1 FROM boat_coowners bc
                WHERE bc.boat_id = b.id AND bc.user_id = :user_id
            )
              AND EXISTS (
                SELECT 1 FROM boat_coowners bc_other
                WHERE bc_other.boat_id = b.id AND bc_other.user_id != :user_id_other
            )
        ');
        $stmt->execute([
            'user_id' => $userId,
            'user_id_other' => $userId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, Boat::class);
    }

    /**
     * @return Boat[]
     */
    private static function findSoloBoats(PDO $pdo, int $userId): array {
        $stmt = $pdo->prepare('
            SELECT b.*
            FROM boats b
            WHERE EXISTS (
                SELECT 1 FROM boat_coowners bc
                WHERE bc.boat_id = b.id AND bc.user_id = :user_id
            )
              AND NOT EXISTS (
                SELECT 1 FROM boat_coowners bc_other
                WHERE bc_other.boat_id = b.id AND bc_other.user_id != :user_id_other
            )
        ');
        $stmt->execute([
            'user_id' => $userId,
            'user_id_other' => $userId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, Boat::class);
    }

    /**
     * @return Trip[]
     */
    private static function findSoloTrips(PDO $pdo, int $userId): array {
        $stmt = $pdo->prepare('
            SELECT t.*
            FROM trips t
            WHERE EXISTS (
                SELECT 1 FROM trip_crew tc
                WHERE tc.trip_id = t.id AND tc.user_id = :user_id
            )
              AND NOT EXISTS (
                SELECT 1 FROM trip_crew tc_other
                WHERE tc_other.trip_id = t.id
                  AND tc_other.user_id IS NOT NULL
                  AND tc_other.user_id != :user_id_other
            )
        ');
        $stmt->execute([
            'user_id' => $userId,
            'user_id_other' => $userId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, Trip::class);
    }

    private static function purgeUserRateLimits(PDO $pdo, int $userId, string $email): void {
        if (!$pdo->query('SELECT 1 FROM rate_limits LIMIT 1')->fetchColumn()) {
            return;
        }

        $userKey = self::rateLimitKey($userId);
        try {
            $buckets = [
                RateLimiter::bucket(self::RATE_LIMIT_ACTION, $userKey),
                RateLimiter::bucket('coowner_add_user', $userKey),
                RateLimiter::bucket('barcode_lookup_user', $userKey),
            ];

            $normalizedEmail = strtolower(trim($email));
            if ($normalizedEmail !== '') {
                $buckets[] = RateLimiter::bucket('login_account', $normalizedEmail);
            }
        } catch (\RuntimeException $e) {
            // HMAC buckets expire on their own within 15-60 min; a missing/corrupt secret key
            // must not prevent an account from being deleted.
            error_log('AccountDeletionService: skipped rate_limits purge: ' . $e->getMessage());
            return;
        }

        $buckets = array_values(array_unique($buckets));
        $placeholders = implode(',', array_fill(0, count($buckets), '?'));
        $stmt = $pdo->prepare("DELETE FROM rate_limits WHERE bucket IN ({$placeholders})");
        $stmt->execute($buckets);
    }
}
