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

    function playBeep(ok) {
        try {
            if (navigator.vibrate) navigator.vibrate(ok ? 50 : [60, 40, 60]);
            const AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            const ctx = new AudioCtx();
            const osc = ctx.createOscillator();
            const gain = ctx.createGain();
            osc.type = 'sine';
            osc.frequency.value = ok ? 880 : 320;
            gain.gain.value = 0.08;
            osc.connect(gain);
            gain.connect(ctx.destination);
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
        if (totalUnitsEl) {
            totalUnitsEl.textContent = String(units);
        }
        const tabCount = document.querySelector('.boat-tab-link[data-tab="provisions"] .boat-tab-count');
        if (tabCount) {
            tabCount.textContent = String(units);
            tabCount.hidden = units <= 0;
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
                });
            }
            const g = map.get(key);
            g.lots.push(item);
            g.total_quantity += Math.max(1, Number(item.quantity || 1));
        }
        return Array.from(map.values());
    }

    function buildGroupCardHtml(group) {
        const p = group.primary;
        const lots = group.lots;
        const isMulti = lots.length > 1;

        const metaParts = [escapeHtml(categoryLabels[p.category] || p.category)];
        if (p.brand) metaParts.push(escapeHtml(p.brand));
        if (p.unit) metaParts.push(escapeHtml(p.unit));

        let topRightHtml;
        if (!isMulti) {
            const lot = lots[0];
            topRightHtml = `
                <div class="provision-stepper" data-provision-id="${lot.id}">
                    <button type="button" class="stepper-btn stepper-minus" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1" title="-1">&minus;</button>
                    <span class="stepper-value">${lot.quantity}</span>
                    <button type="button" class="stepper-btn stepper-plus" data-action="adjust" data-provision-id="${lot.id}" data-delta="1" title="+1">+</button>
                </div>
            `;
        } else {
            topRightHtml = `<span class="provision-total-pill">&times;${group.total_quantity}</span>`;
        }

        let bodyHtml = '';
        if (!isMulti) {
            const lot = lots[0];
            let badges = '';
            if (lot.is_opened) {
                badges += `<span class="badge badge-prov-opened">📂 ${escapeHtml(i18n.opened)}</span>`;
            }
            if (lot.expiry_alert === 'expired') {
                badges += `<span class="badge badge-eq-danger">⚠️ ${escapeHtml(i18n.expired)} (${escapeHtml(lot.expiry_date)})</span>`;
            } else if (lot.expiry_alert === 'soon') {
                badges += `<span class="badge badge-eq-warn">⏳ ${escapeHtml(i18n.soon)} (${escapeHtml(lot.expiry_date)})</span>`;
            } else if (lot.expiry_date) {
                badges += `<span class="equipment-meta-item">📆 ${escapeHtml(lot.expiry_date)}</span>`;
            }
            if (lot.added_date) {
                badges += `<span class="equipment-meta-item">🗓️ ${escapeHtml(i18n.addedOn)} ${escapeHtml(lot.added_date)}</span>`;
            }
            if (lot.barcode) {
                badges += `<span class="equipment-meta-item boat-spec-mono">║▌ ${escapeHtml(lot.barcode)}</span>`;
            }

            const openAction = (lot.is_opened && Number(lot.quantity) === 1)
                ? `<button type="button" class="btn btn-outline btn-xs" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1">✓ ${escapeHtml(i18n.finishBtn)}</button>`
                : `<button type="button" class="btn btn-outline btn-xs" data-action="toggle-open" data-provision-id="${lot.id}">📂 ${escapeHtml(lot.is_opened ? i18n.unopenBtn : i18n.openBtn)}</button>`;

            const notesHtml = lot.notes
                ? `<p class="equipment-notes text-sm text-muted">${escapeHtml(lot.notes).replace(/\n/g, '<br>')}</p>`
                : '';

            bodyHtml = `
                <div class="provision-card-bottom">
                    <div class="equipment-badges">${badges}</div>
                    <div class="provision-card-actions">
                        ${openAction}
                        <a href="?route=boat_provision_edit&id=${lot.id}" class="btn btn-outline btn-xs">${escapeHtml(i18n.edit)}</a>
                    </div>
                </div>
                ${notesHtml}
            `;
        } else {
            const rowsHtml = lots.map(lot => {
                const statusBadge = lot.is_opened
                    ? `<span class="badge badge-prov-opened">📂 ${escapeHtml(i18n.opened)}${lot.quantity > 1 ? ' ×' + lot.quantity : ''}</span>`
                    : `<span class="provision-lot-qty">&times;${lot.quantity}</span>`;

                let expHtml = '';
                if (lot.expiry_alert === 'expired') {
                    expHtml = `<span class="badge badge-eq-danger">⚠️ ${escapeHtml(lot.expiry_date)}</span>`;
                } else if (lot.expiry_alert === 'soon') {
                    expHtml = `<span class="badge badge-eq-warn">⏳ ${escapeHtml(lot.expiry_date)}</span>`;
                } else if (lot.expiry_date) {
                    expHtml = `<span class="text-muted text-sm">📆 ${escapeHtml(lot.expiry_date)}</span>`;
                }

                const lotActions = (lot.is_opened && Number(lot.quantity) === 1)
                    ? `<button type="button" class="btn btn-outline btn-xs" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1">✓ ${escapeHtml(i18n.finishBtn)}</button>`
                    : `
                        <button type="button" class="btn btn-outline btn-xs" data-action="toggle-open" data-provision-id="${lot.id}">📂 ${escapeHtml(lot.is_opened ? i18n.unopenBtn : i18n.openBtn)}</button>
                        <button type="button" class="lot-mini-btn" data-action="adjust" data-provision-id="${lot.id}" data-delta="-1" title="-1">&minus;</button>
                        <button type="button" class="lot-mini-btn" data-action="adjust" data-provision-id="${lot.id}" data-delta="1" title="+1">+</button>
                    `;

                return `
                    <div class="provision-lot-row" data-provision-id="${lot.id}">
                        <div class="provision-lot-info">
                            ${statusBadge}
                            <span class="text-muted text-sm">🗓️ ${escapeHtml(lot.added_date || '')}</span>
                            ${expHtml}
                        </div>
                        <div class="provision-lot-actions">
                            ${lotActions}
                            <a href="?route=boat_provision_edit&id=${lot.id}" class="btn btn-outline btn-xs" title="${escapeHtml(i18n.edit)}">✎</a>
                        </div>
                    </div>
                `;
            }).join('');

            bodyHtml = `<div class="provision-lots">${rowsHtml}</div>`;
        }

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
                    ${topRightHtml}
                </div>
                ${bodyHtml}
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

    // Card actions: +/- adjust & toggle-open
    if (grid) {
        grid.addEventListener('click', async function (e) {
            const btn = e.target.closest('button[data-action]');
            if (!btn) return;
            const action = btn.getAttribute('data-action');
            const id = parseInt(btn.getAttribute('data-provision-id'), 10);
            if (!id) return;

            btn.disabled = true;
            try {
                if (action === 'adjust') {
                    const delta = parseInt(btn.getAttribute('data-delta'), 10);
                    const data = await postJson('api/boat/provisions/adjust', { provision_id: id, delta });
                    if (!data.ok) return;
                    syncBoatState(data);
                    if (data.deleted) {
                        const label = data.snapshot?.name || '';
                        showToast((i18n.removedFinished || '').replace('{name}', label), data.snapshot);
                    }
                } else if (action === 'toggle-open') {
                    const data = await postJson('api/boat/provisions/toggle_open', { provision_id: id });
                    if (!data.ok) return;
                    syncBoatState(data);
                }
            } catch (_) {
                showToast(i18n.networkError || 'Error');
            } finally {
                btn.disabled = false;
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

    async function startCamera() {
        const viewport = document.getElementById('scannerViewport');
        if (!viewport) return;
        viewport.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraStarting)}</div>`;
        try {
            await loadScannerLibrary();
            viewport.innerHTML = '';
            html5Qr = new window.Html5Qrcode('scannerViewport');
            const formats = window.Html5QrcodeSupportedFormats ? [
                window.Html5QrcodeSupportedFormats.EAN_13,
                window.Html5QrcodeSupportedFormats.EAN_8,
                window.Html5QrcodeSupportedFormats.UPC_A,
                window.Html5QrcodeSupportedFormats.UPC_E,
                window.Html5QrcodeSupportedFormats.CODE_128,
            ] : undefined;

            await html5Qr.start(
                { facingMode: 'environment' },
                {
                    fps: 10,
                    qrbox: { width: 260, height: 120 },
                    formatsToSupport: formats,
                },
                (decodedText) => handleBarcodeDetected(decodedText),
                () => {}
            );
            cameraRunning = true;
        } catch (_) {
            cameraRunning = false;
            viewport.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraError)}</div>`;
            if (manualDetails) manualDetails.open = true;
        }
    }

    async function stopCamera() {
        if (html5Qr && cameraRunning) {
            try {
                await html5Qr.stop();
                await html5Qr.clear();
            } catch (_) {}
        }
        cameraRunning = false;
        html5Qr = null;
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
        lastScannedCode = '';
        await stopCamera();
        if (scannerPanel) scannerPanel.hidden = true;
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
            if (!data.ok) return;
            syncBoatState(data);
            if (data.deleted) {
                const msg = (i18n.removedFinished || '').replace('{name}', data.snapshot?.name || lastScannedProvision.name);
                showScannerFeedback(msg, 'info');
                showRepeatAction(null, null);
                showToast(msg, data.snapshot);
            } else if (data.provision) {
                lastScannedProvision = data.provision;
                const tpl = delta > 0 ? i18n.scanAdded : i18n.scanRemoved;
                showScannerFeedback(
                    (tpl || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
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
                showScannerFeedback(
                    (i18n.scanAdded || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'success'
                );
                showRepeatAction(data.provision, 'add');
            } else if (data.status === 'removed' && data.provision) {
                playBeep(true);
                syncBoatState(data);
                showScannerFeedback(
                    (i18n.scanRemoved || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'info'
                );
                showRepeatAction(data.provision, 'remove');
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
