<?php
namespace App\Core;

/**
 * One-shot messages carried across a redirect (POST -> redirect -> GET) in the session.
 * The layout shows them as toasts through the $success / $error view variables.
 */
class Flash {
    /**
     * Returns [success, error] and clears both, so each message is shown once.
     *
     * @return array{0: ?string, 1: ?string}
     */
    public static function pop(): array {
        $success = isset($_SESSION['flash_success']) && is_string($_SESSION['flash_success']) ? $_SESSION['flash_success'] : null;
        $error = isset($_SESSION['flash_error']) && is_string($_SESSION['flash_error']) ? $_SESSION['flash_error'] : null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
        return [$success, $error];
    }
}
