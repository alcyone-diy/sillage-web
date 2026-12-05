<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Models\BoatProvision;
use App\Services\OpenFoodFactsService;

class BoatProvisionController extends BoatResourceController {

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
        $summary = BoatProvision::getSummaryForBoat($boat->id);

        $this->jsonResponse([
            'ok' => true,
            'deleted' => $result['deleted'],
            'provision' => $result['provision'] ? $result['provision']->toArray() : null,
            'snapshot' => $result['snapshot'],
            'summary' => $summary,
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
            'expiry_date' => $data['expiry_date'] ?? null,
            'notes' => $data['notes'] ?? null,
        ];

        $created = BoatProvision::create($boat->id, $restoreData);
        if (!$created) {
            $this->jsonResponse(['ok' => false, 'error' => __('provision_name_required')], 400);
        }

        $summary = BoatProvision::getSummaryForBoat($boat->id);
        $this->jsonResponse([
            'ok' => true,
            'provision' => $created->toArray(),
            'summary' => $summary,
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

        $summary = BoatProvision::getSummaryForBoat($boat->id);
        $this->jsonResponse([
            'ok' => true,
            'provision' => $created->toArray(),
            'summary' => $summary,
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

            // FIFO: decrement the lot expiring soonest first
            $target = $matches[0];
            $result = $target->adjustQuantity(-1);
            $summary = BoatProvision::getSummaryForBoat($boat->id);

            $this->jsonResponse([
                'ok' => true,
                'status' => $result['deleted'] ? 'removed_deleted' : 'removed',
                'deleted' => $result['deleted'],
                'provision' => $result['provision'] ? $result['provision']->toArray() : null,
                'snapshot' => $result['snapshot'],
                'summary' => $summary,
            ]);
        }

        // mode === 'add'
        if (!empty($matches)) {
            $target = $matches[count($matches) - 1];
            $result = $target->adjustQuantity(1);
            $summary = BoatProvision::getSummaryForBoat($boat->id);

            $this->jsonResponse([
                'ok' => true,
                'status' => 'incremented',
                'deleted' => false,
                'provision' => $result['provision'] ? $result['provision']->toArray() : null,
                'summary' => $summary,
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
