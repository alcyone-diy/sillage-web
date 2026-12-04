<?php
namespace App\Services;

use App\Models\GpxTrack;
use App\Models\Trip;
use App\Models\TripStep;
use App\Utils\Database;
use App\Utils\GpxParser;

class GpxTrackService {

    /**
     * Attaches a single GPX file to a trip: moves it into storage, parses it,
     * persists TripStep + GpxTrack + downsampled JSON, and recalculates trip dates.
     *
     * @return array{status: 'ok'|'invalid_gpx'|'duplicate'|'move_failed', step?: TripStep, file_hash?: string}
     */
    public static function attachUploadedFile(Trip $trip, string $tmpPath, string $originalName, ?int $orderIndex = null): array {
        if (!is_dir(GPX_PATH)) {
            mkdir(GPX_PATH, 0755, true);
        }

        $tripGpxPath = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        if (!is_dir($tripGpxPath)) {
            mkdir($tripGpxPath, 0755, true);
        }

        $baseName = basename($originalName);
        $safeName = $trip->user_id . '/' . $trip->id . '/' . uniqid('', true) . '_' . preg_replace('/[^a-zA-Z0-9.-]/', '_', $baseName);
        $destination = GPX_PATH . '/' . $safeName;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destination)
            : (PHP_SAPI === 'cli' && is_file($tmpPath) && copy($tmpPath, $destination));

        if (!$moved) {
            self::cleanupEmptyDirectories($tripGpxPath);
            return ['status' => 'move_failed'];
        }

        $stats = GpxParser::parse($destination);
        if (!$stats) {
            @unlink($destination);
            self::cleanupEmptyDirectories($tripGpxPath);
            return ['status' => 'invalid_gpx'];
        }

        if ($orderIndex === null) {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare('SELECT COALESCE(MAX(order_index), -1) + 1 FROM trip_steps WHERE trip_id = ?');
            $stmt->execute([$trip->id]);
            $orderIndex = (int)$stmt->fetchColumn();
        }

        $stepTitle = pathinfo($baseName, PATHINFO_FILENAME) ?: 'Track';
        $step = TripStep::create($trip->id, $stepTitle, $orderIndex);
        $trackCreated = GpxTrack::create($step->id, $safeName, $stats);

        if (!$trackCreated) {
            $pdo = Database::getConnection();
            $pdo->prepare('DELETE FROM trip_steps WHERE id = ?')->execute([$step->id]);
            @unlink($destination);
            self::cleanupEmptyDirectories($tripGpxPath);
            return ['status' => 'duplicate'];
        }

        $jsonFile = $tripGpxPath . '/track_' . $step->id . '.json';
        file_put_contents($jsonFile, json_encode([
            'map_points' => $stats['map_points'],
            'speed_points' => $stats['speed_points'],
        ]));

        self::recalculateTripDates($trip);

        return [
            'status' => 'ok',
            'step' => $step,
            'file_hash' => $stats['file_hash'],
        ];
    }

    /**
     * Processes a multi-file PHP $_FILES['gpx_files'] array for a trip.
     */
    public static function attachMultipleUploads(Trip $trip, array $files): void {
        if (!isset($files['name']) || !is_array($files['name'])) {
            return;
        }

        $count = count($files['name']);
        for ($i = 0; $i < $count; $i++) {
            if (($files['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
                self::attachUploadedFile(
                    $trip,
                    (string)$files['tmp_name'][$i],
                    (string)$files['name'][$i]
                );
            }
        }
    }

    /**
     * Deletes a single step, its GPX/JSON files, cleans empty dirs, and recalculates trip dates.
     */
    public static function deleteStep(Trip $trip, int $stepId): void {
        $tripDir = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;

        $jsonFile = $tripDir . '/track_' . $stepId . '.json';
        if (file_exists($jsonFile)) {
            @unlink($jsonFile);
        }

        $tracks = GpxTrack::findByTripStepId($stepId);
        foreach ($tracks as $track) {
            $gpxFile = GPX_PATH . '/' . $track->file_path;
            if (file_exists($gpxFile)) {
                @unlink($gpxFile);
            }
        }

        self::cleanupEmptyDirectories($tripDir);

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trip_steps WHERE id = ?');
        $stmt->execute([$stepId]);

        self::recalculateTripDates($trip);
    }

    /**
     * Deletes all GPX and JSON files associated with a trip and removes empty directories.
     */
    public static function deleteTripFiles(Trip $trip): void {
        $tripDir = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        $steps = TripStep::findByTripId($trip->id);

        foreach ($steps as $step) {
            $tracks = GpxTrack::findByTripStepId($step->id);
            foreach ($tracks as $track) {
                $gpxFile = GPX_PATH . '/' . $track->file_path;
                if (file_exists($gpxFile)) {
                    @unlink($gpxFile);
                }
            }

            $jsonFile = $tripDir . '/track_' . $step->id . '.json';
            if (file_exists($jsonFile)) {
                @unlink($jsonFile);
            }
        }

        self::cleanupEmptyDirectories($tripDir);
    }

    /**
     * Recomputes trips.start_date and trips.end_date from remaining tracks (or resets to NULL if none).
     */
    public static function recalculateTripDates(Trip $trip): void {
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT MIN(g.start_time) AS min_start, MAX(g.end_time) AS max_end
            FROM gpx_tracks g
            JOIN trip_steps s ON s.id = g.trip_step_id
            WHERE s.trip_id = :trip_id
        ');
        $stmt->execute(['trip_id' => $trip->id]);
        $row = $stmt->fetch();

        $trip->start_date = !empty($row['min_start']) ? date('Y-m-d', strtotime((string)$row['min_start'])) : null;
        $trip->end_date = !empty($row['max_end']) ? date('Y-m-d', strtotime((string)$row['max_end'])) : null;
        $trip->update();
    }

    private static function cleanupEmptyDirectories(string $tripDir): void {
        if (is_dir($tripDir)) {
            $entries = array_diff(scandir($tripDir) ?: [], ['.', '..']);
            if (empty($entries)) {
                @rmdir($tripDir);
                $userDir = dirname($tripDir);
                if (is_dir($userDir)) {
                    $userEntries = array_diff(scandir($userDir) ?: [], ['.', '..']);
                    if (empty($userEntries)) {
                        @rmdir($userDir);
                    }
                }
            }
        }
    }
}
