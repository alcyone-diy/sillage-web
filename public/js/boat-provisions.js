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
    const btnScanNext = document.getElementById('btnScanNext');
    const btnScanRepeat = document.getElementById('btnScanRepeat');
    const modeHintEl = document.getElementById('scannerModeHint');
    const viewportEl = document.getElementById('scannerViewport');
    const manualDetails = document.getElementById('scannerManualDetails');
    const manualForm = document.getElementById('manualBarcodeForm');
    const manualInput = document.getElementById('manualBarcodeInput');
    const manualSubmitBtn = document.getElementById('manualBarcodeSubmit');

    const categoryLabels = config.categoryLabels || {};
    const i18n = config.i18n || {};

    let scanMode = 'add';
    let html5Qr = null;
    let cameraRunning = false;
    let cameraPaused = false;
    let scanPaused = false;
    let scanLocked = false;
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

    function showPausedActions(provision, mode) {
        if (!pausedActionsEl) return;
        pausedActionsEl.hidden = false;
        if (btnScanRepeat && provision && provision.id && (mode === 'add' || mode === 'remove')) {
            lastScannedProvision = provision;
            lastScannedMode = mode;
            btnScanRepeat.textContent = mode === 'remove'
                ? (i18n.scanRemoveAnother || '−1')
                : (i18n.scanAddAnother || '+1');
            btnScanRepeat.hidden = false;
        } else if (btnScanRepeat) {
            lastScannedProvision = null;
            lastScannedMode = null;
            btnScanRepeat.hidden = true;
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

    function buildProvisionCardHtml(p) {
        const metaParts = [escapeHtml(categoryLabels[p.category] || p.category)];
        if (p.brand) metaParts.push(escapeHtml(p.brand));
        if (p.unit) metaParts.push(escapeHtml(p.unit));

        let expiryHtml = '';
        if (p.expiry_alert === 'expired') {
            expiryHtml = `<span class="badge badge-eq-danger">⚠️ ${escapeHtml(i18n.expired)} (${escapeHtml(p.expiry_date)})</span>`;
        } else if (p.expiry_alert === 'soon') {
            expiryHtml = `<span class="badge badge-eq-warn">⏳ ${escapeHtml(i18n.soon)} (${escapeHtml(p.expiry_date)})</span>`;
        } else if (p.expiry_date) {
            expiryHtml = `<span class="equipment-meta-item">📆 ${escapeHtml(p.expiry_date)}</span>`;
        }

        const barcodeHtml = p.barcode
            ? `<span class="equipment-meta-item boat-spec-mono">║▌ ${escapeHtml(p.barcode)}</span>`
            : '';

        const notesHtml = p.notes
            ? `<p class="equipment-notes text-sm text-muted">${escapeHtml(p.notes).replace(/\n/g, '<br>')}</p>`
            : '';

        return `
            <article class="glass-card provision-card"
                     data-provision-id="${p.id}"
                     data-category="${escapeHtml(p.category)}"
                     data-barcode="${escapeHtml(p.barcode || '')}">
                <div class="provision-card-top">
                    <div class="equipment-card-title-group">
                        <span class="equipment-cat-icon" aria-hidden="true">${p.category_icon || '📦'}</span>
                        <div>
                            <h3 class="equipment-card-title">${escapeHtml(p.name)}</h3>
                            <div class="text-muted text-sm">${metaParts.join(' &bull; ')}</div>
                        </div>
                    </div>
                    <div class="provision-stepper">
                        <button type="button" class="stepper-btn stepper-minus" data-action="adjust" data-delta="-1" title="-1">&minus;</button>
                        <span class="stepper-value">${p.quantity}</span>
                        <button type="button" class="stepper-btn stepper-plus" data-action="adjust" data-delta="1" title="+1">+</button>
                    </div>
                </div>
                <div class="provision-card-bottom">
                    <div class="equipment-badges">${expiryHtml}${barcodeHtml}</div>
                    <a href="?route=boat_provision_edit&id=${p.id}" class="btn btn-outline btn-xs">${escapeHtml(i18n.edit)}</a>
                </div>
                ${notesHtml}
            </article>
        `;
    }

    function upsertProvisionCard(p) {
        if (!grid || !p) return;
        const existing = grid.querySelector(`.provision-card[data-provision-id="${p.id}"]`);
        if (existing) {
            const valEl = existing.querySelector('.stepper-value');
            if (valEl) valEl.textContent = String(p.quantity);
        } else {
            grid.insertAdjacentHTML('afterbegin', buildProvisionCardHtml(p));
        }
    }

    function removeProvisionCard(id) {
        if (!grid) return;
        const existing = grid.querySelector(`.provision-card[data-provision-id="${id}"]`);
        if (existing) existing.remove();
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
            const cat = btn.getAttribute('data-category');
            filterBar.querySelectorAll('button[data-category]').forEach(b => b.classList.toggle('active', b === btn));
            grid.querySelectorAll('.provision-card').forEach(card => {
                card.style.display = (cat === 'all' || card.getAttribute('data-category') === cat) ? '' : 'none';
            });
        });
    }

    // Inline +/- stepper clicks
    if (grid) {
        grid.addEventListener('click', async function (e) {
            const btn = e.target.closest('button[data-action="adjust"]');
            if (!btn) return;
            const card = btn.closest('.provision-card');
            if (!card) return;
            const id = parseInt(card.getAttribute('data-provision-id'), 10);
            const delta = parseInt(btn.getAttribute('data-delta'), 10);

            btn.disabled = true;
            try {
                const data = await postJson('api/boat/provisions/adjust', { provision_id: id, delta });
                if (!data.ok) return;
                if (data.deleted) {
                    removeProvisionCard(id);
                    const label = data.snapshot?.name || '';
                    showToast((i18n.removedFinished || '').replace('{name}', label), data.snapshot);
                } else if (data.provision) {
                    upsertProvisionCard(data.provision);
                }
                updateSummary(data.summary);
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
            lastDeletedSnapshot = null;
            toast.hidden = true;
            try {
                const data = await postJson('api/boat/provisions/restore', {
                    boat_id: boatId,
                    name: snap.name,
                    brand: snap.brand,
                    barcode: snap.barcode,
                    category: snap.category,
                    quantity: 1,
                    unit: snap.unit,
                    expiry_date: snap.expiry_date,
                    notes: snap.notes,
                });
                if (data.ok && data.provision) {
                    upsertProvisionCard(data.provision);
                    updateSummary(data.summary);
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
            cameraPaused = false;
            scanPaused = false;
        } catch (_) {
            cameraRunning = false;
            cameraPaused = false;
            viewport.innerHTML = `<div class="scanner-placeholder text-muted text-sm">${escapeHtml(i18n.cameraError)}</div>`;
            if (manualDetails) manualDetails.open = true;
        }
    }

    function pauseCamera() {
        scanPaused = true;
        if (html5Qr && cameraRunning && !cameraPaused) {
            try {
                html5Qr.pause(true);
                cameraPaused = true;
            } catch (_) {}
        }
    }

    function resumeCamera() {
        scanPaused = false;
        hideScannerFeedback();
        if (html5Qr && cameraRunning && cameraPaused) {
            try {
                html5Qr.resume();
                cameraPaused = false;
                return;
            } catch (_) {}
        }
        if (!cameraRunning) {
            startCamera();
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
        cameraPaused = false;
        scanPaused = false;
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
            syncScanModeUI();
            if (scanPaused) {
                resumeCamera();
            } else {
                hideScannerFeedback();
            }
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

    btnScanNext?.addEventListener('click', function () {
        resumeCamera();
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
            updateSummary(data.summary);
            if (data.deleted) {
                removeProvisionCard(lastScannedProvision.id);
                const msg = (i18n.removedFinished || '').replace('{name}', data.snapshot?.name || lastScannedProvision.name);
                showScannerFeedback(msg, 'info');
                showPausedActions(null, null);
                showToast(msg, data.snapshot);
            } else if (data.provision) {
                upsertProvisionCard(data.provision);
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
        if (!fromManual && scanPaused) return;

        scanLocked = true;
        pauseCamera();

        try {
            const data = await postJson('api/boat/provisions/scan', {
                boat_id: boatId,
                barcode: code,
                mode: scanMode,
            });

            if (data.status === 'incremented' && data.provision) {
                playBeep(true);
                upsertProvisionCard(data.provision);
                updateSummary(data.summary);
                showScannerFeedback(
                    (i18n.scanAdded || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'success'
                );
                showPausedActions(data.provision, 'add');
            } else if (data.status === 'removed' && data.provision) {
                playBeep(true);
                upsertProvisionCard(data.provision);
                updateSummary(data.summary);
                showScannerFeedback(
                    (i18n.scanRemoved || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'info'
                );
                showPausedActions(data.provision, 'remove');
            } else if (data.status === 'removed_deleted') {
                playBeep(true);
                const snap = data.snapshot;
                if (snap?.id) removeProvisionCard(snap.id);
                updateSummary(data.summary);
                const msg = (i18n.removedFinished || '').replace('{name}', snap?.name || code);
                showScannerFeedback(msg, 'info');
                showPausedActions(null, null);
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
                if (pausedActionsEl) pausedActionsEl.hidden = true;
                document.getElementById('quickAddName').focus();
            } else if (data.status === 'not_in_stock') {
                playBeep(false);
                showScannerFeedback((i18n.scanNotFound || '') + ' (' + code + ')', 'warn');
                showPausedActions(null, null);
            } else {
                playBeep(false);
                showScannerFeedback(data.error || i18n.networkError, 'error');
                showPausedActions(null, null);
            }
        } catch (_) {
            playBeep(false);
            showScannerFeedback(i18n.networkError || 'Error', 'error');
            showPausedActions(null, null);
        } finally {
            scanLocked = false;
        }
    }

    document.getElementById('btnCancelQuickAdd')?.addEventListener('click', function () {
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
                upsertProvisionCard(data.provision);
                updateSummary(data.summary);
                quickAddForm.hidden = true;
                cameraPanel.hidden = false;
                showScannerFeedback(
                    (i18n.scanAdded || '')
                        .replace('{name}', data.provision.name)
                        .replace('{qty}', String(data.provision.quantity)),
                    'success'
                );
                startCamera();
            } else {
                showScannerFeedback(data.error || i18n.networkError, 'error');
            }
        } catch (_) {
            showScannerFeedback(i18n.networkError || 'Error', 'error');
        }
    });
})();
