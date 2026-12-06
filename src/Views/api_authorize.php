<?php
$pageTitle = __('api_auth_title') . ' - ' . __('site_title');
ob_start();
?>

<div class="auth-container" style="max-width: 500px; margin: 2rem auto;">
    <div class="auth-box glass-card">
        <h2 style="margin-bottom: 0.75rem;">📱 <?= __('api_auth_title') ?></h2>
        <p class="text-muted mb-3"><?= __('api_auth_desc') ?></p>

        <div class="glass mb-4" style="padding: 0.85rem 1rem; border-radius: var(--radius-md, 8px);">
            <div class="text-sm text-muted"><?= __('api_auth_device_label') ?></div>
            <div style="font-weight: 700; font-size: 1.05rem; margin-top: 0.2rem;"><?= htmlspecialchars($deviceName ?? 'Sillage iOS') ?></div>
        </div>

        <p class="text-muted text-sm mb-4"><?= __('api_auth_note') ?></p>

        <form action="?route=api/auth/authorize" method="POST" style="display: flex; flex-direction: column; gap: 0.75rem;">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="device_name" value="<?= htmlspecialchars($deviceName ?? 'Sillage iOS') ?>">
            <input type="hidden" name="redirect_uri" value="<?= htmlspecialchars($redirectUri ?? '') ?>">
            <input type="hidden" name="code_challenge" value="<?= htmlspecialchars($codeChallenge ?? '') ?>">
            <input type="hidden" name="code_challenge_method" value="<?= htmlspecialchars($codeChallengeMethod ?? '') ?>">
            <input type="hidden" name="state" value="<?= htmlspecialchars($state ?? '') ?>">
            <button type="submit" class="btn btn-primary btn-block"><?= __('api_auth_confirm_btn') ?></button>
            <a href="?route=profile" class="btn btn-outline btn-block" style="text-align: center;"><?= __('cancel') ?></a>
        </form>
    </div>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
