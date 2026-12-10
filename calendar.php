<?php

declare(strict_types=1);

require_once __DIR__ . '/includes/database.php';
require_once __DIR__ . '/includes/calendar-export.php';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');

$token = $_GET['token'] ?? null;
if (!is_string($token) || preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
    http_response_code(404);
    exit('Calendar not found.');
}

try {
    $connection = database_connection();
    $apartmentId = calendar_export_room($connection, $token);
    if ($apartmentId === null) {
        http_response_code(404);
        exit('Calendar not found.');
    }
    $calendar = calendar_export_render(calendar_export_events($connection, $apartmentId));
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Calendar export failed: ' . $exception->getMessage());
    http_response_code(503);
    exit('Calendar temporarily unavailable.');
}

header('Content-Type: text/calendar; charset=utf-8');
echo $calendar;
