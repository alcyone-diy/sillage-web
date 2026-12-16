<?php
$provisionsList = $provisionsList ?? [];
$provisionsSummary = $provisionsSummary ?? ['total_items' => 0, 'total_units' => 0, 'alerts_count' => 0];
$provisionGroups = \App\Models\BoatProvision::groupByProduct($provisionsList);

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

$monthsShort = array_map('trim', explode(',', __('provision_months_short')));
$wheelBaseYear = (int)date('Y');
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

            <!-- STATE 2: Unified Single-Screen Post-Scan (Product Check + Quantity + 3-Wheel DLC) -->
            <form id="scannerDlcPanel" class="scanner-sheet-card scanner-postscan-card" hidden>
                <input type="hidden" id="postScanBarcode" value="">
                <input type="hidden" id="dlcDateInput" value="">

                <div class="postscan-top-row">
                    <span id="postScanStatusBadge" class="scanner-dlc-badge">✓ <?= __('provision_postscan_off_found') ?></span>
                </div>

                <div class="postscan-product-bar">
                    <div class="postscan-cat-picker" title="<?= htmlspecialchars(__('provision_category')) ?>">
                        <span id="postScanCatIcon" aria-hidden="true">🥫</span>
                        <span class="postscan-cat-caret" aria-hidden="true">▾</span>
                        <select id="postScanCategory" aria-label="<?= htmlspecialchars(__('provision_category')) ?>">
                            <?php foreach (\App\Models\BoatProvision::CATEGORIES as $cat): ?>
                                <option value="<?= htmlspecialchars($cat) ?>"><?= htmlspecialchars($categoryIcons[$cat] . ' ' . __('prov_cat_' . $cat)) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <input type="text" id="postScanName" required autocomplete="off" class="form-control glass-input postscan-name-input" placeholder="<?= __('provision_name_placeholder') ?>">
                </div>

                <div class="postscan-subrow">
                    <span id="postScanSubMeta" class="postscan-submeta text-muted"></span>
                    <button type="button" id="btnTogglePostScanDetails" class="postscan-details-toggle">✎ <?= __('provision_postscan_edit_details') ?></button>
                </div>

                <div id="postScanDetailsRow" class="postscan-details-row" hidden>
                    <input type="text" id="postScanBrand" class="form-control glass-input postscan-mini-input" placeholder="<?= __('provision_brand') ?>">
                    <input type="text" id="postScanUnit" class="form-control glass-input postscan-mini-input" placeholder="<?= __('provision_unit_placeholder') ?>">
                </div>

                <div class="scanner-dlc-qty-row">
                    <span class="scanner-dlc-qty-label" id="dlcBatchQtyLabel"><?= __('provision_dlc_batch_qty') ?></span>
                    <div class="provision-stepper" role="group" aria-labelledby="dlcBatchQtyLabel">
                        <button type="button" class="stepper-btn" id="btnDlcQtyMinus" aria-label="-1">&minus;</button>
                        <span class="stepper-value" id="dlcBatchQtyValue">1</span>
                        <button type="button" class="stepper-btn" id="btnDlcQtyPlus" aria-label="+1">+</button>
                    </div>
                </div>

                <div class="postscan-dlc-section">
                    <div class="d-flex justify-content-between align-items-center" style="margin-bottom: 0.2rem;">
                        <span class="scanner-dlc-field-title"><?= __('provision_dlc_step_title') ?></span>
                        <button type="button" id="dlcDatePreview" class="scanner-dlc-date-preview is-empty boat-spec-mono" title="<?= htmlspecialchars(__('provision_dlc_clear')) ?>">
                            <?= __('provision_dlc_none') ?>
                        </button>
                    </div>

                    <div class="dlc-wheel-headers" aria-hidden="true">
                        <span><?= __('provision_dlc_day') ?></span>
                        <span><?= __('provision_dlc_month') ?></span>
                        <span><?= __('provision_dlc_year') ?></span>
                    </div>
                    <div id="dlcWheelPicker" class="dlc-wheel-picker is-untouched">
                        <div class="dlc-wheel-highlight" aria-hidden="true"></div>
                        <div id="dlcWheelDay" class="dlc-wheel-col" role="listbox" tabindex="0" aria-label="<?= htmlspecialchars(__('provision_dlc_day')) ?>">
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                            <?php for ($d = 1; $d <= 31; $d++): ?>
                                <div class="dlc-wheel-item" role="option" data-value="<?= $d ?>"><?= sprintf('%02d', $d) ?></div>
                            <?php endfor; ?>
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                        </div>
                        <div id="dlcWheelMonth" class="dlc-wheel-col" role="listbox" tabindex="0" aria-label="<?= htmlspecialchars(__('provision_dlc_month')) ?>">
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                <div class="dlc-wheel-item" role="option" data-value="<?= $m ?>"><?= htmlspecialchars($monthsShort[$m - 1] ?? sprintf('%02d', $m)) ?></div>
                            <?php endfor; ?>
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                        </div>
                        <div id="dlcWheelYear" class="dlc-wheel-col" role="listbox" tabindex="0" aria-label="<?= htmlspecialchars(__('provision_dlc_year')) ?>">
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                            <?php for ($y = $wheelBaseYear; $y <= $wheelBaseYear + 10; $y++): ?>
                                <div class="dlc-wheel-item" role="option" data-value="<?= $y ?>"><?= $y ?></div>
                            <?php endfor; ?>
                            <div class="dlc-wheel-spacer" aria-hidden="true"></div>
                        </div>
                    </div>

                    <div class="scanner-date-presets scanner-date-presets-compact" data-target-input="dlcDateInput">
                        <button type="button" class="scanner-preset-chip" data-offset-days="3"><?= __('provision_dlc_plus_3d') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-days="7"><?= __('provision_dlc_plus_7d') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-days="15"><?= __('provision_dlc_plus_15d') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="1"><?= __('provision_dlc_plus_1m') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="6"><?= __('provision_dlc_plus_6m') ?></button>
                        <button type="button" class="scanner-preset-chip" data-offset-months="12"><?= __('provision_dlc_plus_1y') ?></button>
                    </div>
                </div>

                <div class="scanner-sheet-actions scanner-dlc-actions">
                    <button type="button" id="btnDlcSkip" class="btn btn-outline scanner-action-btn"><?= __('cancel') ?></button>
                    <button type="submit" id="btnDlcSave" class="btn btn-primary scanner-action-btn"><?= __('provision_dlc_save_btn') ?></button>
                </div>
            </form>

            <!-- STATE 3: Non-barcode items (Fruits, vegetables, bread, bulk...) -->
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

    <!-- Search & Quick Filters Toolbar -->
    <div class="provisions-toolbar mb-3" id="provisionsToolbar" style="<?= empty($provisionGroups) ? 'display: none;' : '' ?>">
        <div class="provisions-search-wrap">
            <span class="provisions-search-icon" aria-hidden="true">🔍</span>
            <input type="search" id="provisionsSearchInput" class="form-control glass-input provisions-search-input" autocomplete="off" placeholder="<?= htmlspecialchars(__('provision_search_placeholder')) ?>" aria-label="<?= htmlspecialchars(__('provision_search_placeholder')) ?>">
            <button type="button" id="provisionsSearchClear" class="provisions-search-clear" aria-label="<?= htmlspecialchars(__('provision_search_clear')) ?>" hidden>&times;</button>
        </div>
        <div class="provisions-quick-filters" id="provisionsQuickFilters" role="group">
            <button type="button" class="boat-filter-pill active" data-filter="all"><?= __('provision_filter_all') ?></button>
            <button type="button" class="boat-filter-pill" data-filter="alerts">⚠️ <?= __('provision_filter_alerts') ?></button>
            <button type="button" class="boat-filter-pill" data-filter="opened">📂 <?= __('provision_filter_opened') ?></button>
        </div>
    </div>

    <!-- Spreadsheet-Style Provisions Table Grouped by Category -->
    <?php
        $groupsByCategory = [];
        foreach (\App\Models\BoatProvision::CATEGORIES as $cat) {
            $groupsByCategory[$cat] = [];
        }
        foreach ($provisionGroups as $group) {
            $cat = $group['primary']->category;
            if (!isset($groupsByCategory[$cat])) {
                $groupsByCategory[$cat] = [];
            }
            $groupsByCategory[$cat][] = $group;
        }
        foreach ($groupsByCategory as $cat => &$catList) {
            usort($catList, static function (array $a, array $b): int {
                $aExp = $a['earliest_expiry'];
                $bExp = $b['earliest_expiry'];
                if ($aExp !== null && $bExp !== null && $aExp !== $bExp) {
                    return strcmp($aExp, $bExp);
                }
                if ($aExp !== null && $bExp === null) return -1;
                if ($aExp === null && $bExp !== null) return 1;
                return strcasecmp($a['primary']->name, $b['primary']->name);
            });
        }
        unset($catList);
    ?>
    <div class="glass-card provisions-sheet" id="provisionsSheet" style="<?= empty($provisionGroups) ? 'display: none;' : '' ?>">
        <table class="provisions-table">
            <thead>
                <tr>
                    <th scope="col" class="prov-col-item">
                        <button type="button" class="prov-sort-btn" data-sort="name">
                            <span><?= __('provision_col_item') ?></span>
                            <span class="prov-sort-indicator" aria-hidden="true"></span>
                        </button>
                    </th>
                    <th scope="col" class="prov-col-dlc">
                        <button type="button" class="prov-sort-btn active" data-sort="dlc" data-dir="asc">
                            <span><?= __('provision_col_dlc') ?></span>
                            <span class="prov-sort-indicator" aria-hidden="true">▲</span>
                        </button>
                    </th>
                    <th scope="col" class="prov-col-qty">
                        <button type="button" class="prov-sort-btn" data-sort="qty">
                            <span><?= __('provision_col_qty') ?></span>
                            <span class="prov-sort-indicator" aria-hidden="true"></span>
                        </button>
                    </th>
                </tr>
            </thead>
            <tbody id="provisionsGrid">
                <?php foreach ($groupsByCategory as $cat => $catGroups): ?>
                    <?php if (empty($catGroups)) continue; ?>
                    <?php
                        $catTotalUnits = 0;
                        foreach ($catGroups as $g) {
                            $catTotalUnits += (int)$g['total_quantity'];
                        }
                    ?>
                    <tr class="prov-cat-row" data-category="<?= htmlspecialchars($cat) ?>">
                        <td colspan="3">
                            <div class="prov-cat-header">
                                <span class="prov-cat-title">
                                    <span aria-hidden="true"><?= $categoryIcons[$cat] ?? '📦' ?></span>
                                    <span><?= htmlspecialchars($categoryLabels[$cat] ?? $cat) ?></span>
                                </span>
                                <span class="prov-cat-count"><?= $catTotalUnits ?></span>
                            </div>
                        </td>
                    </tr>
                    <?php foreach ($catGroups as $group): ?>
                        <?php
                            $primary = $group['primary'];
                            $lots = $group['lots'];
                            $totalQty = (int)$group['total_quantity'];
                            $openedCount = (int)$group['opened_count'];
                            $minOpenedPct = $group['min_opened_pct'] ?? null;
                            $earliestExpiry = $group['earliest_expiry'];
                            $worstAlert = $group['worst_expiry_alert'];

                            $groupNotes = [];
                            foreach ($lots as $lot) {
                                if (!empty($lot->notes) && !in_array($lot->notes, $groupNotes, true)) {
                                    $groupNotes[] = $lot->notes;
                                }
                            }
                        ?>
                        <tr class="prov-row"
                            data-action="toggle-details"
                            data-category="<?= htmlspecialchars($primary->category) ?>"
                            data-group-key="<?= htmlspecialchars($group['key']) ?>"
                            tabindex="0"
                            aria-expanded="false">
                            <td class="prov-cell-item">
                                <div class="prov-item-main">
                                    <span class="prov-item-name"><?= htmlspecialchars($primary->name) ?></span>
                                    <?php if ($openedCount > 0): ?>
                                        <?php
                                            $pctNum = $minOpenedPct !== null ? (int)$minOpenedPct : 50;
                                            $levelClass = $pctNum <= 25 ? 'is-low' : ($pctNum <= 50 ? 'is-mid' : 'is-high');
                                            $openedLabel = $openedCount === 1
                                                ? ($pctNum . '%')
                                                : ($openedCount . ' ' . __('provision_opened_lower') . ' · ' . $pctNum . '%');
                                        ?>
                                        <span class="prov-opened-tag <?= $levelClass ?>" title="<?= htmlspecialchars(__('provision_opened')) ?> (<?= $pctNum ?>%)">📂 <?= htmlspecialchars($openedLabel) ?></span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td class="prov-cell-dlc">
                                <?php if ($worstAlert === 'expired'): ?>
                                    <span class="prov-dlc-pill prov-dlc-expired" title="<?= htmlspecialchars(__('eq_alert_expired')) ?>">⚠️ <?= htmlspecialchars($earliestExpiry) ?></span>
                                <?php elseif ($worstAlert === 'soon'): ?>
                                    <span class="prov-dlc-pill prov-dlc-soon" title="<?= htmlspecialchars(__('eq_alert_expiring_soon')) ?>">⏳ <?= htmlspecialchars($earliestExpiry) ?></span>
                                <?php elseif ($earliestExpiry): ?>
                                    <span class="prov-dlc-text boat-spec-mono"><?= htmlspecialchars($earliestExpiry) ?></span>
                                <?php else: ?>
                                    <span class="prov-dlc-empty">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="prov-cell-qty">
                                <span class="prov-qty-badge"><?= $totalQty ?></span>
                            </td>
                        </tr>
                        <tr class="prov-detail-row" data-details-for="<?= htmlspecialchars($group['key']) ?>" hidden>
                            <td colspan="3" class="prov-detail-cell">
                                <div class="prov-detail-panel">
                                    <div class="prov-detail-info">
                                        <div class="prov-detail-meta">
                                            <span class="prov-meta-chip"><?= $primary->getCategoryIcon() ?> <?= htmlspecialchars($categoryLabels[$primary->category] ?? $primary->category) ?></span>
                                            <?php if ($primary->brand): ?>
                                                <span class="prov-meta-chip">🏷️ <?= htmlspecialchars($primary->brand) ?></span>
                                            <?php endif; ?>
                                            <?php if ($primary->unit): ?>
                                                <span class="prov-meta-chip">⚖️ <?= htmlspecialchars($primary->unit) ?></span>
                                            <?php endif; ?>
                                            <?php if ($primary->barcode): ?>
                                                <span class="prov-meta-chip boat-spec-mono">║▌ <?= htmlspecialchars($primary->barcode) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="prov-detail-actions">
                                            <button type="button" class="btn btn-outline btn-xs" data-action="adjust" data-provision-id="<?= (int)$primary->id ?>" data-delta="1"><?= __('provision_add_one_btn') ?></button>
                                            <a href="?route=boat_provision_edit&id=<?= (int)$primary->id ?>" class="btn btn-outline btn-xs">✎ <?= __('edit') ?></a>
                                        </div>
                                    </div>
                                    <?php if (!empty($groupNotes)): ?>
                                        <div class="prov-detail-notes text-muted text-sm">📝 <?= nl2br(htmlspecialchars(implode(' · ', $groupNotes))) ?></div>
                                    <?php endif; ?>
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
                                                    <?php $lotPct = $lot->getRemainingPct(); ?>
                                                    <div class="lot-level-picker" role="group" aria-label="<?= htmlspecialchars(__('provision_level_label')) ?>">
                                                        <?php foreach (\App\Models\BoatProvision::REMAINING_LEVELS as $lvl): ?>
                                                            <button type="button"
                                                                class="lot-level-btn <?= $lotPct === $lvl ? 'is-active level-' . $lvl : '' ?>"
                                                                data-action="set-level"
                                                                data-provision-id="<?= (int)$lot->id ?>"
                                                                data-level="<?= $lvl ?>"
                                                                aria-pressed="<?= $lotPct === $lvl ? 'true' : 'false' ?>"><?= $lvl ?>%</button>
                                                        <?php endforeach; ?>
                                                    </div>
                                                    <button type="button" class="lot-mini-btn lot-remove-btn" data-action="adjust" data-provision-id="<?= (int)$lot->id ?>" data-delta="-1" title="<?= __('remove') ?>">&times;</button>
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endforeach; ?>
            </tbody>
        </table>
        <div id="provisionsSearchEmpty" class="provisions-search-empty text-muted text-sm" hidden>
            <?= __('provision_search_empty') ?>
        </div>
    </div>
</section>

<!-- Unified Remove / Open Lot Confirmation Dialog (used from cards, scanner, and bulk list) -->
<div id="provisionRemoveModal" class="provision-remove-backdrop" role="dialog" aria-modal="true" aria-labelledby="removeModalTitle" hidden>
    <div class="provision-remove-dialog">
        <div class="provision-remove-header">
            <div class="provision-remove-title-wrap">
                <span id="removeModalIcon" class="equipment-cat-icon" aria-hidden="true">🥫</span>
                <div style="min-width: 0;">
                    <h3 id="removeModalTitle" class="provision-remove-title"></h3>
                    <div id="removeModalSubtitle" class="text-muted text-sm"></div>
                </div>
            </div>
            <button type="button" id="btnCloseRemoveModal" class="provision-remove-close" aria-label="<?= htmlspecialchars(__('close')) ?>">&times;</button>
        </div>

        <p id="removeModalHint" class="text-muted text-sm provision-remove-hint"></p>

        <div id="removeModalContent" class="provision-remove-content"></div>

        <div id="removeModalFooter" class="provision-remove-footer">
            <button type="button" id="btnCancelRemoveModal" class="btn btn-outline scanner-action-btn"><?= __('cancel') ?></button>
        </div>
    </div>
</div>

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
        'statusOnBoard' => __('provision_dlc_step_badge'),
        'statusOffFound' => __('provision_postscan_off_found'),
        'statusUnknown' => __('provision_postscan_unknown'),
        'dlcNone' => __('provision_dlc_none'),
        'cameraError' => __('provision_camera_error'),
        'cameraStarting' => __('provision_camera_starting'),
        'scannerTorch' => __('provision_scanner_torch'),
        'scannerZoom' => __('provision_scanner_zoom'),
        'scannerSwitchCamera' => __('provision_scanner_switch_camera'),
        'scannerAimHint' => __('provision_scanner_aim_hint'),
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
        'cancel' => __('cancel'),
        'removeSingleHint' => __('provision_remove_dialog_single_hint'),
        'removeMultiHint' => __('provision_remove_dialog_multi_hint'),
        'removeConfirmBtn' => __('provision_remove_confirm_btn'),
        'removeFinishBtn' => __('provision_remove_finish_btn'),
        'removeOneBtn' => __('provision_remove_one_btn'),
        'sealedBadge' => __('provision_remove_sealed_badge'),
        'inStock' => __('provision_remove_in_stock'),
        'markedOpened' => __('provision_marked_opened'),
        'levelLabel' => __('provision_level_label'),
        'levelUpdated' => __('provision_level_updated'),
        'levelSealed' => __('provision_level_sealed'),
        'addOneBtn' => __('provision_add_one_btn'),
    ],
];
?>
<script id="provisionsConfig" type="application/json"><?= json_encode($provisionsJsConfig, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= BASE_URL ?>/js/boat-provisions.js?v=<?= @filemtime(PUBLIC_PATH . '/js/boat-provisions.js') ?: 1 ?>" defer></script>
