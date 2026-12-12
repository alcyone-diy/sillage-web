<?php
$isEdit = isset($trip) && $trip;
$pageTitle = $isEdit ? __('edit_trip') . ' - ' . __('site_title') : __('log_a_trip') . ' - ' . __('site_title');
ob_start();
?>
<style>
/* Hover effect in CSS rather than onmouseover/onmouseout: the CSP refuses inline event handlers */
button.remove-link {
    background: transparent;
    border: none;
    color: #dc3545;
    cursor: pointer;
    padding: 0.5rem;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    transition: background 0.2s, opacity 0.2s;
    opacity: 0.7;
    flex-shrink: 0;
}
button.remove-link:hover {
    background: rgba(220, 53, 69, 0.1);
    opacity: 1;
}
.link-entry {
    transition: all 0.2s ease;
    border-radius: 8px;
    padding: 0.5rem;
    margin-left: -0.5rem;
    margin-right: -0.5rem;
    width: calc(100% + 1rem);
}
.link-entry:has(.remove-link:hover) {
    background-color: rgba(220, 53, 69, 0.04);
}
.link-entry:has(.remove-link:hover) .glass-input {
    border-color: rgba(220, 53, 69, 0.4) !important;
    box-shadow: 0 4px 6px -1px rgba(220, 53, 69, 0.1);
}
.link-entry:has(.remove-link:hover) input {
    color: #dc3545;
}
/* Fix focus ring for combined input bubble */
.link-entry .glass-input:has(.link-field-inner:focus) {
    border-color: var(--accent-primary);
    box-shadow: 0 0 0 3px var(--accent-glow);
}
.link-entry .link-field-inner:focus {
    outline: none !important;
    box-shadow: none !important;
}
@media (max-width: 768px) {
    .link-entry .glass-input {
        flex-direction: column;
    }
    .link-entry .glass-input > div {
        width: 100% !important;
        height: 1px;
        margin: 0 !important;
    }
}
.autocomplete-wrapper {
    position: relative;
}
.autocomplete-dropdown {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    margin-top: 0.25rem;
    background: var(--bg-glass);
    border: 1px solid var(--border-glass);
    border-radius: var(--radius-md, 8px);
    box-shadow: var(--shadow-glass);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    z-index: 1000;
    max-height: 200px;
    overflow-y: auto;
    display: none;
}
.autocomplete-dropdown.show {
    display: block;
}
.autocomplete-item {
    padding: 0.75rem 1rem;
    cursor: pointer;
    transition: background 0.2s;
    color: var(--text-primary);
    border-bottom: 1px solid rgba(0,0,0,0.05);
}
.autocomplete-item:last-child {
    border-bottom: none;
}
.autocomplete-item:hover, .autocomplete-item.active {
    background: var(--bg-glass-hover);
    color: var(--accent-primary);
}
</style>

<div class="form-container">
    <div class="glass-card mb-4" style="text-align: center;">
        <h2 style="margin-bottom: 0; font-size: 2rem; font-weight: 700;"><?= $isEdit ? __('edit_trip') : __('log_a_trip') ?></h2>
    </div>
    
    <form action="?route=<?= $isEdit ? 'edit_trip' : 'create_trip' ?>" method="POST" enctype="multipart/form-data" class="main-form">
        <?= \App\Core\Csrf::field() ?>
        <?php if ($isEdit): ?>
            <input type="hidden" name="trip_id" value="<?= $trip->id ?>">
        <?php endif; ?>
        
        <div class="form-section glass-card mb-4">
            <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.5rem; border-bottom: 1px solid rgba(0,0,0,0.05);"><?= __('general_details') ?></h3>
            
            <div class="form-group">
                <label for="title"><?= __('trip_title') ?> <span class="required">*</span></label>
                <input type="text" id="title" name="title" required class="form-control glass-input" placeholder="<?= __('title_placeholder') ?>" value="<?= $isEdit ? htmlspecialchars($trip->title) : '' ?>">
            </div>
            
            <?php
                $hasOwnedBoats = isset($userBoats) && !empty($userBoats);
                $candidateBoatId = $isEdit ? $trip->boat_id : ($preselectedBoatId ?? null);
                $selectedBoatId = null;
                if ($hasOwnedBoats && $candidateBoatId !== null) {
                    foreach ($userBoats as $ownedBoat) {
                        if ((int)$ownedBoat->id === (int)$candidateBoatId) {
                            $selectedBoatId = (int)$ownedBoat->id;
                            break;
                        }
                    }
                }
            ?>
            <?php if ($hasOwnedBoats): ?>
            <div class="form-group">
                <label for="boat_id"><?= __('boat') ?></label>
                <select id="boat_id" name="boat_id" class="form-control glass-input">
                    <option value=""><?= __('boat_other_or_borrowed') ?></option>
                    <?php foreach ($userBoats as $ownedBoat): ?>
                        <?php
                            $boatLabel = $ownedBoat->getTypeIcon() . ' ' . $ownedBoat->name;
                            $sub = $ownedBoat->getDisplaySubtitle();
                            if ($sub !== '') {
                                $boatLabel .= ' (' . $sub . ')';
                            }
                        ?>
                        <option value="<?= (int)$ownedBoat->id ?>" <?= ($selectedBoatId === (int)$ownedBoat->id) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($boatLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="form-group" id="boatNameGroup" <?= ($hasOwnedBoats && $selectedBoatId !== null) ? 'style="display: none;"' : '' ?>>
                <label for="boat_name"><?= $hasOwnedBoats ? __('boat_other_name') : __('boat_name') ?></label>
                <div class="autocomplete-wrapper">
                    <input type="text" id="boat_name" name="boat_name" class="form-control glass-input" placeholder="<?= __('boat_other_placeholder') ?>" value="<?= ($isEdit && $selectedBoatId === null) ? htmlspecialchars($trip->boat_name ?? '') : '' ?>" autocomplete="off">
                    <?php if (isset($previousBoatNames) && !empty($previousBoatNames)): ?>
                    <div class="autocomplete-dropdown" id="boatNameDropdown">
                        <?php foreach ($previousBoatNames as $name): ?>
                            <div class="autocomplete-item" data-value="<?= htmlspecialchars($name) ?>">
                                <?= htmlspecialchars($name) ?>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
                <?php if (!$hasOwnedBoats): ?>
                    <p class="text-muted text-sm mt-2" style="margin-bottom: 0;">
                        <?= __('boat_own_hint') ?> <a href="?route=create_boat"><?= __('boat_own_hint_link') ?></a>
                    </p>
                <?php endif; ?>
            </div>
            
            <?php $isSkipperChecked = $isEdit ? ($viewerIsSkipper ?? $trip->isSkipper()) : true; ?>
            <div class="form-group mb-3">
                <label style="display: inline-flex !important; align-items: center; gap: 0.55rem; cursor: pointer; user-select: none; font-weight: 600; margin-bottom: 0;">
                    <input type="checkbox" id="is_skipper" name="is_skipper" value="1" <?= $isSkipperChecked ? 'checked' : '' ?> style="width: 1.15rem; height: 1.15rem; accent-color: var(--accent-primary); cursor: pointer; margin: 0;">
                    <span>🧑‍✈️ <?= __('is_skipper') ?></span>
                </label>
            </div>
            
            <div class="form-group">
                <label for="comment"><?= __('captains_log') ?></label>
                <textarea id="comment" name="comment" rows="5" class="form-control glass-input" placeholder="<?= __('comment_placeholder') ?>"><?= $isEdit ? htmlspecialchars($trip->comment ?? '') : '' ?></textarea>
            </div>
        </div>

        <div class="form-section glass-card mb-4">
            <h3 style="margin-bottom: 0.4rem; padding-bottom: 0.5rem; border-bottom: 1px solid rgba(0,0,0,0.05);">👥 <?= __('trip_crew_section_title') ?></h3>
            <p class="text-muted text-sm mb-3"><?= __('trip_crew_section_desc') ?></p>

            <?php if (!empty($suggestedCoowners)): ?>
                <div class="crew-suggestions mb-3" id="crewSuggestions">
                    <span class="text-muted text-sm"><?= __('trip_crew_quick_add') ?></span>
                    <?php foreach ($suggestedCoowners as $co): ?>
                        <button type="button" class="boat-filter-pill js-quick-add-crew" data-crew-user-id="<?= (int)$co['id'] ?>" data-crew-name="<?= htmlspecialchars($co['username']) ?>">+ ⚓ <?= htmlspecialchars($co['username']) ?></button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>

            <div id="crewContainer">
                <?php foreach (($existingCrew ?? []) as $member): ?>
                    <div class="crew-entry mb-2" data-crew-type="<?= $member->isLinkedUser() ? 'sillage' : 'guest' ?>"<?= $member->isLinkedUser() ? ' data-crew-user-id="' . (int)$member->user_id . '"' : '' ?>>
                        <input type="hidden" name="crew_type[]" value="<?= $member->isLinkedUser() ? 'sillage' : 'guest' ?>">
                        <input type="hidden" name="crew_user_id[]" value="<?= $member->isLinkedUser() ? (int)$member->user_id : '' ?>">
                        <span class="badge crew-type-badge <?= $member->isLinkedUser() ? 'badge-coowner' : 'badge-crew' ?>" title="<?= htmlspecialchars($member->isLinkedUser() ? __('trip_crew_sillage_account') : __('trip_crew_badge_guest')) ?>">
                            <?= $member->isLinkedUser() ? '⚓ ' . __('trip_crew_badge_sillage') : '👤 ' . __('trip_crew_badge_guest') ?>
                        </span>
                        <select name="crew_role[]" class="form-control glass-input crew-role-select">
                            <option value="crew" <?= !$member->isSkipper() ? 'selected' : '' ?>>👥 <?= __('crew_member') ?></option>
                            <option value="skipper" <?= $member->isSkipper() ? 'selected' : '' ?>>🧑‍✈️ <?= __('is_skipper') ?></option>
                        </select>
                        <?php if ($member->isLinkedUser()): ?>
                            <input type="text" name="crew_name[]" readonly class="form-control glass-input flex-grow-1" value="<?= htmlspecialchars($member->name) ?>">
                        <?php else: ?>
                            <input type="text" name="crew_name[]" class="form-control glass-input flex-grow-1" placeholder="<?= __('trip_crew_guest_placeholder') ?>" value="<?= htmlspecialchars($member->name) ?>">
                            <button type="button" class="btn-icon remove-crew" style="background: transparent; border: none; color: #dc3545; cursor: pointer; padding: 0.4rem; font-size: 1.25rem; line-height: 1;" title="<?= __('remove') ?>">&times;</button>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            </div>

            <?php if (!empty($pendingCrewInvitations)): ?>
                <div class="crew-pending mt-2 mb-2">
                    <span class="text-muted text-sm"><?= __('trip_crew_pending_title') ?></span>
                    <ul class="coowners-list mt-1">
                        <?php foreach ($pendingCrewInvitations as $invitation): ?>
                            <li class="coowner-row coowner-row-pending">
                                <div>
                                    <strong><?= htmlspecialchars((string)$invitation->invitee_username) ?></strong>
                                    <span class="text-muted text-sm">· <?= $invitation->role === 'skipper' ? __('is_skipper') : __('crew_member') ?></span>
                                </div>
                                <div class="d-flex align-items-center" style="gap: 0.5rem;">
                                    <span class="badge badge-pending">⏳ <?= __('invitation_pending_badge') ?></span>
                                    <button type="submit" form="cancelInvitation<?= (int)$invitation->id ?>" class="btn btn-outline btn-sm"><?= __('invitation_cancel') ?></button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="crew-add-actions mt-2">
                <button type="button" id="addSillageCrewBtn" class="btn btn-outline" style="font-size: 0.9rem; padding: 0.5rem 1rem;"><?= __('trip_crew_add_sillage_btn') ?></button>
                <button type="button" id="addGuestCrewBtn" class="btn btn-outline" style="font-size: 0.9rem; padding: 0.5rem 1rem;"><?= __('trip_crew_add_guest_btn') ?></button>
            </div>
        </div>
        
        <div class="form-section glass-card mb-4">
            <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.5rem; border-bottom: 1px solid rgba(0,0,0,0.05);"><?= __('useful_links') ?></h3>
            
            <div id="linksContainer">
                <?php if ($isEdit && !empty($existingLinks)): ?>
                    <?php foreach ($existingLinks as $link): ?>
                        <div class="link-entry d-flex mb-3" style="gap: 1rem; align-items: center;">
                            <div class="glass-input d-flex flex-grow-1" style="padding: 0; overflow: hidden; align-items: stretch; border-radius: var(--radius-md, 8px);">
                                <input type="text" name="links_label[]" class="form-control flex-grow-1 link-field-inner" placeholder="<?= __('link_label') ?>" value="<?= htmlspecialchars($link->label ?? '') ?>" style="border: none; border-radius: 0; background: transparent; box-shadow: none;">
                                <div style="width: 1px; background: rgba(0,0,0,0.1); margin: 0.5rem 0;"></div>
                                <input type="url" name="links_url[]" class="form-control flex-grow-1 link-field-inner" placeholder="<?= __('link_url') ?>" value="<?= htmlspecialchars($link->url) ?>" required style="border: none; border-radius: 0; background: transparent; box-shadow: none;">
                            </div>
                            <button type="button" class="btn-icon remove-link" title="<?= __('remove_link') ?>">
                                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="pointer-events: none;"><path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path></svg>
                            </button>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
            
            <button type="button" id="addLinkBtn" class="btn btn-outline mt-2" style="font-size: 0.9rem; padding: 0.5rem 1rem;"><?= __('add_link') ?></button>
        </div>
        
        <div class="form-section glass-card mb-4">
            <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.5rem; border-bottom: 1px solid rgba(0,0,0,0.05);"><?= __('tracks_gpx') ?></h3>
            
            <?php if ($isEdit && !empty($existingSteps)): ?>
                <div class="existing-tracks mb-4">
                    <p class="text-sm"><strong><?= __('existing_tracks') ?></strong></p>
                    <ul class="file-list mt-2" id="existingTracksList">
                        <?php foreach ($existingSteps as $step): ?>
                            <li class="file-list-item glass" id="step-<?= $step->id ?>">
                                <span class="file-name"><?= htmlspecialchars($step->title) ?></span>
                                <div class="file-item-actions">
                                    <a href="?route=download_gpx&step_id=<?= (int)$step->id ?>" download class="download-file" title="<?= htmlspecialchars(__('download_gpx')) ?>" aria-label="<?= htmlspecialchars(__('download_gpx')) ?>">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="7 10 12 15 17 10"/><line x1="12" y1="15" x2="12" y2="3"/></svg>
                                    </a>
                                    <button type="button" class="remove-file delete-existing-track" data-id="<?= $step->id ?>" title="<?= htmlspecialchars(__('delete_track')) ?>">&times;</button>
                                </div>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            
            <?php
            // Effective limits (application caps and server settings); app.js checks them before
            // sending, so an oversized selection is explained instead of failing on the server
            $uploadLimits = \App\Services\UploadLimits::current();
            $uploadFileMb = \App\Services\UploadLimits::formatMegabytes($uploadLimits['file_bytes']);
            $uploadTotalMb = \App\Services\UploadLimits::formatMegabytes($uploadLimits['total_bytes']);
            ?>
            <p class="text-muted text-sm mb-2"><?= __('upload_help') ?> <?= htmlspecialchars(sprintf(__('upload_limits_hint'), $uploadLimits['files'], $uploadFileMb, $uploadTotalMb)) ?></p>
            
            <div class="form-group">
                <div class="file-upload-wrapper glass-input" id="dropZone">
                    <input type="file" id="gpx_files" name="gpx_files[]" multiple accept=".gpx" class="file-input"
                        data-max-files="<?= (int)$uploadLimits['files'] ?>"
                        data-max-file-bytes="<?= (int)$uploadLimits['file_bytes'] ?>"
                        data-max-total-bytes="<?= (int)$uploadLimits['total_bytes'] ?>"
                        data-msg-too-many="<?= htmlspecialchars(sprintf(__('upload_too_many'), $uploadLimits['files'])) ?>"
                        data-msg-file-too-big="<?= htmlspecialchars(sprintf(__('upload_files_too_big'), $uploadFileMb)) ?>"
                        data-msg-total-too-big="<?= htmlspecialchars(sprintf(__('upload_total_too_big'), $uploadTotalMb)) ?>">
                    <div class="file-upload-display">
                        <span class="file-icon">📁</span>
                        <span class="file-text"><?= $isEdit ? __('choose_more_files') : __('choose_files') ?></span>
                    </div>
                </div>
                <ul id="fileList" class="file-list mt-2"></ul>
                <div class="alert alert-danger alert-permanent mt-2 upload-warning" role="alert" hidden></div>
            </div>
        </div>
        
        <div class="form-section glass-card mb-4">
            <h3 style="margin-bottom: 1.5rem; padding-bottom: 0.5rem; border-bottom: 1px solid rgba(0,0,0,0.05);"><?= __('privacy') ?></h3>
            <?php
            // Only the creator (or any member once the creator is gone) can make an existing trip
            // more visible; everyone can make it more private. Enforced server-side as well.
            $visibilityRank = ['private' => 0, 'unlisted' => 1, 'public' => 2];
            $currentVisibility = $isEdit ? $trip->visibility : 'private';
            $widenLocked = $isEdit && isset($canWidenVisibility) && !$canWidenVisibility;
            $visibilityLocked = static fn(string $choice): bool => $widenLocked && $visibilityRank[$choice] > $visibilityRank[$currentVisibility];
            ?>
            <?php if ($widenLocked): ?>
                <p class="text-muted text-sm mb-3">🔒 <?= __('visibility_widen_restricted') ?></p>
            <?php endif; ?>
            <div class="radio-group">
                <label class="radio-label">
                    <input type="radio" name="visibility" value="private" <?= (!$isEdit || $trip->visibility === 'private') ? 'checked' : '' ?>>
                    <div class="radio-content">
                        <strong><?= __('private') ?></strong>
                        <span class="text-sm"><?= __('private_desc') ?></span>
                    </div>
                </label>
                <label class="radio-label">
                    <input type="radio" name="visibility" value="unlisted" <?= ($isEdit && $trip->visibility === 'unlisted') ? 'checked' : '' ?> <?= $visibilityLocked('unlisted') ? 'disabled' : '' ?>>
                    <div class="radio-content">
                        <strong><?= __('unlisted') ?></strong>
                        <span class="text-sm"><?= __('unlisted_desc') ?></span>
                    </div>
                </label>
                <label class="radio-label">
                    <input type="radio" name="visibility" value="public" <?= ($isEdit && $trip->visibility === 'public') ? 'checked' : '' ?> <?= $visibilityLocked('public') ? 'disabled' : '' ?>>
                    <div class="radio-content">
                        <strong><?= __('public') ?></strong>
                        <span class="text-sm"><?= __('public_desc') ?></span>
                    </div>
                </label>
            </div>
        </div>
        
        <div class="form-actions glass-card" style="display: flex; justify-content: flex-end; gap: 1rem; align-items: center;">
            <a href="<?= $isEdit ? '?route=trip&id=' . $trip->id : '?route=dashboard' ?>" class="btn btn-outline"><?= __('cancel') ?></a>
            <button type="submit" class="btn btn-primary" style="margin: 0;"><?= $isEdit ? __('save_changes') : __('save_trip') ?></button>
        </div>
    </form>

    <?php foreach (($pendingCrewInvitations ?? []) as $invitation): ?>
    <form id="cancelInvitation<?= (int)$invitation->id ?>" action="?route=invitation_cancel" method="POST" hidden>
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="invitation_id" value="<?= (int)$invitation->id ?>">
    </form>
    <?php endforeach; ?>
    
    <?php if ($isEdit && !empty($canDeleteTrip)): ?>
    <form action="?route=delete_trip" method="POST" style="margin-top: 1rem; text-align: center;" data-confirm="<?= htmlspecialchars(__('confirm_delete_trip'), ENT_QUOTES, 'UTF-8') ?>">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="trip_id" value="<?= $trip->id ?>">
        <button type="submit" class="btn" style="background: transparent; color: #dc3545; text-decoration: underline; border: none; padding: 0; cursor: pointer;"><?= __('delete_trip') ?></button>
    </form>
    <?php elseif ($isEdit && !empty($canLeaveTrip)): ?>
    <form action="?route=leave_trip" method="POST" style="margin-top: 1rem; text-align: center;" data-confirm="<?= htmlspecialchars(__('confirm_leave_trip'), ENT_QUOTES, 'UTF-8') ?>">
        <?= \App\Core\Csrf::field() ?>
        <input type="hidden" name="trip_id" value="<?= $trip->id ?>">
        <button type="submit" class="btn" style="background: transparent; color: #dc3545; text-decoration: underline; border: none; padding: 0; cursor: pointer;"><?= __('leave_trip') ?></button>
    </form>
    <?php endif; ?>
</div>

<?php
// Interpolated into HTML attributes of the JS templates below: HTML-escape them (translations hold no backtick)
$linkUrlPlaceholder = htmlspecialchars(__('link_url'), ENT_QUOTES, 'UTF-8');
$linkLabelPlaceholder = htmlspecialchars(__('link_label'), ENT_QUOTES, 'UTF-8');
$removeLinkPlaceholder = htmlspecialchars(__('remove_link'), ENT_QUOTES, 'UTF-8');
$crewEmailPlaceholderJs = json_encode(__('trip_crew_email_placeholder'), JSON_UNESCAPED_UNICODE);
$crewGuestPlaceholderJs = json_encode(__('trip_crew_guest_placeholder'), JSON_UNESCAPED_UNICODE);
$crewBadgeSillageJs = json_encode(__('trip_crew_badge_sillage'), JSON_UNESCAPED_UNICODE);
$crewBadgeGuestJs = json_encode(__('trip_crew_badge_guest'), JSON_UNESCAPED_UNICODE);
$crewRoleLabelJs = json_encode(__('crew_member'), JSON_UNESCAPED_UNICODE);
$initialVisibilityJs = json_encode($isEdit ? $trip->visibility : 'private');
$confirmPublicJs = json_encode(__('confirm_make_public'), JSON_UNESCAPED_UNICODE);
$skipperRoleLabelJs = json_encode(__('is_skipper'), JSON_UNESCAPED_UNICODE);
$removeLabelJs = json_encode(__('remove'), JSON_UNESCAPED_UNICODE);
// Nonce read into a variable because heredocs cannot call static methods
$cspNonce = \App\Core\ContentSecurityPolicy::nonce();
$extraJs = <<<JS
<script nonce="{$cspNonce}">
document.addEventListener('DOMContentLoaded', function() {
    // Publishing cannot be undone (people may already have seen the track): ask first, but only
    // when this save newly makes the trip public. Native dialog, like the data-confirm forms.
    const tripForm = document.querySelector('form.main-form');
    const initialVisibility = {$initialVisibilityJs};
    if (tripForm) {
        tripForm.addEventListener('submit', function(e) {
            const chosen = tripForm.querySelector('input[name="visibility"]:checked');
            if (chosen && chosen.value === 'public' && initialVisibility !== 'public' && !window.confirm({$confirmPublicJs})) {
                e.preventDefault();
            }
        });
    }

    const crewContainer = document.getElementById('crewContainer');
    const addSillageCrewBtn = document.getElementById('addSillageCrewBtn');
    const addGuestCrewBtn = document.getElementById('addGuestCrewBtn');
    const crewI18n = {
        emailPlaceholder: {$crewEmailPlaceholderJs},
        guestPlaceholder: {$crewGuestPlaceholderJs},
        badgeSillage: {$crewBadgeSillageJs},
        badgeGuest: {$crewBadgeGuestJs},
        crew: {$crewRoleLabelJs},
        skipper: {$skipperRoleLabelJs},
        remove: {$removeLabelJs},
    };

    function appendCrewRow(type = 'guest', prefillName = '', prefillRole = 'crew', prefillUserId = '') {
        if (!crewContainer) return;
        const isSillage = (type === 'sillage');
        const hasUserId = isSillage && String(prefillUserId) !== '';

        const div = document.createElement('div');
        div.className = 'crew-entry mb-2';
        div.dataset.crewType = isSillage ? 'sillage' : 'guest';
        if (hasUserId) {
            div.dataset.crewUserId = String(prefillUserId);
        }

        const typeInput = document.createElement('input');
        typeInput.type = 'hidden';
        typeInput.name = 'crew_type[]';
        typeInput.value = isSillage ? 'sillage' : 'guest';

        const uidInput = document.createElement('input');
        uidInput.type = 'hidden';
        uidInput.name = 'crew_user_id[]';
        uidInput.value = hasUserId ? String(prefillUserId) : '';

        const badge = document.createElement('span');
        badge.className = 'badge crew-type-badge ' + (isSillage ? 'badge-coowner' : 'badge-crew');
        badge.textContent = (isSillage ? '⚓ ' + crewI18n.badgeSillage : '👤 ' + crewI18n.badgeGuest);

        const select = document.createElement('select');
        select.name = 'crew_role[]';
        select.className = 'form-control glass-input crew-role-select';

        const optCrew = document.createElement('option');
        optCrew.value = 'crew';
        optCrew.textContent = '👥 ' + crewI18n.crew;
        optCrew.selected = prefillRole !== 'skipper';

        const optSkipper = document.createElement('option');
        optSkipper.value = 'skipper';
        optSkipper.textContent = '🧑‍✈️ ' + crewI18n.skipper;
        optSkipper.selected = prefillRole === 'skipper';

        select.appendChild(optCrew);
        select.appendChild(optSkipper);

        const input = document.createElement('input');
        input.type = (isSillage && !hasUserId) ? 'email' : 'text';
        input.name = 'crew_name[]';
        input.className = 'form-control glass-input flex-grow-1';
        input.placeholder = isSillage ? crewI18n.emailPlaceholder : crewI18n.guestPlaceholder;
        if (prefillName) input.value = prefillName;
        if (hasUserId) input.readOnly = true;

        const rmBtn = document.createElement('button');
        rmBtn.type = 'button';
        rmBtn.className = 'btn-icon remove-crew';
        rmBtn.style.cssText = 'background: transparent; border: none; color: #dc3545; cursor: pointer; padding: 0.4rem; font-size: 1.25rem; line-height: 1;';
        rmBtn.title = crewI18n.remove;
        rmBtn.innerHTML = '&times;';

        div.appendChild(typeInput);
        div.appendChild(uidInput);
        div.appendChild(badge);
        div.appendChild(select);
        div.appendChild(input);
        div.appendChild(rmBtn);
        crewContainer.appendChild(div);
        if (!prefillName) {
            input.focus();
        }
    }

    if (addSillageCrewBtn) {
        addSillageCrewBtn.addEventListener('click', function() {
            appendCrewRow('sillage', '', 'crew', '');
        });
    }

    if (addGuestCrewBtn) {
        addGuestCrewBtn.addEventListener('click', function() {
            appendCrewRow('guest', '', 'crew', '');
        });
    }

    if (crewContainer) {
        crewContainer.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-crew')) {
                e.target.closest('.crew-entry').remove();
            }
        });
    }

    document.querySelectorAll('.js-quick-add-crew').forEach(btn => {
        btn.addEventListener('click', function() {
            const uid = this.getAttribute('data-crew-user-id') || '';
            const name = this.getAttribute('data-crew-name') || '';
            if (!uid || !name || !crewContainer) return;
            const existing = Array.from(crewContainer.querySelectorAll('.crew-entry[data-crew-user-id]'))
                .some(row => row.dataset.crewUserId === uid);
            if (!existing) {
                appendCrewRow('sillage', name, 'crew', uid);
            }
        });
    });

    const linksContainer = document.getElementById('linksContainer');
    const addLinkBtn = document.getElementById('addLinkBtn');
    
    if (addLinkBtn) {
        addLinkBtn.addEventListener('click', function() {
            const div = document.createElement('div');
            div.className = 'link-entry d-flex mb-3';
            div.style.gap = '1rem';
            div.style.alignItems = 'center';
            
            div.innerHTML = `
                <div class="glass-input d-flex flex-grow-1" style="padding: 0; overflow: hidden; align-items: stretch; border-radius: var(--radius-md, 8px);">
                    <input type="text" name="links_label[]" class="form-control flex-grow-1 link-field-inner" placeholder="{$linkLabelPlaceholder}" style="border: none; border-radius: 0; background: transparent; box-shadow: none;">
                    <div style="width: 1px; background: rgba(0,0,0,0.1); margin: 0.5rem 0;"></div>
                    <input type="url" name="links_url[]" class="form-control flex-grow-1 link-field-inner" placeholder="{$linkUrlPlaceholder}" required style="border: none; border-radius: 0; background: transparent; box-shadow: none;">
                </div>
                <button type="button" class="btn-icon remove-link" title="{$removeLinkPlaceholder}">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" style="pointer-events: none;"><path d="M3 6h18"></path><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"></path><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"></path></svg>
                </button>
            `;
            
            linksContainer.appendChild(div);
        });
    }
    
    if (linksContainer) {
        linksContainer.addEventListener('click', function(e) {
            if (e.target.classList.contains('remove-link')) {
                e.target.closest('.link-entry').remove();
            }
        });
    }

    const boatSelect = document.getElementById('boat_id');
    const boatNameGroup = document.getElementById('boatNameGroup');
    if (boatSelect && boatNameGroup) {
        const syncBoatInputVisibility = function() {
            if (boatSelect.value === '') {
                boatNameGroup.style.display = '';
            } else {
                boatNameGroup.style.display = 'none';
            }
        };
        boatSelect.addEventListener('change', syncBoatInputVisibility);
        syncBoatInputVisibility();
    }

    const boatNameInput = document.getElementById('boat_name');
    const boatNameDropdown = document.getElementById('boatNameDropdown');
    
    if (boatNameInput && boatNameDropdown) {
        const items = boatNameDropdown.querySelectorAll('.autocomplete-item');
        
        boatNameInput.addEventListener('focus', function() {
            boatNameDropdown.classList.add('show');
            filterDropdown();
        });
        
        boatNameInput.addEventListener('input', function() {
            boatNameDropdown.classList.add('show');
            filterDropdown();
        });
        
        function filterDropdown() {
            const val = boatNameInput.value.toLowerCase();
            let visibleCount = 0;
            items.forEach(item => {
                const text = item.getAttribute('data-value').toLowerCase();
                if (text.includes(val)) {
                    item.style.display = 'block';
                    visibleCount++;
                } else {
                    item.style.display = 'none';
                }
            });
            if (visibleCount === 0) {
                boatNameDropdown.classList.remove('show');
            }
        }
        
        items.forEach(item => {
            item.addEventListener('click', function() {
                boatNameInput.value = this.getAttribute('data-value');
                boatNameDropdown.classList.remove('show');
                boatNameInput.focus();
            });
        });
        
        document.addEventListener('click', function(e) {
            if (!boatNameInput.contains(e.target) && !boatNameDropdown.contains(e.target)) {
                boatNameDropdown.classList.remove('show');
            }
        });
    }
});
</script>
JS;
$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
