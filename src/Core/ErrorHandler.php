<?php
namespace App\Core;

/**
 * Last line of defense for web requests: turns any uncaught exception into a clean
 * HTTP 500 (JSON on API routes, a minimal HTML page elsewhere) and keeps the details
 * in the server error log only.
 *
 * Without it, an uncaught exception is printed by PHP as an HTML fatal error. That broke
 * JSON clients (e.g. the passkey login: "Unexpected token '<'") and, with display_errors
 * on, exposed file paths and stack traces to any visitor.
 *
 * Self-contained on purpose (no Translator, no views, no database): it must keep working
 * when the failure comes from configuration, the database or the autoloader.
 */
class ErrorHandler {
    public const JSON_MESSAGE = 'Internal server error. / Erreur interne du serveur.';

    /**
     * Installs the handler and, outside local development, hides PHP warnings and errors
     * from responses (they are still logged). Local development keeps them visible.
     */
    public static function register(bool $isLocalDevelopment): void {
        if (!$isLocalDevelopment) {
            ini_set('display_errors', '0');
            ini_set('log_errors', '1');
        }
        set_exception_handler([self::class, 'handle']);
    }

    /**
     * Same API detection as the router and CSRF middleware: api/ routes, or a client
     * that sent or expects JSON.
     */
    public static function isJsonRequest(string $route, string $accept = '', string $contentType = ''): bool {
        $route = trim($route, '/');
        return $route === 'api'
            || str_starts_with($route, 'api/')
            || str_contains(strtolower($accept), 'application/json')
            || str_contains(strtolower($contentType), 'application/json');
    }

    /**
     * Builds the response without any detail of the exception (kept separate from handle()
     * so tests can check that nothing leaks).
     *
     * @return array{status: int, content_type: string, body: string}
     */
    public static function buildResponse(bool $json): array {
        if ($json) {
            return [
                'status' => 500,
                'content_type' => 'application/json; charset=UTF-8',
                // Same keys as the existing JSON endpoints, whose front-end code displays `error`
                'body' => (string)json_encode(['success' => false, 'ok' => false, 'error' => self::JSON_MESSAGE]),
            ];
        }
        return [
            'status' => 500,
            'content_type' => 'text/html; charset=UTF-8',
            'body' => "<!DOCTYPE html>\n<html lang=\"fr\"><head><meta charset=\"utf-8\"><title>Erreur / Error</title></head><body>"
                . '<p>Une erreur interne est survenue. Veuillez réessayer plus tard.</p>'
                . '<p lang="en">An internal error occurred. Please try again later.</p>'
                . "</body></html>\n",
        ];
    }

    public static function handle(\Throwable $e): void {
        error_log(sprintf(
            "Uncaught %s: %s in %s:%d\n%s",
            get_class($e),
            $e->getMessage(),
            $e->getFile(),
            $e->getLine(),
            $e->getTraceAsString()
        ));

        // Drop any half-rendered page so the error response is not appended to it
        while (ob_get_level() > 0) {
            ob_end_clean();
        }

        $route = (isset($_GET['route']) && is_string($_GET['route'])) ? $_GET['route'] : '';
        $response = self::buildResponse(self::isJsonRequest(
            $route,
            (string)($_SERVER['HTTP_ACCEPT'] ?? ''),
            (string)($_SERVER['CONTENT_TYPE'] ?? '')
        ));

        // If output already started, headers can no longer change: still send the body
        if (!headers_sent()) {
            http_response_code($response['status']);
            header('Content-Type: ' . $response['content_type']);
            header('Cache-Control: no-store');
        }
        echo $response['body'];
    }
}
