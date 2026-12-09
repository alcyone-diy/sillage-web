<?php
namespace App\Utils;

/**
 * Sliding-window rate limiter backed by the rate_limits table.
 *
 * Each counted hit is one row that expires `window` seconds after the hit; a limit is
 * exceeded when a bucket holds `max` unexpired rows. Expired rows are deleted on every
 * check, so client data (hashed IPs, emails) is kept only as long as it is needed.
 *
 * Buckets are HMAC-SHA256 of "<action>|<key>" keyed with RATE_LIMIT_SECRET: a plain hash
 * would not protect IPv4 addresses, whose ~4 billion values are trivially brute-forced.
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
    ];

    public const MIN_SECRET_LENGTH = 32;

    public static function isValidSecret(mixed $secret): bool {
        return is_string($secret) && strlen($secret) >= self::MIN_SECRET_LENGTH;
    }

    /**
     * Fails closed: without a proper secret the hashes would be reversible, so refuse to run
     * rather than silently storing weakly protected IPs. install.sh generates the secret.
     */
    private static function secret(): string {
        $secret = defined('RATE_LIMIT_SECRET') ? RATE_LIMIT_SECRET : null;
        if (!self::isValidSecret($secret)) {
            error_log('RateLimiter: RATE_LIMIT_SECRET must be defined in src/config.local.php (at least '
                . self::MIN_SECRET_LENGTH . ' characters, e.g. openssl rand -hex 32)');
            throw new \RuntimeException('RATE_LIMIT_SECRET is not configured');
        }
        return $secret;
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
