<?php
$trips = $trips ?? [];
$unlinkedMatchingTripsCount = $unlinkedMatchingTripsCount ?? 0;
?>

<section>
    <div class="dashboard-header" style="margin-bottom: 1rem;">
        <h2 class="boat-section-heading" style="margin-bottom: 0;"><?= __('boat_trips_title') ?> (<?= count($trips) ?>)</h2>
        <a href="?route=create_trip&boat_id=<?= (int)$boat->id ?>" class="btn btn-primary btn-sm"><?= __('log_trip_with_boat') ?></a>
    </div>

    <?php if ($unlinkedMatchingTripsCount > 0): ?>
        <div class="boat-link-banner glass-card mb-4">
            <div class="boat-link-banner-text">
                <strong><?= (int)$unlinkedMatchingTripsCount ?> <?= $unlinkedMatchingTripsCount > 1 ? __('boat_unlinked_trips_plural') : __('boat_unlinked_trips_singular') ?></strong>
                <span class="text-muted text-sm"><?= __('boat_unlinked_trips_desc') ?></span>
            </div>
            <form action="?route=boat_link_trips" method="POST" style="margin: 0;">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
                <button type="submit" class="btn btn-primary btn-sm" style="white-space: nowrap;"><?= __('boat_link_existing_btn') ?></button>
            </form>
        </div>
    <?php endif; ?>

    <?php if (empty($trips)): ?>
        <div class="glass-card" style="text-align: center; padding: 2rem;">
            <p class="text-muted mb-2"><?= __('boat_no_trips') ?></p>
            <a href="?route=create_trip&boat_id=<?= (int)$boat->id ?>" class="btn btn-primary btn-sm"><?= __('log_trip_with_boat') ?></a>
        </div>
    <?php else: ?>
        <div class="trips-grid">
            <?php foreach ($trips as $trip): ?>
                <?php require SRC_PATH . '/Views/partials/trip_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
