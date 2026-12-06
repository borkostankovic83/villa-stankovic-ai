<?php

function admin_render_header(string $pageTitle, string $activePage): void
{
    $logoutToken = e(admin_csrf_token());
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="theme-color" content="#202935">
        <meta name="robots" content="noindex,nofollow">
        <title><?= e($pageTitle) ?> | Villa Stankovic Admin</title>
        <link rel="icon" href="favicon.ico" type="image/x-icon">
        <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/css/bootstrap.min.css" rel="stylesheet" integrity="sha384-yEPZ7jP9S0QKiUQ0m3jjsO4ProIW7wvR9gXkI7JOGa2XVsw53Yke2bsdkBbjmmiX" crossorigin="anonymous">
        <link rel="stylesheet" href="../assets/css/site.css">
        <link rel="stylesheet" href="../assets/css/admin.css">
    </head>
    <body class="admin-body">
    <header class="admin-header">
        <div class="container admin-header__inner">
            <a class="admin-brand" href="index.php" aria-label="Villa Stankovic admin home">
                <img src="../assets/images/brand/logo-admin-dark.png" width="210" height="48" alt="Villa Stankovic">
                <span>ADMIN</span>
            </a>
            <nav class="admin-navigation" aria-label="Admin navigation">
                <a href="index.php"<?= $activePage === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
                <a href="bookings.php"<?= $activePage === 'bookings' ? ' aria-current="page"' : '' ?>>All bookings</a>
                <a href="invoices.php"<?= $activePage === 'invoices' ? ' aria-current="page"' : '' ?>>Invoices</a>
                <a href="reports.php"<?= $activePage === 'reports' ? ' aria-current="page"' : '' ?>>Reports</a>
                <a href="availability.php"<?= $activePage === 'availability' ? ' aria-current="page"' : '' ?>>Availability</a>
                <a href="facilities.php"<?= $activePage === 'facilities' ? ' aria-current="page"' : '' ?>>Facilities</a>
                <a class="admin-navigation__public" href="../index.php">View website</a>
                <form action="logout.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $logoutToken ?>">
                    <button class="admin-signout" type="submit">Sign out</button>
                </form>
            </nav>
        </div>
    </header>
    <main class="admin-main">
    <?php
}

function admin_render_footer(?string $pageScript = null): void
{
    ?>
    </main>
    <footer class="admin-footer">
        <div class="container">Villa Stankovic <span>·</span> Admin workspace</div>
    </footer>
    <script src="../assets/js/admin-auto-submit.js" defer></script>
    <?php if ($pageScript !== null): ?>
        <script src="../assets/js/<?= e($pageScript) ?>" defer></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    </body>
    </html>
    <?php
}
