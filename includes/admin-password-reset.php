<?php

declare(strict_types=1);

require_once __DIR__ . '/admin-users.php';
require_once __DIR__ . '/site-config.php';

function admin_reset_local_capture_enabled(): bool
{
    $path = __DIR__ . '/password-reset-local.php';
    return request_is_localhost() && is_file($path) && (require $path) === true;
}

function admin_reset_base_url(bool $local): string
{
    if ($local) {
        $port = filter_var($_SERVER['SERVER_PORT'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        if (!is_int($port) || !is_string($script) || preg_match('#\A(/[A-Za-z0-9._/-]*)?/admin/forgot-password\.php\z#D', $script) !== 1) {
            throw new RuntimeException('The local reset URL could not be determined.');
        }
        $prefix = substr($script, 0, -strlen('/admin/forgot-password.php'));
        return 'http://127.0.0.1:' . $port . $prefix;
    }

    $config = villa_site_config()['password_reset'] ?? [];
    $base = is_array($config) ? ($config['base_url'] ?? 'https://villa-stankovic.com') : null;
    $parts = is_string($base) ? parse_url($base) : false;
    if (!is_array($parts) || ($parts['scheme'] ?? '') !== 'https' || empty($parts['host'])
        || isset($parts['user']) || isset($parts['pass']) || isset($parts['query']) || isset($parts['fragment'])) {
        throw new RuntimeException('The password reset base URL must be a trusted HTTPS URL.');
    }
    return rtrim($base, '/');
}

function admin_reset_mailer_config(): array
{
    $config = villa_site_config()['smtp'] ?? null;
    if (!is_array($config)) {
        throw new RuntimeException('Password reset SMTP settings are missing.');
    }
    foreach (['phpmailer_autoload', 'host', 'username', 'password', 'smtp_secure', 'port'] as $setting) {
        if (!isset($config[$setting]) || trim((string) $config[$setting]) === '') {
            throw new RuntimeException('Password reset SMTP settings are incomplete.');
        }
    }
    if (!is_file((string) $config['phpmailer_autoload'])) {
        throw new RuntimeException('The configured PHPMailer autoloader was not found.');
    }
    return $config;
}

function admin_reset_send_email(array $config, string $email, string $url): void
{
    require_once (string) $config['phpmailer_autoload'];
    $mailer = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mailer->isSMTP();
        $mailer->Host = (string) $config['host'];
        $mailer->SMTPAuth = true;
        $mailer->Username = (string) $config['username'];
        $mailer->Password = (string) $config['password'];
        $mailer->SMTPSecure = (string) $config['smtp_secure'];
        $mailer->Port = (int) $config['port'];
        $mailer->CharSet = 'UTF-8';
        $mailer->setFrom('mome@villa-stankovic.com', 'Villa Stankovic');
        $mailer->addAddress($email);
        $mailer->Subject = 'Reset your Villa Stankovic admin password';
        $mailer->Body = "A password reset was requested for your admin account.\n\n"
            . "Open this link to choose a new password:\n" . $url
            . "\n\nThis link expires in 30 minutes and can be used once. If you did not request it, ignore this message.";
        $mailer->send();
    } catch (\PHPMailer\PHPMailer\Exception $exception) {
        error_log('Password reset email delivery failed: ' . $exception->getMessage());
        throw new RuntimeException('Password reset email delivery failed.', 0, $exception);
    }
}

function admin_reset_rate_bucket(mysqli $connection, string $key, int $limit): bool
{
    $hash = hash('sha256', $key);
    $statement = $connection->prepare(
        'INSERT INTO admin_password_reset_limits (bucket_hash, attempts, window_start) VALUES (?, 1, UTC_TIMESTAMP())
         ON DUPLICATE KEY UPDATE
           attempts = IF(window_start <= UTC_TIMESTAMP() - INTERVAL 1 HOUR, 1, attempts + 1),
           window_start = IF(window_start <= UTC_TIMESTAMP() - INTERVAL 1 HOUR, UTC_TIMESTAMP(), window_start)'
    );
    $statement->bind_param('s', $hash);
    $statement->execute();
    $statement->close();
    $statement = $connection->prepare('SELECT attempts FROM admin_password_reset_limits WHERE bucket_hash = ?');
    $statement->bind_param('s', $hash);
    $statement->execute();
    $attempts = (int) $statement->get_result()->fetch_row()[0];
    $statement->close();
    return $attempts <= $limit;
}

function admin_reset_issue(mysqli $connection, string $email, string $ip): ?string
{
    $email = strtolower(trim($email));
    $connection->query('DELETE FROM admin_password_reset_tokens WHERE expires_at <= UTC_TIMESTAMP() LIMIT 100');
    $connection->query('DELETE FROM admin_password_reset_limits WHERE window_start < UTC_TIMESTAMP() - INTERVAL 1 DAY LIMIT 100');
    $connection->begin_transaction();
    try {
        $allowedIp = admin_reset_rate_bucket($connection, 'ip:' . $ip, 10);
        $allowedEmail = $allowedIp && admin_reset_rate_bucket($connection, 'email:' . $email, 3);
        $token = null;
        if ($allowedEmail) {
            $statement = $connection->prepare('SELECT id, session_version FROM admin_users WHERE email = ? AND is_active = 1 FOR UPDATE');
            $statement->bind_param('s', $email);
            $statement->execute();
            $user = $statement->get_result()->fetch_assoc();
            $statement->close();
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $digest = hash('sha256', $token);
                $userId = (int) $user['id'];
                $version = (int) $user['session_version'];
                $statement = $connection->prepare(
                    'INSERT INTO admin_password_reset_tokens (token_hash, user_id, session_version, expires_at)
                     VALUES (?, ?, ?, UTC_TIMESTAMP() + INTERVAL 30 MINUTE)'
                );
                $statement->bind_param('sii', $digest, $userId, $version);
                $statement->execute();
                $statement->close();
            }
        }
        $connection->commit();
        return $token;
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_reset_discard(mysqli $connection, string $token): void
{
    $digest = hash('sha256', $token);
    $statement = $connection->prepare('DELETE FROM admin_password_reset_tokens WHERE token_hash = ?');
    $statement->bind_param('s', $digest);
    $statement->execute();
    $statement->close();
}

function admin_reset_complete(mysqli $connection, string $token, string $password, string $confirmation): void
{
    admin_users_validate_password($password, $confirmation);
    if (preg_match('/\A[a-f0-9]{64}\z/D', $token) !== 1) {
        throw new InvalidArgumentException('This reset link is invalid or expired. Request a new one.');
    }
    $digest = hash('sha256', $token);
    $connection->begin_transaction();
    try {
        $statement = $connection->prepare('SELECT user_id FROM admin_password_reset_tokens WHERE token_hash = ?');
        $statement->bind_param('s', $digest);
        $statement->execute();
        $tokenRow = $statement->get_result()->fetch_assoc();
        $statement->close();
        if (!$tokenRow) {
            throw new InvalidArgumentException('This reset link is invalid or expired. Request a new one.');
        }
        $userId = (int) $tokenRow['user_id'];
        $statement = $connection->prepare('SELECT session_version, is_active FROM admin_users WHERE id = ? FOR UPDATE');
        $statement->bind_param('i', $userId);
        $statement->execute();
        $user = $statement->get_result()->fetch_assoc();
        $statement->close();
        $statement = $connection->prepare('SELECT session_version FROM admin_password_reset_tokens WHERE token_hash = ? AND expires_at > UTC_TIMESTAMP() FOR UPDATE');
        $statement->bind_param('s', $digest);
        $statement->execute();
        $valid = $statement->get_result()->fetch_assoc();
        $statement->close();
        if (!$user || (int) $user['is_active'] !== 1 || !$valid || (int) $valid['session_version'] !== (int) $user['session_version']) {
            throw new InvalidArgumentException('This reset link is invalid or expired. Request a new one.');
        }
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $statement = $connection->prepare('UPDATE admin_users SET password_hash = ?, session_version = session_version + 1 WHERE id = ?');
        $statement->bind_param('si', $passwordHash, $userId);
        $statement->execute();
        $statement->close();
        $statement = $connection->prepare('DELETE FROM admin_password_reset_tokens WHERE user_id = ?');
        $statement->bind_param('i', $userId);
        $statement->execute();
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}
