<?php

require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Use POST to delete a booking.');
}
if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    header('Location: bookings.php?delete_error=1', true, 303);
    exit;
}

$bookingId = filter_var($_POST['booking_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!is_int($bookingId)) {
    header('Location: bookings.php?delete_error=1', true, 303);
    exit;
}

try {
    $connection = database_connection();
    $statement = $connection->prepare('DELETE FROM bookings WHERE id = ?');
    $statement->bind_param('i', $bookingId);
    $statement->execute();

    header(
        'Location: bookings.php?' . ($statement->affected_rows === 1 ? 'deleted=1' : 'not_found=1'),
        true,
        303
    );
    exit;
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin booking deletion failed: ' . $exception->getMessage());
    header('Location: bookings.php?delete_error=1', true, 303);
    exit;
}
