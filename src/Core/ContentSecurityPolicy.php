<?php
namespace App\Core;

/**
 * Content-Security-Policy, step 1: an allowlist of the origins the pages really load from.
 *
 * Still allows inline scripts and styles ('unsafe-inline'): the views contain inline <script>
 * blocks, onclick/onsubmit handlers and many style="" attributes. Step 2 is to move that code
 * to files and drop 'unsafe-inline' for scripts, which is what fully blocks injected scripts.
 * Even now, the policy stops pages from loading scripts from or sending data to unknown
 * origins, and blocks plugins, <base> hijacking and foreign form targets.
 *
 * When adding a CDN, map tile server or widget, add its origin here or the browser will
 * silently block it (check the browser console for "Content-Security-Policy" errors).
 */
class ContentSecurityPolicy {
    /**
     * @param string[] $oauthRedirectUris allowed OAuth redirect URIs (see Auth::allowedOAuthRedirectUris())
     */
    public static function build(array $oauthRedirectUris): string {
        // CDN sources are pinned to the exact package versions used (paths act as prefixes),
        // since unpkg/jsdelivr would otherwise serve any npm package to an injected <script>.
        $leaflet = 'https://unpkg.com/leaflet@1.9.4/';
        $qrScanner = 'https://unpkg.com/html5-qrcode@2.3.8/';
        $chartJs = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/';
        $turnstile = 'https://challenges.cloudflare.com';

        $directives = [
            'default-src' => ["'self'"],
            'script-src' => ["'self'", "'unsafe-inline'", $leaflet, $qrScanner, $chartJs, $turnstile],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com', $leaflet],
            'font-src' => ["'self'", 'https://fonts.gstatic.com'],
            // data: for icons embedded by the libraries, OSM tiles for the trip maps
            'img-src' => ["'self'", 'data:', 'https://*.tile.openstreetmap.org', $leaflet],
            // Only same-origin fetch() calls; OpenFoodFacts is queried server-side
            'connect-src' => ["'self'"],
            'frame-src' => [$turnstile],
            // The barcode scanner plays the camera stream in a <video>
            'media-src' => ["'self'", 'blob:'],
            'worker-src' => ["'self'", 'blob:'],
            'object-src' => ["'none'"],
            'base-uri' => ["'self'"],
            // The OAuth authorize form redirects to the iOS app (sillage://auth/callback): browsers
            // apply form-action to that redirect too, so the allowed redirect targets are listed
            'form-action' => array_merge(["'self'"], self::redirectSources($oauthRedirectUris)),
            // Same rule as the X-Frame-Options: SAMEORIGIN header
            'frame-ancestors' => ["'self'"],
        ];

        $parts = [];
        foreach ($directives as $name => $sources) {
            $parts[] = $name . ' ' . implode(' ', array_unique($sources));
        }
        return implode('; ', $parts);
    }

    /**
     * Turns OAuth redirect URIs into form-action sources: a custom app scheme becomes a
     * scheme-source ("sillage:"), a web URI only its own origin ("https://app.example.com"),
     * never a bare "https:" that would allow posting to any website.
     *
     * @param string[] $uris
     * @return string[]
     */
    public static function redirectSources(array $uris): array {
        $sources = [];
        foreach ($uris as $uri) {
            if (!is_string($uri)) {
                continue;
            }
            $scheme = strtolower((string)parse_url($uri, PHP_URL_SCHEME));
            // Schemes that run code or embed content are never valid app callbacks
            if (
                $scheme === ''
                || !preg_match('/^[a-z][a-z0-9+.-]*$/', $scheme)
                || in_array($scheme, ['javascript', 'vbscript', 'data', 'blob', 'filesystem'], true)
            ) {
                continue;
            }
            if (in_array($scheme, ['http', 'https'], true)) {
                $host = strtolower((string)parse_url($uri, PHP_URL_HOST));
                if ($host === '' || !preg_match('/^[a-z0-9.-]+$/', $host)) {
                    continue;
                }
                $port = parse_url($uri, PHP_URL_PORT);
                $sources[] = $scheme . '://' . $host . ($port ? ':' . (int)$port : '');
            } else {
                $sources[] = $scheme . ':';
            }
        }
        return array_values(array_unique($sources));
    }
}
