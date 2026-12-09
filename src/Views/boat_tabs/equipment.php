<?php
$equipmentList = $equipmentList ?? [];
$equipmentSummary = $equipmentSummary ?? ['total_items' => 0, 'alerts_count' => 0, 'total_value' => 0.0];
$presentCategories = [];
foreach ($equipmentList as $eqItem) {
    $presentCategories[$eqItem->category] = true;
}
?>

<section id="equipment">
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
            <script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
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
