<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\ApiToken;

class ApiAuthController {

    private function extractParams(array $source): array {
        $deviceName = (isset($source['device_name']) && is_string($source['device_name']))
            ? trim($source['device_name'])
            : 'Sillage iOS';
        if ($deviceName === '') {
            $deviceName = 'Sillage iOS';
        }
        $deviceName = substr($deviceName, 0, 255);

        $redirectUri = (isset($source['redirect_uri']) && is_string($source['redirect_uri']))
            ? trim($source['redirect_uri'])
            : '';

        // Reject arbitrary external redirect URIs to prevent API token theft
        if ($redirectUri !== '' && !Auth::isAllowedOAuthRedirectUri($redirectUri)) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Invalid redirect_uri scheme.']);
            exit;
        }

        return [$deviceName, $redirectUri];
    }

    /**
     * GET ?route=api/auth/authorize
     * Renders an explicit confirmation screen so a cross-site GET request
     * can never silently revoke or mint API tokens.
     */
    public function showAuthorize(): void {
        [$deviceName, $redirectUri] = $this->extractParams($_GET);

        // 1. If not logged in, redirect to login page (which will redirect back here upon success)
        if (!isset($_SESSION['user_id'])) {
            $target = '?route=api/auth/authorize&device_name=' . urlencode($deviceName);
            if ($redirectUri !== '') {
                $target .= '&redirect_uri=' . urlencode($redirectUri);
            }
            header('Location: ?route=login&redirect=' . urlencode($target));
            exit;
        }

        Auth::requireUser();
        require SRC_PATH . '/Views/api_authorize.php';
    }

    /**
     * POST ?route=api/auth/authorize (CSRF-protected by global middleware)
     * Rotates/creates the device API token and redirects back to the native app.
     */
    public function handleAuthorize(): void {
        $userId = Auth::requireUser();
        [$deviceName, $redirectUri] = $this->extractParams($_POST);

        // Rotate any existing token for this device (tokens are stored hashed and cannot be recovered)
        ApiToken::deleteByDeviceName($userId, $deviceName);
        $token = ApiToken::create($userId, $deviceName);

        if (!$token) {
            http_response_code(500);
            die("Internal server error: Could not generate or retrieve API token.");
        }

        if ($redirectUri === '') {
            $_SESSION['new_api_token'] = $token;
            $_SESSION['new_api_token_name'] = $deviceName;
            header('Location: ?route=profile');
        } else {
            $separator = (strpos($redirectUri, '?') !== false) ? '&' : '?';
            header('Location: ' . $redirectUri . $separator . 'token=' . urlencode($token));
        }
        exit;
    }
}
