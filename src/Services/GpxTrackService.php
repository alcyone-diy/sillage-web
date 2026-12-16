<?php
namespace App\Services;

use App\Models\GpxTrack;
use App\Models\Trip;
use App\Models\TripStep;
use App\Utils\Database;
use App\Utils\GpxParser;

class GpxTrackService {
    public const MAX_FILE_SIZE_BYTES = GpxParser::MAX_FILE_SIZE_BYTES;
    /** Matches PHP's default max_file_uploads: beyond it, files would be dropped by the server. */
    public const MAX_FILES_PER_UPLOAD = 20;
    /** Per request: bounds the processing time of one form submission (about 3 s per 20 MB). */
    public const MAX_TOTAL_UPLOAD_BYTES = 100 * 1024 * 1024;

    /**
     * Returns the user-independent storage directory for a trip's GPX/JSON files.
     */
    public static function getTripStorageDir(int $tripId): string {
        return GPX_PATH . '/trip_' . $tripId;
    }

    /**
     * Resolves the frontend JSON cache path for a step, supporting both the
     * user-independent `trip_{id}/` layout and legacy `{user_id}/{trip_id}/` paths.
     */
    public static function resolveTrackJsonPath(Trip $trip, int $stepId, ?string $trackFilePath = null): ?string {
        $candidates = [];
        if ($trackFilePath !== null && $trackFilePath !== '') {
            $trackDir = dirname($trackFilePath);
            if ($trackDir !== '' && $trackDir !== '.') {
                $candidates[] = GPX_PATH . '/' . $trackDir . '/track_' . $stepId . '.json';
            }
        }
        $candidates[] = self::getTripStorageDir($trip->id) . '/track_' . $stepId . '.json';
        if ($trip->user_id !== null) {
            $candidates[] = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id . '/track_' . $stepId . '.json';
        }

        foreach (array_unique($candidates) as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }
        return null;
    }

    /**
     * Attaches a single GPX file to a trip: moves it into storage, parses it,
     * persists TripStep + GpxTrack + downsampled JSON, and recalculates trip dates.
     *
     * @return array{status: 'ok'|'invalid_gpx'|'file_too_large'|'duplicate'|'move_failed', step?: TripStep, file_hash?: string}
     */
    public static function attachUploadedFile(
        Trip $trip,
        string $tmpPath,
        string $originalName,
        ?int $orderIndex = null,
        int $maxBytes = self::MAX_FILE_SIZE_BYTES
    ): array {
        $fileSize = is_file($tmpPath) ? @filesize($tmpPath) : false;
        if ($fileSize === false || $fileSize <= 0) {
            return ['status' => 'invalid_gpx'];
        }
        if ($maxBytes > 0 && $fileSize > $maxBytes) {
            return ['status' => 'file_too_large'];
        }

        if (!is_dir(GPX_PATH)) {
            mkdir(GPX_PATH, 0750, true);
        }

        $tripGpxPath = self::getTripStorageDir($trip->id);
        if (!is_dir($tripGpxPath)) {
            mkdir($tripGpxPath, 0750, true);
        }

        $baseName = basename($originalName);
        $rawStem = pathinfo($baseName, PATHINFO_FILENAME);
        $safeStem = trim((string)preg_replace('/[^a-zA-Z0-9_-]+/', '_', $rawStem), '_-');
        if ($safeStem === '') {
            $safeStem = 'track';
        }
        $safeStem = substr($safeStem, 0, 80);
        $safeName = 'trip_' . $trip->id . '/' . bin2hex(random_bytes(8)) . '_' . $safeStem . '.gpx';
        $destination = GPX_PATH . '/' . $safeName;

        $moved = is_uploaded_file($tmpPath)
            ? move_uploaded_file($tmpPath, $destination)
            : (PHP_SAPI === 'cli' && is_file($tmpPath) && copy($tmpPath, $destination));

        if (!$moved) {
            self::cleanupEmptyDirectories($tripGpxPath);
            return ['status' => 'move_failed'];
        }

        $stats = GpxParser::parse($destination, $maxBytes);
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
     * Processes a multi-file PHP $_FILES['gpx_files'] array for a trip. Each file is handled on
     * its own: one bad file never blocks the others, and every file left out is reported so the
     * user knows about it.
     *
     * @return list<array{name: string, reason: 'too_large'|'invalid'|'duplicate'|'too_many'|'batch_too_large'|'failed'}>
     */
    public static function attachMultipleUploads(
        Trip $trip,
        array $files,
        int $maxFiles = self::MAX_FILES_PER_UPLOAD,
        int $maxTotalBytes = self::MAX_TOTAL_UPLOAD_BYTES
    ): array {
        $rejected = [];
        if (!isset($files['name']) || !is_array($files['name'])) {
            return $rejected;
        }

        $processed = 0;
        $totalBytes = 0;
        foreach ($files['name'] as $i => $name) {
            $error = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
            // A nested array here means a crafted field name, not a file picked in the form
            if ($error === UPLOAD_ERR_NO_FILE || !is_string($name)) {
                continue;
            }
            $tmpPath = (string)($files['tmp_name'][$i] ?? '');
            $size = ($tmpPath !== '' && is_file($tmpPath)) ? (int)filesize($tmpPath) : 0;

            if ($processed >= $maxFiles) {
                $reason = 'too_many';
            } elseif ($error === UPLOAD_ERR_INI_SIZE || $error === UPLOAD_ERR_FORM_SIZE || $size > self::MAX_FILE_SIZE_BYTES) {
                $reason = 'too_large';
            } elseif ($error !== UPLOAD_ERR_OK) {
                $reason = 'failed';
            } elseif ($totalBytes + $size > $maxTotalBytes) {
                $reason = 'batch_too_large';
            } else {
                $processed++;
                $totalBytes += $size;
                $result = self::attachUploadedFile($trip, $tmpPath, $name);
                $reason = match ($result['status']) {
                    'ok' => null,
                    'duplicate' => 'duplicate',
                    'invalid_gpx' => 'invalid',
                    'file_too_large' => 'too_large',
                    default => 'failed',
                };
            }

            if ($reason !== null) {
                $rejected[] = ['name' => mb_substr(basename($name), 0, 100), 'reason' => $reason];
            }
        }
        return $rejected;
    }

    /**
     * Deletes a single step, its GPX/JSON files, cleans empty dirs, and recalculates trip dates.
     */
    public static function deleteStep(Trip $trip, int $stepId): void {
        $dirsToClean = [self::getTripStorageDir($trip->id)];
        if ($trip->user_id !== null) {
            $dirsToClean[] = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        }

        $tracks = GpxTrack::findByTripStepId($stepId);
        foreach ($tracks as $track) {
            $gpxFile = GPX_PATH . '/' . $track->file_path;
            $trackDir = dirname($gpxFile);
            $dirsToClean[] = $trackDir;
            if (file_exists($gpxFile)) {
                @unlink($gpxFile);
            }
            $coLocatedJson = $trackDir . '/track_' . $stepId . '.json';
            if (file_exists($coLocatedJson)) {
                @unlink($coLocatedJson);
            }
        }

        foreach (array_unique($dirsToClean) as $dir) {
            $jsonFile = $dir . '/track_' . $stepId . '.json';
            if (file_exists($jsonFile)) {
                @unlink($jsonFile);
            }
            self::cleanupEmptyDirectories($dir);
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trip_steps WHERE id = ?');
        $stmt->execute([$stepId]);

        self::recalculateTripDates($trip);
    }

    /**
     * Collects all GPX/JSON file paths and candidate directories associated with a trip
     * so they can be removed after a database transaction commits.
     *
     * @return array{files: string[], dirs: string[]}
     */
    public static function collectTripFiles(Trip $trip): array {
        $dirs = [self::getTripStorageDir($trip->id)];
        if ($trip->user_id !== null) {
            $dirs[] = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare('
            SELECT s.id AS step_id, g.file_path
            FROM trip_steps s
            LEFT JOIN gpx_tracks g ON g.trip_step_id = s.id
            WHERE s.trip_id = :trip_id
        ');
        $stmt->execute(['trip_id' => $trip->id]);

        $files = [];
        $stepIds = [];
        foreach ($stmt->fetchAll(\PDO::FETCH_ASSOC) as $row) {
            $stepId = (int)$row['step_id'];
            $stepIds[$stepId] = true;
            $filePath = is_string($row['file_path'] ?? null) ? $row['file_path'] : '';
            if ($filePath !== '') {
                $gpxFile = GPX_PATH . '/' . $filePath;
                $dirs[] = dirname($gpxFile);
                $files[] = $gpxFile;
            }
        }

        $dirs = array_values(array_unique($dirs));

        foreach (array_keys($stepIds) as $stepId) {
            foreach ($dirs as $dir) {
                $files[] = $dir . '/track_' . $stepId . '.json';
            }
        }

        return [
            'files' => array_values(array_unique($files)),
            'dirs' => $dirs,
        ];
    }

    /**
     * Deletes previously collected GPX/JSON files and removes candidate directories
     * that have become empty (including legacy GPX_PATH/{user_id} parent directories).
     * Intended to run after a database transaction commits.
     *
     * @param string[] $files
     * @param string[] $dirs
     */
    public static function deleteCollectedFiles(array $files, array $dirs): void {
        $realGpxRoot = realpath(GPX_PATH);
        if ($realGpxRoot === false) {
            return;
        }

        $uniqueFiles = array_values(array_unique(array_filter(
            $files,
            static fn ($file): bool => is_string($file) && $file !== ''
        )));

        foreach ($uniqueFiles as $file) {
            if (is_link($file) || !is_file($file)) {
                continue;
            }
            $realFile = realpath($file);
            if ($realFile === false || strpos($realFile, $realGpxRoot . DIRECTORY_SEPARATOR) !== 0) {
                continue;
            }
            @unlink($realFile);
        }

        $realDirs = [];
        foreach ($dirs as $dir) {
            if (!is_string($dir) || $dir === '') {
                continue;
            }
            $trimmedDir = rtrim($dir, '/\\');
            if ($trimmedDir === '' || is_link($trimmedDir)) {
                continue;
            }
            $realDir = realpath($dir);
            if ($realDir === false || !is_dir($realDir)) {
                continue;
            }
            $realDirs[] = $realDir;
        }

        $uniqueDirs = array_values(array_unique($realDirs));
        usort($uniqueDirs, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        foreach ($uniqueDirs as $dir) {
            self::cleanupEmptyDirectories($dir);
        }
    }

    /**
     * Deletes all GPX and JSON files associated with a trip and removes empty directories.
     */
    public static function deleteTripFiles(Trip $trip): void {
        $collected = self::collectTripFiles($trip);
        self::deleteCollectedFiles($collected['files'], $collected['dirs']);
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
        $realGpxRoot = realpath(GPX_PATH);
        $realTripDir = realpath($tripDir);
        if ($realGpxRoot === false || $realTripDir === false || $realTripDir === $realGpxRoot || !is_dir($realTripDir)) {
            return;
        }
        if (strpos($realTripDir, $realGpxRoot . DIRECTORY_SEPARATOR) !== 0) {
            return;
        }

        $entries = array_diff(scandir($realTripDir) ?: [], ['.', '..']);
        if (empty($entries)) {
            @rmdir($realTripDir);
            $parentDir = dirname($realTripDir);
            if ($parentDir !== $realGpxRoot && strpos($parentDir, $realGpxRoot . DIRECTORY_SEPARATOR) === 0 && is_dir($parentDir)) {
                $parentEntries = array_diff(scandir($parentDir) ?: [], ['.', '..']);
                if (empty($parentEntries)) {
                    @rmdir($parentDir);
                }
            }
        }
    }
}
