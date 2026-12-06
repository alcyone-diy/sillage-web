<?php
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

$overviewAlerts = [];
if ((int)($equipmentSummary['alerts_count'] ?? 0) > 0) {
    $cnt = (int)$equipmentSummary['alerts_count'];
    $overviewAlerts[] = [
        'icon' => '🧰',
        'text' => $cnt . ' ' . ($cnt > 1 ? __('boat_alert_equipment_plural') : __('boat_alert_equipment_singular')),
        'href' => '?route=boat&id=' . (int)$boat->id . '&tab=equipment',
    ];
}
if ((int)($provisionsSummary['alerts_count'] ?? 0) > 0) {
    $cnt = (int)$provisionsSummary['alerts_count'];
    $overviewAlerts[] = [
        'icon' => '🥫',
        'text' => $cnt . ' ' . ($cnt > 1 ? __('boat_alert_provisions_plural') : __('boat_alert_provisions_singular')),
        'href' => '?route=boat&id=' . (int)$boat->id . '&tab=provisions',
    ];
}
?>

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

<?php if (!empty($overviewAlerts)): ?>
    <div class="boat-alerts-summary glass-card mb-4">
        <div class="boat-alerts-summary-title">⚠️ <?= __('boat_alerts_summary_title') ?></div>
        <div class="boat-alerts-summary-items">
            <?php foreach ($overviewAlerts as $alert): ?>
                <a href="<?= htmlspecialchars($alert['href']) ?>" class="boat-alert-chip">
                    <span><?= $alert['icon'] ?></span>
                    <span><?= htmlspecialchars($alert['text']) ?></span>
                    <span aria-hidden="true">&rarr;</span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>
<?php endif; ?>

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
                    <?php if (!empty($coowners)): ?>
                        <span class="badge badge-coowner">🤝 <?= __('coowner_badge') ?></span>
                    <?php else: ?>
                        <span class="badge badge-boat-type"><?= __('boat_owner_badge') ?></span>
                    <?php endif; ?>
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

        <form action="?route=boat_add_coowner" method="POST" class="coowner-add-form mt-4">
            <?= \App\Core\Csrf::field() ?>
            <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
            <input type="text" name="identifier" required class="form-control glass-input" placeholder="<?= __('coowner_identifier_placeholder') ?>">
            <button type="submit" class="btn btn-primary btn-sm" style="white-space: nowrap;"><?= __('add_coowner') ?></button>
        </form>

        <?php if (!empty($coowners)): ?>
            <form action="?route=boat_leave" method="POST" class="mt-3" style="text-align: right;" onsubmit="return confirm('<?= addslashes(__('confirm_leave_boat')) ?>');">
                <?= \App\Core\Csrf::field() ?>
                <input type="hidden" name="boat_id" value="<?= (int)$boat->id ?>">
                <button type="submit" class="btn btn-outline btn-sm" style="color: var(--error); border-color: rgba(239,68,68,0.3);"><?= __('leave_coownership') ?></button>
            </form>
        <?php endif; ?>
    </div>
</section>
