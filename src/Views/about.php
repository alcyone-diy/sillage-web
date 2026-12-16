<?php 
$pageTitle = __('about') . ' - ' . __('site_title');
$loadTurnstile = true;
ob_start(); 
?>

<div class="form-container" style="margin-top: 2rem;">
    <div class="dashboard-header">
        <h2><?= __('about') ?></h2>
    </div>

    <div class="glass-card mb-4 text-center" style="padding: 3rem 2rem;">
        <h3 class="mb-2" style="color: var(--accent-primary);"><?= __('site_title') ?></h3>
        <p class="text-muted mb-4" style="max-width: 600px; margin-left: auto; margin-right: auto;">
            <?= __('about_desc') ?? 'Your digital logbook, designed with simplicity and elegance to let you relive your sailing trips.' ?>
        </p>

        <?php if (defined('ADMIN_EMAIL') && trim((string)ADMIN_EMAIL) !== ''): ?>
        <div style="margin-top: 2rem; display: flex; flex-direction: column; align-items: center;">
            <p style="font-weight: 600; margin-bottom: 0.5rem;"><?= __('contact_us') ?></p>
            <?php
            $contactEmailSubject = '';
            $contactEmailPrefix = '✉️ ';
            require __DIR__ . '/partials/contact_email.php';
            ?>
        </div>
        <?php endif; ?>

        <p class="text-muted text-sm" style="margin-top: 2rem;">
            <a href="<?= BASE_URL ?>/?route=legal" style="color: inherit; text-decoration: underline;"><?= __('legal_nav') ?></a>
        </p>
    </div>
</div>

<?php 
$content = ob_get_clean();
require __DIR__ . '/layout.php'; 
?>
