<?php
$pageTitle = __('app_page_title') . ' - ' . __('site_title');
$loadTurnstile = true;
ob_start();
?>

<div class="app-page">
    <!-- Hero -->
    <header class="app-hero glass-card mb-4">
        <img class="app-icon" src="<?= BASE_URL ?>/img/sillage-ios-icon.png" alt="Sillage iOS App Icon" width="88" height="88" />
        <h1><?= __('app_hero_title') ?></h1>
        <p class="app-subtitle text-muted"><?= __('app_hero_subtitle') ?></p>

        <div class="app-badges">
            <span class="app-badge">iOS 18.6+</span>
            <span class="app-badge"><?= __('app_badge_offline') ?></span>
            <span class="app-badge"><?= __('app_badge_privacy') ?></span>
            <span class="app-badge">MIT Open Source</span>
        </div>

        <nav class="app-quick-nav" aria-label="Quick navigation">
            <a href="#features" class="btn btn-outline btn-sm"><?= __('app_nav_features') ?></a>
            <a href="#faq" class="btn btn-outline btn-sm"><?= __('app_nav_faq') ?></a>
            <a href="#contact" class="btn btn-outline btn-sm"><?= __('app_nav_support') ?></a>
            <a href="#privacy" class="btn btn-outline btn-sm"><?= __('app_nav_privacy') ?></a>
        </nav>
    </header>

    <!-- Contact & Assistance -->
    <section class="glass-card app-section mb-4" id="contact" aria-labelledby="contact-heading">
        <h2 class="app-section-title" id="contact-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                <polyline points="22,6 12,13 2,6"></polyline>
            </svg>
            <?= __('app_contact_title') ?>
        </h2>
        <p class="text-muted mb-4"><?= __('app_contact_intro') ?></p>

        <div class="app-contact-grid">
            <?php if (defined('ADMIN_EMAIL') && trim((string)ADMIN_EMAIL) !== ''): ?>
            <div class="app-contact-box">
                <div>
                    <h3><?= __('app_contact_email_title') ?></h3>
                    <p class="text-muted text-sm"><?= __('app_contact_email_desc') ?></p>
                </div>
                <?php
                $contactEmailSubject = 'Sillage Support Request';
                $contactEmailPrefix = '';
                require __DIR__ . '/partials/contact_email.php';
                ?>
            </div>
            <?php endif; ?>

            <div class="app-contact-box">
                <div>
                    <h3><?= __('app_contact_github_title') ?></h3>
                    <p class="text-muted text-sm"><?= __('app_contact_github_desc') ?></p>
                </div>
                <a class="btn btn-outline" href="https://github.com/alcyone-diy/sillage-ios/issues" target="_blank" rel="noopener noreferrer">
                    <?= __('app_contact_github_btn') ?>
                </a>
            </div>
        </div>
    </section>

    <!-- FAQ & Troubleshooting -->
    <section class="glass-card app-section mb-4" id="faq" aria-labelledby="faq-heading">
        <h2 class="app-section-title" id="faq-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <path d="M9.09 9a3 3 0 0 1 5.83 1c0 2-3 3-3 3"></path>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <?= __('app_faq_title') ?>
        </h2>

        <div class="app-faq-list">
            <details class="app-faq-item" open>
                <summary><?= __('app_faq_1_q') ?></summary>
                <div class="app-faq-answer">
                    <p><?= __('app_faq_1_a1') ?></p>
                    <p><?= __('app_faq_1_a2') ?></p>
                </div>
            </details>

            <details class="app-faq-item">
                <summary><?= __('app_faq_2_q') ?></summary>
                <div class="app-faq-answer">
                    <p><?= __('app_faq_2_a1') ?></p>
                    <p><?= __('app_faq_2_a2') ?></p>
                </div>
            </details>

            <details class="app-faq-item">
                <summary><?= __('app_faq_3_q') ?></summary>
                <div class="app-faq-answer">
                    <p><?= __('app_faq_3_a1') ?></p>
                    <p><?= __('app_faq_3_a2') ?></p>
                </div>
            </details>

            <details class="app-faq-item">
                <summary><?= __('app_faq_4_q') ?></summary>
                <div class="app-faq-answer">
                    <p><?= __('app_faq_4_a1') ?></p>
                    <p><?= __('app_faq_4_a2') ?></p>
                </div>
            </details>

            <details class="app-faq-item">
                <summary><?= __('app_faq_5_q') ?></summary>
                <div class="app-faq-answer">
                    <p><?= __('app_faq_5_a1') ?></p>
                </div>
            </details>
        </div>
    </section>

    <!-- Overview & Features -->
    <section class="glass-card app-section mb-4" id="features" aria-labelledby="features-heading">
        <h2 class="app-section-title" id="features-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"></circle>
                <polygon points="16.24 7.76 14.12 14.12 7.76 16.24 9.88 9.88 16.24 7.76"></polygon>
            </svg>
            <?= __('app_features_title') ?>
        </h2>
        <p class="text-muted mb-4"><?= __('app_features_intro') ?></p>

        <div class="app-feature-group">
            <h3><?= __('app_feat_charts_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_charts_1') ?></li>
                <li><?= __('app_feat_charts_2') ?></li>
                <li><?= __('app_feat_charts_3') ?></li>
                <li><?= __('app_feat_charts_4') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_hud_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_hud_1') ?></li>
                <li><?= __('app_feat_hud_2') ?></li>
                <li><?= __('app_feat_hud_3') ?></li>
                <li><?= __('app_feat_hud_4') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_gpx_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_gpx_1') ?></li>
                <li><?= __('app_feat_gpx_2') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_anchor_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_anchor_1') ?></li>
                <li><?= __('app_feat_anchor_2') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_baro_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_baro_1') ?></li>
                <li><?= __('app_feat_baro_2') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_checklists_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_checklists_1') ?></li>
                <li><?= __('app_feat_checklists_2') ?></li>
            </ul>
        </div>

        <div class="app-feature-group">
            <h3><?= __('app_feat_notes_title') ?></h3>
            <ul class="app-checklist">
                <li><?= __('app_feat_notes_1') ?></li>
                <li><?= __('app_feat_notes_2') ?></li>
            </ul>
        </div>
    </section>

    <!-- Data & Privacy Policy -->
    <section class="glass-card app-section mb-4" id="privacy" aria-labelledby="privacy-heading">
        <h2 class="app-section-title" id="privacy-heading">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <rect x="3" y="11" width="18" height="11" rx="2" ry="2"></rect>
                <path d="M7 11V7a5 5 0 0 1 10 0v4"></path>
            </svg>
            <?= __('app_privacy_title') ?>
        </h2>
        <p class="text-muted text-sm mb-2"><?= __('app_privacy_updated') ?></p>
        <p class="text-muted mb-2"><?= __('app_privacy_intro') ?></p>
        <ul class="app-checklist">
            <li><?= __('app_privacy_1') ?></li>
            <li><?= __('app_privacy_2') ?></li>
            <li><?= __('app_privacy_3') ?></li>
            <li><?= __('app_privacy_4') ?></li>
            <li><?= __('app_privacy_5') ?></li>
            <li><?= __('app_privacy_6') ?></li>
            <li><?= __('app_privacy_7') ?></li>
            <li><?= __('app_privacy_8') ?></li>
            <li><?= __('app_privacy_9') ?></li>
        </ul>
        <p class="text-muted text-sm mt-4"><?= __('app_privacy_contact') ?></p>
    </section>

    <!-- Maritime Safety Disclaimer -->
    <section class="app-warning-banner mb-4" aria-labelledby="warning-heading">
        <h2 id="warning-heading">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
            <?= __('app_warning_title') ?>
        </h2>
        <p><?= __('app_warning_text') ?></p>
    </section>
</div>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
