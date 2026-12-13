<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Models\Boat;
use App\Models\Invitation;
use App\Models\Trip;
use App\Models\TripCrew;
use App\Models\TripStep;
use App\Models\GpxTrack;
use App\Models\TripLink;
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
        // Boat invitations are listed on "My boats" instead
        $tripInvitations = array_values(array_filter(Invitation::findPendingForUser($userId), fn(Invitation $i) => !$i->isForBoat()));
        [$success, $error] = Flash::pop();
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
     * @return array<int, array{type: string, identifier: string, user_id: ?int, role: string}>
     */
    private function parseCrewFromPost(): array {
        $entries = [];
        $types = (isset($_POST['crew_type']) && is_array($_POST['crew_type'])) ? $_POST['crew_type'] : [];
        $names = (isset($_POST['crew_name']) && is_array($_POST['crew_name'])) ? $_POST['crew_name'] : [];
        $userIds = (isset($_POST['crew_user_id']) && is_array($_POST['crew_user_id'])) ? $_POST['crew_user_id'] : [];
        $roles = (isset($_POST['crew_role']) && is_array($_POST['crew_role'])) ? $_POST['crew_role'] : [];

        $keys = array_unique(array_merge(array_keys($names), array_keys($userIds), array_keys($types)));
        foreach ($keys as $idx) {
            $type = (isset($types[$idx]) && $types[$idx] === 'sillage') ? 'sillage' : 'guest';
            $name = (isset($names[$idx]) && is_string($names[$idx])) ? trim($names[$idx]) : '';
            $uid = (isset($userIds[$idx]) && is_numeric($userIds[$idx]) && (int)$userIds[$idx] > 0) ? (int)$userIds[$idx] : null;
            if ($name === '' && $uid === null) {
                continue;
            }
            $role = isset($roles[$idx]) && is_string($roles[$idx]) ? $roles[$idx] : 'crew';
            $entries[] = [
                'type' => $type,
                'identifier' => $name,
                'user_id' => $uid,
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

    /**
     * Attaches the GPX files of the trip form and keeps the ones left out in the session, so the
     * trip page (where both create and edit redirect) can list them.
     */
    private function attachGpxFromPost(Trip $trip): void {
        if (!isset($_FILES['gpx_files'])) {
            return;
        }
        $rejected = GpxTrackService::attachMultipleUploads($trip, $_FILES['gpx_files']);
        if (!empty($rejected)) {
            $_SESSION['gpx_rejected'] = ['trip_id' => $trip->id, 'files' => $rejected];
        }
    }

    public function handleCreate() {
        $userId = Auth::requireUser();
        
        $rawTitle = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        $title = ($rawTitle !== '') ? $rawTitle : 'New Trip';
        [$boatId, $boatName] = $this->resolveBoatSelection($userId, $_POST['boat_id'] ?? null, $_POST['boat_name'] ?? null);
        $comment = is_string($_POST['comment'] ?? null) ? $_POST['comment'] : null;
        $visibility = Trip::sanitizeVisibility($_POST['visibility'] ?? null, 'private');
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
            $crewResult = TripCrew::syncForTrip($trip->id, $userId, $isSkipper ? 'skipper' : 'crew', $this->parseCrewFromPost());
            if (!empty($crewResult['not_found'])) {
                $_SESSION['trip_crew_not_found'] = [
                    'trip_id' => $trip->id,
                    'emails' => $crewResult['not_found'],
                ];
            }
            if (!empty($crewResult['invited'])) {
                $_SESSION['trip_crew_invited'] = [
                    'trip_id' => $trip->id,
                    'names' => $crewResult['invited'],
                ];
            }

            // Handle GPX upload
            $this->attachGpxFromPost($trip);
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
        if (!$trip || !$trip->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        
        $existingSteps = TripStep::findByTripId($trip->id);
        $existingLinks = TripLink::findByTripId($trip->id);
        $allCrew = TripCrew::findByTripId($trip->id);
        $existingCrew = array_values(array_filter($allCrew, fn(TripCrew $m) => $m->user_id !== $userId));
        $viewerIsSkipper = (TripCrew::getRoleForUser($trip->id, $userId) === 'skipper');
        $canDeleteTrip = $trip->canDelete($userId);
        $canLeaveTrip = $trip->canLeave($userId);
        $canWidenVisibility = $trip->canWidenVisibility($userId);
        $suggestedCoowners = TripCrew::getSuggestedCoownersForUser($userId);
        $pendingCrewInvitations = Invitation::findPendingForTrip($trip->id);
        [$success, $error] = Flash::pop();
        
        $userBoats = Boat::findAllByUser($userId);
        $previousBoatNames = Trip::getPreviousBoatNames($userId);
        
        require SRC_PATH . '/Views/trip_form.php';
    }

    public function handleEdit() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || !$trip->hasAccess($userId)) {
            http_response_code(403);
            die("Access denied.");
        }
        
        $rawTitle = is_string($_POST['title'] ?? null) ? trim($_POST['title']) : '';
        if ($rawTitle !== '') {
            $trip->title = $rawTitle;
        }
        [$boatId, $boatName] = $this->resolveBoatSelection($userId, $_POST['boat_id'] ?? null, $_POST['boat_name'] ?? null);
        // Preserve existing boat_id if the acting member isn't a member of that boat and kept the same boat name
        if ($boatId === null && $trip->boat_id !== null && $boatName === $trip->boat_name) {
            $existingBoat = Boat::findById($trip->boat_id);
            if ($existingBoat && !$existingBoat->hasAccess($userId)) {
                $boatId = $trip->boat_id;
            }
        }
        $trip->boat_id = $boatId;
        $trip->boat_name = $boatName;
        $trip->comment = is_string($_POST['comment'] ?? null) ? $_POST['comment'] : $trip->comment;
        $requestedVisibility = Trip::sanitizeVisibility($_POST['visibility'] ?? null, $trip->visibility);
        if (!$trip->canChangeVisibilityTo($requestedVisibility, $userId)) {
            // Server-side check: the form disables these choices, but a crafted request must not work
            $requestedVisibility = $trip->visibility;
            $_SESSION['flash_error'] = __('visibility_widen_restricted');
        }
        $trip->visibility = $requestedVisibility;
        $viewerIsSkipper = isset($_POST['is_skipper']);
        if ($trip->user_id !== null && (int)$trip->user_id === $userId) {
            $trip->is_skipper = $viewerIsSkipper;
        }
        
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
        $crewResult = TripCrew::syncForTrip($trip->id, $userId, $viewerIsSkipper ? 'skipper' : 'crew', $this->parseCrewFromPost());
        if (!empty($crewResult['not_found'])) {
            $_SESSION['trip_crew_not_found'] = [
                'trip_id' => $trip->id,
                'emails' => $crewResult['not_found'],
            ];
        }
        if (!empty($crewResult['invited'])) {
            $_SESSION['trip_crew_invited'] = [
                'trip_id' => $trip->id,
                'names' => $crewResult['invited'],
            ];
        }

        // Handle new GPX uploads if any
        $this->attachGpxFromPost($trip);
        
        header("Location: ?route=trip&id=" . $trip->id);
        exit;
    }

    public function handleDeleteTrack() {
        $userId = Auth::requireUser(true);
        header('Content-Type: application/json');

        $decoded = json_decode((string)file_get_contents('php://input'), true);
        $data = is_array($decoded) ? $decoded : [];
        $stepId = is_numeric($data['step_id'] ?? null) ? (int)$data['step_id'] : 0;

        $step = TripStep::findById($stepId);
        if (!$step) {
            http_response_code(404);
            die(json_encode(['error' => 'Step not found']));
        }

        $trip = Trip::findById($step->trip_id);
        if (!$trip || !$trip->hasAccess($userId)) {
            http_response_code(403);
            die(json_encode(['error' => 'Access denied']));
        }

        GpxTrackService::deleteStep($trip, $stepId);

        echo json_encode(['success' => true]);
        exit;
    }

    public function handleDeleteTrip() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);
        
        $trip = Trip::findById($tripId);
        if (!$trip || !$trip->canDelete($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        
        GpxTrackService::deleteTripFiles($trip);
        
        // Delete from database (Cascade will delete steps, tracks, links, crew)
        $pdo = \App\Utils\Database::getConnection();
        $stmt = $pdo->prepare('DELETE FROM trips WHERE id = ?');
        $stmt->execute([$trip->id]);
        
        header('Location: ?route=dashboard');
        exit;
    }

    public function handleLeaveTrip() {
        $userId = Auth::requireUser();
        $tripId = (int)($_POST['trip_id'] ?? 0);

        $trip = Trip::findById($tripId);
        if (!$trip || !$trip->leaveTrip($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        header('Location: ?route=dashboard');
        exit;
    }

    public function handleRegenerateToken() {
        $userId = Auth::requireUser(true);
        header('Content-Type: application/json');

        $decoded = json_decode((string)file_get_contents('php://input'), true);
        $data = is_array($decoded) ? $decoded : [];
        $tripId = is_numeric($data['trip_id'] ?? null) ? (int)$data['trip_id'] : 0;

        $trip = Trip::findById($tripId);
        if (!$trip || !$trip->hasAccess($userId)) {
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
        $id = (isset($_GET['id']) && is_scalar($_GET['id'])) ? (int)$_GET['id'] : 0;
        $token = (isset($_GET['token']) && is_string($_GET['token'])) ? trim($_GET['token']) : '';
        
        $trip = null;
        if ($id > 0) {
            $trip = Trip::findById($id);
        } elseif ($token !== '') {
            $trip = Trip::findByToken($token);
        }
        
        if (!$trip) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }
        
        // Visibility checks
        $currentUserId = Auth::currentUserId();
        $hasTripAccess = ($currentUserId !== null && $trip->hasAccess($currentUserId));
        
        if (!$trip->canView($currentUserId, $token)) {
            if ($currentUserId === null) {
                $target = '?route=trip&' . ($id > 0 ? 'id=' . $id : 'token=' . $token);
                header('Location: ?route=login&redirect=' . urlencode($target));
                exit;
            }
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        
        if (!$hasTripAccess) {
            $trip->incrementViews();
        }
        
        $steps = TripStep::findByTripId($trip->id);
        $links = TripLink::findByTripId($trip->id);
        $tripCrew = TripCrew::findByTripId($trip->id);
        $viewerIsSkipper = $trip->isSkipper();
        if ($hasTripAccess && $currentUserId !== null) {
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
                $jsonFile = GpxTrackService::resolveTrackJsonPath($trip, (int)$step->id, $track->file_path);
                $data = [];
                if ($jsonFile !== null) {
                    $data = json_decode((string)file_get_contents($jsonFile), true) ?: [];
                }
                
                $tracksData[] = [
                    'step_id' => $step->id,
                    'title' => $step->title,
                    'stats' => $track->toPublicStats(),
                    'data' => $data
                ];
            }
        }
        
        $crewNotFoundEmails = [];
        if (
            $hasTripAccess
            && !empty($_SESSION['trip_crew_not_found'])
            && is_array($_SESSION['trip_crew_not_found'])
            && (int)($_SESSION['trip_crew_not_found']['trip_id'] ?? 0) === (int)$trip->id
            && !empty($_SESSION['trip_crew_not_found']['emails'])
        ) {
            $crewNotFoundEmails = $_SESSION['trip_crew_not_found']['emails'];
            unset($_SESSION['trip_crew_not_found']);
        }

        $crewInvitedNames = [];
        if (
            $hasTripAccess
            && !empty($_SESSION['trip_crew_invited'])
            && is_array($_SESSION['trip_crew_invited'])
            && (int)($_SESSION['trip_crew_invited']['trip_id'] ?? 0) === (int)$trip->id
            && !empty($_SESSION['trip_crew_invited']['names'])
        ) {
            $crewInvitedNames = $_SESSION['trip_crew_invited']['names'];
            unset($_SESSION['trip_crew_invited']);
        }
        $gpxRejected = [];
        if (
            $hasTripAccess
            && !empty($_SESSION['gpx_rejected'])
            && is_array($_SESSION['gpx_rejected'])
            && (int)($_SESSION['gpx_rejected']['trip_id'] ?? 0) === (int)$trip->id
            && !empty($_SESSION['gpx_rejected']['files'])
        ) {
            $gpxRejected = $_SESSION['gpx_rejected']['files'];
            unset($_SESSION['gpx_rejected']);
        }
        // Accepting a trip invitation redirects here with a confirmation
        [$success, $error] = Flash::pop();

        require SRC_PATH . '/Views/trip_view.php';
    }

    public function apiTrackData() {
        $stepId = (int)($_GET['step_id'] ?? 0);
        $step = TripStep::findById($stepId);

        if ($step) {
            $tripRecord = Trip::findById($step->trip_id);
            if ($tripRecord) {
                $currentUserId = Auth::currentUserId();
                $providedToken = (isset($_GET['token']) && is_string($_GET['token'])) ? trim($_GET['token']) : '';
                if (!$tripRecord->canView($currentUserId, $providedToken)) {
                    http_response_code(403);
                    header('Content-Type: application/json');
                    echo json_encode(['error' => 'Forbidden']);
                    exit;
                }

                $tracks = GpxTrack::findByTripStepId($stepId);
                $firstFilePath = !empty($tracks) ? $tracks[0]->file_path : null;
                $jsonFile = GpxTrackService::resolveTrackJsonPath($tripRecord, $stepId, $firstFilePath);
                if ($jsonFile !== null) {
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
