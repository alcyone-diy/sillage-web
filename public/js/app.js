// --- Custom Modals Logic ---
function customPrompt(message, defaultValue = '') {
    return new Promise((resolve) => {
        const modal = document.getElementById('custom-prompt-modal');
        if (!modal) return resolve(prompt(message, defaultValue)); // fallback

        const msgEl = document.getElementById('custom-prompt-message');
        const inputEl = document.getElementById('custom-prompt-input');
        const btnOk = document.getElementById('custom-prompt-ok');
        const btnCancel = document.getElementById('custom-prompt-cancel');

        msgEl.textContent = message;
        inputEl.value = defaultValue;
        modal.style.display = 'flex';
        inputEl.focus();

        const handleKey = (e) => {
            if (e.key === 'Enter') {
                e.preventDefault();
                btnOk.click();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                btnCancel.click();
            }
        };
        window.addEventListener('keydown', handleKey);

        const cleanup = () => {
            modal.style.display = 'none';
            btnOk.onclick = null;
            btnCancel.onclick = null;
            window.removeEventListener('keydown', handleKey);
        };

        btnOk.onclick = () => { resolve(inputEl.value); cleanup(); };
        btnCancel.onclick = () => { resolve(null); cleanup(); };
    });
}

function customAlert(message) {
    return new Promise((resolve) => {
        const modal = document.getElementById('custom-alert-modal');
        if (!modal) { alert(message); return resolve(); } // fallback

        const msgEl = document.getElementById('custom-alert-message');
        const btnOk = document.getElementById('custom-alert-ok');

        msgEl.textContent = message;
        modal.style.display = 'flex';
        
        const handleKey = (e) => {
            if (e.key === 'Enter' || e.key === 'Escape') {
                e.preventDefault();
                btnOk.click();
            }
        };
        window.addEventListener('keydown', handleKey);

        const cleanup = () => {
            modal.style.display = 'none';
            btnOk.onclick = null;
            window.removeEventListener('keydown', handleKey);
        };

        btnOk.onclick = () => { resolve(); cleanup(); };
    });
}

function customConfirm(message, options = {}) {
    const { confirmOnEnter = true } = options;
    return new Promise((resolve) => {
        const modal = document.getElementById('custom-confirm-modal');
        if (!modal) return resolve(confirm(message)); // fallback

        const msgEl = document.getElementById('custom-confirm-message');
        const btnOk = document.getElementById('custom-confirm-ok');
        const btnCancel = document.getElementById('custom-confirm-cancel');

        msgEl.textContent = message;
        modal.style.display = 'flex';
        if (!confirmOnEnter) {
            btnCancel.focus();
        }

        const handleKey = (e) => {
            if (confirmOnEnter && e.key === 'Enter') {
                e.preventDefault();
                btnOk.click();
            } else if (e.key === 'Escape') {
                e.preventDefault();
                btnCancel.click();
            }
        };
        window.addEventListener('keydown', handleKey);

        const cleanup = () => {
            modal.style.display = 'none';
            btnOk.onclick = null;
            btnCancel.onclick = null;
            window.removeEventListener('keydown', handleKey);
        };

        btnOk.onclick = () => { resolve(true); cleanup(); };
        btnCancel.onclick = () => { resolve(false); cleanup(); };
    });
}

// Generic app interactions (modals, etc.)
document.addEventListener('DOMContentLoaded', () => {
    // Add subtle animations or handle flash messages here
    const alerts = document.querySelectorAll('.alert:not(.alert-permanent)');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            alert.style.transition = 'opacity 0.5s ease';
            setTimeout(() => alert.remove(), 500);
        }, 5000); // auto-hide after 5 seconds
    });

    // File input visual feedback & list management
    const fileInputs = document.querySelectorAll('.file-input');
    
    fileInputs.forEach(input => {
        // We will store all selected files in a DataTransfer object
        let dataTransfer = new DataTransfer();
        const display = input.parentElement.querySelector('.file-text');
        // Find the sibling or parent-sibling .file-list container dynamically
        const fileListContainer = input.closest('.form-group').querySelector('.file-list');

        // Upload limits (only on inputs that declare them): PHP drops what exceeds its settings
        // without a usable error, so the selection is checked here before anything is sent
        const warning = input.closest('.form-group').querySelector('.upload-warning');

        function limitProblems() {
            const { maxFiles, maxFileBytes, maxTotalBytes, msgTooMany, msgFileTooBig, msgTotalTooBig } = input.dataset;
            if (!maxFiles) return [];

            const files = Array.from(input.files);
            const problems = [];
            if (files.length > Number(maxFiles)) {
                problems.push(msgTooMany);
            }
            const tooBig = files.filter(f => f.size > Number(maxFileBytes)).map(f => f.name);
            if (tooBig.length) {
                // Replacer function: a file name may contain "$" sequences
                problems.push(msgFileTooBig.replace('{names}', () => tooBig.join(', ')));
            }
            if (files.reduce((sum, f) => sum + f.size, 0) > Number(maxTotalBytes)) {
                problems.push(msgTotalTooBig);
            }
            return problems;
        }

        function showProblems() {
            if (!warning) return false;
            const problems = limitProblems();
            warning.textContent = problems.join(' ');
            warning.hidden = problems.length === 0;
            return problems.length > 0;
        }

        if (input.form) {
            input.form.addEventListener('submit', (e) => {
                if (showProblems()) {
                    e.preventDefault();
                    // Nothing is sent: do not let later handlers ask to confirm a publication
                    e.stopImmediatePropagation();
                    warning.scrollIntoView({ block: 'center' });
                }
            });
        }

        input.addEventListener('change', function(e) {
            // When new files are selected, append them to our DataTransfer object
            if (this.files) {
                for (let i = 0; i < this.files.length; i++) {
                    dataTransfer.items.add(this.files[i]);
                }
                
                // Update the actual input's files with our aggregated list
                this.files = dataTransfer.files;
                
                updateUI();
            }
        });

        function updateUI() {
            const lang = window.APP_LANG || {};
            showProblems();
            // Update the dropzone text
            if (display) {
                if (dataTransfer.files.length > 0) {
                    display.textContent = dataTransfer.files.length + ' ' + (lang.filesReadyToUpload || 'files ready to upload');
                } else {
                    display.textContent = lang.chooseFiles || 'Choose GPX files or drag & drop them here';
                }
            }

            // Update the file list container if it exists
            if (fileListContainer) {
                fileListContainer.innerHTML = ''; // Clear current list
                
                Array.from(dataTransfer.files).forEach((file, index) => {
                    const li = document.createElement('li');
                    li.className = 'file-list-item glass';
                    
                    const nameSpan = document.createElement('span');
                    nameSpan.className = 'file-name';
                    nameSpan.textContent = file.name;
                    
                    const removeBtn = document.createElement('button');
                    removeBtn.type = 'button';
                    removeBtn.className = 'remove-file';
                    removeBtn.innerHTML = '&times;';
                    removeBtn.title = lang.removeFile || 'Remove this file';
                    
                    removeBtn.addEventListener('click', () => {
                        // Create a new DataTransfer, add all EXCEPT the removed one
                        const newDataTransfer = new DataTransfer();
                        Array.from(dataTransfer.files).forEach((f, i) => {
                            if (i !== index) {
                                newDataTransfer.items.add(f);
                            }
                        });
                        dataTransfer = newDataTransfer;
                        input.files = dataTransfer.files; // Update the real input
                        updateUI(); // Re-render
                    });
                    
                    li.appendChild(nameSpan);
                    li.appendChild(removeBtn);
                    fileListContainer.appendChild(li);
                });
            }
        }
    });

    // Handle deletion of existing tracks via AJAX
    const deleteExistingBtns = document.querySelectorAll('.delete-existing-track');
    deleteExistingBtns.forEach(btn => {
        btn.addEventListener('click', async function(e) {
            e.preventDefault();
            const lang = window.APP_LANG || {};
            const confirmed = await customConfirm(lang.confirmDeleteTrack || 'Are you sure you want to delete this track? This action cannot be undone.');
            if (!confirmed) {
                return;
            }
            
            const stepId = this.getAttribute('data-id');
            const listItem = document.getElementById('step-' + stepId);
            
            fetch('?route=delete_track', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-Token': window.CSRF_TOKEN || ''
                },
                body: JSON.stringify({ step_id: stepId })
            })
            .then(response => response.json())
            .then(async data => {
                if (data.success) {
                    // Remove from DOM
                    if (listItem) {
                        listItem.style.opacity = '0';
                        setTimeout(() => listItem.remove(), 300);
                    }
                } else {
                    await customAlert((lang.error || 'Error:') + ' ' + (data.error || lang.deleteTrackFailed || 'Failed to delete track.'));
                }
            })
            .catch(async err => {
                await customAlert(lang.deleteTrackNetworkError || 'Network error while deleting track.');
            });
        });
    });

    // --- Accessible / Touch-friendly Navbar Dropdowns ---
    const dropdowns = Array.from(document.querySelectorAll('.dropdown'));
    function closeAllDropdowns(except = null) {
        dropdowns.forEach(dd => {
            if (dd !== except) {
                dd.classList.remove('open');
                const btn = dd.querySelector('.dropdown-btn');
                if (btn) btn.setAttribute('aria-expanded', 'false');
                if (dd.contains(document.activeElement) && typeof document.activeElement.blur === 'function') {
                    document.activeElement.blur();
                }
            }
        });
    }

    dropdowns.forEach(dd => {
        const btn = dd.querySelector('.dropdown-btn');
        if (!btn) return;
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            e.stopPropagation();
            const willOpen = !dd.classList.contains('open');
            closeAllDropdowns(dd);
            dd.classList.toggle('open', willOpen);
            btn.setAttribute('aria-expanded', willOpen ? 'true' : 'false');
            if (!willOpen) {
                btn.blur();
            }
        });
    });

    document.addEventListener('click', (e) => {
        if (!(e.target instanceof Element) || !e.target.closest('.dropdown')) {
            closeAllDropdowns();
        }
    });

    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            closeAllDropdowns();
        }
    });
});

// Forms that need a confirmation declare it with data-confirm="message" instead of an inline
// onsubmit="return confirm(...)": the Content-Security-Policy refuses inline event handlers.
// Uses the native dialog, as the former inline handlers did.
document.addEventListener('submit', (e) => {
    const form = e.target;
    if (form instanceof HTMLFormElement && form.dataset.confirm && !window.confirm(form.dataset.confirm)) {
        e.preventDefault();
    }
});
