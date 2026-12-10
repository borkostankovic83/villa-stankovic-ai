<?php

require __DIR__ . '/../includes/admin-auth.php';

admin_require_auth();
$id = $_SESSION['villa_admin_user_id'];
try {
    $statement = database_connection()->prepare('SELECT avatar_data, avatar_mime FROM admin_users WHERE id = ? AND is_active = 1');
    $statement->bind_param('i', $id);
    $statement->execute();
    $avatar = $statement->get_result()->fetch_assoc();
    $statement->close();
    if (!$avatar || !is_string($avatar['avatar_data']) || !in_array($avatar['avatar_mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: ' . $avatar['avatar_mime']);
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    echo $avatar['avatar_data'];
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin avatar could not be loaded: ' . $exception->getMessage());
    http_response_code(503);
    exit('Photo unavailable.');
}
