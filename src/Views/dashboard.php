<?php
$pageTitle = __('dashboard') . ' - ' . __('site_title');
$decPoint = ($_SESSION['lang'] ?? 'fr') === 'fr' ? ',' : '.';
ob_start();
?>

<div class="dashboard-header">
    <h2><?= __('your_logbook') ?></h2>
    <a href="?route=create_trip" class="btn btn-primary"><?= __('log_new_trip') ?></a>
</div>

<?php if (!empty($tripInvitations)): ?>
    <section class="invitations-section mb-4" aria-label="<?= htmlspecialchars(__('invitations_title')) ?>">
        <h3 class="boat-section-heading"><?= __('invitations_title') ?></h3>
        <ul class="coowners-list">
            <?php foreach ($tripInvitations as $invitation): ?>
                <li class="coowner-row invitation-row">
                    <div>
                        <strong>🧭 <?= htmlspecialchars((string)$invitation->trip_title) ?></strong>
                        <?php if (!empty($invitation->trip_start_date)): ?>
                            <span class="text-muted text-sm">· <?= htmlspecialchars((string)$invitation->trip_start_date) ?><?= (!empty($invitation->trip_end_date) && $invitation->trip_end_date !== $invitation->trip_start_date) ? ' → ' . htmlspecialchars((string)$invitation->trip_end_date) : '' ?></span>
                        <?php endif; ?>
                        <div class="text-muted text-sm">
                            <?= htmlspecialchars(sprintf(__('invitation_trip_from'), $invitation->inviter_username ?? __('invitation_unknown_inviter'))) ?>
                            <span class="badge <?= $invitation->role === 'skipper' ? 'badge-skipper' : 'badge-crew' ?>"><?= $invitation->role === 'skipper' ? '🧑‍✈️ ' . __('is_skipper') : '👥 ' . __('crew_member') ?></span>
                        </div>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 0.5rem;">
                        <form action="?route=invitation_accept" method="POST" style="margin: 0;">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="hidden" name="invitation_id" value="<?= (int)$invitation->id ?>">
                            <button type="submit" class="btn btn-primary btn-sm"><?= __('invitation_accept') ?></button>
                        </form>
                        <form action="?route=invitation_decline" method="POST" style="margin: 0;">
                            <?= \App\Core\Csrf::field() ?>
                            <input type="hidden" name="invitation_id" value="<?= (int)$invitation->id ?>">
                            <button type="submit" class="btn btn-outline btn-sm"><?= __('invitation_decline') ?></button>
                        </form>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<?php if (empty($trips) && empty($selectedBoat)): ?>
    <div class="empty-state glass-card">
        <div class="empty-icon">🌊</div>
        <h3><?= __('no_trips') ?></h3>
        <p><?= __('no_trips_desc') ?></p>
        <a href="?route=create_trip" class="btn btn-primary mt-4"><?= __('log_first_trip') ?></a>
    </div>
<?php else: ?>
    <div class="dashboard-stats">
        <div class="glass-card dashboard-stat-card">
            <div class="dashboard-stat-icon">⛵</div>
            <div class="dashboard-stat-info">
                <div class="dashboard-stat-value">
                    <?= number_format($stats['total_nm'] ?? 0, 1, $decPoint, ' ') ?>
                    <span class="dashboard-stat-unit"><?= __('distance_unit') ?></span>
                </div>
                <div class="dashboard-stat-label"><?= __('total_distance') ?></div>
                <div class="dashboard-stat-sub">
                    <span><?= $stats['total_trips'] ?? 0 ?> <?= ($stats['total_trips'] ?? 0) > 1 ? __('navs_count') : __('nav_count') ?></span>
                    <span class="stat-bullet">•</span>
                    <span><?= $stats['total_days'] ?? 0 ?> <?= ($stats['total_days'] ?? 0) > 1 ? __('days_count') : __('day_count') ?></span>
                </div>
            </div>
        </div>
        <div class="glass-card dashboard-stat-card">
            <div class="dashboard-stat-icon">🧑‍✈️</div>
            <div class="dashboard-stat-info">
                <div class="dashboard-stat-value">
                    <?= number_format($stats['skipper_nm'] ?? 0, 1, $decPoint, ' ') ?>
                    <span class="dashboard-stat-unit"><?= __('distance_unit') ?></span>
                </div>
                <div class="dashboard-stat-label"><?= __('as_skipper') ?></div>
                <div class="dashboard-stat-sub">
                    <span><?= $stats['skipper_trips'] ?? 0 ?> <?= ($stats['skipper_trips'] ?? 0) > 1 ? __('navs_count') : __('nav_count') ?></span>
                    <span class="stat-bullet">•</span>
                    <span><?= $stats['skipper_days'] ?? 0 ?> <?= ($stats['skipper_days'] ?? 0) > 1 ? __('days_count') : __('day_count') ?></span>
                </div>
            </div>
        </div>
        <div class="glass-card dashboard-stat-card">
            <div class="dashboard-stat-icon">👥</div>
            <div class="dashboard-stat-info">
                <div class="dashboard-stat-value">
                    <?= number_format($stats['crew_nm'] ?? 0, 1, $decPoint, ' ') ?>
                    <span class="dashboard-stat-unit"><?= __('distance_unit') ?></span>
                </div>
                <div class="dashboard-stat-label"><?= __('as_crew') ?></div>
                <div class="dashboard-stat-sub">
                    <span><?= $stats['crew_trips'] ?? 0 ?> <?= ($stats['crew_trips'] ?? 0) > 1 ? __('navs_count') : __('nav_count') ?></span>
                    <span class="stat-bullet">•</span>
                    <span><?= $stats['crew_days'] ?? 0 ?> <?= ($stats['crew_days'] ?? 0) > 1 ? __('days_count') : __('day_count') ?></span>
                </div>
            </div>
        </div>
    </div>

    <?php if (!empty($userBoats)): ?>
        <div class="boat-filter-bar mb-4">
            <a href="?route=dashboard" class="boat-filter-pill <?= empty($selectedBoat) ? 'active' : '' ?>">
                <?= __('all_boats') ?>
            </a>
            <?php foreach ($userBoats as $userBoat): ?>
                <a href="?route=dashboard&boat_id=<?= (int)$userBoat->id ?>" class="boat-filter-pill <?= (!empty($selectedBoat) && (int)$selectedBoat->id === (int)$userBoat->id) ? 'active' : '' ?>">
                    <?= $userBoat->getTypeIcon() ?> <?= htmlspecialchars($userBoat->name) ?>
                </a>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if (empty($trips) && !empty($selectedBoat)): ?>
        <div class="empty-state glass-card">
            <div class="empty-icon"><?= $selectedBoat->getTypeIcon() ?></div>
            <h3><?= __('boat_no_trips') ?></h3>
            <p class="text-muted"><?= htmlspecialchars($selectedBoat->name) ?></p>
            <a href="?route=create_trip&boat_id=<?= (int)$selectedBoat->id ?>" class="btn btn-primary mt-4"><?= __('log_trip_with_boat') ?></a>
        </div>
    <?php else: ?>
    <div class="trips-grid">
        <?php $showBoatName = true; ?>
        <?php foreach ($trips as $trip): ?>
            <?php require __DIR__ . '/partials/trip_card.php'; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
