<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\User;
use App\Models\ApiToken;
use App\Utils\Database;

class ProfileController {
    public function __construct() {
        Auth::requireUser();
    }

    public function showProfile() {
        $user = User::findById($_SESSION['user_id']);
        if (!$user) {
            session_destroy();
            header('Location: ?route=login');
            exit;
        }

        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, credential_id, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user->id]);
        $passkeys = $stmt->fetchAll(\PDO::FETCH_OBJ);

        $apiTokens = ApiToken::findByUserId($user->id);

        require SRC_PATH . '/Views/profile.php';
    }

    public function updateProfile() {
        $user = User::findById($_SESSION['user_id']);
        if (!$user) {
            header('Location: ?route=login');
            exit;
        }

        $currentPassword = is_string($_POST['current_password'] ?? null) ? $_POST['current_password'] : '';
        $newUsername = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $newPassword = is_string($_POST['new_password'] ?? null) ? $_POST['new_password'] : '';

        if (!password_verify($currentPassword, $user->password_hash)) {
            $error = __('invalid_credentials');
            $this->showProfileWithError($error);
            return;
        }

        $usernameError = Auth::validateUsername($newUsername);
        if ($usernameError !== null) {
            $this->showProfileWithError(__($usernameError));
            return;
        }

        $passwordHash = $user->password_hash;
        if ($newPassword !== '') {
            $passwordError = Auth::validatePassword($newPassword);
            if ($passwordError !== null) {
                $this->showProfileWithError(__($passwordError));
                return;
            }
            $passwordHash = password_hash($newPassword, PASSWORD_DEFAULT);
        }

        if ($user->update($newUsername, $passwordHash)) {
            $_SESSION['username'] = $newUsername;
            $success = __('profile_updated');
            $this->showProfileWithSuccess($success);
        } else {
            $error = __('update_failed');
            $this->showProfileWithError($error);
        }
    }

    public function deletePasskey() {
        $passkeyId = $_POST['passkey_id'] ?? null;
        if ($passkeyId) {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("DELETE FROM user_passkeys WHERE id = ? AND user_id = ?");
            $stmt->execute([$passkeyId, $_SESSION['user_id']]);
        }
        header('Location: ?route=profile');
        exit;
    }

    public function createApiToken() {
        $deviceName = trim($_POST['device_name'] ?? '');
        
        if (empty($deviceName)) {
            $this->showProfileWithError(__('token_name_required'));
            return;
        }

        if (ApiToken::nameExists($_SESSION['user_id'], $deviceName)) {
            $this->showProfileWithError(__('token_name_exists'));
            return;
        }

        $token = ApiToken::create($_SESSION['user_id'], $deviceName);
        if ($token) {
            $_SESSION['new_api_token'] = $token;
            $_SESSION['new_api_token_name'] = $deviceName;
        }
        header('Location: ?route=profile');
        exit;
    }

    public function deleteApiToken() {
        $tokenId = $_POST['token_id'] ?? null;
        if ($tokenId) {
            ApiToken::delete($tokenId, $_SESSION['user_id']);
        }
        header('Location: ?route=profile');
        exit;
    }

    public function renamePasskey() {
        $passkeyId = $_POST['passkey_id'] ?? null;
        $newName = trim($_POST['name'] ?? '');

        // Enforce strict name constraints before updating (prevent empty string bypass)
        if ($passkeyId && !empty($newName)) {
            $pdo = Database::getConnection();
            $stmt = $pdo->prepare("UPDATE user_passkeys SET name = ? WHERE id = ? AND user_id = ?");
            $stmt->execute([$newName, $passkeyId, $_SESSION['user_id']]);
        }
        header('Location: ?route=profile');
        exit;
    }

    private function showProfileWithError($error) {
        $user = User::findById($_SESSION['user_id']);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, credential_id, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user->id]);
        $passkeys = $stmt->fetchAll(\PDO::FETCH_OBJ);
        $apiTokens = ApiToken::findByUserId($user->id);
        require SRC_PATH . '/Views/profile.php';
    }

    private function showProfileWithSuccess($success) {
        $user = User::findById($_SESSION['user_id']);
        $pdo = Database::getConnection();
        $stmt = $pdo->prepare("SELECT id, name, credential_id, created_at, last_used_at FROM user_passkeys WHERE user_id = ? ORDER BY created_at DESC");
        $stmt->execute([$user->id]);
        $passkeys = $stmt->fetchAll(\PDO::FETCH_OBJ);
        $apiTokens = ApiToken::findByUserId($user->id);
        require SRC_PATH . '/Views/profile.php';
    }
}
