<?php
/**
 * Body of the error pages (403, 404). Expects:
 *   $errorLabel, $errorTitle, $errorText  translation keys
 *   $errorRestricted                      true to draw a restricted area on the chart
 */
?>
<section class="error-page" aria-labelledby="error-heading">
    <!-- Decorative chart: the boat off the mapped waters (404) or stopped at a restricted area (403).
         Inline so its colors follow the theme variables (classes styled in style.css). -->
    <svg class="error-chart" viewBox="0 0 480 220" aria-hidden="true" focusable="false">
        <!-- Meridians and parallels -->
        <path class="error-chart-grid" d="M0 55H480M0 110H480M0 165H480M80 0V220M160 0V220M240 0V220M320 0V220M400 0V220"/>

        <!-- Compass rose -->
        <g transform="translate(410 58)">
            <circle class="error-chart-ring" r="30"/>
            <path class="error-chart-north" d="M0 -38 7 0H-7Z"/>
            <path class="error-chart-south" d="M0 38 7 0H-7Z"/>
        </g>

        <?php if ($errorRestricted): ?>
        <!-- Restricted area, outlined as on a nautical chart, with a no-entry mark -->
        <g transform="translate(392 156)">
            <circle class="error-chart-zone" r="52"/>
            <circle class="error-chart-noentry" r="16"/>
            <path class="error-chart-noentry-bar" d="M-9 -3H9V3H-9Z"/>
        </g>
        <?php endif; ?>

        <!-- The voyage moves slightly left to stop short of the restricted area -->
        <g<?= $errorRestricted ? ' transform="translate(-12 0)"' : '' ?>>
            <!-- Course sailed so far, then the boat -->
            <path class="error-chart-track" d="M20 200C90 195 80 120 150 130S200 175 248 160"/>
            <circle class="error-chart-start" cx="20" cy="200" r="5"/>
            <!-- Heading right, away from its track: jib ahead of the mast (right), mainsail astern (left) -->
            <g class="error-chart-boat">
                <path class="error-chart-mainsail" d="M294 72V148H254Z"/>
                <path class="error-chart-jib" d="M300 88V148H328Z"/>
                <path class="error-chart-hull" d="M246 154H334L316 170H262Z"/>
            </g>

            <!-- Sea -->
            <path class="error-chart-wave" d="M232 182q12 -8 24 0t24 0t24 0t24 0t24 0"/>
            <path class="error-chart-wave" d="M262 196q12 -8 24 0t24 0t24 0"/>
        </g>
    </svg>

    <p class="error-code"><?= __($errorLabel) ?></p>
    <h1 id="error-heading"><?= __($errorTitle) ?></h1>
    <p class="error-text text-muted"><?= __($errorText) ?></p>

    <div class="error-actions">
        <a href="<?= BASE_URL ?>/" class="btn btn-primary"><?= __('back_to_home') ?></a>
        <a href="<?= BASE_URL ?>/app" class="btn btn-outline"><?= __('app_nav_support') ?></a>
    </div>
</section>
