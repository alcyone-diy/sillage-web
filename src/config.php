<?php
/**
 * Global application configuration
 */

// Define absolute project paths
define('BASE_PATH', dirname(__DIR__));
define('SRC_PATH', BASE_PATH . '/src');
define('PUBLIC_PATH', BASE_PATH . '/public');

// Application Data (outside public web root for security)
define('DATA_PATH', BASE_PATH . '/data');
define('GPX_PATH', DATA_PATH . '/trips');

// Database
define('DB_PATH', BASE_PATH . '/db/journal.sqlite');
define('SCHEMA_PATH', BASE_PATH . '/db/schema.sql');
define('MIGRATIONS_PATH', BASE_PATH . '/db/migrations');

// Session Configuration
define('SESSION_LIFETIME', 30 * 24 * 60 * 60); // 30 days in seconds

// GPX Parsing Settings (Intervals in seconds)
define('STATS_CALC_INTERVAL', 300); // 5 minutes for speed/distance calculations
define('MAP_POINT_INTERVAL', 60);   // 1 minute for map rendering points

// Path prefix of the site, prepended to CSS/JS/image URLs and to the /support redirect.
// Leave empty if the site is at the root of the domain (not '/', which would yield '//css/...').
// If the site is in a subfolder not managed by a VirtualHost, define e.g.: '/journaldebord'
define('BASE_URL', ''); 

// Load local configuration overrides (secrets, API keys) if available
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Cloudflare Turnstile (Fallbacks if not defined in config.local.php)
if (!defined('TURNSTILE_SITE_KEY')) define('TURNSTILE_SITE_KEY', '');
if (!defined('TURNSTILE_SECRET_KEY')) define('TURNSTILE_SECRET_KEY', '');

// Contact Email (Defined in config.local.php; empty fallback so nothing sensitive is hardcoded in Git)
if (!defined('ADMIN_EMAIL')) define('ADMIN_EMAIL', '');

// Hosting Provider details displayed on /legal (Defined in config.local.php so the repo stays host-agnostic)
if (!defined('HOST_NAME')) define('HOST_NAME', '');
if (!defined('HOST_DETAILS')) define('HOST_DETAILS', '');
if (!defined('HOST_ADDRESS')) define('HOST_ADDRESS', '');
if (!defined('HOST_PHONE')) define('HOST_PHONE', '');
if (!defined('HOST_WEBSITE')) define('HOST_WEBSITE', '');

// Load Composer autoloader
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
}

// Site Domain (bare domain without scheme or port, e.g. 'example.com', set in src/config.local.php or env).
// Never derive it from the untrusted HTTP_HOST header.
if (!defined('SITE_DOMAIN')) {
    $envDomain = getenv('SITE_DOMAIN');
    if (is_string($envDomain) && trim($envDomain) !== '') {
        define('SITE_DOMAIN', strtolower(trim($envDomain)));
    } else {
        $serverName = is_string($_SERVER['SERVER_NAME'] ?? null) ? strtolower(trim($_SERVER['SERVER_NAME'])) : '';
        $remoteAddr = is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '';
        $isLocal = PHP_SAPI === 'cli'
            || (in_array($remoteAddr, ['127.0.0.1', '::1'], true)
                && in_array($serverName, ['localhost', '127.0.0.1', '::1'], true));
        define('SITE_DOMAIN', $isLocal ? 'localhost' : '');
    }
}

// WebAuthn Configuration
if (!defined('WEBAUTHN_RP_NAME')) {
    define('WEBAUTHN_RP_NAME', 'Sillage');
}
// RP_ID defaults to SITE_DOMAIN, and can be overridden independently in src/config.local.php or env.
if (!defined('WEBAUTHN_RP_ID')) {
    $envRpId = getenv('WEBAUTHN_RP_ID');
    if (is_string($envRpId) && trim($envRpId) !== '') {
        define('WEBAUTHN_RP_ID', strtolower(trim($envRpId)));
    } else {
        define('WEBAUTHN_RP_ID', SITE_DOMAIN);
    }
}
