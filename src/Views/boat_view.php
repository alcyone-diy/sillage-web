<?php
$activeTab = $activeTab ?? 'overview';
$stats = $stats ?? ['total_nm' => 0.0, 'total_trips' => 0, 'total_days' => 0];
$equipmentSummary = $equipmentSummary ?? ['total_items' => 0, 'alerts_count' => 0, 'total_value' => 0.0];
$provisionsSummary = $provisionsSummary ?? ['total_items' => 0, 'total_units' => 0, 'alerts_count' => 0];

$pageTitle = $boat->name . ' - ' . __('site_title');
$decPoint = ($_SESSION['lang'] ?? 'fr') === 'fr' ? ',' : '.';

$boatTabs = [
    [
        'key' => 'overview',
        'icon' => '📊',
        'label' => __('boat_tab_overview'),
        'count' => null,
        'alerts' => 0,
    ],
    [
        'key' => 'trips',
        'icon' => '🧭',
        'label' => __('boat_tab_trips'),
        'count' => (int)($stats['total_trips'] ?? 0),
        'alerts' => 0,
    ],
    [
        'key' => 'equipment',
        'icon' => '🧰',
        'label' => __('boat_tab_equipment'),
        'count' => (int)($equipmentSummary['total_items'] ?? 0),
        'alerts' => (int)($equipmentSummary['alerts_count'] ?? 0),
    ],
    [
        'key' => 'provisions',
        'icon' => '🥫',
        'label' => __('boat_tab_provisions'),
        'count' => (int)($provisionsSummary['total_units'] ?? 0),
        'alerts' => (int)($provisionsSummary['alerts_count'] ?? 0),
    ],
];

ob_start();
?>

<div class="mb-3">
    <a href="?route=boats" class="text-sm text-muted boat-back-link">&larr; <?= __('my_boats') ?></a>
</div>

<div class="boat-header glass-card mb-3">
    <div class="boat-header-info">
        <div class="d-flex align-items-center" style="gap: 0.75rem; flex-wrap: wrap;">
            <h1 class="boat-title" style="margin-bottom: 0;"><?= htmlspecialchars($boat->name) ?></h1>
            <?php if ($boat->boat_type): ?>
                <span class="badge badge-boat-type">
                    <?= $boat->getTypeIcon() ?> <?= htmlspecialchars(__('boat_type_' . $boat->boat_type)) ?>
                </span>
            <?php endif; ?>
            <?php if (!empty($hasCoowners) || empty($isBoatOwner)): ?>
                <span class="badge badge-coowner">🤝 <?= __('coowner_badge') ?></span>
            <?php endif; ?>
        </div>
        <?php $subtitle = $boat->getDisplaySubtitle(); ?>
        <?php if ($subtitle !== '' || $boat->home_port): ?>
            <div class="boat-meta text-muted mt-2">
                <?php if ($subtitle !== ''): ?>
                    <span><?= htmlspecialchars($subtitle) ?></span>
                <?php endif; ?>
                <?php if ($subtitle !== '' && $boat->home_port): ?>
                    <span>&bull;</span>
                <?php endif; ?>
                <?php if ($boat->home_port): ?>
                    <span>⚓ <?= htmlspecialchars($boat->home_port) ?></span>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
    <div class="boat-header-actions">
        <a href="?route=create_trip&boat_id=<?= (int)$boat->id ?>" class="btn btn-primary btn-sm"><?= __('log_trip_with_boat') ?></a>
        <a href="?route=edit_boat&id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm"><?= __('edit_boat') ?></a>
    </div>
</div>

<nav class="boat-tabs-nav mb-4" aria-label="<?= htmlspecialchars($boat->name) ?>">
    <?php foreach ($boatTabs as $tab): ?>
        <?php $isActive = ($activeTab === $tab['key']); ?>
        <a href="?route=boat&id=<?= (int)$boat->id ?>&tab=<?= htmlspecialchars($tab['key']) ?>"
           class="boat-tab-link <?= $isActive ? 'active' : '' ?>"
           data-tab="<?= htmlspecialchars($tab['key']) ?>"
           <?= $isActive ? 'aria-current="page"' : '' ?>>
            <span class="boat-tab-icon" aria-hidden="true"><?= $tab['icon'] ?></span>
            <span class="boat-tab-label"><?= htmlspecialchars($tab['label']) ?></span>
            <?php if ($tab['count'] !== null): ?>
                <span class="boat-tab-count" <?= $tab['count'] <= 0 ? 'hidden' : '' ?>><?= (int)$tab['count'] ?></span>
            <?php endif; ?>
            <?php if ($tab['alerts'] > 0): ?>
                <span class="boat-tab-alert-dot" title="<?= (int)$tab['alerts'] ?>"><?= (int)$tab['alerts'] ?></span>
            <?php endif; ?>
        </a>
    <?php endforeach; ?>
</nav>

<div class="boat-tab-panel">
    <?php
        $tabFile = SRC_PATH . '/Views/boat_tabs/' . $activeTab . '.php';
        if (is_file($tabFile)) {
            require $tabFile;
        } else {
            require SRC_PATH . '/Views/boat_tabs/overview.php';
        }
    ?>
</div>

<?php
$content = ob_get_clean();
require SRC_PATH . '/Views/layout.php';
