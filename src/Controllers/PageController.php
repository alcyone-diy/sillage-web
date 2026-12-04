<?php
namespace App\Controllers;

use App\Utils\Turnstile;

class PageController {
    public function showHome(): void {
        require SRC_PATH . '/Views/home.php';
    }

    public function showAbout(): void {
        require SRC_PATH . '/Views/about.php';
    }

    public function showApp(): void {
        require SRC_PATH . '/Views/app.php';
    }

    public function revealEmail(): void {
        $turnstileResponse = (isset($_POST['cf-turnstile-response']) && is_string($_POST['cf-turnstile-response']))
            ? $_POST['cf-turnstile-response']
            : '';
        if ($turnstileResponse === '' || !Turnstile::isEnabled()) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['success' => false]);
            return;
        }

        header('Content-Type: application/json');
        if (Turnstile::verify($turnstileResponse)) {
            echo json_encode([
                'success' => true,
                'email' => defined('ADMIN_EMAIL') ? ADMIN_EMAIL : 'alcyone-diy@gmail.com',
            ]);
            return;
        }

        http_response_code(403);
        echo json_encode(['success' => false]);
    }
}
