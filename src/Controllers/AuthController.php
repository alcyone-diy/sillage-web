<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\User;
use App\Utils\Turnstile;

class AuthController {
    
    public function showLogin() {
        if (isset($_SESSION['user_id'])) {
            header('Location: ?route=dashboard');
            exit;
        }
        require SRC_PATH . '/Views/login.php';
    }

    public function handleLoginOrRegister(): void {
        if (isset($_POST['register'])) {
            $this->handleRegister();
            return;
        }
        $this->handleLogin();
    }

    public function handleLogin() {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $pdo = \App\Utils\Database::getConnection();

        // 1. Check if IP is locked out (>= 5 attempts in last 15 minutes)
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM login_attempts WHERE ip_address = ? AND attempt_time > datetime('now', '-15 minutes')");
        $stmt->execute([$ip]);
        $attempts = $stmt->fetchColumn();

        if ($attempts >= 5) {
            $error = __('too_many_attempts');
            require SRC_PATH . '/Views/login.php';
            return;
        }

        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        
        $user = User::findByEmail($email);
        
        if ($user && password_verify($password, $user->password_hash)) {
            // Success: clear past failed attempts for this IP
            $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?");
            $stmt->execute([$ip]);

            User::updateLastLogin($user->id);

            session_regenerate_id(true);
            $_SESSION['user_id'] = $user->id;
            $_SESSION['username'] = $user->username;
            
            $rawRedirect = (isset($_GET['redirect']) && is_string($_GET['redirect'])) ? $_GET['redirect'] : null;
            $redirect = Auth::sanitizeLocalRedirect($rawRedirect);
            header('Location: ' . $redirect);
            exit;
        } else {
            // Failure: log this attempt
            $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address) VALUES (?)");
            $stmt->execute([$ip]);

            $error = __('invalid_credentials');
            require SRC_PATH . '/Views/login.php';
        }
    }
    
    public function handleRegister() {
        $username = is_string($_POST['username'] ?? null) ? trim($_POST['username']) : '';
        $email = is_string($_POST['email'] ?? null) ? strtolower(trim($_POST['email'])) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';

        $validationError = Auth::validateRegistration($username, $email, $password);
        if ($validationError !== null) {
            $error = __($validationError);
            require SRC_PATH . '/Views/login.php';
            return;
        }

        if (Turnstile::isEnabled()) {
            $turnstileResponse = (isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response']))
                ? $_POST['cf-turnstile-response']
                : '';
            if ($turnstileResponse === '') {
                $error = __('captcha_required');
                require SRC_PATH . '/Views/login.php';
                return;
            }

            if (!Turnstile::verify($turnstileResponse)) {
                $error = __('captcha_failed');
                require SRC_PATH . '/Views/login.php';
                return;
            }
        }
        
        $user = User::create($username, $email, $password);
        
        if ($user) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = $user->id;
            $_SESSION['username'] = $user->username;
            $rawRedirect = (isset($_GET['redirect']) && is_string($_GET['redirect'])) ? $_GET['redirect'] : null;
            $redirect = Auth::sanitizeLocalRedirect($rawRedirect);
            header('Location: ' . $redirect);
            exit;
        } else {
            $error = __('user_exists');
            require SRC_PATH . '/Views/login.php';
        }
    }

    public function handleLogout() {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }
        session_destroy();
        header('Location: ?route=home');
        exit;
    }
}
