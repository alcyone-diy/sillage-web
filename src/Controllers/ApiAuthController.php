<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\ApiToken;
use App\Models\OAuthAuthCode;

class ApiAuthController {

    private function jsonResponse(array $payload, int $status = 200): void {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        header('Pragma: no-cache');
        echo json_encode($payload);
        exit;
    }

    /**
     * Extracts and validates OAuth 2.0 + PKCE parameters from GET or POST.
     * When redirect_uri is provided, PKCE S256 (code_challenge + code_challenge_method=S256) is mandatory.
     *
     * @return array{0: string, 1: string, 2: string, 3: string, 4: string}
     */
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

        $codeChallenge = (isset($source['code_challenge']) && is_string($source['code_challenge']))
            ? trim($source['code_challenge'])
            : '';

        $codeChallengeMethod = (isset($source['code_challenge_method']) && is_string($source['code_challenge_method']))
            ? strtoupper(trim($source['code_challenge_method']))
            : '';

        $state = (isset($source['state']) && is_string($source['state']))
            ? trim($source['state'])
            : '';
        if ($state !== '' && (strlen($state) > 256 || preg_match('/[\x00-\x1f\x7f]/', $state))) {
            $this->jsonResponse(['success' => false, 'error' => 'invalid_request', 'error_description' => 'Invalid state parameter.'], 400);
        }

        if ($redirectUri !== '') {
            if (!Auth::isAllowedOAuthRedirectUri($redirectUri)) {
                $this->jsonResponse(['success' => false, 'error' => 'invalid_request', 'error_description' => 'Invalid redirect_uri.'], 400);
            }
            if ($codeChallengeMethod !== 'S256' || !OAuthAuthCode::isValidCodeChallenge($codeChallenge)) {
                $this->jsonResponse([
                    'success' => false,
                    'error' => 'invalid_request',
                    'error_description' => 'PKCE S256 code_challenge and code_challenge_method=S256 are required.',
                ], 400);
            }
        }

        return [$deviceName, $redirectUri, $codeChallenge, $codeChallengeMethod, $state];
    }

    /**
     * GET ?route=api/auth/authorize
     * Renders an explicit confirmation screen so a cross-site GET request
     * can never silently mint authorization codes or API tokens.
     */
    public function showAuthorize(): void {
        [$deviceName, $redirectUri, $codeChallenge, $codeChallengeMethod, $state] = $this->extractParams($_GET);

        // 1. If not logged in, redirect to login page (which will redirect back here upon success)
        if (!isset($_SESSION['user_id'])) {
            $query = [
                'route' => 'api/auth/authorize',
                'device_name' => $deviceName,
            ];
            if ($redirectUri !== '') {
                $query['redirect_uri'] = $redirectUri;
                $query['code_challenge'] = $codeChallenge;
                $query['code_challenge_method'] = $codeChallengeMethod;
            }
            if ($state !== '') {
                $query['state'] = $state;
            }
            $target = '?' . http_build_query($query);
            header('Location: ?route=login&redirect=' . urlencode($target));
            exit;
        }

        Auth::requireUser();
        require SRC_PATH . '/Views/api_authorize.php';
    }

    /**
     * POST ?route=api/auth/authorize (CSRF-protected by global middleware)
     * - Native app flow (with redirect_uri + PKCE S256): issues a single-use 60s authorization code
     *   and redirects with ?code=...&state=... (never exposes the permanent API token in a URL).
     * - Browser-only flow (empty redirect_uri): creates the token and displays it once on ?route=profile.
     */
    public function handleAuthorize(): void {
        $userId = Auth::requireUser();
        [$deviceName, $redirectUri, $codeChallenge, $codeChallengeMethod, $state] = $this->extractParams($_POST);

        if ($redirectUri === '') {
            ApiToken::deleteByDeviceName($userId, $deviceName);
            $token = ApiToken::create($userId, $deviceName);
            if (!$token) {
                http_response_code(500);
                die('Internal server error: Could not generate API token.');
            }
            $_SESSION['new_api_token'] = $token;
            $_SESSION['new_api_token_name'] = $deviceName;
            header('Location: ?route=profile');
            exit;
        }

        $code = OAuthAuthCode::create($userId, $deviceName, $redirectUri, $codeChallenge);
        if (!$code) {
            $this->jsonResponse(['success' => false, 'error' => 'server_error', 'error_description' => 'Could not issue authorization code.'], 500);
        }

        $params = ['code' => $code];
        if ($state !== '') {
            $params['state'] = $state;
        }
        header('Cache-Control: no-store');
        header('Pragma: no-cache');
        header('Location: ' . $redirectUri . '?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986));
        exit;
    }

    /**
     * POST ?route=api/auth/token (stateless OAuth 2.0 + PKCE token exchange)
     * Accepts JSON or application/x-www-form-urlencoded:
     *   grant_type=authorization_code, code, redirect_uri, code_verifier
     */
    public function exchangeToken(): void {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (str_contains($contentType, 'application/json')) {
            $decoded = json_decode((string)file_get_contents('php://input'), true);
            $input = is_array($decoded) ? $decoded : [];
        } else {
            $input = $_POST;
        }

        $grantType = is_string($input['grant_type'] ?? null) ? trim($input['grant_type']) : '';
        $code = is_string($input['code'] ?? null) ? trim($input['code']) : '';
        $redirectUri = is_string($input['redirect_uri'] ?? null) ? trim($input['redirect_uri']) : '';
        $codeVerifier = is_string($input['code_verifier'] ?? null) ? trim($input['code_verifier']) : '';

        if ($grantType !== 'authorization_code') {
            $this->jsonResponse(['success' => false, 'error' => 'unsupported_grant_type'], 400);
        }

        if ($code === '' || $redirectUri === '' || $codeVerifier === '' || !Auth::isAllowedOAuthRedirectUri($redirectUri)) {
            $this->jsonResponse(['success' => false, 'error' => 'invalid_request'], 400);
        }

        $grant = OAuthAuthCode::consume($code, $redirectUri, $codeVerifier);
        if (!$grant) {
            $this->jsonResponse(['success' => false, 'error' => 'invalid_grant'], 400);
        }

        $userId = (int)$grant['user_id'];
        $deviceName = (string)$grant['device_name'];

        // Rotate any existing token for this device and mint a fresh permanent Bearer token
        ApiToken::deleteByDeviceName($userId, $deviceName);
        $token = ApiToken::create($userId, $deviceName);

        if (!$token) {
            $this->jsonResponse(['success' => false, 'error' => 'server_error'], 500);
        }

        $this->jsonResponse([
            'success' => true,
            'access_token' => $token,
            'token_type' => 'Bearer',
            'device_name' => $deviceName,
        ]);
    }
}
