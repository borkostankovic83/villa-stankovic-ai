<?php

declare(strict_types=1);

function booking_search_parse_day(string $value): ?DateTimeImmutable
{
    $day = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if ($day === false || ($errors !== false && ($errors['warning_count'] || $errors['error_count']))
        || $day->format('Y-m-d') !== $value) {
        return null;
    }

    return $day;
}

function booking_search_selected_option(array $options, array $roomIds): ?array
{
    sort($roomIds);
    foreach ($options as $option) {
        $ids = array_column($option['rooms'], 'id');
        sort($ids);
        if ($ids === $roomIds) {
            return $option;
        }
    }

    return null;
}

function booking_search_available_rooms(mysqli $connection, DateTimeImmutable $checkIn, DateTimeImmutable $checkOut): array
{
    $start = $checkIn->setTime(11, 0)->format('Y-m-d H:i:s');
    $end = $checkOut->setTime(10, 0)->format('Y-m-d H:i:s');
    $startDay = $checkIn->format('Y-m-d');
    $endDay = $checkOut->format('Y-m-d');
    if ($endDay <= $startDay) {
        throw new InvalidArgumentException('Checkout must be after check-in.');
    }

    $query = $connection->prepare(
        'SELECT a.id, a.room_name, a.capacity FROM apartments a
         WHERE NOT EXISTS (
             SELECT 1 FROM bookings b
             WHERE b.apartment_id = a.id AND COALESCE(b.is_active, 1) = 1
               AND b.start_date < ? AND b.end_date > ?
         )
         ORDER BY a.id'
    );
    $query->bind_param('ss', $end, $start);
    $query->execute();
    $rooms = $query->get_result()->fetch_all(MYSQLI_ASSOC);

    $rateQuery = $connection->prepare(
        'SELECT start_date, end_date, nightly_rate FROM apartment_rate_periods
         WHERE apartment_id = ? AND start_date < ? AND end_date >= ?
         ORDER BY start_date, id'
    );
    foreach ($rooms as &$room) {
        $room['id'] = (int) $room['id'];
        $room['capacity'] = (int) $room['capacity'];
        $rateQuery->bind_param('iss', $room['id'], $endDay, $startDay);
        $rateQuery->execute();
        $room['total_cents'] = booking_search_price(
            $checkIn,
            $checkOut,
            $rateQuery->get_result()->fetch_all(MYSQLI_ASSOC)
        );
    }
    unset($room);

    return $rooms;
}

/**
 * Return minimal room combinations: removing any room would leave too little capacity.
 *
 * Each room must have an integer id, capacity and either a total in cents or null
 * when the dates need a manual quote.
 */
function booking_search_combinations(array $rooms, int $guests): array
{
    if ($guests < 1) {
        throw new InvalidArgumentException('Guest count must be positive.');
    }

    $ids = [];
    foreach ($rooms as $room) {
        if (!is_int($room['id'] ?? null) || $room['id'] < 1
            || !is_int($room['capacity'] ?? null) || $room['capacity'] < 1
            || !array_key_exists('total_cents', $room)
            || ($room['total_cents'] !== null && (!is_int($room['total_cents']) || $room['total_cents'] < 0))
            || isset($ids[$room['id']])) {
            throw new InvalidArgumentException('Invalid room in availability search.');
        }
        $ids[$room['id']] = true;
    }

    $results = [];
    $count = count($rooms);
    $visit = static function (int $offset, array $selected, int $capacity, ?int $total) use (
        &$visit,
        &$results,
        $rooms,
        $count,
        $guests
    ): void {
        if ($capacity >= $guests) {
            foreach ($selected as $room) {
                if ($capacity - $room['capacity'] >= $guests) {
                    return;
                }
            }
            $results[] = [
                'rooms' => $selected,
                'capacity' => $capacity,
                'total_cents' => $total,
            ];
            return;
        }

        for ($i = $offset; $i < $count; $i++) {
            $room = $rooms[$i];
            $nextTotal = $total === null || $room['total_cents'] === null
                ? null
                : $total + $room['total_cents'];
            $visit($i + 1, [...$selected, $room], $capacity + $room['capacity'], $nextTotal);
        }
    };
    $visit(0, [], 0, 0);

    usort($results, static function (array $a, array $b) use ($guests): int {
        return ($a['capacity'] - $guests) <=> ($b['capacity'] - $guests)
            ?: count($a['rooms']) <=> count($b['rooms'])
            ?: ($a['total_cents'] ?? PHP_INT_MAX) <=> ($b['total_cents'] ?? PHP_INT_MAX)
            ?: array_column($a['rooms'], 'id') <=> array_column($b['rooms'], 'id');
    });

    return $results;
}

/**
 * Price nights from check-in through the night before checkout.
 * Rate period end dates are inclusive. Return null if any night has no rate.
 */
function booking_search_price(DateTimeImmutable $checkIn, DateTimeImmutable $checkOut, array $periods): ?int
{
    $start = $checkIn->setTime(0, 0);
    $end = $checkOut->setTime(0, 0);
    if ($end <= $start) {
        throw new InvalidArgumentException('Checkout must be after check-in.');
    }

    usort($periods, static fn (array $a, array $b): int => strcmp((string) $a['start_date'], (string) $b['start_date']));
    $cursor = $start;
    $total = 0;
    foreach ($periods as $period) {
        $rateStart = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($period['start_date'] ?? ''));
        $rateEnd = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($period['end_date'] ?? ''));
        $rate = $period['nightly_rate'] ?? null;
        if ($rateStart === false || $rateEnd === false
            || $rateStart->format('Y-m-d') !== ($period['start_date'] ?? null)
            || $rateEnd->format('Y-m-d') !== ($period['end_date'] ?? null)
            || $rateEnd < $rateStart || !is_string($rate)
            || preg_match('/\A(\d{1,5})(?:\.(\d{1,2}))?\z/', $rate, $matches) !== 1) {
            throw new InvalidArgumentException('Invalid nightly rate period.');
        }
        if ($rateEnd < $cursor || $rateStart >= $end) {
            continue;
        }
        if ($rateStart > $cursor) {
            return null;
        }
        $periodEnd = min($rateEnd->modify('+1 day'), $end);
        $days = (int) $cursor->diff($periodEnd)->format('%a');
        $cents = (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
        $total += $days * $cents;
        $cursor = $periodEnd;
        if ($cursor >= $end) {
            return $total;
        }
    }

    return null;
}
