<?php
$pageTitle = __('profile') . ' - ' . __('site_title');
ob_start();
?>

<div class="dashboard-header">
    <h2><?= __('profile') ?></h2>
</div>

<div class="trips-grid">
    <!-- Profile Info Form -->
    <div class="glass-card">
        <h3><?= __('personal_info') ?></h3>
        <form action="?route=profile" method="POST" class="auth-form mt-4">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label for="username"><?= __('username') ?></label>
                <input type="text" id="username" name="username" value="<?= htmlspecialchars($user->username) ?>" required minlength="2" maxlength="64" class="form-control glass-input">
            </div>
            
            <hr style="border: 0; border-top: 1px solid var(--border-glass); margin: 1.5rem 0;">
            
            <h4><?= __('change_password_optional') ?></h4>
            <div class="form-group">
                <label for="new_password"><?= __('new_password') ?></label>
                <input type="password" id="new_password" name="new_password" minlength="8" class="form-control glass-input">
            </div>
            
            <hr style="border: 0; border-top: 1px solid var(--border-glass); margin: 1.5rem 0;">
            
            <div class="form-group">
                <label for="current_password"><?= __('current_password_required') ?></label>
                <input type="password" id="current_password" name="current_password" required class="form-control glass-input">
            </div>

            <button type="submit" class="btn btn-primary btn-block mt-4"><?= __('save_changes') ?></button>
        </form>
    </div>

    <!-- Security Settings (Passkeys) -->
    <div class="glass-card">
        <h3><?= __('passkeys_title') ?></h3>
        <p class="text-sm text-muted"><?= __('passkeys_desc') ?></p>
        
        <?php if (!empty($passkeys)): ?>
            <div class="passkeys-list mt-4" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <?php foreach ($passkeys as $pk): ?>
                    <div class="passkey-item" style="display: flex; flex-direction: column; gap: 0.75rem; padding: 1rem; background: rgba(0,0,0,0.15); border-radius: 8px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                            <strong style="font-size: 1.1rem;"><?= htmlspecialchars($pk->name ?? 'Passkey') ?></strong>
                            <div style="display: flex; gap: 0.5rem; margin: 0;">
                                <!-- Rename Form -->
                                <form action="?route=api/passkey/rename" method="POST" class="form-rename-passkey" style="margin: 0;">
                                    <?= \App\Core\Csrf::field() ?>
                                    <input type="hidden" name="passkey_id" value="<?= htmlspecialchars($pk->id) ?>">
                                    <input type="hidden" name="name" value="">
                                    <button type="submit" class="btn btn-xs btn-glass-neutral">
                                        <?= __('rename') ?>
                                    </button>
                                </form>
                                <!-- Delete Form -->
                                <form action="?route=api/passkey/delete" method="POST" class="form-delete-passkey" style="margin: 0;">
                                    <?= \App\Core\Csrf::field() ?>
                                    <input type="hidden" name="passkey_id" value="<?= $pk->id ?>">
                                    <button type="submit" class="btn btn-xs btn-glass-error">
                                        <?= __('delete') ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="text-sm text-muted" style="display: flex; flex-direction: column; gap: 0.2rem; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 0.5rem;">
                            <div><?= __('added_on') ?> <strong><?= htmlspecialchars(substr($pk->created_at, 0, 16)) ?></strong></div>
                            <?php if (!empty($pk->last_used_at)): ?>
                                <div><?= __('last_used') ?> <strong><?= htmlspecialchars(substr($pk->last_used_at, 0, 16)) ?></strong></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <button id="btn-register-passkey" class="btn btn-secondary mt-4"><?= __('add_passkey') ?></button>
    </div>

    <!-- API Tokens -->
    <div class="glass-card">
        <h3><?= __('api_tokens_title') ?></h3>
        <p class="text-sm text-muted"><?= __('api_tokens_desc') ?></p>
        
        <?php if (isset($_SESSION['new_api_token'])): ?>
            <div class="alert alert-success alert-permanent mt-3" style="word-break: break-all;">
                <strong><?= __('api_token_created') ?></strong><br>
                <?= htmlspecialchars($_SESSION['new_api_token_name']) ?>: <br>
                <div style="display: flex; gap: 0.5rem; align-items: center; margin-top: 0.5rem;">
                    <code id="new-api-token" style="flex: 1; display: block; padding: 0.5rem; background: rgba(0,0,0,0.2); border-radius: 4px; margin: 0;"><?= htmlspecialchars($_SESSION['new_api_token']) ?></code>
                    <button type="button" class="btn btn-primary btn-sm" style="margin: 0; white-space: nowrap;" id="copyNewApiTokenBtn"><?= __('copy') ?></button>
                </div>
                <p class="text-sm mt-2 mb-0 text-warning"><?= __('api_token_warning') ?></p>
            </div>
            <?php 
                unset($_SESSION['new_api_token']); 
                unset($_SESSION['new_api_token_name']);
            ?>
        <?php endif; ?>

        <?php if (!empty($apiTokens)): ?>
            <div class="passkeys-list mt-4" style="display: flex; flex-direction: column; gap: 0.5rem;">
                <?php foreach ($apiTokens as $token): ?>
                    <div class="passkey-item" style="display: flex; flex-direction: column; gap: 0.75rem; padding: 1rem; background: rgba(0,0,0,0.15); border-radius: 8px;">
                        <div style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.5rem;">
                            <strong style="font-size: 1.1rem;"><?= htmlspecialchars($token->device_name) ?></strong>
                            <div style="display: flex; gap: 0.5rem; margin: 0;">
                                <!-- Delete Form -->
                                <form action="?route=api/token/delete" method="POST" class="form-delete-token" style="margin: 0;">
                                    <?= \App\Core\Csrf::field() ?>
                                    <input type="hidden" name="token_id" value="<?= $token->id ?>">
                                    <button type="submit" class="btn btn-xs btn-glass-error">
                                        <?= __('delete') ?>
                                    </button>
                                </form>
                            </div>
                        </div>
                        <div class="text-sm text-muted" style="display: flex; flex-direction: column; gap: 0.2rem; border-top: 1px solid rgba(255,255,255,0.1); padding-top: 0.5rem;">
                            <div><?= __('added_on') ?> <strong><?= htmlspecialchars(substr($token->created_at, 0, 16)) ?></strong></div>
                            <?php if (!empty($token->last_used_at)): ?>
                                <div><?= __('last_used') ?> <strong><?= htmlspecialchars(substr($token->last_used_at, 0, 16)) ?></strong></div>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <form action="?route=api/token/create" method="POST" class="mt-4" style="display: flex; gap: 0.5rem; flex-wrap: wrap;" id="form-create-token">
            <?= \App\Core\Csrf::field() ?>
            <input type="text" name="device_name" placeholder="<?= __('token_name_prompt') ?>" required class="form-control glass-input" style="flex: 1; min-width: 200px;">
            <button type="submit" class="btn btn-secondary"><?= __('add_api_token') ?></button>
        </form>
    </div>
</div>

<?php
$summary = array_merge([
    'solo_trips' => 0,
    'shared_trips' => 0,
    'solo_boats' => 0,
    'shared_boats' => 0,
    'passkeys' => 0,
    'api_tokens' => 0,
    'is_last_admin' => false,
], is_array($deletionSummary ?? null) ? $deletionSummary : []);
$isLastAdmin = !empty($summary['is_last_admin']);
?>

<!-- Danger Zone: Account Deletion -->
<div class="glass-card danger-zone-card mt-4" id="delete-account">
    <div class="danger-zone-header">
        <span class="danger-zone-eyebrow"><?= __('delete_account_danger_zone') ?></span>
        <h3 class="danger-zone-title"><?= __('delete_account_title') ?></h3>
        <p class="text-sm text-muted"><?= __('delete_account_desc') ?></p>
    </div>

    <div class="danger-zone-summary mt-4">
        <div class="danger-zone-box danger-zone-box-destructive">
            <h4><?= __('delete_account_impact_deleted_title') ?></h4>
            <ul class="danger-zone-list">
                <li>
                    <span><?= __('delete_account_impact_solo_trips') ?></span>
                    <strong class="danger-zone-count danger-zone-count-danger"><?= (int)$summary['solo_trips'] ?></strong>
                </li>
                <li>
                    <span><?= __('delete_account_impact_solo_boats') ?></span>
                    <strong class="danger-zone-count danger-zone-count-danger"><?= (int)$summary['solo_boats'] ?></strong>
                </li>
                <li>
                    <span><?= __('delete_account_impact_passkeys') ?></span>
                    <strong class="danger-zone-count danger-zone-count-danger"><?= (int)$summary['passkeys'] ?></strong>
                </li>
                <li>
                    <span><?= __('delete_account_impact_api_tokens') ?></span>
                    <strong class="danger-zone-count danger-zone-count-danger"><?= (int)$summary['api_tokens'] ?></strong>
                </li>
            </ul>
        </div>

        <div class="danger-zone-box danger-zone-box-shared">
            <h4><?= __('delete_account_impact_shared_title') ?></h4>
            <p class="text-sm text-muted danger-zone-box-note"><?= __('delete_account_impact_shared_desc') ?></p>
            <ul class="danger-zone-list">
                <li>
                    <span><?= __('delete_account_impact_shared_trips') ?></span>
                    <strong class="danger-zone-count danger-zone-count-neutral"><?= (int)$summary['shared_trips'] ?></strong>
                </li>
                <li>
                    <span><?= __('delete_account_impact_shared_boats') ?></span>
                    <strong class="danger-zone-count danger-zone-count-neutral"><?= (int)$summary['shared_boats'] ?></strong>
                </li>
            </ul>
        </div>
    </div>

    <?php if ($isLastAdmin): ?>
        <div class="alert alert-danger alert-permanent mt-4" style="margin-bottom: 0;" role="alert">
            <?= __('delete_account_last_admin') ?>
        </div>
        <div class="mt-4">
            <button type="button" class="btn btn-glass-error" disabled>
                <?= __('delete_account_btn') ?>
            </button>
        </div>
    <?php else: ?>
        <form action="?route=profile/delete" method="POST" id="form-delete-account" class="danger-zone-form mt-4">
            <?= \App\Core\Csrf::field() ?>
            <div class="form-group">
                <label for="delete_current_password"><?= __('delete_account_password_label') ?></label>
                <input type="password" id="delete_current_password" name="current_password" required autocomplete="current-password" class="form-control glass-input">
            </div>

            <div class="form-group">
                <label for="confirm_delete" class="danger-zone-checkbox-label">
                    <input type="checkbox" id="confirm_delete" name="confirm_delete" value="1" required>
                    <span><?= __('delete_account_confirm_label') ?></span>
                </label>
            </div>

            <button type="submit" class="btn btn-glass-error"><?= __('delete_account_btn') ?></button>
        </form>
    <?php endif; ?>
</div>
<?php ob_start(); ?>
<script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
function recursiveBase64StrToArrayBuffer(obj) {
    let prefix = '=?BINARY?B?';
    let suffix = '?=';
    if (typeof obj === 'object' && obj !== null) {
        for (let key in obj) {
            if (typeof obj[key] === 'string') {
                let str = obj[key];
                if (str.substring(0, prefix.length) === prefix && str.substring(str.length - suffix.length) === suffix) {
                    let b64url = str.substring(prefix.length, str.length - suffix.length);
                    let padding = '='.repeat((4 - b64url.length % 4) % 4);
                    let b64 = (b64url + padding).replace(/-/g, '+').replace(/_/g, '/');
                    let byteString = atob(b64);
                    let arrayBuffer = new ArrayBuffer(byteString.length);
                    let intArray = new Uint8Array(arrayBuffer);
                    for (let i = 0; i < byteString.length; i++) {
                        intArray[i] = byteString.charCodeAt(i);
                    }
                    obj[key] = arrayBuffer;
                }
            } else {
                recursiveBase64StrToArrayBuffer(obj[key]);
            }
        }
    }
}

function arrayBufferToBase64(buffer) {
    let binary = '';
    let bytes = new Uint8Array(buffer);
    let len = bytes.byteLength;
    for (let i = 0; i < len; i++) {
        binary += String.fromCharCode(bytes[i]);
    }
    return window.btoa(binary);
}

// Bound here rather than with onclick="": the CSP refuses inline event handlers
document.getElementById('copyNewApiTokenBtn')?.addEventListener('click', function () { copyNewApiToken(this); });

function copyNewApiToken(btn) {
    const el = document.getElementById('new-api-token');
    if (!el) return;
    const text = el.textContent.trim();
    const markCopied = () => {
        btn.textContent = <?= json_encode(__('copied')) ?>;
        setTimeout(() => { btn.textContent = <?= json_encode(__('copy')) ?>; }, 2000);
    };
    const fallbackCopy = () => {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.setAttribute('readonly', '');
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
            if (document.execCommand('copy')) markCopied();
        } catch (_) {}
        document.body.removeChild(ta);
    };
    if (navigator.clipboard && window.isSecureContext) {
        navigator.clipboard.writeText(text).then(markCopied).catch(fallbackCopy);
    } else {
        fallbackCopy();
    }
}

// Rename Form interceptor
document.querySelectorAll('.form-rename-passkey').forEach(form => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        let newName = await customPrompt(<?= json_encode(__('passkey_rename_prompt')) ?>);
        if (newName === null) return;
        if (newName.trim() === '') {
            await customAlert(<?= json_encode(__('passkey_name_required')) ?>);
            return;
        }
        form.elements['name'].value = newName.trim();
        form.submit();
    });
});

// Delete Form interceptor
document.querySelectorAll('.form-delete-passkey').forEach(form => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        let confirmed = await customConfirm(<?= json_encode(__('confirm_delete_passkey')) ?>);
        if (confirmed) {
            form.submit();
        }
    });
});

// Delete Token Form interceptor
document.querySelectorAll('.form-delete-token').forEach(form => {
    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        let confirmed = await customConfirm(<?= json_encode(__('confirm_delete_token')) ?>);
        if (confirmed) {
            form.submit();
        }
    });
});

// Delete Account Form interceptor
const deleteAccountForm = document.getElementById('form-delete-account');
let isDeletingAccount = false;
deleteAccountForm?.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (isDeletingAccount) return;
    let confirmed = await customConfirm(<?= json_encode(__('delete_account_final_confirm')) ?>, { confirmOnEnter: false });
    if (confirmed) {
        isDeletingAccount = true;
        const submitBtn = deleteAccountForm.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.disabled = true;
        deleteAccountForm.submit();
    }
});

document.getElementById('btn-register-passkey')?.addEventListener('click', async () => {
    try {
        let passkeyName = await customPrompt(<?= json_encode(__('passkey_name_prompt')) ?>);
        if (passkeyName === null) return;
        if (passkeyName.trim() === '') {
            await customAlert(<?= json_encode(__('passkey_name_required')) ?>);
            return;
        }

        const res = await fetch('?route=api/passkey/register/challenge');
        const options = await res.json();
        
        if (options.error) {
            await customAlert(options.error);
            return;
        }

        recursiveBase64StrToArrayBuffer(options);
        const credential = await navigator.credentials.create(options);

        const clientDataJSON = arrayBufferToBase64(credential.response.clientDataJSON);
        const attestationObject = arrayBufferToBase64(credential.response.attestationObject);

        const verifyRes = await fetch('?route=api/passkey/register/verify', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-Token': window.CSRF_TOKEN
            },
            body: JSON.stringify({
                clientDataJSON: clientDataJSON,
                attestationObject: attestationObject,
                name: passkeyName.trim()
            })
        });

        const verifyResult = await verifyRes.json();
        if (verifyResult.success) {
            await customAlert(<?= json_encode(__('passkey_registered')) ?>);
            window.location.reload();
        } else {
            await customAlert(<?= json_encode(__('error')) ?> + " " + verifyResult.error);
        }
    } catch (e) {
        // Si l'utilisateur annule simplement la fenêtre du système (navigateur/OS), on ne fait rien
        if (e.name === 'NotAllowedError') {
            console.log('Enregistrement annulé par l\'utilisateur.');
        } else {
            await customAlert(<?= json_encode(__('webauthn_error')) ?> + " " + e.message);
        }
    }
});
</script>
<?php $extraJs = ob_get_clean(); ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
