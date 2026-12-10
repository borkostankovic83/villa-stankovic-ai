<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function admin_start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function admin_user_count(): int
{
    $result = database_connection()->query('SELECT COUNT(*) FROM admin_users');
    $row = $result->fetch_row();

    return (int) ($row[0] ?? 0);
}

function admin_authenticate(string $email, string $password): bool
{
    $connection = database_connection();
    $statement = $connection->prepare(
        'SELECT id, email, password_hash, session_version, is_active FROM admin_users WHERE email = ? LIMIT 1'
    );
    $normalizedEmail = strtolower(trim($email));
    $statement->bind_param('s', $normalizedEmail);
    $statement->execute();
    $statement->bind_result($userId, $storedEmail, $passwordHash, $sessionVersion, $isActive);
    if (!$statement->fetch()) {
        $statement->close();

        return false;
    }
    $statement->close();

    if ((int) $isActive !== 1 || !is_string($storedEmail) || !is_string($passwordHash) || !password_verify($password, $passwordHash)) {
        return false;
    }

    $update = $connection->prepare('UPDATE admin_users SET last_login_at = NOW() WHERE id = ? AND session_version = ? AND is_active = 1');
    $update->bind_param('ii', $userId, $sessionVersion);
    $update->execute();
    $update->close();
    admin_start_session();
    session_regenerate_id(true);
    $_SESSION['villa_admin_user_id'] = (int) $userId;
    $_SESSION['villa_admin_email'] = $storedEmail;
    $_SESSION['villa_admin_session_version'] = (int) $sessionVersion;
    unset($_SESSION['villa_admin_csrf']);

    return true;
}

function admin_create_first_user(string $email, string $password): bool
{
    $connection = database_connection();
    $lockResult = $connection->query("SELECT GET_LOCK('villa_stankovic_first_admin', 5)")->fetch_row();
    if ((int) ($lockResult[0] ?? 0) !== 1) {
        return false;
    }

    try {
        if (admin_user_count() !== 0) {
            return false;
        }

        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        if (!is_string($passwordHash)) {
            throw new RuntimeException('The admin password could not be hashed.');
        }

        $normalizedEmail = strtolower(trim($email));
        $statement = $connection->prepare(
            'INSERT INTO admin_users (email, password_hash) VALUES (?, ?)'
        );
        $statement->bind_param('ss', $normalizedEmail, $passwordHash);
        $statement->execute();
        $statement->close();

        if (!admin_authenticate($normalizedEmail, $password)) {
            throw new RuntimeException('The newly created admin account could not be authenticated.');
        }

        return true;
    } finally {
        $connection->query("SELECT RELEASE_LOCK('villa_stankovic_first_admin')");
    }
}

function admin_is_authenticated(): bool
{
    admin_start_session();

    if (!isset($_SESSION['villa_admin_user_id'], $_SESSION['villa_admin_email'], $_SESSION['villa_admin_session_version'])
        || !is_int($_SESSION['villa_admin_user_id'])
        || !is_string($_SESSION['villa_admin_email'])
        || !is_int($_SESSION['villa_admin_session_version'])) {
        return false;
    }

    try {
        $statement = database_connection()->prepare(
            'SELECT email, display_name, avatar_data IS NOT NULL AS has_avatar FROM admin_users
             WHERE id = ? AND session_version = ? AND is_active = 1'
        );
        $statement->bind_param('ii', $_SESSION['villa_admin_user_id'], $_SESSION['villa_admin_session_version']);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc();
        $statement->close();
    } catch (RuntimeException | mysqli_sql_exception $exception) {
        error_log('Admin session validation failed: ' . $exception->getMessage());
        http_response_code(503);
        exit('Admin sign-in is temporarily unavailable. Check the account database and migration 016.');
    }
    if (!$user) {
        unset($_SESSION['villa_admin_user_id'], $_SESSION['villa_admin_email'], $_SESSION['villa_admin_session_version']);
        return false;
    }
    $_SESSION['villa_admin_email'] = $user['email'];
    $_SESSION['villa_admin_display_name'] = $user['display_name'];
    $_SESSION['villa_admin_has_avatar'] = (bool) $user['has_avatar'];
    return true;
}

function admin_require_auth(): void
{
    if (admin_is_authenticated()) {
        return;
    }

    header('Location: login.php', true, 303);
    exit;
}

function admin_csrf_token(): string
{
    admin_start_session();

    if (!isset($_SESSION['villa_admin_csrf']) || !is_string($_SESSION['villa_admin_csrf'])) {
        $_SESSION['villa_admin_csrf'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['villa_admin_csrf'];
}

function admin_csrf_is_valid(mixed $submittedToken): bool
{
    admin_start_session();

    return is_string($submittedToken)
        && isset($_SESSION['villa_admin_csrf'])
        && is_string($_SESSION['villa_admin_csrf'])
        && hash_equals($_SESSION['villa_admin_csrf'], $submittedToken);
}
