(function () {
    'use strict';

    const section = document.getElementById('provisions');
    const configEl = document.getElementById('provisionsConfig');
    if (!section || !configEl) return;

    let config;
    try {
        config = JSON.parse(configEl.textContent || '{}');
    } catch (_) {
        return;
    }

    const boatId = parseInt(section.getAttribute('data-boat-id'), 10);
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const grid = document.getElementById('provisionsGrid');
    const sheetEl = document.getElementById('provisionsSheet');
    const toolbarEl = document.getElementById('provisionsToolbar');
    const searchInput = document.getElementById('provisionsSearchInput');
    const searchClearBtn = document.getElementById('provisionsSearchClear');
    const searchEmptyEl = document.getElementById('provisionsSearchEmpty');
    const quickFiltersEl = document.getElementById('provisionsQuickFilters');
    const emptyState = document.getElementById('provisionsEmptyState');
    const totalUnitsEl = document.getElementById('provisionsTotalUnits');
    const scannerTotalUnitsEl = document.getElementById('scannerTotalUnits');

    const toast = document.getElementById('provisionToast');
    const toastText = document.getElementById('provisionToastText');
    const toastUndoBtn = document.getElementById('provisionToastUndo');
    const toastCloseBtn = document.getElementById('provisionToastClose');

    const removeModal = document.getElementById('provisionRemoveModal');
    const removeModalIcon = document.getElementById('removeModalIcon');
    const removeModalTitle = document.getElementById('removeModalTitle');
    const removeModalSubtitle = document.getElementById('removeModalSubtitle');
    const removeModalHint = document.getElementById('removeModalHint');
    const removeModalContent = document.getElementById('removeModalContent');
    const removeModalFooter = document.getElementById('removeModalFooter');
    const btnCloseRemoveModal = document.getElementById('btnCloseRemoveModal');
    const btnCancelRemoveModal = document.getElementById('btnCancelRemoveModal');

    const scannerPanel = document.getElementById('scannerPanel');
    const scannerFsBody = document.getElementById('scannerFsBody');
    const topControls = document.getElementById('scannerTopControls');
    const cameraPanel = document.getElementById('scannerCameraPanel');
    const dlcPanel = document.getElementById('scannerDlcPanel');
    const postScanBarcodeInput = document.getElementById('postScanBarcode');
    const postScanStatusBadge = document.getElementById('postScanStatusBadge');
    const postScanCatIcon = document.getElementById('postScanCatIcon');
    const postScanCategorySelect = document.getElementById('postScanCategory');
    const postScanNameInput = document.getElementById('postScanName');
    const postScanSubMeta = document.getElementById('postScanSubMeta');
    const postScanDetailsRow = document.getElementById('postScanDetailsRow');
    const postScanBrandInput = document.getElementById('postScanBrand');
    const postScanUnitInput = document.getElementById('postScanUnit');
    const btnTogglePostScanDetails = document.getElementById('btnTogglePostScanDetails');
    const dlcDateInput = document.getElementById('dlcDateInput');
    const dlcDatePreview = document.getElementById('dlcDatePreview');
    const dlcWheelPicker = document.getElementById('dlcWheelPicker');
    const dlcWheelDay = document.getElementById('dlcWheelDay');
    const dlcWheelMonth = document.getElementById('dlcWheelMonth');
    const dlcWheelYear = document.getElementById('dlcWheelYear');
    const dlcBatchQtyEl = document.getElementById('dlcBatchQtyValue');
    const noBarcodePanel = document.getElementById('scannerNoBarcodePanel');
    const noBarcodeAddSection = document.getElementById('noBarcodeAddSection');
    const noBarcodeRemoveSection = document.getElementById('noBarcodeRemoveSection');
    const noBarcodeForm = document.getElementById('noBarcodeForm');
    const noBarcodeNameInput = document.getElementById('noBarcodeName');
    const noBarcodeQtyInput = document.getElementById('noBarcodeQty');
    const noBarcodeUnitInput = document.getElementById('noBarcodeUnit');
    const noBarcodeCategorySelect = document.getElementById('noBarcodeCategory');
    const noBarcodeExpiryInput = document.getElementById('noBarcodeExpiry');
    const noBarcodeChipsEl = document.getElementById('noBarcodeChips');
    const noBarcodeRemoveFilter = document.getElementById('noBarcodeRemoveFilter');
    const noBarcodeRemoveList = document.getElementById('noBarcodeRemoveList');
    const btnSwitchToNoBarcode = document.getElementById('btnSwitchToNoBarcode');
    const btnSwitchToNoBarcodeLabel = document.getElementById('btnSwitchToNoBarcodeLabel');

    const feedbackEl = document.getElementById('scannerFeedback');
    const pausedActionsEl = document.getElementById('scannerPausedActions');
    const btnScanRepeat = document.getElementById('btnScanRepeat');
    const modeHintEl = document.getElementById('scannerModeHint');
    const viewportEl = document.getElementById('scannerViewport');
    const manualDetails = document.getElementById('scannerManualDetails');
    const manualForm = document.getElementById('manualBarcodeForm');
    const manualInput = document.getElementById('manualBarcodeInput');
    const manualSubmitBtn = document.getElementById('manualBarcodeSubmit');

    const categoriesOrder = Array.isArray(config.categoriesOrder) ? config.categoriesOrder : [];
    const categoryLabels = config.categoryLabels || {};
    const categoryIcons = config.categoryIcons || {};
    const bulkPresets = Array.isArray(config.bulkPresets) ? config.bulkPresets : [];
    const i18n = config.i18n || {};

    let currentItems = Array.isArray(config.initialItems) ? config.initialItems.slice() : [];
    let activeQuickFilter = 'all'; // 'all' | 'alerts' | 'opened'
    let searchQuery = '';
    let sortField = 'dlc'; // 'name' | 'dlc' | 'qty'
    let sortDir = 'asc'; // 'asc' | 'desc'
    const expandedGroups = new Set();
    const frozenLotOrders = new Map();

    let scanMode = 'add';
    let currentView = 'camera'; // 'camera' | 'dlc' | 'no_barcode'
    let cameraStream = null;
    let cameraTrack = null;
    let cameraVideoEl = null;
    let cameraRunning = false;
    let cameraPaused = false;
    let cameraStarting = false;
    let scanLocked = false;
    let resumeCooldownUntil = 0;
    let lastScannedCode = '';
    let lastCodeResetTimer = null;
    let lastScannedProvision = null;
    let lastScannedMode = null;

    let pendingScanActive = false;
    let dlcBatchQty = 1;
    let dlcSubmitting = false;
    let closingScanner = false;
    let selectedChipBrand = '';

    const WHEEL_ITEM_HEIGHT = 32;
    const wheelYears = dlcWheelYear
        ? Array.from(dlcWheelYear.querySelectorAll('.dlc-wheel-item[data-value]'))
            .map(el => parseInt(el.getAttribute('data-value') || '0', 10))
            .filter(Boolean)
        : [];
    let wheelDay = 1;
    let wheelMonth = 1;
    let wheelYear = wheelYears[0] || new Date().getFullYear();
    let dlcWheelTouched = false;
    let wheelProgrammaticUntil = 0;
    let wheelClampTimer = null;

    let pushedHistoryState = false;
    let ignoreNextPopState = false;

    let toastTimer = null;
    let lastDeletedSnapshot = null;
    let removeModalFromScanner = false;
    let removeModalBusy = false;

    function escapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function normalizeSearch(str) {
        const raw = String(str ?? '').trim().toLowerCase();
        try {
            return raw.normalize('NFD').replace(/[\u0300-\u036f]/g, '');
        } catch (_) {
            return raw;
        }
    }

    function formatAddedMessage(name, addedCount, totalStock) {
        if (addedCount > 1 && i18n.addedMulti) {
            return i18n.addedMulti
                .replace('{added}', String(addedCount))
                .replace('{name}', name)
                .replace('{qty}', String(totalStock));
        }
        return (i18n.scanAdded || '+1 {name} ({qty})')
            .replace('{name}', name)
            .replace('{qty}', String(totalStock));
    }

    function computeOffsetDateString(daysOffset, monthsOffset) {
        const d = new Date();
        d.setHours(12, 0, 0, 0);
        if (monthsOffset) {
            d.setMonth(d.getMonth() + monthsOffset);
        }
        if (daysOffset) {
            d.setDate(d.getDate() + daysOffset);
        }
        const yyyy = d.getFullYear();
        const mm = String(d.getMonth() + 1).padStart(2, '0');
        const dd = String(d.getDate()).padStart(2, '0');
        return `${yyyy}-${mm}-${dd}`;
    }

    function clearPresetHighlights(container) {
        if (!container) return;
        container.querySelectorAll('.scanner-preset-chip').forEach(c => c.classList.remove('active'));
    }

    let sharedAudioCtx = null;

    function playBeep(ok) {
        try {
            if (navigator.vibrate) navigator.vibrate(ok ? 50 : [60, 40, 60]);
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            if (!sharedAudioCtx || sharedAudioCtx.state === 'closed') {
                sharedAudioCtx = new AudioCtx();
            }
            const ctx = sharedAudioCtx;
            if (ctx.state === 'suspended' && typeof ctx.resume === 'function') {
                ctx.resume().catch(() => {});
            }
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = ok ? 880 : 320;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
            osc.onended = () => {
                try {
                    osc.disconnect();
                    gain.disconnect();
                } catch (_) {}
            };
            osc.start();
            osc.stop(ctx.currentTime + (ok ? 0.09 : 0.18));
        } catch (_) {}
    }

    function hideToast() {
        if (toastTimer) {
            clearTimeout(toastTimer);
            toastTimer = null;
        }
        if (toast) toast.hidden = true;
        lastDeletedSnapshot = null;
    }

    function showToast(message, undoSnapshot = null) {
        if (!toast || !toastText) return;
        if (toastTimer) clearTimeout(toastTimer);
        toastText.textContent = message;
        lastDeletedSnapshot = undoSnapshot;
        if (toastUndoBtn) toastUndoBtn.hidden = !undoSnapshot;
        toast.hidden = false;
        toastTimer = setTimeout(hideToast, undoSnapshot ? 5000 : 3500);
    }

    toastCloseBtn?.addEventListener('click', hideToast);

    function showScannerFeedback(message, type) {
        if (!feedbackEl) return;
        feedbackEl.textContent = message;
        feedbackEl.className = 'scanner-feedback scanner-feedback-' + type;
        feedbackEl.hidden = false;
    }

    function hideScannerFeedback() {
        if (feedbackEl) feedbackEl.hidden = true;
        if (pausedActionsEl) pausedActionsEl.hidden = true;
        if (btnScanRepeat) btnScanRepeat.hidden = true;
        lastScannedProvision = null;
        lastScannedMode = null;
    }

    function showRepeatAction(provision, mode) {
        if (!pausedActionsEl || !btnScanRepeat) return;
        if (provision && provision.id && (mode === 'add' || mode === 'remove')) {
            lastScannedProvision = provision;
            lastScannedMode = mode;
            btnScanRepeat.textContent = mode === 'remove'
                ? (i18n.scanRemoveAnother || '−1')
                : (i18n.scanAddAnother || '+1');
            btnScanRepeat.hidden = false;
            pausedActionsEl.hidden = false;
        } else {
            lastScannedProvision = null;
            lastScannedMode = null;
            btnScanRepeat.hidden = true;
            pausedActionsEl.hidden = true;
        }
    }

    function updateSummary(summary) {
        if (!summary) return;
        const units = Number(summary.total_units ?? 0);
        const alerts = Number(summary.alerts_count ?? 0);
        if (totalUnitsEl) {
            totalUnitsEl.textContent = String(units);
        }
        if (scannerTotalUnitsEl) {
            scannerTotalUnitsEl.textContent = String(units);
        }
        const alertsBadge = document.getElementById('provisionsAlertsBadge');
        if (alertsBadge) {
            alertsBadge.hidden = alerts <= 0;
            if (alerts > 0) {
                const label = alerts > 1 ? (i18n.alertsPlural || 'alerts') : (i18n.alertsSingular || 'alert');
                alertsBadge.textContent = `⚠️ ${alerts} ${label}`;
            }
        }
        const tabLink = document.querySelector('.boat-tab-link[data-tab="provisions"]');
        if (tabLink) {
            const tabCount = tabLink.querySelector('.boat-tab-count');
            if (tabCount) {
                tabCount.textContent = String(units);
                tabCount.hidden = units <= 0;
            }
            let alertDot = tabLink.querySelector('.boat-tab-alert-dot');
            if (alerts > 0) {
                if (!alertDot) {
                    alertDot = document.createElement('span');
                    alertDot.className = 'boat-tab-alert-dot';
                    tabLink.appendChild(alertDot);
                }
                alertDot.textContent = String(alerts);
                alertDot.title = String(alerts);
                alertDot.hidden = false;
            } else if (alertDot) {
                alertDot.hidden = true;
            }
        }
        const hasItems = Number(summary.total_items ?? 0) > 0;
        if (emptyState) emptyState.style.display = hasItems ? 'none' : '';
        if (sheetEl) sheetEl.style.display = hasItems ? '' : 'none';
        if (toolbarEl) toolbarEl.style.display = hasItems ? '' : 'none';
    }

    function groupMatchesFilters(group) {
        if (activeQuickFilter === 'alerts' && !group.worst_expiry_alert) {
            return false;
        }
        if (activeQuickFilter === 'opened' && group.opened_count <= 0) {
            return false;
        }
        const q = normalizeSearch(searchQuery);
        if (!q) return true;

        const p = group.primary;
        const catLabel = categoryLabels[p.category] || p.category || '';
        const notesText = group.lots.map(l => l.notes || '').join(' ');
        const haystack = normalizeSearch([p.name, p.brand, p.unit, p.barcode, catLabel, notesText].filter(Boolean).join(' '));
        return haystack.includes(q);
    }

    function compareGroups(a, b) {
        const dir = sortDir === 'desc' ? -1 : 1;
        if (sortField === 'name') {
            return a.primary.name.localeCompare(b.primary.name, undefined, { sensitivity: 'base' }) * dir;
        }
        if (sortField === 'qty') {
            if (a.total_quantity !== b.total_quantity) {
                return (a.total_quantity - b.total_quantity) * dir;
            }
            return a.primary.name.localeCompare(b.primary.name, undefined, { sensitivity: 'base' });
        }
        // Default: sort by earliest expiry date (items without expiry always last in asc, first in desc? Better: always put no-expiry at bottom)
        const aExp = a.earliest_expiry;
        const bExp = b.earliest_expiry;
        if (aExp && bExp && aExp !== bExp) {
            return (aExp < bExp ? -1 : 1) * dir;
        }
        if (aExp && !bExp) return -1;
        if (!aExp && bExp) return 1;
        return a.primary.name.localeCompare(b.primary.name, undefined, { sensitivity: 'base' });
    }

    const REMAINING_LEVELS = [100, 75, 50, 25];

    function getLotRemainingPct(lot) {
        const raw = Number(lot?.remaining_pct);
        if (REMAINING_LEVELS.includes(raw)) return raw;
        return lot?.is_opened ? 50 : 100;
    }

    function getLevelTierClass(pct) {
        if (pct <= 25) return 'is-low';
        if (pct <= 50) return 'is-mid';
        return 'is-high';
    }

    function formatLevelFeedback(name, pct) {
        if (pct >= 100) {
            return (i18n.levelSealed || '{name} (100%)').replace('{name}', name);
        }
        return (i18n.levelUpdated || '{name} → {pct}%')
            .replace('{name}', name)
            .replace('{pct}', String(pct));
    }

    function groupItems(items) {
        const map = new Map();
        for (const item of (items || [])) {
            const key = item.group_key || ('id:' + item.id);
            if (!map.has(key)) {
                map.set(key, {
                    key,
                    primary: item,
                    lots: [],
                    total_quantity: 0,
                    opened_count: 0,
                    min_opened_pct: null,
                    earliest_expiry: null,
                    worst_expiry_alert: null,
                });
            }
            const g = map.get(key);
            g.lots.push(item);
            const qty = Math.max(1, Number(item.quantity || 1));
            g.total_quantity += qty;
            const pct = getLotRemainingPct(item);
            if (item.is_opened || pct < 100) {
                g.opened_count += qty;
                if (g.min_opened_pct === null || pct < g.min_opened_pct) {
                    g.min_opened_pct = pct;
                }
            }
            if (item.expiry_date) {
                if (!g.earliest_expiry || item.expiry_date < g.earliest_expiry) {
                    g.earliest_expiry = item.expiry_date;
                }
            }
            if (item.expiry_alert === 'expired' || (item.expiry_alert === 'soon' && g.worst_expiry_alert !== 'expired')) {
                g.worst_expiry_alert = item.expiry_alert;
            }
        }
        return Array.from(map.values());
    }

    function buildGroupRowsHtml(group) {
        const p = group.primary;
        const totalQty = group.total_quantity;
        const isExpanded = expandedGroups.has(group.key);
        let lots = group.lots;
        if (isExpanded && frozenLotOrders.has(group.key)) {
            const order = frozenLotOrders.get(group.key);
            const rank = new Map(order.map((id, idx) => [id, idx]));
            lots = group.lots.slice().sort((a, b) => {
                const ra = rank.has(a.id) ? rank.get(a.id) : Number.MAX_SAFE_INTEGER;
                const rb = rank.has(b.id) ? rank.get(b.id) : Number.MAX_SAFE_INTEGER;
                return ra - rb;
            });
            frozenLotOrders.set(group.key, lots.map(l => l.id));
        }

        let openedTag = '';
        if (group.opened_count > 0) {
            const pctNum = group.min_opened_pct ?? 50;
            const tierClass = getLevelTierClass(pctNum);
            const openedLabel = group.opened_count === 1
                ? `${pctNum}%`
                : `${group.opened_count} ${escapeHtml(i18n.openedLower || i18n.opened)} · ${pctNum}%`;
            openedTag = `<span class="prov-opened-tag ${tierClass}" title="${escapeHtml(i18n.opened || 'Opened')} (${pctNum}%)">📂 ${openedLabel}</span>`;
        }

        let dlcCell = '<span class="prov-dlc-empty">&mdash;</span>';
        if (group.worst_expiry_alert === 'expired') {
            dlcCell = `<span class="prov-dlc-pill prov-dlc-expired" title="${escapeHtml(i18n.expired || 'Expired')}">⚠️ ${escapeHtml(group.earliest_expiry)}</span>`;
        } else if (group.worst_expiry_alert === 'soon') {
            dlcCell = `<span class="prov-dlc-pill prov-dlc-soon" title="${escapeHtml(i18n.soon || 'Soon')}">⏳ ${escapeHtml(group.earliest_expiry)}</span>`;
        } else if (group.earliest_expiry) {
            dlcCell = `<span class="prov-dlc-text boat-spec-mono">${escapeHtml(group.earliest_expiry)}</span>`;
        }

        const metaChips = [
            `<span class="prov-meta-chip">${p.category_icon || categoryIcons[p.category] || '📦'} ${escapeHtml(categoryLabels[p.category] || p.category)}</span>`,
        ];
        if (p.brand) {
            metaChips.push(`<span class="prov-meta-chip">🏷️ ${escapeHtml(p.brand)}</span>`);
        }
        if (p.unit) {
            metaChips.push(`<span class="prov-meta-chip">⚖️ ${escapeHtml(p.unit)}</span>`);
        }
        if (p.barcode) {
            metaChips.push(`<span class="prov-meta-chip boat-spec-mono">║▌ ${escapeHtml(p.barcode)}</span>`);
        }

        const notesList = [];
        for (const lot of lots) {
            if (lot.notes && !notesList.includes(lot.notes)) {
                notesList.push(lot.notes);
            }
        }
        const notesHtml = notesList.length > 0
            ? `<div class="prov-detail-notes text-muted text-sm">📝 ${escapeHtml(notesList.join(' · ')).replace(/\n/g, '<br>')}</div>`
            : '';

        const rowsHtml = lots.map(lot => {
            const qtyHtml = lot.quantity > 1 ? `<span class="provision-lot-qty">&times;${lot.quantity}</span>` : '';
            const lotPct = getLotRemainingPct(lot);
            const levelBtns = REMAINING_LEVELS.map(lvl => {
                const isActive = lotPct === lvl;
                return `<button type="button" class="lot-level-btn ${isActive ? 'is-active level-' + lvl : ''}" data-action="set-level" data-provision-id="${lot.id}" data-level="${lvl}" aria-pressed="${isActive ? 'true' : 'false'}">${lvl}%</button>`;
            }).join('');
            return `
                <div class="provision-lot-row" data-provision-id="${lot.id}">
                    <div class="provision-lot-meta">
                        <span class="text-muted text-sm">🗓️ ${escapeHtml(lot.added_date || '')}</span>
                        ${qtyHtml}
                    </div>
                    <div class="provision-lot-controls">
                        <label class="lot-expiry-field" title="${escapeHtml(i18n.expiryDate || 'DLC')}">
                            <span class="lot-expiry-label">DLC</span>
                            <input type="date" class="lot-expiry-input" data-action="set-expiry" data-provision-id="${lot.id}" value="${escapeHtml(lot.expiry_date || '')}">
                        </label>
                        <div class="lot-level-picker" role="group" aria-label="${escapeHtml(i18n.levelLabel || 'Remaining level')}">
                            ${levelBtns}
                        </div>
                        <button type="button" class="lot-mini-btn lot-remove-btn" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1" title="${escapeHtml(i18n.remove || 'Remove')}">&times;</button>
                    </div>
                </div>
            `;
        }).join('');

        return `
            <tr class="prov-row ${isExpanded ? 'is-expanded' : ''}"
                data-action="toggle-details"
                data-category="${escapeHtml(p.category)}"
                data-group-key="${escapeHtml(group.key)}"
                tabindex="0"
                aria-expanded="${isExpanded ? 'true' : 'false'}">
                <td class="prov-cell-item">
                    <div class="prov-item-main">
                        <span class="prov-item-name">${escapeHtml(p.name)}</span>
                        ${openedTag}
                    </div>
                </td>
                <td class="prov-cell-dlc">${dlcCell}</td>
                <td class="prov-cell-qty">
                    <span class="prov-qty-badge">${totalQty}</span>
                </td>
            </tr>
            <tr class="prov-detail-row" data-details-for="${escapeHtml(group.key)}" ${isExpanded ? '' : 'hidden'}>
                <td colspan="3" class="prov-detail-cell">
                    <div class="prov-detail-panel">
                        <div class="prov-detail-info">
                            <div class="prov-detail-meta">${metaChips.join('')}</div>
                            <div class="prov-detail-actions">
                                <button type="button" class="btn btn-outline btn-xs" data-action="adjust" data-provision-id="${p.id}" data-delta="1">${escapeHtml(i18n.addOneBtn || '+1')}</button>
                                <a href="?route=boat_provision_edit&id=${p.id}" class="btn btn-outline btn-xs">✎ ${escapeHtml(i18n.edit)}</a>
                            </div>
                        </div>
                        ${notesHtml}
                        <div class="provision-lots">${rowsHtml}</div>
                    </div>
                </td>
            </tr>
        `;
    }

    function renderProvisionGroups(items) {
        if (!grid || !Array.isArray(items)) return;
        const allGroups = groupItems(items);
        const filteredGroups = allGroups.filter(groupMatchesFilters);

        const byCategory = new Map();
        const catOrder = categoriesOrder.length > 0 ? categoriesOrder : [];
        for (const cat of catOrder) {
            byCategory.set(cat, []);
        }
        for (const g of filteredGroups) {
            const cat = g.primary.category || 'other';
            if (!byCategory.has(cat)) {
                byCategory.set(cat, []);
            }
            byCategory.get(cat).push(g);
        }

        const htmlParts = [];
        for (const [cat, catGroups] of byCategory.entries()) {
            if (catGroups.length === 0) continue;
            catGroups.sort(compareGroups);
            const catUnits = catGroups.reduce((sum, g) => sum + g.total_quantity, 0);
            htmlParts.push(`
                <tr class="prov-cat-row" data-category="${escapeHtml(cat)}">
                    <td colspan="3">
                        <div class="prov-cat-header">
                            <span class="prov-cat-title">
                                <span aria-hidden="true">${categoryIcons[cat] || '📦'}</span>
                                <span>${escapeHtml(categoryLabels[cat] || cat)}</span>
                            </span>
                            <span class="prov-cat-count">${catUnits}</span>
                        </div>
                    </td>
                </tr>
            `);
            for (const g of catGroups) {
                htmlParts.push(buildGroupRowsHtml(g));
            }
        }

        grid.innerHTML = htmlParts.join('');
        if (searchEmptyEl) {
            searchEmptyEl.hidden = !(allGroups.length > 0 && filteredGroups.length === 0);
        }
    }

    function syncSortHeadersUI() {
        if (!sheetEl) return;
        sheetEl.querySelectorAll('.prov-sort-btn').forEach(btn => {
            const field = btn.getAttribute('data-sort');
            const isActive = field === sortField;
            btn.classList.toggle('active', isActive);
            btn.setAttribute('data-dir', isActive ? sortDir : '');
            const ind = btn.querySelector('.prov-sort-indicator');
            if (ind) {
                ind.textContent = isActive ? (sortDir === 'asc' ? '▲' : '▼') : '';
            }
        });
    }

    function syncBoatState(data) {
        if (Array.isArray(data.items)) {
            currentItems = data.items.slice();
            renderProvisionGroups(currentItems);
            if (currentView === 'no_barcode') {
                if (scanMode === 'remove') {
                    renderNoBarcodeRemoveList();
                } else {
                    renderNoBarcodeSuggestions();
                }
            }
        }
        if (data.summary) {
            updateSummary(data.summary);
        }
    }

    async function postJson(route, payload) {
        const resp = await fetch('?route=' + route, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': csrfToken,
            },
            body: JSON.stringify(payload),
        });
        return resp.json();
    }

    // Live search input
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            searchQuery = searchInput.value || '';
            if (searchClearBtn) searchClearBtn.hidden = searchQuery.trim() === '';
            renderProvisionGroups(currentItems);
        });
    }
    searchClearBtn?.addEventListener('click', function () {
        if (!searchInput) return;
        searchInput.value = '';
        searchQuery = '';
        searchClearBtn.hidden = true;
        renderProvisionGroups(currentItems);
        searchInput.focus();
    });

    // Quick filter pills (All / Expiry alerts / Opened)
    if (quickFiltersEl) {
        quickFiltersEl.addEventListener('click', function (e) {
            const btn = e.target.closest('button[data-filter]');
            if (!btn) return;
            activeQuickFilter = btn.getAttribute('data-filter') || 'all';
            quickFiltersEl.querySelectorAll('button[data-filter]').forEach(b => b.classList.toggle('active', b === btn));
            renderProvisionGroups(currentItems);
        });
    }

    // Column sorting in spreadsheet header
    if (sheetEl) {
        sheetEl.addEventListener('click', function (e) {
            const sortBtn = e.target.closest('.prov-sort-btn[data-sort]');
            if (!sortBtn) return;
            const field = sortBtn.getAttribute('data-sort') || 'dlc';
            if (sortField === field) {
                sortDir = sortDir === 'asc' ? 'desc' : 'asc';
            } else {
                sortField = field;
                sortDir = field === 'qty' ? 'desc' : 'asc';
            }
            syncSortHeadersUI();
            renderProvisionGroups(currentItems);
        });
    }

    function toggleRowDetails(row) {
        if (!row || !grid) return;
        const key = row.getAttribute('data-group-key');
        if (!key) return;
        const detailRow = row.nextElementSibling;
        if (!detailRow || !detailRow.classList.contains('prov-detail-row')) return;
        const willOpen = detailRow.hidden;
        detailRow.hidden = !willOpen;
        row.classList.toggle('is-expanded', willOpen);
        row.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
        if (willOpen) {
            expandedGroups.add(key);
            const lotIds = Array.from(detailRow.querySelectorAll('.provision-lot-row[data-provision-id]'))
                .map(el => parseInt(el.getAttribute('data-provision-id'), 10))
                .filter(Boolean);
            frozenLotOrders.set(key, lotIds);
        } else {
            expandedGroups.delete(key);
            frozenLotOrders.delete(key);
            renderProvisionGroups(currentItems);
        }
    }

    // Table row expand/collapse & detail actions (+1, remove unit, toggle-open)
    if (grid) {
        grid.addEventListener('keydown', function (e) {
            if (e.key !== 'Enter' && e.key !== ' ') return;
            const row = e.target.closest('tr.prov-row');
            if (!row || e.target !== row) return;
            e.preventDefault();
            toggleRowDetails(row);
        });

        grid.addEventListener('click', async function (e) {
            const btn = e.target.closest('button[data-action]');
            if (!btn) {
                const row = e.target.closest('tr.prov-row[data-action="toggle-details"]');
                if (row) {
                    toggleRowDetails(row);
                }
                return;
            }
            const action = btn.getAttribute('data-action');
            const id = parseInt(btn.getAttribute('data-provision-id'), 10);
            if (!id) return;

            const pickerGroup = action === 'set-level' ? btn.closest('.lot-level-picker') : null;
            const buttonsToLock = pickerGroup
                ? Array.from(pickerGroup.querySelectorAll('button'))
                : [btn];
            buttonsToLock.forEach(b => { b.disabled = true; });
            try {
                if (action === 'adjust') {
                    const delta = parseInt(btn.getAttribute('data-delta'), 10);
                    const data = await postJson('api/boat/provisions/adjust', { provision_id: id, delta });
                    if (!data.ok) {
                        showToast(data.error || i18n.networkError || 'Error');
                        return;
                    }
                    syncBoatState(data);
                    if (delta < 0 && data.snapshot) {
                        const msg = formatRemovedLotMessage(data.snapshot, data.product_total ?? 0);
                        showToast(msg, data.snapshot);
                    }
                } else if (action === 'set-level') {
                    if (btn.classList.contains('is-active')) {
                        return;
                    }
                    const level = parseInt(btn.getAttribute('data-level'), 10);
                    if (!REMAINING_LEVELS.includes(level)) {
                        return;
                    }
                    const data = await postJson('api/boat/provisions/set_level', {
                        provision_id: id,
                        remaining_pct: level,
                    });
                    if (!data.ok) {
                        showToast(data.error || i18n.networkError || 'Error');
                        return;
                    }
                    syncBoatState(data);
                } else if (action === 'toggle-open') {
                    const data = await postJson('api/boat/provisions/toggle_open', { provision_id: id });
                    if (!data.ok) {
                        showToast(data.error || i18n.networkError || 'Error');
                        return;
                    }
                    syncBoatState(data);
                }
            } catch (_) {
                showToast(i18n.networkError || 'Error');
            } finally {
                buttonsToLock.forEach(b => { b.disabled = false; });
            }
        });

        // Inline DLC date picker change
        grid.addEventListener('change', async function (e) {
            const input = e.target.closest('input[data-action="set-expiry"]');
            if (!input) return;
            const id = parseInt(input.getAttribute('data-provision-id'), 10);
            if (!id) return;

            input.disabled = true;
            try {
                const data = await postJson('api/boat/provisions/set_expiry', {
                    provision_id: id,
                    expiry_date: input.value || null,
                });
                if (data.ok) {
                    syncBoatState(data);
                } else {
                    showToast(data.error || i18n.networkError || 'Error');
                }
            } catch (_) {
                showToast(i18n.networkError || 'Error');
            } finally {
                input.disabled = false;
            }
        });
    }

    // Undo deleted item
    toastUndoBtn?.addEventListener('click', async function () {
        if (!lastDeletedSnapshot) return;
        const snap = lastDeletedSnapshot;
        hideToast();
        try {
            const data = await postJson('api/boat/provisions/restore', {
                boat_id: boatId,
                name: snap.name,
                brand: snap.brand,
                barcode: snap.barcode,
                category: snap.category,
                quantity: 1,
                unit: snap.unit,
                is_opened: snap.is_opened ? 1 : 0,
                remaining_pct: getLotRemainingPct(snap),
                added_date: snap.added_date,
                expiry_date: snap.expiry_date,
                notes: snap.notes,
            });
            if (data.ok && data.provision) {
                syncBoatState(data);
                showToast((i18n.restored || '').replace('{name}', data.provision.name));
            }
        } catch (_) {
            showToast(i18n.networkError || 'Error');
        }
    });

    // =========================================================================
    // Camera & Barcode Recognition Engine
    // Dual-engine: Native BarcodeDetector (ML Kit / Apple Vision) when EAN-13
    // is supported, with zxing-wasm (ZXing-C++ WASM, SRI-verified) fallback.
    // High-res camera stream + autofocus/torch/zoom + adaptive multi-pass scan.
    // =========================================================================
    const ZXING_WASM_BIN_URL = 'https://cdn.jsdelivr.net/npm/zxing-wasm@3.1.9/dist/reader/zxing_reader.wasm';
    const ZXING_WASM_BIN_SRI = 'sha384-e1dVFHrX4R8BrSuqYyKC65taezRJ6znlrUR+y30+08/evqUQM6lF441rMNJmrBbu';
    const NATIVE_BARCODE_FORMATS = ['ean_13', 'ean_8', 'upc_a', 'upc_e', 'code_128'];
    const ZXING_BARCODE_FORMATS = ['EAN13', 'EAN8', 'UPCA', 'UPCE', 'Code128'];
    const SCAN_INTERVAL_MS = 90;

    let decoderMode = null; // 'native' | 'wasm'
    let nativeDetector = null;
    let nativeDetectorDisabled = false;
    let zxingScriptPromise = null;
    let zxingReadyPromise = null;
    let decoderInitPromise = null;

    let scannerSessionId = 0;
    let scanRafId = null;
    let lastScanAttemptTs = 0;
    let frameDecodingInFlight = false;
    let scanFrameCount = 0;
    let scanCanvas = null;
    let scanCtx = null;
    let detectedFlashTimer = null;
    let focusRestoreTimer = null;
    let pendingCandidate = { code: '', count: 0, ts: 0 };
    let stickyPass = null; // { pass, tiltSign, retriesLeft }

    let availableCameras = [];
    let activeCameraDeviceId = null;
    let torchEnabled = false;
    let zoomPresets = [];
    let zoomIndex = 0;

    function loadZxingScript() {
        if (window.ZXingWASM && typeof window.ZXingWASM.readBarcodes === 'function') {
            return Promise.resolve();
        }
        if (zxingScriptPromise) return zxingScriptPromise;
        zxingScriptPromise = new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://cdn.jsdelivr.net/npm/zxing-wasm@3.1.9/dist/iife/reader/index.js';
            script.integrity = 'sha384-4bgR7L4gLLFj4JAqkIitb1UdvY6YljSWi2e40joYsNNWINRFTKQuWvMBMVIeFOgh';
            script.crossOrigin = 'anonymous';
            script.async = true;
            script.onload = () => {
                if (window.ZXingWASM && typeof window.ZXingWASM.readBarcodes === 'function') {
                    resolve();
                } else {
                    zxingScriptPromise = null;
                    reject(new Error('ZXingWASM global unavailable'));
                }
            };
            script.onerror = (err) => {
                zxingScriptPromise = null;
                reject(err);
            };
            document.head.appendChild(script);
        });
        return zxingScriptPromise;
    }

    function ensureZxingWasmReady() {
        if (decoderMode === 'wasm' && zxingReadyPromise) {
            return zxingReadyPromise;
        }
        if (zxingReadyPromise) return zxingReadyPromise;
        zxingReadyPromise = (async () => {
            const [, wasmResp] = await Promise.all([
                loadZxingScript(),
                fetch(ZXING_WASM_BIN_URL, {
                    integrity: ZXING_WASM_BIN_SRI,
                    mode: 'cors',
                    credentials: 'omit',
                }),
            ]);
            if (!wasmResp.ok) {
                throw new Error('WASM fetch failed: ' + wasmResp.status);
            }
            const wasmBinary = await wasmResp.arrayBuffer();
            await window.ZXingWASM.prepareZXingModule({
                overrides: { wasmBinary },
                fireImmediately: true,
            });
            decoderMode = 'wasm';
            return 'wasm';
        })().catch((err) => {
            zxingReadyPromise = null;
            throw err;
        });
        return zxingReadyPromise;
    }

    function ensureDecoderReady() {
        if (decoderMode) return Promise.resolve(decoderMode);
        if (decoderInitPromise) return decoderInitPromise;
        decoderInitPromise = (async () => {
            if (!nativeDetectorDisabled && typeof window.BarcodeDetector === 'function') {
                try {
                    const supported = typeof window.BarcodeDetector.getSupportedFormats === 'function'
                        ? await window.BarcodeDetector.getSupportedFormats()
                        : [];
                    const available = NATIVE_BARCODE_FORMATS.filter(f => supported.includes(f));
                    if (available.includes('ean_13')) {
                        nativeDetector = new window.BarcodeDetector({ formats: available });
                        decoderMode = 'native';
                        return 'native';
                    }
                } catch (_) {}
            }
            return ensureZxingWasmReady();
        })().catch((err) => {
            decoderInitPromise = null;
            throw err;
        });
        return decoderInitPromise;
    }

    function isValidGs1CheckDigit(digits) {
        if (!/^\d+$/.test(digits)) return false;
        const len = digits.length;
        if (len !== 8 && len !== 12 && len !== 13) return false;
        let sum = 0;
        let weight = 3;
        for (let i = len - 2; i >= 0; i--) {
            sum += (digits.charCodeAt(i) - 48) * weight;
            weight = weight === 3 ? 1 : 3;
        }
        const expected = (10 - (sum % 10)) % 10;
        return expected === (digits.charCodeAt(len - 1) - 48);
    }

    function evaluateBarcodeCandidate(rawValue, rawFormat, requireConsensus = false) {
        const code = String(rawValue || '').trim();
        if (!code || code.length < 4 || code.length > 64) return null;

        const fmt = String(rawFormat || '').toLowerCase().replace(/[^a-z0-9]/g, '');
        if (fmt === 'ean13') {
            if (!/^\d{13}$/.test(code) || !isValidGs1CheckDigit(code)) return null;
            return { code, immediate: !requireConsensus };
        }
        if (fmt === 'ean8') {
            if (!/^\d{8}$/.test(code) || !isValidGs1CheckDigit(code)) return null;
            return { code, immediate: !requireConsensus };
        }
        if (fmt === 'upca') {
            if (!/^\d{12}$/.test(code) || !isValidGs1CheckDigit(code)) return null;
            return { code, immediate: !requireConsensus };
        }
        if (fmt === 'upce') {
            if (!/^\d{6,8}$/.test(code)) return null;
            return { code, immediate: false };
        }
        // Code 128 or unrecognized format: require 2 matching frames to reject noisy false reads
        return { code, immediate: false };
    }

    function acceptDecodedCandidate(candidate, passMeta = null) {
        if (!candidate) return;
        const now = Date.now();
        if (!candidate.immediate) {
            if (pendingCandidate.code === candidate.code && (now - pendingCandidate.ts) <= 1500) {
                pendingCandidate.count += 1;
                pendingCandidate.ts = now;
            } else {
                pendingCandidate = { code: candidate.code, count: 1, ts: now };
            }
            if (pendingCandidate.count < 2) {
                if (passMeta) {
                    stickyPass = {
                        pass: passMeta.pass,
                        tiltSign: passMeta.tiltSign,
                        retriesLeft: 2,
                    };
                }
                return;
            }
        }
        pendingCandidate = { code: '', count: 0, ts: 0 };
        stickyPass = null;

        if (viewportEl) {
            viewportEl.classList.add('is-detected');
            if (detectedFlashTimer) clearTimeout(detectedFlashTimer);
            detectedFlashTimer = setTimeout(() => {
                viewportEl.classList.remove('is-detected');
            }, 340);
        }
        handleBarcodeDetected(candidate.code);
    }

    function enhanceCurvedBarcodeContrast(imageData) {
        const data = imageData.data;
        const len = data.length;
        const hist = new Uint32Array(256);
        let samples = 0;
        // Sample every 5th pixel (prime stride avoids aliasing with periodic vertical bars)
        for (let i = 0; i < len; i += 20) {
            const luma = (306 * data[i] + 601 * data[i + 1] + 117 * data[i + 2] + 512) >> 10;
            hist[luma]++;
            samples++;
        }
        if (samples < 64) return imageData;

        // Clamp bottom 3% and top 8% (92nd percentile) to suppress bright specular glare bands on glossy cans/bottles
        const loTarget = Math.floor(samples * 0.03);
        const hiTarget = Math.floor(samples * 0.92);
        let acc = 0;
        let lo = 0;
        let hi = 255;
        for (let v = 0; v < 256; v++) {
            acc += hist[v];
            if (acc >= loTarget) {
                lo = v;
                break;
            }
        }
        acc = 0;
        for (let v = 0; v < 256; v++) {
            acc += hist[v];
            if (acc >= hiTarget) {
                hi = v;
                break;
            }
        }
        const range = hi - lo;
        if (range < 16 || (lo <= 5 && hi >= 250)) return imageData;

        const lut = new Uint8Array(256);
        const scale = 255 / range;
        for (let v = 0; v < 256; v++) {
            if (v <= lo) lut[v] = 0;
            else if (v >= hi) lut[v] = 255;
            else lut[v] = Math.round((v - lo) * scale);
        }

        for (let i = 0; i < len; i += 4) {
            const luma = (306 * data[i] + 601 * data[i + 1] + 117 * data[i + 2] + 512) >> 10;
            const stretched = lut[luma];
            data[i] = stretched;
            data[i + 1] = stretched;
            data[i + 2] = stretched;
        }
        return imageData;
    }

    async function acquireCameraStream(preferredDeviceId = null) {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.getUserMedia !== 'function') {
            throw new Error('getUserMedia unavailable');
        }
        const attempts = preferredDeviceId
            ? [
                {
                    audio: false,
                    video: {
                        deviceId: { exact: preferredDeviceId },
                        width: { ideal: 1920, min: 640 },
                        height: { ideal: 1080, min: 480 },
                        frameRate: { ideal: 30, min: 15 },
                    },
                },
                {
                    audio: false,
                    video: {
                        deviceId: { exact: preferredDeviceId },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                },
                { audio: false, video: { deviceId: { exact: preferredDeviceId } } },
                { audio: false, video: { facingMode: { ideal: 'environment' }, width: { ideal: 1280 }, height: { ideal: 720 } } },
                { audio: false, video: true },
            ]
            : [
                {
                    audio: false,
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1920, min: 640 },
                        height: { ideal: 1080, min: 480 },
                        frameRate: { ideal: 30, min: 15 },
                    },
                },
                {
                    audio: false,
                    video: {
                        facingMode: { ideal: 'environment' },
                        width: { ideal: 1280 },
                        height: { ideal: 720 },
                    },
                },
                { audio: false, video: { facingMode: 'environment' } },
                { audio: false, video: true },
            ];

        let lastErr = null;
        for (const constraints of attempts) {
            try {
                return await navigator.mediaDevices.getUserMedia(constraints);
            } catch (err) {
                lastErr = err;
                const name = err?.name || '';
                if (name === 'NotAllowedError' || name === 'SecurityError') {
                    throw err;
                }
            }
        }
        throw lastErr || new Error('Unable to open camera');
    }

    function getTrackCapabilitiesSafe(track) {
        if (!track || typeof track.getCapabilities !== 'function') return {};
        try {
            return track.getCapabilities() || {};
        } catch (_) {
            return {};
        }
    }

    async function applyAdvancedConstraintSafe(track, constraintObj) {
        if (!track || typeof track.applyConstraints !== 'function') return false;
        try {
            await track.applyConstraints({ advanced: [constraintObj] });
            return true;
        } catch (_) {
            return false;
        }
    }

    async function applyOptimalTrackSettings(track) {
        const caps = getTrackCapabilitiesSafe(track);
        if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
            await applyAdvancedConstraintSafe(track, { focusMode: 'continuous' });
        }
        if (Array.isArray(caps.exposureMode) && caps.exposureMode.includes('continuous')) {
            await applyAdvancedConstraintSafe(track, { exposureMode: 'continuous' });
        }
        if (Array.isArray(caps.whiteBalanceMode) && caps.whiteBalanceMode.includes('continuous')) {
            await applyAdvancedConstraintSafe(track, { whiteBalanceMode: 'continuous' });
        }
        return caps;
    }

    function computeZoomPresets(zoomCap) {
        if (!zoomCap || typeof zoomCap.min !== 'number' || typeof zoomCap.max !== 'number') {
            return [];
        }
        const min = zoomCap.min;
        const max = zoomCap.max;
        if (max - min < 0.35) return [];

        const candidates = [min <= 1 && max >= 1 ? 1 : min, 1.5, 2, 2.5];
        const presets = [];
        for (const val of candidates) {
            const clamped = Math.max(min, Math.min(max, Math.round(val * 10) / 10));
            if (presets.every(p => Math.abs(p - clamped) >= 0.25)) {
                presets.push(clamped);
            }
            if (presets.length >= 3) break;
        }
        return presets.length >= 2 ? presets : [];
    }

    function formatZoomLabel(val) {
        const rounded = Math.round(val * 10) / 10;
        return (Number.isInteger(rounded) ? String(rounded) : rounded.toFixed(1)) + '×';
    }

    async function refreshAvailableCameras(activeTrack) {
        if (!navigator.mediaDevices || typeof navigator.mediaDevices.enumerateDevices !== 'function') {
            availableCameras = [];
            return;
        }
        try {
            const devices = await navigator.mediaDevices.enumerateDevices();
            const videos = devices.filter(d => d.kind === 'videoinput' && d.deviceId);
            // Put rear/environment cameras first, prioritizing standard wide lenses over ultra-wide/macro/front
            videos.sort((a, b) => {
                const score = (label) => {
                    const l = String(label || '').toLowerCase();
                    let s = 0;
                    if (/back|rear|environment|arri[eè]re/.test(l)) s += 10;
                    if (/front|user|facetime|avant|selfie/.test(l)) s -= 10;
                    if (/ultra|0\.5|wide.?angle|macro|depth|tele/.test(l)) s -= 3;
                    return s;
                };
                return score(b.label) - score(a.label);
            });
            availableCameras = videos;
            const currentSettings = typeof activeTrack?.getSettings === 'function' ? activeTrack.getSettings() : null;
            if (currentSettings?.deviceId) {
                activeCameraDeviceId = currentSettings.deviceId;
            }
        } catch (_) {
            availableCameras = [];
        }
    }

    function triggerTapToFocus(clientX, clientY) {
        if (!viewportEl || !cameraTrack || !cameraRunning || cameraPaused) return;
        const rect = viewportEl.getBoundingClientRect();
        if (rect.width <= 0 || rect.height <= 0) return;

        const relX = Math.max(0.05, Math.min(0.95, (clientX - rect.left) / rect.width));
        const relY = Math.max(0.05, Math.min(0.95, (clientY - rect.top) / rect.height));

        const existingRing = viewportEl.querySelector('.scanner-focus-ring');
        if (existingRing) existingRing.remove();
        const ring = document.createElement('div');
        ring.className = 'scanner-focus-ring';
        ring.style.left = (relX * 100).toFixed(1) + '%';
        ring.style.top = (relY * 100).toFixed(1) + '%';
        viewportEl.appendChild(ring);
        setTimeout(() => ring.remove(), 700);

        const caps = getTrackCapabilitiesSafe(cameraTrack);
        const focusConstraint = {};
        if (caps.pointsOfInterest) {
            focusConstraint.pointsOfInterest = [{ x: relX, y: relY }];
        }
        if (Array.isArray(caps.focusMode) && caps.focusMode.includes('single-shot')) {
            focusConstraint.focusMode = 'single-shot';
        } else if (Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
            focusConstraint.focusMode = 'continuous';
        }
        if (Object.keys(focusConstraint).length > 0) {
            applyAdvancedConstraintSafe(cameraTrack, focusConstraint).then(() => {
                if (focusConstraint.focusMode === 'single-shot' && Array.isArray(caps.focusMode) && caps.focusMode.includes('continuous')) {
                    if (focusRestoreTimer) clearTimeout(focusRestoreTimer);
                    focusRestoreTimer = setTimeout(() => {
                        if (cameraTrack && cameraRunning) {
                            applyAdvancedConstraintSafe(cameraTrack, { focusMode: 'continuous' });
                        }
                    }, 700);
                }
            });
        }
    }

    function buildScannerViewportUI(videoEl, caps) {
        if (!viewportEl) return;
        viewportEl.innerHTML = '';
        viewportEl.appendChild(videoEl);

        const reticle = document.createElement('div');
        reticle.className = 'scanner-reticle';
        reticle.setAttribute('aria-hidden', 'true');
        reticle.innerHTML = `
            <div class="scanner-reticle-box">
                <span class="scanner-corner tl"></span>
                <span class="scanner-corner tr"></span>
                <span class="scanner-corner bl"></span>
                <span class="scanner-corner br"></span>
                <div class="scanner-laser"></div>
            </div>
        `;
        viewportEl.appendChild(reticle);

        if (i18n.scannerAimHint) {
            const hint = document.createElement('div');
            hint.className = 'scanner-aim-hint';
            hint.textContent = i18n.scannerAimHint;
            viewportEl.appendChild(hint);
        }

        const hud = document.createElement('div');
        hud.className = 'scanner-hud-controls';
        let hasHudBtn = false;

        if (caps.torch) {
            hasHudBtn = true;
            const btnTorch = document.createElement('button');
            btnTorch.type = 'button';
            btnTorch.className = 'scanner-hud-btn';
            btnTorch.setAttribute('aria-label', i18n.scannerTorch || 'Flashlight');
            btnTorch.title = i18n.scannerTorch || 'Flashlight';
            btnTorch.setAttribute('aria-pressed', 'false');
            btnTorch.textContent = '🔦';
            btnTorch.addEventListener('click', async (e) => {
                e.stopPropagation();
                if (!cameraTrack) return;
                const next = !torchEnabled;
                const ok = await applyAdvancedConstraintSafe(cameraTrack, { torch: next });
                if (ok) {
                    torchEnabled = next;
                    btnTorch.classList.toggle('is-active', torchEnabled);
                    btnTorch.setAttribute('aria-pressed', torchEnabled ? 'true' : 'false');
                }
            });
            hud.appendChild(btnTorch);
        }

        zoomPresets = computeZoomPresets(caps.zoom);
        zoomIndex = 0;
        if (zoomPresets.length >= 2) {
            hasHudBtn = true;
            const currentSettings = typeof cameraTrack?.getSettings === 'function' ? cameraTrack.getSettings() : null;
            if (typeof currentSettings?.zoom === 'number') {
                let closest = 0;
                for (let i = 1; i < zoomPresets.length; i++) {
                    if (Math.abs(zoomPresets[i] - currentSettings.zoom) < Math.abs(zoomPresets[closest] - currentSettings.zoom)) {
                        closest = i;
                    }
                }
                zoomIndex = closest;
            }
            const btnZoom = document.createElement('button');
            btnZoom.type = 'button';
            btnZoom.className = 'scanner-hud-btn scanner-hud-zoom';
            btnZoom.setAttribute('aria-label', i18n.scannerZoom || 'Zoom');
            btnZoom.title = i18n.scannerZoom || 'Zoom';
            btnZoom.textContent = formatZoomLabel(zoomPresets[zoomIndex]);
            btnZoom.classList.toggle('is-active', zoomIndex > 0);
            btnZoom.addEventListener('click', async (e) => {
                e.stopPropagation();
                if (!cameraTrack || zoomPresets.length < 2) return;
                const nextIdx = (zoomIndex + 1) % zoomPresets.length;
                const ok = await applyAdvancedConstraintSafe(cameraTrack, { zoom: zoomPresets[nextIdx] });
                if (ok) {
                    zoomIndex = nextIdx;
                    btnZoom.textContent = formatZoomLabel(zoomPresets[zoomIndex]);
                    btnZoom.classList.toggle('is-active', zoomIndex > 0);
                }
            });
            hud.appendChild(btnZoom);
        }

        if (availableCameras.length > 1) {
            hasHudBtn = true;
            const btnSwitch = document.createElement('button');
            btnSwitch.type = 'button';
            btnSwitch.className = 'scanner-hud-btn';
            btnSwitch.setAttribute('aria-label', i18n.scannerSwitchCamera || 'Switch camera');
            btnSwitch.title = i18n.scannerSwitchCamera || 'Switch camera';
            btnSwitch.textContent = '🔄';
            btnSwitch.addEventListener('click', async (e) => {
                e.stopPropagation();
                if (availableCameras.length < 2 || cameraStarting) return;
                const curIdx = availableCameras.findIndex(c => c.deviceId === activeCameraDeviceId);
                const nextCam = availableCameras[(curIdx + 1) % availableCameras.length];
                if (!nextCam) return;
                const nextSession = ++scannerSessionId;
                await stopCamera();
                if (nextSession !== scannerSessionId || !scannerPanel || scannerPanel.hidden) return;
                startCamera(nextSession, nextCam.deviceId);
            });
            hud.appendChild(btnSwitch);
        }

        if (hasHudBtn) {
            viewportEl.appendChild(hud);
        }
    }

    viewportEl?.addEventListener('click', function (e) {
        if (e.target.closest('.scanner-hud-controls')) return;
        triggerTapToFocus(e.clientX, e.clientY);
    });

    async function decodeCurrentVideoFrame() {
        const video = cameraVideoEl;
        if (!video || video.readyState < 2 || video.videoWidth <= 0 || video.videoHeight <= 0) {
            return;
        }

        if (decoderMode === 'native' && nativeDetector) {
            try {
                const barcodes = await nativeDetector.detect(video);
                if (Array.isArray(barcodes) && barcodes.length > 0) {
                    for (const b of barcodes) {
                        const cand = evaluateBarcodeCandidate(b?.rawValue, b?.format);
                        if (cand) {
                            acceptDecodedCandidate(cand);
                            return;
                        }
                    }
                }
                return;
            } catch (_) {
                // Native detector threw on this platform/frame: permanently switch to ZXing-C++ WASM
                nativeDetector = null;
                nativeDetectorDisabled = true;
                decoderMode = null;
                decoderInitPromise = null;
                try {
                    await ensureZxingWasmReady();
                } catch (_) {
                    return;
                }
                if (!cameraRunning || cameraPaused || cameraVideoEl !== video) {
                    return;
                }
            }
        }

        if (decoderMode !== 'wasm' || !window.ZXingWASM) return;

        const vw = video.videoWidth;
        const vh = video.videoHeight;

        let pass;
        let tiltSign;
        if (
            stickyPass
            && stickyPass.retriesLeft > 0
            && pendingCandidate.code
            && (Date.now() - pendingCandidate.ts) <= 1500
        ) {
            // Replay the winning pass (including exact tilt sign) up to 2 times for fast consensus
            pass = stickyPass.pass;
            tiltSign = stickyPass.tiltSign;
            stickyPass.retriesLeft -= 1;
            if (stickyPass.retriesLeft <= 0) {
                stickyPass = null;
            }
        } else {
            stickyPass = null;
            const frameIdx = scanFrameCount++;
            pass = frameIdx % 5;
            tiltSign = (Math.floor(frameIdx / 5) % 2 === 0) ? 1 : -1;
        }

        let sx = 0;
        let sy = 0;
        let sw = vw;
        let sh = vh;
        let maxW = 960;
        let binarizer = 'LocalAverage';
        let minLineCount = 2;
        let stretchContrast = false;
        let tiltAngleRad = 0;

        if (pass === 0) {
            // Pass 0: High-resolution center crop — fast instant lock on standard barcodes
            sw = Math.round(vw * 0.86);
            sh = Math.round(vh * 0.62);
            sx = Math.round((vw - sw) / 2);
            sy = Math.round((vh - sh) / 2);
            maxW = 1280;
        } else if (pass === 1) {
            // Pass 1: Tight center band + glare-clamped contrast stretch — rescues glossy/curved cans
            sw = Math.round(vw * 0.88);
            sh = Math.round(vh * 0.42);
            sx = Math.round((vw - sw) / 2);
            sy = Math.round((vh - sh) / 2);
            maxW = 1280;
            binarizer = 'GlobalHistogram';
            minLineCount = 1;
            stretchContrast = true;
        } else if (pass === 2) {
            // Pass 2: Full frame — catches barcodes held outside the aiming reticle
            maxW = 960;
        } else if (pass === 3) {
            // Pass 3: Single-line rescue on high-res center crop — handles heavy cylindrical curvature
            sw = Math.round(vw * 0.86);
            sh = Math.round(vh * 0.62);
            sx = Math.round((vw - sw) / 2);
            sy = Math.round((vh - sh) / 2);
            maxW = 1280;
            minLineCount = 1;
        } else {
            // Pass 4: ±15° tilted center crop — eliminates diagonal dead-angle zones on curved bottles/cans
            sw = Math.round(vw * 0.86);
            sh = Math.round(vh * 0.62);
            sx = Math.round((vw - sw) / 2);
            sy = Math.round((vh - sh) / 2);
            maxW = 960;
            minLineCount = 1;
            tiltAngleRad = tiltSign * (15 * Math.PI / 180);
        }

        const scale = sw > maxW ? (maxW / sw) : 1;
        const dw = Math.max(64, Math.round(sw * scale));
        const dh = Math.max(64, Math.round(sh * scale));

        if (!scanCanvas) {
            scanCanvas = document.createElement('canvas');
            scanCtx = scanCanvas.getContext('2d', { willReadFrequently: true });
        }
        if (!scanCtx) return;

        if (scanCanvas.width !== dw || scanCanvas.height !== dh) {
            scanCanvas.width = dw;
            scanCanvas.height = dh;
        }

        if (tiltAngleRad !== 0) {
            scanCtx.save();
            scanCtx.fillStyle = '#808080';
            scanCtx.fillRect(0, 0, dw, dh);
            scanCtx.translate(dw / 2, dh / 2);
            scanCtx.rotate(tiltAngleRad);
            scanCtx.drawImage(video, sx, sy, sw, sh, -dw / 2, -dh / 2, dw, dh);
            scanCtx.restore();
        } else {
            scanCtx.drawImage(video, sx, sy, sw, sh, 0, 0, dw, dh);
        }

        let imageData = scanCtx.getImageData(0, 0, dw, dh);
        if (stretchContrast) {
            imageData = enhanceCurvedBarcodeContrast(imageData);
        }

        const results = await window.ZXingWASM.readBarcodes(imageData, {
            formats: ZXING_BARCODE_FORMATS,
            tryHarder: true,
            tryRotate: true,
            tryInvert: true,
            tryDownscale: true,
            downscaleFactor: 2,
            downscaleThreshold: 600,
            minLineCount,
            maxNumberOfSymbols: 1,
            eanAddOnSymbol: 'Ignore',
            textMode: 'Plain',
            binarizer,
        });

        if (Array.isArray(results) && results.length > 0) {
            const requireConsensus = minLineCount < 2;
            for (const r of results) {
                if (!r || r.isValid === false || !r.text) continue;
                const cand = evaluateBarcodeCandidate(r.text, r.format, requireConsensus);
                if (cand) {
                    acceptDecodedCandidate(cand, { pass, tiltSign });
                    return;
                }
            }
        }
    }

    function scheduleNextScan() {
        if (scanRafId !== null) return;
        if (!cameraRunning || cameraPaused) return;
        scanRafId = requestAnimationFrame((ts) => {
            scanRafId = null;
            if (!cameraRunning || cameraPaused) return;
            if (
                !frameDecodingInFlight
                && !scanLocked
                && currentView === 'camera'
                && Date.now() >= resumeCooldownUntil
                && (ts - lastScanAttemptTs) >= SCAN_INTERVAL_MS
            ) {
                lastScanAttemptTs = ts;
                frameDecodingInFlight = true;
                decodeCurrentVideoFrame()
                    .catch(() => {})
                    .finally(() => {
                        frameDecodingInFlight = false;
                        if (cameraRunning && !cameraPaused) {
                            scheduleNextScan();
                        }
                    });
            } else {
                scheduleNextScan();
            }
        });
    }

    function stopScanLoop() {
        if (scanRafId !== null) {
            cancelAnimationFrame(scanRafId);
            scanRafId = null;
        }
    }

    function releaseStreamTracks(stream) {
        if (!stream || typeof stream.getTracks !== 'function') return;
        stream.getTracks().forEach(track => {
            try { track.stop(); } catch (_) {}
        });
    }

    async function startCamera(sessionId = ++scannerSessionId, preferredDeviceId = activeCameraDeviceId) {
        if (!viewportEl || cameraRunning || cameraStarting) return;
        cameraStarting = true;
        cameraPaused = false;
        torchEnabled = false;
        pendingCandidate = { code: '', count: 0, ts: 0 };
        stickyPass = null;
        viewportEl.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraStarting)}</div>`;

        let stream = null;
        try {
            // Start camera acquisition and barcode decoder initialization concurrently
            const decoderPromise = ensureDecoderReady();
            decoderPromise.catch(() => {});
            stream = await acquireCameraStream(preferredDeviceId);

            if (sessionId !== scannerSessionId) {
                releaseStreamTracks(stream);
                return;
            }
            if (!scannerPanel || scannerPanel.hidden) {
                cameraStarting = false;
                releaseStreamTracks(stream);
                return;
            }

            const track = stream.getVideoTracks()[0] || null;
            const videoEl = document.createElement('video');
            videoEl.className = 'scanner-video';
            videoEl.setAttribute('autoplay', '');
            videoEl.setAttribute('playsinline', '');
            videoEl.setAttribute('muted', '');
            videoEl.autoplay = true;
            videoEl.playsInline = true;
            videoEl.muted = true;
            videoEl.srcObject = stream;

            const [caps] = await Promise.all([
                applyOptimalTrackSettings(track),
                refreshAvailableCameras(track),
                videoEl.play().catch(() => {}),
            ]);

            if (sessionId !== scannerSessionId) {
                videoEl.srcObject = null;
                releaseStreamTracks(stream);
                return;
            }
            if (!scannerPanel || scannerPanel.hidden) {
                cameraStarting = false;
                videoEl.srcObject = null;
                releaseStreamTracks(stream);
                return;
            }

            cameraStream = stream;
            cameraTrack = track;
            cameraVideoEl = videoEl;
            cameraRunning = true;
            cameraStarting = false;
            scanFrameCount = 0;

            buildScannerViewportUI(videoEl, caps);

            // Wait for decoder (instant if native or cached, otherwise finishes loading WASM while preview is already live)
            await decoderPromise;
            if (sessionId !== scannerSessionId || !cameraRunning) {
                return;
            }

            // If user navigated into a sheet while camera was initializing, pause immediately
            if (currentView !== 'camera') {
                pauseCamera();
            } else {
                scheduleNextScan();
            }
        } catch (_) {
            // Only release this session's local stream before guarding against stale sessions
            if (stream) releaseStreamTracks(stream);
            if (sessionId !== scannerSessionId) {
                return;
            }
            cameraStarting = false;
            stopScanLoop();
            if (cameraVideoEl) {
                try { cameraVideoEl.pause(); } catch (_) {}
                cameraVideoEl.srcObject = null;
            }
            cameraRunning = false;
            cameraPaused = false;
            cameraStream = null;
            cameraTrack = null;
            cameraVideoEl = null;
            viewportEl.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraError)}</div>`;
            if (manualDetails && currentView === 'camera') manualDetails.open = true;
        }
    }

    function pauseCamera() {
        if (cameraRunning && !cameraPaused) {
            cameraPaused = true;
            stopScanLoop();
            pendingCandidate = { code: '', count: 0, ts: 0 };
            stickyPass = null;
            try {
                cameraVideoEl?.pause();
            } catch (_) {}
        }
    }

    function resumeCamera() {
        if (!scannerPanel || scannerPanel.hidden) return;
        resumeCooldownUntil = Date.now() + 550;
        lastScannedCode = '';
        pendingCandidate = { code: '', count: 0, ts: 0 };
        stickyPass = null;
        const trackAlive = Boolean(cameraTrack && cameraTrack.readyState === 'live');
        if (cameraRunning && cameraVideoEl && trackAlive) {
            if (cameraPaused) {
                cameraPaused = false;
                try {
                    cameraVideoEl.play().catch(() => {});
                } catch (_) {}
            }
            scheduleNextScan();
        } else if (cameraRunning && !trackAlive) {
            // OS killed the camera track while backgrounded (common on iOS Safari / Android Chrome)
            const nextSession = ++scannerSessionId;
            stopCamera({ sync: true }).then(() => {
                if (nextSession === scannerSessionId && scannerPanel && !scannerPanel.hidden && currentView === 'camera') {
                    startCamera(nextSession);
                }
            });
        } else if (!cameraStarting) {
            startCamera();
        }
    }

    async function stopCamera(options = {}) {
        const syncOnly = Boolean(options.sync);
        stopScanLoop();
        if (detectedFlashTimer) {
            clearTimeout(detectedFlashTimer);
            detectedFlashTimer = null;
        }
        if (focusRestoreTimer) {
            clearTimeout(focusRestoreTimer);
            focusRestoreTimer = null;
        }
        viewportEl?.classList.remove('is-detected');

        const activeStream = cameraStream;
        const activeTrack = cameraTrack;
        const activeVideo = cameraVideoEl;
        const wasTorch = torchEnabled;
        cameraRunning = false;
        cameraPaused = false;
        cameraStarting = false;
        torchEnabled = false;
        cameraStream = null;
        cameraTrack = null;
        cameraVideoEl = null;
        pendingCandidate = { code: '', count: 0, ts: 0 };
        stickyPass = null;

        if (wasTorch && activeTrack && !syncOnly) {
            await applyAdvancedConstraintSafe(activeTrack, { torch: false });
        }
        if (activeVideo) {
            try { activeVideo.pause(); } catch (_) {}
            activeVideo.srcObject = null;
        }
        releaseStreamTracks(activeStream);
        // Defensive fallback: ensure any lingering MediaStreamTracks are released
        viewportEl?.querySelectorAll('video').forEach(video => {
            releaseStreamTracks(video.srcObject);
            video.srcObject = null;
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!scannerPanel || scannerPanel.hidden) return;
        if (document.hidden) {
            pauseCamera();
        } else if (currentView === 'camera') {
            resumeCamera();
        }
    });

    window.addEventListener('pagehide', function () {
        if (cameraRunning || cameraStream) {
            stopCamera({ sync: true });
        }
    });

    // =========================================================================
    // Full-Screen Overlay & Sub-Views State Machine
    // =========================================================================
    function syncScanModeUI() {
        const isRemove = scanMode === 'remove';
        scannerPanel?.querySelectorAll('.scanner-mode-btn').forEach(b => {
            b.classList.toggle('active', b.getAttribute('data-mode') === scanMode);
        });
        if (modeHintEl) {
            modeHintEl.textContent = isRemove ? (i18n.modeRemoveHint || '') : (i18n.modeAddHint || '');
            modeHintEl.classList.toggle('mode-add', !isRemove);
            modeHintEl.classList.toggle('mode-remove', isRemove);
        }
        if (viewportEl) {
            viewportEl.classList.toggle('mode-add', !isRemove);
            viewportEl.classList.toggle('mode-remove', isRemove);
        }
        if (manualSubmitBtn) {
            manualSubmitBtn.textContent = isRemove ? (i18n.manualRemoveBtn || '') : (i18n.manualAddBtn || '');
        }
        if (btnSwitchToNoBarcodeLabel) {
            btnSwitchToNoBarcodeLabel.textContent = isRemove
                ? (i18n.noBarcodeRemoveBtn || 'Remove item')
                : (i18n.noBarcodeShort || 'No barcode');
        }
        if (currentView === 'no_barcode') {
            syncNoBarcodeModeUI();
        }
    }

    function setOverlayView(view) {
        currentView = view;
        const showModeBar = (view === 'camera' || view === 'no_barcode');
        if (topControls) topControls.hidden = !showModeBar;

        if (cameraPanel) {
            cameraPanel.classList.toggle('is-backgrounded', view !== 'camera');
        }
        if (dlcPanel) dlcPanel.hidden = (view !== 'dlc');
        if (noBarcodePanel) noBarcodePanel.hidden = (view !== 'no_barcode');

        if (scannerFsBody) {
            scannerFsBody.scrollTop = 0;
        }

        if (view === 'camera') {
            resumeCamera();
        } else {
            pauseCamera();
        }
    }

    function openOverlay(initialView = 'camera', forcedMode = null) {
        if (!scannerPanel) return;
        const wasHidden = scannerPanel.hidden;

        if (forcedMode === 'add' || forcedMode === 'remove') {
            scanMode = forcedMode;
        }

        lastScannedCode = '';
        pendingScanActive = false;
        hideScannerFeedback();
        syncScanModeUI();
        if (manualDetails) manualDetails.open = false;

        scannerPanel.hidden = false;
        document.body.classList.add('scanner-open');

        if (wasHidden && !pushedHistoryState) {
            try {
                window.history.pushState({ sillageScannerOverlay: true }, '');
                pushedHistoryState = true;
            } catch (_) {}
        }

        if (initialView === 'no_barcode') {
            currentView = 'no_barcode';
            if (topControls) topControls.hidden = false;
            cameraPanel?.classList.add('is-backgrounded');
            if (dlcPanel) dlcPanel.hidden = true;
            if (noBarcodePanel) noBarcodePanel.hidden = false;
            syncNoBarcodeModeUI();
            if (scanMode === 'add') {
                resetNoBarcodeForm();
                setTimeout(() => noBarcodeNameInput?.focus(), 60);
            } else {
                setTimeout(() => noBarcodeRemoveFilter?.focus(), 60);
            }
        } else {
            setOverlayView('camera');
        }
    }

    async function closeScanner(options = {}) {
        const fromPopState = Boolean(options.fromPopState);
        if (!scannerPanel || scannerPanel.hidden || closingScanner) return;
        closingScanner = true;

        try {
            // If user clicked "Done" while an identified scanned item with a valid name is open, save it before closing
            if (!fromPopState && currentView === 'dlc' && pendingScanActive && !dlcSubmitting) {
                const pendingName = (postScanNameInput?.value || '').trim();
                if (pendingName) {
                    const pendingExpiry = (dlcWheelTouched && dlcDateInput) ? (dlcDateInput.value.trim() || null) : null;
                    dlcSubmitting = true;
                    try {
                        const data = await postJson('api/boat/provisions/create', {
                            boat_id: boatId,
                            barcode: postScanBarcodeInput?.value || null,
                            name: pendingName,
                            brand: (postScanBrandInput?.value || '').trim(),
                            category: postScanCategorySelect?.value || 'canned',
                            quantity: Math.max(1, dlcBatchQty),
                            unit: (postScanUnitInput?.value || '').trim(),
                            expiry_date: pendingExpiry,
                        });
                        if (data.ok) {
                            syncBoatState(data);
                        }
                    } catch (_) {
                    } finally {
                        dlcSubmitting = false;
                    }
                }
            }

            scannerSessionId++;
            if (lastCodeResetTimer) {
                clearTimeout(lastCodeResetTimer);
                lastCodeResetTimer = null;
            }
            if (wheelClampTimer) {
                clearTimeout(wheelClampTimer);
                wheelClampTimer = null;
            }
            lastScannedCode = '';
            pendingScanActive = false;
            removeModalFromScanner = false;
            if (removeModal) removeModal.hidden = true;

            scannerPanel.hidden = true;
            document.body.classList.remove('scanner-open');

            if (pushedHistoryState && !fromPopState) {
                pushedHistoryState = false;
                ignoreNextPopState = true;
                try {
                    window.history.back();
                } catch (_) {
                    ignoreNextPopState = false;
                }
            } else {
                pushedHistoryState = false;
            }

            await stopCamera();
        } finally {
            closingScanner = false;
        }
    }

    window.addEventListener('popstate', function () {
        if (ignoreNextPopState) {
            ignoreNextPopState = false;
            return;
        }
        if (scannerPanel && !scannerPanel.hidden) {
            pushedHistoryState = false;
            closeScanner({ fromPopState: true });
        }
    });

    document.getElementById('btnOpenScanner')?.addEventListener('click', () => openOverlay('camera'));
    document.querySelectorAll('.js-open-scanner').forEach(btn => {
        btn.addEventListener('click', () => openOverlay('camera'));
    });
    document.querySelectorAll('.js-open-no-barcode').forEach(el => {
        el.addEventListener('click', function (e) {
            e.preventDefault();
            openOverlay('no_barcode', 'add');
        });
    });
    document.getElementById('btnCloseScanner')?.addEventListener('click', () => closeScanner());
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (removeModal && !removeModal.hidden) {
            closeRemoveDialog();
            return;
        }
        if (scannerPanel && !scannerPanel.hidden) {
            if (currentView !== 'camera' && cameraRunning) {
                pendingScanActive = false;
                hideScannerFeedback();
                setOverlayView('camera');
            } else {
                closeScanner();
            }
        }
    });

    // Mode toggle (+ Add / - Remove)
    scannerPanel?.querySelectorAll('.scanner-mode-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            scanMode = btn.getAttribute('data-mode') === 'remove' ? 'remove' : 'add';
            lastScannedCode = '';
            syncScanModeUI();
            hideScannerFeedback();
        });
    });

    // =========================================================================
    // 3-Wheel Date Picker (Day / Month / Year)
    // =========================================================================
    function daysInMonth(year, month) {
        return new Date(year, month, 0).getDate();
    }

    function formatYmd(year, month, day) {
        return `${year}-${String(month).padStart(2, '0')}-${String(day).padStart(2, '0')}`;
    }

    function updateWheelSelectionUI() {
        const clampedDay = Math.min(wheelDay, daysInMonth(wheelYear, wheelMonth));
        const ymd = formatYmd(wheelYear, wheelMonth, clampedDay);
        if (dlcDateInput) dlcDateInput.value = dlcWheelTouched ? ymd : '';

        if (dlcWheelPicker) {
            dlcWheelPicker.classList.toggle('is-untouched', !dlcWheelTouched);
        }
        if (dlcDatePreview) {
            dlcDatePreview.classList.toggle('is-empty', !dlcWheelTouched);
            if (dlcWheelTouched) {
                dlcDatePreview.textContent = `📅 ${String(clampedDay).padStart(2, '0')}/${String(wheelMonth).padStart(2, '0')}/${wheelYear} ✕`;
            } else {
                dlcDatePreview.textContent = i18n.dlcNone || 'No expiry';
            }
        }

        const markSelected = (col, val) => {
            if (!col) return;
            const target = String(val);
            col.querySelectorAll('.dlc-wheel-item').forEach(el => {
                const isSel = el.getAttribute('data-value') === target;
                el.classList.toggle('is-selected', isSel);
                el.setAttribute('aria-selected', isSel ? 'true' : 'false');
            });
        };
        markSelected(dlcWheelDay, clampedDay);
        markSelected(dlcWheelMonth, wheelMonth);
        markSelected(dlcWheelYear, wheelYear);
    }

    function syncMaxDaysInWheel(adjustScroll) {
        const maxD = daysInMonth(wheelYear, wheelMonth);
        dlcWheelDay?.querySelectorAll('.dlc-wheel-item').forEach(el => {
            const v = parseInt(el.getAttribute('data-value') || '0', 10);
            el.hidden = v > maxD;
        });
        if (wheelDay > maxD) {
            wheelDay = maxD;
            if (adjustScroll && dlcWheelDay) {
                wheelProgrammaticUntil = Date.now() + 200;
                dlcWheelDay.scrollTop = (wheelDay - 1) * WHEEL_ITEM_HEIGHT;
            }
        }
        updateWheelSelectionUI();
    }

    function scheduleWheelDayClamp() {
        if (wheelClampTimer) clearTimeout(wheelClampTimer);
        wheelClampTimer = setTimeout(() => {
            syncMaxDaysInWheel(true);
        }, 110);
    }

    function setWheelDateFromYmd(ymdStr, options = {}) {
        const smooth = Boolean(options.smooth);
        const markTouched = Boolean(options.markTouched);

        let y, m, d;
        const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymdStr || '').trim());
        if (match) {
            y = parseInt(match[1], 10);
            m = parseInt(match[2], 10);
            d = parseInt(match[3], 10);
        } else {
            const now = new Date();
            y = now.getFullYear();
            m = now.getMonth() + 1;
            d = now.getDate();
        }

        if (wheelYears.length > 0) {
            y = Math.max(wheelYears[0], Math.min(wheelYears[wheelYears.length - 1], y));
        }
        m = Math.max(1, Math.min(12, m));
        d = Math.max(1, Math.min(daysInMonth(y, m), d));

        wheelYear = y;
        wheelMonth = m;
        wheelDay = d;
        dlcWheelTouched = markTouched;

        syncMaxDaysInWheel(false);

        const dayTop = (wheelDay - 1) * WHEEL_ITEM_HEIGHT;
        const monthTop = (wheelMonth - 1) * WHEEL_ITEM_HEIGHT;
        const yearIdx = Math.max(0, wheelYears.indexOf(wheelYear));
        const yearTop = yearIdx * WHEEL_ITEM_HEIGHT;

        wheelProgrammaticUntil = Date.now() + (smooth ? 800 : 250);

        const applyScroll = (col, top) => {
            if (!col) return;
            if (smooth && typeof col.scrollTo === 'function') {
                col.scrollTo({ top, behavior: 'smooth' });
            } else {
                col.scrollTop = top;
            }
        };
        applyScroll(dlcWheelDay, dayTop);
        applyScroll(dlcWheelMonth, monthTop);
        applyScroll(dlcWheelYear, yearTop);
    }

    dlcDatePreview?.addEventListener('click', function () {
        if (!dlcWheelTouched) return;
        wheelProgrammaticUntil = Date.now() + 250;
        [dlcWheelDay, dlcWheelMonth, dlcWheelYear].forEach(col => {
            if (col) col.scrollTop = col.scrollTop;
        });
        dlcWheelTouched = false;
        clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));
        updateWheelSelectionUI();
    });

    if (dlcWheelPicker) {
        const markUserTouched = () => {
            if (!dlcWheelTouched) {
                dlcWheelTouched = true;
                updateWheelSelectionUI();
            }
        };
        dlcWheelPicker.addEventListener('touchstart', markUserTouched, { passive: true });
        dlcWheelPicker.addEventListener('pointerdown', markUserTouched);
        dlcWheelPicker.addEventListener('wheel', markUserTouched, { passive: true });

        dlcWheelDay?.addEventListener('scroll', function () {
            const maxD = daysInMonth(wheelYear, wheelMonth);
            const idx = Math.max(0, Math.min(maxD - 1, Math.round(dlcWheelDay.scrollTop / WHEEL_ITEM_HEIGHT)));
            wheelDay = idx + 1;
            if (Date.now() > wheelProgrammaticUntil) {
                dlcWheelTouched = true;
                clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));
            }
            updateWheelSelectionUI();
        }, { passive: true });

        dlcWheelMonth?.addEventListener('scroll', function () {
            const idx = Math.max(0, Math.min(11, Math.round(dlcWheelMonth.scrollTop / WHEEL_ITEM_HEIGHT)));
            wheelMonth = idx + 1;
            if (Date.now() > wheelProgrammaticUntil) {
                dlcWheelTouched = true;
                clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));
            }
            updateWheelSelectionUI();
            scheduleWheelDayClamp();
        }, { passive: true });

        dlcWheelYear?.addEventListener('scroll', function () {
            if (wheelYears.length === 0) return;
            const idx = Math.max(0, Math.min(wheelYears.length - 1, Math.round(dlcWheelYear.scrollTop / WHEEL_ITEM_HEIGHT)));
            wheelYear = wheelYears[idx];
            if (Date.now() > wheelProgrammaticUntil) {
                dlcWheelTouched = true;
                clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));
            }
            updateWheelSelectionUI();
            scheduleWheelDayClamp();
        }, { passive: true });

        dlcWheelPicker.addEventListener('click', function (e) {
            const item = e.target.closest('.dlc-wheel-item');
            if (!item || item.hidden) return;
            const col = item.closest('.dlc-wheel-col');
            const val = parseInt(item.getAttribute('data-value') || '0', 10);
            if (!col || !val) return;

            clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));
            if (col === dlcWheelDay) {
                setWheelDateFromYmd(formatYmd(wheelYear, wheelMonth, val), { smooth: true, markTouched: true });
            } else if (col === dlcWheelMonth) {
                setWheelDateFromYmd(formatYmd(wheelYear, val, Math.min(wheelDay, daysInMonth(wheelYear, val))), { smooth: true, markTouched: true });
            } else if (col === dlcWheelYear) {
                setWheelDateFromYmd(formatYmd(val, wheelMonth, Math.min(wheelDay, daysInMonth(val, wheelMonth))), { smooth: true, markTouched: true });
            }
        });

        dlcWheelPicker.addEventListener('keydown', function (e) {
            if (e.key !== 'ArrowUp' && e.key !== 'ArrowDown') return;
            const col = e.target.closest('.dlc-wheel-col');
            if (!col) return;
            e.preventDefault();
            const delta = e.key === 'ArrowDown' ? 1 : -1;
            clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));

            if (col === dlcWheelDay) {
                const maxD = daysInMonth(wheelYear, wheelMonth);
                const nextD = Math.max(1, Math.min(maxD, wheelDay + delta));
                setWheelDateFromYmd(formatYmd(wheelYear, wheelMonth, nextD), { smooth: true, markTouched: true });
            } else if (col === dlcWheelMonth) {
                const nextM = Math.max(1, Math.min(12, wheelMonth + delta));
                setWheelDateFromYmd(formatYmd(wheelYear, nextM, Math.min(wheelDay, daysInMonth(wheelYear, nextM))), { smooth: true, markTouched: true });
            } else if (col === dlcWheelYear && wheelYears.length > 0) {
                const curIdx = Math.max(0, wheelYears.indexOf(wheelYear));
                const nextIdx = Math.max(0, Math.min(wheelYears.length - 1, curIdx + delta));
                const nextY = wheelYears[nextIdx];
                setWheelDateFromYmd(formatYmd(nextY, wheelMonth, Math.min(wheelDay, daysInMonth(nextY, wheelMonth))), { smooth: true, markTouched: true });
            }
        });
    }

    // Quick Date Preset Chips (+3d, +7d, +15d, +1m, +6m, +1y, Clear)
    scannerPanel?.addEventListener('click', function (e) {
        const chip = e.target.closest('.scanner-preset-chip');
        if (!chip) return;
        const wrap = chip.closest('.scanner-date-presets');
        const targetId = wrap?.getAttribute('data-target-input');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) return;

        clearPresetHighlights(wrap);
        if (chip.getAttribute('data-clear-date') === '1') {
            input.value = '';
            return;
        }
        const days = parseInt(chip.getAttribute('data-offset-days') || '0', 10);
        const months = parseInt(chip.getAttribute('data-offset-months') || '0', 10);
        const computed = computeOffsetDateString(days, months);
        if (targetId === 'dlcDateInput') {
            setWheelDateFromYmd(computed, { smooth: true, markTouched: true });
        } else {
            input.value = computed;
        }
        chip.classList.add('active');
    });

    scannerPanel?.querySelectorAll('input[type="date"]').forEach(dateInput => {
        dateInput.addEventListener('input', function () {
            const wrap = scannerPanel.querySelector(`.scanner-date-presets[data-target-input="${dateInput.id}"]`);
            clearPresetHighlights(wrap);
        });
    });

    // =========================================================================
    // Barcode Detection & Post-Scan Automatic DLC Prompt
    // =========================================================================
    manualForm?.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (scanLocked || !manualInput) return;
        const code = manualInput.value.trim();
        if (!code) return;
        const accepted = await handleBarcodeDetected(code, true);
        if (accepted) {
            manualInput.value = '';
        }
    });

    btnScanRepeat?.addEventListener('click', async function () {
        if (!lastScannedProvision || !lastScannedProvision.id || !lastScannedMode) return;
        const delta = lastScannedMode === 'remove' ? -1 : 1;
        btnScanRepeat.disabled = true;
        try {
            const data = await postJson('api/boat/provisions/adjust', {
                provision_id: lastScannedProvision.id,
                delta,
            });
            if (!data.ok) {
                showToast(data.error || i18n.networkError || 'Error');
                return;
            }
            syncBoatState(data);
            if (data.deleted) {
                const msg = (i18n.removedFinished || '').replace('{name}', data.snapshot?.name || lastScannedProvision.name);
                showScannerFeedback(msg, 'info');
                showRepeatAction(null, null);
                showToast(msg, data.snapshot);
            } else if (data.provision) {
                lastScannedProvision = data.provision;
                const qtyDisplay = data.product_total ?? data.provision.quantity;
                const tpl = delta > 0 ? i18n.scanAdded : i18n.scanRemoved;
                showScannerFeedback(
                    (tpl || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(qtyDisplay)),
                    delta > 0 ? 'success' : 'info'
                );
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            btnScanRepeat.disabled = false;
        }
    });

    function updatePostScanSubMeta() {
        if (!postScanSubMeta) return;
        const brand = (postScanBrandInput?.value || '').trim();
        const unit = (postScanUnitInput?.value || '').trim();
        const barcode = (postScanBarcodeInput?.value || '').trim();
        const parts = [];
        if (brand) parts.push(brand);
        if (unit) parts.push(unit);
        if (barcode) parts.push('║▌ ' + barcode);
        postScanSubMeta.textContent = parts.join(' · ');
    }

    postScanCategorySelect?.addEventListener('change', function () {
        const cat = postScanCategorySelect.value || 'other';
        if (postScanCatIcon) {
            postScanCatIcon.textContent = categoryIcons[cat] || '📦';
        }
    });

    btnTogglePostScanDetails?.addEventListener('click', function () {
        if (!postScanDetailsRow) return;
        postScanDetailsRow.hidden = !postScanDetailsRow.hidden;
        if (!postScanDetailsRow.hidden) {
            postScanBrandInput?.focus();
        }
    });

    postScanBrandInput?.addEventListener('input', updatePostScanSubMeta);
    postScanUnitInput?.addEventListener('input', updatePostScanSubMeta);

    function openPostScanPanel(scanData, fallbackCode) {
        if (wheelClampTimer) {
            clearTimeout(wheelClampTimer);
            wheelClampTimer = null;
        }
        const product = scanData.product || {};
        const barcode = scanData.barcode || fallbackCode || '';
        const source = scanData.source || 'off';
        const existingStock = Number(scanData.existing_stock || 0);
        const isRecognized = Boolean(product.found && product.name);

        pendingScanActive = true;
        dlcBatchQty = 1;
        if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = '1';
        clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));

        if (postScanBarcodeInput) postScanBarcodeInput.value = barcode;
        if (postScanNameInput) postScanNameInput.value = product.name || '';
        if (postScanBrandInput) postScanBrandInput.value = product.brand || '';
        if (postScanUnitInput) postScanUnitInput.value = product.unit || '';

        const cat = product.category || 'canned';
        if (postScanCategorySelect) postScanCategorySelect.value = cat;
        if (postScanCatIcon) postScanCatIcon.textContent = categoryIcons[cat] || '🥫';
        if (postScanDetailsRow) postScanDetailsRow.hidden = true;

        if (postScanStatusBadge) {
            if (source === 'boat') {
                postScanStatusBadge.textContent = `✓ ${i18n.statusOnBoard || 'On board'} (×${existingStock})`;
                postScanStatusBadge.classList.remove('badge-warn');
            } else if (isRecognized) {
                postScanStatusBadge.textContent = `✓ ${i18n.statusOffFound || 'Recognized'}`;
                postScanStatusBadge.classList.remove('badge-warn');
            } else {
                postScanStatusBadge.textContent = `⚠️ ${i18n.statusUnknown || 'Unknown'}`;
                postScanStatusBadge.classList.add('badge-warn');
            }
        }

        updatePostScanSubMeta();
        hideScannerFeedback();

        // Unhide #scannerDlcPanel BEFORE setting scrollTop on the 3 wheels so layout dimensions exist
        setOverlayView('dlc');
        const todayYmd = computeOffsetDateString(0, 0);
        setWheelDateFromYmd(todayYmd, { smooth: false, markTouched: false });
        requestAnimationFrame(() => {
            if (currentView === 'dlc' && !dlcWheelTouched) {
                setWheelDateFromYmd(todayYmd, { smooth: false, markTouched: false });
            }
        });

        if (!isRecognized) {
            setTimeout(() => postScanNameInput?.focus(), 50);
        }
    }

    document.getElementById('btnDlcQtyMinus')?.addEventListener('click', function () {
        if (dlcBatchQty > 1) {
            dlcBatchQty--;
            if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = String(dlcBatchQty);
        }
    });

    document.getElementById('btnDlcQtyPlus')?.addEventListener('click', function () {
        if (dlcBatchQty < 200) {
            dlcBatchQty++;
            if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = String(dlcBatchQty);
        }
    });

    async function finalizePostScan(includeDate) {
        if (dlcSubmitting) return;
        if (!pendingScanActive) {
            setOverlayView('camera');
            return;
        }

        const name = (postScanNameInput?.value || '').trim();
        if (!name) {
            postScanNameInput?.focus();
            return;
        }

        const expiryVal = includeDate && dlcDateInput ? (dlcDateInput.value.trim() || null) : null;
        const batchQty = Math.max(1, dlcBatchQty);

        dlcSubmitting = true;
        const btnSave = document.getElementById('btnDlcSave');
        const btnSkip = document.getElementById('btnDlcSkip');
        if (btnSave) btnSave.disabled = true;
        if (btnSkip) btnSkip.disabled = true;

        try {
            const data = await postJson('api/boat/provisions/create', {
                boat_id: boatId,
                barcode: postScanBarcodeInput?.value || null,
                name,
                brand: (postScanBrandInput?.value || '').trim(),
                category: postScanCategorySelect?.value || 'canned',
                quantity: batchQty,
                unit: (postScanUnitInput?.value || '').trim(),
                expiry_date: expiryVal,
            });
            if (!data.ok || !data.provision) {
                showScannerFeedback(data.error || i18n.networkError || 'Error', 'error');
                return;
            }
            pendingScanActive = false;
            syncBoatState(data);
            const totalStock = data.product_total ?? batchQty;
            const addedCount = data.added_count ?? batchQty;
            setOverlayView('camera');
            showScannerFeedback(formatAddedMessage(data.provision.name, addedCount, totalStock), 'success');
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            dlcSubmitting = false;
            if (btnSave) btnSave.disabled = false;
            if (btnSkip) btnSkip.disabled = false;
        }
    }

    dlcPanel?.addEventListener('submit', function (e) {
        e.preventDefault();
        finalizePostScan(dlcWheelTouched);
    });

    document.getElementById('btnDlcSkip')?.addEventListener('click', function () {
        pendingScanActive = false;
        hideScannerFeedback();
        setOverlayView('camera');
    });

    async function handleBarcodeDetected(rawCode, fromManual = false) {
        const code = String(rawCode || '').trim();
        if (!code || scanLocked) return false;
        if (!fromManual && currentView !== 'camera') return false;
        if (!fromManual && Date.now() < resumeCooldownUntil) return false;
        if (!fromManual && code === lastScannedCode) return false;

        lastScannedCode = code;
        if (lastCodeResetTimer) clearTimeout(lastCodeResetTimer);
        if (scanMode === 'remove') {
            lastCodeResetTimer = setTimeout(() => {
                lastScannedCode = '';
            }, 1800);
        }

        scanLocked = true;
        if (manualSubmitBtn) manualSubmitBtn.disabled = true;
        let accepted = false;

        try {
            const data = await postJson('api/boat/provisions/scan', {
                boat_id: boatId,
                barcode: code,
                mode: scanMode,
            });

            if (data.status === 'identified') {
                accepted = true;
                playBeep(Boolean(data.product?.found));
                openPostScanPanel(data, code);
            } else if (data.status === 'remove_candidates' && Array.isArray(data.lots) && data.lots.length > 0) {
                accepted = true;
                playBeep(true);
                pauseCamera();
                openRemoveDialog(data.lots, { fromScanner: true });
            } else if (data.status === 'not_in_stock') {
                accepted = true;
                playBeep(false);
                showScannerFeedback((i18n.scanNotFound || '') + ' (' + code + ')', 'warn');
                showRepeatAction(null, null);
            } else {
                lastScannedCode = '';
                playBeep(false);
                showScannerFeedback(data.error || i18n.networkError, 'error');
                showRepeatAction(null, null);
            }
        } catch (_) {
            lastScannedCode = '';
            playBeep(false);
            showScannerFeedback(i18n.networkError || 'Error', 'error');
            showRepeatAction(null, null);
        } finally {
            scanLocked = false;
            if (manualSubmitBtn) manualSubmitBtn.disabled = false;
        }
        return accepted;
    }

    // =========================================================================
    // Non-Barcode Items Flow (Fruits, Vegetables, Bread, Bulk...)
    // =========================================================================
    function syncNoBarcodeModeUI() {
        const isRemove = scanMode === 'remove';
        const titleEl = document.getElementById('noBarcodeTitle');
        const subEl = document.getElementById('noBarcodeSubtitle');
        if (titleEl) {
            titleEl.textContent = '🥗 ' + (isRemove ? (i18n.noBarcodeRemoveTitle || 'Remove') : (i18n.noBarcodeTitle || 'Add'));
        }
        if (subEl) {
            subEl.hidden = isRemove;
        }
        if (noBarcodeAddSection) noBarcodeAddSection.hidden = isRemove;
        if (noBarcodeRemoveSection) noBarcodeRemoveSection.hidden = !isRemove;

        if (isRemove) {
            renderNoBarcodeRemoveList();
        } else {
            renderNoBarcodeSuggestions();
        }
    }

    function resetNoBarcodeForm() {
        selectedChipBrand = '';
        if (noBarcodeNameInput) noBarcodeNameInput.value = '';
        if (noBarcodeQtyInput) noBarcodeQtyInput.value = '1';
        if (noBarcodeUnitInput) noBarcodeUnitInput.value = '';
        if (noBarcodeCategorySelect) noBarcodeCategorySelect.value = 'fresh';
        if (noBarcodeExpiryInput) noBarcodeExpiryInput.value = '';
        clearPresetHighlights(noBarcodePanel?.querySelector('.scanner-date-presets'));
        renderNoBarcodeSuggestions();
    }

    function renderNoBarcodeSuggestions() {
        if (!noBarcodeChipsEl) return;
        const filterNorm = normalizeSearch(noBarcodeNameInput?.value || '');
        const groups = groupItems(currentItems);

        // 1. Existing non-barcode items on board first (plus barcoded items only if user typed a filter)
        const seenKeys = new Set();
        const chips = [];

        for (const g of groups) {
            const p = g.primary;
            if (p.barcode && !filterNorm) continue;
            const norm = normalizeSearch(p.name);
            const dedupeKey = `${norm}|${normalizeSearch(p.brand || '')}|${normalizeSearch(p.unit || '')}`;
            if (!norm || seenKeys.has(dedupeKey)) continue;
            if (filterNorm && !norm.includes(filterNorm)) continue;
            seenKeys.add(dedupeKey);
            seenKeys.add(norm);
            chips.push({
                name: p.name,
                brand: p.brand || '',
                category: p.category || 'fresh',
                unit: p.unit || '',
                icon: p.category_icon || categoryIcons[p.category] || '🥗',
                qty: g.total_quantity,
                onBoard: true,
            });
        }

        // 2. Built-in common produce/bulk presets
        for (const preset of bulkPresets) {
            const norm = normalizeSearch(preset.name);
            if (!norm || seenKeys.has(norm)) continue;
            if (filterNorm && !norm.includes(filterNorm)) continue;
            seenKeys.add(norm);
            chips.push({
                name: preset.name,
                brand: '',
                category: preset.category || 'fresh',
                unit: '',
                icon: categoryIcons[preset.category] || '🥗',
                qty: 0,
                onBoard: false,
            });
        }

        const wrap = document.getElementById('noBarcodeSuggestionsWrap');
        if (chips.length === 0) {
            noBarcodeChipsEl.innerHTML = '';
            if (wrap) wrap.hidden = true;
            return;
        }
        if (wrap) wrap.hidden = false;

        noBarcodeChipsEl.innerHTML = chips.slice(0, 16).map((c, idx) => {
            const qtyBadge = c.onBoard ? `<span class="scanner-chip-qty">(${c.qty})</span>` : '';
            const labelText = c.unit ? `${c.name} · ${c.unit}` : c.name;
            return `<button type="button" class="scanner-suggestion-chip ${c.onBoard ? 'is-on-board' : ''}"
                        data-chip-idx="${idx}"
                        data-name="${escapeHtml(c.name)}"
                        data-brand="${escapeHtml(c.brand)}"
                        data-category="${escapeHtml(c.category)}"
                        data-unit="${escapeHtml(c.unit)}">
                        <span aria-hidden="true">${c.icon}</span>
                        <span>${escapeHtml(labelText)}</span>
                        ${qtyBadge}
                    </button>`;
        }).join('');
    }

    noBarcodeChipsEl?.addEventListener('click', function (e) {
        const chip = e.target.closest('.scanner-suggestion-chip');
        if (!chip) return;
        const name = chip.getAttribute('data-name') || '';
        const brand = chip.getAttribute('data-brand') || '';
        const cat = chip.getAttribute('data-category') || 'fresh';
        const unit = chip.getAttribute('data-unit') || '';
        selectedChipBrand = brand;
        if (noBarcodeNameInput) noBarcodeNameInput.value = name;
        if (noBarcodeCategorySelect) noBarcodeCategorySelect.value = cat;
        if (noBarcodeUnitInput) noBarcodeUnitInput.value = unit;
        renderNoBarcodeSuggestions();
    });

    noBarcodeNameInput?.addEventListener('input', function () {
        selectedChipBrand = '';
        renderNoBarcodeSuggestions();
    });

    document.getElementById('btnNoBarcodeQtyMinus')?.addEventListener('click', function () {
        if (!noBarcodeQtyInput) return;
        const cur = Math.max(1, parseInt(noBarcodeQtyInput.value, 10) || 1);
        if (cur > 1) noBarcodeQtyInput.value = String(cur - 1);
    });

    document.getElementById('btnNoBarcodeQtyPlus')?.addEventListener('click', function () {
        if (!noBarcodeQtyInput) return;
        const cur = Math.max(1, parseInt(noBarcodeQtyInput.value, 10) || 1);
        if (cur < 200) noBarcodeQtyInput.value = String(cur + 1);
    });

    async function submitNoBarcodeItem(stayInSheet) {
        const name = (noBarcodeNameInput?.value || '').trim();
        if (!name) {
            noBarcodeNameInput?.focus();
            return;
        }
        const qtyVal = Math.max(1, Math.min(200, parseInt(noBarcodeQtyInput?.value || '1', 10) || 1));
        const payload = {
            boat_id: boatId,
            barcode: null,
            name,
            brand: selectedChipBrand || null,
            category: noBarcodeCategorySelect?.value || 'fresh',
            quantity: qtyVal,
            unit: (noBarcodeUnitInput?.value || '').trim(),
            expiry_date: (noBarcodeExpiryInput?.value || '').trim(),
        };

        const btnAnother = document.getElementById('btnNoBarcodeAddAnother');
        const btnScan = document.getElementById('btnNoBarcodeSubmitScan');
        if (btnAnother) btnAnother.disabled = true;
        if (btnScan) btnScan.disabled = true;

        try {
            const data = await postJson('api/boat/provisions/create', payload);
            if (!data.ok || !data.provision) {
                showScannerFeedback(data.error || i18n.networkError || 'Error', 'error');
                return;
            }
            playBeep(true);
            syncBoatState(data);
            const totalStock = data.product_total ?? qtyVal;
            const addedCount = data.added_count ?? qtyVal;
            const msg = formatAddedMessage(data.provision.name, addedCount, totalStock);

            resetNoBarcodeForm();
            if (stayInSheet) {
                showScannerFeedback(msg, 'success');
                noBarcodeNameInput?.focus();
            } else {
                setOverlayView('camera');
                showScannerFeedback(msg, 'success');
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            if (btnAnother) btnAnother.disabled = false;
            if (btnScan) btnScan.disabled = false;
        }
    }

    noBarcodeForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        submitNoBarcodeItem(false);
    });

    document.getElementById('btnNoBarcodeAddAnother')?.addEventListener('click', function () {
        submitNoBarcodeItem(true);
    });

    function renderNoBarcodeRemoveList() {
        if (!noBarcodeRemoveList) return;
        const filterNorm = normalizeSearch(noBarcodeRemoveFilter?.value || '');
        const groups = groupItems(currentItems);

        // Show non-barcode items first, then barcoded items
        groups.sort((a, b) => {
            const aNoBc = a.primary.barcode ? 1 : 0;
            const bNoBc = b.primary.barcode ? 1 : 0;
            if (aNoBc !== bNoBc) return aNoBc - bNoBc;
            return String(a.primary.name).localeCompare(String(b.primary.name));
        });

        const filtered = groups.filter(g => {
            if (!filterNorm) return true;
            const hay = normalizeSearch(`${g.primary.name} ${g.primary.brand || ''} ${categoryLabels[g.primary.category] || ''}`);
            return hay.includes(filterNorm);
        });

        if (filtered.length === 0) {
            noBarcodeRemoveList.innerHTML = `<div class="text-muted text-sm" style="text-align: center; padding: 1.25rem 0.5rem;">${escapeHtml(i18n.noBarcodeEmptyStock || '')}</div>`;
            return;
        }

        noBarcodeRemoveList.innerHTML = filtered.map(g => {
            const p = g.primary;
            const icon = p.category_icon || categoryIcons[p.category] || '📦';
            const subParts = [categoryLabels[p.category] || p.category];
            if (p.unit) subParts.push(p.unit);
            return `
                <div class="scanner-remove-row">
                    <div class="scanner-remove-row-info">
                        <span aria-hidden="true" style="font-size: 1.25rem;">${icon}</span>
                        <div>
                            <div class="scanner-remove-row-title">${escapeHtml(p.name)} <span class="text-muted text-sm">&times;${g.total_quantity}</span></div>
                            <div class="text-muted text-sm">${escapeHtml(subParts.join(' • '))}</div>
                        </div>
                    </div>
                    <button type="button" class="scanner-remove-btn" data-remove-group="${escapeHtml(g.key)}">&minus;1</button>
                </div>
            `;
        }).join('');
    }

    noBarcodeRemoveFilter?.addEventListener('input', renderNoBarcodeRemoveList);

    noBarcodeRemoveList?.addEventListener('click', function (e) {
        const btn = e.target.closest('button[data-remove-group]');
        if (!btn) return;
        const key = btn.getAttribute('data-remove-group');
        const group = groupItems(currentItems).find(g => g.key === key);
        if (group && group.lots.length > 0) {
            openRemoveDialog(group.lots, { fromScanner: false });
        }
    });

    // =========================================================================
    // Unified Remove / Open Lot Dialog
    // =========================================================================
    function formatDisplayYmd(ymd) {
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(ymd || '').trim());
        return m ? `${m[3]}/${m[2]}/${m[1]}` : String(ymd || '');
    }

    function formatRemovedLotMessage(snapshot, remainingTotal) {
        const name = snapshot?.name || '';
        const details = [];
        if (snapshot?.is_opened) {
            details.push(`${getLotRemainingPct(snapshot)}%`);
        }
        if (snapshot?.expiry_date) details.push(`DLC ${formatDisplayYmd(snapshot.expiry_date)}`);
        const label = details.length > 0 ? `${name} (${details.join(' · ')})` : name;

        if (remainingTotal <= 0) {
            return (i18n.removedFinished || '{name}').replace('{name}', label);
        }
        return (i18n.scanRemoved || '−1 {name} ({qty})')
            .replace('{name}', label)
            .replace('{qty}', String(remainingTotal));
    }

    function buildRemoveLotBadgesHtml(lot) {
        let html = '';
        const pct = getLotRemainingPct(lot);
        if (lot.is_opened || pct < 100) {
            html += `<span class="badge badge-prov-opened ${getLevelTierClass(pct)}">📂 ${pct}%</span>`;
        } else {
            html += `<span class="badge badge-prov-sealed">📦 ${escapeHtml(i18n.sealedBadge || 'Sealed')}</span>`;
        }
        if (lot.expiry_alert === 'expired' && lot.expiry_date) {
            html += `<span class="badge badge-eq-danger">⚠️ ${escapeHtml(i18n.expired)} (${escapeHtml(formatDisplayYmd(lot.expiry_date))})</span>`;
        } else if (lot.expiry_alert === 'soon' && lot.expiry_date) {
            html += `<span class="badge badge-eq-warn">⏳ ${escapeHtml(i18n.soon)} (${escapeHtml(formatDisplayYmd(lot.expiry_date))})</span>`;
        } else if (lot.expiry_date) {
            html += `<span class="equipment-meta-item">📆 ${escapeHtml(formatDisplayYmd(lot.expiry_date))}</span>`;
        } else {
            html += `<span class="equipment-meta-item text-muted">${escapeHtml(i18n.dlcNone || 'No expiry')}</span>`;
        }
        return html;
    }

    function buildRemoveLevelButtonsHtml(lot, compact = false) {
        const curPct = getLotRemainingPct(lot);
        const levels = [75, 50, 25];
        const cls = compact ? 'remove-level-group is-compact' : 'remove-level-group';
        const btns = levels.map(lvl => {
            const isCurrent = curPct === lvl;
            return `<button type="button" class="remove-level-btn level-${lvl} ${isCurrent ? 'is-current' : ''}" data-modal-action="set-level" data-provision-id="${lot.id}" data-level="${lvl}" ${isCurrent ? 'disabled' : ''}>${lvl}%</button>`;
        }).join('');
        return `<div class="${cls}" role="group" aria-label="${escapeHtml(i18n.levelLabel || 'Remaining level')}">${btns}</div>`;
    }

    function openRemoveDialog(lots, options = {}) {
        if (!removeModal || !removeModalContent || !Array.isArray(lots) || lots.length === 0) return;

        removeModalFromScanner = Boolean(options.fromScanner);
        const primary = lots[0];
        const totalQty = lots.reduce((sum, l) => sum + Math.max(1, Number(l.quantity || 1)), 0);
        const isSingle = lots.length === 1 && totalQty === 1;

        if (removeModalIcon) {
            removeModalIcon.textContent = primary.category_icon || categoryIcons[primary.category] || '📦';
        }
        if (removeModalTitle) {
            removeModalTitle.textContent = primary.name || '';
        }
        if (removeModalSubtitle) {
            const subParts = [categoryLabels[primary.category] || primary.category];
            if (primary.brand) subParts.push(primary.brand);
            if (primary.unit) subParts.push(primary.unit);
            subParts.push(`${totalQty} ${i18n.inStock || 'in stock'}`);
            removeModalSubtitle.textContent = subParts.filter(Boolean).join(' • ');
        }
        if (removeModalHint) {
            removeModalHint.textContent = isSingle
                ? (i18n.removeSingleHint || '')
                : (i18n.removeMultiHint || '');
        }

        if (isSingle) {
            const lot = lots[0];
            const addedHtml = lot.added_date
                ? `<div class="text-muted text-sm">🗓️ ${escapeHtml(i18n.addedOn || '')} ${escapeHtml(formatDisplayYmd(lot.added_date))}</div>`
                : '';
            const removeBtnLabel = lot.is_opened
                ? (i18n.removeFinishBtn || 'Finish / Remove')
                : (i18n.removeConfirmBtn || 'Remove');

            removeModalContent.innerHTML = `
                <div class="remove-lot-card is-single ${lot.is_opened ? 'is-recommended' : ''}">
                    <div class="remove-lot-info">
                        <div class="remove-lot-badges">${buildRemoveLotBadgesHtml(lot)}</div>
                        ${addedHtml}
                    </div>
                    <div class="remove-lot-actions is-level-stack">
                        ${buildRemoveLevelButtonsHtml(lot, false)}
                        <button type="button" class="btn btn-danger-soft scanner-action-btn" data-modal-action="remove" data-provision-id="${lot.id}">🗑️ ${escapeHtml(removeBtnLabel)}</button>
                    </div>
                </div>
            `;
            if (removeModalFooter) removeModalFooter.hidden = false;
        } else {
            removeModalContent.innerHTML = lots.map((lot, idx) => {
                const isRec = idx === 0 && (lot.is_opened || lot.expiry_alert === 'expired' || lot.expiry_alert === 'soon');
                const qtyText = lot.quantity > 1 ? ` &bull; <strong>&times;${lot.quantity}</strong>` : '';
                const addedText = lot.added_date
                    ? `<div class="text-muted text-sm">🗓️ ${escapeHtml(formatDisplayYmd(lot.added_date))}${qtyText}</div>`
                    : (lot.quantity > 1 ? `<div class="text-muted text-sm"><strong>&times;${lot.quantity}</strong></div>` : '');
                const removeBtnLabel = lot.is_opened
                    ? (i18n.removeFinishBtn || 'Finish')
                    : (i18n.removeOneBtn || 'Remove');
                return `
                    <div class="remove-lot-card ${isRec ? 'is-recommended' : ''}">
                        <div class="remove-lot-info">
                            <div class="remove-lot-badges">${buildRemoveLotBadgesHtml(lot)}</div>
                            ${addedText}
                        </div>
                        <div class="remove-lot-actions is-multi-levels">
                            ${buildRemoveLevelButtonsHtml(lot, true)}
                            <button type="button" class="btn btn-danger-soft btn-xs" data-modal-action="remove" data-provision-id="${lot.id}">🗑️ ${escapeHtml(removeBtnLabel)}</button>
                        </div>
                    </div>
                `;
            }).join('');
            if (removeModalFooter) removeModalFooter.hidden = false;
        }

        removeModal.hidden = false;
    }

    function closeRemoveDialog() {
        if (!removeModal || removeModal.hidden) return;
        const wasFromScanner = removeModalFromScanner;
        removeModalFromScanner = false;
        removeModal.hidden = true;
        if (wasFromScanner && scannerPanel && !scannerPanel.hidden && currentView === 'camera') {
            resumeCamera();
        }
    }

    btnCloseRemoveModal?.addEventListener('click', closeRemoveDialog);
    btnCancelRemoveModal?.addEventListener('click', closeRemoveDialog);
    removeModal?.addEventListener('click', function (e) {
        if (e.target === removeModal) {
            closeRemoveDialog();
        }
    });

    removeModalContent?.addEventListener('click', async function (e) {
        const btn = e.target.closest('button[data-modal-action]');
        if (!btn || removeModalBusy) return;

        const action = btn.getAttribute('data-modal-action');
        if (action === 'cancel') {
            closeRemoveDialog();
            return;
        }

        const id = parseInt(btn.getAttribute('data-provision-id'), 10);
        if (!id) return;

        removeModalBusy = true;
        removeModalContent.querySelectorAll('button').forEach(b => { b.disabled = true; });
        const wasFromScanner = removeModalFromScanner;

        try {
            if (action === 'remove') {
                const data = await postJson('api/boat/provisions/adjust', {
                    provision_id: id,
                    delta: -1,
                });
                if (!data.ok) {
                    showToast(data.error || i18n.networkError || 'Error');
                    return;
                }
                playBeep(true);
                syncBoatState(data);
                closeRemoveDialog();
                const msg = formatRemovedLotMessage(data.snapshot, data.product_total ?? 0);
                if (wasFromScanner || (scannerPanel && !scannerPanel.hidden)) {
                    showScannerFeedback(msg, 'info');
                }
                showToast(msg, data.snapshot);
            } else if (action === 'set-level') {
                const level = parseInt(btn.getAttribute('data-level'), 10);
                if (!REMAINING_LEVELS.includes(level)) return;
                const data = await postJson('api/boat/provisions/set_level', {
                    provision_id: id,
                    remaining_pct: level,
                });
                if (!data.ok) {
                    showToast(data.error || i18n.networkError || 'Error');
                    return;
                }
                playBeep(true);
                syncBoatState(data);
                closeRemoveDialog();
                const msg = formatLevelFeedback(data.provision?.name || '', level);
                if (wasFromScanner || (scannerPanel && !scannerPanel.hidden)) {
                    showScannerFeedback(msg, 'info');
                } else {
                    showToast(msg);
                }
            } else if (action === 'open') {
                const data = await postJson('api/boat/provisions/toggle_open', {
                    provision_id: id,
                });
                if (!data.ok) {
                    showToast(data.error || i18n.networkError || 'Error');
                    return;
                }
                playBeep(true);
                syncBoatState(data);
                closeRemoveDialog();
                const msg = (i18n.markedOpened || '{name}').replace('{name}', data.provision?.name || '');
                if (wasFromScanner || (scannerPanel && !scannerPanel.hidden)) {
                    showScannerFeedback(msg, 'info');
                } else {
                    showToast(msg);
                }
            }
        } catch (_) {
            showToast(i18n.networkError || 'Error');
        } finally {
            removeModalBusy = false;
            removeModalContent.querySelectorAll('button').forEach(b => { b.disabled = false; });
        }
    });

    btnSwitchToNoBarcode?.addEventListener('click', function () {
        hideScannerFeedback();
        setOverlayView('no_barcode');
        syncNoBarcodeModeUI();
        if (scanMode === 'add') {
            resetNoBarcodeForm();
            setTimeout(() => noBarcodeNameInput?.focus(), 50);
        } else {
            setTimeout(() => noBarcodeRemoveFilter?.focus(), 50);
        }
    });

    document.getElementById('btnBackFromNoBarcode')?.addEventListener('click', function () {
        hideScannerFeedback();
        setOverlayView('camera');
    });

    // Auto-open scanner if ?scan=1 is in URL (and strip scan=1 so page refresh won't re-open it)
    try {
        const url = new URL(window.location.href);
        if (url.searchParams.get('scan') === '1') {
            url.searchParams.delete('scan');
            window.history.replaceState(window.history.state, '', url.pathname + url.search + url.hash);
            openOverlay('camera');
        }
    } catch (_) {}
})();
