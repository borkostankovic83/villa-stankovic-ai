<?php

require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/booking-availability.php';

admin_require_auth();
header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET');
    echo json_encode(['error' => 'Method not allowed.']);
    exit;
}

$apartmentId = filter_var(
    $_GET['apartment_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$month = $_GET['month'] ?? '';
$monthStart = is_string($month) && preg_match('/^\d{4}-\d{2}$/', $month) === 1
    ? DateTimeImmutable::createFromFormat('!Y-m-d', $month . '-01')
    : false;
$dateErrors = DateTimeImmutable::getLastErrors();

if (
    !is_int($apartmentId)
    || $monthStart === false
    || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    || $monthStart->format('Y-m') !== $month
) {
    http_response_code(400);
    echo json_encode(['error' => 'Choose a valid room and month.']);
    exit;
}

try {
    $connection = database_connection();
    $roomLookup = $connection->prepare('SELECT id FROM apartments WHERE id = ?');
    $roomLookup->bind_param('i', $apartmentId);
    $roomLookup->execute();
    if ($roomLookup->get_result()->num_rows === 0) {
        http_response_code(404);
        echo json_encode(['error' => 'That room could not be found.']);
        exit;
    }

    $monthEnd = $monthStart->modify('+1 month');
    $ranges = admin_booking_occupied_ranges(
        $connection,
        $apartmentId,
        $monthStart->format('Y-m-d H:i:s'),
        $monthEnd->format('Y-m-d H:i:s')
    );
    echo json_encode([
        'ranges' => array_map(
            static fn (array $range): array => [
                'start' => (string) $range['start_date'],
                'end' => (string) $range['end_date'],
            ],
            $ranges
        ),
    ]);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin booking availability failed: ' . $exception->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Availability could not be loaded. Refresh and try again.']);
}
