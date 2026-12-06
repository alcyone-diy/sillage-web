<?php
namespace App\Utils;

use DateTime;

class GpxParser {
    public const MAX_FILE_SIZE_BYTES = 20 * 1024 * 1024; // 20 MB

    /**
     * Parses a GPX file and returns statistics as well as downsampled data.
     */
    public static function parse(string $filePath, int $maxBytes = self::MAX_FILE_SIZE_BYTES): ?array {
        if (!is_file($filePath)) {
            return null;
        }

        $fileSize = @filesize($filePath);
        if ($fileSize === false || $fileSize <= 0 || ($maxBytes > 0 && $fileSize > $maxBytes)) {
            return null;
        }

        $fileContent = file_get_contents($filePath);
        if ($fileContent === false || trim($fileContent) === '') {
            return null;
        }

        // Reject NUL bytes (e.g. UTF-16 DTD bypass / binary files) and DTD / entity declarations upfront
        if (str_contains($fileContent, "\0") || preg_match('/<!\s*(?:DOCTYPE|ENTITY)\b/i', $fileContent)) {
            return null;
        }

        $fileHash = hash('sha256', $fileContent);

        $prevLibxml = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($fileContent, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prevLibxml);
        if ($xml === false || !isset($xml->trk)) {
            return null;
        }

        $trackUuid = null;
        $contentWithoutComments = (string)preg_replace('/<!--.*?-->/s', '', $fileContent);
        if (preg_match('/<sillage:uuid>\s*([A-Za-z0-9-]{1,36})\s*<\/sillage:uuid>/i', $contentWithoutComments, $matches)) {
            $trackUuid = $matches[1];
        }

        $segments = [];
        foreach ($xml->trk as $trk) {
            foreach ($trk->trkseg as $trkseg) {
                $segment = [];
                foreach ($trkseg->trkpt as $pt) {
                    if (!isset($pt['lat']) || !isset($pt['lon'])) {
                        continue;
                    }
                    $latRaw = trim((string) $pt['lat']);
                    $lonRaw = trim((string) $pt['lon']);
                    if (!is_numeric($latRaw) || !is_numeric($lonRaw)) {
                        continue;
                    }
                    $lat = (float) $latRaw;
                    $lon = (float) $lonRaw;
                    if (!is_finite($lat) || !is_finite($lon) || $lat < -90.0 || $lat > 90.0 || $lon < -180.0 || $lon > 180.0) {
                        continue;
                    }
                    $timeStr = (string) $pt->time;
                    if (empty($timeStr)) continue;
                    
                    try {
                        $time = new DateTime($timeStr);
                    } catch (\Throwable) {
                        continue;
                    }
                    $segment[] = [
                        'lat' => $lat,
                        'lon' => $lon,
                        'time' => $time->getTimestamp()
                    ];
                }
                if (count($segment) > 1) {
                    $segments[] = $segment;
                }
            }
        }

        if (empty($segments)) {
            return null;
        }

        $totalDistance = 0;
        $totalDuration = 0;
        $maxSpeed = 0;
        
        $mapPoints = [];
        $speedPoints = [];

        $lastMapTime = 0;
        
        $overallStartTime = null;
        $overallEndTime = null;

        foreach ($segments as $segment) {
            $segmentStart = $segment[0]['time'];
            $segmentEnd = $segment[count($segment) - 1]['time'];
            
            if ($overallStartTime === null || $segmentStart < $overallStartTime) {
                $overallStartTime = $segmentStart;
            }
            if ($overallEndTime === null || $segmentEnd > $overallEndTime) {
                $overallEndTime = $segmentEnd;
            }

            $lastRefPoint = $segment[0];
            $mapPoints[] = [$segment[0]['lat'], $segment[0]['lon']];
            $lastMapTime = $segment[0]['time'];

            for ($i = 1; $i < count($segment); $i++) {
                $p = $segment[$i];
                $isLastPoint = ($i === count($segment) - 1);

                // Map downsampling: keep drawing the track at the configured interval (always keep final point)
                if ($p['time'] - $lastMapTime >= MAP_POINT_INTERVAL || $isLastPoint) {
                    $mapPoints[] = [$p['lat'], $p['lon']];
                    $lastMapTime = $p['time'];
                }

                $timeDiff = $p['time'] - $lastRefPoint['time'];

                // Calculate stats strictly in configured slices (or the final slice of the segment)
                if ($timeDiff >= STATS_CALC_INTERVAL || $isLastPoint) {
                    // Ignore absurd gaps like > 1 hour
                    if ($timeDiff <= 3600 && $timeDiff > 0) {
                        $dist = self::haversine($lastRefPoint['lat'], $lastRefPoint['lon'], $p['lat'], $p['lon']);
                        
                        $totalDuration += $timeDiff;
                        $totalDistance += $dist; // in meters

                        $speedMs = $dist / $timeDiff;
                        $speedKnots = $speedMs * 1.94384;

                        if ($speedKnots > $maxSpeed && $speedKnots <= 45) {
                            $maxSpeed = $speedKnots;
                        }

                        $speedPoints[] = [
                            't' => $p['time'] * 1000,
                            'v' => round($speedKnots, 1),
                            'lat' => $p['lat'],
                            'lon' => $p['lon']
                        ];
                    }
                    
                    // Set the new reference point for the next 10-minute slice
                    $lastRefPoint = $p;
                }
            }
        }

        if ($totalDuration == 0) {
            return null; // Invalid or completely skipped tracks
        }

        $avgSpeedKnots = 0;
        if ($totalDuration > 0) {
            $avgSpeedMs = $totalDistance / $totalDuration;
            $avgSpeedKnots = $avgSpeedMs * 1.94384;
        }

        return [
            'file_hash' => $fileHash,
            'track_uuid' => $trackUuid,
            'start_time' => date('Y-m-d H:i:s', $overallStartTime),
            'end_time' => date('Y-m-d H:i:s', $overallEndTime),
            'distance_meters' => round($totalDistance, 2),
            'duration_seconds' => $totalDuration,
            'avg_speed_knots' => round($avgSpeedKnots, 2),
            'max_speed_knots' => round($maxSpeed, 2),
            'map_points' => $mapPoints,
            'speed_points' => $speedPoints
        ];
    }

    /**
     * Haversine formula to calculate the distance between two coordinates (in meters)
     */
    private static function haversine(float $lat1, float $lon1, float $lat2, float $lon2): float {
        $earthRadius = 6371000; // Earth radius in meters

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($lonDelta / 2) * sin($lonDelta / 2);
             
        $a = min(1.0, max(0.0, $a));
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        
        return $earthRadius * $c;
    }
}
