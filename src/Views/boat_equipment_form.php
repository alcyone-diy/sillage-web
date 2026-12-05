<?php
$equipment = $equipment ?? null;
$isEdit = $equipment !== null;
$pageTitle = ($isEdit ? __('edit_equipment') : __('add_equipment_title')) . ' - ' . $boat->name . ' - ' . __('site_title');

$val = function (string $field, string $default = '') use ($isEdit, $equipment): string {
    if (isset($_POST[$field]) && is_string($_POST[$field])) {
        return htmlspecialchars($_POST[$field]);
    }
    if ($isEdit && isset($equipment->$field) && $equipment->$field !== null) {
        return htmlspecialchars((string)$equipment->$field);
    }
    return htmlspecialchars($default);
};

$currentCategory = (isset($_POST['category']) && is_string($_POST['category']))
    ? $_POST['category']
    : ($isEdit ? $equipment->category : 'safety');

$currentStatus = (isset($_POST['status']) && is_string($_POST['status']))
    ? $_POST['status']
    : ($isEdit ? $equipment->status : 'good');

ob_start();
?>

<div class="mb-3">
    <a href="?route=boat&id=<?= (int)$boat->id ?>#equipment" class="text-sm text-muted boat-back-link">&larr; <?= htmlspecialchars($boat->name) ?></a>
</div>

<div class="form-container">
    <div class="glass-card mb-4" style="text-align: center;">
        <h2 style="margin-bottom: 0.25rem; font-size: 1.85rem; font-weight: 700;"><?= $isEdit ? __('edit_equipment') : __('add_equipment_title') ?></h2>
        <p class="text-muted text-sm" style="margin: 0;"><?= $boat->getTypeIcon() ?> <?= htmlspecialchars($boat->name) ?></p>
    </div>

    <form action="?route=<?= $isEdit ? 'boat_equipment_edit' : 'boat_equipment_create' ?>" method="POST" class="main-form">
        <?= \App\Core\Csrf::field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="equipment_id" value="<?= (int)$equipment->id ?>">
        <?php else: ?>
            <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
        <?php endif; ?>

        <!-- Section 1: Essentials -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('equipment_section_essential') ?></h3>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="name"><?= __('equipment_name') ?> <span class="required">*</span></label>
                    <input type="text" id="name" name="name" required class="form-control glass-input" placeholder="<?= __('equipment_name_placeholder') ?>" value="<?= $val('name') ?>">
                </div>

                <div class="form-group">
                    <label for="category"><?= __('equipment_category') ?></label>
                    <select id="category" name="category" class="form-control glass-input">
                        <?php foreach (\App\Models\BoatEquipment::CATEGORIES as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>" <?= $currentCategory === $cat ? 'selected' : '' ?>>
                                <?= htmlspecialchars(__('eq_cat_' . $cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="quantity"><?= __('equipment_quantity') ?></label>
                    <input type="number" id="quantity" name="quantity" min="1" max="9999" step="1" class="form-control glass-input" value="<?= $val('quantity', '1') ?>">
                </div>

                <div class="form-group">
                    <label for="status"><?= __('equipment_status') ?></label>
                    <select id="status" name="status" class="form-control glass-input">
                        <?php foreach (\App\Models\BoatEquipment::STATUSES as $st): ?>
                            <option value="<?= htmlspecialchars($st) ?>" <?= $currentStatus === $st ? 'selected' : '' ?>>
                                <?= htmlspecialchars(__('eq_status_' . $st)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group" style="grid-column: 1 / -1;">
                    <label for="location"><?= __('equipment_location') ?></label>
                    <input type="text" id="location" name="location" class="form-control glass-input" placeholder="<?= __('equipment_location_placeholder') ?>" value="<?= $val('location') ?>">
                </div>
            </div>
        </div>

        <!-- Section 2: Identification -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('equipment_section_reference') ?></h3>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="brand"><?= __('equipment_brand') ?></label>
                    <input type="text" id="brand" name="brand" class="form-control glass-input" placeholder="<?= __('equipment_brand_placeholder') ?>" value="<?= $val('brand') ?>">
                </div>

                <div class="form-group">
                    <label for="model"><?= __('equipment_model') ?></label>
                    <input type="text" id="model" name="model" class="form-control glass-input" placeholder="<?= __('equipment_model_placeholder') ?>" value="<?= $val('model') ?>">
                </div>

                <div class="form-group">
                    <label for="serial_number"><?= __('equipment_serial') ?></label>
                    <input type="text" id="serial_number" name="serial_number" class="form-control glass-input" placeholder="ex: SN-123456" value="<?= $val('serial_number') ?>">
                </div>
            </div>
        </div>

        <!-- Section 3: Dates, Warranty & Price -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('equipment_section_lifecycle') ?></h3>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="purchase_date"><?= __('equipment_purchase_date') ?></label>
                    <input type="date" id="purchase_date" name="purchase_date" class="form-control glass-input" value="<?= $val('purchase_date') ?>">
                </div>

                <div class="form-group">
                    <label for="purchase_price"><?= __('equipment_purchase_price') ?> (€)</label>
                    <input type="number" id="purchase_price" name="purchase_price" min="0" step="0.01" class="form-control glass-input" placeholder="ex: 450" value="<?= $val('purchase_price') ?>">
                </div>

                <div class="form-group">
                    <label for="warranty_end_date"><?= __('equipment_warranty_end') ?></label>
                    <input type="date" id="warranty_end_date" name="warranty_end_date" class="form-control glass-input" value="<?= $val('warranty_end_date') ?>">
                </div>

                <div class="form-group">
                    <label for="expiry_date"><?= __('equipment_expiry_date') ?></label>
                    <input type="date" id="expiry_date" name="expiry_date" class="form-control glass-input" value="<?= $val('expiry_date') ?>">
                </div>

                <div class="form-group">
                    <label for="next_service_date"><?= __('equipment_next_service') ?></label>
                    <input type="date" id="next_service_date" name="next_service_date" class="form-control glass-input" value="<?= $val('next_service_date') ?>">
                </div>
            </div>
        </div>

        <!-- Section 4: Extra -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('equipment_section_extra') ?></h3>

            <div class="form-group">
                <label for="manual_url"><?= __('equipment_manual_url') ?></label>
                <input type="url" id="manual_url" name="manual_url" class="form-control glass-input" placeholder="https://..." value="<?= $val('manual_url') ?>">
            </div>

            <div class="form-group" style="margin-bottom: 0;">
                <label for="notes"><?= __('equipment_notes') ?></label>
                <textarea id="notes" name="notes" rows="3" class="form-control glass-input" placeholder="<?= __('equipment_notes_placeholder') ?>"><?= $val('notes') ?></textarea>
            </div>
        </div>

        <div class="form-actions glass-card" style="display: flex; justify-content: flex-end; gap: 1rem; align-items: center;">
            <a href="?route=boat&id=<?= (int)$boat->id ?>#equipment" class="btn btn-outline"><?= __('cancel') ?></a>
            <button type="submit" class="btn btn-primary" style="margin: 0;"><?= $isEdit ? __('save_changes') : __('save_equipment') ?></button>
        </div>
    </form>

    <?php if ($isEdit): ?>
        <form action="?route=boat_equipment_delete" method="POST" style="margin-top: 1rem; text-align: center;" onsubmit="return confirm('<?= addslashes(__('confirm_delete_equipment')) ?>');">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="equipment_id" value="<?= (int)$equipment->id ?>">
            <button type="submit" class="btn" style="background: transparent; color: #dc3545; text-decoration: underline; border: none; padding: 0; cursor: pointer;"><?= __('delete_equipment') ?></button>
        </form>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
