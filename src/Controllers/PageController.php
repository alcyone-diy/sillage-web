<?php
namespace App\Controllers;

use App\Core\Flash;
use App\Utils\Turnstile;

class PageController {
    public function showHome(): void {
        [$success, $error] = Flash::pop();
        require SRC_PATH . '/Views/home.php';
    }

    public function showAbout(): void {
        require SRC_PATH . '/Views/about.php';
    }

    public function showLegal(): void {
        require SRC_PATH . '/Views/legal.php';
    }

    public function showApp(): void {
        require SRC_PATH . '/Views/app.php';
    }

    // /support is a natural URL to type or publish, but the support content lives on /app.
    // Temporary (302) so browsers do not cache it, in case /support gets its own page later.
    public function redirectSupport(): void {
        // Keep the query string (e.g. ?lang=en), minus the router's own parameter
        $params = $_GET;
        unset($params['route']);
        $query = http_build_query($params);
        header('Location: ' . BASE_URL . '/app' . ($query !== '' ? '?' . $query : ''), true, 302);
    }

    public function revealEmail(): void {
        $adminEmail = defined('ADMIN_EMAIL') ? trim((string)ADMIN_EMAIL) : '';
        $turnstileResponse = (isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response']))
            ? $_POST['cf-turnstile-response']
            : '';
        if ($adminEmail === '' || $turnstileResponse === '' || !Turnstile::isEnabled()) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false]);
            return;
        }

        header('Content-Type: application/json');
        if (Turnstile::verify($turnstileResponse)) {
            echo json_encode([
                'success' => true,
                'email' => $adminEmail,
            ]);
            return;
        }

        http_response_code(403);
        echo json_encode(['success' => false]);
    }
}
