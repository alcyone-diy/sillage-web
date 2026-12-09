<?php
namespace App\Core;

use App\Models\User;

class Auth {
    public const MIN_PASSWORD_LENGTH = 8;
    public const MIN_USERNAME_LENGTH = 2;
    public const MAX_USERNAME_LENGTH = 64;

    private static function utf8Length(string $value): int {
        $count = preg_match_all('/./us', $value);
        return ($count === false) ? strlen($value) : $count;
    }

    /**
     * Validates registration inputs and returns an i18n error key, or null if valid.
     */
    public static function validateRegistration(string $username, string $email, string $password): ?string {
        $username = trim($username);
        $email = trim($email);

        if ($username === '' || $email === '' || $password === '') {
            return 'fields_required';
        }
        $uLen = self::utf8Length($username);
        if ($uLen < self::MIN_USERNAME_LENGTH || $uLen > self::MAX_USERNAME_LENGTH) {
            return 'username_invalid_length';
        }
        // Same rule as validateUsername(): '@' is reserved for emails so a username can never
        // be mistaken for someone else's email (see User::findByUsernameOrEmail)
        if (str_contains($username, '@')) {
            return 'username_invalid_chars';
        }
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return 'invalid_email';
        }
        if (self::utf8Length($password) < self::MIN_PASSWORD_LENGTH) {
            return 'password_too_short';
        }
        return null;
    }

    public static function validateUsername(string $username): ?string {
        $username = trim($username);
        if ($username === '') {
            return 'username_required';
        }
        $uLen = self::utf8Length($username);
        if ($uLen < self::MIN_USERNAME_LENGTH || $uLen > self::MAX_USERNAME_LENGTH) {
            return 'username_invalid_length';
        }
        // '@' is reserved for emails so a username can never be mistaken for someone else's email
        if (str_contains($username, '@')) {
            return 'username_invalid_chars';
        }
        return null;
    }

    public static function validatePassword(string $password): ?string {
        if (self::utf8Length($password) < self::MIN_PASSWORD_LENGTH) {
            return 'password_too_short';
        }
        return null;
    }

    /**
     * Returns a UTF-8-safe uppercase initial for avatar badges (works with or without mbstring).
     */
    public static function avatarInitial(string $name): string {
        $trimmed = trim($name);
        if ($trimmed === '') {
            return '?';
        }
        if (function_exists('mb_substr')) {
            return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
        }
        $first = preg_match('/^./u', $trimmed, $matches) ? $matches[0] : substr($trimmed, 0, 1);
        return strtr(strtoupper($first), [
            'à' => 'À', 'á' => 'Á', 'â' => 'Â', 'ã' => 'Ã', 'ä' => 'Ä', 'å' => 'Å',
            'æ' => 'Æ', 'ç' => 'Ç', 'è' => 'È', 'é' => 'É', 'ê' => 'Ê', 'ë' => 'Ë',
            'ì' => 'Ì', 'í' => 'Í', 'î' => 'Î', 'ï' => 'Ï', 'ñ' => 'Ñ',
            'ò' => 'Ò', 'ó' => 'Ó', 'ô' => 'Ô', 'õ' => 'Õ', 'ö' => 'Ö', 'œ' => 'Œ',
            'ù' => 'Ù', 'ú' => 'Ú', 'û' => 'Û', 'ü' => 'Ü', 'ý' => 'Ý', 'ÿ' => 'Ÿ',
        ]);
    }

    /**
     * Reads the user ID straight from the session without a database check: this is only
     * safe because public/index.php runs validateSession() before any route is dispatched.
     */
    public static function currentUserId(): ?int {
        return isset($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    }

    /**
     * Single entry point for signing a user in (password, registration, passkey):
     * rotates the session ID and binds the session to the account's session_version.
     */
    public static function startSession(User $user): void {
        // No active session under the CLI test runner: regenerating would emit a warning
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['user_id'] = $user->id;
        $_SESSION['username'] = $user->username;
        $_SESSION['session_version'] = $user->session_version;
    }

    /**
     * Runs on every request: drops the authenticated state when the account no longer
     * exists or its session_version changed (password change / sign-out everywhere).
     * Sessions created before session_version existed carry no version and are dropped too.
     */
    public static function validateSession(): void {
        if (!isset($_SESSION['user_id'])) {
            return;
        }
        $user = User::findById((int)$_SESSION['user_id']);
        $sessionVersion = $_SESSION['session_version'] ?? null;
        if ($user !== null && is_int($sessionVersion) && $sessionVersion === $user->session_version) {
            return;
        }
        self::clearSession();
    }

    /**
     * Wipes all session data except the UI language and rotates the session ID.
     */
    public static function clearSession(): void {
        $lang = $_SESSION['lang'] ?? null;
        $_SESSION = [];
        if (is_string($lang)) {
            $_SESSION['lang'] = $lang;
        }
        // New ID so the old (possibly stolen) session cookie cannot be reused; skipped under CLI
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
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

        header('Location: ' . self::buildLoginRedirectUrl());
        exit;
    }

    /**
     * Builds the login URL preserving the current GET route as a safe ?redirect= target.
     */
    public static function buildLoginRedirectUrl(?string $requestMethod = null, ?string $queryString = null): string {
        $method = strtoupper((string)($requestMethod ?? ($_SERVER['REQUEST_METHOD'] ?? 'GET')));
        if ($method !== 'GET') {
            return '?route=login';
        }
        $qs = trim((string)($queryString ?? ($_SERVER['QUERY_STRING'] ?? '')));
        if ($qs === '') {
            return '?route=login';
        }
        parse_str($qs, $params);
        $route = is_string($params['route'] ?? null) ? trim($params['route']) : '';
        if ($route === '' || in_array($route, ['login', 'logout', 'home'], true) || str_starts_with($route, 'auth/')) {
            return '?route=login';
        }
        $target = self::sanitizeLocalRedirect('?' . $qs, '');
        if ($target === '') {
            return '?route=login';
        }
        return '?route=login&redirect=' . rawurlencode($target);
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
        if ($redirect === '' || preg_match('/[\x00-\x1f\\\\]/', $redirect)) {
            return $fallback;
        }
        // Allow query-only local routes like "?route=dashboard"
        if (str_starts_with($redirect, '?')) {
            return $redirect;
        }
        // Allow root-relative paths like "/trip?id=1", rejecting protocol-relative "//evil.com" or host-bearing URLs
        if (
            str_starts_with($redirect, '/')
            && !str_starts_with($redirect, '//')
            && parse_url($redirect, PHP_URL_HOST) === null
            && parse_url($redirect, PHP_URL_SCHEME) === null
        ) {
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
     * Validates OAuth 2.0 redirect_uri against an exact allowlist (scheme + host + path, no fragment/query/userinfo).
     */
    public static function isAllowedOAuthRedirectUri(string $uri): bool {
        $uri = trim($uri);
        if ($uri === '' || preg_match('/[\x00-\x1f\x7f#]/', $uri)) {
            return false;
        }
        return in_array($uri, self::allowedOAuthRedirectUris(), true);
    }

    /**
     * OAuth redirect_uri allowlist (overridable in src/config.local.php). Also feeds the CSP
     * form-action directive, which must let the authorize form redirect to these app schemes.
     *
     * @return string[]
     */
    public static function allowedOAuthRedirectUris(): array {
        return defined('ALLOWED_OAUTH_REDIRECT_URIS') && is_array(ALLOWED_OAUTH_REDIRECT_URIS)
            ? ALLOWED_OAUTH_REDIRECT_URIS
            : ['sillage://auth/callback'];
    }
}
