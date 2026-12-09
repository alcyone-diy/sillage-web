<?php
namespace App\Utils;

/**
 * Sliding-window rate limiter backed by the rate_limits table.
 *
 * Each counted hit is one row; a limit is exceeded when a bucket holds `max` hits
 * within the last `window` seconds. Buckets are SHA-256 hashes of "<action>|<key>",
 * so IP addresses and emails are never stored in clear.
 *
 * Check-then-hit is not atomic: two concurrent requests may both pass the check.
 * That small overshoot is acceptable for brute-force and abuse throttling.
 */
class RateLimiter {
    /**
     * action => [max hits, window in seconds]. Windows must stay below RETENTION_SECONDS.
     */
    public const LIMITS = [
        'login_ip'            => [5, 15 * 60],   // failed password logins per client IP
        'login_account'       => [10, 15 * 60],  // failed password logins per targeted email
        'register_ip'         => [5, 60 * 60],   // registration attempts per client IP
        'passkey_login_ip'    => [10, 15 * 60],  // failed passkey logins per client IP
        'barcode_lookup_user' => [120, 60 * 60], // OpenFoodFacts lookups per user (each may take up to 9 s)
        'coowner_add_user'    => [20, 60 * 60],  // co-owner additions per user (throttles account enumeration)
    ];

    /** Rows older than this are purged; must stay above the longest window in LIMITS. */
    public const RETENTION_SECONDS = 24 * 60 * 60;

    public static function bucket(string $action, string $key): string {
        return hash('sha256', $action . '|' . $key);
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

    public static function tooManyAttempts(string $action, string $key, ?int $now = null): bool {
        [$max, $window] = self::limitFor($action);
        $now = $now ?? time();
        $stmt = Database::getConnection()->prepare(
            'SELECT COUNT(*) FROM rate_limits WHERE bucket = :bucket AND hit_at > :since'
        );
        $stmt->execute(['bucket' => self::bucket($action, $key), 'since' => $now - $window]);
        return (int)$stmt->fetchColumn() >= $max;
    }

    /**
     * Records one hit and purges expired rows (cheap thanks to idx_rate_limits_hit_at).
     */
    public static function hit(string $action, string $key, ?int $now = null): void {
        self::limitFor($action);
        $now = $now ?? time();
        $pdo = Database::getConnection();
        $pdo->prepare('INSERT INTO rate_limits (bucket, hit_at) VALUES (:bucket, :hit_at)')
            ->execute(['bucket' => self::bucket($action, $key), 'hit_at' => $now]);
        $pdo->prepare('DELETE FROM rate_limits WHERE hit_at < :cutoff')
            ->execute(['cutoff' => $now - self::RETENTION_SECONDS]);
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
        [$max, $window] = self::limitFor($action);
        $now = $now ?? time();
        // The max-th most recent hit in the window is the one whose expiry frees a slot
        $stmt = Database::getConnection()->prepare(
            'SELECT hit_at FROM rate_limits WHERE bucket = :bucket AND hit_at > :since
             ORDER BY hit_at DESC LIMIT 1 OFFSET :offset'
        );
        $stmt->bindValue('bucket', self::bucket($action, $key));
        $stmt->bindValue('since', $now - $window, \PDO::PARAM_INT);
        $stmt->bindValue('offset', $max - 1, \PDO::PARAM_INT);
        $stmt->execute();
        $hitAt = $stmt->fetchColumn();
        if ($hitAt === false) {
            return 1;
        }
        return max(1, (int)$hitAt + $window - $now);
    }

    /**
     * Normalizes the client IP into a rate-limit key. IPv6 clients are grouped by /64,
     * since one subscriber typically controls a whole /64 and could otherwise rotate
     * addresses to dodge per-IP limits. REMOTE_ADDR is trusted because the site is not
     * behind a reverse proxy; revisit this if one (e.g. Cloudflare) is added.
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
