<?php
$pageTitle = __('legal_page_title') . ' - ' . __('site_title');
$hasAdminEmail = defined('ADMIN_EMAIL') && trim((string)ADMIN_EMAIL) !== '';
$loadTurnstile = $hasAdminEmail;

$hostName = defined('HOST_NAME') ? trim((string)HOST_NAME) : '';
$hostDetails = defined('HOST_DETAILS') ? trim((string)HOST_DETAILS) : '';
$hostAddress = defined('HOST_ADDRESS') ? trim((string)HOST_ADDRESS) : '';
$hostPhone = defined('HOST_PHONE') ? trim((string)HOST_PHONE) : '';
$hostWebsiteRaw = defined('HOST_WEBSITE') ? trim((string)HOST_WEBSITE) : '';
$hostWebsite = $hostWebsiteRaw !== '' ? \App\Core\Auth::sanitizeExternalUrl($hostWebsiteRaw) : null;
$hasHostInfo = $hostName !== '' || $hostAddress !== '' || $hostPhone !== '' || $hostWebsite !== null;

ob_start();
?>

<div class="app-page">
    <!-- Header -->
    <header class="app-hero glass-card mb-4">
        <h1><?= __('legal_page_title') ?></h1>
        <p class="app-subtitle text-muted"><?= __('legal_page_subtitle') ?></p>
        <p class="text-muted text-sm mb-4"><?= __('legal_updated') ?></p>

        <nav class="app-quick-nav" aria-label="<?= htmlspecialchars(__('legal_quick_nav_label')) ?>">
            <a href="#mentions" class="btn btn-outline btn-sm"><?= __('legal_nav_mentions') ?></a>
            <a href="#privacy" class="btn btn-outline btn-sm"><?= __('legal_nav_privacy') ?></a>
            <a href="#cookies" class="btn btn-outline btn-sm"><?= __('legal_nav_cookies') ?></a>
            <a href="#rights" class="btn btn-outline btn-sm"><?= __('legal_nav_rights') ?></a>
            <?php if ($hasAdminEmail): ?>
            <a href="#contact" class="btn btn-outline btn-sm"><?= __('legal_nav_contact') ?></a>
            <?php endif; ?>
        </nav>
    </header>

    <!-- Legal Notice (LCEN) -->
    <section class="glass-card app-section mb-4" id="mentions" aria-labelledby="mentions-heading">
        <h2 class="app-section-title" id="mentions-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                <polyline points="14 2 14 8 20 8"></polyline>
                <line x1="16" y1="13" x2="8" y2="13"></line>
                <line x1="16" y1="17" x2="8" y2="17"></line>
                <polyline points="10 9 9 9 8 9"></polyline>
            </svg>
            <?= __('legal_mentions_title') ?>
        </h2>

        <div class="app-feature-group">
            <h3><?= __('legal_publisher_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('legal_publisher_status') ?></li>
                <li><?= __('legal_publisher_anonymity') ?></li>
                <?php if ($hasAdminEmail): ?>
                <li><?= __('legal_publisher_contact') ?></li>
                <?php endif; ?>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('legal_host_title') ?></h3>
            <?php if ($hasHostInfo): ?>
            <ul class="app-checklist">
                <?php if ($hostName !== ''): ?>
                <li><strong><?= __('legal_host_label_name') ?></strong> <?= htmlspecialchars($hostName) ?><?= $hostDetails !== '' ? ' — ' . htmlspecialchars($hostDetails) : '' ?></li>
                <?php endif; ?>
                <?php if ($hostAddress !== ''): ?>
                <li><strong><?= __('legal_host_label_address') ?></strong> <?= htmlspecialchars($hostAddress) ?></li>
                <?php endif; ?>
                <?php if ($hostPhone !== ''): ?>
                <li><strong><?= __('legal_host_label_phone') ?></strong> <?= htmlspecialchars($hostPhone) ?></li>
                <?php endif; ?>
                <?php if ($hostWebsite !== null): ?>
                <li><strong><?= __('legal_host_label_website') ?></strong> <a href="<?= htmlspecialchars($hostWebsite) ?>" target="_blank" rel="noopener noreferrer"><?= htmlspecialchars((string)preg_replace('#^https?://#i', '', rtrim($hostWebsite, '/'))) ?></a></li>
                <?php endif; ?>
            </ul>
            <?php else: ?>
            <p class="text-muted text-sm"><?= __('legal_host_unconfigured') ?></p>
            <?php endif; ?>
        </div>

        <div class="app-feature-group">
            <h3><?= __('legal_ip_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('legal_ip_code') ?></li>
                <li><?= __('legal_ip_content') ?></li>
            </ul>
        </div>
    </section>

    <!-- Privacy Policy (GDPR) -->
    <section class="glass-card app-section mb-4" id="privacy" aria-labelledby="privacy-heading">
        <h2 class="app-section-title" id="privacy-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <?= __('legal_privacy_title') ?>
        </h2>
        <p class="text-muted mb-4"><?= sprintf(__('legal_privacy_scope'), htmlspecialchars(BASE_URL . '/?route=app#privacy')) ?></p>

        <div class="app-feature-group">
            <h3><?= __('legal_data_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('legal_data_account') ?></li>
                <li><?= __('legal_data_logbook') ?></li>
                <li><?= __('legal_data_sharing') ?></li>
                <li><?= __('legal_data_security') ?></li>
                <li><?= __('legal_data_no_ads') ?></li>
            </ul>
        </div>

        <div class="app-feature-group" id="cookies">
            <h3><?= __('legal_cookies_title') ?></h3>
            <p class="text-muted text-sm mb-2"><?= __('legal_cookies_intro') ?></p>
            <ul class="app-checklist">
                <li><?= __('legal_cookies_session') ?></li>
                <li><?= __('legal_cookies_lang') ?></li>
                <li><?= __('legal_cookies_none') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('legal_third_parties_title') ?></h3>
            <p class="text-muted text-sm mb-2"><?= __('legal_third_parties_intro') ?></p>
            <ul class="app-checklist">
                <li><?= $hostName !== '' ? sprintf(__('legal_third_host_named'), htmlspecialchars($hostName)) : __('legal_third_host') ?></li>
                <li><?= __('legal_third_turnstile') ?></li>
                <li><?= __('legal_third_maps') ?></li>
                <li><?= __('legal_third_assets') ?></li>
                <li><?= __('legal_third_off') ?></li>
                <li><?= __('legal_third_transfers') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('legal_retention_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('legal_retention_account') ?></li>
                <li><?= sprintf(__('legal_retention_deletion'), htmlspecialchars(BASE_URL . '/?route=profile')) ?></li>
                <li><?= __('legal_retention_invitations') ?></li>
                <li><?= __('legal_retention_ratelimit') ?></li>
                <li><?= $hostName !== '' ? sprintf(__('legal_retention_logs_named'), htmlspecialchars($hostName)) : __('legal_retention_logs') ?></li>
            </ul>
        </div>

        <div class="app-feature-group" id="rights">
            <h3><?= __('legal_rights_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('legal_rights_list') ?></li>
                <li><?= sprintf(__('legal_rights_exercise'), htmlspecialchars(BASE_URL . '/?route=profile')) ?></li>
                <li><?= __('legal_rights_cnil') ?></li>
            </ul>
        </div>
    </section>

    <?php if ($hasAdminEmail): ?>
    <!-- Contact -->
    <section class="glass-card app-section mb-4" id="contact" aria-labelledby="legal-contact-heading">
        <h2 class="app-section-title" id="legal-contact-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                <polyline points="22,6 12,13 2,6"></polyline>
            </svg>
            <?= __('legal_contact_title') ?>
        </h2>
        <p class="text-muted mb-4"><?= __('legal_contact_desc') ?></p>
        <div>
            <?php
            $contactEmailSubject = 'Sillage Legal & Privacy';
            $contactEmailPrefix = '✉️ ';
            require __DIR__ . '/partials/contact_email.php';
            ?>
        </div>
    </section>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
