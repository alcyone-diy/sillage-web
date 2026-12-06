<?php
namespace App\Models;

use App\Utils\Database;
use PDO;

class OAuthAuthCode {
    public const TTL_SECONDS = 60;

    public static function hash(string $plainCode): string {
        return 'sha256:' . hash('sha256', $plainCode);
    }

    /**
     * Validates an RFC 7636 S256 code_challenge (exact 43-char base64url SHA-256 digest without padding).
     */
    public static function isValidCodeChallenge(string $challenge): bool {
        return (bool)preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge);
    }

    /**
     * Validates an RFC 7636 §4.1 code_verifier (43-128 unreserved ASCII chars).
     */
    public static function isValidCodeVerifier(string $verifier): bool {
        return (bool)preg_match('/^[A-Za-z0-9\-._~]{43,128}$/', $verifier);
    }

    /**
     * Computes the RFC 7636 S256 code_challenge from a code_verifier.
     */
    public static function computeS256Challenge(string $verifier): string {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * Creates a short-lived, single-use authorization code bound to a PKCE S256 challenge.
     * Returns the plaintext code (only shown once in the callback redirect).
     */
    public static function create(
        int $userId,
        string $deviceName,
        string $redirectUri,
        string $codeChallenge,
        int $ttlSeconds = self::TTL_SECONDS
    ): ?string {
        if (!self::isValidCodeChallenge($codeChallenge) || $ttlSeconds <= 0) {
            return null;
        }

        $pdo = Database::getConnection();
        self::purgeExpired($pdo);

        $plainCode = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $codeHash = self::hash($plainCode);
        $expiresAt = gmdate('Y-m-d H:i:s', time() + $ttlSeconds);

        $stmt = $pdo->prepare('
            INSERT INTO oauth_auth_codes (code_hash, user_id, device_name, redirect_uri, code_challenge, code_challenge_method, expires_at)
            VALUES (:code_hash, :user_id, :device_name, :redirect_uri, :code_challenge, :method, :expires_at)
        ');
        $ok = $stmt->execute([
            'code_hash' => $codeHash,
            'user_id' => $userId,
            'device_name' => $deviceName,
            'redirect_uri' => $redirectUri,
            'code_challenge' => $codeChallenge,
            'method' => 'S256',
            'expires_at' => $expiresAt,
        ]);

        return $ok ? $plainCode : null;
    }

    /**
     * Atomically consumes an authorization code and verifies redirect_uri + PKCE S256 code_verifier.
     * Any matching code is immediately burned even if verification fails (prevents replay / brute-force).
     *
     * @return array{user_id: int, device_name: string}|null
     */
    public static function consume(string $plainCode, string $redirectUri, string $codeVerifier): ?array {
        $plainCode = trim($plainCode);
        if ($plainCode === '' || !self::isValidCodeVerifier($codeVerifier)) {
            return null;
        }

        $pdo = Database::getConnection();
        $codeHash = self::hash($plainCode);
        $now = gmdate('Y-m-d H:i:s');

        $inTx = false;
        try {
            $pdo->exec('BEGIN IMMEDIATE');
            $inTx = true;
            $stmt = $pdo->prepare('
                SELECT id, user_id, device_name, redirect_uri, code_challenge, code_challenge_method, expires_at, used_at
                FROM oauth_auth_codes
                WHERE code_hash = :code_hash
                LIMIT 1
            ');
            $stmt->execute(['code_hash' => $codeHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!$row || $row['used_at'] !== null) {
                $pdo->exec('COMMIT');
                $inTx = false;
                return null;
            }

            // Burn the code atomically so it can never be replayed
            $burn = $pdo->prepare('
                UPDATE oauth_auth_codes
                SET used_at = :now
                WHERE id = :id AND used_at IS NULL
            ');
            $burn->execute(['now' => $now, 'id' => (int)$row['id']]);
            if ($burn->rowCount() !== 1) {
                $pdo->exec('COMMIT');
                $inTx = false;
                return null;
            }

            $pdo->exec('COMMIT');
            $inTx = false;
        } catch (\Throwable $e) {
            if ($inTx) {
                try {
                    $pdo->exec('ROLLBACK');
                } catch (\Throwable $_) {
                }
            }
            return null;
        }

        // Check expiration, redirect_uri binding, and PKCE S256 verifier
        if ((string)$row['expires_at'] <= $now) {
            return null;
        }
        if ((string)$row['code_challenge_method'] !== 'S256') {
            return null;
        }
        if (!hash_equals((string)$row['redirect_uri'], $redirectUri)) {
            return null;
        }

        $computedChallenge = self::computeS256Challenge($codeVerifier);
        if (!hash_equals((string)$row['code_challenge'], $computedChallenge)) {
            return null;
        }

        return [
            'user_id' => (int)$row['user_id'],
            'device_name' => (string)$row['device_name'],
        ];
    }

    public static function purgeExpired(?PDO $pdo = null): void {
        $pdo = $pdo ?? Database::getConnection();
        $cutoff = gmdate('Y-m-d H:i:s', time() - 300);
        $stmt = $pdo->prepare('DELETE FROM oauth_auth_codes WHERE expires_at < :cutoff OR used_at IS NOT NULL');
        $stmt->execute(['cutoff' => $cutoff]);
    }
}
