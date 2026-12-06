<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class Boat {
    public const TYPES = [
        'sailboat',
        'catamaran',
        'trimaran',
        'motorboat',
        'rib',
        'other',
    ];

    public int $id;
    public int $user_id;
    public string $name;
    public ?string $boat_type = null;
    public ?string $builder = null;
    public ?string $model = null;
    public ?int $year = null;
    public ?string $home_port = null;
    public ?float $length_m = null;
    public ?float $beam_m = null;
    public ?float $draft_m = null;
    public ?float $air_draft_m = null;
    public ?int $displacement_kg = null;
    public ?float $sail_area_m2 = null;
    public ?string $engine = null;
    public ?int $fuel_capacity_l = null;
    public ?int $water_capacity_l = null;
    public ?string $registration_number = null;
    public ?string $hin = null;
    public ?string $flag = null;
    public ?string $mmsi = null;
    public ?string $call_sign = null;
    public ?string $notes = null;
    public string $created_at;
    public string $updated_at;

    // Aggregated stats populated by list queries
    public int $trips_count = 0;
    public float $total_distance_meters = 0.0;
    public int $total_days = 0;
    public bool $is_coowner = false;
    public int $coowners_count = 0;
    public ?string $owner_username = null;

    public function getTotalDistanceNm(): float {
        return round($this->total_distance_meters / 1852.0, 1);
    }

    public function getDisplaySubtitle(): string {
        $parts = [];
        $builderModel = trim(($this->builder ?? '') . ' ' . ($this->model ?? ''));
        if ($builderModel !== '') {
            $parts[] = $builderModel;
        }
        if ($this->year !== null) {
            $parts[] = (string)$this->year;
        }
        return implode(' · ', $parts);
    }

    public function getTypeIcon(): string {
        return match ($this->boat_type) {
            'motorboat', 'rib' => '🚤',
            default => '⛵',
        };
    }

    public static function sanitizeFloat(mixed $value): ?float {
        if ($value === null) {
            return null;
        }
        $str = trim(str_replace(',', '.', (string)$value));
        if ($str === '' || !is_numeric($str)) {
            return null;
        }
        $float = (float)$str;
        return $float >= 0 ? $float : null;
    }

    public static function sanitizeInt(mixed $value, ?int $min = 0, ?int $max = null): ?int {
        if ($value === null) {
            return null;
        }
        $str = trim((string)$value);
        if ($str === '' || !is_numeric($str)) {
            return null;
        }
        $int = (int)$str;
        if ($min !== null && $int < $min) {
            return null;
        }
        if ($max !== null && $int > $max) {
            return null;
        }
        return $int;
    }

    public static function sanitizeString(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        $str = trim((string)$value);
        return $str === '' ? null : $str;
    }

    public static function sanitizeDate(mixed $value): ?string {
        if ($value === null) {
            return null;
        }
        $str = trim((string)$value);
        if ($str === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $str)) {
            return null;
        }
        $dt = \DateTimeImmutable::createFromFormat('!Y-m-d', $str);
        return ($dt && $dt->format('Y-m-d') === $str) ? $str : null;
    }

    public static function sanitizeType(?string $type): ?string {
        $type = self::sanitizeString($type);
        if ($type === null) {
            return null;
        }
        return in_array($type, self::TYPES, true) ? $type : null;
    }

    /**
     * Single source of truth for normalizing boat input fields.
     *
     * @return array<string, mixed>|null Null if required name is missing.
     */
    private static function normalizeData(array $data): ?array {
        $name = self::sanitizeString($data['name'] ?? null);
        if ($name === null) {
            return null;
        }

        return [
            'name' => $name,
            'boat_type' => self::sanitizeType($data['boat_type'] ?? null),
            'builder' => self::sanitizeString($data['builder'] ?? null),
            'model' => self::sanitizeString($data['model'] ?? null),
            'year' => self::sanitizeInt($data['year'] ?? null, 1800, 2100),
            'home_port' => self::sanitizeString($data['home_port'] ?? null),
            'length_m' => self::sanitizeFloat($data['length_m'] ?? null),
            'beam_m' => self::sanitizeFloat($data['beam_m'] ?? null),
            'draft_m' => self::sanitizeFloat($data['draft_m'] ?? null),
            'air_draft_m' => self::sanitizeFloat($data['air_draft_m'] ?? null),
            'displacement_kg' => self::sanitizeInt($data['displacement_kg'] ?? null, 0),
            'sail_area_m2' => self::sanitizeFloat($data['sail_area_m2'] ?? null),
            'engine' => self::sanitizeString($data['engine'] ?? null),
            'fuel_capacity_l' => self::sanitizeInt($data['fuel_capacity_l'] ?? null, 0),
            'water_capacity_l' => self::sanitizeInt($data['water_capacity_l'] ?? null, 0),
            'registration_number' => self::sanitizeString($data['registration_number'] ?? null),
            'hin' => self::sanitizeString($data['hin'] ?? null),
            'flag' => self::sanitizeString($data['flag'] ?? null),
            'mmsi' => self::sanitizeString($data['mmsi'] ?? null),
            'call_sign' => self::sanitizeString($data['call_sign'] ?? null),
            'notes' => self::sanitizeString($data['notes'] ?? null),
        ];
    }

    private function toPersistenceParams(): array {
        return [
            'name' => $this->name,
            'boat_type' => $this->boat_type,
            'builder' => $this->builder,
            'model' => $this->model,
            'year' => $this->year,
            'home_port' => $this->home_port,
            'length_m' => $this->length_m,
            'beam_m' => $this->beam_m,
            'draft_m' => $this->draft_m,
            'air_draft_m' => $this->air_draft_m,
            'displacement_kg' => $this->displacement_kg,
            'sail_area_m2' => $this->sail_area_m2,
            'engine' => $this->engine,
            'fuel_capacity_l' => $this->fuel_capacity_l,
            'water_capacity_l' => $this->water_capacity_l,
            'registration_number' => $this->registration_number,
            'hin' => $this->hin,
            'flag' => $this->flag,
            'mmsi' => $this->mmsi,
            'call_sign' => $this->call_sign,
            'notes' => $this->notes,
        ];
    }

    private static function runInTransaction(callable $operation): void {
        $pdo = Database::getConnection();
        $started = !$pdo->inTransaction();
        if ($started) {
            $pdo->beginTransaction();
        }
        try {
            $operation($pdo);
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
     * @return Boat[]
     */
    public static function findAllByUser(int $userId): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT
                b.*,
                u.username AS owner_username,
                CASE WHEN b.user_id = :user_id_case THEN 0 ELSE 1 END AS is_coowner,
                (SELECT COUNT(*) FROM boat_coowners bc_cnt WHERE bc_cnt.boat_id = b.id) AS coowners_count,
                COALESCE(trip_agg.trips_count, 0) AS trips_count,
                COALESCE(trip_agg.total_days, 0) AS total_days,
                COALESCE(dist_agg.total_distance_meters, 0) AS total_distance_meters
            FROM boats b
            JOIN users u ON u.id = b.user_id
            LEFT JOIN (
                SELECT
                    t.boat_id,
                    COUNT(t.id) AS trips_count,
                    SUM(CAST(MAX(1, COALESCE(julianday(t.end_date) - julianday(t.start_date) + 1, 1)) AS INTEGER)) AS total_days
                FROM trips t
                WHERE t.boat_id IS NOT NULL
                  AND (
                      t.user_id = :user_id_trips
                      OR EXISTS (SELECT 1 FROM trip_crew tc WHERE tc.trip_id = t.id AND tc.user_id = :user_id_trips_crew)
                  )
                GROUP BY t.boat_id
            ) trip_agg ON trip_agg.boat_id = b.id
            LEFT JOIN (
                SELECT
                    t.boat_id,
                    SUM(g.distance_meters) AS total_distance_meters
                FROM trips t
                JOIN trip_steps s ON s.trip_id = t.id
                JOIN gpx_tracks g ON g.trip_step_id = s.id
                WHERE t.boat_id IS NOT NULL
                  AND (
                      t.user_id = :user_id_dist
                      OR EXISTS (SELECT 1 FROM trip_crew tc WHERE tc.trip_id = t.id AND tc.user_id = :user_id_dist_crew)
                  )
                GROUP BY t.boat_id
            ) dist_agg ON dist_agg.boat_id = b.id
            WHERE b.user_id = :user_id
               OR EXISTS (
                   SELECT 1 FROM boat_coowners bc
                   WHERE bc.boat_id = b.id AND bc.user_id = :user_id_coowner
               )
            ORDER BY b.name ASC
        ');
        $stmt->execute([
            'user_id' => $userId,
            'user_id_case' => $userId,
            'user_id_coowner' => $userId,
            'user_id_trips' => $userId,
            'user_id_trips_crew' => $userId,
            'user_id_dist' => $userId,
            'user_id_dist_crew' => $userId,
        ]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    public function isOwner(int $userId): bool {
        return (int)$this->user_id === $userId;
    }

    public function isCoowner(int $userId): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT 1 FROM boat_coowners WHERE boat_id = :boat_id AND user_id = :user_id LIMIT 1');
        $stmt->execute([
            'boat_id' => $this->id,
            'user_id' => $userId,
        ]);
        return (bool)$stmt->fetchColumn();
    }

    public function hasAccess(int $userId): bool {
        return $this->isOwner($userId) || $this->isCoowner($userId);
    }

    public function hasCoowners(): bool {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT 1 FROM boat_coowners WHERE boat_id = :boat_id LIMIT 1');
        $stmt->execute(['boat_id' => $this->id]);
        return (bool)$stmt->fetchColumn();
    }

    public function getOwner(): ?User {
        return User::findById($this->user_id);
    }

    /**
     * @return array<int, array{id: int, username: string, created_at: string}>
     */
    public function getCoowners(): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT u.id, u.username, bc.created_at
            FROM boat_coowners bc
            JOIN users u ON u.id = bc.user_id
            WHERE bc.boat_id = :boat_id
            ORDER BY u.username ASC
        ');
        $stmt->execute(['boat_id' => $this->id]);
        return $stmt->fetchAll();
    }

    public function addCoowner(int $userId): bool {
        if ($this->isOwner($userId) || $this->isCoowner($userId)) {
            return false;
        }
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('INSERT INTO boat_coowners (boat_id, user_id) VALUES (:boat_id, :user_id)');
        try {
            return $stmt->execute([
                'boat_id' => $this->id,
                'user_id' => $userId,
            ]);
        } catch (\PDOException $e) {
            return false;
        }
    }

    public function removeCoowner(int $userId): void {
        self::runInTransaction(function (PDO $pdo) use ($userId): void {
            // Snapshot current boat name before unlinking this user's trips
            $unlinkStmt = $pdo->prepare('
                UPDATE trips
                SET boat_name = :boat_name, boat_id = NULL
                WHERE boat_id = :boat_id AND user_id = :user_id
            ');
            $unlinkStmt->execute([
                'boat_name' => $this->name,
                'boat_id' => $this->id,
                'user_id' => $userId,
            ]);

            $stmt = $pdo->prepare('DELETE FROM boat_coowners WHERE boat_id = :boat_id AND user_id = :user_id');
            $stmt->execute([
                'boat_id' => $this->id,
                'user_id' => $userId,
            ]);
        });
    }

    /**
     * Allows any co-owner (including the original creator, if another co-owner exists)
     * to leave the boat cleanly while preserving trip history and transferring ownership if needed.
     */
    public function leaveCoownership(int $userId): bool {
        if ($this->isCoowner($userId)) {
            $this->removeCoowner($userId);
            return true;
        }

        if (!$this->isOwner($userId)) {
            return false;
        }

        $pdo = Database::getConnection();
        $nextStmt = $pdo->prepare('SELECT user_id FROM boat_coowners WHERE boat_id = :boat_id ORDER BY id ASC LIMIT 1');
        $nextStmt->execute(['boat_id' => $this->id]);
        $nextOwnerId = $nextStmt->fetchColumn();
        if (!$nextOwnerId) {
            return false;
        }
        $nextOwnerId = (int)$nextOwnerId;

        self::runInTransaction(function (PDO $pdo) use ($userId, $nextOwnerId): void {
            // Snapshot current boat name before unlinking the leaving owner's trips
            $unlinkStmt = $pdo->prepare('
                UPDATE trips
                SET boat_name = :boat_name, boat_id = NULL
                WHERE boat_id = :boat_id AND user_id = :user_id
            ');
            $unlinkStmt->execute([
                'boat_name' => $this->name,
                'boat_id' => $this->id,
                'user_id' => $userId,
            ]);

            // Promote next co-owner to primary owner and remove them from boat_coowners
            $promoteStmt = $pdo->prepare('UPDATE boats SET user_id = :new_owner_id, updated_at = CURRENT_TIMESTAMP WHERE id = :boat_id');
            $promoteStmt->execute([
                'new_owner_id' => $nextOwnerId,
                'boat_id' => $this->id,
            ]);

            $delStmt = $pdo->prepare('DELETE FROM boat_coowners WHERE boat_id = :boat_id AND user_id = :user_id');
            $delStmt->execute([
                'boat_id' => $this->id,
                'user_id' => $nextOwnerId,
            ]);
        });

        $this->user_id = $nextOwnerId;
        return true;
    }

    public static function findById(int $id): ?Boat {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM boats WHERE id = :id');
        $stmt->execute(['id' => $id]);
        $stmt->setFetchMode(PDO::FETCH_CLASS, self::class);
        $boat = $stmt->fetch();
        return $boat ?: null;
    }

    public static function create(int $userId, array $data): ?Boat {
        $normalized = self::normalizeData($data);
        if ($normalized === null) {
            return null;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            INSERT INTO boats (
                user_id, name, boat_type, builder, model, year, home_port,
                length_m, beam_m, draft_m, air_draft_m, displacement_kg, sail_area_m2,
                engine, fuel_capacity_l, water_capacity_l,
                registration_number, hin, flag, mmsi, call_sign, notes
            ) VALUES (
                :user_id, :name, :boat_type, :builder, :model, :year, :home_port,
                :length_m, :beam_m, :draft_m, :air_draft_m, :displacement_kg, :sail_area_m2,
                :engine, :fuel_capacity_l, :water_capacity_l,
                :registration_number, :hin, :flag, :mmsi, :call_sign, :notes
            )
        ');

        $stmt->execute(array_merge(['user_id' => $userId], $normalized));
        return self::findById((int)$pdo->lastInsertId());
    }

    public function updateFromArray(array $data): bool {
        $normalized = self::normalizeData($data);
        if ($normalized === null) {
            return false;
        }

        foreach ($normalized as $field => $value) {
            $this->$field = $value;
        }

        $this->update();
        return true;
    }

    public function update(): void {
        self::runInTransaction(function (PDO $pdo): void {
            $stmt = $pdo->prepare('
                UPDATE boats SET
                    name = :name,
                    boat_type = :boat_type,
                    builder = :builder,
                    model = :model,
                    year = :year,
                    home_port = :home_port,
                    length_m = :length_m,
                    beam_m = :beam_m,
                    draft_m = :draft_m,
                    air_draft_m = :air_draft_m,
                    displacement_kg = :displacement_kg,
                    sail_area_m2 = :sail_area_m2,
                    engine = :engine,
                    fuel_capacity_l = :fuel_capacity_l,
                    water_capacity_l = :water_capacity_l,
                    registration_number = :registration_number,
                    hin = :hin,
                    flag = :flag,
                    mmsi = :mmsi,
                    call_sign = :call_sign,
                    notes = :notes,
                    updated_at = CURRENT_TIMESTAMP
                WHERE id = :id
            ');

            $stmt->execute(array_merge($this->toPersistenceParams(), ['id' => $this->id]));

            // Keep trips.boat_name in sync so history stays preserved even if the boat is deleted
            $syncStmt = $pdo->prepare('UPDATE trips SET boat_name = :boat_name WHERE boat_id = :boat_id');
            $syncStmt->execute([
                'boat_name' => $this->name,
                'boat_id' => $this->id,
            ]);
        });
    }

    public function delete(): void {
        self::runInTransaction(function (PDO $pdo): void {
            // Snapshot current boat name onto linked trips before ON DELETE SET NULL unlinks them
            $preserveStmt = $pdo->prepare('UPDATE trips SET boat_name = :boat_name WHERE boat_id = :boat_id');
            $preserveStmt->execute([
                'boat_name' => $this->name,
                'boat_id' => $this->id,
            ]);

            $stmt = $pdo->prepare('DELETE FROM boats WHERE id = :id');
            $stmt->execute(['id' => $this->id]);
        });
    }

    public function getStats(?int $forUserId = null): array {
        return Trip::getUserStats($forUserId ?? $this->user_id, $this->id);
    }
}
