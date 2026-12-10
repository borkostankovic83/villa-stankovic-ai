<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin-password-reset.php';

$connection = database_connection();
$connection->query('CREATE TEMPORARY TABLE admin_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY, email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL, session_version INT UNSIGNED NOT NULL DEFAULT 1,
    is_active TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB');
$connection->query('CREATE TEMPORARY TABLE admin_password_reset_tokens (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    user_id BIGINT UNSIGNED NOT NULL, session_version INT UNSIGNED NOT NULL, expires_at DATETIME NOT NULL
) ENGINE=InnoDB');
$connection->query('CREATE TEMPORARY TABLE admin_password_reset_limits (
    bucket_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    attempts INT UNSIGNED NOT NULL, window_start DATETIME NOT NULL
) ENGINE=InnoDB');
$email = 'reset-test@example.invalid';
$hash = password_hash('original-test-password', PASSWORD_DEFAULT);
$statement = $connection->prepare('INSERT INTO admin_users (email, password_hash) VALUES (?, ?)');
$statement->bind_param('ss', $email, $hash);
$statement->execute();
$id = (int) $connection->insert_id;
$statement->close();

function expect_invalid_reset(callable $action): void
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    throw new LogicException('Expected reset to be rejected.');
}

$ip = 'test-ip';
if (admin_reset_issue($connection, 'unknown@example.invalid', $ip) !== null) {
    throw new LogicException('An unknown account received a token.');
}
$token = admin_reset_issue($connection, $email, $ip);
if (!is_string($token) || strlen($token) !== 64) {
    throw new LogicException('No reset token was issued.');
}
$stored = $connection->query('SELECT token_hash FROM admin_password_reset_tokens')->fetch_row()[0];
if ($stored !== hash('sha256', $token) || $stored === $token) {
    throw new LogicException('Reset token must be stored as a hash.');
}
expect_invalid_reset(fn () => admin_reset_complete($connection, $token, 'short', 'short'));
admin_reset_complete($connection, $token, 'replacement-test-password', 'replacement-test-password');
expect_invalid_reset(fn () => admin_reset_complete($connection, $token, 'replacement-test-password', 'replacement-test-password'));
$user = $connection->query('SELECT password_hash, session_version FROM admin_users WHERE id = ' . $id)->fetch_assoc();
if (!password_verify('replacement-test-password', $user['password_hash']) || (int) $user['session_version'] !== 2) {
    throw new LogicException('Reset did not update the password and invalidate sessions.');
}
$expired = admin_reset_issue($connection, $email, $ip);
$connection->query('UPDATE admin_password_reset_tokens SET expires_at = UTC_TIMESTAMP() - INTERVAL 1 SECOND');
expect_invalid_reset(fn () => admin_reset_complete($connection, $expired, 'replacement-test-password', 'replacement-test-password'));
$outdated = admin_reset_issue($connection, $email, $ip);
$connection->query('UPDATE admin_users SET session_version = session_version + 1 WHERE id = ' . $id);
expect_invalid_reset(fn () => admin_reset_complete($connection, $outdated, 'replacement-test-password', 'replacement-test-password'));
if (admin_reset_issue($connection, $email, $ip) !== null) {
    throw new LogicException('Email rate limit did not apply.');
}
$connection->query('UPDATE admin_password_reset_limits SET window_start = UTC_TIMESTAMP() - INTERVAL 2 HOUR');
$connection->query('UPDATE admin_users SET is_active = 0 WHERE id = ' . $id);
if (admin_reset_issue($connection, $email, $ip) !== null) {
    throw new LogicException('A disabled account received a token.');
}
$connection->query('UPDATE admin_users SET is_active = 1 WHERE id = ' . $id);
$connection->query('UPDATE admin_password_reset_limits SET window_start = UTC_TIMESTAMP() - INTERVAL 2 HOUR');
$first = admin_reset_issue($connection, $email, 'another-ip');
$second = admin_reset_issue($connection, $email, 'another-ip');
admin_reset_complete($connection, $first, 'another-replacement-password', 'another-replacement-password');
expect_invalid_reset(fn () => admin_reset_complete($connection, $second, 'another-replacement-password', 'another-replacement-password'));
for ($i = 0; $i < 10; $i++) {
    admin_reset_issue($connection, 'missing-' . $i . '@example.invalid', 'limited-ip');
}
$connection->query('UPDATE admin_password_reset_limits SET window_start = UTC_TIMESTAMP() - INTERVAL 2 HOUR WHERE bucket_hash = \'' . hash('sha256', 'email:' . $email) . '\'');
if (admin_reset_issue($connection, $email, 'limited-ip') !== null) {
    throw new LogicException('IP rate limit did not apply.');
}
echo "Password recovery tests passed.\n";
