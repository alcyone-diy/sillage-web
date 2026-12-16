<?php
namespace App\Utils;

/**
 * Sliding-window rate limiter backed by the rate_limits table.
 *
 * Each counted hit is one row that expires `window` seconds after the hit; a limit is
 * exceeded when a bucket holds `max` unexpired rows. Expired rows are deleted on every
 * check, so client data (hashed IPs, emails) is kept only as long as it is needed.
 *
 * Buckets are HMAC-SHA256 of "<action>|<key>" keyed with a secret (see secret(): generated
 * automatically in data/, or RATE_LIMIT_SECRET if configured): a plain hash would not protect
 * IPv4 addresses, whose ~4 billion values are trivially brute-forced.
 *
 * Check-then-hit is not atomic: two concurrent requests may both pass the check.
 * That small overshoot is acceptable for brute-force and abuse throttling.
 */
class RateLimiter {
    /**
     * action => [max hits, window in seconds]. The window is also how long each row is kept.
     */
    public const LIMITS = [
        'login_ip'            => [5, 15 * 60],   // failed password logins per client IP
        'login_account'       => [10, 15 * 60],  // failed password logins per targeted email
        'register_ip'         => [5, 60 * 60],   // registration attempts per client IP
        'passkey_login_ip'    => [10, 15 * 60],  // failed passkey logins per client IP
        'barcode_lookup_user' => [120, 60 * 60], // OpenFoodFacts lookups per user (each may take up to 9 s)
        'coowner_add_user'    => [20, 60 * 60],  // co-owner additions per user (throttles account enumeration)
        'delete_account_user' => [5, 15 * 60],   // failed password checks on account deletion per user
    ];

    public const MIN_SECRET_LENGTH = 32;

    public static function isValidSecret(mixed $secret): bool {
        return is_string($secret) && strlen($secret) >= self::MIN_SECRET_LENGTH;
    }

    /** File name, inside DATA_PATH, of the automatically generated HMAC key. */
    public const SECRET_FILE = 'rate_limit_secret';

    private static ?string $cachedSecret = null;

    /**
     * Returns the HMAC key. A valid RATE_LIMIT_SECRET from src/config.local.php wins (existing
     * installs keep their key); otherwise the key is generated once and kept in data/, so a
     * deployment can no longer break logins by forgetting to configure it (as on 2026-12-09).
     */
    private static function secret(): string {
        if (self::$cachedSecret !== null) {
            return self::$cachedSecret;
        }
        if (defined('RATE_LIMIT_SECRET')) {
            if (self::isValidSecret(RATE_LIMIT_SECRET)) {
                return self::$cachedSecret = RATE_LIMIT_SECRET;
            }
            // A bad override must not take the site down: log it and use the generated key instead
            error_log('RateLimiter: RATE_LIMIT_SECRET in src/config.local.php is shorter than '
                . self::MIN_SECRET_LENGTH . ' characters and is ignored; using the generated key in data/.');
        }
        return self::$cachedSecret = self::loadOrCreateSecretFile(DATA_PATH . '/' . self::SECRET_FILE);
    }

    /**
     * Reads the key file, creating it with a fresh random key if it does not exist yet.
     *
     * Creation is atomic even under concurrent first requests: the key is fully written to a
     * temporary file, then hard-linked to its final name. link() fails if another request won
     * the race, in which case its (complete) key is read instead, so all requests share one key.
     *
     * Still fails closed when the key cannot be stored (unwritable data/, which would also break
     * GPX uploads) or the file is corrupt: never fall back to unkeyed, reversible hashes.
     */
    public static function loadOrCreateSecretFile(string $path): string {
        if (!is_file($path)) {
            $dir = dirname($path);
            // Checked first because tempnam() would otherwise fall back to the system temp dir
            // (with a notice), where the key would not survive.
            $tmp = (is_dir($dir) && is_writable($dir)) ? @tempnam($dir, 'rls_') : false;
            // Belt and braces against that fallback. Real paths are compared because tempnam()
            // resolves symlinks (e.g. /var -> /private/var on macOS).
            if ($tmp === false || realpath(dirname($tmp)) !== realpath($dir)) {
                if ($tmp !== false) {
                    @unlink($tmp);
                }
                error_log("RateLimiter: cannot create the rate-limit key in {$dir} (directory missing or not writable)");
                throw new \RuntimeException('Rate-limit key cannot be created');
            }
            $written = file_put_contents($tmp, bin2hex(random_bytes(32)));
            @chmod($tmp, 0600);
            if ($written !== 64) {
                @unlink($tmp);
                throw new \RuntimeException('Rate-limit key cannot be written');
            }
            // Fails harmlessly if a concurrent request created the file first
            if (!@link($tmp, $path) && !is_file($path)) {
                // Filesystem without hard links: rename() still lands a complete file atomically
                @rename($tmp, $path);
            }
            @unlink($tmp);
        }

        $secret = @file_get_contents($path);
        $secret = is_string($secret) ? trim($secret) : '';
        if (!self::isValidSecret($secret)) {
            error_log("RateLimiter: the rate-limit key in {$path} is unreadable or corrupt; delete the file to regenerate it");
            throw new \RuntimeException('Rate-limit key is invalid');
        }
        return $secret;
    }

    /** Test hook: forget the key resolved earlier in this process. */
    public static function resetSecretCache(): void {
        self::$cachedSecret = null;
    }

    public static function bucket(string $action, string $key): string {
        return hash_hmac('sha256', $action . '|' . $key, self::secret());
    }

    /**
     * @return array{0: int, 1: int} [max hits, window seconds]
     */
    private static function limitFor(string $action): array {
        if (!isset(self::LIMITS[$action])) {
            throw new \InvalidArgumentException("Unknown rate limit action: {$action}");
        }
        return self::LIMITS[$action];
    }

    /**
     * Deletes every row whose window is over (cheap thanks to idx_rate_limits_expires_at).
     */
    public static function purgeExpired(?int $now = null): void {
        Database::getConnection()
            ->prepare('DELETE FROM rate_limits WHERE expires_at <= :now')
            ->execute(['now' => $now ?? time()]);
    }

    public static function tooManyAttempts(string $action, string $key, ?int $now = null): bool {
        [$max] = self::limitFor($action);
        $now = $now ?? time();
        // Purge on every check too, not only on hits: data must not linger while nobody fails
        self::purgeExpired($now);
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = :bucket AND expires_at > :now'
        );
        $stmt->execute(['bucket' => self::bucket($action, $key), 'now' => $now]);
        return (int)$stmt->fetchColumn() >= $max;
    }

    public static function hit(string $action, string $key, ?int $now = null): void {
        [, $window] = self::limitFor($action);
        $now = $now ?? time();
        self::purgeExpired($now);
        Database::getConnection()
            ->prepare('INSERT INTO rate_limits (bucket, expires_at) VALUES (:bucket, :expires_at)')
            ->execute(['bucket' => self::bucket($action, $key), 'expires_at' => $now + $window]);
    }

    /**
     * Counts every call (not only failures): returns false without recording when the limit is reached.
     */
    public static function attempt(string $action, string $key, ?int $now = null): bool {
        if (self::tooManyAttempts($action, $key, $now)) {
            return false;
        }
        self::hit($action, $key, $now);
        return true;
    }

    public static function clear(string $action, string $key): void {
        self::limitFor($action);
        Database::getConnection()
            ->prepare('DELETE FROM rate_limits WHERE bucket = :bucket')
            ->execute(['bucket' => self::bucket($action, $key)]);
    }

    /**
     * Seconds until one slot frees up (value for the Retry-After header), at least 1.
     */
    public static function retryAfter(string $action, string $key, ?int $now = null): int {
        [$max] = self::limitFor($action);
        $now = $now ?? time();
        // All rows of a bucket share the same window, so the max-th latest expiry is the one that frees a slot
        $stmt = Database::getConnection()->prepare(
            'SELECT expires_at FROM rate_limits WHERE bucket = :bucket AND expires_at > :now
             ORDER BY expires_at DESC LIMIT 1 OFFSET :offset'
        );
        $stmt->bindValue('bucket', self::bucket($action, $key));
        $stmt->bindValue('now', $now, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $max - 1, \PDO::PARAM_INT);
        $stmt->execute();
        $expiresAt = $stmt->fetchColumn();
        if ($expiresAt === false) {
            return 1;
        }
        return max(1, (int)$expiresAt - $now);
    }

    /**
     * Normalizes the client IP into a rate-limit key. IPv6 clients are grouped by /64,
     * since one subscriber typically controls a whole /64 and could otherwise rotate
     * addresses to dodge per-IP limits. REMOTE_ADDR is trusted because o2switch's PowerBoost
     * front end already puts the real client IP there (checked on production 2026-12-09:
     * REMOTE_ADDR matched the visitor's IP and X-Real-IP). Revisit this if another proxy
     * (e.g. Cloudflare) is added, or every visitor would share the proxy's IP and limits.
     */
    public static function clientIpKey(?string $ip = null): string {
        $ip = $ip ?? (is_string($_SERVER['REMOTE_ADDR'] ?? null) ? $_SERVER['REMOTE_ADDR'] : '');
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return 'ip:unknown';
        }
        if (strlen($packed) === 4) {
            return 'ip4:' . inet_ntop($packed);
        }
        // IPv4-mapped IPv6 (::ffff:a.b.c.d) is really an IPv4 client
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            return 'ip4:' . inet_ntop(substr($packed, 12));
        }
        return 'ip6:' . inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}
