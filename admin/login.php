<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';

admin_start_session();
if (admin_is_authenticated()) {
    header('Location: bookings.php', true, 303);
    exit;
}

$storageReady = true;
$userCount = 0;
$storageError = '';
try {
    $userCount = admin_user_count();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin account lookup failed: ' . $exception->getMessage());
    $storageReady = false;
    $storageError = 'Admin account storage is not ready. Apply the admin users migration, then reload this page.';
}

$errorMessage = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your sign-in session expired. Please try again.';
    } elseif (!$storageReady) {
        $errorMessage = $storageError;
    } else {
        $email = $_POST['email'] ?? '';
        $password = $_POST['password'] ?? '';
        if (is_string($email) && is_string($password)) {
            try {
                if (admin_authenticate($email, $password)) {
                    header('Location: bookings.php', true, 303);
                    exit;
                }
            } catch (RuntimeException | mysqli_sql_exception $exception) {
                error_log('Admin sign-in failed: ' . $exception->getMessage());
                $errorMessage = 'Sign-in is temporarily unavailable. Check the database connection and try again.';
            }
        }

        if ($errorMessage === '') {
            $errorMessage = 'The email or password was not recognized.';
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
    <title>Admin sign in | Villa Stankovic</title>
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
    <section class="admin-login__card" aria-labelledby="login-title">
        <p class="eyebrow">Villa Stankovic · private workspace</p>
        <h1 id="login-title">Welcome back</h1>
        <p class="admin-login__intro">Sign in to manage bookings and website facilities.</p>
        <?php if (!$storageReady): ?>
            <div class="admin-alert admin-alert--error" role="alert"><?= e($storageError) ?></div>
        <?php elseif ($userCount === 0): ?>
            <div class="admin-alert" role="status">
                No admin account exists yet. Open <a href="setup.php">first-time admin setup</a> from this computer.
            </div>
        <?php endif; ?>
        <?php if (isset($_GET['password_changed'])): ?><div class="admin-alert" role="status">Password changed. Sign in with your new password.</div><?php endif; ?>
        <?php if ($errorMessage !== ''): ?>
            <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
        <?php endif; ?>
        <form method="post" action="login.php" class="admin-login__form">
            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
            <div class="form-field">
                <label for="admin-email">Email address</label>
                <input id="admin-email" name="email" type="email" autocomplete="username" maxlength="254" required>
            </div>
            <div class="form-field">
                <label for="admin-password">Password</label>
                <input id="admin-password" name="password" type="password" autocomplete="current-password" required>
            </div>
            <button class="button admin-login__submit" type="submit"<?= !$storageReady || $userCount === 0 ? ' disabled' : '' ?>>Sign in <span aria-hidden="true">→</span></button>
        </form>
        <a class="admin-login__back" href="forgot-password.php">Forgot password?</a>
        <a class="admin-login__back" href="../index.php">Return to the website</a>
    </section>
    <p class="admin-login__footnote">Secure access for Villa Stankovic staff</p>
</main>
</body>
</html>
