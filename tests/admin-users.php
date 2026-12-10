<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/admin-users.php';

$connection = database_connection();
$connection->query('CREATE TEMPORARY TABLE admin_users (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(254) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    display_name VARCHAR(100) NOT NULL DEFAULT \'\',
    avatar_data MEDIUMBLOB NULL,
    avatar_mime VARCHAR(32) NULL,
    is_active TINYINT NOT NULL DEFAULT 1,
    session_version INT NOT NULL DEFAULT 1,
    last_login_at DATETIME NULL
) ENGINE=InnoDB');
$actorPassword = 'test-actor-password';
$hash = password_hash($actorPassword, PASSWORD_DEFAULT);
$statement = $connection->prepare('INSERT INTO admin_users (email, password_hash) VALUES (?, ?)');
$email = 'account-test-owner@example.invalid';
$statement->bind_param('ss', $email, $hash);
$statement->execute();
$actorId = (int) $connection->insert_id;
$statement->close();

function expect_rejection(callable $action): void
{
    try {
        $action();
    } catch (InvalidArgumentException $exception) {
        return;
    }
    throw new LogicException('Expected account operation to be rejected.');
}

$newUser = [
    'email' => 'account-test-second@example.invalid',
    'display_name' => 'Test account',
    'password' => 'test-second-password',
    'password_confirmation' => 'test-second-password',
];
expect_rejection(fn () => admin_users_sensitive_action($connection, $actorId, 1, 'wrong-password', 'create', $newUser));
admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'create', $newUser);
$secondId = (int) $connection->query("SELECT id FROM admin_users WHERE email = 'account-test-second@example.invalid'")->fetch_row()[0];
expect_rejection(fn () => admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'create', $newUser));
expect_rejection(fn () => admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'status', ['user_id' => $actorId, 'is_active' => 0]));
if (!admin_authenticate($newUser['email'], $newUser['password']) || !admin_is_authenticated()) {
    throw new LogicException('New user could not sign in.');
}
admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'status', ['user_id' => $secondId, 'is_active' => 0]);
if (admin_is_authenticated() || admin_authenticate($newUser['email'], $newUser['password'])) {
    throw new LogicException('Disabled user retained access.');
}
admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'status', ['user_id' => $secondId, 'is_active' => 1]);
if (!admin_authenticate($newUser['email'], $newUser['password']) || !admin_is_authenticated()) {
    throw new LogicException('Re-enabled user could not sign in.');
}
admin_users_sensitive_action($connection, $actorId, 1, $actorPassword, 'password', [
    'user_id' => $secondId,
    'password' => 'test-replacement-password',
    'password_confirmation' => 'test-replacement-password',
]);
if (admin_is_authenticated() || admin_authenticate($newUser['email'], $newUser['password'])
    || !admin_authenticate($newUser['email'], 'test-replacement-password')) {
    throw new LogicException('Password reset did not invalidate old credentials or sessions.');
}
$lastLogin = $connection->query('SELECT last_login_at FROM admin_users WHERE id = ' . $secondId)->fetch_row()[0];
if ($lastLogin === null) {
    throw new LogicException('Last sign-in time was not recorded.');
}
$_SESSION = [];
session_destroy();
echo "Admin account tests passed.\n";
