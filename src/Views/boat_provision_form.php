<?php
$provision = $provision ?? null;
$isEdit = $provision !== null;
$isGroupEdit = $isEdit && !empty($isGroupEdit);
$groupTotalUnits = (int)($groupTotalUnits ?? ($isEdit ? max(1, (int)$provision->quantity) : 1));
$pageTitle = ($isEdit ? __('edit_provision') : __('add_provision_title')) . ' - ' . $boat->name . ' - ' . __('site_title');

$val = function (string $field, string $default = '') use ($isEdit, $provision): string {
    if (isset($_POST[$field]) && is_string($_POST[$field])) {
        return htmlspecialchars($_POST[$field]);
    }
    if ($isEdit && isset($provision->$field) && $provision->$field !== null) {
        return htmlspecialchars((string)$provision->$field);
    }
    return htmlspecialchars($default);
};

$currentCategory = (isset($_POST['category']) && is_string($_POST['category']))
    ? $_POST['category']
    : ($isEdit ? $provision->category : 'canned');

ob_start();
?>

<div class="mb-3">
    <a href="?route=boat&id=<?= (int)$boat->id ?>&tab=provisions" class="text-sm text-muted boat-back-link">&larr; <?= htmlspecialchars($boat->name) ?></a>
</div>

<div class="form-container">
    <div class="glass-card mb-4" style="text-align: center;">
        <h2 style="margin-bottom: 0.25rem; font-size: 1.85rem; font-weight: 700;"><?= $isEdit ? __('edit_provision') : __('add_provision_title') ?></h2>
        <p class="text-muted text-sm" style="margin: 0;"><?= $boat->getTypeIcon() ?> <?= htmlspecialchars($boat->name) ?></p>
    </div>

    <form action="?route=<?= $isEdit ? 'boat_provision_edit' : 'boat_provision_create' ?>" method="POST" class="main-form">
        <?= \App\Core\Csrf::field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="provision_id" value="<?= (int)$provision->id ?>">
        <?php else: ?>
            <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
        <?php endif; ?>

        <?php if ($isGroupEdit): ?>
            <div class="glass-card mb-4" style="border-color: rgba(2, 132, 199, 0.3); background: rgba(2, 132, 199, 0.06); padding: 0.85rem 1rem;">
                <p class="text-sm" style="margin: 0; color: var(--text-primary);">
                    ℹ️ <?= htmlspecialchars(str_replace('{count}', (string)$groupTotalUnits, __('provision_group_edit_banner'))) ?>
                </p>
            </div>
        <?php endif; ?>

        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= __('provision_section_product') ?></h3>

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="name"><?= __('provision_name') ?> <span class="required">*</span></label>
                    <input type="text" id="name" name="name" required class="form-control glass-input" placeholder="<?= __('provision_name_placeholder') ?>" value="<?= $val('name') ?>">
                </div>

                <div class="form-group">
                    <label for="brand"><?= __('provision_brand') ?></label>
                    <input type="text" id="brand" name="brand" class="form-control glass-input" placeholder="<?= __('provision_brand_placeholder') ?>" value="<?= $val('brand') ?>">
                </div>

                <div class="form-group">
                    <label for="category"><?= __('provision_category') ?></label>
                    <select id="category" name="category" class="form-control glass-input">
                        <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>" <?= $currentCategory === $cat ? 'selected' : '' ?>>
                                <?= htmlspecialchars(\App\Models\BoatProvision::categoryIcon($cat) . ' ' . __('prov_cat_' . $cat)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="form-group">
                    <label for="barcode"><?= __('provision_barcode') ?></label>
                    <div class="d-flex" style="gap: 0.5rem;">
                        <input type="text" id="barcode" name="barcode" inputmode="numeric" class="form-control glass-input boat-spec-mono" placeholder="3017620422003" value="<?= $val('barcode') ?>">
                        <button type="button" id="btnLookupBarcode" class="btn btn-outline btn-sm" style="white-space: nowrap;"><?= __('provision_lookup_btn') ?></button>
                    </div>
                    <small id="barcodeLookupStatus" class="text-muted text-sm" style="display: block; margin-top: 0.25rem;"></small>
                </div>
            </div>
        </div>

        <div class="form-section glass-card mb-4">
            <h3 class="form-section-title"><?= $isEdit ? __('provision_section_format_notes') : __('provision_section_stock') ?></h3>

            <?php if ($isEdit): ?>
                <div class="form-group">
                    <label for="unit"><?= __('provision_unit') ?></label>
                    <input type="text" id="unit" name="unit" class="form-control glass-input" placeholder="<?= __('provision_unit_placeholder') ?>" value="<?= $val('unit') ?>">
                </div>
            <?php else: ?>
                <div class="form-grid-2">
                    <div class="form-group">
                        <label for="quantity"><?= __('provision_quantity') ?></label>
                        <input type="number" id="quantity" name="quantity" min="1" max="200" step="1" class="form-control glass-input" value="<?= $val('quantity', '1') ?>">
                    </div>

                    <div class="form-group">
                        <label for="unit"><?= __('provision_unit') ?></label>
                        <input type="text" id="unit" name="unit" class="form-control glass-input" placeholder="<?= __('provision_unit_placeholder') ?>" value="<?= $val('unit') ?>">
                    </div>

                    <div class="form-group">
                        <label for="added_date"><?= __('provision_added_date') ?></label>
                        <input type="date" id="added_date" name="added_date" class="form-control glass-input" value="<?= $val('added_date', date('Y-m-d')) ?>">
                    </div>

                    <div class="form-group">
                        <label for="expiry_date"><?= __('provision_expiry_date') ?></label>
                        <input type="date" id="expiry_date" name="expiry_date" class="form-control glass-input" value="<?= $val('expiry_date') ?>">
                    </div>
                </div>

                <?php
                    if (isset($_POST['remaining_pct']) && is_numeric($_POST['remaining_pct'])) {
                        $currentLevel = \App\Models\BoatProvision::sanitizeRemainingPct($_POST['remaining_pct']);
                    } elseif (isset($_POST['name'])) {
                        $currentLevel = !empty($_POST['is_opened']) ? 50 : 100;
                    } else {
                        $currentLevel = 100;
                    }
                ?>
                <div class="form-group mt-2">
                    <label style="display: block; margin-bottom: 0.4rem;"><?= __('provision_level_label') ?></label>
                    <div class="provision-level-radios" role="radiogroup" aria-label="<?= htmlspecialchars(__('provision_level_label')) ?>">
                        <?php foreach (\App\Models\BoatProvision::REMAINING_LEVELS as $lvl): ?>
                            <label class="provision-level-radio">
                                <input type="radio" name="remaining_pct" value="<?= $lvl ?>" <?= $currentLevel === $lvl ? 'checked' : '' ?>>
                                <span class="provision-level-radio-pill level-<?= $lvl ?>"><?= $lvl === 100 ? __('provision_level_sealed_option') : ($lvl . '%') ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <div class="form-group mt-2">
                <label for="notes"><?= __('provision_notes') ?></label>
                <textarea id="notes" name="notes" rows="3" class="form-control glass-input" placeholder="<?= __('provision_notes_placeholder') ?>"><?= $val('notes') ?></textarea>
            </div>
        </div>

        <div class="form-actions">
            <a href="?route=boat&id=<?= (int)$boat->id ?>&tab=provisions" class="btn btn-outline"><?= __('cancel') ?></a>
            <button type="submit" class="btn btn-primary"><?= $isEdit ? __('save_changes') : __('add_provision') ?></button>
        </div>
    </form>

    <?php if ($isEdit): ?>
        <?php
            $deleteTitle = $isGroupEdit
                ? str_replace('{count}', (string)$groupTotalUnits, __('delete_provision_group'))
                : __('delete_provision');
            $deleteWarning = $isGroupEdit
                ? str_replace('{count}', (string)$groupTotalUnits, __('delete_provision_group_warning'))
                : __('delete_provision_warning');
            $deleteConfirm = $isGroupEdit
                ? str_replace('{count}', (string)$groupTotalUnits, __('confirm_delete_provision_group'))
                : __('confirm_delete_provision');
        ?>
        <div class="glass-card mt-4" style="border-color: rgba(239, 68, 68, 0.25);">
            <div class="d-flex justify-content-between align-items-center" style="gap: 1rem; flex-wrap: wrap;">
                <div>
                    <h3 style="color: var(--error); margin-bottom: 0.25rem;"><?= htmlspecialchars($deleteTitle) ?></h3>
                    <p class="text-muted text-sm" style="margin: 0;"><?= htmlspecialchars($deleteWarning) ?></p>
                </div>
                <form action="?route=boat_provision_delete" method="POST" style="margin: 0;" data-confirm="<?= htmlspecialchars($deleteConfirm, ENT_QUOTES, 'UTF-8') ?>">
                    <?= \App\Core\Csrf::field() ?>
                    <input type="hidden" name="provision_id" value="<?= (int)$provision->id ?>">
                    <?php if ($isGroupEdit): ?>
                        <input type="hidden" name="delete_scope" value="group">
                    <?php endif; ?>
                    <button type="submit" class="btn btn-outline btn-sm" style="color: var(--error); border-color: rgba(239,68,68,0.4);"><?= htmlspecialchars($deleteTitle) ?></button>
                </form>
            </div>
        </div>
    <?php endif; ?>
</div>

<script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
document.addEventListener('DOMContentLoaded', function() {
    const btn = document.getElementById('btnLookupBarcode');
    const barcodeInput = document.getElementById('barcode');
    const statusEl = document.getElementById('barcodeLookupStatus');
    if (!btn || !barcodeInput) return;

    btn.addEventListener('click', async function() {
        const code = barcodeInput.value.trim();
        if (!code) return;
        btn.disabled = true;
        statusEl.textContent = <?= json_encode(__('provision_lookup_loading')) ?>;
        try {
            const resp = await fetch('?route=api/boat/provisions/lookup&barcode=' + encodeURIComponent(code));
            const data = await resp.json();
            if (data.ok && data.lookup && data.lookup.found) {
                const nameEl = document.getElementById('name');
                const brandEl = document.getElementById('brand');
                const unitEl = document.getElementById('unit');
                const catEl = document.getElementById('category');
                if (data.lookup.name) nameEl.value = data.lookup.name;
                if (data.lookup.brand) brandEl.value = data.lookup.brand;
                if (data.lookup.unit) unitEl.value = data.lookup.unit;
                if (data.lookup.category && catEl) catEl.value = data.lookup.category;
                statusEl.textContent = <?= json_encode(__('provision_lookup_found')) ?>;
            } else if (resp.status === 429 && data.error) {
                // Hourly lookup quota reached: say so instead of a misleading "not found"
                statusEl.textContent = data.error;
            } else {
                statusEl.textContent = <?= json_encode(__('provision_lookup_not_found')) ?>;
            }
        } catch (err) {
            statusEl.textContent = <?= json_encode(__('provision_lookup_error')) ?>;
        } finally {
            btn.disabled = false;
        }
    });
});
</script>

<?php
$content = ob_get_clean();
require SRC_PATH . '/Views/layout.php';
