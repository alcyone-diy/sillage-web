<?php
$pageTitle = __('error_413') . ' - ' . __('site_title');
ob_start();

$errorLabel = 'error_413';
$errorTitle = 'upload_request_too_large_title';
$errorText = 'upload_request_too_large_desc';
$errorRestricted = false;
require __DIR__ . '/partials/error_page.php';

$content = ob_get_clean();
require __DIR__ . '/layout.php';
?>
