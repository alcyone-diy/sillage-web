<?php
/**
 * Reusable Trip Card partial.
 *
 * Expected variables:
 * - \App\Models\Trip $trip
 * - string $decPoint
 * - bool $showBoatName (optional, defaults to true)
 */
$showBoatName = $showBoatName ?? true;
?>
<article class="trip-card glass-card">
    <div class="trip-card-header">
        <h3 style="margin-bottom: 0;">
            <a href="?route=trip&id=<?= (int)$trip->id ?>" class="trip-card-title-link"><?= htmlspecialchars($trip->title) ?></a>
        </h3>
        <div class="d-flex align-items-center" style="gap: 0.4rem; flex-wrap: wrap; justify-content: flex-end;">
            <span class="badge <?= $trip->isSkipper() ? 'badge-skipper' : 'badge-crew' ?>">
                <?= $trip->isSkipper() ? '🧑‍✈️ ' . __('is_skipper') : '👥 ' . __('crew_member') ?>
            </span>
            <span class="badge badge-<?= htmlspecialchars($trip->visibility) ?>"><?= htmlspecialchars(__($trip->visibility)) ?></span>
        </div>
    </div>

    <div class="trip-card-body" style="margin-top: 1rem;">
        <?php if ($showBoatName && $trip->boat_name): ?>
            <p class="text-sm">
                <strong><?= __('boat') ?>:</strong>
                <?php if ($trip->boat_id !== null && $trip->has_boat_access): ?>
                    <a href="?route=boat&id=<?= (int)$trip->boat_id ?>" class="trip-boat-link trip-card-nested-link"><?= htmlspecialchars($trip->boat_name) ?></a>
                <?php else: ?>
                    <?= htmlspecialchars($trip->boat_name) ?>
                <?php endif; ?>
            </p>
        <?php endif; ?>

        <?php if ($trip->start_date): ?>
            <p class="text-sm"><strong><?= __('date') ?>:</strong> <?= htmlspecialchars($trip->start_date) ?>
            <?php if ($trip->end_date && $trip->end_date != $trip->start_date) echo ' ' . __('to') . ' ' . htmlspecialchars($trip->end_date); ?>
            </p>
            <?php $daysCount = $trip->getDurationDays(); ?>
            <p class="text-sm"><strong><?= __('duration') ?>:</strong> <?= $daysCount ?> <?= $daysCount > 1 ? __('days') : __('day') ?></p>
        <?php endif; ?>

        <?php if ($trip->getTotalDistanceNm() > 0): ?>
            <p class="text-sm"><strong><?= __('distance') ?>:</strong> <?= number_format($trip->getTotalDistanceNm(), 1, $decPoint, ' ') ?> <?= __('distance_unit') ?></p>
        <?php endif; ?>

        <div class="trip-stats text-muted text-sm mt-2 d-flex align-items-center" style="gap: 0.6rem; flex-wrap: wrap;">
            <span>👁️ <?= (int)$trip->views_count ?> <?= __('views') ?></span>
            <?php if (!empty($trip->is_shared_trip) && !empty($trip->creator_username)): ?>
                <span>&bull; 🤝 <?= __('trip_shared_by') ?> <?= htmlspecialchars($trip->creator_username) ?></span>
            <?php endif; ?>
        </div>
    </div>
</article>
