<?php
$boat = $boat ?? null;
$isEdit = $boat !== null;
$pageTitle = ($isEdit ? __('edit_boat') : __('add_boat_title')) . ' - ' . __('site_title');

$val = function (string $field) use ($isEdit, $boat): string {
    if (isset($_POST[$field])) {
        return htmlspecialchars((string)$_POST[$field]);
    }
    if ($isEdit && isset($boat->$field) && $boat->$field !== null) {
        return htmlspecialchars((string)$boat->$field);
    }
    return '';
};

ob_start();
?>

<div class="form-container">
    <div class="glass-card mb-4" style="text-align: center;">
        <h2 style="margin-bottom: 0; font-size: 2rem; font-weight: 700;"><?= $isEdit ? __('edit_boat') : __('add_boat_title') ?></h2>
    </div>

    <form action="?route=<?= $isEdit ? 'edit_boat' : 'create_boat' ?>" method="POST" class="main-form">
        <?= \App\Core\Csrf::field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
        <?php endif; ?>

        <!-- Section 1: Identity -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('boat_section_identity') ?></h3>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="name"><?= __('boat_name') ?> <span class="required">*</span></label>
                    <input type="text" id="name" name="name" required class="form-control glass-input" placeholder="<?= __('boat_name_placeholder') ?>" value="<?= $val('name') ?>">
                </div>

                <div class="form-group">
                    <label for="boat_type"><?= __('boat_type') ?></label>
                    <select id="boat_type" name="boat_type" class="form-control glass-input">
                        <option value=""><?= __('boat_type_select') ?></option>
                        <?php $currentType = $_POST['boat_type'] ?? ($isEdit ? ($boat->boat_type ?? '') : ''); ?>
                        <?php foreach (\App\Models\Boat::TYPES as $type): ?>
                            <option value="<?= htmlspecialchars($type) ?>" <?= $currentType === $type ? 'selected' : '' ?>>
                                <?= htmlspecialchars(__('boat_type_' . $type)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="builder"><?= __('boat_builder') ?></label>
                    <input type="text" id="builder" name="builder" class="form-control glass-input" placeholder="<?= __('boat_builder_placeholder') ?>" value="<?= $val('builder') ?>">
                </div>

                <div class="form-group">
                    <label for="model"><?= __('boat_model') ?></label>
                    <input type="text" id="model" name="model" class="form-control glass-input" placeholder="<?= __('boat_model_placeholder') ?>" value="<?= $val('model') ?>">
                </div>

                <div class="form-group">
                    <label for="year"><?= __('boat_year') ?></label>
                    <input type="number" id="year" name="year" min="1800" max="2100" step="1" class="form-control glass-input" placeholder="ex: 2018" value="<?= $val('year') ?>">
                </div>

                <div class="form-group">
                    <label for="home_port"><?= __('boat_home_port') ?></label>
                    <input type="text" id="home_port" name="home_port" class="form-control glass-input" placeholder="<?= __('boat_home_port_placeholder') ?>" value="<?= $val('home_port') ?>">
                </div>
            </div>
        </div>

        <!-- Section 2: Dimensions & Technical Specs -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('boat_section_specs') ?></h3>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="length_m"><?= __('boat_length') ?> (m)</label>
                    <input type="number" id="length_m" name="length_m" min="0" step="0.01" class="form-control glass-input" placeholder="ex: 9.85" value="<?= $val('length_m') ?>">
                </div>

                <div class="form-group">
                    <label for="beam_m"><?= __('boat_beam') ?> (m)</label>
                    <input type="number" id="beam_m" name="beam_m" min="0" step="0.01" class="form-control glass-input" placeholder="ex: 3.23" value="<?= $val('beam_m') ?>">
                </div>

                <div class="form-group">
                    <label for="draft_m"><?= __('boat_draft') ?> (m)</label>
                    <input type="number" id="draft_m" name="draft_m" min="0" step="0.01" class="form-control glass-input" placeholder="ex: 1.90" value="<?= $val('draft_m') ?>">
                </div>

                <div class="form-group">
                    <label for="air_draft_m"><?= __('boat_air_draft') ?> (m)</label>
                    <input type="number" id="air_draft_m" name="air_draft_m" min="0" step="0.01" class="form-control glass-input" placeholder="ex: 14.50" value="<?= $val('air_draft_m') ?>">
                </div>

                <div class="form-group">
                    <label for="displacement_kg"><?= __('boat_displacement') ?> (kg)</label>
                    <input type="number" id="displacement_kg" name="displacement_kg" min="0" step="1" class="form-control glass-input" placeholder="ex: 3750" value="<?= $val('displacement_kg') ?>">
                </div>

                <div class="form-group">
                    <label for="sail_area_m2"><?= __('boat_sail_area') ?> (m²)</label>
                    <input type="number" id="sail_area_m2" name="sail_area_m2" min="0" step="0.1" class="form-control glass-input" placeholder="ex: 55.2" value="<?= $val('sail_area_m2') ?>">
                </div>

                <div class="form-group">
                    <label for="fuel_capacity_l"><?= __('boat_fuel_capacity') ?> (L)</label>
                    <input type="number" id="fuel_capacity_l" name="fuel_capacity_l" min="0" step="1" class="form-control glass-input" placeholder="ex: 75" value="<?= $val('fuel_capacity_l') ?>">
                </div>

                <div class="form-group">
                    <label for="water_capacity_l"><?= __('boat_water_capacity') ?> (L)</label>
                    <input type="number" id="water_capacity_l" name="water_capacity_l" min="0" step="1" class="form-control glass-input" placeholder="ex: 160" value="<?= $val('water_capacity_l') ?>">
                </div>

                <div class="form-group">
                    <label for="engine"><?= __('boat_engine') ?></label>
                    <input type="text" id="engine" name="engine" class="form-control glass-input" placeholder="<?= __('boat_engine_placeholder') ?>" value="<?= $val('engine') ?>">
                </div>
            </div>
        </div>

        <!-- Section 3: Registration & Radio -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('boat_section_admin') ?></h3>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="registration_number"><?= __('boat_registration') ?></label>
                    <input type="text" id="registration_number" name="registration_number" class="form-control glass-input" placeholder="ex: LR 123456" value="<?= $val('registration_number') ?>">
                </div>

                <div class="form-group">
                    <label for="hin"><?= __('boat_hin') ?></label>
                    <input type="text" id="hin" name="hin" class="form-control glass-input" placeholder="ex: FR-BEY12345A404" value="<?= $val('hin') ?>">
                </div>

                <div class="form-group">
                    <label for="flag"><?= __('boat_flag') ?></label>
                    <input type="text" id="flag" name="flag" class="form-control glass-input" placeholder="<?= __('boat_flag_placeholder') ?>" value="<?= $val('flag') ?>">
                </div>

                <div class="form-group">
                    <label for="mmsi"><?= __('boat_mmsi') ?></label>
                    <input type="text" id="mmsi" name="mmsi" class="form-control glass-input" placeholder="ex: 227123456" value="<?= $val('mmsi') ?>">
                </div>

                <div class="form-group">
                    <label for="call_sign"><?= __('boat_call_sign') ?></label>
                    <input type="text" id="call_sign" name="call_sign" class="form-control glass-input" placeholder="ex: F1234" value="<?= $val('call_sign') ?>">
                </div>
            </div>
        </div>

        <!-- Section 4: Notes -->
        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('boat_section_notes') ?></h3>
            <div class="form-group" style="margin-bottom: 0;">
                <label for="notes"><?= __('boat_notes_label') ?></label>
                <textarea id="notes" name="notes" rows="4" class="form-control glass-input" placeholder="<?= __('boat_notes_placeholder') ?>"><?= $val('notes') ?></textarea>
            </div>
        </div>

        <div class="form-actions glass-card" style="display: flex; justify-content: flex-end; gap: 1rem; align-items: center;">
            <a href="<?= $isEdit ? '?route=boat&id=' . (int)$boat->id : '?route=boats' ?>" class="btn btn-outline"><?= __('cancel') ?></a>
            <button type="submit" class="btn btn-primary" style="margin: 0;"><?= $isEdit ? __('save_changes') : __('save_boat') ?></button>
        </div>
    </form>

    <?php if ($isEdit && !empty($canDeleteBoat)): ?>
        <form action="?route=delete_boat" method="POST" style="margin-top: 1rem; text-align: center;" data-confirm="<?= htmlspecialchars(__('confirm_delete_boat'), ENT_QUOTES, 'UTF-8') ?>">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
            <button type="submit" class="btn" style="background: transparent; color: #dc3545; text-decoration: underline; border: none; padding: 0; cursor: pointer;"><?= __('delete_boat') ?></button>
        </form>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
