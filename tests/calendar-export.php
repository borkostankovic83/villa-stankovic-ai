<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/calendar-export.php';

if (calendar_export_base_url(true, '8000', '/admin/calendar-exports.php') !== 'http://127.0.0.1:8000'
    || calendar_export_base_url(true, '80', '/villa/admin/calendar-exports.php') !== 'http://127.0.0.1:80/villa'
    || calendar_export_base_url(false, null, null) !== 'https://villa-stankovic.com') {
    throw new RuntimeException('Calendar export base URL is incorrect.');
}
try {
    calendar_export_base_url(true, '8000', '//attacker.example/admin/calendar-exports.php');
    throw new LogicException('An invalid local path must not be used in calendar links.');
} catch (RuntimeException $exception) {
    if (!str_contains($exception->getMessage(), 'local calendar URL')) {
        throw $exception;
    }
}

$db = database_connection();
$db->query('CREATE TEMPORARY TABLE calendar_exports (apartment_id INT NOT NULL, token CHAR(64) NOT NULL)');
$db->query('CREATE TEMPORARY TABLE bookings (
    id INT PRIMARY KEY, apartment_id INT, start_date DATETIME, end_date DATETIME,
    booking_source VARCHAR(20), is_active TINYINT, guest_name VARCHAR(100)
)');
$token = str_repeat('a', 64);
$db->query("INSERT INTO calendar_exports VALUES (1, '$token')");
$db->query("INSERT INTO bookings VALUES
    (1, 1, '2090-10-03 11:00:00', '2090-10-05 10:00:00', 'private', 1, 'Private Name'),
    (2, 1, '2090-10-05 11:00:00', '2090-10-06 10:00:00', 'blocked', 1, NULL),
    (3, 1, '2090-10-07 11:00:00', '2090-10-08 10:00:00', 'booking', 1, NULL),
    (4, 1, '2090-10-09 11:00:00', '2090-10-10 10:00:00', 'private', 0, NULL),
    (5, 2, '2090-10-11 11:00:00', '2090-10-12 10:00:00', 'private', 1, NULL),
    (6, 1, '2000-10-11 11:00:00', '2000-10-12 10:00:00', 'private', 1, NULL)");

if (calendar_export_room($db, $token) !== 1 || calendar_export_room($db, str_repeat('b', 64)) !== null
    || calendar_export_room($db, 'invalid') !== null) {
    throw new RuntimeException('Calendar token lookup failed.');
}
$events = calendar_export_events($db, 1);
if (array_column($events, 'id') !== [1, 2]) {
    throw new RuntimeException('Calendar export included the wrong bookings.');
}
$ics = calendar_export_render($events);
foreach (['UID:booking-1@villa-stankovic.com', 'DTSTART;VALUE=DATE:20901003', 'DTEND;VALUE=DATE:20901005',
    'SUMMARY:Reserved', 'SUMMARY:Blocked', "END:VCALENDAR\r\n"] as $expected) {
    if (!str_contains($ics, $expected)) {
        throw new RuntimeException('Calendar export is missing expected data.');
    }
}
if (str_contains($ics, 'Private Name') || str_contains($ics, 'booking-3@')) {
    throw new RuntimeException('Calendar export contains private or platform booking data.');
}
try {
    calendar_export_render([['id' => 1, 'start_date' => '2090-01-03', 'end_date' => '2090-01-03', 'booking_source' => 'private']]);
    throw new LogicException('An invalid booking must not produce an incomplete feed.');
} catch (RuntimeException $exception) {
    if (!str_contains($exception->getMessage(), 'invalid dates')) {
        throw $exception;
    }
}
echo "Calendar export tests passed.\n";
