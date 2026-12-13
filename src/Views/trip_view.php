<?php
$pageTitle = $trip->title . ' - ' . __('site_title');
$loadMapAssets = true;
$hasTripAccess = $hasTripAccess ?? (isset($_SESSION['user_id']) && $trip->hasAccess((int)$_SESSION['user_id']));
$viewerIsSkipper = $viewerIsSkipper ?? $trip->isSkipper();
ob_start();
?>

<?php if (!empty($gpxRejected)): ?>
    <div class="alert alert-danger alert-permanent mb-3">
        <?= __('gpx_rejected_title') ?>
        <ul style="margin: 0.5rem 0 0; padding-left: 1.25rem;">
            <?php foreach ($gpxRejected as $file): ?>
                <li><strong><?= htmlspecialchars($file['name']) ?></strong> : <?= htmlspecialchars(__('gpx_reason_' . $file['reason'])) ?></li>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>

<?php if (!empty($crewInvitedNames)): ?>
    <div class="alert glass-success alert-permanent mb-3">
        <?= htmlspecialchars(sprintf(__('trip_crew_invited'), implode(', ', $crewInvitedNames))) ?>
    </div>
<?php endif; ?>

<?php if (!empty($crewNotFoundEmails)): ?>
    <div class="alert alert-danger alert-permanent mb-3">
        <?= __('trip_crew_email_not_found') ?> <strong><?= htmlspecialchars(implode(', ', $crewNotFoundEmails)) ?></strong>
    </div>
<?php endif; ?>

<div class="trip-header glass-card">
    <div class="trip-header-content">
        <h1 class="trip-title"><?= htmlspecialchars($trip->title) ?></h1>
        <div class="trip-meta text-muted d-flex align-items-center" style="flex-wrap: wrap; gap: 0.5rem;">
            <?php if ($trip->boat_name): ?>
                <?php if (isset($linkedBoat) && $linkedBoat): ?>
                    <a href="?route=boat&id=<?= (int)$linkedBoat->id ?>" class="trip-boat-link"><?= $linkedBoat->getTypeIcon() ?> <?= htmlspecialchars($trip->boat_name) ?></a> &bull;
                <?php else: ?>
                    <span>⛵ <?= htmlspecialchars($trip->boat_name) ?></span> &bull; 
                <?php endif; ?>
            <?php endif; ?>
            <?php if ($trip->start_date): ?>
                <span>📅 <?= htmlspecialchars($trip->start_date) ?></span> &bull; 
            <?php endif; ?>
            <span>👁️ <?= $trip->views_count ?> <?= __('views') ?></span> &bull;
            <span><?= $viewerIsSkipper ? '🧑‍✈️ ' . __('is_skipper') : '👥 ' . __('crew_member') ?></span>
        </div>
        
        <?php if ($trip->comment): ?>
            <div class="trip-comment">
                <p><?= nl2br(htmlspecialchars($trip->comment)) ?></p>
            </div>
        <?php endif; ?>
        
        <?php if (!empty($tripCrew) && count($tripCrew) > 1): ?>
            <div class="trip-crew-bar mt-3 pt-3" style="border-top: 1px solid rgba(0,0,0,0.05);">
                <div class="d-flex align-items-center" style="flex-wrap: wrap; gap: 0.45rem;">
                    <span class="text-muted text-sm" style="font-weight: 600;"><?= __('trip_crew_label') ?> :</span>
                    <?php foreach ($tripCrew as $member): ?>
                        <span class="badge <?= $member->isSkipper() ? 'badge-skipper' : 'badge-crew' ?>" title="<?= htmlspecialchars($member->isSkipper() ? __('is_skipper') : __('crew_member')) ?>">
                            <?= $member->isSkipper() ? '🧑‍✈️' : '👥' ?> <?= htmlspecialchars($member->name) ?>
                        </span>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (!empty($links)): ?>
            <div class="trip-links mt-3 pt-3" style="border-top: 1px solid rgba(0,0,0,0.05);">
                <div class="d-flex" style="flex-wrap: wrap; gap: 0.5rem; padding-top: 0.5rem;">
                    <?php foreach ($links as $link): ?>
                        <a href="<?= htmlspecialchars($link->url) ?>" target="_blank" rel="noopener noreferrer" class="badge badge-link hover-lift" style="text-decoration: none; display: inline-flex; align-items: center; gap: 0.4rem; padding: 0.4rem 0.8rem; background: rgba(255,255,255,0.7); border: 1px solid rgba(0,0,0,0.05); color: var(--text-primary); border-radius: 20px; transition: all 0.2s; box-shadow: 0 2px 5px rgba(0,0,0,0.02);">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="opacity: 0.6;"><path d="M10 13a5 5 0 0 0 7.54.54l3-3a5 5 0 0 0-7.07-7.07l-1.72 1.71"></path><path d="M14 11a5 5 0 0 0-7.54-.54l-3 3a5 5 0 0 0 7.07 7.07l1.71-1.71"></path></svg>
                            <?= htmlspecialchars($link->label ?: parse_url($link->url, PHP_URL_HOST) ?: $link->url) ?>
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>
    </div>
    
    <?php if ($hasTripAccess): ?>
        <div class="trip-owner-actions">
            <div class="d-flex owner-actions-row" style="gap: 0.6rem; align-items: center; flex-wrap: wrap; margin-bottom: 0.5rem;">
                <span class="badge badge-<?= htmlspecialchars($trip->visibility) ?>"><?= htmlspecialchars(__($trip->visibility)) ?></span>
                <?php if (!empty($tracksData)): ?>
                    <?php if (count($tracksData) === 1): ?>
                        <a href="?route=download_gpx&step_id=<?= (int)$tracksData[0]['step_id'] ?>" download class="btn btn-outline btn-sm gpx-download-btn" title="<?= htmlspecialchars(__('download_gpx')) ?>">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                            <?= __('gpx_label') ?>
                        </a>
                    <?php else: ?>
                        <div class="gpx-download-dropdown" id="gpxDownloadDropdown">
                            <button type="button" class="btn btn-outline btn-sm gpx-download-btn" id="gpxDownloadToggle" aria-expanded="false" aria-haspopup="true" title="<?= htmlspecialchars(__('download_gpx')) ?>">
                                <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                <?= __('gpx_label') ?>
                                <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
                            </button>
                            <div class="gpx-download-menu glass" id="gpxDownloadMenu" hidden>
                                <?php if (class_exists('\ZipArchive')): ?>
                                    <a href="?route=download_gpx&trip_id=<?= (int)$trip->id ?>" download class="gpx-download-item gpx-download-all">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                        <span><?= __('download_all_gpx_zip') ?></span>
                                    </a>
                                    <div class="gpx-download-divider"></div>
                                <?php endif; ?>
                                <?php foreach ($tracksData as $idx => $td): ?>
                                    <?php
                                        $rawTitle = (string)($td['title'] ?? '');
                                        $isUuid = (bool)preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i', $rawTitle);
                                        $startTime = \App\Models\GpxTrack::projectPublicStats($td['stats'] ?? null)['start_time'];
                                        if ($isUuid && $startTime) {
                                            $displayLabel = __('track') . ' ' . ($idx + 1) . ' · ' . date('d/m/Y H:i', strtotime($startTime));
                                        } else {
                                            $displayLabel = $rawTitle . '.gpx';
                                        }
                                    ?>
                                    <a href="?route=download_gpx&step_id=<?= (int)$td['step_id'] ?>" download class="gpx-download-item" title="<?= htmlspecialchars($rawTitle . '.gpx') ?>">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/></svg>
                                        <span class="gpx-download-name"><?= htmlspecialchars($displayLabel) ?></span>
                                    </a>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
                <a href="?route=edit_trip&id=<?= $trip->id ?>" class="btn btn-outline btn-sm"><?= __('edit_trip') ?></a>
            </div>
            <?php if ($trip->visibility === 'unlisted'): ?>
                <div class="share-link-box">
                    <button class="btn btn-outline btn-sm" id="copyBtn" data-token="<?= htmlspecialchars($trip->unlisted_token) ?>"><?= __('copy_link') ?></button>
                    <button class="btn btn-outline btn-sm" id="regenerateLinkBtn" data-trip-id="<?= (int)$trip->id ?>" title="<?= htmlspecialchars(__('generate_new_link')) ?>"><?= __('regenerate') ?></button>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>



<?php if (empty($tracksData)): ?>
    <div class="empty-state glass-card mt-4">
        <p><?= __('no_tracks') ?></p>
    </div>
<?php else: ?>
    <?php
        $clientTracksData = array_map(static fn (array $td): array => [
            'stats' => \App\Models\GpxTrack::projectPublicStats($td['stats'] ?? null),
            'data' => $td['data'] ?? [],
        ], array_values($tracksData));
    ?>
    <!-- Pass tracks data to JS securely -->
    <script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
        window.TRIP_DATA = <?= json_encode($clientTracksData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        window.TRIP_LANG = {
            distance: "<?= __('distance') ?>",
            duration: "<?= __('duration') ?>",
            avgSpeed: "<?= __('avg_speed') ?>",
            maxSpeed: "<?= __('max_speed') ?>",
            overview: "<?= __('trip_overview') ?>",
            days: "<?= __('days') ?>",
            day: "<?= __('day') ?>",
            speedUnit: "<?= __('speed_unit') ?>",
            distanceUnit: "<?= __('distance_unit') ?>",
            durationUnit: "<?= __('duration_unit') ?>",
            gpsPlaceholder: <?= json_encode(__('gps_placeholder')) ?>,
            copy: <?= json_encode(__('copy')) ?>,
            copied: <?= json_encode(__('copied')) ?>
        };
    </script>
    
    <?php if (count($tracksData) > 1): ?>
        <div class="steps-panel glass-card mt-4 mb-4">
            <h3><?= __('nav_days') ?></h3>
            <ul class="steps-list d-flex flex-row" id="stepsList" style="display: flex; gap: 1rem; flex-wrap: wrap; list-style: none;">
                <!-- Populated by JS -->
            </ul>
        </div>
    <?php endif; ?>

    <div class="stats-panel glass-card mb-4 mt-4">
        <h3><?= __('trip_stats') ?></h3>
        <div id="globalStats" class="stats-grid" style="grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));">
            <!-- Populated by JS -->
        </div>
    </div>

    <div class="track-explorer-card glass-card mb-4">
        <div class="explorer-map-section">
            <div id="map" class="leaflet-map"></div>
        </div>

        <div id="gpsInfoBar" class="explorer-telemetry-bar" aria-live="polite">
            <div id="gpsTelemetryMeta" class="telemetry-meta is-empty">
                <span id="gpsDayDot" class="telemetry-day-dot" hidden></span>
                <span id="gpsDayLabel" class="telemetry-day-label"></span>
                <span id="gpsTimeSpeed" class="telemetry-time-speed"></span>
            </div>

            <div class="telemetry-gps-group">
                <div class="gps-coord-pill">
                    <svg class="gps-pin-icon" width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"/><circle cx="12" cy="10" r="3"/></svg>
                    <span id="gpsCoordsValue" class="gps-coords-value is-placeholder"><?= htmlspecialchars(__('gps_placeholder')) ?></span>
                    <button type="button" id="gpsCopyBtn" class="gps-copy-icon-btn" disabled title="<?= htmlspecialchars(__('copy_gps')) ?>" aria-label="<?= htmlspecialchars(__('copy_gps')) ?>">
                        <svg class="icon-copy" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                        <svg class="icon-check" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><polyline points="20 6 9 17 4 12"/></svg>
                    </button>
                </div>
                <div class="gps-format-toggle" role="group" aria-label="<?= htmlspecialchars(__('gps_format')) ?>">
                    <button type="button" class="gps-format-btn active" data-format="ddm" aria-pressed="true" title="<?= htmlspecialchars(__('gps_format_ddm')) ?>">DDM</button>
                    <button type="button" class="gps-format-btn" data-format="dd" aria-pressed="false" title="<?= htmlspecialchars(__('gps_format_dd')) ?>">DD</button>
                </div>
            </div>
        </div>

        <div class="explorer-chart-section">
            <h3 class="explorer-chart-title"><?= __('speed_profile') ?></h3>
            <div class="chart-wrapper">
                <canvas id="speedChart"></canvas>
            </div>
        </div>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
ob_start();
?>
<script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
// Bound here rather than with onclick="": the CSP refuses inline event handlers
document.getElementById('copyBtn')?.addEventListener('click', copyShareUrl);
document.getElementById('regenerateLinkBtn')?.addEventListener('click', function () {
    regenerateToken(parseInt(this.dataset.tripId, 10));
});

function copyShareUrl() {
    var btn = document.getElementById("copyBtn");
    if (!btn) return;
    var token = btn.getAttribute("data-token");
    var url = window.location.origin + window.location.pathname + '?route=trip&token=' + token;
    
    var showSuccess = function() {
        btn.innerText = <?= json_encode(__('copied')) ?>;
        btn.classList.add("glass-success");
        setTimeout(() => {
            btn.innerText = <?= json_encode(__('copy_link')) ?>;
            btn.classList.remove("glass-success");
        }, 2000);
    };

    var fallbackCopy = function(text) {
        var textArea = document.createElement("textarea");
        textArea.value = text;
        textArea.style.top = "0";
        textArea.style.left = "0";
        textArea.style.position = "fixed";
        document.body.appendChild(textArea);
        textArea.focus();
        textArea.select();
        try {
            document.execCommand('copy');
            showSuccess();
        } catch (err) {
            alert(<?= json_encode(__('copy_failed')) ?> + " " + text);
        }
        document.body.removeChild(textArea);
    };

    if (!navigator.clipboard) {
        fallbackCopy(url);
        return;
    }
    
    navigator.clipboard.writeText(url).then(function() {
        showSuccess();
    }).catch(function(err) {
        fallbackCopy(url);
    });
}

function regenerateToken(tripId) {
    if (!confirm(<?= json_encode(__('confirm_regenerate_link')) ?>)) {
        return;
    }
    fetch('?route=regenerate_token', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': window.CSRF_TOKEN
        },
        body: JSON.stringify({ trip_id: tripId })
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            alert(<?= json_encode(__('link_generated')) ?>);
            location.reload();
        } else {
            alert(<?= json_encode(__('error')) ?> + ' ' + data.error);
        }
    })
    .catch(err => alert(<?= json_encode(__('network_error')) ?>));
}

document.addEventListener('DOMContentLoaded', function() {
    var toggle = document.getElementById('gpxDownloadToggle');
    var menu = document.getElementById('gpxDownloadMenu');
    var container = document.getElementById('gpxDownloadDropdown');
    if (toggle && menu && container) {
        toggle.addEventListener('click', function(e) {
            e.stopPropagation();
            var isOpen = !menu.hidden;
            menu.hidden = isOpen;
            toggle.setAttribute('aria-expanded', isOpen ? 'false' : 'true');
        });
        menu.addEventListener('click', function(e) {
            if (e.target.closest('a')) {
                setTimeout(function() {
                    menu.hidden = true;
                    toggle.setAttribute('aria-expanded', 'false');
                }, 150);
            }
        });
        document.addEventListener('click', function(e) {
            if (!container.contains(e.target) && !menu.hidden) {
                menu.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape' && !menu.hidden) {
                menu.hidden = true;
                toggle.setAttribute('aria-expanded', 'false');
            }
        });
    }
});
</script>
<script src="<?= BASE_URL ?>/js/map.js?v=<?= @filemtime(PUBLIC_PATH . '/js/map.js') ?: 1 ?>"></script>
<?php
$extraJs = ob_get_clean();
require __DIR__ . '/layout.php';
?>
