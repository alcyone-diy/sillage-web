<?php
$pageTitle = $boat->name . ' - ' . __('site_title');
$decPoint = ($_SESSION['lang'] ?? 'fr') === 'fr' ? ',' : '.';

$formatDecimal = function (?float $value, int $decimals = 2, string $unit = '') use ($decPoint): ?string {
    if ($value === null) {
        return null;
    }
    $formatted = rtrim(rtrim(number_format($value, $decimals, $decPoint, ' '), '0'), $decPoint);
    return $unit !== '' ? $formatted . ' ' . $unit : $formatted;
};

$formatInt = function (?int $value, string $unit = ''): ?string {
    if ($value === null) {
        return null;
    }
    $formatted = number_format($value, 0, ',', ' ');
    return $unit !== '' ? $formatted . ' ' . $unit : $formatted;
};

$identitySpecs = array_filter([
    __('boat_type') => $boat->boat_type ? $boat->getTypeIcon() . ' ' . __('boat_type_' . $boat->boat_type) : null,
    __('boat_builder') => $boat->builder,
    __('boat_model') => $boat->model,
    __('boat_year') => $boat->year !== null ? (string)$boat->year : null,
    __('boat_home_port') => $boat->home_port,
], fn($v) => $v !== null && $v !== '');

$technicalSpecs = array_filter([
    __('boat_length') => $formatDecimal($boat->length_m, 2, 'm'),
    __('boat_beam') => $formatDecimal($boat->beam_m, 2, 'm'),
    __('boat_draft') => $formatDecimal($boat->draft_m, 2, 'm'),
    __('boat_air_draft') => $formatDecimal($boat->air_draft_m, 2, 'm'),
    __('boat_displacement') => $formatInt($boat->displacement_kg, 'kg'),
    __('boat_sail_area') => $formatDecimal($boat->sail_area_m2, 1, 'm²'),
    __('boat_engine') => $boat->engine,
    __('boat_fuel_capacity') => $formatInt($boat->fuel_capacity_l, 'L'),
    __('boat_water_capacity') => $formatInt($boat->water_capacity_l, 'L'),
], fn($v) => $v !== null && $v !== '');

$adminSpecs = array_filter([
    __('boat_registration') => $boat->registration_number,
    __('boat_hin') => $boat->hin,
    __('boat_flag') => $boat->flag,
    __('boat_mmsi') => $boat->mmsi,
    __('boat_call_sign') => $boat->call_sign,
], fn($v) => $v !== null && $v !== '');

$avatarInitial = function (string $name): string {
    $trimmed = trim($name);
    if ($trimmed === '') {
        return '?';
    }
    if (function_exists('mb_substr')) {
        return mb_strtoupper(mb_substr($trimmed, 0, 1, 'UTF-8'), 'UTF-8');
    }
    $first = preg_match('/^./u', $trimmed, $matches) ? $matches[0] : substr($trimmed, 0, 1);
    return strtr(strtoupper($first), [
        'à' => 'À', 'á' => 'Á', 'â' => 'Â', 'ã' => 'Ã', 'ä' => 'Ä', 'å' => 'Å',
        'æ' => 'Æ', 'ç' => 'Ç', 'è' => 'È', 'é' => 'É', 'ê' => 'Ê', 'ë' => 'Ë',
        'ì' => 'Ì', 'í' => 'Í', 'î' => 'Î', 'ï' => 'Ï', 'ñ' => 'Ñ',
        'ò' => 'Ò', 'ó' => 'Ó', 'ô' => 'Ô', 'õ' => 'Õ', 'ö' => 'Ö', 'œ' => 'Œ',
        'ù' => 'Ù', 'ú' => 'Ú', 'û' => 'Û', 'ü' => 'Ü', 'ý' => 'Ý', 'ÿ' => 'Ÿ',
    ]);
};

$hasAnySpecs = !empty($identitySpecs) || !empty($technicalSpecs) || !empty($adminSpecs) || !empty($boat->notes);

ob_start();
?>

<div class="mb-3">
    <a href="?route=boats" class="text-sm text-muted boat-back-link">&larr; <?= __('my_boats') ?></a>
</div>

<div class="boat-header glass-card mb-4">
    <div class="boat-header-info">
        <div class="d-flex align-items-center" style="gap: 0.75rem; flex-wrap: wrap;">
            <h1 class="boat-title" style="margin-bottom: 0;"><?= htmlspecialchars($boat->name) ?></h1>
            <?php if ($boat->boat_type): ?>
                <span class="badge badge-boat-type">
                    <?= $boat->getTypeIcon() ?> <?= htmlspecialchars(__('boat_type_' . $boat->boat_type)) ?>
                </span>
            <?php endif; ?>
            <?php if (empty($isBoatOwner)): ?>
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

<div class="dashboard-stats">
    <div class="glass-card dashboard-stat-card">
        <div class="dashboard-stat-icon">⛵</div>
        <div class="dashboard-stat-info">
            <div class="dashboard-stat-value">
                <?= number_format($stats['total_nm'] ?? 0, 1, $decPoint, ' ') ?>
                <span class="dashboard-stat-unit"><?= __('distance_unit') ?></span>
            </div>
            <div class="dashboard-stat-label"><?= __('total_distance') ?></div>
        </div>
    </div>
    <div class="glass-card dashboard-stat-card">
        <div class="dashboard-stat-icon">🧭</div>
        <div class="dashboard-stat-info">
            <div class="dashboard-stat-value"><?= (int)($stats['total_trips'] ?? 0) ?></div>
            <div class="dashboard-stat-label"><?= ((int)($stats['total_trips'] ?? 0)) > 1 ? __('boat_trips_label_plural') : __('boat_trips_label_singular') ?></div>
        </div>
    </div>
    <div class="glass-card dashboard-stat-card">
        <div class="dashboard-stat-icon">📅</div>
        <div class="dashboard-stat-info">
            <div class="dashboard-stat-value"><?= (int)($stats['total_days'] ?? 0) ?></div>
            <div class="dashboard-stat-label"><?= ((int)($stats['total_days'] ?? 0)) > 1 ? __('days') : __('day') ?></div>
        </div>
    </div>
</div>

<section class="mb-4">
    <h2 class="boat-section-heading"><?= __('boat_characteristics') ?></h2>

    <?php if (!$hasAnySpecs): ?>
        <div class="glass-card" style="text-align: center; padding: 2rem;">
            <p class="text-muted mb-2"><?= __('boat_no_specs_yet') ?></p>
            <a href="?route=edit_boat&id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm"><?= __('boat_complete_specs') ?></a>
        </div>
    <?php else: ?>
        <div class="boat-specs-layout">
            <?php if (!empty($identitySpecs)): ?>
                <div class="glass-card boat-spec-card">
                    <h3><?= __('boat_section_identity') ?></h3>
                    <dl class="boat-spec-list">
                        <?php foreach ($identitySpecs as $label => $value): ?>
                            <div class="boat-spec-row">
                                <dt><?= htmlspecialchars($label) ?></dt>
                                <dd><?= htmlspecialchars($value) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endif; ?>

            <?php if (!empty($technicalSpecs)): ?>
                <div class="glass-card boat-spec-card">
                    <h3><?= __('boat_section_specs') ?></h3>
                    <dl class="boat-spec-list">
                        <?php foreach ($technicalSpecs as $label => $value): ?>
                            <div class="boat-spec-row">
                                <dt><?= htmlspecialchars($label) ?></dt>
                                <dd><?= htmlspecialchars($value) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endif; ?>

            <?php if (!empty($adminSpecs)): ?>
                <div class="glass-card boat-spec-card">
                    <h3><?= __('boat_section_admin') ?></h3>
                    <dl class="boat-spec-list">
                        <?php foreach ($adminSpecs as $label => $value): ?>
                            <div class="boat-spec-row">
                                <dt><?= htmlspecialchars($label) ?></dt>
                                <dd class="boat-spec-mono"><?= htmlspecialchars($value) ?></dd>
                            </div>
                        <?php endforeach; ?>
                    </dl>
                </div>
            <?php endif; ?>

            <?php if (!empty($boat->notes)): ?>
                <div class="glass-card boat-spec-card boat-spec-card-full">
                    <h3><?= __('boat_section_notes') ?></h3>
                    <p class="boat-notes-text"><?= nl2br(htmlspecialchars($boat->notes)) ?></p>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>

<section id="equipment" class="mt-4 mb-4">
    <?php
        $equipmentList = $equipmentList ?? [];
        $equipmentSummary = $equipmentSummary ?? ['total_items' => 0, 'alerts_count' => 0, 'total_value' => 0.0];
        $presentCategories = [];
        foreach ($equipmentList as $eqItem) {
            $presentCategories[$eqItem->category] = true;
        }
    ?>
    <div class="dashboard-header" style="margin-bottom: 1rem;">
        <div class="d-flex align-items-center" style="gap: 0.65rem; flex-wrap: wrap;">
            <h2 class="boat-section-heading" style="margin-bottom: 0;"><?= __('boat_equipment_title') ?> (<?= (int)$equipmentSummary['total_items'] ?>)</h2>
            <?php if ((int)$equipmentSummary['alerts_count'] > 0): ?>
                <span class="badge badge-eq-alert">⚠️ <?= (int)$equipmentSummary['alerts_count'] ?> <?= ((int)$equipmentSummary['alerts_count']) > 1 ? __('equipment_alerts_plural') : __('equipment_alerts_singular') ?></span>
            <?php endif; ?>
            <?php if ((float)$equipmentSummary['total_value'] > 0): ?>
                <span class="boat-spec-chip">💶 <?= number_format((float)$equipmentSummary['total_value'], 0, $decPoint, ' ') ?> €</span>
            <?php endif; ?>
        </div>
        <a href="?route=boat_equipment_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-primary btn-sm"><?= __('add_equipment') ?></a>
    </div>

    <?php if (empty($equipmentList)): ?>
        <div class="glass-card" style="text-align: center; padding: 2rem;">
            <p class="text-muted mb-2"><?= __('equipment_empty') ?></p>
            <a href="?route=boat_equipment_create&boat_id=<?= (int)$boat->id ?>" class="btn btn-outline btn-sm"><?= __('add_first_equipment') ?></a>
        </div>
    <?php else: ?>
        <?php if (count($presentCategories) > 1): ?>
            <div class="boat-filter-bar mb-3" id="equipmentCategoryFilter">
                <button type="button" class="boat-filter-pill active" data-category="all"><?= __('equipment_all_categories') ?></button>
                <?php foreach (\App\Models\BoatEquipment::CATEGORIES as $cat): ?>
                    <?php if (isset($presentCategories[$cat])): ?>
                        <button type="button" class="boat-filter-pill" data-category="<?= htmlspecialchars($cat) ?>">
                            <?= htmlspecialchars(__('eq_cat_' . $cat)) ?>
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <div class="equipment-grid" id="equipmentGrid">
            <?php foreach ($equipmentList as $eq): ?>
                <?php
                    $expiryAlert = $eq->getExpiryAlert();
                    $serviceAlert = $eq->getServiceAlert();
                    $brandModel = trim(($eq->brand ?? '') . ' ' . ($eq->model ?? ''));
                ?>
                <article class="glass-card equipment-card" data-category="<?= htmlspecialchars($eq->category) ?>">
                    <div class="equipment-card-header">
                        <div class="equipment-card-title-group">
                            <span class="equipment-cat-icon" aria-hidden="true"><?= $eq->getCategoryIcon() ?></span>
                            <div>
                                <h3 class="equipment-card-title">
                                    <?= htmlspecialchars($eq->name) ?>
                                    <?php if ($eq->quantity > 1): ?>
                                        <span class="equipment-qty">&times;<?= (int)$eq->quantity ?></span>
                                    <?php endif; ?>
                                </h3>
                                <div class="text-muted text-sm">
                                    <?= htmlspecialchars(__('eq_cat_' . $eq->category)) ?>
                                    <?php if ($brandModel !== ''): ?>
                                        &bull; <?= htmlspecialchars($brandModel) ?>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <a href="?route=boat_equipment_edit&id=<?= (int)$eq->id ?>" class="btn btn-outline btn-xs"><?= __('edit') ?></a>
                    </div>

                    <div class="equipment-badges">
                        <span class="badge badge-eq-status-<?= htmlspecialchars($eq->status) ?>">
                            <?= htmlspecialchars(__('eq_status_' . $eq->status)) ?>
                        </span>
                        <?php if ($expiryAlert === 'expired'): ?>
                            <span class="badge badge-eq-danger">⚠️ <?= __('eq_alert_expired') ?> (<?= htmlspecialchars($eq->expiry_date) ?>)</span>
                        <?php elseif ($expiryAlert === 'soon'): ?>
                            <span class="badge badge-eq-warn">⏳ <?= __('eq_alert_expiring_soon') ?> (<?= htmlspecialchars($eq->expiry_date) ?>)</span>
                        <?php endif; ?>
                        <?php if ($serviceAlert === 'overdue'): ?>
                            <span class="badge badge-eq-danger">🔧 <?= __('eq_alert_service_overdue') ?> (<?= htmlspecialchars($eq->next_service_date) ?>)</span>
                        <?php elseif ($serviceAlert === 'soon'): ?>
                            <span class="badge badge-eq-warn">🔧 <?= __('eq_alert_service_soon') ?> (<?= htmlspecialchars($eq->next_service_date) ?>)</span>
                        <?php endif; ?>
                        <?php if ($eq->isUnderWarranty()): ?>
                            <span class="badge badge-eq-warranty">🛡️ <?= __('eq_under_warranty') ?> (<?= htmlspecialchars($eq->warranty_end_date) ?>)</span>
                        <?php endif; ?>
                    </div>

                    <div class="equipment-meta-grid">
                        <?php if ($eq->location): ?>
                            <span class="equipment-meta-item">📍 <?= htmlspecialchars($eq->location) ?></span>
                        <?php endif; ?>
                        <?php if ($eq->serial_number): ?>
                            <span class="equipment-meta-item boat-spec-mono">S/N: <?= htmlspecialchars($eq->serial_number) ?></span>
                        <?php endif; ?>
                        <?php if ($eq->purchase_date): ?>
                            <span class="equipment-meta-item">🗓️ <?= __('equipment_bought') ?> <?= htmlspecialchars($eq->purchase_date) ?></span>
                        <?php endif; ?>
                        <?php if ($eq->purchase_price !== null): ?>
                            <span class="equipment-meta-item">💶 <?= number_format($eq->purchase_price, 2, $decPoint, ' ') ?> €<?= $eq->quantity > 1 ? ' / u.' : '' ?></span>
                        <?php endif; ?>
                        <?php if ($eq->expiry_date && $expiryAlert === null): ?>
                            <span class="equipment-meta-item">📆 <?= __('equipment_expiry_short') ?>: <?= htmlspecialchars($eq->expiry_date) ?></span>
                        <?php endif; ?>
                        <?php if ($eq->next_service_date && $serviceAlert === null): ?>
                            <span class="equipment-meta-item">🔧 <?= __('equipment_service_short') ?>: <?= htmlspecialchars($eq->next_service_date) ?></span>
                        <?php endif; ?>
                        <?php if ($eq->manual_url): ?>
                            <a href="<?= htmlspecialchars($eq->manual_url) ?>" target="_blank" rel="noopener noreferrer" class="equipment-meta-item trip-boat-link">📄 <?= __('equipment_manual_link') ?></a>
                        <?php endif; ?>
                    </div>

                    <?php if ($eq->notes): ?>
                        <p class="equipment-notes text-sm text-muted"><?= nl2br(htmlspecialchars($eq->notes)) ?></p>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>

        <?php if (count($presentCategories) > 1): ?>
            <script>
            document.addEventListener('DOMContentLoaded', function() {
                const filterBar = document.getElementById('equipmentCategoryFilter');
                const grid = document.getElementById('equipmentGrid');
                if (!filterBar || !grid) return;

                filterBar.addEventListener('click', function(e) {
                    const btn = e.target.closest('button[data-category]');
                    if (!btn) return;
                    const cat = btn.getAttribute('data-category');
                    filterBar.querySelectorAll('button[data-category]').forEach(b => b.classList.toggle('active', b === btn));
                    grid.querySelectorAll('.equipment-card').forEach(card => {
                        card.style.display = (cat === 'all' || card.getAttribute('data-category') === cat) ? '' : 'none';
                    });
                });
            });
            </script>
        <?php endif; ?>
    <?php endif; ?>
</section>

<section id="coowners" class="mt-4 mb-4">
    <h2 class="boat-section-heading"><?= __('boat_coowners_title') ?></h2>
    <div class="glass-card">
        <p class="text-muted text-sm mb-3"><?= __('boat_coowners_desc') ?></p>

        <ul class="coowners-list">
            <?php if (!empty($boatOwner)): ?>
                <li class="coowner-row">
                    <div class="coowner-info">
                        <div class="avatar-circle"><?= htmlspecialchars($avatarInitial($boatOwner->username)) ?></div>
                        <div>
                            <strong><?= htmlspecialchars($boatOwner->username) ?></strong>
                        </div>
                    </div>
                    <span class="badge badge-boat-type"><?= __('boat_owner_badge') ?></span>
                </li>
            <?php endif; ?>

            <?php foreach (($coowners ?? []) as $coowner): ?>
                <li class="coowner-row">
                    <div class="coowner-info">
                        <div class="avatar-circle coowner-avatar"><?= htmlspecialchars($avatarInitial($coowner['username'])) ?></div>
                        <div>
                            <strong><?= htmlspecialchars($coowner['username']) ?></strong>
                        </div>
                    </div>
                    <div class="d-flex align-items-center" style="gap: 0.6rem;">
                        <span class="badge badge-coowner">🤝 <?= __('coowner_badge') ?></span>
                        <?php if (!empty($isBoatOwner)): ?>
                            <form action="?route=boat_remove_coowner" method="POST" style="margin: 0;" onsubmit="return confirm('<?= addslashes(__('confirm_remove_coowner')) ?>');">
                                <?= \App\Core\Csrf::field() ?>
                                <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
                                <input type="hidden" name="user_id" value="<?= (int)$coowner['id'] ?>">
                                <button type="submit" class="btn btn-outline btn-xs" style="color: var(--error); border-color: rgba(239,68,68,0.3);"><?= __('remove') ?></button>
                            </form>
                        <?php endif; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>

        <?php if (!empty($isBoatOwner)): ?>
            <form action="?route=boat_add_coowner" method="POST" class="coowner-add-form mt-4">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
                <input type="text" name="identifier" required class="form-control glass-input" placeholder="<?= __('coowner_identifier_placeholder') ?>">
                <button type="submit" class="btn btn-primary btn-sm" style="white-space: nowrap;"><?= __('add_coowner') ?></button>
            </form>
        <?php else: ?>
            <form action="?route=boat_leave" method="POST" class="mt-4" style="text-align: right;" onsubmit="return confirm('<?= addslashes(__('confirm_leave_boat')) ?>');">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
                <button type="submit" class="btn btn-outline btn-sm" style="color: var(--error); border-color: rgba(239,68,68,0.3);"><?= __('leave_coownership') ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>

<section class="mt-4">
    <div class="dashboard-header" style="margin-bottom: 1rem;">
        <h2 class="boat-section-heading" style="margin-bottom: 0;"><?= __('boat_trips_title') ?> (<?= count($trips) ?>)</h2>
    </div>

    <?php if (!empty($unlinkedMatchingTripsCount) && $unlinkedMatchingTripsCount > 0): ?>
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
            <?php $showBoatName = false; ?>
            <?php foreach ($trips as $trip): ?>
                <?php require __DIR__ . '/partials/trip_card.php'; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>

<?php
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
