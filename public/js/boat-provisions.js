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
    const totalUnitsEl = document.getElementById('provisionsTotalUnits');
    const toast = document.getElementById('provisionToast');
    const toastText = document.getElementById('provisionToastText');
    const toastUndoBtn = document.getElementById('provisionToastUndo');
    const toastCloseBtn = document.getElementById('provisionToastClose');

    const scannerPanel = document.getElementById('scannerPanel');
    const cameraPanel = document.getElementById('scannerCameraPanel');
    const quickAddForm = document.getElementById('scannerQuickAddForm');
    const feedbackEl = document.getElementById('scannerFeedback');
    const pausedActionsEl = document.getElementById('scannerPausedActions');
    const btnScanRepeat = document.getElementById('btnScanRepeat');
    const modeHintEl = document.getElementById('scannerModeHint');
    const viewportEl = document.getElementById('scannerViewport');
    const manualDetails = document.getElementById('scannerManualDetails');
    const manualForm = document.getElementById('manualBarcodeForm');
    const manualInput = document.getElementById('manualBarcodeInput');
    const manualSubmitBtn = document.getElementById('manualBarcodeSubmit');

    const categoryLabels = config.categoryLabels || {};
    const i18n = config.i18n || {};

    let activeCategory = 'all';
    const expandedGroups = new Set();
    let scanMode = 'add';
    let html5Qr = null;
    let cameraRunning = false;
    let scanLocked = false;
    let lastScannedCode = '';
    let lastScannedProvision = null;
    let lastScannedMode = null;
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
        toast.hidden = true;
        lastDeletedSnapshot = null;
    }

    function showToast(message, undoSnapshot = null) {
        if (toastTimer) clearTimeout(toastTimer);
        toastText.textContent = message;
        lastDeletedSnapshot = undoSnapshot;
        toastUndoBtn.hidden = !undoSnapshot;
        toast.hidden = false;
        toastTimer = setTimeout(hideToast, undoSnapshot ? 5000 : 3500);
    }

    if (toastCloseBtn) {
        toastCloseBtn.addEventListener('click', hideToast);
    }

    function showScannerFeedback(message, type) {
        feedbackEl.textContent = message;
        feedbackEl.className = 'scanner-feedback scanner-feedback-' + type;
        feedbackEl.hidden = false;
    }

    function hideScannerFeedback() {
        feedbackEl.hidden = true;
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
                        <span class="equipment-cat-icon" aria-hidden="true">${p.category_icon || '📦'}</span>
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
        applyCategoryFilter();
    }

    function syncBoatState(data) {
        if (Array.isArray(data.items)) {
            renderProvisionGroups(data.items);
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

    // Category filter
    const filterBar = document.getElementById('provisionsCategoryFilter');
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
    if (toastUndoBtn) {
        toastUndoBtn.addEventListener('click', async function () {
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
    }

    // Lazy-load html5-qrcode library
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
        const viewport = document.getElementById('scannerViewport');
        if (!viewport) return;
        viewport.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraStarting)}</div>`;
        let qr = null;
        try {
            await loadScannerLibrary();
            if (sessionId !== scannerSessionId || !scannerPanel || scannerPanel.hidden) {
                return;
            }
            viewport.innerHTML = '';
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
                    qrbox: { width: 260, height: 120 },
                    formatsToSupport: formats,
                },
                (decodedText) => handleBarcodeDetected(decodedText),
                () => {}
            );
            if (sessionId !== scannerSessionId || !scannerPanel || scannerPanel.hidden) {
                try {
                    await qr.stop();
                    await qr.clear();
                } catch (_) {}
                return;
            }
            html5Qr = qr;
            cameraRunning = true;
        } catch (_) {
            if (qr) {
                try { await qr.clear(); } catch (_) {}
            }
            if (sessionId !== scannerSessionId) {
                return;
            }
            cameraRunning = false;
            html5Qr = null;
            viewport.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraError)}</div>`;
            if (manualDetails) manualDetails.open = true;
        }
    }

    async function stopCamera() {
        const activeQr = html5Qr;
        const wasRunning = cameraRunning;
        cameraRunning = false;
        html5Qr = null;
        if (activeQr && wasRunning) {
            try {
                await activeQr.stop();
                await activeQr.clear();
            } catch (_) {}
        }
    }

    function syncScanModeUI() {
        const isRemove = scanMode === 'remove';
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
    }

    function openScanner() {
        if (!scannerPanel) return;
        if (!scannerPanel.hidden) {
            closeScanner();
            return;
        }
        lastScannedCode = '';
        hideScannerFeedback();
        syncScanModeUI();
        if (manualDetails) manualDetails.open = false;
        quickAddForm.hidden = true;
        cameraPanel.hidden = false;
        scannerPanel.hidden = false;
        scannerPanel.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
        startCamera();
    }

    async function closeScanner() {
        scannerSessionId++;
        lastScannedCode = '';
        if (scannerPanel) scannerPanel.hidden = true;
        await stopCamera();
    }

    document.getElementById('btnOpenScanner')?.addEventListener('click', openScanner);
    document.querySelectorAll('.js-open-scanner').forEach(btn => btn.addEventListener('click', openScanner));
    document.getElementById('btnCloseScanner')?.addEventListener('click', closeScanner);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && scannerPanel && !scannerPanel.hidden) closeScanner();
    });

    // Mode toggle (+ Add / - Remove)
    scannerPanel?.querySelectorAll('.scanner-mode-btn').forEach(btn => {
        btn.addEventListener('click', function () {
            scanMode = btn.getAttribute('data-mode') === 'remove' ? 'remove' : 'add';
            scannerPanel.querySelectorAll('.scanner-mode-btn').forEach(b => b.classList.toggle('active', b === btn));
            lastScannedCode = '';
            syncScanModeUI();
            hideScannerFeedback();
        });
    });

    // Manual barcode submit
    manualForm?.addEventListener('submit', function (e) {
        e.preventDefault();
        const code = manualInput.value.trim();
        if (!code) return;
        manualInput.value = '';
        handleBarcodeDetected(code, true);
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

    async function handleBarcodeDetected(rawCode, fromManual = false) {
        const code = String(rawCode || '').trim();
        if (!code || scanLocked) return;
        if (!fromManual && code === lastScannedCode) return;

        lastScannedCode = code;
        scanLocked = true;

        try {
            const data = await postJson('api/boat/provisions/scan', {
                boat_id: boatId,
                barcode: code,
                mode: scanMode,
            });

            if (data.status === 'incremented' && data.provision) {
                playBeep(true);
                syncBoatState(data);
                const qtyDisplay = data.product_total ?? data.provision.quantity;
                showScannerFeedback(
                    (i18n.scanAdded || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(qtyDisplay)),
                    'success'
                );
                showRepeatAction(data.provision, 'add');
            } else if (data.status === 'removed') {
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
                playBeep(true);
                const snap = data.snapshot;
                syncBoatState(data);
                const msg = (i18n.removedFinished || '').replace('{name}', snap?.name || code);
                showScannerFeedback(msg, 'info');
                showRepeatAction(null, null);
                showToast(msg, snap);
            } else if (data.status === 'new_product') {
                playBeep(true);
                await stopCamera();
                cameraPanel.hidden = true;
                quickAddForm.hidden = false;

                const lookup = data.lookup || {};
                document.getElementById('quickAddBarcode').value = data.barcode || code;
                document.getElementById('quickAddBarcodeLabel').textContent = data.barcode || code;
                document.getElementById('quickAddName').value = lookup.name || '';
                document.getElementById('quickAddBrand').value = lookup.brand || '';
                document.getElementById('quickAddUnit').value = lookup.unit || '';
                document.getElementById('quickAddCategory').value = lookup.category || 'other';
                document.getElementById('quickAddQuantity').value = '1';
                document.getElementById('quickAddExpiry').value = '';

                showScannerFeedback(lookup.found ? i18n.offFound : i18n.offNotFound, lookup.found ? 'success' : 'warn');
                showRepeatAction(null, null);
                document.getElementById('quickAddName').focus();
            } else if (data.status === 'not_in_stock') {
                playBeep(false);
                showScannerFeedback((i18n.scanNotFound || '') + ' (' + code + ')', 'warn');
                showRepeatAction(null, null);
            } else {
                playBeep(false);
                showScannerFeedback(data.error || i18n.networkError, 'error');
                showRepeatAction(null, null);
            }
        } catch (_) {
            playBeep(false);
            showScannerFeedback(i18n.networkError || 'Error', 'error');
            showRepeatAction(null, null);
        } finally {
            scanLocked = false;
        }
    }

    document.getElementById('btnCancelQuickAdd')?.addEventListener('click', function () {
        lastScannedCode = '';
        quickAddForm.hidden = true;
        cameraPanel.hidden = false;
        hideScannerFeedback();
        startCamera();
    });

    quickAddForm?.addEventListener('submit', async function (e) {
        e.preventDefault();
        const payload = {
            boat_id: boatId,
            barcode: document.getElementById('quickAddBarcode').value,
            name: document.getElementById('quickAddName').value,
            brand: document.getElementById('quickAddBrand').value,
            category: document.getElementById('quickAddCategory').value,
            quantity: parseInt(document.getElementById('quickAddQuantity').value, 10) || 1,
            unit: document.getElementById('quickAddUnit').value,
            expiry_date: document.getElementById('quickAddExpiry').value,
        };

        try {
            const data = await postJson('api/boat/provisions/create', payload);
            if (data.ok && data.provision) {
                lastScannedCode = payload.barcode || lastScannedCode;
                syncBoatState(data);
                quickAddForm.hidden = true;
                cameraPanel.hidden = false;
                showScannerFeedback(
                    (i18n.scanAdded || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'success'
                );
                showRepeatAction(data.provision, 'add');
                startCamera();
            } else {
                showScannerFeedback(data.error || i18n.networkError, 'error');
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        }
    });
})();
