<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;

abstract class BoatResourceController {

    protected function requireApiUser(): int {
        return Auth::requireUser(true);
    }

    protected function requireBoatAccess(int $boatId, int $userId, bool $json = false): Boat {
        $boat = Boat::findById($boatId);
        if (!$boat) {
            if ($json) {
                $this->jsonResponse(['ok' => false, 'error' => 'Not found'], 404);
            }
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }
        if (!$boat->hasAccess($userId)) {
            if ($json) {
                $this->jsonResponse(['ok' => false, 'error' => 'Forbidden'], 403);
            }
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        return $boat;
    }

    protected function readRequestData(): array {
        $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
        if (stripos($contentType, 'application/json') !== false) {
            $raw = file_get_contents('php://input');
            $decoded = json_decode($raw ?: '', true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }
        return $_POST;
    }

    protected function jsonResponse(array $payload, int $status = 200): never {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}
