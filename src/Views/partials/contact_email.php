<?php
/**
 * Admin contact email button, protected behind Cloudflare Turnstile when enabled.
 * Expects optional:
 *   $contactEmailSubject  string  Optional mailto subject (plain text)
 *   $contactEmailPrefix   string  Optional label prefix before the email (e.g. '✉️ ')
 */
$adminEmail = defined('ADMIN_EMAIL') ? trim((string)ADMIN_EMAIL) : '';
if ($adminEmail === '') {
    return;
}

$contactEmailSubject = isset($contactEmailSubject) && is_string($contactEmailSubject) ? $contactEmailSubject : '';
$contactEmailPrefix = isset($contactEmailPrefix) && is_string($contactEmailPrefix) ? $contactEmailPrefix : '';
$mailtoQuery = $contactEmailSubject !== '' ? '?subject=' . rawurlencode($contactEmailSubject) : '';
?>
<?php if (\App\Utils\Turnstile::isEnabled()): ?>
    <div id="turnstile-container" class="cf-turnstile" data-sitekey="<?= htmlspecialchars(TURNSTILE_SITE_KEY) ?>" data-callback="onTurnstileSuccess" data-theme="light"></div>
    <a href="#" id="contact-link" class="btn btn-primary" style="display: none; align-items: center; justify-content: center; gap: 0.5rem;"></a>

    <script nonce="<?= \App\Core\ContentSecurityPolicy::nonce() ?>">
        function onTurnstileSuccess(token) {
            var formData = new FormData();
            formData.append('cf-turnstile-response', token);

            fetch(<?= json_encode(BASE_URL . '/?route=api/reveal_email', JSON_UNESCAPED_SLASHES) ?>, {
                method: 'POST',
                headers: {
                    'X-CSRF-Token': window.CSRF_TOKEN
                },
                body: formData
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && data.email) {
                    var link = document.getElementById('contact-link');
                    link.href = 'mailto:' + data.email + <?= json_encode($mailtoQuery) ?>;
                    link.textContent = <?= json_encode($contactEmailPrefix) ?> + data.email;
                    link.style.display = 'inline-flex';
                    var container = document.getElementById('turnstile-container');
                    if (container) {
                        container.style.display = 'none';
                    }
                }
            });
        }
    </script>
<?php else: ?>
    <!-- Fallback if Turnstile is disabled -->
    <a href="mailto:<?= htmlspecialchars($adminEmail . $mailtoQuery) ?>" class="btn btn-primary" style="display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;">
        <?= htmlspecialchars($contactEmailPrefix . $adminEmail) ?>
    </a>
<?php endif; ?>
