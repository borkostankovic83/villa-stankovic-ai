<?php

declare(strict_types=1);

require_once __DIR__ . '/admin-auth.php';

function admin_users_validate_password(string $password, string $confirmation): void
{
    if (strlen($password) < 12 || strlen($password) > 72 || !hash_equals($password, $confirmation)) {
        throw new InvalidArgumentException('Use a password of 12–72 bytes and confirm it exactly.');
    }
}

function admin_users_name(string $name): string
{
    $name = trim($name);
    if (mb_strlen($name, 'UTF-8') > 100) {
        throw new InvalidArgumentException('The display name must be at most 100 characters.');
    }
    return $name;
}

function admin_users_require_password(mysqli $connection, int $actorId, int $version, string $password): void
{
    $statement = $connection->prepare('SELECT password_hash FROM admin_users WHERE id = ? AND session_version = ? AND is_active = 1 FOR UPDATE');
    $statement->bind_param('ii', $actorId, $version);
    $statement->execute();
    $actor = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$actor || !password_verify($password, $actor['password_hash'])) {
        throw new InvalidArgumentException('Your current password was not recognized, or your session has expired.');
    }
}

function admin_users_sensitive_action(mysqli $connection, int $actorId, int $version, string $currentPassword, string $action, array $input): void
{
    if ($action === 'create') {
        $email = strtolower(trim($input['email']));
        if (strlen($email) > 254 || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('Enter a valid email address.');
        }
        $name = admin_users_name($input['display_name']);
        admin_users_validate_password($input['password'], $input['password_confirmation']);
        $hash = password_hash($input['password'], PASSWORD_DEFAULT);
    } elseif ($action === 'password') {
        admin_users_validate_password($input['password'], $input['password_confirmation']);
        $hash = password_hash($input['password'], PASSWORD_DEFAULT);
    } elseif ($action !== 'status') {
        throw new InvalidArgumentException('Unknown account action.');
    }

    $connection->begin_transaction();
    try {
        admin_users_require_password($connection, $actorId, $version, $currentPassword);
        if ($action === 'create') {
            $statement = $connection->prepare('INSERT INTO admin_users (email, password_hash, display_name) VALUES (?, ?, ?)');
            $statement->bind_param('sss', $email, $hash, $name);
            try {
                $statement->execute();
            } catch (mysqli_sql_exception $exception) {
                if ($exception->getCode() === 1062) {
                    throw new InvalidArgumentException('An account already uses that email address.');
                }
                throw $exception;
            }
        } else {
            $targetId = $input['user_id'];
            $statement = $connection->prepare('SELECT is_active FROM admin_users WHERE id = ? FOR UPDATE');
            $statement->bind_param('i', $targetId);
            $statement->execute();
            $target = $statement->get_result()->fetch_assoc();
            $statement->close();
            if (!$target) {
                throw new InvalidArgumentException('That user no longer exists.');
            }
            if ($action === 'password') {
                $statement = $connection->prepare('UPDATE admin_users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?');
                $statement->bind_param('si', $hash, $targetId);
            } else {
                $active = $input['is_active'];
                if ($actorId === $targetId && $active === 0) {
                    throw new InvalidArgumentException('You cannot disable your own account.');
                }
                if ((int) $target['is_active'] === $active) {
                    throw new InvalidArgumentException('The account already has that status.');
                }
                $statement = $connection->prepare('UPDATE admin_users SET is_active = ?, session_version = session_version + 1 WHERE id = ?');
                $statement->bind_param('ii', $active, $targetId);
            }
            $statement->execute();
        }
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_users_upload_avatar(mysqli $connection, int $userId, array $upload): void
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
        || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])
        || !is_int($upload['size'] ?? null) || $upload['size'] < 1 || $upload['size'] > 512 * 1024) {
        throw new InvalidArgumentException('Choose a JPEG, PNG or WebP photo under 512 KB.');
    }
    $info = @getimagesize($upload['tmp_name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    if (!is_array($info) || !in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
        || ($info['mime'] ?? '') !== $mime || $info[0] < 100 || $info[1] < 100
        || $info[0] > 4000 || $info[1] > 4000) {
        throw new InvalidArgumentException('Choose a valid JPEG, PNG or WebP photo between 100 and 4,000 pixels on each side.');
    }
    $data = file_get_contents($upload['tmp_name']);
    if (!is_string($data)) {
        throw new RuntimeException('The uploaded photo could not be read.');
    }
    $statement = $connection->prepare('UPDATE admin_users SET avatar_data = ?, avatar_mime = ? WHERE id = ?');
    $statement->bind_param('ssi', $data, $mime, $userId);
    $statement->execute();
    $statement->close();
}
