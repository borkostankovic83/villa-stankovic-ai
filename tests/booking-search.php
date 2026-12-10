<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/booking-search.php';
require_once __DIR__ . '/../includes/database.php';

$rooms = [
    ['id' => 1, 'capacity' => 3, 'total_cents' => 10000],
    ['id' => 2, 'capacity' => 3, 'total_cents' => 11000],
    ['id' => 3, 'capacity' => 4, 'total_cents' => 12000],
    ['id' => 4, 'capacity' => 2, 'total_cents' => null],
];
$options = booking_search_combinations($rooms, 10);
$ids = array_map(static fn (array $option): array => array_column($option['rooms'], 'id'), $options);
if (!in_array([1, 2, 3], $ids, true) || in_array([1, 2, 3, 4], $ids, true)
    || $options[0]['capacity'] !== 10 || $options[0]['total_cents'] !== 33000) {
    throw new RuntimeException('Three-room combinations or their total are incorrect.');
}
if (booking_search_selected_option($options, [3, 1, 2]) === null
    || booking_search_selected_option($options, [1, 1, 3]) !== null
    || booking_search_selected_option($options, [1, 2]) !== null) {
    throw new RuntimeException('A quote must match a complete search option.');
}
if (booking_search_parse_day('2027-02-29') !== null || booking_search_parse_day('2028-02-29') === null) {
    throw new RuntimeException('Search must reject invalid calendar dates.');
}
$twoGuests = booking_search_combinations($rooms, 2);
if (count($twoGuests) !== 4 || array_filter($twoGuests, static fn (array $option): bool => count($option['rooms']) !== 1)) {
    throw new RuntimeException('Each suitable single room should be offered.');
}
if (booking_search_combinations($rooms, 13) !== []) {
    throw new RuntimeException('Impossible guest counts must not yield a combination.');
}
$quoteOptions = booking_search_combinations([$rooms[0], $rooms[3]], 5);
if (count($quoteOptions) !== 1 || $quoteOptions[0]['total_cents'] !== null) {
    throw new RuntimeException('A combination with an unpriced room must need a quote.');
}

$arrival = new DateTimeImmutable('2027-06-29');
$departure = new DateTimeImmutable('2027-07-03');
$rates = [
    ['start_date' => '2027-06-01', 'end_date' => '2027-06-30', 'nightly_rate' => '70.50'],
    ['start_date' => '2027-07-01', 'end_date' => '2027-07-31', 'nightly_rate' => '80.25'],
];
if (booking_search_price($arrival, $departure, $rates) !== 30150) {
    throw new RuntimeException('The price must include four nights across both rate periods.');
}
$rates[1]['start_date'] = '2027-07-02';
if (booking_search_price($arrival, $departure, $rates) !== null) {
    throw new RuntimeException('A missing nightly rate must require a quote.');
}

$db = database_connection();
$db->query('CREATE TEMPORARY TABLE apartments (id INT PRIMARY KEY, room_name VARCHAR(50), capacity INT)');
$db->query('CREATE TEMPORARY TABLE bookings (apartment_id INT, start_date DATETIME, end_date DATETIME, is_active TINYINT)');
$db->query('CREATE TEMPORARY TABLE apartment_rate_periods (id INT PRIMARY KEY, apartment_id INT, start_date DATE, end_date DATE, nightly_rate DECIMAL(10,2))');
$db->query("INSERT INTO apartments VALUES (1, 'Room one', 3), (2, 'Room two', 3), (3, 'Room three', 4)");
$db->query("INSERT INTO bookings VALUES
    (1, '2090-10-01 11:00:00', '2090-10-03 10:00:00', 1),
    (2, '2090-10-03 11:00:00', '2090-10-05 10:00:00', 1),
    (3, '2090-10-03 11:00:00', '2090-10-05 10:00:00', 0)");
$db->query("INSERT INTO apartment_rate_periods VALUES
    (1, 1, '2090-10-01', '2090-10-31', 100.25),
    (2, 2, '2090-10-01', '2090-10-31', 90.00)");
$available = booking_search_available_rooms($db, new DateTimeImmutable('2090-10-03'), new DateTimeImmutable('2090-10-05'));
if (array_column($available, 'id') !== [1, 3] || $available[0]['total_cents'] !== 20050
    || $available[1]['total_cents'] !== null) {
    throw new RuntimeException('Search must respect active conflicts, back-to-back stays, and missing rates.');
}
echo "Booking search tests passed.\n";
