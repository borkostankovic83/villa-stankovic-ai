<?php

function admin_render_header(string $pageTitle, string $activePage): void
{
    $logoutToken = e(admin_csrf_token());
    $accountName = trim((string) ($_SESSION['villa_admin_display_name'] ?? ''));
    $accountName = $accountName !== '' ? $accountName : (string) ($_SESSION['villa_admin_email'] ?? 'Admin');
    $accountInitial = mb_strtoupper(mb_substr($accountName, 0, 1, 'UTF-8'), 'UTF-8');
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
            <a class="admin-brand" href="bookings.php" aria-label="Villa Stankovic admin home">
                <img src="../assets/images/brand/logo-admin-dark.png" width="210" height="48" alt="Villa Stankovic">
                <span>ADMIN</span>
            </a>
            <nav class="admin-navigation" aria-label="Admin navigation">
                <a href="bookings.php"<?= $activePage === 'bookings' ? ' aria-current="page"' : '' ?>>Bookings</a>
                <a href="availability.php"<?= $activePage === 'availability' ? ' aria-current="page"' : '' ?>>Availability</a>
                <a href="inquiries.php"<?= $activePage === 'inquiries' ? ' aria-current="page"' : '' ?>>Inquiries</a>
                <details class="admin-nav-group<?= in_array($activePage, ['invoices', 'credits'], true) ? ' is-active' : '' ?>">
                    <summary>Finances</summary>
                    <div class="admin-nav-menu">
                        <a href="invoices.php"<?= $activePage === 'invoices' ? ' aria-current="page"' : '' ?>>Invoices</a>
                        <a href="credits.php"<?= $activePage === 'credits' ? ' aria-current="page"' : '' ?>>Credits</a>
                    </div>
                </details>
                <details class="admin-nav-group<?= in_array($activePage, ['rooms', 'facilities'], true) ? ' is-active' : '' ?>">
                    <summary>Website</summary>
                    <div class="admin-nav-menu">
                        <a href="rooms.php"<?= $activePage === 'rooms' ? ' aria-current="page"' : '' ?>>Rooms</a>
                        <a href="facilities.php"<?= $activePage === 'facilities' ? ' aria-current="page"' : '' ?>>Facilities</a>
                        <a href="../index.php">View website</a>
                    </div>
                </details>
                <details class="admin-nav-group<?= in_array($activePage, ['dashboard', 'reports'], true) ? ' is-active' : '' ?>">
                    <summary>More</summary>
                    <div class="admin-nav-menu">
                        <a href="dashboard.php"<?= $activePage === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
                        <a href="reports.php"<?= $activePage === 'reports' ? ' aria-current="page"' : '' ?>>Reports</a>
                    </div>
                </details>
            </nav>
            <div class="admin-account">
                <a class="admin-account__profile<?= $activePage === 'users' ? ' is-active' : '' ?>" href="users.php" aria-label="Profile and users: <?= e($accountName) ?>"<?= $activePage === 'users' ? ' aria-current="page"' : '' ?> title="Profile &amp; users">
                    <?php if (!empty($_SESSION['villa_admin_has_avatar'])): ?><img class="admin-user-avatar" src="avatar.php" alt=""><?php else: ?><span class="admin-user-avatar" aria-hidden="true"><?= e($accountInitial) ?></span><?php endif; ?>
                </a>
                <form action="logout.php" method="post">
                    <input type="hidden" name="csrf_token" value="<?= $logoutToken ?>">
                    <button class="admin-signout" type="submit">Sign out</button>
                </form>
            </div>
            <nav class="admin-mobile-navigation" aria-label="Admin navigation">
                <a href="bookings.php"<?= $activePage === 'bookings' ? ' aria-current="page"' : '' ?>>Bookings</a>
                <a href="availability.php"<?= $activePage === 'availability' ? ' aria-current="page"' : '' ?>>Availability</a>
                <details class="admin-nav-group admin-nav-group--mobile<?= !in_array($activePage, ['bookings', 'availability', 'users'], true) ? ' is-active' : '' ?>">
                    <summary aria-label="Navigation menu"><span class="admin-menu-icon" aria-hidden="true"></span></summary>
                    <div class="admin-nav-menu">
                        <a href="inquiries.php"<?= $activePage === 'inquiries' ? ' aria-current="page"' : '' ?>>Inquiries</a>
                        <span class="admin-nav-menu__label">Finances</span>
                        <a href="invoices.php"<?= $activePage === 'invoices' ? ' aria-current="page"' : '' ?>>Invoices</a>
                        <a href="credits.php"<?= $activePage === 'credits' ? ' aria-current="page"' : '' ?>>Credits</a>
                        <span class="admin-nav-menu__label">Website</span>
                        <a href="rooms.php"<?= $activePage === 'rooms' ? ' aria-current="page"' : '' ?>>Rooms</a>
                        <a href="facilities.php"<?= $activePage === 'facilities' ? ' aria-current="page"' : '' ?>>Facilities</a>
                        <a href="../index.php">View website</a>
                        <span class="admin-nav-menu__label">More</span>
                        <a href="dashboard.php"<?= $activePage === 'dashboard' ? ' aria-current="page"' : '' ?>>Dashboard</a>
                        <a href="reports.php"<?= $activePage === 'reports' ? ' aria-current="page"' : '' ?>>Reports</a>
                    </div>
                </details>
            </nav>
        </div>
    </header>
    <main class="admin-main">
    <?php
}

function admin_render_footer(?string $pageScript = null, bool $pdfSharing = false): void
{
    ?>
    </main>
    <footer class="admin-footer">
        <div class="container">Villa Stankovic <span>·</span> Admin workspace</div>
    </footer>
    <script src="../assets/js/admin-auto-submit.js" defer></script>
    <script src="../assets/js/admin-navigation.js" defer></script>
    <?php if ($pdfSharing): ?>
        <script src="../assets/js/admin-pdf-share.js" defer></script>
    <?php endif; ?>
    <?php if ($pageScript !== null): ?>
        <script src="../assets/js/<?= e($pageScript) ?>" defer></script>
    <?php endif; ?>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.9/dist/js/bootstrap.bundle.min.js" integrity="sha384-WyOxWvTyr1QaMPfiPJSv76iReVthorl5uWlFtZPyK0IEB0hGzo9y5Bp9mYanr8Bu" crossorigin="anonymous"></script>
    </body>
    </html>
    <?php
}
