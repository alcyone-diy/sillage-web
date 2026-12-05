<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\BoatProvision;
use App\Services\OpenFoodFactsService;

class BoatProvisionController extends BoatResourceController {

    private function buildBoatState(int $boatId): array {
        $all = BoatProvision::findAllByBoat($boatId);
        return [
            'items' => array_map(fn(BoatProvision $p) => $p->toArray(), $all),
            'summary' => BoatProvision::summarize($all),
        ];
    }

    public function showCreateForm(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_GET['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId);
        $provision = null;

        require SRC_PATH . '/Views/boat_provision_form.php';
    }

    public function handleCreate(): void {
        $userId = Auth::requireUser();
        $boatId = (int)($_POST['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId);

        $created = BoatProvision::create($boat->id, $_POST);
        if ($created) {
            $_SESSION['flash_success'] = __('provision_added_success');
            header('Location: ?route=boat&id=' . $boat->id . '&tab=provisions');
            exit;
        }

        $provision = null;
        $error = __('provision_name_required');
        require SRC_PATH . '/Views/boat_provision_form.php';
    }

    public function showEditForm(): void {
        $userId = Auth::requireUser();
        $provisionId = (int)($_GET['id'] ?? 0);

        $provision = BoatProvision::findById($provisionId);
        if (!$provision) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($provision->boat_id, $userId);
        require SRC_PATH . '/Views/boat_provision_form.php';
    }

    public function handleEdit(): void {
        $userId = Auth::requireUser();
        $provisionId = (int)($_POST['provision_id'] ?? 0);

        $provision = BoatProvision::findById($provisionId);
        if (!$provision) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($provision->boat_id, $userId);

        if (!$provision->updateFromArray($_POST)) {
            $error = __('provision_name_required');
            require SRC_PATH . '/Views/boat_provision_form.php';
            return;
        }

        $_SESSION['flash_success'] = __('provision_updated_success');
        header('Location: ?route=boat&id=' . $boat->id . '&tab=provisions');
        exit;
    }

    public function handleDelete(): void {
        $userId = Auth::requireUser();
        $provisionId = (int)($_POST['provision_id'] ?? 0);

        $provision = BoatProvision::findById($provisionId);
        if (!$provision) {
            http_response_code(404);
            require SRC_PATH . '/Views/404.php';
            exit;
        }

        $boat = $this->requireBoatAccess($provision->boat_id, $userId);
        $provision->delete();

        $_SESSION['flash_success'] = __('provision_deleted_success');
        header('Location: ?route=boat&id=' . $boat->id . '&tab=provisions');
        exit;
    }

    public function apiAdjust(): void {
        $userId = $this->requireApiUser();
        $data = $this->readRequestData();

        $provisionId = (int)($data['provision_id'] ?? 0);
        $delta = (int)($data['delta'] ?? 0);
        if ($provisionId <= 0 || $delta === 0) {
            $this->jsonResponse(['ok' => false, 'error' => 'Invalid request'], 400);
        }

        $provision = BoatProvision::findById($provisionId);
        if (!$provision) {
            $this->jsonResponse(['ok' => false, 'error' => 'Not found'], 404);
        }

        $boat = $this->requireBoatAccess($provision->boat_id, $userId, true);
        $result = $provision->adjustQuantity($delta);
        $state = $this->buildBoatState($boat->id);

        $this->jsonResponse([
            'ok' => true,
            'deleted' => $result['deleted'],
            'provision' => $result['provision'] ? $result['provision']->toArray() : null,
            'snapshot' => $result['snapshot'],
            'items' => $state['items'],
            'summary' => $state['summary'],
        ]);
    }

    public function apiToggleOpen(): void {
        $userId = $this->requireApiUser();
        $data = $this->readRequestData();

        $provisionId = (int)($data['provision_id'] ?? 0);
        if ($provisionId <= 0) {
            $this->jsonResponse(['ok' => false, 'error' => 'Invalid request'], 400);
        }

        $provision = BoatProvision::findById($provisionId);
        if (!$provision) {
            $this->jsonResponse(['ok' => false, 'error' => 'Not found'], 404);
        }

        $boat = $this->requireBoatAccess($provision->boat_id, $userId, true);
        $result = $provision->toggleOpened();
        $state = $this->buildBoatState($boat->id);

        $this->jsonResponse([
            'ok' => true,
            'split' => $result['split'],
            'provision' => $result['opened']->toArray(),
            'items' => $state['items'],
            'summary' => $state['summary'],
        ]);
    }

    public function apiRestore(): void {
        $userId = $this->requireApiUser();
        $data = $this->readRequestData();

        $boatId = (int)($data['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId, true);

        $restoreData = [
            'name' => $data['name'] ?? null,
            'brand' => $data['brand'] ?? null,
            'barcode' => $data['barcode'] ?? null,
            'category' => $data['category'] ?? 'other',
            'quantity' => max(1, (int)($data['quantity'] ?? 1)),
            'unit' => $data['unit'] ?? null,
            'is_opened' => !empty($data['is_opened']) ? 1 : 0,
            'added_date' => $data['added_date'] ?? null,
            'expiry_date' => $data['expiry_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        $created = BoatProvision::create($boat->id, $restoreData);
        if (!$created) {
            $this->jsonResponse(['ok' => false, 'error' => __('provision_name_required')], 400);
        }

        $state = $this->buildBoatState($boat->id);
        $this->jsonResponse([
            'ok' => true,
            'provision' => $created->toArray(),
            'items' => $state['items'],
            'summary' => $state['summary'],
        ]);
    }

    public function apiQuickCreate(): void {
        $userId = $this->requireApiUser();
        $data = $this->readRequestData();

        $boatId = (int)($data['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId, true);

        $created = BoatProvision::create($boat->id, $data);
        if (!$created) {
            $this->jsonResponse(['ok' => false, 'error' => __('provision_name_required')], 400);
        }

        $state = $this->buildBoatState($boat->id);
        $this->jsonResponse([
            'ok' => true,
            'provision' => $created->toArray(),
            'items' => $state['items'],
            'summary' => $state['summary'],
        ]);
    }

    public function apiScan(): void {
        $userId = $this->requireApiUser();
        $data = $this->readRequestData();

        $boatId = (int)($data['boat_id'] ?? 0);
        $boat = $this->requireBoatAccess($boatId, $userId, true);

        $barcode = BoatProvision::sanitizeBarcode($data['barcode'] ?? null);
        if ($barcode === null) {
            $this->jsonResponse(['ok' => false, 'error' => __('provision_invalid_barcode')], 400);
        }

        $mode = ($data['mode'] ?? 'add') === 'remove' ? 'remove' : 'add';
        $matches = BoatProvision::findByBoatAndBarcode($boat->id, $barcode);

        if ($mode === 'remove') {
            if (empty($matches)) {
                $this->jsonResponse([
                    'ok' => false,
                    'status' => 'not_in_stock',
                    'barcode' => $barcode,
                    'error' => __('provision_scan_not_found'),
                ], 404);
            }

            // Priority: opened first, then earliest expiry, then oldest added
            $target = $matches[0];
            $result = $target->adjustQuantity(-1);
            $state = $this->buildBoatState($boat->id);

            $this->jsonResponse([
                'ok' => true,
                'status' => $result['deleted'] ? 'removed_deleted' : 'removed',
                'deleted' => $result['deleted'],
                'provision' => $result['provision'] ? $result['provision']->toArray() : null,
                'snapshot' => $result['snapshot'],
                'items' => $state['items'],
                'summary' => $state['summary'],
            ]);
        }

        // mode === 'add'
        if (!empty($matches)) {
            $today = date('Y-m-d');
            $todayLot = null;
            foreach ($matches as $m) {
                if (!$m->isOpened() && $m->getAddedDate() === $today) {
                    $todayLot = $m;
                    break;
                }
            }

            if ($todayLot !== null) {
                $result = $todayLot->adjustQuantity(1);
                $updated = $result['provision'];
            } else {
                // Existing lots are opened or from an earlier day -> create a fresh lot dated today
                $template = $matches[count($matches) - 1];
                $updated = BoatProvision::create($boat->id, [
                    'name' => $template->name,
                    'brand' => $template->brand,
                    'barcode' => $template->barcode,
                    'category' => $template->category,
                    'quantity' => 1,
                    'unit' => $template->unit,
                    'is_opened' => 0,
                    'added_date' => $today,
                ]);
            }

            $state = $this->buildBoatState($boat->id);
            $this->jsonResponse([
                'ok' => true,
                'status' => 'incremented',
                'deleted' => false,
                'provision' => $updated ? $updated->toArray() : null,
                'items' => $state['items'],
                'summary' => $state['summary'],
            ]);
        }

        $lookup = OpenFoodFactsService::lookup($barcode);
        $this->jsonResponse([
            'ok' => true,
            'status' => 'new_product',
            'barcode' => $barcode,
            'lookup' => $lookup,
        ]);
    }

    public function apiBarcodeLookup(): void {
        $this->requireApiUser();
        $barcode = BoatProvision::sanitizeBarcode($_GET['barcode'] ?? null);
        if ($barcode === null) {
            $this->jsonResponse(['ok' => false, 'error' => __('provision_invalid_barcode')], 400);
        }

        $lookup = OpenFoodFactsService::lookup($barcode);
        $this->jsonResponse([
            'ok' => true,
            'barcode' => $barcode,
            'lookup' => $lookup,
        ]);
    }
}
