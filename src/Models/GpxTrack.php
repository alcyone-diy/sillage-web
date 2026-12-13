<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class GpxTrack {
    public int $id;
    public int $trip_step_id;
    public string $file_path;
    public ?string $file_hash;
    public ?string $track_uuid;
    public ?string $start_time;
    public ?string $end_time;
    public ?float $distance_meters;
    public ?int $duration_seconds;
    public ?float $avg_speed_knots;
    public ?float $max_speed_knots;
    public string $created_at;

    public const PUBLIC_STATS_FIELDS = [
        'start_time',
        'end_time',
        'distance_meters',
        'duration_seconds',
        'avg_speed_knots',
        'max_speed_knots',
    ];

    /**
     * Returns only the public statistics safe to expose to frontend scripts.
     */
    public function toPublicStats(): array {
        return self::projectPublicStats($this);
    }

    /**
     * Projects a GpxTrack, generic object, or array onto the public stats allowlist.
     */
    public static function projectPublicStats(mixed $stats): array {
        $projected = [];
        foreach (self::PUBLIC_STATS_FIELDS as $field) {
            if (is_array($stats)) {
                $projected[$field] = $stats[$field] ?? null;
            } elseif (is_object($stats)) {
                $projected[$field] = $stats->$field ?? null;
            } else {
                $projected[$field] = null;
            }
        }
        return $projected;
    }

    public static function findByTripStepId(int $trip_step_id): array {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('SELECT * FROM gpx_tracks WHERE trip_step_id = :trip_step_id ORDER BY start_time ASC');
        $stmt->execute(['trip_step_id' => $trip_step_id]);
        return $stmt->fetchAll(PDO::FETCH_CLASS, self::class);
    }

    /**
     * Inserts a GPX track while enforcing per-trip uniqueness on file_hash and track_uuid.
     * Returns false when a duplicate already exists in the same trip; rethrows unexpected DB errors.
     */
    public static function create(int $trip_step_id, string $file_path, array $stats): bool {
        $pdo = Database::getConnection();
        $fileHash = isset($stats['file_hash']) && is_string($stats['file_hash']) && $stats['file_hash'] !== ''
            ? $stats['file_hash']
            : null;
        $trackUuid = isset($stats['track_uuid']) && is_string($stats['track_uuid']) && $stats['track_uuid'] !== ''
            ? $stats['track_uuid']
            : null;

        $inTx = false;
        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $inTx = true;

            $tripStmt = $pdo->prepare('SELECT trip_id FROM trip_steps WHERE id = :step_id');
            $tripStmt->execute(['step_id' => $trip_step_id]);
            $tripId = $tripStmt->fetchColumn();
            if ($tripId === false) {
                $pdo->exec('ROLLBACK');
                $inTx = false;
                return false;
            }
            $tripId = (int)$tripId;

            if ($fileHash !== null || $trackUuid !== null) {
                $conditions = [];
                $params = ['trip_id' => $tripId];
                if ($fileHash !== null) {
                    $conditions[] = 'g.file_hash = :file_hash';
                    $params['file_hash'] = $fileHash;
                }
                if ($trackUuid !== null) {
                    $conditions[] = 'g.track_uuid = :track_uuid';
                    $params['track_uuid'] = $trackUuid;
                }

                $dupStmt = $pdo->prepare(
                    'SELECT 1 FROM gpx_tracks g '
                    . 'JOIN trip_steps s ON s.id = g.trip_step_id '
                    . 'WHERE s.trip_id = :trip_id AND (' . implode(' OR ', $conditions) . ') '
                    . 'LIMIT 1'
                );
                $dupStmt->execute($params);
                if ($dupStmt->fetchColumn() !== false) {
                    $pdo->exec('ROLLBACK');
                    $inTx = false;
                    return false;
                }
            }

            $stmt = $pdo->prepare('INSERT INTO gpx_tracks (trip_step_id, file_path, file_hash, track_uuid, start_time, end_time, distance_meters, duration_seconds, avg_speed_knots, max_speed_knots) VALUES (:trip_step_id, :file_path, :file_hash, :track_uuid, :start_time, :end_time, :distance_meters, :duration_seconds, :avg_speed_knots, :max_speed_knots)');
            $stmt->execute([
                'trip_step_id' => $trip_step_id,
                'file_path' => $file_path,
                'file_hash' => $fileHash,
                'track_uuid' => $trackUuid,
                'start_time' => $stats['start_time'] ?? null,
                'end_time' => $stats['end_time'] ?? null,
                'distance_meters' => $stats['distance_meters'] ?? null,
                'duration_seconds' => $stats['duration_seconds'] ?? null,
                'avg_speed_knots' => $stats['avg_speed_knots'] ?? null,
                'max_speed_knots' => $stats['max_speed_knots'] ?? null
            ]);

            $pdo->exec('COMMIT');
            $inTx = false;
            return true;
        } catch (\PDOException $e) {
            if ($inTx) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable $_) {
                }
            }
            if ((string)$e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }
}
