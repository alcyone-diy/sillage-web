<?php
$pageTitle = __('error_403') . ' - ' . __('site_title');
ob_start();

$errorLabel = 'error_403';
$errorTitle = 'access_denied_title';
$errorText = 'access_denied_desc';
$errorRestricted = true;
require __DIR__ . '/partials/error_page.php';

$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
