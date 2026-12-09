<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\User;
use App\Utils\Database;
use App\Utils\RateLimiter;

class PasskeyController {
    private $webAuthn;

    public static function isValidRpId(string $rpId): bool {
        if ($rpId === '' || strlen($rpId) > 253) {
            return false;
        }
        return (bool)preg_match('/^[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?(?:\.[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?)*$/', $rpId);
    }

    public function __construct() {
        if (!class_exists('\lbuchs\WebAuthn\WebAuthn')) {
            $this->jsonError('WebAuthn library not installed', 500);
        }
        $rpId = defined('WEBAUTHN_RP_ID') ? (string)WEBAUTHN_RP_ID : '';
        if (!self::isValidRpId($rpId)) {
            error_log('WebAuthn disabled: WEBAUTHN_RP_ID must be pinned in src/config.local.php');
            $this->jsonError('Passkey authentication is not configured', 503);
        }
        $this->webAuthn = new \lbuchs\WebAuthn\WebAuthn(WEBAUTHN_RP_NAME, $rpId);
    }

    private function jsonError($message, $code = 400) {
        http_response_code($code);
        header('Content-Type: application/json');
        echo json_encode(['error' => $message]);
        exit;
    }

    /**
     * Writes a WebAuthn/PDO exception to the server error log only: its message can expose
     * library internals, so clients never see it.
     */
    private function logException(\Throwable $e, string $context): void {
        error_log('Passkey ' . $context . ' failed: ' . get_class($e) . ': ' . $e->getMessage());
    }

    /**
     * Logs the exception and answers with a generic, translated message (shown as-is in alerts
     * by login.php and profile.php).
     */
    private function internalError(\Throwable $e, string $context, string $messageKey): never {
        $this->logException($e, $context);
        $this->jsonError(__($messageKey));
    }

    private function jsonSuccess($data) {
        header('Content-Type: application/json');
        echo json_encode($data);
        exit;
    }

    private function readJsonObject(): array {
        $decoded = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($decoded)) {
            $this->jsonError('Invalid JSON payload', 400);
        }
        return $decoded;
    }

    private function decodeBase64Field(array $input, string $key): string {
        $raw = $input[$key] ?? '';
        if (!is_string($raw)) {
            $this->jsonError("Invalid field: {$key}", 400);
        }
        if ($raw === '') {
            return '';
        }
        $decoded = base64_decode($raw, true);
        if ($decoded === false) {
            $this->jsonError("Invalid base64 field: {$key}", 400);
        }
        return $decoded;
    }

    public function apiRegisterChallenge() {
        $authUserId = Auth::requireUser(true);
        $user = User::findById($authUserId);
        if (!$user) {
            $this->jsonError('Unauthorized', 401);
        }

        $userId = (string)$user->id;
        $username = $user->username;

        try {
            // Get already registered keys to prevent re-registering
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("SELECT credential_id FROM user_passkeys WHERE user_id = ?");
            $stmt->execute([$user->id]);
            $existingKeys = $stmt->fetchAll(\PDO::FETCH_COLUMN);

            // Convert existing keys from hex back to binary (skip any malformed entry safely)
            $existingKeysBin = [];
            foreach ($existingKeys as $hexKey) {
                if (is_string($hexKey) && $hexKey !== '') {
                    $bin = @hex2bin($hexKey);
                    if ($bin !== false) {
                        $existingKeysBin[] = $bin;
                    }
                }
            }

            $crossPlatformAttachment = null; // null = both cross-platform and platform

            $createArgs = $this->webAuthn->getCreateArgs(
                $userId,
                $username,
                $username,
                20,
                true,
                'required',
                $crossPlatformAttachment,
                $existingKeysBin
            );

            // Save challenge to session
            $_SESSION['webauthn_challenge'] = $this->webAuthn->getChallenge();

            $this->jsonSuccess($createArgs); // It returns a stdClass already
        } catch (\Throwable $e) {
            $this->internalError($e, 'register challenge', 'passkey_unavailable');
        }
    }

    public function apiRegisterVerify() {
        $authUserId = Auth::requireUser(true);
        if (!isset($_SESSION['webauthn_challenge'])) {
            $this->jsonError('Invalid session state');
        }

        // Consume challenge immediately (single-use even if verification fails)
        $challenge = $_SESSION['webauthn_challenge'];
        unset($_SESSION['webauthn_challenge']);

        $input = $this->readJsonObject();
        $clientDataJSON = $this->decodeBase64Field($input, 'clientDataJSON');
        $attestationObject = $this->decodeBase64Field($input, 'attestationObject');
        $passkeyName = is_string($input['name'] ?? null) ? trim($input['name']) : '';

        // Enforce strict name constraint matching the database schema (NOT NULL, CHECK name <> '')
        if ($passkeyName === '') {
            $this->jsonError('Passkey name is required');
        }

        try {
            // 4th arg is bool $requireUserVerification
            $data = $this->webAuthn->processCreate($clientDataJSON, $attestationObject, $challenge, true, true, false);

            // Save to database
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("INSERT INTO user_passkeys (user_id, credential_id, public_key, user_handle, sign_count, name) VALUES (?, ?, ?, ?, ?, ?)");

            // Credential ID is binary, stored as hex
            $credentialIdHex = bin2hex($data->credentialId);
            $stmt->execute([
                $authUserId,
                $credentialIdHex,
                $data->credentialPublicKey,
                (string)$authUserId,
                $data->signatureCounter ?? 0,
                $passkeyName
            ]);

            $this->jsonSuccess(['success' => true]);

        } catch (\Throwable $e) {
            $this->internalError($e, 'register verify', 'passkey_verification_failed');
        }
    }

    public function apiLoginChallenge() {
        try {
            $getArgs = $this->webAuthn->getGetArgs([], 20, true, true, true, true, true, 'required');
            $_SESSION['webauthn_challenge'] = $this->webAuthn->getChallenge();
            $this->jsonSuccess($getArgs);
        } catch (\Throwable $e) {
            $this->internalError($e, 'login challenge', 'passkey_unavailable');
        }
    }

    /**
     * Rejects a passkey login and counts the failure against the client IP.
     */
    private function failLogin(string $message, int $code = 400): never {
        RateLimiter::hit('passkey_login_ip', RateLimiter::clientIpKey());
        $this->jsonError($message, $code);
    }

    public function apiLoginVerify() {
        // Checked before touching the challenge so a throttled client cannot burn it either
        $ipKey = RateLimiter::clientIpKey();
        if (RateLimiter::tooManyAttempts('passkey_login_ip', $ipKey)) {
            header('Retry-After: ' . RateLimiter::retryAfter('passkey_login_ip', $ipKey));
            $this->jsonError('Too many failed attempts', 429);
        }

        if (!isset($_SESSION['webauthn_challenge'])) {
            $this->jsonError('Invalid session state');
        }

        // Consume challenge immediately (single-use even if verification fails)
        $challenge = $_SESSION['webauthn_challenge'];
        unset($_SESSION['webauthn_challenge']);

        $input = $this->readJsonObject();
        $clientDataJSON = $this->decodeBase64Field($input, 'clientDataJSON');
        $authenticatorData = $this->decodeBase64Field($input, 'authenticatorData');
        $signature = $this->decodeBase64Field($input, 'signature');
        $userHandle = $this->decodeBase64Field($input, 'userHandle');
        $id = $this->decodeBase64Field($input, 'id');

        $credentialIdHex = bin2hex($id);

        try {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("SELECT user_id, public_key, sign_count FROM user_passkeys WHERE credential_id = ?");
            $stmt->execute([$credentialIdHex]);
            $credential = $stmt->fetch(\PDO::FETCH_OBJ);

            if (!$credential) {
                $this->failLogin('Credential not found');
            }

            // userHandle is optional on login depending on resident key. If provided, check it.
            if ($userHandle !== '' && $userHandle !== (string)$credential->user_id) {
                $this->failLogin('User handle mismatch');
            }

            $this->webAuthn->processGet(
                $clientDataJSON,
                $authenticatorData,
                $signature,
                $credential->public_key,
                $challenge,
                $credential->sign_count,
                true // Require user verification (PIN / biometric)
            );

            // Login successful
            $user = User::findById((int)$credential->user_id);
            if (!$user) {
                $this->failLogin('User not found', 404);
            }

            // Persist updated signature counter and last used timestamp
            $newSignCount = method_exists($this->webAuthn, 'getSignatureCounter')
                ? ($this->webAuthn->getSignatureCounter() ?? (int)$credential->sign_count)
                : (int)$credential->sign_count;
            $updateStmt = $pdo->prepare("UPDATE user_passkeys SET last_used_at = CURRENT_TIMESTAMP, sign_count = ? WHERE credential_id = ?");
            $updateStmt->execute([(int)$newSignCount, $credentialIdHex]);

            User::updateLastLogin($user->id);

            Auth::startSession($user);
            $this->jsonSuccess(['success' => true]);

        } catch (\Throwable $e) {
            // Signature / challenge verification failed in the WebAuthn library
            $this->logException($e, 'login verify');
            $this->failLogin(__('passkey_verification_failed'));
        }
    }
}
