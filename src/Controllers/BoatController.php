<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;
use App\Models\BoatEquipment;
use App\Models\BoatProvision;
use App\Models\Trip;
use App\Models\User;

class BoatController {

    private function popFlashMessages(): array {
        $success = $_SESSION['flash_success'] ?? null;
        $error = $_SESSION['flash_error'] ?? null;
        unset($_SESSION['flash_success'], $_SESSION['flash_error']);
        return [$success, $error];
    }

    public function showBoats(): void {
        $userId = Auth::requireUser();
        $boats = Boat::findAllByUser($userId);
        [$success, $error] = $this->popFlashMessages();

        require SRC_PATH . '/Views/boats.php';
    }

    public function showBoat(): void {
        $userId = Auth::requireUser();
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

        $allowedTabs = ['overview', 'trips', 'equipment', 'provisions'];
        $activeTab = (string)($_GET['tab'] ?? 'overview');
        if (!in_array($activeTab, $allowedTabs, true)) {
            $activeTab = 'overview';
        }

        $isBoatOwner = $boat->isOwner($userId);
        $stats = $boat->getStats($userId);

        $boatOwner = null;
        $coowners = [];
        $trips = [];
        $unlinkedMatchingTripsCount = 0;
        $equipmentList = [];
        $provisionsList = [];

        if ($activeTab === 'equipment') {
            $equipmentList = BoatEquipment::findAllByBoat($boat->id);
            $equipmentSummary = BoatEquipment::summarize($equipmentList);
        } else {
            $equipmentSummary = BoatEquipment::getSummaryForBoat($boat->id);
        }

        if ($activeTab === 'provisions') {
            $provisionsList = BoatProvision::findAllByBoat($boat->id);
            $provisionsSummary = BoatProvision::summarize($provisionsList);
        } else {
            $provisionsSummary = BoatProvision::getSummaryForBoat($boat->id);
        }

        if ($activeTab === 'overview') {
            $boatOwner = $boat->getOwner();
            $coowners = $boat->getCoowners();
            $hasCoowners = !empty($coowners);
        } else {
            $hasCoowners = $boat->hasCoowners();
            if ($activeTab === 'trips') {
                $trips = Trip::findByBoatId($boat->id, $userId);
                $unlinkedMatchingTripsCount = Trip::countUnlinkedByBoatName($userId, $boat->name);
            }
        }

        [$success, $error] = $this->popFlashMessages();

        require SRC_PATH . '/Views/boat_view.php';
    }

    public function showCreateForm(): void {
        Auth::requireUser();
        $isBoatOwner = true;
        require SRC_PATH . '/Views/boat_form.php';
    }

    public function handleCreate(): void {
        $userId = Auth::requireUser();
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
        $userId = Auth::requireUser();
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
        $canDeleteBoat = $isBoatOwner && !$boat->hasCoowners();
        require SRC_PATH . '/Views/boat_form.php';
    }

    public function handleEdit(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $isBoatOwner = $boat->isOwner($userId);
        $canDeleteBoat = $isBoatOwner && !$boat->hasCoowners();
        if (!$boat->updateFromArray($_POST)) {
            $error = __('boat_name_required');
            require SRC_PATH . '/Views/boat_form.php';
            return;
        }

        header('Location: ?route=boat&id=' . $boat->id);
        exit;
    }

    public function handleDelete(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->isOwner($userId) || $boat->hasCoowners()) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $boat->delete();
        header('Location: ?route=boats');
        exit;
    }

    public function handleLinkExistingTrips(): void {
        $userId = Auth::requireUser();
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

        header('Location: ?route=boat&id=' . $boat->id . '&tab=trips');
        exit;
    }

    public function handleAddCoowner(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);
        $identifier = trim((string)($_POST['identifier'] ?? ''));

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->hasAccess($userId)) {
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
        $userId = Auth::requireUser();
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
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);

        $boat = Boat::findById($boatId);
        if (!$boat || !$boat->hasAccess($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        if (!$boat->leaveCoownership($userId)) {
            http_response_code(403);
            require SRC_PATH . '/Views/403.php';
            exit;
        }

        $_SESSION['flash_success'] = __('coowner_left_success');
        header('Location: ?route=boats');
        exit;
    }
}
