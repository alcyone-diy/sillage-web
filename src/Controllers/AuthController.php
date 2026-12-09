<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\User;
use App\Utils\RateLimiter;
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
        $ipKey = RateLimiter::clientIpKey();
        $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
        $password = is_string($_POST['password'] ?? null) ? $_POST['password'] : '';
        // Same normalization as User::findByEmail() so "Bob@X" and "bob@x" share one counter
        $accountKey = strtolower($email);

        // 1. Refuse while this IP, or the targeted account (spread over many IPs), has too many recent failures
        if (
            RateLimiter::tooManyAttempts('login_ip', $ipKey)
            || ($accountKey !== '' && RateLimiter::tooManyAttempts('login_account', $accountKey))
        ) {
            $retryAfter = max(
                RateLimiter::retryAfter('login_ip', $ipKey),
                $accountKey !== '' ? RateLimiter::retryAfter('login_account', $accountKey) : 1
            );
            http_response_code(429);
            header('Retry-After: ' . $retryAfter);
            $error = __('too_many_attempts');
            require SRC_PATH . '/Views/login.php';
            return;
        }

        $user = User::findByEmail($email);
        
        if ($user && password_verify($password, $user->password_hash)) {
            // Success: reset the account counter only. The IP counter is left to expire on its own,
            // otherwise an attacker could reset it between guesses by signing into their own account.
            RateLimiter::clear('login_account', $accountKey);

            User::updateLastLogin($user->id);

            Auth::startSession($user);
            
            $rawRedirect = (isset($_GET['redirect']) && is_string($_GET['redirect'])) ? $_GET['redirect'] : null;
            $redirect = Auth::sanitizeLocalRedirect($rawRedirect);
            header('Location: ' . $redirect);
            exit;
        } else {
            // Failure: count it against both the client IP and the targeted account
            RateLimiter::hit('login_ip', $ipKey);
            if ($accountKey !== '') {
                RateLimiter::hit('login_account', $accountKey);
            }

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

        // Counted after validation (typos don't burn attempts) but before the captcha and the
        // user_exists check, so neither captcha failures nor email probing escape the limit
        $ipKey = RateLimiter::clientIpKey();
        if (!RateLimiter::attempt('register_ip', $ipKey)) {
            http_response_code(429);
            header('Retry-After: ' . RateLimiter::retryAfter('register_ip', $ipKey));
            $error = __('too_many_requests');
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
            Auth::startSession($user);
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
