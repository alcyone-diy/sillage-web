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

// Base URL (if needed to force absolute links in templates, 
// although ideally .htaccess makes relative paths like 'css/style.css' sufficient).
// If the site is at the root of the domain, leave empty or '/'
// If the site is in a subfolder not managed by a VirtualHost, define e.g.: '/journaldebord'
define('BASE_URL', '/gpx'); 

// Load local configuration overrides (secrets, API keys) if available
if (file_exists(__DIR__ . '/config.local.php')) {
    require_once __DIR__ . '/config.local.php';
}

// Cloudflare Turnstile (Fallbacks if not defined in config.local.php)
if (!defined('TURNSTILE_SITE_KEY')) define('TURNSTILE_SITE_KEY', '');
if (!defined('TURNSTILE_SECRET_KEY')) define('TURNSTILE_SECRET_KEY', '');

// Load Composer autoloader
if (file_exists(BASE_PATH . '/vendor/autoload.php')) {
    require_once BASE_PATH . '/vendor/autoload.php';
}

// WebAuthn Configuration
define('WEBAUTHN_RP_NAME', 'Sillage');
// RP_ID should be the domain of the site. For localhost testing, use 'localhost'.
// We attempt to determine it automatically.
define('WEBAUTHN_RP_ID', $_SERVER['HTTP_HOST'] ?? 'localhost');
