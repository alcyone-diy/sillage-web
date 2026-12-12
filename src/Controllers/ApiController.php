<?php
namespace App\Controllers;

use App\Middleware\ApiAuth;
use App\Models\Boat;
use App\Models\Trip;
use App\Services\GpxTrackService;

class ApiController {
    
    /**
     * Helper to return JSON responses
     */
    private function jsonResponse(array $data, int $statusCode = 200) {
        header('Content-Type: application/json');
        http_response_code($statusCode);
        echo json_encode($data);
        exit;
    }

    /**
     * GET /api/boats
     * Returns the list of owned boats for the authenticated user.
     */
    public function listBoats() {
        $userId = ApiAuth::authenticate();
        $boats = Boat::findAllByUser($userId);
        $this->jsonResponse(['success' => true, 'boats' => $boats]);
    }

    /**
     * GET /api/trips
     * Returns a list of trips for the authenticated user.
     */
    public function listTrips() {
        $userId = ApiAuth::authenticate();
        $trips = Trip::findAllByUser($userId);
        $this->jsonResponse(['success' => true, 'trips' => $trips]);
    }

    /**
     * POST /api/trips
     * Creates a new trip for the authenticated user.
     */
    public function createTrip() {
        $userId = ApiAuth::authenticate();
        
        // Support JSON payload or standard POST
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        $input = is_array($decoded) ? $decoded : $_POST;

        $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
        $boatName = is_string($input['boat_name'] ?? null) ? trim($input['boat_name']) : '';
        $boatId = null;
        if (isset($input['boat_id']) && is_numeric($input['boat_id'])) {
            $boat = Boat::findById((int)$input['boat_id']);
            if ($boat && $boat->hasAccess($userId)) {
                $boatId = $boat->id;
                $boatName = $boat->name;
            }
        }
        $comment = is_string($input['comment'] ?? null) ? trim($input['comment']) : '';
        $visibility = Trip::sanitizeVisibility($input['visibility'] ?? null, 'private');
        
        if (empty($title)) {
            $this->jsonResponse(['success' => false, 'error' => 'Title is required'], 400);
        }
        
        $trip = Trip::create($userId, $title, null, null, $boatName !== '' ? $boatName : null, $comment, $visibility, true, $boatId);
        
        if ($trip) {
            $this->jsonResponse(['success' => true, 'trip' => $trip]);
        } else {
            $this->jsonResponse(['success' => false, 'error' => 'Could not create trip'], 500);
        }
    }

    /**
     * POST /api/tracks/upload
     * Uploads a GPX file and attaches it to a trip.
     */
    public function uploadTrack() {
        $userId = ApiAuth::authenticate();
        
        // PHP's own size limit: same answer as the application's, rather than a generic 400
        if (($_FILES['gpx_file']['error'] ?? null) === UPLOAD_ERR_INI_SIZE) {
            $this->jsonResponse(['success' => false, 'error' => 'GPX file exceeds maximum allowed size'], 413);
        }

        if (!isset($_FILES['gpx_file']) || $_FILES['gpx_file']['error'] !== UPLOAD_ERR_OK) {
            $this->jsonResponse(['success' => false, 'error' => 'No file uploaded or upload error'], 400);
        }
        
        $tripId = (int)($_POST['trip_id'] ?? 0);
        if (!$tripId) {
            $this->jsonResponse(['success' => false, 'error' => 'trip_id is required'], 400);
        }
        
        $trip = Trip::findById($tripId);
        if (!$trip || !$trip->hasAccess($userId)) {
            $this->jsonResponse(['success' => false, 'error' => 'Trip not found or unauthorized'], 404);
        }
        
        $result = GpxTrackService::attachUploadedFile(
            $trip,
            (string)$_FILES['gpx_file']['tmp_name'],
            (string)$_FILES['gpx_file']['name']
        );

        match ($result['status']) {
            'ok' => $this->jsonResponse([
                'success' => true,
                'message' => 'Track uploaded and saved successfully',
                'file_hash' => $result['file_hash'],
            ]),
            'duplicate' => $this->jsonResponse(['success' => false, 'error' => 'Duplicate track detected'], 409),
            'file_too_large' => $this->jsonResponse(['success' => false, 'error' => 'GPX file exceeds maximum allowed size'], 413),
            'invalid_gpx' => $this->jsonResponse(['success' => false, 'error' => 'Invalid or unparseable GPX file'], 400),
            default => $this->jsonResponse(['success' => false, 'error' => 'Failed to move uploaded file'], 500),
        };
    }
}
