<?php

declare(strict_types=1);

function admin_booking_occupied_ranges(
    mysqli $connection,
    int $apartmentId,
    string $windowStart,
    string $windowEnd
): array {
    $statement = $connection->prepare(
        'SELECT start_date, end_date
        FROM bookings
        WHERE apartment_id = ?
            AND COALESCE(is_active, 1) = 1
            AND start_date < ?
            AND end_date > ?
        ORDER BY start_date'
    );
    $statement->bind_param('iss', $apartmentId, $windowEnd, $windowStart);
    $statement->execute();

    return $statement->get_result()->fetch_all(MYSQLI_ASSOC);
}

function admin_booking_has_conflict(
    mysqli $connection,
    int $apartmentId,
    DateTimeImmutable $startDate,
    DateTimeImmutable $endDate
): bool {
    $startValue = $startDate->format('Y-m-d H:i:s');
    $endValue = $endDate->format('Y-m-d H:i:s');
    $statement = $connection->prepare(
        'SELECT id
        FROM bookings
        WHERE apartment_id = ?
            AND COALESCE(is_active, 1) = 1
            AND start_date < ?
            AND end_date > ?
        LIMIT 1'
    );
    $statement->bind_param('iss', $apartmentId, $endValue, $startValue);
    $statement->execute();

    return $statement->get_result()->num_rows > 0;
}
