<?php
namespace App\Core;

use App\Models\User;

class Auth {
    public static function currentUserId(): ?int {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }

    public static function isAdmin(?int $userId = null): bool {
        $uid = $userId ?? self::currentUserId();
        if ($uid === null) {
            return false;
        }
        $user = User::findById($uid);
        return $user !== null && $user->isAdmin();
    }

    /**
     * Ensures the visitor is authenticated and still exists in the database.
     * Redirects to login (or returns 401 JSON when $json is true) otherwise.
     */
    public static function requireUser(bool $json = false): int {
        $userId = self::currentUserId();
        if ($userId !== null) {
            $user = User::findById($userId);
            if ($user) {
                return $user->id;
            }
            unset($_SESSION['user_id'], $_SESSION['username']);
        }

        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => 'Unauthorized']);
            exit;
        }

        header('Location: ?route=login');
        exit;
    }

    public static function requireAdmin(bool $json = false): int {
        $userId = self::requireUser($json);
        if (!self::isAdmin($userId)) {
            http_response_code(403);
            if ($json) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Forbidden: Admin access only.']);
                exit;
            }
            require SRC_PATH . '/Views/403.php';
            exit;
        }
        return $userId;
    }

    /**
     * Restricts post-login redirects to safe local paths to prevent open redirects.
     */
    public static function sanitizeLocalRedirect(?string $redirect, string $fallback = '?route=dashboard'): string {
        if ($redirect === null) {
            return $fallback;
        }
        $redirect = trim($redirect);
        if ($redirect === '' || preg_match('/[\r\n]/', $redirect)) {
            return $fallback;
        }
        // Allow query-only local routes like "?route=dashboard"
        if (str_starts_with($redirect, '?')) {
            return $redirect;
        }
        // Allow root-relative paths like "/trip?id=1", but reject protocol-relative "//evil.com"
        if (str_starts_with($redirect, '/') && !str_starts_with($redirect, '//')) {
            return $redirect;
        }
        return $fallback;
    }

    /**
     * Validates external user-provided URLs (Trip links): allows only http:// and https://.
     */
    public static function sanitizeExternalUrl(?string $url): ?string {
        if ($url === null) {
            return null;
        }
        $url = trim($url);
        if ($url === '') {
            return null;
        }
        $scheme = strtolower((string)parse_url($url, PHP_URL_SCHEME));
        if (!in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return null;
        }
        return $url;
    }

    /**
     * Validates OAuth-like redirect_uri for the native iOS app (strict custom scheme allowlist).
     */
    public static function isAllowedOAuthRedirectUri(string $uri): bool {
        $uri = trim($uri);
        if ($uri === '' || preg_match('/[\r\n]/', $uri)) {
            return false;
        }
        $scheme = strtolower((string)parse_url($uri, PHP_URL_SCHEME));
        $allowedSchemes = defined('ALLOWED_OAUTH_SCHEMES') && is_array(ALLOWED_OAUTH_SCHEMES)
            ? ALLOWED_OAUTH_SCHEMES
            : ['sillage'];
        return in_array($scheme, $allowedSchemes, true);
    }
}
