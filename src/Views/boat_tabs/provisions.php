<?php
$provisionsList = $provisionsList ?? [];
$provisionsSummary = $provisionsSummary ?? ['total_items' => 0, 'total_units' => 0, 'alerts_count' => 0];
$presentCategories = [];
foreach ($provisionsList as $provItem) {
    $presentCategories[$provItem->category] = true;
}

$categoryLabels = [];
foreach (\App\Models\BoatProvision::CATEGORIES as $cat) {
    $categoryLabels[$cat] = __('prov_cat_' . $cat);
}
?>

<section id="provisions" data-boat-id="<?= (int)$boat->id ?>">
    <div class="dashboard-header" style="margin-bottom: 1rem;">
        <div class="d-flex align-items-center" style="gap: 0.65rem; flex-wrap: wrap;">
            <h2 class="boat-section-heading" style="margin-bottom: 0;">
                <?= __('boat_provisions_title') ?>
                (<span id="provisionsTotalUnits"><?= (int)$provisionsSummary['total_units'] ?></span>)
            </h2>
            <?php if ((int)$provisionsSummary['alerts_count'] > 0): ?>
                <span class="badge badge-eq-alert" id="provisionsAlertsBadge">
                    ⚠️ <?= (int)$provisionsSummary['alerts_count'] ?>
                    <?= ((int)$provisionsSummary['alerts_count']) > 1 ? __('provision_alerts_plural') : __('provision_alerts_singular') ?>
                </span>
            <?php endif; ?>
        </div>
        <div class="d-flex align-items-center" style="gap: 0.5rem; flex-wrap: wrap;">
            <button type="button" id="btnOpenScanner" class="btn btn-primary btn-sm">📷 <?= __('provision_scan_btn') ?></button>
            <a href="?route=boat_provision_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm">+ <?= __('add_provision') ?></a>
        </div>
    </div>

    <!-- Inline Barcode Scanner Panel -->
    <div id="scannerPanel" class="scanner-panel glass-card mb-4" hidden>
        <div class="scanner-panel-header">
            <h3 style="margin: 0;">📷 <?= __('provision_scanner_title') ?></h3>
            <button type="button" id="btnCloseScanner" class="btn btn-outline btn-xs"><?= __('provision_scanner_done') ?></button>
        </div>

        <div class="scanner-action-label"><?= __('provision_scan_action_label') ?></div>
        <div class="scanner-mode-toggle" role="tablist">
            <button type="button" class="scanner-mode-btn active mode-add" data-mode="add">
                + <?= __('provision_mode_add') ?>
            </button>
            <button type="button" class="scanner-mode-btn mode-remove" data-mode="remove">
                &minus; <?= __('provision_mode_remove') ?>
            </button>
        </div>

        <div id="scannerModeHint" class="scanner-mode-hint mode-add">
            <?= __('provision_mode_add_hint') ?>
        </div>

        <div id="scannerFeedback" class="scanner-feedback" hidden></div>

        <div id="scannerPausedActions" class="scanner-paused-actions" hidden>
            <button type="button" id="btnScanNext" class="btn btn-primary btn-sm">📷 <?= __('provision_scan_next') ?></button>
            <button type="button" id="btnScanRepeat" class="btn btn-outline btn-sm" hidden>+1</button>
        </div>

        <div id="scannerCameraPanel">
            <div id="scannerViewport" class="scanner-viewport mode-add">
                <div class="scanner-placeholder text-muted text-sm"><?= __('provision_camera_starting') ?></div>
            </div>

            <details id="scannerManualDetails" class="scanner-manual-details mt-3">
                <summary>⌨️ <?= __('provision_manual_toggle') ?></summary>
                <form id="manualBarcodeForm" class="scanner-manual-form mt-2">
                    <input type="text" id="manualBarcodeInput" inputmode="numeric" class="form-control glass-input boat-spec-mono" placeholder="<?= __('provision_manual_barcode_placeholder') ?>">
                    <button type="submit" id="manualBarcodeSubmit" class="btn btn-primary btn-sm" style="white-space: nowrap;"><?= __('provision_manual_add_btn') ?></button>
                </form>
            </details>
        </div>

        <!-- Quick-add form shown when a scanned barcode isn't in the boat yet -->
        <form id="scannerQuickAddForm" class="scanner-quick-add mt-3" hidden>
            <div class="d-flex justify-content-between align-items-center mb-2">
                <strong id="quickAddHeader"><?= __('provision_new_product_title') ?></strong>
                <span id="quickAddBarcodeLabel" class="boat-spec-mono text-muted text-sm"></span>
            </div>
            <input type="hidden" id="quickAddBarcode" name="barcode">

            <div class="form-grid-2">
                <div class="form-group">
                    <label for="quickAddName"><?= __('provision_name') ?> <span class="required">*</span></label>
                    <input type="text" id="quickAddName" name="name" required class="form-control glass-input" placeholder="<?= __('provision_name_placeholder') ?>">
                </div>
                <div class="form-group">
                    <label for="quickAddBrand"><?= __('provision_brand') ?></label>
                    <input type="text" id="quickAddBrand" name="brand" class="form-control glass-input">
                </div>
            </div>

            <div class="form-grid-3">
                <div class="form-group">
                    <label for="quickAddCategory"><?= __('provision_category') ?></label>
                    <select id="quickAddCategory" name="category" class="form-control glass-input">
                        <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
                            <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars(__('prov_cat_' . $cat)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="form-group">
                    <label for="quickAddQuantity"><?= __('provision_quantity') ?></label>
                    <input type="number" id="quickAddQuantity" name="quantity" min="1" max="9999" value="1" class="form-control glass-input">
                </div>
                <div class="form-group">
                    <label for="quickAddUnit"><?= __('provision_unit') ?></label>
                    <input type="text" id="quickAddUnit" name="unit" class="form-control glass-input" placeholder="<?= __('provision_unit_placeholder') ?>">
                </div>
            </div>

            <div class="form-group">
                <label for="quickAddExpiry"><?= __('provision_expiry_date') ?></label>
                <input type="date" id="quickAddExpiry" name="expiry_date" class="form-control glass-input">
            </div>

            <div class="d-flex justify-content-between mt-3" style="gap: 0.5rem;">
                <button type="button" id="btnCancelQuickAdd" class="btn btn-outline btn-sm"><?= __('cancel') ?></button>
                <button type="submit" class="btn btn-primary btn-sm"><?= __('provision_quick_add_submit') ?></button>
            </div>
        </form>
    </div>

    <div id="provisionsEmptyState" class="glass-card" style="text-align: center; padding: 2rem; <?= empty($provisionsList) ? '' : 'display: none;' ?>">
        <p class="text-muted mb-3"><?= __('provisions_empty') ?></p>
        <div class="d-flex justify-content-center" style="gap: 0.6rem; flex-wrap: wrap;">
            <button type="button" class="btn btn-primary btn-sm js-open-scanner">📷 <?= __('provision_scan_first') ?></button>
            <a href="?route=boat_provision_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm"><?= __('add_provision') ?></a>
        </div>
    </div>

    <?php if (!empty($provisionsList)): ?>
        <?php if (count($presentCategories) > 1): ?>
            <div class="boat-filter-bar mb-3" id="provisionsCategoryFilter">
                <button type="button" class="boat-filter-pill active" data-category="all"><?= __('equipment_all_categories') ?></button>
                <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
                    <?php if (isset($presentCategories[$cat])): ?>
                        <button type="button" class="boat-filter-pill" data-category="<?= htmlspecialchars($cat) ?>">
                            <?= htmlspecialchars(__('prov_cat_' . $cat)) ?>
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div class="provisions-grid" id="provisionsGrid" style="<?= empty($provisionsList) ? 'display: none;' : '' ?>">
        <?php foreach ($provisionsList as $prov): ?>
            <?php $expiryAlert = $prov->getExpiryAlert(); ?>
            <article class="glass-card provision-card"
                     data-provision-id="<?= (int)$prov->id ?>"
                     data-category="<?= htmlspecialchars($prov->category) ?>"
                     data-barcode="<?= htmlspecialchars($prov->barcode ?? '') ?>">
                <div class="provision-card-top">
                    <div class="equipment-card-title-group">
                        <span class="equipment-cat-icon" aria-hidden="true"><?= $prov->getCategoryIcon() ?></span>
                        <div>
                            <h3 class="equipment-card-title"><?= htmlspecialchars($prov->name) ?></h3>
                            <div class="text-muted text-sm">
                                <?= htmlspecialchars(__('prov_cat_' . $prov->category)) ?>
                                <?php if ($prov->brand): ?>
                                    &bull; <?= htmlspecialchars($prov->brand) ?>
                                <?php endif; ?>
                                <?php if ($prov->unit): ?>
                                    &bull; <?= htmlspecialchars($prov->unit) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="provision-stepper" aria-label="<?= __('provision_quantity') ?>">
                        <button type="button" class="stepper-btn stepper-minus" data-action="adjust" data-delta="-1" title="-1">&minus;</button>
                        <span class="stepper-value"><?= (int)$prov->quantity ?></span>
                        <button type="button" class="stepper-btn stepper-plus" data-action="adjust" data-delta="1" title="+1">+</button>
                    </div>
                </div>

                <div class="provision-card-bottom">
                    <div class="equipment-badges">
                        <?php if ($expiryAlert === 'expired'): ?>
                            <span class="badge badge-eq-danger">⚠️ <?= __('eq_alert_expired') ?> (<?= htmlspecialchars($prov->expiry_date) ?>)</span>
                        <?php elseif ($expiryAlert === 'soon'): ?>
                            <span class="badge badge-eq-warn">⏳ <?= __('eq_alert_expiring_soon') ?> (<?= htmlspecialchars($prov->expiry_date) ?>)</span>
                        <?php elseif ($prov->expiry_date): ?>
                            <span class="equipment-meta-item">📆 <?= htmlspecialchars($prov->expiry_date) ?></span>
                        <?php endif; ?>
                        <?php if ($prov->barcode): ?>
                            <span class="equipment-meta-item boat-spec-mono">║▌ <?= htmlspecialchars($prov->barcode) ?></span>
                        <?php endif; ?>
                    </div>
                    <a href="?route=boat_provision_edit&id=<?= (int)$prov->id ?>" class="btn btn-outline btn-xs"><?= __('edit') ?></a>
                </div>

                <?php if ($prov->notes): ?>
                    <p class="equipment-notes text-sm text-muted"><?= nl2br(htmlspecialchars($prov->notes)) ?></p>
                <?php endif; ?>
            </article>
        <?php endforeach; ?>
    </div>
</section>

<!-- Toast notification (for +/- updates and Undo on delete) -->
<div id="provisionToast" class="provision-toast" role="status" aria-live="polite" hidden>
    <span id="provisionToastText"></span>
    <div class="provision-toast-actions">
        <button type="button" id="provisionToastUndo" class="btn btn-outline btn-xs" hidden><?= __('provision_undo') ?></button>
        <button type="button" id="provisionToastClose" class="btn btn-primary btn-xs">OK</button>
    </div>
</div>

<?php
$provisionsJsConfig = [
    'categoryLabels' => $categoryLabels,
    'i18n' => [
        'edit' => __('edit'),
        'expired' => __('eq_alert_expired'),
        'soon' => __('eq_alert_expiring_soon'),
        'removedFinished' => __('provision_removed_empty'),
        'restored' => __('provision_restored'),
        'scanAdded' => __('provision_scan_added'),
        'scanRemoved' => __('provision_scan_removed'),
        'scanNotFound' => __('provision_scan_not_found'),
        'offFound' => __('provision_lookup_found'),
        'offNotFound' => __('provision_lookup_not_found'),
        'cameraError' => __('provision_camera_error'),
        'cameraStarting' => __('provision_camera_starting'),
        'networkError' => __('provision_lookup_error'),
        'modeAddHint' => __('provision_mode_add_hint'),
        'modeRemoveHint' => __('provision_mode_remove_hint'),
        'manualAddBtn' => __('provision_manual_add_btn'),
        'manualRemoveBtn' => __('provision_manual_remove_btn'),
        'scanAddAnother' => __('provision_scan_add_another'),
        'scanRemoveAnother' => __('provision_scan_remove_another'),
    ],
];
?>
<script id="provisionsConfig" type="application/json"><?= json_encode($provisionsJsConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="js/boat-provisions.js?v=<?= @filemtime(PUBLIC_PATH . '/js/boat-provisions.js') ?: 1 ?>" defer></script>
