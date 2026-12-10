<?php

require __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin-password-reset.php';

admin_start_session();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');
header('X-Robots-Tag: noindex, nofollow');
$localCapture = admin_reset_local_capture_enabled();
$error = '';
$sent = false;
$email = '';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $email = is_string($_POST['email'] ?? null) ? trim($_POST['email']) : '';
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Reload the page and try again.';
    } elseif (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
        $error = 'Enter a valid email address.';
    } else {
        try {
            $baseUrl = admin_reset_base_url($localCapture);
            $mailConfig = $localCapture ? null : admin_reset_mailer_config();
            $packedIp = inet_pton((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            if ($packedIp === false) {
                throw new RuntimeException('The reset request address is unavailable.');
            }
            $connection = database_connection();
            $token = admin_reset_issue($connection, $email, bin2hex($packedIp));
            if ($token !== null) {
                $url = $baseUrl . '/admin/reset-password.php#' . $token;
                if ($localCapture) {
                    $messages = is_array($_SESSION['local_reset_messages'] ?? null) ? $_SESSION['local_reset_messages'] : [];
                    $messages[] = ['email' => $email, 'url' => $url];
                    $_SESSION['local_reset_messages'] = array_slice($messages, -5);
                } else {
                    try {
                        admin_reset_send_email($mailConfig, $email, $url);
                    } catch (RuntimeException $exception) {
                        admin_reset_discard($connection, $token);
                    }
                }
            }
            $sent = true;
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Password reset request failed: ' . $exception->getMessage());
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
    <title>Forgot password | Villa Stankovic Admin</title><link rel="icon" href="favicon.ico" type="image/x-icon">
    <link rel="stylesheet" href="../assets/css/site.css"><link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-login-body"><main class="admin-login">
    <a class="admin-login__brand" href="../index.php"><img src="../assets/images/brand/logo-public.png" width="230" height="53" alt="Villa Stankovic"></a>
    <section class="admin-login__card">
        <p class="eyebrow">Villa Stankovic · private workspace</p><h1>Forgot password?</h1>
        <?php if ($sent): ?>
            <div class="admin-alert" role="status"><?= $localCapture ? 'If an active account matches that email, a reset link may appear in the local test inbox.' : 'If an active account matches that email, a reset link may arrive shortly. Check your inbox and spam folder.' ?> Links expire after 30 minutes.</div>
            <?php if ($localCapture): ?><p>Local testing: messages are captured in this browser session and are not emailed.</p><a class="text-link" href="local-reset-inbox.php">Open local test inbox</a><?php endif; ?>
        <?php else: ?>
            <p class="admin-login__intro">Enter your admin email for a secure reset link.</p>
            <?php if ($localCapture): ?><p>Local testing: messages are captured in this browser session and are not emailed.</p><?php endif; ?>
            <?php if ($error !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
            <form method="post" class="admin-login__form"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                <div class="form-field"><label for="reset-email">Email address</label><input id="reset-email" name="email" type="email" autocomplete="email" maxlength="254" value="<?= e($email) ?>" required></div>
                <button class="button admin-login__submit" type="submit">Send reset link</button>
            </form>
        <?php endif; ?>
        <a class="admin-login__back" href="login.php">Return to admin sign in</a>
    </section>
</main></body></html>
