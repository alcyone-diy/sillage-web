<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class Trip {
    public const VALID_VISIBILITIES = ['private', 'unlisted', 'public'];

    public int $id;
    public ?int $user_id = null;
    public ?int $boat_id = null;
    public string $title;
    public ?string $start_date;
    public ?string $end_date;
    public ?string $boat_name;
    public ?string $comment;
    public string $visibility; // 'public', 'unlisted', 'private'
    public ?string $unlisted_token;
    public int $views_count;
    public bool $is_skipper = true;
    public string $created_at;
    public string $updated_at;
    public float $total_distance_meters = 0.0;
    public bool $is_shared_trip = false;
    public bool $has_boat_access = true;

    public function isSkipper(): bool {
        return (bool)$this->is_skipper;
    }

    public function hasAccess(int $userId): bool {
        return TripCrew::isMember($this->id, $userId);
    }

    public function canView(?int $userId, ?string $token = null): bool {
        if ($userId !== null && $this->hasAccess($userId)) {
            return true;
        }
        if ($this->visibility === 'public') {
            return true;
        }
        if ($this->visibility === 'unlisted') {
            return (
                $token !== null
                && $token !== ''
                && !empty($this->unlisted_token)
                && hash_equals($this->unlisted_token, $token)
            );
        }
        return false;
    }

    /**
     * Visibility from most to least private. Widening means moving up this list.
     */
    private const VISIBILITY_RANK = ['private' => 0, 'unlisted' => 1, 'public' => 2];

    /**
     * Whether $userId may make this trip more visible than it is now (private -> unlisted/public,
     * unlisted -> public). Making it more private is always allowed to every member.
     *
     * Rationale: a published track cannot be "un-seen" and reveals where a boat is and when, so
     * only the creator (trips.user_id) decides to expose it, while they are still on the crew.
     * Without a present creator (they left, or deleted their account: user_id is then NULL) any
     * member may, so nobody gets stuck with a trip nobody can publish.
     */
    public function canWidenVisibility(int $userId): bool {
        if (!$this->hasAccess($userId)) {
            return false;
        }
        if ($this->user_id === null || (int)$this->user_id === $userId) {
            return true;
        }
        return !TripCrew::isMember($this->id, (int)$this->user_id);
    }

    /**
     * Whether $userId may switch this trip to $newVisibility (unchanged or narrower: any member).
     */
    public function canChangeVisibilityTo(string $newVisibility, int $userId): bool {
        if (!$this->hasAccess($userId)) {
            return false;
        }
        $currentRank = self::VISIBILITY_RANK[$this->visibility] ?? 0;
        $newRank = self::VISIBILITY_RANK[$newVisibility] ?? 0;
        return $newRank <= $currentRank || $this->canWidenVisibility($userId);
    }

    public function getLinkedMemberCount(): int {
        return TripCrew::countLinkedMembers($this->id);
    }

    public function canDelete(int $userId): bool {
        return $this->hasAccess($userId) && $this->getLinkedMemberCount() <= 1;
    }

    public function canLeave(int $userId): bool {
        return $this->hasAccess($userId) && $this->getLinkedMemberCount() > 1;
    }

    public function leaveTrip(int $userId): bool {
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            $stmt = $pdo->prepare('
                DELETE FROM trip_crew
                WHERE trip_id = :trip_id
                  AND user_id = :user_id
                  AND (SELECT COUNT(*) FROM trip_crew WHERE trip_id = :trip_id_cnt AND user_id IS NOT NULL) > 1
            ');
            $stmt->execute([
                'trip_id' => $this->id,
                'user_id' => $userId,
                'trip_id_cnt' => $this->id,
            ]);
            $left = $stmt->rowCount() > 0;

            // GDPR (data minimisation): a creator who leaves must not stay attached to the trip through
            // trips.user_id, mirroring what account deletion does (ON DELETE SET NULL). Safe because GPX
            // storage is keyed by trip_{id} (older {user_id}/{trip_id}/ tracks are still found through
            // gpx_tracks.file_path) and canWidenVisibility already treats NULL as "no creator".
            if ($left) {
                $clear = $pdo->prepare('UPDATE trips SET user_id = NULL WHERE id = :id AND user_id = :user_id');
                $clear->execute(['id' => $this->id, 'user_id' => $userId]);
                if ($this->user_id !== null && (int)$this->user_id === $userId) {
                    $this->user_id = null;
                }
            }

            if ($started) {
                $pdo->commit();
            }
            return $left;
        } catch (\Throwable $e) {
            if ($started && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public function getDurationDays(): int {
        if (!empty($this->start_date) && !empty($this->end_date)) {
            try {
                $start = new \DateTime($this->start_date);
                $end = new \DateTime($this->end_date);
                return max(1, $start->diff($end)->days + 1);
            } catch (\Throwable) {
                return 1;
            }
        }
        return 1;
    }

    public function getTotalDistanceNm(): float {
        return round($this->total_distance_meters / 1852.0, 1);
    }

    public static function findAllByUser(int $user_id, ?int $boat_id = null): array {
        $pdo = Database::getConnection();
        $sql = '
            SELECT 
                t.*,
                COALESCE(b.name, t.boat_name) AS boat_name,
                CASE WHEN tc.role = \'skipper\' THEN 1 ELSE 0 END AS is_skipper,
                CASE WHEN (SELECT COUNT(*) FROM trip_crew tc_cnt WHERE tc_cnt.trip_id = t.id AND tc_cnt.user_id IS NOT NULL) > 1 THEN 1 ELSE 0 END AS is_shared_trip,
                CASE
                    WHEN t.boat_id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM boat_coowners bc WHERE bc.boat_id = t.boat_id AND bc.user_id = :uid_boat_member
                    ) THEN 1 ELSE 0
                END AS has_boat_access,
                COALESCE(SUM(g.distance_meters), 0) AS total_distance_meters
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id AND tc.user_id = :user_id
            LEFT JOIN boats b ON b.id = t.boat_id
            LEFT JOIN trip_steps s ON s.trip_id = t.id
            LEFT JOIN gpx_tracks g ON g.trip_step_id = s.id
            WHERE 1=1
        ';
        $params = [
            'user_id' => $user_id,
            'uid_boat_member' => $user_id,
        ];
        if ($boat_id !== null) {
            $sql .= ' AND t.boat_id = :boat_id';
            $params['boat_id'] = $boat_id;
        }
        $sql .= '
            GROUP BY t.id
            ORDER BY t.start_date DESC, t.created_at DESC
        ';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public static function findByBoatId(int $boat_id, int $user_id): array {
        return self::findAllByUser($user_id, $boat_id);
    }

    public static function findById(int $id): ?Trip {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT t.*, COALESCE(b.name, t.boat_name) AS boat_name
            FROM trips t
            LEFT JOIN boats b ON b.id = t.boat_id
            WHERE t.id = :id
        ');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $trip = $stmt->fetch();
        return $trip ?: null;
    }
    
    public static function findByToken(string $token): ?Trip {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT t.*, COALESCE(b.name, t.boat_name) AS boat_name
            FROM trips t
            LEFT JOIN boats b ON b.id = t.boat_id
            WHERE t.unlisted_token = :token
        ');
        $stmt->execute(['token' => $token]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $trip = $stmt->fetch();
        return $trip ?: null;
    }

    public static function sanitizeVisibility(mixed $value, string $fallback = 'private'): string {
        if (is_string($value)) {
            $trimmed = trim($value);
            if (in_array($trimmed, self::VALID_VISIBILITIES, true)) {
                return $trimmed;
            }
        }
        return in_array($fallback, self::VALID_VISIBILITIES, true) ? $fallback : 'private';
    }

    public static function create(int $user_id, string $title, ?string $start_date, ?string $end_date, ?string $boat_name, ?string $comment, string $visibility = 'private', bool $is_skipper = true, ?int $boat_id = null): ?Trip {
        $pdo = Database::getConnection();
        $visibility = self::sanitizeVisibility($visibility, 'private');
        $token = ($visibility === 'unlisted') ? bin2hex(random_bytes(16)) : null;
        
        $stmt = $pdo->prepare('INSERT INTO trips (user_id, boat_id, title, start_date, end_date, boat_name, comment, visibility, unlisted_token, is_skipper) VALUES (:user_id, :boat_id, :title, :start_date, :end_date, :boat_name, :comment, :visibility, :unlisted_token, :is_skipper)');
        $stmt->execute([
            'user_id' => $user_id,
            'boat_id' => $boat_id,
            'title' => $title,
            'start_date' => $start_date,
            'end_date' => $end_date,
            'boat_name' => $boat_name,
            'comment' => $comment,
            'visibility' => $visibility,
            'unlisted_token' => $token,
            'is_skipper' => (int) $is_skipper
        ]);

        $tripId = (int)$pdo->lastInsertId();
        TripCrew::upsertMember($tripId, $user_id, $is_skipper ? 'skipper' : 'crew');
        
        return self::findById($tripId);
    }

    public function update(): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE trips SET boat_id = :boat_id, title = :title, start_date = :start_date, end_date = :end_date, boat_name = :boat_name, comment = :comment, visibility = :visibility, unlisted_token = :unlisted_token, is_skipper = :is_skipper, updated_at = CURRENT_TIMESTAMP WHERE id = :id');
        $stmt->execute([
            'boat_id' => $this->boat_id,
            'title' => $this->title,
            'start_date' => $this->start_date,
            'end_date' => $this->end_date,
            'boat_name' => $this->boat_name,
            'comment' => $this->comment,
            'visibility' => $this->visibility,
            'unlisted_token' => $this->unlisted_token,
            'is_skipper' => (int) $this->is_skipper,
            'id' => $this->id
        ]);
    }

    public function incrementViews(): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('UPDATE trips SET views_count = views_count + 1 WHERE id = :id');
        $stmt->execute(['id' => $this->id]);
        $this->views_count++;
    }

    public static function getPreviousBoatNames(int $user_id): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT DISTINCT t.boat_name
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id AND tc.user_id = :user_id
            WHERE t.boat_id IS NULL
              AND t.boat_name IS NOT NULL
              AND t.boat_name != ""
            ORDER BY t.boat_name ASC
        ');
        $stmt->execute(['user_id' => $user_id]);
        return $stmt->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function normalizeBoatNameKey(string $name): string {
        $trimmed = trim($name);
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($trimmed, 'UTF-8');
        }
        $lower = strtolower($trimmed);
        return strtr($lower, [
            'À' => 'à', 'Á' => 'á', 'Â' => 'â', 'Ã' => 'ã', 'Ä' => 'ä', 'Å' => 'å',
            'Æ' => 'æ', 'Ç' => 'ç', 'È' => 'è', 'É' => 'é', 'Ê' => 'ê', 'Ë' => 'ë',
            'Ì' => 'ì', 'Í' => 'í', 'Î' => 'î', 'Ï' => 'ï', 'Ñ' => 'ñ',
            'Ò' => 'ò', 'Ó' => 'ó', 'Ô' => 'ô', 'Õ' => 'õ', 'Ö' => 'ö', 'Œ' => 'œ',
            'Ù' => 'ù', 'Ú' => 'ú', 'Û' => 'û', 'Ü' => 'ü', 'Ý' => 'ý', 'Ÿ' => 'ÿ',
        ]);
    }

    /**
     * @return int[]
     */
    private static function findUnlinkedTripIdsByBoatName(int $userId, string $boatName): array {
        $targetKey = self::normalizeBoatNameKey($boatName);
        if ($targetKey === '') {
            return [];
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT t.id, t.boat_name
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id AND tc.user_id = :user_id
            WHERE t.boat_id IS NULL
              AND t.boat_name IS NOT NULL
              AND TRIM(t.boat_name) != ""
        ');
        $stmt->execute(['user_id' => $userId]);

        $ids = [];
        foreach ($stmt->fetchAll() as $row) {
            if (self::normalizeBoatNameKey((string)$row['boat_name']) === $targetKey) {
                $ids[] = (int)$row['id'];
            }
        }
        return $ids;
    }

    public static function countUnlinkedByBoatName(int $userId, string $boatName): int {
        return count(self::findUnlinkedTripIdsByBoatName($userId, $boatName));
    }

    public static function linkUnlinkedByBoatName(int $userId, int $boatId, string $boatName): int {
        $ids = self::findUnlinkedTripIdsByBoatName($userId, $boatName);
        if (empty($ids)) {
            return 0;
        }

        $pdo = Database::getConnection();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare("
            UPDATE trips
            SET boat_id = ?, boat_name = ?, updated_at = CURRENT_TIMESTAMP
            WHERE boat_id IS NULL
              AND EXISTS (SELECT 1 FROM trip_crew tc WHERE tc.trip_id = trips.id AND tc.user_id = ?)
              AND id IN ($placeholders)
        ");
        $stmt->execute(array_merge([$boatId, $boatName, $userId], $ids));
        return $stmt->rowCount();
    }

    /**
     * Get aggregated sailing statistics for a user
     *
     * @param int $userId
     * @return array{
     *     total_nm: float,
     *     skipper_nm: float,
     *     crew_nm: float,
     *     total_trips: int,
     *     skipper_trips: int,
     *     crew_trips: int,
     *     total_days: int,
     *     skipper_days: int,
     *     crew_days: int
     * }
     */
    public static function getUserStats(int $userId, ?int $boatId = null): array {
        $pdo = Database::getConnection();
        $boatFilterSql = $boatId !== null ? ' AND t.boat_id = :boat_id' : '';
        $params = ['user_id' => $userId];
        if ($boatId !== null) {
            $params['boat_id'] = $boatId;
        }

        // 1. Distance aggregates from tracks
        $stmtDist = $pdo->prepare('
            SELECT 
                COALESCE(SUM(g.distance_meters), 0) AS total_meters,
                COALESCE(SUM(CASE WHEN tc.role = \'skipper\' THEN g.distance_meters ELSE 0 END), 0) AS skipper_meters,
                COALESCE(SUM(CASE WHEN tc.role != \'skipper\' THEN g.distance_meters ELSE 0 END), 0) AS crew_meters
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id AND tc.user_id = :user_id
            JOIN trip_steps s ON s.trip_id = t.id
            JOIN gpx_tracks g ON g.trip_step_id = s.id
            WHERE 1=1' . $boatFilterSql . '
        ');
        $stmtDist->execute($params);
        $distRow = $stmtDist->fetch();

        $nmConversion = 1852.0;

        // 2. Trips and navigation days counts
        $stmtTrips = $pdo->prepare('
            SELECT 
                CASE WHEN tc.role = \'skipper\' THEN 1 ELSE 0 END AS is_skipper,
                CAST(MAX(1, COALESCE(julianday(t.end_date) - julianday(t.start_date) + 1, 1)) AS INTEGER) AS duration_days
            FROM trips t
            JOIN trip_crew tc ON tc.trip_id = t.id AND tc.user_id = :user_id
            WHERE 1=1' . $boatFilterSql . '
        ');
        $stmtTrips->execute($params);
        $trips = $stmtTrips->fetchAll();

        $totalTrips = 0;
        $skipperTrips = 0;
        $crewTrips = 0;
        $totalDays = 0;
        $skipperDays = 0;
        $crewDays = 0;

        foreach ($trips as $t) {
            $days = (int)($t['duration_days'] ?? 1);
            $totalTrips++;
            $totalDays += $days;

            if (!empty($t['is_skipper'])) {
                $skipperTrips++;
                $skipperDays += $days;
            } else {
                $crewTrips++;
                $crewDays += $days;
            }
        }

        return [
            'total_nm' => round(($distRow['total_meters'] ?? 0) / $nmConversion, 1),
            'skipper_nm' => round(($distRow['skipper_meters'] ?? 0) / $nmConversion, 1),
            'crew_nm' => round(($distRow['crew_meters'] ?? 0) / $nmConversion, 1),
            'total_trips' => $totalTrips,
            'skipper_trips' => $skipperTrips,
            'crew_trips' => $crewTrips,
            'total_days' => $totalDays,
            'skipper_days' => $skipperDays,
            'crew_days' => $crewDays,
        ];
    }
}
