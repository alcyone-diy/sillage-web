<?php
$pageTitle = __('my_boats') . ' - ' . __('site_title');
$decPoint = ($_SESSION['lang'] ?? 'fr') === 'fr' ? ',' : '.';
ob_start();
?>

<div class="dashboard-header">
    <h2><?= __('my_boats') ?></h2>
    <a href="?route=create_boat" class="btn btn-primary"><?= __('add_boat') ?></a>
</div>

<?php if (!empty($boatInvitations)): ?>
    <section class="invitations-section mb-4" aria-label="<?= htmlspecialchars(__('invitations_title')) ?>">
        <h3 class="boat-section-heading"><?= __('invitations_title') ?></h3>
        <ul class="coowners-list">
            <?php foreach ($boatInvitations as $invitation): ?>
                <li class="coowner-row invitation-row">
                    <div>
                        <strong>⛵ <?= htmlspecialchars((string)$invitation->boat_name) ?></strong>
                        <div class="text-muted text-sm">
                            <?= htmlspecialchars(sprintf(__('invitation_boat_from'), $invitation->inviter_username ?? __('invitation_unknown_inviter'))) ?>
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

<?php if (empty($boats)): ?>
    <div class="empty-state glass-card">
        <div class="empty-icon">⛵</div>
        <h3><?= __('no_boats') ?></h3>
        <p><?= __('no_boats_desc') ?></p>
        <a href="?route=create_boat" class="btn btn-primary mt-4"><?= __('add_first_boat') ?></a>
    </div>
<?php else: ?>
    <div class="boats-grid">
        <?php foreach ($boats as $boat): ?>
            <a href="?route=boat&id=<?= (int)$boat->id ?>" class="boat-card glass-card">
                <div class="boat-card-header">
                    <div>
                        <h3 class="boat-card-title"><?= htmlspecialchars($boat->name) ?></h3>
                        <?php $subtitle = $boat->getDisplaySubtitle(); ?>
                        <?php if ($subtitle !== ''): ?>
                            <p class="text-muted text-sm boat-card-subtitle"><?= htmlspecialchars($subtitle) ?></p>
                        <?php endif; ?>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 0.4rem; flex-wrap: wrap; justify-content: flex-end;">
                        <?php if ($boat->is_coowner || $boat->coowners_count > 0): ?>
                            <span class="badge badge-coowner">🤝 <?= __('coowner_badge') ?></span>
                        <?php endif; ?>
                        <?php if ($boat->boat_type): ?>
                            <span class="badge badge-boat-type">
                                <?= $boat->getTypeIcon() ?> <?= htmlspecialchars(__('boat_type_' . $boat->boat_type)) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                </div>

                <?php
                $chips = [];
                if ($boat->length_m !== null) {
                    $chips[] = number_format($boat->length_m, 2, $decPoint, ' ') . ' m';
                }
                if ($boat->draft_m !== null) {
                    $chips[] = __('boat_draft_short') . ' ' . number_format($boat->draft_m, 2, $decPoint, ' ') . ' m';
                }
                if ($boat->home_port) {
                    $chips[] = '⚓ ' . $boat->home_port;
                }
                ?>
                <?php if (!empty($chips)): ?>
                    <div class="boat-card-chips">
                        <?php foreach ($chips as $chip): ?>
                            <span class="boat-spec-chip"><?= htmlspecialchars($chip) ?></span>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <div class="boat-card-stats">
                    <div class="boat-card-stat">
                        <span class="boat-card-stat-value"><?= number_format($boat->getTotalDistanceNm(), 1, $decPoint, ' ') ?> <?= __('distance_unit') ?></span>
                        <span class="boat-card-stat-label"><?= __('distance') ?></span>
                    </div>
                    <div class="boat-card-stat">
                        <span class="boat-card-stat-value"><?= (int)$boat->trips_count ?></span>
                        <span class="boat-card-stat-label"><?= ((int)$boat->trips_count) > 1 ? __('navs_count') : __('nav_count') ?></span>
                    </div>
                    <div class="boat-card-stat">
                        <span class="boat-card-stat-value"><?= (int)$boat->total_days ?></span>
                        <span class="boat-card-stat-label"><?= ((int)$boat->total_days) > 1 ? __('days_count') : __('day_count') ?></span>
                    </div>
                </div>
            </a>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
