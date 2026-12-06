<?php
$provisionsList = $provisionsList ?? [];
$provisionsSummary = $provisionsSummary ?? ['total_items' => 0, 'total_units' => 0, 'alerts_count' => 0];
$provisionGroups = \App\Models\BoatProvision::groupByProduct($provisionsList);

$presentCategories = [];
foreach ($provisionsList as $provItem) {
    $presentCategories[$provItem->category] = true;
}

$categoryLabels = [];
$categoryIcons = [];
foreach (\App\Models\BoatProvision::CATEGORIES as $cat) {
    $categoryLabels[$cat] = __('prov_cat_' . $cat);
    $categoryIcons[$cat] = \App\Models\BoatProvision::categoryIcon($cat);
}

$bulkPresets = [];
foreach (explode(',', __('provision_bulk_presets')) as $rawPreset) {
    $parts = explode(':', trim($rawPreset));
    $pName = trim($parts[0] ?? '');
    $pCat = trim($parts[1] ?? 'fresh');
    if ($pName !== '') {
        $bulkPresets[] = [
            'name' => $pName,
            'category' => in_array($pCat, \App\Models\BoatProvision::CATEGORIES, true) ? $pCat : 'fresh',
        ];
    }
}
?>

<section id="provisions" data-boat-id="<?= (int)$boat->id ?>">
    <div class="dashboard-header" style="margin-bottom: 1rem;">
        <div class="d-flex align-items-center" style="gap: 0.65rem; flex-wrap: wrap;">
            <h2 class="boat-section-heading" style="margin-bottom: 0;">
                <?= __('boat_provisions_title') ?>
                (<span id="provisionsTotalUnits"><?= (int)$provisionsSummary['total_units'] ?></span>)
            </h2>
            <span class="badge badge-eq-alert" id="provisionsAlertsBadge" <?= (int)$provisionsSummary['alerts_count'] <= 0 ? 'hidden' : '' ?>>
                ⚠️ <?= (int)$provisionsSummary['alerts_count'] ?>
                <?= ((int)$provisionsSummary['alerts_count']) > 1 ? __('provision_alerts_plural') : __('provision_alerts_singular') ?>
            </span>
        </div>
        <div class="d-flex align-items-center" style="gap: 0.5rem; flex-wrap: wrap;">
            <button type="button" id="btnOpenScanner" class="btn btn-primary btn-sm">📷 <?= __('provision_scan_btn') ?></button>
            <a href="?route=boat_provision_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm js-open-no-barcode">🥗 + <?= __('provision_no_barcode_btn') ?></a>
        </div>
    </div>

    <!-- Full-Screen Barcode Scanner & Provisioning Overlay -->
    <div id="scannerPanel" class="scanner-panel scanner-fullscreen" role="dialog" aria-modal="true" aria-labelledby="scannerDialogTitle" hidden>
        <div class="scanner-fs-header">
            <div class="scanner-fs-header-info">
                <h3 id="scannerDialogTitle" class="scanner-fs-title">📷 <?= __('provision_scanner_title') ?></h3>
                <div class="scanner-fs-subtitle">
                    <span><?= $boat->getTypeIcon() ?> <?= htmlspecialchars($boat->name) ?></span>
                    <span>&bull;</span>
                    <span><?= __('boat_tab_provisions') ?> : <strong id="scannerTotalUnits"><?= (int)$provisionsSummary['total_units'] ?></strong></span>
                </div>
            </div>
            <button type="button" id="btnCloseScanner" class="btn btn-primary btn-sm scanner-done-btn">✓ <?= __('provision_scanner_done') ?></button>
        </div>

        <div id="scannerFsBody" class="scanner-fs-body">
            <div id="scannerTopControls" class="scanner-top-controls">
                <div class="scanner-mode-toggle" role="tablist" aria-label="<?= htmlspecialchars(__('provision_scan_action_label')) ?>">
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
            </div>

            <div id="scannerFeedback" class="scanner-feedback" role="status" aria-live="polite" hidden></div>

            <div id="scannerPausedActions" class="scanner-paused-actions" hidden>
                <button type="button" id="btnScanRepeat" class="btn btn-outline btn-sm" hidden>+1</button>
            </div>

            <!-- STATE 1: Camera Viewfinder -->
            <div id="scannerCameraPanel" class="scanner-camera-panel">
                <div class="scanner-stage">
                    <div id="scannerViewport" class="scanner-viewport mode-add">
                        <div class="scanner-placeholder text-muted text-sm"><?= __('provision_camera_starting') ?></div>
                    </div>
                </div>

                <div class="scanner-bottom-dock">
                    <button type="button" id="btnSwitchToNoBarcode" class="scanner-nobarcode-cta">
                        <span aria-hidden="true">🥗</span>
                        <span id="btnSwitchToNoBarcodeLabel"><?= __('provision_no_barcode_short') ?></span>
                    </button>

                    <details id="scannerManualDetails" class="scanner-manual-details">
                        <summary>⌨️ <?= __('provision_manual_toggle') ?></summary>
                        <form id="manualBarcodeForm" class="scanner-manual-form mt-2">
                            <input type="text" id="manualBarcodeInput" inputmode="numeric" class="form-control glass-input boat-spec-mono" placeholder="<?= __('provision_manual_barcode_placeholder') ?>">
                            <button type="submit" id="manualBarcodeSubmit" class="btn btn-primary btn-sm" style="white-space: nowrap;"><?= __('provision_manual_add_btn') ?></button>
                        </form>
                    </details>
                </div>
            </div>

            <!-- STATE 2: Post-Scan Automatic DLC Prompt (known product in +Add mode) -->
            <div id="scannerDlcPanel" class="scanner-sheet-card" hidden>
                <div class="scanner-dlc-confirmed">
                    <span class="scanner-dlc-badge">✓ <?= __('provision_dlc_step_badge') ?></span>
                    <div class="scanner-dlc-product-row">
                        <span id="dlcProductIcon" class="equipment-cat-icon" aria-hidden="true">🥫</span>
                        <div>
                            <h4 id="dlcProductName" class="scanner-dlc-product-name"></h4>
                            <div id="dlcProductMeta" class="text-muted text-sm"></div>
                        </div>
                    </div>
                </div>

                <div class="scanner-dlc-qty-row">
                    <span class="scanner-dlc-qty-label" id="dlcBatchQtyLabel"><?= __('provision_dlc_batch_qty') ?></span>
                    <div class="provision-stepper" role="group" aria-labelledby="dlcBatchQtyLabel">
                        <button type="button" class="stepper-btn" id="btnDlcQtyMinus" aria-label="-1">&minus;</button>
                        <span class="stepper-value" id="dlcBatchQtyValue">1</span>
                        <button type="button" class="stepper-btn" id="btnDlcQtyPlus" aria-label="+1">+</button>
                    </div>
                </div>

                <form id="scannerDlcForm" class="scanner-dlc-form">
                    <div class="form-group" style="margin-bottom: 0.75rem;">
                        <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 0.35rem;">
                            <label for="dlcDateInput" style="margin-bottom: 0;"><?= __('provision_dlc_step_title') ?></label>
                            <span class="scanner-optional-pill"><?= __('provision_dlc_optional') ?></span>
                        </div>
                        <p class="text-muted text-sm" style="margin: 0 0 0.6rem 0;"><?= __('provision_dlc_step_hint') ?></p>
                        <input type="date" id="dlcDateInput" class="form-control glass-input scanner-date-input">
                        <div class="scanner-date-presets" data-target-input="dlcDateInput">
                            <button type="button" class="scanner-preset-chip" data-offset-days="3"><?= __('provision_dlc_plus_3d') ?></button>
                            <button type="button" class="scanner-preset-chip" data-offset-days="7"><?= __('provision_dlc_plus_7d') ?></button>
                            <button type="button" class="scanner-preset-chip" data-offset-days="15"><?= __('provision_dlc_plus_15d') ?></button>
                            <button type="button" class="scanner-preset-chip" data-offset-months="1"><?= __('provision_dlc_plus_1m') ?></button>
                            <button type="button" class="scanner-preset-chip" data-offset-months="6"><?= __('provision_dlc_plus_6m') ?></button>
                            <button type="button" class="scanner-preset-chip" data-offset-months="12"><?= __('provision_dlc_plus_1y') ?></button>
                            <button type="button" class="scanner-preset-chip scanner-preset-clear" data-clear-date="1"><?= __('provision_dlc_clear') ?></button>
                        </div>
                    </div>

                    <div class="scanner-sheet-actions">
                        <button type="button" id="btnDlcSkip" class="btn btn-outline scanner-action-btn"><?= __('provision_dlc_skip_btn') ?></button>
                        <button type="submit" id="btnDlcSave" class="btn btn-primary scanner-action-btn"><?= __('provision_dlc_save_btn') ?></button>
                    </div>

                    <div class="scanner-dlc-undo-wrap">
                        <button type="button" id="btnDlcUndoAdd" class="scanner-link-danger"><?= __('provision_dlc_undo_btn') ?></button>
                    </div>
                </form>
            </div>

            <!-- STATE 3: Quick-add form when a scanned barcode isn't in the boat yet -->
            <form id="scannerQuickAddForm" class="scanner-sheet-card scanner-quick-add" hidden>
                <div class="d-flex justify-content-between align-items-center mb-2" style="gap: 0.5rem; flex-wrap: wrap;">
                    <strong id="quickAddHeader" style="font-size: 1.05rem;"><?= __('provision_new_product_title') ?></strong>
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
                        <input type="number" id="quickAddQuantity" name="quantity" min="1" max="200" value="1" class="form-control glass-input">
                    </div>
                    <div class="form-group">
                        <label for="quickAddUnit"><?= __('provision_unit') ?></label>
                        <input type="text" id="quickAddUnit" name="unit" class="form-control glass-input" placeholder="<?= __('provision_unit_placeholder') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 0.35rem;">
                        <label for="quickAddExpiry" style="margin-bottom: 0;"><?= __('provision_expiry_date') ?></label>
                        <span class="scanner-optional-pill"><?= __('provision_dlc_optional') ?></span>
                    </div>
                    <input type="date" id="quickAddExpiry" name="expiry_date" class="form-control glass-input scanner-date-input">
                    <div class="scanner-date-presets" data-target-input="quickAddExpiry">
                        <button type="button" class="scanner-preset-chip" data-offset-days="3"><?= __('provision_dlc_plus_3d') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-days="7"><?= __('provision_dlc_plus_7d') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="1"><?= __('provision_dlc_plus_1m') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="6"><?= __('provision_dlc_plus_6m') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="12"><?= __('provision_dlc_plus_1y') ?></button>
                        <button type="button" class="scanner-preset-chip scanner-preset-clear" data-clear-date="1"><?= __('provision_dlc_clear') ?></button>
                    </div>
                </div>

                <div class="scanner-sheet-actions mt-3">
                    <button type="button" id="btnCancelQuickAdd" class="btn btn-outline scanner-action-btn"><?= __('cancel') ?></button>
                    <button type="submit" id="btnSubmitQuickAdd" class="btn btn-primary scanner-action-btn"><?= __('provision_no_barcode_add_scan') ?></button>
                </div>
            </form>

            <!-- STATE 4: Non-barcode items (Fruits, vegetables, bread, bulk...) -->
            <div id="scannerNoBarcodePanel" class="scanner-sheet-card" hidden>
                <div class="scanner-sheet-topbar">
                    <div>
                        <h4 id="noBarcodeTitle" class="scanner-sheet-title">🥗 <?= __('provision_no_barcode_title') ?></h4>
                        <p id="noBarcodeSubtitle" class="text-muted text-sm" style="margin: 0.15rem 0 0 0;"><?= __('provision_no_barcode_subtitle') ?></p>
                    </div>
                    <button type="button" id="btnBackFromNoBarcode" class="btn btn-outline btn-xs">📷 <?= __('provision_back_to_camera') ?></button>
                </div>

                <!-- Add without barcode -->
                <div id="noBarcodeAddSection">
                    <div id="noBarcodeSuggestionsWrap" class="scanner-suggestions-wrap">
                        <div class="scanner-suggestions-label"><?= __('provision_no_barcode_suggestions') ?></div>
                        <div id="noBarcodeChips" class="scanner-suggestion-chips"></div>
                    </div>

                    <form id="noBarcodeForm" class="mt-2">
                        <div class="form-group">
                            <label for="noBarcodeName"><?= __('provision_name') ?> <span class="required">*</span></label>
                            <input type="text" id="noBarcodeName" required autocomplete="off" class="form-control glass-input" placeholder="<?= __('provision_no_barcode_name_placeholder') ?>">
                        </div>

                        <div class="scanner-nobarcode-grid">
                            <div class="form-group">
                                <label for="noBarcodeQty"><?= __('provision_quantity') ?></label>
                                <div class="scanner-qty-input-group">
                                    <button type="button" class="stepper-btn" id="btnNoBarcodeQtyMinus" aria-label="-1">&minus;</button>
                                    <input type="number" id="noBarcodeQty" min="1" max="200" value="1" class="form-control glass-input scanner-qty-number">
                                    <button type="button" class="stepper-btn" id="btnNoBarcodeQtyPlus" aria-label="+1">+</button>
                                </div>
                            </div>
                            <div class="form-group">
                                <label for="noBarcodeUnit"><?= __('provision_unit') ?></label>
                                <input type="text" id="noBarcodeUnit" class="form-control glass-input" placeholder="<?= __('provision_unit_placeholder') ?>">
                            </div>
                            <div class="form-group">
                                <label for="noBarcodeCategory"><?= __('provision_category') ?></label>
                                <select id="noBarcodeCategory" class="form-control glass-input">
                                    <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
                                        <option value="<?= htmlspecialchars($cat) ?>" <?= $cat === 'fresh' ? 'selected' : '' ?>>
                                            <?= $categoryIcons[$cat] ?> <?= htmlspecialchars(__('prov_cat_' . $cat)) ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="form-group">
                            <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 0.35rem;">
                                <label for="noBarcodeExpiry" style="margin-bottom: 0;"><?= __('provision_expiry_date') ?></label>
                                <span class="scanner-optional-pill"><?= __('provision_dlc_optional') ?></span>
                            </div>
                            <input type="date" id="noBarcodeExpiry" class="form-control glass-input scanner-date-input">
                            <div class="scanner-date-presets" data-target-input="noBarcodeExpiry">
                                <button type="button" class="scanner-preset-chip" data-offset-days="3"><?= __('provision_dlc_plus_3d') ?></button>
                                <button type="button" class="scanner-preset-chip" data-offset-days="7"><?= __('provision_dlc_plus_7d') ?></button>
                                <button type="button" class="scanner-preset-chip" data-offset-days="15"><?= __('provision_dlc_plus_15d') ?></button>
                                <button type="button" class="scanner-preset-chip" data-offset-months="1"><?= __('provision_dlc_plus_1m') ?></button>
                                <button type="button" class="scanner-preset-chip scanner-preset-clear" data-clear-date="1"><?= __('provision_dlc_clear') ?></button>
                            </div>
                        </div>

                        <div class="scanner-sheet-actions mt-3">
                            <button type="button" id="btnNoBarcodeAddAnother" class="btn btn-outline scanner-action-btn"><?= __('provision_no_barcode_add_another') ?></button>
                            <button type="submit" id="btnNoBarcodeSubmitScan" class="btn btn-primary scanner-action-btn"><?= __('provision_no_barcode_add_scan') ?></button>
                        </div>

                        <div class="scanner-full-form-footer">
                            <a href="?route=boat_provision_create&boat_id=<?= (int)$boat->id ?>" class="text-muted text-sm"><?= __('provision_full_form_link') ?> &rarr;</a>
                        </div>
                    </form>
                </div>

                <!-- Remove without barcode (quick list of current boat stock) -->
                <div id="noBarcodeRemoveSection" hidden>
                    <div class="form-group" style="margin-bottom: 0.75rem;">
                        <input type="search" id="noBarcodeRemoveFilter" class="form-control glass-input" placeholder="<?= __('provision_no_barcode_search_placeholder') ?>">
                    </div>
                    <div id="noBarcodeRemoveList" class="scanner-remove-list"></div>
                </div>
            </div>
        </div>
    </div>

    <div id="provisionsEmptyState" class="glass-card" style="text-align: center; padding: 2rem; <?= empty($provisionGroups) ? '' : 'display: none;' ?>">
        <p class="text-muted mb-3"><?= __('provisions_empty') ?></p>
        <div class="d-flex justify-content-center" style="gap: 0.6rem; flex-wrap: wrap;">
            <button type="button" class="btn btn-primary btn-sm js-open-scanner">📷 <?= __('provision_scan_first') ?></button>
            <a href="?route=boat_provision_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm js-open-no-barcode">🥗 + <?= __('provision_no_barcode_btn') ?></a>
        </div>
    </div>

    <div class="boat-filter-bar mb-3" id="provisionsCategoryFilter" <?= count($presentCategories) > 1 ? '' : 'hidden' ?>>
        <button type="button" class="boat-filter-pill active" data-category="all"><?= __('equipment_all_categories') ?></button>
        <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
            <?php if (isset($presentCategories[$cat])): ?>
                <button type="button" class="boat-filter-pill" data-category="<?= htmlspecialchars($cat) ?>">
                    <?= htmlspecialchars(__('prov_cat_' . $cat)) ?>
                </button>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <div class="provisions-grid" id="provisionsGrid" style="<?= empty($provisionGroups) ? 'display: none;' : '' ?>">
        <?php foreach ($provisionGroups as $group): ?>
            <?php
                $primary = $group['primary'];
                $lots = $group['lots'];
                $totalQty = (int)$group['total_quantity'];
                $openedCount = (int)$group['opened_count'];
                $earliestExpiry = $group['earliest_expiry'];
                $worstAlert = $group['worst_expiry_alert'];
            ?>
            <article class="glass-card provision-card"
                     data-category="<?= htmlspecialchars($primary->category) ?>"
                     data-group-key="<?= htmlspecialchars($group['key']) ?>">
                <div class="provision-card-top">
                    <div class="equipment-card-title-group">
                        <span class="equipment-cat-icon" aria-hidden="true"><?= $primary->getCategoryIcon() ?></span>
                        <div>
                            <h3 class="equipment-card-title"><?= htmlspecialchars($primary->name) ?></h3>
                            <div class="text-muted text-sm">
                                <?= htmlspecialchars(__('prov_cat_' . $primary->category)) ?>
                                <?php if ($primary->brand): ?>
                                    &bull; <?= htmlspecialchars($primary->brand) ?>
                                <?php endif; ?>
                                <?php if ($primary->unit): ?>
                                    &bull; <?= htmlspecialchars($primary->unit) ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <div class="provision-stepper" aria-label="<?= __('provision_quantity') ?>">
                        <button type="button" class="stepper-btn stepper-minus" data-action="adjust" data-provision-id="<?= (int)$primary->id ?>" data-delta="-1" title="-1">&minus;</button>
                        <span class="stepper-value"><?= $totalQty ?></span>
                        <button type="button" class="stepper-btn stepper-plus" data-action="adjust" data-provision-id="<?= (int)$primary->id ?>" data-delta="1" title="+1">+</button>
                    </div>
                </div>

                <div class="provision-card-bottom">
                    <div class="equipment-badges">
                        <?php if ($openedCount > 0): ?>
                            <span class="badge badge-prov-opened">📂 <?= $totalQty > 1 ? ($openedCount . ' ' . __('provision_opened_lower')) : __('provision_opened') ?></span>
                        <?php endif; ?>
                        <?php if ($worstAlert === 'expired'): ?>
                            <span class="badge badge-eq-danger">⚠️ <?= __('eq_alert_expired') ?> (<?= htmlspecialchars($earliestExpiry) ?>)</span>
                        <?php elseif ($worstAlert === 'soon'): ?>
                            <span class="badge badge-eq-warn">⏳ <?= __('eq_alert_expiring_soon') ?> (<?= htmlspecialchars($earliestExpiry) ?>)</span>
                        <?php elseif ($earliestExpiry): ?>
                            <span class="equipment-meta-item">📆 <?= htmlspecialchars($earliestExpiry) ?></span>
                        <?php endif; ?>
                        <?php if (count($lots) === 1): ?>
                            <span class="equipment-meta-item">🗓️ <?= __('provision_added_on') ?> <?= htmlspecialchars($primary->getAddedDate()) ?></span>
                        <?php endif; ?>
                    </div>
                    <button type="button" class="btn btn-outline btn-xs" data-action="toggle-details" data-group-key="<?= htmlspecialchars($group['key']) ?>">
                        ▾ <?= __('provision_details_btn') ?>
                    </button>
                </div>

                <div class="provision-details" data-details-for="<?= htmlspecialchars($group['key']) ?>" hidden>
                    <div class="provision-lots">
                        <?php foreach ($lots as $lot): ?>
                            <div class="provision-lot-row" data-provision-id="<?= (int)$lot->id ?>">
                                <div class="provision-lot-meta">
                                    <span class="text-muted text-sm">🗓️ <?= htmlspecialchars($lot->getAddedDate()) ?></span>
                                    <?php if ($lot->quantity > 1): ?>
                                        <span class="provision-lot-qty">&times;<?= (int)$lot->quantity ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="provision-lot-controls">
                                    <label class="lot-expiry-field" title="<?= __('provision_expiry_date') ?>">
                                        <span class="lot-expiry-label">DLC</span>
                                        <input type="date" class="lot-expiry-input" data-action="set-expiry" data-provision-id="<?= (int)$lot->id ?>" value="<?= htmlspecialchars($lot->expiry_date ?? '') ?>">
                                    </label>
                                    <button type="button" class="btn btn-outline btn-xs <?= $lot->isOpened() ? 'btn-opened-active' : '' ?>" data-action="toggle-open" data-provision-id="<?= (int)$lot->id ?>">
                                        📂 <?= $lot->isOpened() ? __('provision_opened') : __('provision_open_btn') ?>
                                    </button>
                                    <button type="button" class="lot-mini-btn lot-remove-btn" data-action="adjust" data-provision-id="<?= (int)$lot->id ?>" data-delta="-1" title="<?= __('remove') ?>">&times;</button>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="provision-details-footer">
                        <?php if ($primary->barcode): ?>
                            <span class="text-muted text-sm boat-spec-mono">║▌ <?= htmlspecialchars($primary->barcode) ?></span>
                        <?php else: ?>
                            <span></span>
                        <?php endif; ?>
                        <a href="?route=boat_provision_edit&id=<?= (int)$primary->id ?>" class="btn btn-outline btn-xs">✎ <?= __('edit') ?></a>
                    </div>
                </div>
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
    'categoriesOrder' => \App\Models\BoatProvision::CATEGORIES,
    'categoryLabels' => $categoryLabels,
    'categoryIcons' => $categoryIcons,
    'bulkPresets' => $bulkPresets,
    'initialItems' => array_map(fn(\App\Models\BoatProvision $p) => $p->toArray(), $provisionsList),
    'i18n' => [
        'allCategories' => __('equipment_all_categories'),
        'edit' => __('edit'),
        'remove' => __('remove'),
        'expired' => __('eq_alert_expired'),
        'soon' => __('eq_alert_expiring_soon'),
        'addedOn' => __('provision_added_on'),
        'opened' => __('provision_opened'),
        'openedLower' => __('provision_opened_lower'),
        'openBtn' => __('provision_open_btn'),
        'detailsBtn' => __('provision_details_btn'),
        'expiryDate' => __('provision_expiry_date'),
        'removedFinished' => __('provision_removed_empty'),
        'restored' => __('provision_restored'),
        'scanAdded' => __('provision_scan_added'),
        'addedMulti' => __('provision_added_multi'),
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
        'alertsSingular' => __('provision_alerts_singular'),
        'alertsPlural' => __('provision_alerts_plural'),
        'noBarcodeShort' => __('provision_no_barcode_short'),
        'noBarcodeRemoveBtn' => __('provision_no_barcode_remove_btn'),
        'noBarcodeTitle' => __('provision_no_barcode_title'),
        'noBarcodeRemoveTitle' => __('provision_no_barcode_remove_title'),
        'noBarcodeSubtitle' => __('provision_no_barcode_subtitle'),
        'noBarcodeEmptyStock' => __('provision_no_barcode_empty_stock'),
        'onBoard' => __('provision_no_barcode_on_board'),
    ],
];
?>
<script id="provisionsConfig" type="application/json"><?= json_encode($provisionsJsConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="js/boat-provisions.js?v=<?= @filemtime(PUBLIC_PATH . '/js/boat-provisions.js') ?: 1 ?>" defer></script>
