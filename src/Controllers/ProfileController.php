<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Models\ApiToken;
use App\Models\User;
use App\Models\UserPasskey;
use App\Services\AccountDeletionService;

class ProfileController {
    private int $userId;

    public function __construct() {
        $this->userId = Auth::requireUser();
    }

    public function showProfile(): void {
        $this->renderProfile();
    }

    public function updateProfile(): void {
        $user = User::findById($this->userId);
        if (!$user) {
            Auth::clearSession();
            header('Location: ?route=login');
            exit;
        }

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newUsername = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';

        if (!password_verify($currentPassword, $user->password_hash)) {
            $this->renderProfile(__('invalid_credentials'));
            return;
        }

        $usernameError = Auth::validateUsername($newUsername);
        if ($usernameError !== null) {
            $this->renderProfile(__($usernameError));
            return;
        }

        $passwordHash = $user->password_hash;
        if ($newPassword !== '') {
            $passwordError = Auth::validatePassword($newPassword);
            if ($passwordError !== null) {
                $this->renderProfile(__($passwordError));
                return;
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        if ($user->update($newUsername, $passwordHash)) {
            $_SESSION['username'] = $newUsername;
            if ($newPassword !== '') {
                // Sign out every other session and revoke API tokens, then keep the current session alive
                if (!$user->revokeAllSessions()) {
                    // The new password is already saved; only the revocation failed and can be retried
                    $this->renderProfile(__('update_failed'));
                    return;
                }
                // Rebind this session to the new session_version, otherwise validateSession() would sign it out too
                Auth::startSession($user);
                $this->renderProfile(null, __('password_changed_sessions_revoked'));
                return;
            }
            $this->renderProfile(null, __('profile_updated'));
        } else {
            $this->renderProfile(__('update_failed'));
        }
    }

    public function deletePasskey(): void {
        $passkeyId = is_numeric($_POST['passkey_id'] ?? null) ? (int)$_POST['passkey_id'] : 0;
        if ($passkeyId > 0) {
            UserPasskey::delete($passkeyId, $this->userId);
        }
        header('Location: ?route=profile');
        exit;
    }

    public function renamePasskey(): void {
        $passkeyId = is_numeric($_POST['passkey_id'] ?? null) ? (int)$_POST['passkey_id'] : 0;
        $newName = is_string($_POST['name'] ?? null) ? trim($_POST['name']) : '';

        if ($passkeyId > 0 && $newName !== '') {
            UserPasskey::rename($passkeyId, $this->userId, $newName);
        }
        header('Location: ?route=profile');
        exit;
    }

    public function createApiToken(): void {
        $deviceName = is_string($_POST['device_name'] ?? null) ? trim($_POST['device_name']) : '';

        if ($deviceName === '') {
            $this->renderProfile(__('token_name_required'));
            return;
        }

        if (ApiToken::nameExists($this->userId, $deviceName)) {
            $this->renderProfile(__('token_name_exists'));
            return;
        }

        $token = ApiToken::create($this->userId, $deviceName);
        if ($token) {
            $_SESSION['new_api_token'] = $token;
            $_SESSION['new_api_token_name'] = $deviceName;
        }
        header('Location: ?route=profile');
        exit;
    }

    public function deleteApiToken(): void {
        $tokenId = is_numeric($_POST['token_id'] ?? null) ? (int)$_POST['token_id'] : 0;
        if ($tokenId > 0) {
            ApiToken::delete($tokenId, $this->userId);
        }
        header('Location: ?route=profile');
        exit;
    }

    public function deleteAccount(): void {
        $confirmDelete = is_string($_POST['confirm_delete'] ?? null) ? $_POST['confirm_delete'] : '';
        if ($confirmDelete !== '1') {
            $_SESSION['flash_error'] = __('delete_account_confirm_required');
            header('Location: ?route=profile#delete-account');
            exit;
        }

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $result = AccountDeletionService::deleteWithPassword($this->userId, $currentPassword);

        switch ($result['status']) {
            case AccountDeletionService::STATUS_DELETED:
                Auth::clearSession();
                $_SESSION['flash_success'] = __('account_deleted');
                header('Location: ?route=home');
                exit;

            case AccountDeletionService::STATUS_NOT_FOUND:
                Auth::clearSession();
                header('Location: ?route=login');
                exit;

            case AccountDeletionService::STATUS_LAST_ADMIN:
                $_SESSION['flash_error'] = __('delete_account_last_admin');
                header('Location: ?route=profile#delete-account');
                exit;

            case AccountDeletionService::STATUS_RATE_LIMITED:
                $_SESSION['flash_error'] = __('too_many_attempts');
                header('Location: ?route=profile#delete-account');
                exit;

            case AccountDeletionService::STATUS_PASSWORD_REQUIRED:
                $_SESSION['flash_error'] = __('delete_account_password_required');
                header('Location: ?route=profile#delete-account');
                exit;

            case AccountDeletionService::STATUS_INVALID_PASSWORD:
            default:
                $_SESSION['flash_error'] = __('delete_account_invalid_password');
                header('Location: ?route=profile#delete-account');
                exit;
        }
    }

    private function renderProfile(?string $error = null, ?string $success = null): void {
        $user = User::findById($this->userId);
        if (!$user) {
            Auth::clearSession();
            header('Location: ?route=login');
            exit;
        }

        [$flashSuccess, $flashError] = Flash::pop();
        if ($error === null && $success === null) {
            $success = $flashSuccess;
            $error = $flashError;
        }

        $passkeys = UserPasskey::findByUserId($user->id);
        $apiTokens = ApiToken::findByUserId($user->id);
        $deletionSummary = AccountDeletionService::getImpactSummary($user->id);

        require SRC_PATH . '/Views/profile.php';
    }
}
