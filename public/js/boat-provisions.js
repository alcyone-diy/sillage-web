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
    const emptyState = document.getElementById('provisionsEmptyState');
    const filterBar = document.getElementById('provisionsCategoryFilter');
    const totalUnitsEl = document.getElementById('provisionsTotalUnits');
    const scannerTotalUnitsEl = document.getElementById('scannerTotalUnits');

    const toast = document.getElementById('provisionToast');
    const toastText = document.getElementById('provisionToastText');
    const toastUndoBtn = document.getElementById('provisionToastUndo');
    const toastCloseBtn = document.getElementById('provisionToastClose');

    const scannerPanel = document.getElementById('scannerPanel');
    const scannerFsBody = document.getElementById('scannerFsBody');
    const topControls = document.getElementById('scannerTopControls');
    const cameraPanel = document.getElementById('scannerCameraPanel');
    const dlcPanel = document.getElementById('scannerDlcPanel');
    const dlcForm = document.getElementById('scannerDlcForm');
    const dlcDateInput = document.getElementById('dlcDateInput');
    const dlcBatchQtyEl = document.getElementById('dlcBatchQtyValue');
    const quickAddForm = document.getElementById('scannerQuickAddForm');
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
    let activeCategory = 'all';
    const expandedGroups = new Set();

    let scanMode = 'add';
    let currentView = 'camera'; // 'camera' | 'dlc' | 'quick_add' | 'no_barcode'
    let html5Qr = null;
    let cameraRunning = false;
    let cameraPaused = false;
    let cameraStarting = false;
    let scanLocked = false;
    let resumeCooldownUntil = 0;
    let lastScannedCode = '';
    let lastCodeResetTimer = null;
    let lastScannedProvision = null;
    let lastScannedMode = null;

    let pendingDlcProvision = null;
    let dlcBatchQty = 1;
    let dlcSubmitting = false;
    let quickAddSubmitting = false;
    let selectedChipBrand = '';

    let pushedHistoryState = false;
    let ignoreNextPopState = false;

    let toastTimer = null;
    let lastDeletedSnapshot = null;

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
        if (grid) grid.style.display = hasItems ? '' : 'none';
    }

    function updateCategoryFilterBar(items) {
        if (!filterBar) return;
        const present = new Set();
        for (const it of (items || [])) {
            if (it.category) present.add(it.category);
        }
        if (present.size <= 1) {
            filterBar.hidden = true;
            activeCategory = 'all';
            return;
        }
        if (activeCategory !== 'all' && !present.has(activeCategory)) {
            activeCategory = 'all';
        }
        const order = categoriesOrder.length > 0 ? categoriesOrder : Array.from(present);
        let html = `<button type="button" class="boat-filter-pill ${activeCategory === 'all' ? 'active' : ''}" data-category="all">${escapeHtml(i18n.allCategories || 'All')}</button>`;
        for (const cat of order) {
            if (present.has(cat)) {
                const isActive = activeCategory === cat ? 'active' : '';
                html += `<button type="button" class="boat-filter-pill ${isActive}" data-category="${escapeHtml(cat)}">${escapeHtml(categoryLabels[cat] || cat)}</button>`;
            }
        }
        filterBar.innerHTML = html;
        filterBar.hidden = false;
    }

    function applyCategoryFilter() {
        if (!grid) return;
        grid.querySelectorAll('.provision-card').forEach(card => {
            card.style.display = (activeCategory === 'all' || card.getAttribute('data-category') === activeCategory) ? '' : 'none';
        });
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
                    earliest_expiry: null,
                    worst_expiry_alert: null,
                });
            }
            const g = map.get(key);
            g.lots.push(item);
            const qty = Math.max(1, Number(item.quantity || 1));
            g.total_quantity += qty;
            if (item.is_opened) g.opened_count += qty;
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

    function buildGroupCardHtml(group) {
        const p = group.primary;
        const lots = group.lots;
        const totalQty = group.total_quantity;
        const isExpanded = expandedGroups.has(group.key);

        const metaParts = [escapeHtml(categoryLabels[p.category] || p.category)];
        if (p.brand) metaParts.push(escapeHtml(p.brand));
        if (p.unit) metaParts.push(escapeHtml(p.unit));

        let badges = '';
        if (group.opened_count > 0) {
            const openedLabel = totalQty > 1
                ? `${group.opened_count} ${escapeHtml(i18n.openedLower || i18n.opened)}`
                : escapeHtml(i18n.opened);
            badges += `<span class="badge badge-prov-opened">📂 ${openedLabel}</span>`;
        }
        if (group.worst_expiry_alert === 'expired') {
            badges += `<span class="badge badge-eq-danger">⚠️ ${escapeHtml(i18n.expired)} (${escapeHtml(group.earliest_expiry)})</span>`;
        } else if (group.worst_expiry_alert === 'soon') {
            badges += `<span class="badge badge-eq-warn">⏳ ${escapeHtml(i18n.soon)} (${escapeHtml(group.earliest_expiry)})</span>`;
        } else if (group.earliest_expiry) {
            badges += `<span class="equipment-meta-item">📆 ${escapeHtml(group.earliest_expiry)}</span>`;
        }
        if (lots.length === 1 && p.added_date) {
            badges += `<span class="equipment-meta-item">🗓️ ${escapeHtml(i18n.addedOn)} ${escapeHtml(p.added_date)}</span>`;
        }

        const rowsHtml = lots.map(lot => {
            const qtyHtml = lot.quantity > 1 ? `<span class="provision-lot-qty">&times;${lot.quantity}</span>` : '';
            const openClass = lot.is_opened ? 'btn-opened-active' : '';
            const openText = lot.is_opened ? i18n.opened : i18n.openBtn;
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
                        <button type="button" class="btn btn-outline btn-xs ${openClass}" data-action="toggle-open" data-provision-id="${lot.id}">
                            📂 ${escapeHtml(openText)}
                        </button>
                        <button type="button" class="lot-mini-btn lot-remove-btn" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1" title="${escapeHtml(i18n.remove || 'Remove')}">&times;</button>
                    </div>
                </div>
            `;
        }).join('');

        const barcodeFooter = p.barcode
            ? `<span class="text-muted text-sm boat-spec-mono">║▌ ${escapeHtml(p.barcode)}</span>`
            : '<span></span>';

        return `
            <article class="glass-card provision-card"
                     data-category="${escapeHtml(p.category)}"
                     data-group-key="${escapeHtml(group.key)}">
                <div class="provision-card-top">
                    <div class="equipment-card-title-group">
                        <span class="equipment-cat-icon" aria-hidden="true">${p.category_icon || categoryIcons[p.category] || '📦'}</span>
                        <div>
                            <h3 class="equipment-card-title">${escapeHtml(p.name)}</h3>
                            <div class="text-muted text-sm">${metaParts.join(' &bull; ')}</div>
                        </div>
                    </div>
                    <div class="provision-stepper">
                        <button type="button" class="stepper-btn stepper-minus" data-action="adjust" data-provision-id="${p.id}" data-delta="-1" title="-1">&minus;</button>
                        <span class="stepper-value">${totalQty}</span>
                        <button type="button" class="stepper-btn stepper-plus" data-action="adjust" data-provision-id="${p.id}" data-delta="1" title="+1">+</button>
                    </div>
                </div>
                <div class="provision-card-bottom">
                    <div class="equipment-badges">${badges}</div>
                    <button type="button" class="btn btn-outline btn-xs" data-action="toggle-details" data-group-key="${escapeHtml(group.key)}">
                        ${isExpanded ? '▴' : '▾'} ${escapeHtml(i18n.detailsBtn || 'Details')}
                    </button>
                </div>
                <div class="provision-details" data-details-for="${escapeHtml(group.key)}" ${isExpanded ? '' : 'hidden'}>
                    <div class="provision-lots">${rowsHtml}</div>
                    <div class="provision-details-footer">
                        ${barcodeFooter}
                        <a href="?route=boat_provision_edit&id=${p.id}" class="btn btn-outline btn-xs">✎ ${escapeHtml(i18n.edit)}</a>
                    </div>
                </div>
            </article>
        `;
    }

    function renderProvisionGroups(items) {
        if (!grid || !Array.isArray(items)) return;
        const groups = groupItems(items);
        grid.innerHTML = groups.map(buildGroupCardHtml).join('');
        updateCategoryFilterBar(items);
        applyCategoryFilter();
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

    // Category filter click
    if (filterBar && grid) {
        filterBar.addEventListener('click', function (e) {
            const btn = e.target.closest('button[data-category]');
            if (!btn) return;
            activeCategory = btn.getAttribute('data-category') || 'all';
            filterBar.querySelectorAll('button[data-category]').forEach(b => b.classList.toggle('active', b === btn));
            applyCategoryFilter();
        });
    }

    // Card actions: toggle-details, +/- adjust & toggle-open
    if (grid) {
        grid.addEventListener('click', async function (e) {
            const btn = e.target.closest('button[data-action]');
            if (!btn) return;
            const action = btn.getAttribute('data-action');

            if (action === 'toggle-details') {
                const key = btn.getAttribute('data-group-key');
                const card = btn.closest('.provision-card');
                const detailsEl = card ? card.querySelector('.provision-details') : null;
                if (!key || !detailsEl) return;
                const willOpen = detailsEl.hidden;
                detailsEl.hidden = !willOpen;
                if (willOpen) {
                    expandedGroups.add(key);
                } else {
                    expandedGroups.delete(key);
                }
                btn.textContent = (willOpen ? '▴ ' : '▾ ') + (i18n.detailsBtn || 'Details');
                return;
            }

            const id = parseInt(btn.getAttribute('data-provision-id'), 10);
            if (!id) return;

            btn.disabled = true;
            try {
                if (action === 'adjust') {
                    const delta = parseInt(btn.getAttribute('data-delta'), 10);
                    const data = await postJson('api/boat/provisions/adjust', { provision_id: id, delta });
                    if (!data.ok) {
                        showToast(data.error || i18n.networkError || 'Error');
                        return;
                    }
                    syncBoatState(data);
                    if (data.deleted) {
                        const label = data.snapshot?.name || '';
                        showToast((i18n.removedFinished || '').replace('{name}', label), data.snapshot);
                    }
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
                btn.disabled = false;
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
    // Camera Management (warm pause/resume across sheets + clean stop on close)
    // =========================================================================
    function loadScannerLibrary() {
        if (window.Html5Qrcode) return Promise.resolve();
        return new Promise((resolve, reject) => {
            const script = document.createElement('script');
            script.src = 'https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js';
            script.async = true;
            script.onload = resolve;
            script.onerror = reject;
            document.head.appendChild(script);
        });
    }

    let scannerSessionId = 0;

    async function startCamera(sessionId = ++scannerSessionId) {
        if (!viewportEl || cameraRunning || cameraStarting) return;
        cameraStarting = true;
        cameraPaused = false;
        viewportEl.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraStarting)}</div>`;
        let qr = null;
        try {
            await loadScannerLibrary();
            if (sessionId !== scannerSessionId || !scannerPanel || scannerPanel.hidden) {
                cameraStarting = false;
                return;
            }
            viewportEl.innerHTML = '';
            qr = new window.Html5Qrcode('scannerViewport');
            const formats = window.Html5QrcodeSupportedFormats ? [
                window.Html5QrcodeSupportedFormats.EAN_13,
                window.Html5QrcodeSupportedFormats.EAN_8,
                window.Html5QrcodeSupportedFormats.UPC_A,
                window.Html5QrcodeSupportedFormats.UPC_E,
                window.Html5QrcodeSupportedFormats.CODE_128,
            ] : undefined;

            await qr.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: function (viewfinderWidth, viewfinderHeight) {
                        const maxW = Math.max(80, viewfinderWidth - 20);
                        const maxH = Math.max(60, viewfinderHeight - 20);
                        const width = Math.min(maxW, Math.max(160, Math.min(340, Math.floor(viewfinderWidth * 0.82))));
                        const height = Math.min(maxH, Math.max(100, Math.min(190, Math.floor(viewfinderHeight * 0.45))));
                        return { width, height };
                    },
                    formatsToSupport: formats,
                },
                (decodedText) => handleBarcodeDetected(decodedText),
                () => {}
            );
            if (sessionId !== scannerSessionId || !scannerPanel || scannerPanel.hidden) {
                cameraStarting = false;
                try {
                    await qr.stop();
                    await qr.clear();
                } catch (_) {}
                return;
            }
            html5Qr = qr;
            cameraRunning = true;
            cameraStarting = false;

            // If user navigated into a sheet while camera was initializing, pause immediately
            if (currentView !== 'camera') {
                pauseCamera();
            }
        } catch (_) {
            cameraStarting = false;
            if (qr) {
                try { await qr.clear(); } catch (_) {}
            }
            if (sessionId !== scannerSessionId) {
                return;
            }
            cameraRunning = false;
            cameraPaused = false;
            html5Qr = null;
            viewportEl.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraError)}</div>`;
            if (manualDetails && currentView === 'camera') manualDetails.open = true;
        }
    }

    function pauseCamera() {
        if (html5Qr && cameraRunning && !cameraPaused) {
            try {
                html5Qr.pause(true);
                cameraPaused = true;
            } catch (_) {}
        }
    }

    function resumeCamera() {
        if (!scannerPanel || scannerPanel.hidden) return;
        resumeCooldownUntil = Date.now() + 650;
        lastScannedCode = '';
        if (html5Qr && cameraRunning) {
            if (cameraPaused) {
                try {
                    html5Qr.resume();
                } catch (_) {}
                cameraPaused = false;
            }
        } else if (!cameraStarting) {
            startCamera();
        }
    }

    async function stopCamera() {
        const activeQr = html5Qr;
        const wasRunning = cameraRunning;
        const wasPaused = cameraPaused;
        cameraRunning = false;
        cameraPaused = false;
        cameraStarting = false;
        html5Qr = null;
        if (activeQr && wasRunning) {
            // html5-qrcode requires SCANNING state to transition cleanly on stop()
            if (wasPaused) {
                try { activeQr.resume(); } catch (_) {}
            }
            try {
                await activeQr.stop();
                await activeQr.clear();
            } catch (_) {}
        }
        // Defensive fallback: ensure any lingering MediaStreamTracks are released
        viewportEl?.querySelectorAll('video').forEach(video => {
            const stream = video.srcObject;
            if (stream && typeof stream.getTracks === 'function') {
                stream.getTracks().forEach(track => {
                    try { track.stop(); } catch (_) {}
                });
            }
            video.srcObject = null;
        });
    }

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
        if (quickAddForm) quickAddForm.hidden = (view !== 'quick_add');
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
        pendingDlcProvision = null;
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
            if (quickAddForm) quickAddForm.hidden = true;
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
        if (!scannerPanel || scannerPanel.hidden) return;

        // If user clicked "Done" while a DLC or extra batch quantity was entered on the last scanned item, save it first
        if (!fromPopState && currentView === 'dlc' && pendingDlcProvision && pendingDlcProvision.id && !dlcSubmitting) {
            const pendingExpiry = dlcDateInput ? (dlcDateInput.value.trim() || null) : null;
            if (pendingExpiry || dlcBatchQty > 1) {
                try {
                    const data = await postJson('api/boat/provisions/complete_scan', {
                        provision_id: pendingDlcProvision.id,
                        expiry_date: pendingExpiry,
                        batch_quantity: dlcBatchQty,
                    });
                    if (data.ok) {
                        syncBoatState(data);
                    }
                } catch (_) {}
            }
        }

        scannerSessionId++;
        if (lastCodeResetTimer) {
            clearTimeout(lastCodeResetTimer);
            lastCodeResetTimer = null;
        }
        lastScannedCode = '';
        pendingDlcProvision = null;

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
        if (e.key === 'Escape' && scannerPanel && !scannerPanel.hidden) {
            if (currentView !== 'camera' && cameraRunning) {
                pendingDlcProvision = null;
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
        input.value = computeOffsetDateString(days, months);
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

    function updateDlcMetaDisplay() {
        const metaEl = document.getElementById('dlcProductMeta');
        if (!metaEl || !pendingDlcProvision) return;
        const parts = [categoryLabels[pendingDlcProvision.category] || pendingDlcProvision.category];
        if (pendingDlcProvision.brand) parts.push(pendingDlcProvision.brand);
        if (pendingDlcProvision.unit) parts.push(pendingDlcProvision.unit);
        const projectedTotal = Math.max(1, Number(pendingDlcProvision._initial_product_total || 1)) + Math.max(0, dlcBatchQty - 1);
        parts.push(`×${projectedTotal}`);
        metaEl.textContent = parts.filter(Boolean).join(' • ');
    }

    function openDlcPromptForScannedItem(provision, productTotal) {
        pendingDlcProvision = Object.assign({}, provision, { _initial_product_total: productTotal });
        dlcBatchQty = 1;
        if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = '1';
        if (dlcDateInput) dlcDateInput.value = '';
        clearPresetHighlights(dlcPanel?.querySelector('.scanner-date-presets'));

        const iconEl = document.getElementById('dlcProductIcon');
        const nameEl = document.getElementById('dlcProductName');

        if (iconEl) iconEl.textContent = provision.category_icon || categoryIcons[provision.category] || '🥫';
        if (nameEl) nameEl.textContent = provision.name || '';
        updateDlcMetaDisplay();

        hideScannerFeedback();
        setOverlayView('dlc');
    }

    document.getElementById('btnDlcQtyMinus')?.addEventListener('click', function () {
        if (dlcBatchQty > 1) {
            dlcBatchQty--;
            if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = String(dlcBatchQty);
            updateDlcMetaDisplay();
        }
    });

    document.getElementById('btnDlcQtyPlus')?.addEventListener('click', function () {
        if (dlcBatchQty < 200) {
            dlcBatchQty++;
            if (dlcBatchQtyEl) dlcBatchQtyEl.textContent = String(dlcBatchQty);
            updateDlcMetaDisplay();
        }
    });

    async function finalizeDlcStep(includeDate) {
        if (dlcSubmitting) return;
        if (!pendingDlcProvision || !pendingDlcProvision.id) {
            setOverlayView('camera');
            return;
        }

        const targetProv = pendingDlcProvision;
        const expiryVal = includeDate && dlcDateInput ? (dlcDateInput.value.trim() || null) : null;
        const batchQty = Math.max(1, dlcBatchQty);

        // Fast path: 1 unit already created on scan and no DLC given -> 0 network request, instant resume!
        if (!expiryVal && batchQty === 1) {
            const totalStock = targetProv._initial_product_total ?? targetProv.quantity ?? 1;
            pendingDlcProvision = null;
            setOverlayView('camera');
            showScannerFeedback(formatAddedMessage(targetProv.name, 1, totalStock), 'success');
            return;
        }

        dlcSubmitting = true;
        const btnSave = document.getElementById('btnDlcSave');
        const btnSkip = document.getElementById('btnDlcSkip');
        if (btnSave) btnSave.disabled = true;
        if (btnSkip) btnSkip.disabled = true;

        try {
            const data = await postJson('api/boat/provisions/complete_scan', {
                provision_id: targetProv.id,
                expiry_date: expiryVal,
                batch_quantity: batchQty,
            });
            if (!data.ok) {
                showScannerFeedback(data.error || i18n.networkError || 'Error', 'error');
                return;
            }
            syncBoatState(data);
            const totalStock = data.product_total ?? (targetProv._initial_product_total ?? 1) + (batchQty - 1);
            pendingDlcProvision = null;
            setOverlayView('camera');
            showScannerFeedback(formatAddedMessage(targetProv.name, batchQty, totalStock), 'success');
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            dlcSubmitting = false;
            if (btnSave) btnSave.disabled = false;
            if (btnSkip) btnSkip.disabled = false;
        }
    }

    dlcForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        finalizeDlcStep(true);
    });

    document.getElementById('btnDlcSkip')?.addEventListener('click', function () {
        finalizeDlcStep(false);
    });

    document.getElementById('btnDlcUndoAdd')?.addEventListener('click', async function (e) {
        const undoBtn = e.currentTarget;
        if (!pendingDlcProvision || !pendingDlcProvision.id) {
            setOverlayView('camera');
            return;
        }
        const undoId = pendingDlcProvision.id;
        undoBtn.disabled = true;
        try {
            const data = await postJson('api/boat/provisions/adjust', {
                provision_id: undoId,
                delta: -1,
            });
            if (!data.ok) {
                showScannerFeedback(data.error || i18n.networkError || 'Error', 'error');
                return;
            }
            pendingDlcProvision = null;
            syncBoatState(data);
            hideScannerFeedback();
            setOverlayView('camera');
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            undoBtn.disabled = false;
        }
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

            if (data.status === 'incremented' && data.provision) {
                accepted = true;
                playBeep(true);
                syncBoatState(data);
                const qtyDisplay = data.product_total ?? data.provision.quantity;
                openDlcPromptForScannedItem(data.provision, qtyDisplay);
            } else if (data.status === 'removed') {
                accepted = true;
                playBeep(true);
                syncBoatState(data);
                const qtyDisplay = data.product_total ?? (data.provision ? data.provision.quantity : 0);
                const nameDisplay = data.provision?.name || data.snapshot?.name || code;
                showScannerFeedback(
                    (i18n.scanRemoved || '')
                        .replace('{name}', nameDisplay)
                        .replace('{qty}', String(qtyDisplay)),
                    'info'
                );
                if (data.provision) {
                    showRepeatAction(data.provision, 'remove');
                } else {
                    showRepeatAction(null, null);
                }
            } else if (data.status === 'removed_deleted') {
                accepted = true;
                playBeep(true);
                const snap = data.snapshot;
                syncBoatState(data);
                const msg = (i18n.removedFinished || '').replace('{name}', snap?.name || code);
                showScannerFeedback(msg, 'info');
                showRepeatAction(null, null);
                showToast(msg, snap);
            } else if (data.status === 'new_product') {
                accepted = true;
                playBeep(true);
                const lookup = data.lookup || {};
                document.getElementById('quickAddBarcode').value = data.barcode || code;
                document.getElementById('quickAddBarcodeLabel').textContent = data.barcode || code;
                document.getElementById('quickAddName').value = lookup.name || '';
                document.getElementById('quickAddBrand').value = lookup.brand || '';
                document.getElementById('quickAddUnit').value = lookup.unit || '';
                document.getElementById('quickAddCategory').value = lookup.category || 'other';
                document.getElementById('quickAddQuantity').value = '1';
                document.getElementById('quickAddExpiry').value = '';
                clearPresetHighlights(quickAddForm?.querySelector('.scanner-date-presets'));

                setOverlayView('quick_add');
                showScannerFeedback(lookup.found ? i18n.offFound : i18n.offNotFound, lookup.found ? 'success' : 'warn');
                showRepeatAction(null, null);
                setTimeout(() => {
                    if (lookup.found && lookup.name) {
                        document.getElementById('quickAddExpiry')?.focus();
                    } else {
                        document.getElementById('quickAddName')?.focus();
                    }
                }, 50);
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
    // New Barcoded Product Form (Quick Add)
    // =========================================================================
    document.getElementById('btnCancelQuickAdd')?.addEventListener('click', function () {
        hideScannerFeedback();
        setOverlayView('camera');
    });

    quickAddForm?.addEventListener('submit', async function (e) {
        e.preventDefault();
        if (quickAddSubmitting) return;
        const qtyVal = Math.max(1, parseInt(document.getElementById('quickAddQuantity').value, 10) || 1);
        const payload = {
            boat_id: boatId,
            barcode: document.getElementById('quickAddBarcode').value,
            name: document.getElementById('quickAddName').value,
            brand: document.getElementById('quickAddBrand').value,
            category: document.getElementById('quickAddCategory').value,
            quantity: qtyVal,
            unit: document.getElementById('quickAddUnit').value,
            expiry_date: document.getElementById('quickAddExpiry').value,
        };

        quickAddSubmitting = true;
        const btnSubmit = document.getElementById('btnSubmitQuickAdd');
        const btnCancel = document.getElementById('btnCancelQuickAdd');
        if (btnSubmit) btnSubmit.disabled = true;
        if (btnCancel) btnCancel.disabled = true;

        try {
            const data = await postJson('api/boat/provisions/create', payload);
            if (data.ok && data.provision) {
                playBeep(true);
                syncBoatState(data);
                const totalStock = data.product_total ?? qtyVal;
                const addedCount = data.added_count ?? qtyVal;
                setOverlayView('camera');
                showScannerFeedback(formatAddedMessage(data.provision.name, addedCount, totalStock), 'success');
            } else {
                showScannerFeedback(data.error || i18n.networkError, 'error');
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            quickAddSubmitting = false;
            if (btnSubmit) btnSubmit.disabled = false;
            if (btnCancel) btnCancel.disabled = false;
        }
    });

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
                    <button type="button" class="scanner-remove-btn" data-remove-id="${p.id}">&minus;1</button>
                </div>
            `;
        }).join('');
    }

    noBarcodeRemoveFilter?.addEventListener('input', renderNoBarcodeRemoveList);

    noBarcodeRemoveList?.addEventListener('click', async function (e) {
        const btn = e.target.closest('button[data-remove-id]');
        if (!btn) return;
        const id = parseInt(btn.getAttribute('data-remove-id'), 10);
        if (!id) return;

        btn.disabled = true;
        try {
            const data = await postJson('api/boat/provisions/adjust', {
                provision_id: id,
                delta: -1,
            });
            if (!data.ok) {
                showScannerFeedback(data.error || i18n.networkError || 'Error', 'error');
                return;
            }
            playBeep(true);
            syncBoatState(data);
            if (data.deleted) {
                const msg = (i18n.removedFinished || '').replace('{name}', data.snapshot?.name || '');
                showScannerFeedback(msg, 'info');
                showToast(msg, data.snapshot);
            } else if (data.provision) {
                const qtyDisplay = data.product_total ?? data.provision.quantity;
                showScannerFeedback(
                    (i18n.scanRemoved || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(qtyDisplay)),
                    'info'
                );
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        } finally {
            btn.disabled = false;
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
