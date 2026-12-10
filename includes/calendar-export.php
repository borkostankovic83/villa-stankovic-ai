<?php

declare(strict_types=1);

function calendar_export_base_url(bool $local, mixed $port, mixed $script): string
{
    if (!$local) {
        return 'https://villa-stankovic.com';
    }

    $port = filter_var($port, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 65535]]);
    if (!is_int($port) || !is_string($script)
        || preg_match('#\A(?:/(?!\.{1,2}(?:/|$))[A-Za-z0-9._-]+)*/admin/calendar-exports\.php\z#D', $script) !== 1) {
        throw new RuntimeException('The local calendar URL could not be determined.');
    }

    $prefix = substr($script, 0, -strlen('/admin/calendar-exports.php'));
    return 'http://127.0.0.1:' . $port . $prefix;
}

function calendar_export_room(mysqli $connection, string $token): ?int
{
    if (preg_match('/\A[0-9a-f]{64}\z/', $token) !== 1) {
        return null;
    }

    $query = $connection->prepare('SELECT apartment_id FROM calendar_exports WHERE token = ?');
    $query->bind_param('s', $token);
    $query->execute();
    $row = $query->get_result()->fetch_assoc();

    return is_array($row) ? (int) $row['apartment_id'] : null;
}

function calendar_export_events(mysqli $connection, int $apartmentId): array
{
    $query = $connection->prepare(
        "SELECT id, start_date, end_date, booking_source
        FROM bookings
        WHERE apartment_id = ?
            AND COALESCE(is_active, 1) = 1
            AND booking_source IN ('private', 'blocked')
            AND end_date > CURDATE()
            AND start_date IS NOT NULL AND end_date IS NOT NULL
        ORDER BY start_date, id"
    );
    $query->bind_param('i', $apartmentId);
    $query->execute();

    return $query->get_result()->fetch_all(MYSQLI_ASSOC);
}

function calendar_export_render(array $events): string
{
    $lines = [
        'BEGIN:VCALENDAR',
        'VERSION:2.0',
        'PRODID:-//Villa Stankovic//Room Calendar//EN',
        'CALSCALE:GREGORIAN',
        'METHOD:PUBLISH',
    ];
    $stamp = gmdate('Ymd\THis\Z');
    foreach ($events as $event) {
        $start = substr((string) $event['start_date'], 0, 10);
        $end = substr((string) $event['end_date'], 0, 10);
        $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
        $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
        if ($startDate === false || $endDate === false || $startDate->format('Y-m-d') !== $start
            || $endDate->format('Y-m-d') !== $end || $endDate <= $startDate) {
            throw new RuntimeException('An active calendar booking has invalid dates.');
        }

        $lines[] = 'BEGIN:VEVENT';
        $lines[] = 'UID:booking-' . (int) $event['id'] . '@villa-stankovic.com';
        $lines[] = 'DTSTAMP:' . $stamp;
        $lines[] = 'DTSTART;VALUE=DATE:' . $startDate->format('Ymd');
        $lines[] = 'DTEND;VALUE=DATE:' . $endDate->format('Ymd');
        $lines[] = 'SUMMARY:' . ($event['booking_source'] === 'blocked' ? 'Blocked' : 'Reserved');
        $lines[] = 'END:VEVENT';
    }
    $lines[] = 'END:VCALENDAR';

    return implode("\r\n", $lines) . "\r\n";
}
