<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;
use App\Models\Trip;
use App\Models\TripCrew;
use App\Models\TripStep;
use App\Models\GpxTrack;
use App\Models\TripLink;
use App\Models\User;
use App\Services\GpxTrackService;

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
        $suggestedCoowners = TripCrew::getSuggestedCoownersForUser($userId);
        $existingCrew = [];

        $preselectedBoatId = null;
        if (isset($_GET['boat_id']) && is_numeric($_GET['boat_id'])) {
            $candidate = Boat::findById((int)$_GET['boat_id']);
            if ($candidate && $candidate->hasAccess((int)$userId)) {
                $preselectedBoatId = $candidate->id;
            }
        }

        require SRC_PATH . '/Views/trip_form.php';
    }

    /**
     * @return array<int, array{identifier: string, role: string}>
     */
    private function parseCrewFromPost(): array {
        $entries = [];
        if (!isset($_POST['crew_name']) || !is_array($_POST['crew_name'])) {
            return $entries;
        }
        $roles = (isset($_POST['crew_role']) && is_array($_POST['crew_role'])) ? $_POST['crew_role'] : [];
        foreach ($_POST['crew_name'] as $idx => $rawName) {
            if (!is_string($rawName)) {
                continue;
            }
            $name = trim($rawName);
            if ($name === '') {
                continue;
            }
            $role = isset($roles[$idx]) && is_string($roles[$idx]) ? $roles[$idx] : 'crew';
            $entries[] = [
                'identifier' => $name,
                'role' => TripCrew::sanitizeRole($role),
            ];
        }
        return $entries;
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
            
            // Handle Crew
            TripCrew::replaceForTrip($trip->id, $userId, $this->parseCrewFromPost());

            // Handle GPX upload
            if (isset($_FILES['gpx_files']) && !empty($_FILES['gpx_files']['name'][0])) {
                GpxTrackService::attachMultipleUploads($trip, $_FILES['gpx_files']);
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
        $existingCrew = TripCrew::findByTripId($trip->id);
        $suggestedCoowners = TripCrew::getSuggestedCoownersForUser($userId);
        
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
        
        // Handle Crew
        TripCrew::replaceForTrip($trip->id, $userId, $this->parseCrewFromPost());

        // Handle new GPX uploads if any
        if (isset($_FILES['gpx_files']) && !empty($_FILES['gpx_files']['name'][0])) {
            GpxTrackService::attachMultipleUploads($trip, $_FILES['gpx_files']);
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
        
        GpxTrackService::deleteStep($trip, $stepId);

        header('Content-Type: application/json');
        echo json_encode(['success' => true]);
        exit;
    }

    public function handleDeleteTrip() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || $trip->user_id !== $userId) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        
        GpxTrackService::deleteTripFiles($trip);
        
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
        $currentUserId = Auth::currentUserId();
        $isOwner = ($currentUserId !== null && $currentUserId === (int)$trip->user_id);
        $isCrewMember = ($currentUserId !== null && !$isOwner && TripCrew::isMember($trip->id, $currentUserId));
        $hasTripAccess = $isOwner || $isCrewMember;
        
        if ($trip->visibility === 'private' && !$hasTripAccess) {
            if ($currentUserId === null) {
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
        $tripCreator = User::findById((int)$trip->user_id);
        $tripCrew = TripCrew::findByTripId($trip->id);
        $viewerIsSkipper = $trip->isSkipper();
        if ($isCrewMember && $currentUserId !== null) {
            $crewRole = TripCrew::getRoleForUser($trip->id, $currentUserId);
            if ($crewRole !== null) {
                $viewerIsSkipper = ($crewRole === 'skipper');
            }
        }
        $linkedBoat = ($hasTripAccess && $trip->boat_id !== null) ? Boat::findById($trip->boat_id) : null;
        if ($linkedBoat && ($currentUserId === null || !$linkedBoat->hasAccess($currentUserId))) {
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
                $hasAccess = ($currentUserId !== null && $tripRecord->hasAccess($currentUserId));

                if ($tripRecord->visibility === 'private' && !$hasAccess) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['error' => 'Forbidden']);
                    exit;
                }

                if ($tripRecord->visibility === 'unlisted' && !$hasAccess) {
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
            if (!$trip || !$trip->hasAccess($userId)) {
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
            if (!$trip->hasAccess($userId)) {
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
