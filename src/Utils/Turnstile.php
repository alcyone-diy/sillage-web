<?php
namespace App\Utils;

class Turnstile {
    public static function isEnabled(): bool {
        return defined('TURNSTILE_SITE_KEY') && TURNSTILE_SITE_KEY !== ''
            && defined('TURNSTILE_SECRET_KEY') && TURNSTILE_SECRET_KEY !== '';
    }

    public static function verify(string $token, ?string $remoteIp = null): bool {
        if ($token === '' || !self::isEnabled()) {
            return false;
        }

        $ch = curl_init('https://challenges.cloudflare.com/turnstile/v0/siteverify');
        if ($ch === false) {
            return false;
        }

        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_IPRESOLVE, CURL_IPRESOLVE_V4);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
            'secret' => TURNSTILE_SECRET_KEY,
            'response' => $token,
            'remoteip' => $remoteIp ?? ($_SERVER['REMOTE_ADDR'] ?? ''),
        ]));
        $verifyResponse = curl_exec($ch);
        curl_close($ch);

        if (!is_string($verifyResponse)) {
            return false;
        }

        $responseData = json_decode($verifyResponse);
        return (bool)($responseData && !empty($responseData->success));
    }
}
