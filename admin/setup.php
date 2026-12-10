<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';

if (!request_is_localhost()) {
    http_response_code(404);
    exit;
}

admin_start_session();
$errorMessage = '';
$userCount = null;
try {
    $userCount = admin_user_count();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin setup account lookup failed: ' . $exception->getMessage());
    $errorMessage = 'Admin account storage is not ready. Apply the admin users migration, then reload this page.';
}

if (is_int($userCount) && $userCount > 0) {
    header('Location: login.php', true, 303);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $errorMessage === '') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $passwordConfirmation = $_POST['password_confirmation'] ?? '';

    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your setup session expired. Reload the page and try again.';
    } elseif (
        !is_string($email)
        || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false
        || strlen(trim($email)) > 254
    ) {
        $errorMessage = 'Enter a valid email address.';
    } elseif (
        !is_string($password)
        || strlen($password) < 12
        || !is_string($passwordConfirmation)
        || !hash_equals($password, $passwordConfirmation)
    ) {
        $errorMessage = 'Use a password of at least 12 characters and confirm it exactly.';
    } else {
        try {
            if (!admin_create_first_user($email, $password)) {
                $errorMessage = 'An admin account already exists or setup is busy. Sign in instead.';
            } else {
                header('Location: bookings.php', true, 303);
                exit;
            }
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Initial admin account creation failed: ' . $exception->getMessage());
            $errorMessage = 'The first admin account could not be created. Check the database configuration and try again.';
        }
    }
}
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="theme-color" content="#202935">
    <meta name="robots" content="noindex,nofollow">
    <title>First admin setup | Villa Stankovic</title>
    <link rel="icon" href="favicon.ico" type="image/x-icon">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
    <link rel="stylesheet" href="../assets/css/site.css">
    <link rel="stylesheet" href="../assets/css/admin.css">
</head>
<body class="admin-login-body">
<main class="admin-login">
    <a class="admin-login__brand" href="../index.php">
        <img src="../assets/images/brand/logo-public.png" width="230" height="53" alt="Villa Stankovic">
    </a>
    <section class="admin-login__card" aria-labelledby="setup-title">
        <p class="eyebrow">Villa Stankovic · private workspace</p>
        <h1 id="setup-title">Create your admin account</h1>
        <p class="admin-login__intro">This one-time setup is available only from this computer.</p>
        <?php if ($errorMessage !== ''): ?>
            <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
        <?php endif; ?>
        <form method="post" action="setup.php" class="admin-login__form">
            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
            <div class="form-field">
                <label for="admin-email">Email address</label>
                <input id="admin-email" name="email" type="email" autocomplete="username" maxlength="254" required>
            </div>
            <div class="form-field">
                <label for="admin-password">Password</label>
                <input id="admin-password" name="password" type="password" autocomplete="new-password" minlength="12" required>
            </div>
            <div class="form-field">
                <label for="admin-password-confirmation">Confirm password</label>
                <input id="admin-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="12" required>
            </div>
            <button class="button admin-login__submit" type="submit"<?= $userCount !== 0 || $errorMessage !== '' ? ' disabled' : '' ?>>Create account <span aria-hidden="true">→</span></button>
        </form>
        <a class="admin-login__back" href="login.php">Return to admin sign in</a>
    </section>
    <p class="admin-login__footnote">Use a unique password and do not share it in chat.</p>
</main>
</body>
</html>
