<!DOCTYPE html>
<html lang="<?= htmlspecialchars(\App\Utils\Translator::getCurrentLang()) ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(\App\Core\Csrf::token()) ?>">
    <title><?= htmlspecialchars($pageTitle ?? __('site_title')) ?></title>
    <!-- Google Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;600;800&family=Outfit:wght@400;700&display=swap" rel="stylesheet">
    
    <?php if (!empty($loadMapAssets)): ?>
    <!-- Leaflet CSS -->
    <link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css" integrity="sha384-sHL9NAb7lN7rfvG5lfHpm643Xkcjzp4jFvuavGOndn6pjVqS6ny56CAt3nsEVT4H" crossorigin="anonymous"/>
    <?php endif; ?>
    
    <?php if (!empty($loadTurnstile) && \App\Utils\Turnstile::isEnabled()): ?>
    <!-- Cloudflare Turnstile -->
    <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
    <?php endif; ?>
    
    <!-- Custom CSS -->
    <!-- Asset URLs start at the site root: a relative one breaks on any URL with a slash (/app/, 404s) -->
    <link rel="stylesheet" href="<?= BASE_URL ?>/css/style.css?v=<?= @filemtime(PUBLIC_PATH . '/css/style.css') ?: 1 ?>">
    
    <?php if (isset($extraCss)) echo $extraCss; ?>
</head>
<body>
    <!-- Links start at the site root: a bare "?route=" keeps the current path (/prout?route=app) -->
    <nav class="navbar glass">
        <div class="nav-container">
            <!-- Left: Logo & Primary Nav -->
            <div class="nav-left d-flex align-items-center">
                <a href="<?= BASE_URL ?>/" class="logo">⛵ <?= __('site_title') ?></a>
                <div class="nav-main-links d-flex">
                    <?php if (isset($_SESSION['user_id'])): ?>
                        <?php
                        // Pending invitations, counted where they are answered: trips on the
                        // dashboard, boats on "My boats". Kept outside .hide-on-mobile on purpose.
                        $navInvitations = \App\Models\Invitation::countPendingByKindForUser((int)$_SESSION['user_id']);
                        $navBadge = static function (int $count): string {
                            if ($count <= 0) {
                                return '';
                            }
                            $label = sprintf($count > 1 ? __('nav_invitations_plural') : __('nav_invitations_singular'), $count);
                            return '<span class="nav-badge" title="' . htmlspecialchars($label) . '" aria-label="' . htmlspecialchars($label) . '">'
                                . ($count > 9 ? '9+' : $count) . '</span>';
                        };
                        ?>
                        <a href="<?= BASE_URL ?>/?route=dashboard" class="nav-link">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="show-on-mobile" style="display:none; margin-right: 0.2rem;"><rect width="7" height="9" x="3" y="3" rx="1"/><rect width="7" height="5" x="14" y="3" rx="1"/><rect width="7" height="9" x="14" y="12" rx="1"/><rect width="7" height="5" x="3" y="16" rx="1"/></svg>
                            <span class="hide-on-mobile"><?= __('dashboard') ?></span>
                            <?= $navBadge($navInvitations['trip']) ?>
                        </a>
                        <a href="<?= BASE_URL ?>/?route=boats" class="nav-link">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="show-on-mobile" style="display:none; margin-right: 0.2rem;"><path d="M22 18H2a4 4 0 0 0 4 4h12a4 4 0 0 0 4-4Z"/><path d="M21 14 10 2 3 14h18Z"/></svg>
                            <span class="hide-on-mobile"><?= __('my_boats') ?></span>
                            <?= $navBadge($navInvitations['boat']) ?>
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Right: Actions & User Profile -->
            <div class="nav-right d-flex align-items-center">
                
                <!-- Language Dropdown -->
                <div class="dropdown nav-dropdown-lang">
                    <button type="button" class="nav-link btn-ghost dropdown-btn" aria-expanded="false" aria-haspopup="true">
                        <?= strtoupper(\App\Utils\Translator::getCurrentLang()) ?>
                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m6 9 6 6 6-6"/></svg>
                    </button>
                    <div class="dropdown-menu glass" style="min-width: 140px;">
                        <?php
                        // Keep the current URL when switching language. On a path URL (/app, a 404) the
                        // route parameter was added by the rewrite rule: repeating it would give /app?route=app
                        $currentParams = $_GET;
                        $currentPath = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
                        if (trim((string)($currentParams['route'] ?? ''), '/') === trim(substr($currentPath, strlen(BASE_URL)), '/')) {
                            unset($currentParams['route']);
                        }
                        ?>
                        <a href="?<?= http_build_query(array_merge($currentParams, ['lang' => 'en'])) ?>" class="dropdown-item <?= \App\Utils\Translator::getCurrentLang() === 'en' ? 'active' : '' ?>">English (EN)</a>
                        <a href="?<?= http_build_query(array_merge($currentParams, ['lang' => 'fr'])) ?>" class="dropdown-item <?= \App\Utils\Translator::getCurrentLang() === 'fr' ? 'active' : '' ?>">Français (FR)</a>
                    </div>
                </div>

                <?php if (isset($_SESSION['user_id'])): ?>
                    <!-- CTA -->
                    <a href="<?= BASE_URL ?>/?route=create_trip" class="btn btn-primary-sm cta-new-trip">
                        <span class="hide-on-mobile"><?= __('new_trip') ?></span>
                        <span class="show-on-mobile" style="display:none;">+</span>
                    </a>
                    
                    <?php
                    // Admins only: an error was logged since they last opened the admin page
                    $navErrorMarker = \App\Core\Auth::isAdmin()
                        && \App\Utils\ErrorLogReader::hasUnseen(\App\Utils\ErrorLogReader::currentPath());
                    ?>
                    <!-- User Profile Dropdown -->
                    <div class="dropdown nav-dropdown-user">
                        <button type="button" class="nav-link btn-ghost user-profile-btn dropdown-btn" aria-expanded="false" aria-haspopup="true">
                            <div class="avatar-circle" style="position: relative;">
                                <?= htmlspecialchars(\App\Core\Auth::avatarInitial((string)($_SESSION['username'] ?? ''))) ?>
                                <?php if ($navErrorMarker): ?><span class="nav-dot" aria-hidden="true"></span><?php endif; ?>
                            </div>
                            <span class="hide-on-mobile"><?= htmlspecialchars($_SESSION['username']) ?></span>
                        </button>
                        <div class="dropdown-menu glass" style="min-width: max-content; right: 0; white-space: nowrap;">
                            <a href="<?= BASE_URL ?>/?route=profile" class="dropdown-item">👤 <?= __('my_profile') ?></a>
                            <?php if (\App\Core\Auth::isAdmin()): ?>
                                <a href="<?= BASE_URL ?>/?route=admin" class="dropdown-item" style="color: var(--warning);">🛠️ <?= __('admin') ?><?= $navErrorMarker ? '<span class="nav-badge" title="Nouvelles erreurs dans le journal" aria-label="Nouvelles erreurs dans le journal">!</span>' : '' ?></a>
                            <?php endif; ?>
                            <div style="height: 1px; background: rgba(255,255,255,0.1); margin: 0.5rem 0;"></div>
                            <form action="<?= BASE_URL ?>/?route=logout" method="POST" style="margin: 0;">
                                <?= \App\Core\Csrf::field() ?>
                                <button type="submit" class="dropdown-item" style="width: 100%; text-align: left; background: transparent; border: none; cursor: pointer; font: inherit; color: var(--error);"><?= __('logout') ?></button>
                            </form>
                        </div>
                    </div>
                <?php else: ?>
                    <?php if (($_GET['route'] ?? 'home') !== 'login'): ?>
                        <a href="<?= BASE_URL ?>/?route=login" class="btn btn-primary-sm cta-login"><?= __('login') ?></a>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </div>
    </nav>

    <div class="toast-container">
        <?php if (isset($error)): ?>
            <div class="alert alert-error glass-error toast">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>
        
        <?php if (isset($success)): ?>
            <div class="alert alert-success glass-success toast">
                <?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>
    </div>
    
    <main class="main-content">

        <?= $content ?>
    </main>

    <footer class="footer">
        <p>
            &copy; <?= date('Y') ?> <?= __('site_title') ?>. 
            <a href="<?= BASE_URL ?>/?route=about" style="color: inherit; text-decoration: underline; margin-left: 0.5rem;"><?= __('about') ?></a>
            <span aria-hidden="true" style="margin: 0 0.35rem;">&middot;</span>
            <a href="<?= BASE_URL ?>/?route=legal" style="color: inherit; text-decoration: underline;"><?= __('legal_nav') ?></a>
        </p>
    </footer>

    <!-- Custom Global Modals -->
    <div id="custom-prompt-modal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div class="glass-card" style="width: min(320px, calc(100vw - 2rem)); padding: 20px;">
            <h4 id="custom-prompt-message" style="margin-top: 0;"></h4>
            <input type="text" id="custom-prompt-input" class="form-control glass-input" style="width: 100%; margin-bottom: 15px;">
            <div style="display: flex; justify-content: flex-end; gap: 10px;">
                <button id="custom-prompt-cancel" class="btn btn-secondary"><?= __('cancel') ?></button>
                <button id="custom-prompt-ok" class="btn btn-primary">OK</button>
            </div>
        </div>
    </div>

    <div id="custom-alert-modal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div class="glass-card" style="width: min(320px, calc(100vw - 2rem)); padding: 20px;">
            <h4 id="custom-alert-message" style="margin-top: 0;"></h4>
            <div style="display: flex; justify-content: flex-end; margin-top: 15px;">
                <button id="custom-alert-ok" class="btn btn-primary">OK</button>
            </div>
        </div>
    </div>

    <div id="custom-confirm-modal" class="modal" style="display: none; position: fixed; z-index: 1000; left: 0; top: 0; width: 100%; height: 100%; background-color: rgba(0,0,0,0.5); align-items: center; justify-content: center;">
        <div class="glass-card" style="width: min(320px, calc(100vw - 2rem)); padding: 20px;">
            <h4 id="custom-confirm-message" style="margin-top: 0;"></h4>
            <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 15px;">
                <button id="custom-confirm-cancel" class="btn btn-secondary"><?= __('cancel') ?></button>
                <button id="custom-confirm-ok" class="btn btn-glass-error"><?= __('delete') ?></button>
            </div>
        </div>
    </div>

    <!-- Scripts -->
    <?php if (!empty($loadMapAssets)): ?>
    <script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js" integrity="sha384-cxOPjt7s7Iz04uaHJceBmS+qpjv2JkIHNVcuOrM+YHwZOmJGBXI00mdUXEq65HTH" crossorigin="anonymous"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.7/dist/chart.umd.min.js" integrity="sha384-vsrfeLOOY6KuIYKDlmVH5UiBmgIdB1oEf7p01YgWHuqmOHfZr374+odEv96n9tNC" crossorigin="anonymous"></script>
    <?php endif; ?>
    <script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
        window.CSRF_TOKEN = <?= json_encode(\App\Core\Csrf::token()) ?>;
        window.APP_LANG = {
            filesReadyToUpload: <?= json_encode(__('files_ready_to_upload')) ?>,
            chooseFiles: <?= json_encode(__('choose_files')) ?>,
            removeFile: <?= json_encode(__('remove_file')) ?>,
            confirmDeleteTrack: <?= json_encode(__('confirm_delete_track')) ?>,
            error: <?= json_encode(__('error')) ?>,
            deleteTrackFailed: <?= json_encode(__('delete_track_failed')) ?>,
            deleteTrackNetworkError: <?= json_encode(__('delete_track_network_error')) ?>
        };
    </script>
    <script src="<?= BASE_URL ?>/js/app.js?v=<?= @filemtime(PUBLIC_PATH . '/js/app.js') ?: 1 ?>"></script>
    <script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
        document.addEventListener('DOMContentLoaded', () => {
            const toasts = document.querySelectorAll('.toast');
            toasts.forEach(toast => {
                setTimeout(() => {
                    toast.classList.add('fade-out');
                    setTimeout(() => toast.remove(), 500);
                }, 4000);
            });
        });
    </script>
    <?php if (isset($extraJs)) echo $extraJs; ?>
</body>
</html>
