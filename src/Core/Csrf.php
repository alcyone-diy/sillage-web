<?php
namespace App\Core;

class Csrf {
    private const SESSION_KEY = 'csrf_token';

    public static function token(): string {
        if (empty($_SESSION[self::SESSION_KEY]) || !is_string($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }
        return $_SESSION[self::SESSION_KEY];
    }

    public static function field(): string {
        return '<input type="hidden" name="_csrf" value="' . htmlspecialchars(self::token(), ENT_QUOTES, 'UTF-8') . '">';
    }

    public static function fromRequest(): ?string {
        if (isset($_POST['_csrf']) && is_string($_POST['_csrf']) && $_POST['_csrf'] !== '') {
            return $_POST['_csrf'];
        }
        if (isset($_SERVER['HTTP_X_CSRF_TOKEN']) && is_string($_SERVER['HTTP_X_CSRF_TOKEN']) && $_SERVER['HTTP_X_CSRF_TOKEN'] !== '') {
            return $_SERVER['HTTP_X_CSRF_TOKEN'];
        }
        return null;
    }

    public static function verify(?string $providedToken): bool {
        if ($providedToken === null || $providedToken === '') {
            return false;
        }
        return hash_equals(self::token(), $providedToken);
    }

    /**
     * Router middleware that protects state-changing web requests against CSRF.
     * Stateless Bearer-token API endpoints are exempted.
     *
     * @param string[] $exemptRoutes
     */
    public static function middleware(array $exemptRoutes = []): callable {
        return function (string $path, string $method) use ($exemptRoutes): bool {
            if (!in_array($method, ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
                return true;
            }
            if (in_array($path, $exemptRoutes, true)) {
                return true;
            }
            if (self::verify(self::fromRequest())) {
                return true;
            }

            http_response_code(403);
            $isJsonRequest = str_starts_with($path, 'api/')
                || str_contains(strtolower($_SERVER['HTTP_ACCEPT'] ?? ''), 'application/json')
                || str_contains(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json');

            if ($isJsonRequest) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Invalid or missing CSRF token.']);
                return false;
            }

            echo 'Invalid or missing CSRF token. Please refresh the page and try again.';
            return false;
        };
    }
}
