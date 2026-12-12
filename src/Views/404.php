<?php
$pageTitle = __('error_404') . ' - ' . __('site_title');
ob_start();

$errorLabel = 'error_404';
$errorTitle = 'page_not_found';
$errorText = 'page_not_found_desc';
$errorRestricted = false;
require __DIR__ . '/partials/error_page.php';

$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
