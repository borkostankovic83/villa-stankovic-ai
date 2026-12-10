<?php

require __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin-password-reset.php';

admin_start_session();
if (!admin_reset_local_capture_enabled()) {
    http_response_code(404);
    exit;
}
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST' && admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    unset($_SESSION['local_reset_messages']);
    header('Location: local-reset-inbox.php', true, 303);
    exit;
}
$messages = is_array($_SESSION['local_reset_messages'] ?? null) ? array_reverse($_SESSION['local_reset_messages']) : [];
?>
<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Local test inbox | Villa Stankovic Admin</title><link rel="stylesheet" href="../assets/css/site.css"><link rel="stylesheet" href="../assets/css/admin.css"></head>
<body class="admin-login-body"><main class="admin-login"><section class="admin-login__card">
    <p class="eyebrow">Local testing only</p><h1>Test inbox</h1><p>Messages stay in this browser session and are not emailed. Links expire after 30 minutes.</p>
    <?php if ($messages === []): ?><p>No reset messages in this session.</p><?php else: ?>
        <?php foreach ($messages as $message): ?><div class="admin-alert"><p>To: <?= e((string) $message['email']) ?></p><a href="<?= e((string) $message['url']) ?>">Open password reset link</a></div><?php endforeach; ?>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><button class="admin-booking-action" type="submit">Clear test inbox</button></form>
    <?php endif; ?>
    <a class="admin-login__back" href="forgot-password.php">Back to password recovery</a>
</section></main></body></html>
