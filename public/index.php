<?php
// Application entry point (Front Controller)

// Load configuration (including composer autoloader)
require_once __DIR__ . '/../src/config.php';

// Installed first so that any later failure gives a clean 500 instead of a PHP error page.
// Loaded explicitly because the App autoloader is only registered further down.
// SITE_DOMAIN is 'localhost' only for local development (see config.php): elsewhere,
// PHP warnings/errors are logged but never displayed, whatever the hosting's display_errors.
require_once SRC_PATH . '/Core/ErrorHandler.php';
\App\Core\ErrorHandler::register(SITE_DOMAIN === 'localhost');

// Start session AFTER autoloader so that objects in session are unserialized correctly
// X-Forwarded-Proto is deliberately ignored: any client can forge it, and o2switch's PowerBoost
// front end already sets HTTPS=on / SERVER_PORT=443 itself (checked on production, 2026-12-09).
// Only trust it again behind a proxy you control (e.g. Cloudflare), and only from that proxy's IPs.
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['SERVER_PORT'] ?? null) == 443);

// Baseline HTTP security headers (camera=(self) required for provisions barcode scanner)
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: geolocation=(), microphone=(), camera=(self)');
if ($isHttps) {
    header('Strict-Transport-Security: max-age=31536000');
}

session_set_cookie_params([
    'lifetime' => SESSION_LIFETIME,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
ini_set('session.gc_maxlifetime', (string)SESSION_LIFETIME);
session_start();

// Basic autoloader for classes (App Namespace)
spl_autoload_register(function ($class) {
    $prefix = 'App\\';
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        return;
    }
    $relative_class = substr($class, $len);
    $file = SRC_PATH . '/' . str_replace('\\', '/', $relative_class) . '.php';
    if (file_exists($file)) {
        require $file;
    }
});

// Content-Security-Policy (origin allowlist + nonce for the views' inline scripts): sent here
// rather than with the other security headers above because it needs the autoloader.
// See App\Core\ContentSecurityPolicy.
header('Content-Security-Policy: ' . \App\Core\ContentSecurityPolicy::build(
    \App\Core\Auth::allowedOAuthRedirectUris(),
    \App\Core\ContentSecurityPolicy::nonce()
));

// Initialize database
\App\Utils\Database::initIfNeeded();

// Drop stale authenticated sessions (deleted account or revoked via session_version)
\App\Core\Auth::validateSession();

// Initialize Translator
\App\Utils\Translator::init();

// Global translation helper
function __(string $key): string {
    return \App\Utils\Translator::get($key);
}

// Simple routing based on the 'route' parameter provided by .htaccess
$route = (isset($_GET['route']) && is_string($_GET['route'])) ? trim($_GET['route'], '/') : '';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

// Fallback permanent redirect from legacy /gpx path to root (preserving path & query params)
if ($route === 'gpx' || str_starts_with($route, 'gpx/')) {
    $newPath = '/' . ltrim(substr($route, 3), '/');
    $queryParams = $_GET;
    unset($queryParams['route']);
    $queryString = http_build_query($queryParams);
    $target = $newPath . ($queryString !== '' ? '?' . $queryString : '');
    header('Location: ' . $target, true, 301);
    exit;
}

/** @var \App\Core\Router $router */
$router = require SRC_PATH . '/routes.php';
$router->dispatch($route, $method);
