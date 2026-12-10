<?php

require __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin-password-reset.php';

admin_start_session();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$error = '';
$token = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $token = is_string($_POST['token'] ?? null) ? $_POST['token'] : '';
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Open your reset link again.';
    } elseif (!is_string($_POST['password'] ?? null) || !is_string($_POST['password_confirmation'] ?? null)) {
        $error = 'Enter and confirm your new password.';
    } else {
        try {
            admin_reset_complete(database_connection(), $token, $_POST['password'], $_POST['password_confirmation']);
            header('Location: login.php?password_changed=1', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Password reset completion failed: ' . $exception->getMessage());
            http_response_code(503);
            $error = 'Password recovery is temporarily unavailable. Please try again later.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex,nofollow">
    <title>Reset password | Villa Stankovic Admin</title><link rel="icon" href="favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="../assets/css/site.css"><link rel="stylesheet" href="../assets/css/admin.css">
    <script src="../assets/js/admin-password-reset.js" defer></script>
</head>
<body class="admin-login-body"><main class="admin-login">
    <a class="admin-login__brand" href="../index.php"><img src="../assets/images/brand/logo-public.png" width="230" height="53" alt="Villa Stankovic"></a>
    <section class="admin-login__card"><p class="eyebrow">Villa Stankovic · private workspace</p><h1>Set a new password</h1>
        <p class="admin-login__intro">Use at least 12 characters. Resetting your password signs out your other sessions.</p>
        <?php if ($error !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
        <noscript><div class="admin-alert admin-alert--error">JavaScript is required to open this secure reset link.</div></noscript>
        <div class="admin-alert admin-alert--error" role="alert" data-reset-link-error hidden>Open the complete reset link from your email, or request a new one.</div>
        <form method="post" class="admin-login__form" data-reset-form>
            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="form-field"><label for="reset-password">New password</label><input id="reset-password" name="password" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
            <div class="form-field"><label for="reset-confirm">Confirm new password</label><input id="reset-confirm" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" maxlength="72" required></div>
            <button class="button admin-login__submit" type="submit">Reset password</button>
        </form>
        <a class="admin-login__back" href="forgot-password.php">Request another reset link</a>
    </section>
</main></body></html>
