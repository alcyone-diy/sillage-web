<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;
use App\Models\Trip;
use App\Models\TripStep;
use App\Models\GpxTrack;
use App\Models\TripLink;
use App\Utils\GpxParser;

class TripController {

    public function showDashboard() {
        $userId = Auth::requireUser();
        $userBoats = Boat::findAllByUser($userId);

        $selectedBoatId = isset($_GET['boat_id']) && $_GET['boat_id'] !== '' ? (int)$_GET['boat_id'] : null;
        $selectedBoat = null;
        if ($selectedBoatId !== null) {
            foreach ($userBoats as $b) {
                if ((int)$b->id === $selectedBoatId) {
                    $selectedBoat = $b;
                    break;
                }
            }
            if (!$selectedBoat) {
                $selectedBoatId = null;
            }
        }

        $trips = Trip::findAllByUser($userId, $selectedBoatId);
        $stats = Trip::getUserStats($userId, $selectedBoatId);
        require SRC_PATH . '/Views/dashboard.php';
    }

    public function showCreateForm() {
        $userId = Auth::requireUser();
        $userBoats = Boat::findAllByUser($userId);
        $previousBoatNames = Trip::getPreviousBoatNames($userId);

        $preselectedBoatId = null;
        if (isset($_GET['boat_id']) && is_numeric($_GET['boat_id'])) {
            $candidate = Boat::findById((int)$_GET['boat_id']);
            if ($candidate && $candidate->hasAccess((int)$userId)) {
                $preselectedBoatId = $candidate->id;
            }
        }

        require SRC_PATH . '/Views/trip_form.php';
    }

    private function resolveBoatSelection(int $userId, mixed $rawBoatId, mixed $rawBoatName): array {
        $boatId = null;
        $boatName = trim((string)($rawBoatName ?? ''));
        $boatName = $boatName === '' ? null : $boatName;

        if ($rawBoatId !== null && $rawBoatId !== '' && is_numeric($rawBoatId)) {
            $candidate = Boat::findById((int)$rawBoatId);
            if ($candidate && $candidate->hasAccess($userId)) {
                $boatId = $candidate->id;
                $boatName = $candidate->name;
            }
        }

        return [$boatId, $boatName];
    }

    public function handleCreate() {
        $userId = Auth::requireUser();
        
        $title = $_POST['title'] ?? 'New Trip';
        [$boatId, $boatName] = $this->resolveBoatSelection($userId, $_POST['boat_id'] ?? null, $_POST['boat_name'] ?? null);
        $comment = $_POST['comment'] ?? null;
        $visibility = $_POST['visibility'] ?? 'private';
        $isSkipper = isset($_POST['is_skipper']);
        
        $trip = Trip::create($userId, $title, null, null, $boatName, $comment, $visibility, $isSkipper, $boatId);
        
        if ($trip) {
            // Handle Links
            if (isset($_POST['links_url']) && is_array($_POST['links_url'])) {
                foreach ($_POST['links_url'] as $index => $url) {
                    $safeUrl = Auth::sanitizeExternalUrl(is_string($url) ? $url : null);
                    if ($safeUrl !== null) {
                        $rawLabel = $_POST['links_label'][$index] ?? null;
                        $label = is_string($rawLabel) ? trim($rawLabel) : null;
                        TripLink::create($trip->id, $safeUrl, $label ?: null);
                    }
                }
            }
            
            // Handle GPX upload
            if (isset($_FILES['gpx_files']) && !empty($_FILES['gpx_files']['name'][0])) {
                $this->processGpxUploads($trip, $_FILES['gpx_files']);
            }
            header("Location: ?route=trip&id=" . $trip->id);
            exit;
        } else {
            $error = "Failed to create trip.";
            $userBoats = Boat::findAllByUser($userId);
            $previousBoatNames = Trip::getPreviousBoatNames($userId);
            require SRC_PATH . '/Views/trip_form.php';
        }
    }

    private function processGpxUploads(Trip $trip, array $files, int $startingOrder = 0) {
        // Ensure upload directories exist
        if (!is_dir(GPX_PATH)) {
            mkdir(GPX_PATH, 0755, true);
        }
        $tripGpxPath = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        if (!is_dir($tripGpxPath)) {
            mkdir($tripGpxPath, 0755, true);
        }
        
        // Simple step logic: one step per file for now
        $order = $startingOrder;
        $tripStartDate = $trip->start_date ? date('Y-m-d H:i:s', strtotime($trip->start_date)) : null;
        $tripEndDate = $trip->end_date ? date('Y-m-d H:i:s', strtotime($trip->end_date)) : null;

        for ($i = 0; $i < count($files['name']); $i++) {
            if ($files['error'][$i] === UPLOAD_ERR_OK) {
                $tmpName = $files['tmp_name'][$i];
                $name = basename($files['name'][$i]);
                
                $safeName = $trip->user_id . '/' . $trip->id . '/' . uniqid() . '_' . preg_replace('/[^a-zA-Z0-9.-]/', '_', $name);
                $destination = GPX_PATH . '/' . $safeName;
                
                if (move_uploaded_file($tmpName, $destination)) {
                    $stats = GpxParser::parse($destination);
                    if ($stats) {
                        $stepTitle = pathinfo($name, PATHINFO_FILENAME);
                        $step = TripStep::create($trip->id, $stepTitle, $order++);
                        
                        $trackCreated = GpxTrack::create($step->id, $safeName, $stats);
                        
                        if ($trackCreated) {
                            // Save downsampled data for frontend in the trip directory
                            $jsonFile = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id . '/track_' . $step->id . '.json';
                            file_put_contents($jsonFile, json_encode([
                                'map_points' => $stats['map_points'],
                                'speed_points' => $stats['speed_points']
                            ]));
                            
                            // Update trip start/end date
                            if (!$tripStartDate || $stats['start_time'] < $tripStartDate) {
                                $tripStartDate = $stats['start_time'];
                            }
                            if (!$tripEndDate || $stats['end_time'] > $tripEndDate) {
                                $tripEndDate = $stats['end_time'];
                            }
                        } else {
                            // Track creation failed (duplicate file hash or UUID)
                            // Clean up the orphaned step and uploaded file
                            $pdo = \App\Utils\Database::getConnection();
                            $pdo->prepare('DELETE FROM trip_steps WHERE id = ?')->execute([$step->id]);
                            unlink($destination);
                            $order--; // Revert order increment
                        }
                    }
                }
            }
        }
        
        if ($tripStartDate) {
            $trip->start_date = date('Y-m-d', strtotime($tripStartDate));
            $trip->end_date = date('Y-m-d', strtotime($tripEndDate));
            $trip->update();
        }
    }

    public function showEditForm() {
        $userId = Auth::requireUser();
        $id = $_GET['id'] ?? null;
        
        $trip = Trip::findById((int)$id);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        
        $existingSteps = TripStep::findByTripId($trip->id);
        $existingLinks = TripLink::findByTripId($trip->id);
        
        $userBoats = Boat::findAllByUser($userId);
        $previousBoatNames = Trip::getPreviousBoatNames($userId);
        
        require SRC_PATH . '/Views/trip_form.php';
    }

    public function handleEdit() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            die("Access denied.");
        }
        
        $trip->title = $_POST['title'] ?? $trip->title;
        [$boatId, $boatName] = $this->resolveBoatSelection($userId, $_POST['boat_id'] ?? null, $_POST['boat_name'] ?? null);
        $trip->boat_id = $boatId;
        $trip->boat_name = $boatName;
        $trip->comment = $_POST['comment'] ?? null;
        $trip->visibility = $_POST['visibility'] ?? $trip->visibility;
        $trip->is_skipper = isset($_POST['is_skipper']);
        
        // If it changes to unlisted and didn't have a token, generate one
        if ($trip->visibility === 'unlisted' && empty($trip->unlisted_token)) {
            $trip->unlisted_token = bin2hex(random_bytes(16));
        }
        
        $trip->update();
        
        // Handle Links
        TripLink::deleteByTripId($trip->id);
        if (isset($_POST['links_url']) && is_array($_POST['links_url'])) {
            foreach ($_POST['links_url'] as $index => $url) {
                $safeUrl = Auth::sanitizeExternalUrl(is_string($url) ? $url : null);
                if ($safeUrl !== null) {
                    $rawLabel = $_POST['links_label'][$index] ?? null;
                    $label = is_string($rawLabel) ? trim($rawLabel) : null;
                    TripLink::create($trip->id, $safeUrl, $label ?: null);
                }
            }
        }
        
        // Handle new GPX uploads if any
        if (isset($_FILES['gpx_files']) && !empty($_FILES['gpx_files']['name'][0])) {
            $steps = TripStep::findByTripId($trip->id);
            $maxOrder = 0;
            foreach ($steps as $step) {
                if ($step->order_index > $maxOrder) {
                    $maxOrder = $step->order_index;
                }
            }
            $startingOrder = count($steps) > 0 ? $maxOrder + 1 : 0;
            
            $this->processGpxUploads($trip, $_FILES['gpx_files'], $startingOrder);
        }
        
        header("Location: ?route=trip&id=" . $trip->id);
        exit;
    }

    public function handleDeleteTrack() {
        $userId = Auth::requireUser(true);
        
        $data = json_decode(file_get_contents('php://input'), true);
        $stepId = (int)($data['step_id'] ?? 0);
        
        $step = TripStep::findById($stepId);
        if (!$step) {
            http_response_code(404);
            die(json_encode(['error' => 'Step not found']));
        }
        
        $trip = Trip::findById($step->trip_id);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            die(json_encode(['error' => 'Access denied']));
        }
        
        // Delete JSON data file first so the directory can be empty
        $jsonFile = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id . '/track_' . $stepId . '.json';
        if (file_exists($jsonFile)) {
            unlink($jsonFile);
        }
        
        // Delete GPX files and empty directories
        $tracks = GpxTrack::findByTripStepId($stepId);
        foreach ($tracks as $track) {
            $gpxFile = GPX_PATH . '/' . $track->file_path;
            if (file_exists($gpxFile)) {
                unlink($gpxFile);
                $tripDir = dirname($gpxFile);
                if (is_dir($tripDir) && count(scandir($tripDir)) == 2) { // just . and ..
                    rmdir($tripDir);
                    $userDir = dirname($tripDir);
                    if (is_dir($userDir) && count(scandir($userDir)) == 2) {
                        rmdir($userDir);
                    }
                }
            }
        }
        
        // Delete from DB
        $pdo = \App\Utils\Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trip_steps WHERE id = ?');
        $stmt->execute([$stepId]);
        
        echo json_encode(['success' => true]);
        exit;
    }

    public function handleDeleteTrip() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            die("Access denied.");
        }
        
        // Delete all track files for this trip
        $steps = TripStep::findByTripId($trip->id);
        foreach ($steps as $step) {
            $tracks = GpxTrack::findByTripStepId($step->id);
            foreach ($tracks as $track) {
                $gpxFile = GPX_PATH . '/' . $track->file_path;
                if (file_exists($gpxFile)) {
                    unlink($gpxFile);
                }
            }
            
            $jsonFile = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id . '/track_' . $step->id . '.json';
            if (file_exists($jsonFile)) {
                unlink($jsonFile);
            }
        }
        
        // Remove trip directory if it exists and is empty
        $tripDir = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id;
        if (is_dir($tripDir)) {
            $files = array_diff(scandir($tripDir), ['.', '..']);
            if (empty($files)) {
                rmdir($tripDir);
            }
        }
        
        // Remove user directory if it exists and is empty
        $userDir = GPX_PATH . '/' . $trip->user_id;
        if (is_dir($userDir)) {
            $files = array_diff(scandir($userDir), ['.', '..']);
            if (empty($files)) {
                rmdir($userDir);
            }
        }
        
        // Delete from database (Cascade will delete steps, tracks, links)
        $pdo = \App\Utils\Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trips WHERE id = ?');
        $stmt->execute([$trip->id]);
        
        header('Location: ?route=dashboard');
        exit;
    }

    public function handleRegenerateToken() {
        $userId = Auth::requireUser(true);
        
        $data = json_decode(file_get_contents('php://input'), true);
        $tripId = (int)($data['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            die(json_encode(['error' => 'Access denied']));
        }
        
        if ($trip->visibility === 'unlisted') {
            $trip->unlisted_token = bin2hex(random_bytes(16));
            $trip->update();
            echo json_encode(['success' => true, 'new_token' => $trip->unlisted_token]);
        } else {
            echo json_encode(['error' => 'Trip is not unlisted']);
        }
        exit;
    }

    public function showTrip() {
        $id = $_GET['id'] ?? null;
        $token = $_GET['token'] ?? null;
        
        $trip = null;
        if ($id) {
            $trip = Trip::findById((int)$id);
        } elseif ($token) {
            $trip = Trip::findByToken($token);
        }
        
        if (!$trip) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }
        
        // Visibility checks
        $isOwner = isset($_SESSION['user_id']) && $_SESSION['user_id'] == $trip->user_id;
        
        if ($trip->visibility === 'private' && !$isOwner) {
            if (!isset($_SESSION['user_id'])) {
                $target = '?route=trip&' . ($id ? 'id='.$id : 'token='.$token);
                header('Location: ?route=login&redirect=' . urlencode($target));
                exit;
            } else {
                http_response_code(403);
                require SRC_PATH . '/Views/403.php';
                exit;
            }
        }
        
        if (!$isOwner) {
            $trip->incrementViews();
        }
        
        $steps = TripStep::findByTripId($trip->id);
        $links = TripLink::findByTripId($trip->id);
        $linkedBoat = ($isOwner && $trip->boat_id !== null) ? Boat::findById($trip->boat_id) : null;
        if ($linkedBoat && !$linkedBoat->hasAccess((int)$_SESSION['user_id'])) {
            $linkedBoat = null;
        }
        $tracksData = [];
        
        foreach ($steps as $step) {
            $tracks = GpxTrack::findByTripStepId($step->id);
            if (!empty($tracks)) {
                // For simplicity, take the first track of the step
                $track = $tracks[0];
                $jsonFile = GPX_PATH . '/' . $trip->user_id . '/' . $trip->id . '/track_' . $step->id . '.json';
                $data = [];
                if (file_exists($jsonFile)) {
                    $data = json_decode(file_get_contents($jsonFile), true);
                }
                
                $tracksData[] = [
                    'step_id' => $step->id,
                    'title' => $step->title,
                    'stats' => $track,
                    'data' => $data
                ];
            }
        }
        
        require SRC_PATH . '/Views/trip_view.php';
    }

    public function apiTrackData() {
        $stepId = (int)($_GET['step_id'] ?? 0);
        $step = TripStep::findById($stepId);

        if ($step) {
            $tripRecord = Trip::findById($step->trip_id);
            if ($tripRecord) {
                $currentUserId = Auth::currentUserId();
                $isOwner = ($currentUserId !== null && $currentUserId === (int)$tripRecord->user_id);

                if ($tripRecord->visibility === 'private' && !$isOwner) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['error' => 'Forbidden']);
                    exit;
                }

                if ($tripRecord->visibility === 'unlisted' && !$isOwner) {
                    $providedToken = (isset($_GET['token']) && is_string($_GET['token'])) ? $_GET['token'] : '';
                    if ($providedToken === '' || empty($tripRecord->unlisted_token) || !hash_equals($tripRecord->unlisted_token, $providedToken)) {
                        http_response_code(403);
                        header('Content-Type: application/json');
                        echo json_encode(['error' => 'Forbidden']);
                        exit;
                    }
                }

                $jsonFile = GPX_PATH . '/' . $tripRecord->user_id . '/' . $step->trip_id . '/track_' . $stepId . '.json';
                if (file_exists($jsonFile)) {
                    header('Content-Type: application/json');
                    readfile($jsonFile);
                    exit;
                }
            }
        }
        http_response_code(404);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Not found']);
        exit;
    }

    private function sanitizeDownloadFilename(string $name, string $extension): string {
        $clean = preg_replace('/[^\p{L}\p{N}._-]+/u', '_', trim($name));
        $clean = trim($clean, '._-');
        if ($clean === '') {
            $clean = 'track';
        }
        $ext = '.' . ltrim($extension, '.');
        if (strtolower(substr($clean, -strlen($ext))) !== strtolower($ext)) {
            $clean .= $ext;
        }
        return $clean;
    }

    private function resolveSafeGpxPath(string $relativePath): ?string {
        $baseDir = realpath(GPX_PATH);
        if ($baseDir === false) {
            return null;
        }
        $realFile = realpath(GPX_PATH . '/' . $relativePath);
        if ($realFile === false || !is_file($realFile)) {
            return null;
        }
        if (strpos($realFile, $baseDir . DIRECTORY_SEPARATOR) !== 0) {
            return null;
        }
        return $realFile;
    }

    public function handleDownloadGpx() {
        $userId = (int)Auth::requireUser();
        $stepId = isset($_GET['step_id']) ? (int)$_GET['step_id'] : 0;
        $tripId = isset($_GET['trip_id']) ? (int)$_GET['trip_id'] : 0;

        if ($stepId > 0) {
            $step = TripStep::findById($stepId);
            if (!$step) {
                http_response_code(404);
                require SRC_PATH . '/Views/404.php';
                exit;
            }

            $trip = Trip::findById($step->trip_id);
            if (!$trip || (int)$trip->user_id !== $userId) {
                http_response_code(403);
                require SRC_PATH . '/Views/403.php';
                exit;
            }

            $tracks = GpxTrack::findByTripStepId($step->id);
            if (empty($tracks)) {
                http_response_code(404);
                require SRC_PATH . '/Views/404.php';
                exit;
            }

            $realFile = $this->resolveSafeGpxPath($tracks[0]->file_path);
            if (!$realFile) {
                http_response_code(404);
                require SRC_PATH . '/Views/404.php';
                exit;
            }

            $downloadName = $this->sanitizeDownloadFilename($step->title ?: basename($realFile), 'gpx');
            $safeHeaderName = str_replace('"', '', $downloadName);

            session_write_close();
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Description: File Transfer');
            header('Content-Type: application/octet-stream');
            header('Content-Disposition: attachment; filename="' . $safeHeaderName . '"; filename*=UTF-8\'\'' . rawurlencode($downloadName));
            header('Content-Transfer-Encoding: binary');
            header('Content-Length: ' . filesize($realFile));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($realFile);
            exit;
        }

        if ($tripId > 0) {
            $trip = Trip::findById($tripId);
            if (!$trip) {
                http_response_code(404);
                require SRC_PATH . '/Views/404.php';
                exit;
            }
            if ((int)$trip->user_id !== $userId) {
                http_response_code(403);
                require SRC_PATH . '/Views/403.php';
                exit;
            }
            if (!class_exists('\ZipArchive')) {
                http_response_code(501);
                echo 'ZIP archive support is not available on this server.';
                exit;
            }

            $steps = TripStep::findByTripId($trip->id);
            $filesToZip = [];
            $usedNames = [];

            foreach ($steps as $step) {
                $tracks = GpxTrack::findByTripStepId($step->id);
                if (empty($tracks)) {
                    continue;
                }
                $realFile = $this->resolveSafeGpxPath($tracks[0]->file_path);
                if (!$realFile) {
                    continue;
                }
                $entryName = $this->sanitizeDownloadFilename($step->title ?: basename($realFile), 'gpx');
                $baseEntry = pathinfo($entryName, PATHINFO_FILENAME);
                $counter = 2;
                while (isset($usedNames[strtolower($entryName)])) {
                    $entryName = $baseEntry . '_' . $counter . '.gpx';
                    $counter++;
                }
                $usedNames[strtolower($entryName)] = true;
                $filesToZip[] = ['path' => $realFile, 'name' => $entryName];
            }

            if (empty($filesToZip)) {
                http_response_code(404);
                require SRC_PATH . '/Views/404.php';
                exit;
            }

            $tmpZip = tempnam(sys_get_temp_dir(), 'sillage_gpx_');
            $zip = new \ZipArchive();
            if ($tmpZip === false || $zip->open($tmpZip, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
                if ($tmpZip && file_exists($tmpZip)) {
                    unlink($tmpZip);
                }
                http_response_code(500);
                echo 'Failed to create ZIP archive.';
                exit;
            }

            foreach ($filesToZip as $f) {
                $zip->addFile($f['path'], $f['name']);
            }
            $zip->close();

            $zipName = $this->sanitizeDownloadFilename($trip->title ?: ('trip_' . $trip->id), 'zip');
            $safeZipHeader = str_replace('"', '', $zipName);

            session_write_close();
            while (ob_get_level() > 0) {
                ob_end_clean();
            }

            header('Content-Description: File Transfer');
            header('Content-Type: application/zip');
            header('Content-Disposition: attachment; filename="' . $safeZipHeader . '"; filename*=UTF-8\'\'' . rawurlencode($zipName));
            header('Content-Transfer-Encoding: binary');
            header('Content-Length: ' . filesize($tmpZip));
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: private, max-age=0, must-revalidate');
            header('Pragma: public');
            readfile($tmpZip);
            unlink($tmpZip);
            exit;
        }

        http_response_code(400);
        echo 'Missing step_id or trip_id.';
        exit;
    }
}
