<?php
namespace App\Controllers;

use App\Models\Boat;
use App\Models\Trip;
use App\Models\User;

class BoatController {

    private function requireAuth(): int {
        if (!isset($_SESSION['user_id'])) {
            header('Location: ?route=login');
            exit;
        }

        $user = User::findById((int)$_SESSION['user_id']);
        if (!$user) {
            unset($_SESSION['user_id']);
            header('Location: ?route=login');
            exit;
        }

        return (int)$_SESSION['user_id'];
    }

    private function popFlashMessages(): array {
        $success = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
        return [$success, $error];
    }

    public function showBoats(): void {
        $userId = $this->requireAuth();
        $boats = Boat::findAllByUser($userId);
        [$success, $error] = $this->popFlashMessages();

        require SRC_PATH . '/Views/boats.php';
    }

    public function showBoat(): void {
        $userId = $this->requireAuth();
        $id = (int)($_GET['id'] ?? 0);

        $boat = Boat::findById($id);
        if (!$boat) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        if (!$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $isBoatOwner = $boat->isOwner($userId);
        $boatOwner = $boat->getOwner();
        $coowners = $boat->getCoowners();
        $stats = $boat->getStats($userId);
        $trips = Trip::findByBoatId($boat->id, $userId);
        $unlinkedMatchingTripsCount = Trip::countUnlinkedByBoatName($userId, $boat->name);
        [$success, $error] = $this->popFlashMessages();

        require SRC_PATH . '/Views/boat_view.php';
    }

    public function showCreateForm(): void {
        $this->requireAuth();
        $isBoatOwner = true;
        require SRC_PATH . '/Views/boat_form.php';
    }

    public function handleCreate(): void {
        $userId = $this->requireAuth();
        $isBoatOwner = true;

        $name = Boat::sanitizeString($_POST['name'] ?? null);
        if ($name === null) {
            $error = __('boat_name_required');
            require SRC_PATH . '/Views/boat_form.php';
            return;
        }

        $boat = Boat::create($userId, $_POST);
        if ($boat) {
            header('Location: ?route=boat&id=' . $boat->id);
            exit;
        }

        $error = __('boat_save_failed');
        require SRC_PATH . '/Views/boat_form.php';
    }

    public function showEditForm(): void {
        $userId = $this->requireAuth();
        $id = (int)($_GET['id'] ?? 0);

        $boat = Boat::findById($id);
        if (!$boat) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        if (!$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $isBoatOwner = $boat->isOwner($userId);
        require SRC_PATH . '/Views/boat_form.php';
    }

    public function handleEdit(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $isBoatOwner = $boat->isOwner($userId);
        if (!$boat->updateFromArray($_POST)) {
            $error = __('boat_name_required');
            require SRC_PATH . '/Views/boat_form.php';
            return;
        }

        header('Location: ?route=boat&id=' . $boat->id);
        exit;
    }

    public function handleDelete(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->isOwner($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $boat->delete();
        header('Location: ?route=boats');
        exit;
    }

    public function handleLinkExistingTrips(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $linkedCount = Trip::linkUnlinkedByBoatName($userId, $boat->id, $boat->name);
        if ($linkedCount > 0) {
            $_SESSION['flash_success'] = $linkedCount . ' ' . ($linkedCount > 1 ? __('boat_trips_linked_plural') : __('boat_trips_linked_singular'));
        }

        header('Location: ?route=boat&id=' . $boat->id);
        exit;
    }

    public function handleAddCoowner(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);
        $identifier = trim((string)($_POST['identifier'] ?? ''));

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->isOwner($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        if ($identifier === '') {
            $_SESSION['flash_error'] = __('coowner_identifier_required');
            header('Location: ?route=boat&id=' . $boat->id . '#coowners');
            exit;
        }

        $targetUser = User::findByUsernameOrEmail($identifier);
        if (!$targetUser) {
            $_SESSION['flash_error'] = __('coowner_user_not_found');
            header('Location: ?route=boat&id=' . $boat->id . '#coowners');
            exit;
        }

        if ($boat->isOwner($targetUser->id)) {
            $_SESSION['flash_error'] = __('coowner_is_already_owner');
            header('Location: ?route=boat&id=' . $boat->id . '#coowners');
            exit;
        }

        if ($boat->isCoowner($targetUser->id)) {
            $_SESSION['flash_error'] = __('coowner_already_added');
            header('Location: ?route=boat&id=' . $boat->id . '#coowners');
            exit;
        }

        if ($boat->addCoowner($targetUser->id)) {
            $_SESSION['flash_success'] = __('coowner_added_success');
        } else {
            $_SESSION['flash_error'] = __('coowner_add_failed');
        }

        header('Location: ?route=boat&id=' . $boat->id . '#coowners');
        exit;
    }

    public function handleRemoveCoowner(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);
        $coownerId = (int)($_POST['user_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->isOwner($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        if ($coownerId > 0 && $boat->isCoowner($coownerId)) {
            $boat->removeCoowner($coownerId);
            $_SESSION['flash_success'] = __('coowner_removed_success');
        }

        header('Location: ?route=boat&id=' . $boat->id . '#coowners');
        exit;
    }

    public function handleLeaveBoat(): void {
        $userId = $this->requireAuth();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->isCoowner($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $boat->removeCoowner($userId);
        $_SESSION['flash_success'] = __('coowner_left_success');
        header('Location: ?route=boats');
        exit;
    }
}
