<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\ApiToken;
use App\Utils\Database;

class ApiAuthController {
    
    /**
     * OAuth-like automated flow for iOS app.
     * The iOS app opens this URL in ASWebAuthenticationSession.
     */
    public function authorize() {
        $deviceName = (isset($_GET['device_name']) && is_string($_GET['device_name'])) ? trim($_GET['device_name']) : 'Sillage iOS';
        if ($deviceName === '') {
            $deviceName = 'Sillage iOS';
        }
        $redirectUri = (isset($_GET['redirect_uri']) && is_string($_GET['redirect_uri'])) ? trim($_GET['redirect_uri']) : '';

        // Reject arbitrary external redirect URIs to prevent API token theft
        if ($redirectUri !== '' && !Auth::isAllowedOAuthRedirectUri($redirectUri)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Invalid redirect_uri scheme.']);
            exit;
        }
        
        // 1. If not logged in, redirect to login page (which will redirect back here upon success)
        if (!isset($_SESSION['user_id'])) {
            $target = '?route=api/auth/authorize&device_name=' . urlencode($deviceName);
            if ($redirectUri !== '') {
                $target .= '&redirect_uri=' . urlencode($redirectUri);
            }
            header('Location: ?route=login&redirect=' . urlencode($target));
            exit;
        }

        $userId = Auth::requireUser();
        
        // 2. We are logged in. Check if this device already has a token
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT token FROM api_tokens WHERE user_id = ? AND device_name = ?");
        $stmt->execute([$userId, $deviceName]);
        $existingToken = $stmt->fetchColumn();

        if ($existingToken) {
            $token = $existingToken;
        } else {
            // 3. Otherwise, create a new token automatically
            $token = ApiToken::create($userId, $deviceName);
        }

        if ($token) {
            // 4. Redirect to the provided redirect_uri with the token, or profile if none
            if ($redirectUri === '') {
                header('Location: ?route=profile');
            } else {
                $separator = (strpos($redirectUri, '?') !== false) ? '&' : '?';
                header('Location: ' . $redirectUri . $separator . 'token=' . urlencode($token));
            }
            exit;
        } else {
            http_response_code(500);
            die("Internal server error: Could not generate or retrieve API token.");
        }
    }
}
