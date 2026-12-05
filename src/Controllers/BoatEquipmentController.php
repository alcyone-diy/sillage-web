<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\Boat;
use App\Models\BoatEquipment;

class BoatEquipmentController {

    private function requireBoatAccess(int $boatId, int $userId): Boat {
        $boat = Boat::findById($boatId);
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
        return $boat;
    }

    public function showCreateForm(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_GET['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId);
        $equipment = null;

        require SRC_PATH . '/Views/boat_equipment_form.php';
    }

    public function handleCreate(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId);

        $created = BoatEquipment::create($boat->id, $_POST);
        if ($created) {
            $_SESSION['flash_success'] = __('equipment_added_success');
            header('Location: ?route=boat&id=' . $boat->id . '#equipment');
            exit;
        }

        $equipment = null;
        $error = __('equipment_name_required');
        require SRC_PATH . '/Views/boat_equipment_form.php';
    }

    public function showEditForm(): void {
        $userId = Auth::requireUser();
        $equipmentId = (int)($_GET['id'] ?? 0);

        $equipment = BoatEquipment::findById($equipmentId);
        if (!$equipment) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($equipment->boat_id, $userId);
        require SRC_PATH . '/Views/boat_equipment_form.php';
    }

    public function handleEdit(): void {
        $userId = Auth::requireUser();
        $equipmentId = (int)($_POST['equipment_id'] ?? 0);

        $equipment = BoatEquipment::findById($equipmentId);
        if (!$equipment) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($equipment->boat_id, $userId);

        if (!$equipment->updateFromArray($_POST)) {
            $error = __('equipment_name_required');
            require SRC_PATH . '/Views/boat_equipment_form.php';
            return;
        }

        $_SESSION['flash_success'] = __('equipment_updated_success');
        header('Location: ?route=boat&id=' . $boat->id . '#equipment');
        exit;
    }

    public function handleDelete(): void {
        $userId = Auth::requireUser();
        $equipmentId = (int)($_POST['equipment_id'] ?? 0);

        $equipment = BoatEquipment::findById($equipmentId);
        if (!$equipment) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($equipment->boat_id, $userId);
        $equipment->delete();

        $_SESSION['flash_success'] = __('equipment_deleted_success');
        header('Location: ?route=boat&id=' . $boat->id . '#equipment');
        exit;
    }
}
