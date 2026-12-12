<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Flash;
use App\Utils\Database;
use App\Utils\ErrorLogReader;

class AdminController {
    
    public function showAdmin() {
        Auth::requireAdmin();

        $pdo = Database::getConnection();
        
        // Count users
        $stmtUsers = $pdo->query('SELECT COUNT(*) as count FROM users');
        $userCount = $stmtUsers->fetch()['count'];

        // Count trips
        $stmtTrips = $pdo->query('SELECT COUNT(*) as count FROM trips');
        $tripCount = $stmtTrips->fetch()['count'];

        // Count tracks
        $stmtTracks = $pdo->query('SELECT COUNT(*) as count FROM gpx_tracks');
        $trackCount = $stmtTracks->fetch()['count'];

        // Get list of users with stats
        $sql = "
            SELECT 
                u.id, 
                u.username, 
                u.email, 
                u.is_admin,
                u.created_at,
                u.last_login_at,
                (SELECT COUNT(*) FROM trip_crew tc WHERE tc.user_id = u.id) as trips_count,
                (SELECT COUNT(gt.id) 
                 FROM trip_crew tc 
                 JOIN trip_steps ts ON tc.trip_id = ts.trip_id 
                 JOIN gpx_tracks gt ON ts.id = gt.trip_step_id 
                 WHERE tc.user_id = u.id) as tracks_count
            FROM users u
            ORDER BY u.created_at DESC
        ";
        $stmtUsersList = $pdo->query($sql);
        $usersList = $stmtUsersList->fetchAll(\PDO::FETCH_ASSOC);

        // Error log section: read only the end of the file, and record the visit so the
        // menu marker disappears until the next error is written
        $errorLogPath = ErrorLogReader::currentPath();
        $errorLog = $errorLogPath !== null ? ErrorLogReader::read($errorLogPath) : null;
        ErrorLogReader::markSeen();

        [$success, $error] = Flash::pop();

        require SRC_PATH . '/Views/admin.php';
    }

    /**
     * Empties the error log (POST + CSRF, admin only). The path comes from the server
     * configuration, never from the request.
     */
    public function clearErrorLog() {
        Auth::requireAdmin();

        $path = ErrorLogReader::currentPath();
        if ($path === null) {
            $_SESSION['flash_error'] = 'Aucun fichier de journal à vider.';
        } elseif (!ErrorLogReader::clear($path)) {
            $_SESSION['flash_error'] = 'Impossible de vider le journal (droits d\'écriture insuffisants).';
        } else {
            $_SESSION['flash_success'] = 'Journal des erreurs vidé.';
        }

        header('Location: ?route=admin');
        exit;
    }

    public function recalculateTracks() {
        Auth::requireAdmin(true);

        // Prevent timeout for large track sets
        @set_time_limit(0);
        @ignore_user_abort(true);

        $result = \App\Utils\TrackRecalculator::recalculateAll();

        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'message' => "{$result['success']} trace(s) recalculée(s) avec succès sur {$result['total']}.",
            'details' => $result
        ]);
        exit;
    }
}
