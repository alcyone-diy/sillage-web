<?php
namespace App\Core;

/**
 * Content-Security-Policy: an allowlist of the origins the pages really load from, and no
 * inline script unless the site itself wrote it.
 *
 * Inline <script> blocks written by the views carry a per-request nonce (see nonce()): the
 * browser runs those and refuses any injected script, which has no way to guess the nonce.
 * Inline event handlers (onclick="...") cannot carry a nonce and are therefore not allowed:
 * attach listeners from a nonce'd block or a .js file instead (forms needing a confirmation
 * use data-confirm, handled in public/js/app.js).
 *
 * Inline styles are still allowed ('unsafe-inline' in style-src): the views use many style=""
 * attributes. They cannot run code, so the remaining risk is limited to page defacement.
 *
 * When adding a CDN, map tile server or widget, add its origin here or the browser will
 * silently block it (check the browser console for "Content-Security-Policy" errors).
 */
class ContentSecurityPolicy {
    private static ?string $nonce = null;

    /**
     * Per-request nonce for inline <script> blocks: <script nonce="<?= ContentSecurityPolicy::nonce() ?>">.
     * Generated once per request so the header and every block of the page share it. Pages must
     * never be cached and served to someone else with a stale nonce: they are not (the session
     * sends Cache-Control: no-store).
     */
    public static function nonce(): string {
        return self::$nonce ??= base64_encode(random_bytes(18));
    }

    /**
     * @param string[] $oauthRedirectUris allowed OAuth redirect URIs (see Auth::allowedOAuthRedirectUris())
     * @param string $nonce nonce allowing the page's own inline <script> blocks (see nonce())
     */
    public static function build(array $oauthRedirectUris, string $nonce): string {
        // CDN sources are pinned to the exact package versions used (paths act as prefixes),
        // since unpkg/jsdelivr would otherwise serve any npm package to an injected <script>.
        $leaflet = 'https://unpkg.com/leaflet@1.9.4/';
        $zxingWasm = 'https://cdn.jsdelivr.net/npm/zxing-wasm@3.1.9/';
        $chartJs = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.7/';
        $turnstile = 'https://challenges.cloudflare.com';

        $directives = [
            'default-src' => ["'self'"],
            // No 'unsafe-inline' or 'unsafe-eval': only nonce'd blocks, pinned scripts, and WASM compilation for zxing-wasm
            'script-src' => ["'self'", "'nonce-" . $nonce . "'", "'wasm-unsafe-eval'", $leaflet, $zxingWasm, $chartJs, $turnstile],
            // Inline event handlers (onclick=...) and javascript: URLs are refused outright
            'script-src-attr' => ["'none'"],
            'style-src' => ["'self'", "'unsafe-inline'", 'https://fonts.googleapis.com', $leaflet],
            'font-src' => ["'self'", 'https://fonts.gstatic.com'],
            // data: for icons embedded by the libraries, OSM tiles for the trip maps
            'img-src' => ["'self'", 'data:', 'https://*.tile.openstreetmap.org', $leaflet],
            // Same-origin API calls plus the pinned zxing-wasm binary (fetched with SRI); OpenFoodFacts is queried server-side
            'connect-src' => ["'self'", $zxingWasm],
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
