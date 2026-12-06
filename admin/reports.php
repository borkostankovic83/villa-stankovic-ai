<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

$availableYears = [];
$monthly = [];
$bySource = [];
$byRoom = [];
$apartments = [];
$loadError = '';
$currentYear = (int) date('Y');
$selectedYear = $currentYear;
$roomCount = 0;
$yearDays = 0;
$totals = [
    'bookings' => 0,
    'booked_value' => 0.0,
    'paid' => 0.0,
    'balance_due' => 0.0,
    'nights' => 0,
    'occupancy' => 0.0,
];
$maxMonthlyValue = 0.0;

function admin_report_date(string $value): DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        $date === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        throw new RuntimeException('A booking contains an invalid date.');
    }

    return $date;
}

function admin_report_money(mixed $value): string
{
    return number_format((float) $value, 2, '.', ',');
}

function admin_report_percent(float $value): string
{
    return number_format($value, 1, '.', ',') . '%';
}

function admin_report_occupancy_class(float $value): string
{
    if ($value >= 70) {
        return 'is-high';
    }

    return $value >= 35 ? 'is-medium' : 'is-low';
}

$sourceLabels = [
    'private' => 'Private',
    'booking' => 'Booking.com',
    'airbnb' => 'Airbnb',
    'expedia' => 'Expedia',
    'vrbo' => 'Vrbo',
    'tripadvisor' => 'Tripadvisor',
    'other' => 'Other',
];
$bySource['airbnb'] = [
    'name' => 'Airbnb',
    'bookings' => 0,
    'booked_value' => 0.0,
    'paid' => 0.0,
];

try {
    $connection = database_connection();
    $currentYearRow = $connection->query('SELECT YEAR(CURDATE()) AS current_year')->fetch_assoc();
    $currentYear = is_array($currentYearRow) ? (int) $currentYearRow['current_year'] : 0;
    if ($currentYear < 1000 || $currentYear > 9999) {
        throw new RuntimeException('The database did not return a valid current year.');
    }

    $yearResult = $connection->query(
        'SELECT DISTINCT YEAR(start_date) AS report_year
        FROM bookings
        WHERE start_date IS NOT NULL
            AND YEAR(start_date) > 0
            AND COALESCE(is_active, 1) = 1
            AND COALESCE(booking_source, \'\') <> \'blocked\'
        ORDER BY report_year DESC'
    );
    foreach ($yearResult->fetch_all(MYSQLI_ASSOC) as $yearRow) {
        $year = (int) ($yearRow['report_year'] ?? 0);
        if ($year > 0) {
            $availableYears[] = $year;
        }
    }
    if (!in_array($currentYear, $availableYears, true)) {
        $availableYears[] = $currentYear;
    }
    rsort($availableYears, SORT_NUMERIC);

    $requestedYear = $_GET['year'] ?? (string) $currentYear;
    $validatedYear = filter_var(
        $requestedYear,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1000, 'max_range' => 9999]]
    );
    if (!is_int($validatedYear) || !in_array($validatedYear, $availableYears, true)) {
        $loadError = 'Choose a valid reporting year.';
    } else {
        $selectedYear = $validatedYear;
    }

    $apartmentResult = $connection->query('SELECT id, room_name FROM apartments ORDER BY id');
    $apartments = $apartmentResult->fetch_all(MYSQLI_ASSOC);
    $roomCount = count($apartments);
    foreach ($apartments as $apartment) {
        $roomKey = (string) $apartment['id'];
        $byRoom[$roomKey] = [
            'name' => (string) $apartment['room_name'],
            'in_inventory' => true,
            'bookings' => 0,
            'booked_value' => 0.0,
            'paid' => 0.0,
            'nights' => 0,
            'occupancy' => 0.0,
            'monthly_nights' => array_fill(1, 12, 0),
            'monthly_occupancy' => array_fill(1, 12, 0.0),
        ];
    }

    if ($loadError === '') {
        $yearStart = admin_report_date(sprintf('%04d-01-01', $selectedYear));
        $yearEnd = $yearStart->modify('+1 year');
        $yearDays = (int) $yearStart->diff($yearEnd)->format('%a');

        for ($monthNumber = 1; $monthNumber <= 12; $monthNumber++) {
            $monthStart = $yearStart->modify('+' . ($monthNumber - 1) . ' months');
            $monthEnd = $monthStart->modify('+1 month');
            $monthly[$monthNumber] = [
                'label' => $monthStart->format('F'),
                'bookings' => 0,
                'booked_value' => 0.0,
                'paid' => 0.0,
                'nights' => 0,
                'days' => (int) $monthStart->diff($monthEnd)->format('%a'),
                'occupancy' => 0.0,
            ];
        }

        $windowStart = $yearStart->format('Y-m-d H:i:s');
        $windowEnd = $yearEnd->format('Y-m-d H:i:s');
        $statement = $connection->prepare(
            'SELECT
                b.apartment_id,
                COALESCE(r.room_name, NULLIF(b.apartment_name_snapshot, \'\'), \'Unassigned\') AS room_name,
                DATE(b.start_date) AS check_in_day,
                DATE(b.end_date) AS check_out_day,
                b.booking_source,
                b.total_price,
                b.advance_paid
            FROM bookings b
            LEFT JOIN apartments r ON r.id = b.apartment_id
            WHERE COALESCE(b.is_active, 1) = 1
                AND COALESCE(b.booking_source, \'\') <> \'blocked\'
                AND b.end_date > ?
                AND b.start_date < ?
            ORDER BY b.start_date ASC, room_name ASC, b.id ASC'
        );
        $statement->bind_param('ss', $windowStart, $windowEnd);
        $statement->execute();
        $occupiedNights = [];

        foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $booking) {
            $checkInDate = admin_report_date((string) $booking['check_in_day']);
            $checkOutDate = admin_report_date((string) $booking['check_out_day']);
            $roomKey = $booking['apartment_id'] === null ? 'unassigned' : (string) $booking['apartment_id'];
            $roomName = trim((string) $booking['room_name']);
            if ($roomName === '') {
                $roomName = 'Unassigned';
            }
            if (!isset($byRoom[$roomKey])) {
                $byRoom[$roomKey] = [
                    'name' => 'Unassigned — ' . $roomName,
                    'in_inventory' => false,
                    'bookings' => 0,
                    'booked_value' => 0.0,
                    'paid' => 0.0,
                    'nights' => 0,
                    'occupancy' => 0.0,
                    'monthly_nights' => array_fill(1, 12, 0),
                    'monthly_occupancy' => array_fill(1, 12, 0.0),
                ];
            }

            if ($checkInDate >= $yearStart && $checkInDate < $yearEnd) {
                $monthNumber = (int) $checkInDate->format('n');
                $bookedValue = (float) ($booking['total_price'] ?? 0);
                $sourceValue = strtolower(trim((string) ($booking['booking_source'] ?? '')));
                $sourceKey = preg_replace('/[^a-z0-9]+/', '', $sourceValue) ?? '';
                $sourceKey = $sourceKey !== '' ? $sourceKey : 'other';
                $sourceKey = match ($sourceKey) {
                    'bookingcom' => 'booking',
                    'airbnbcom' => 'airbnb',
                    default => $sourceKey,
                };
                $paid = $sourceKey === 'airbnb'
                    ? $bookedValue
                    : (float) ($booking['advance_paid'] ?? 0);
                $sourceLabel = $sourceLabels[$sourceKey] ?? ucfirst($sourceKey);

                $monthly[$monthNumber]['bookings']++;
                $monthly[$monthNumber]['booked_value'] += $bookedValue;
                $monthly[$monthNumber]['paid'] += $paid;
                $byRoom[$roomKey]['bookings']++;
                $byRoom[$roomKey]['booked_value'] += $bookedValue;
                $byRoom[$roomKey]['paid'] += $paid;
                if (!isset($bySource[$sourceKey])) {
                    $bySource[$sourceKey] = [
                        'name' => $sourceLabel,
                        'bookings' => 0,
                        'booked_value' => 0.0,
                        'paid' => 0.0,
                    ];
                }
                $bySource[$sourceKey]['bookings']++;
                $bySource[$sourceKey]['booked_value'] += $bookedValue;
                $bySource[$sourceKey]['paid'] += $paid;
                $totals['balance_due'] += $bookedValue - $paid;
            }

            $night = $checkInDate < $yearStart ? $yearStart : $checkInDate;
            $lastNight = $checkOutDate > $yearEnd ? $yearEnd : $checkOutDate;
            if ($byRoom[$roomKey]['in_inventory']) {
                while ($night < $lastNight) {
                    $occupiedNights[$roomKey][$night->format('Y-m-d')] = true;
                    $night = $night->modify('+1 day');
                }
            }
        }

        foreach ($occupiedNights as $roomKey => $dates) {
            foreach (array_keys($dates) as $date) {
                $monthNumber = (int) substr($date, 5, 2);
                $monthly[$monthNumber]['nights']++;
                $byRoom[$roomKey]['nights']++;
                $byRoom[$roomKey]['monthly_nights'][$monthNumber]++;
            }
        }

        foreach ($monthly as $monthNumber => &$month) {
            $roomNightsAvailable = $roomCount * $month['days'];
            $month['occupancy'] = $roomNightsAvailable > 0
                ? ($month['nights'] / $roomNightsAvailable) * 100
                : 0.0;
            $totals['bookings'] += $month['bookings'];
            $totals['booked_value'] += $month['booked_value'];
            $totals['paid'] += $month['paid'];
            $totals['nights'] += $month['nights'];
            $maxMonthlyValue = max($maxMonthlyValue, $month['booked_value']);
        }
        unset($month);

        $totalRoomNights = $roomCount * $yearDays;
        $totals['occupancy'] = $totalRoomNights > 0
            ? ($totals['nights'] / $totalRoomNights) * 100
            : 0.0;
        foreach ($byRoom as &$room) {
            $room['occupancy'] = $room['in_inventory'] && $yearDays > 0
                ? ($room['nights'] / $yearDays) * 100
                : 0.0;
            foreach ($monthly as $monthNumber => $month) {
                $room['monthly_occupancy'][$monthNumber] = $room['in_inventory'] && $month['days'] > 0
                    ? ($room['monthly_nights'][$monthNumber] / $month['days']) * 100
                    : 0.0;
            }
        }
        unset($room);

        uasort(
            $bySource,
            static fn (array $left, array $right): int => $right['booked_value'] <=> $left['booked_value']
        );
    }
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin booking reports failed: ' . $exception->getMessage());
    $loadError = 'Booking reports could not be loaded. Check the existing database connection and required booking tables.';
}

require __DIR__ . '/layout.php';
admin_render_header('Booking summary', 'reports');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Performance</p>
            <h1>Booking summary</h1>
            <p class="admin-page-heading__description">Review booking value, payments and room occupancy by year.</p>
        </div>
        <form method="get" action="reports.php" class="admin-report-year-form">
            <label for="report-year">
                Report year
                <select id="report-year" name="year" data-auto-submit>
                    <?php foreach ($availableYears as $year): ?>
                        <option value="<?= e((string) $year) ?>"<?= $year === $selectedYear ? ' selected' : '' ?>><?= e((string) $year) ?></option>
                    <?php endforeach; ?>
                </select>
            </label>
        </form>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <div class="admin-report-summary">
            <article class="admin-report-summary__card">
                <span>Booked value</span>
                <strong><?= e(admin_report_money($totals['booked_value'])) ?> €</strong>
                <small><?= $totals['bookings'] ?> bookings starting in <?= e((string) $selectedYear) ?></small>
            </article>
            <article class="admin-report-summary__card">
                <span>Paid toward bookings</span>
                <strong><?= e(admin_report_money($totals['paid'])) ?> €</strong>
                <small>Airbnb bookings are assumed paid in full</small>
            </article>
            <article class="admin-report-summary__card">
                <span>Balance due</span>
                <strong><?= e(admin_report_money($totals['balance_due'])) ?> €</strong>
                <small>Booked value less assumed or recorded paid amounts</small>
            </article>
            <article class="admin-report-summary__card">
                <span>Room occupancy</span>
                <strong><?= e(admin_report_percent($totals['occupancy'])) ?></strong>
                <small><?= $totals['nights'] ?> booked room nights in <?= e((string) $selectedYear) ?></small>
            </article>
        </div>

        <p class="admin-report-note">
            Booked value and payments are grouped by check-in month. Airbnb bookings are assumed paid in full; other sources use the saved paid amount. Active feed bookings are included even when marked as blocked; entries with source “blocked” and inactive bookings are excluded. Unassigned bookings remain in revenue totals but are excluded from occupancy.
        </p>

        <section class="admin-report-section" aria-labelledby="monthly-report-heading">
            <header class="admin-report-section__header">
                <div>
                    <p class="eyebrow">Month by month</p>
                    <h2 id="monthly-report-heading"><?= e((string) $selectedYear) ?> performance</h2>
                </div>
            </header>
            <div class="admin-report-table-wrap">
                <table class="table admin-report-table">
                    <thead>
                        <tr>
                            <th scope="col">Month</th>
                            <th scope="col">Bookings</th>
                            <th scope="col">Booked value</th>
                            <th scope="col">Paid</th>
                            <th scope="col">Room nights</th>
                            <th scope="col">Occupancy</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly as $month): ?>
                            <?php $barWidth = $maxMonthlyValue > 0 ? ($month['booked_value'] / $maxMonthlyValue) * 100 : 0; ?>
                            <tr>
                                <th scope="row"><?= e($month['label']) ?></th>
                                <td><?= $month['bookings'] ?></td>
                                <td>
                                    <div class="admin-report-value">
                                        <span class="admin-report-value__bar" aria-hidden="true"><span style="width: <?= e(number_format($barWidth, 1, '.', '')) ?>%"></span></span>
                                        <strong><?= e(admin_report_money($month['booked_value'])) ?> €</strong>
                                    </div>
                                </td>
                                <td><?= e(admin_report_money($month['paid'])) ?> €</td>
                                <td><?= $month['nights'] ?></td>
                                <td><?= e(admin_report_percent($month['occupancy'])) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="admin-report-section" aria-labelledby="room-occupancy-heading">
            <header class="admin-report-section__header">
                <div>
                    <p class="eyebrow">Seasonality</p>
                    <h2 id="room-occupancy-heading">Room occupancy by month</h2>
                </div>
            </header>
            <p class="admin-report-note">Each room’s occupied nights divided by days in the month. Villa occupancy uses all configured rooms.</p>
            <div class="admin-report-table-wrap">
                <table class="table admin-report-table admin-report-table--occupancy">
                    <thead>
                        <tr>
                            <th scope="col">Month</th>
                            <th scope="col">Villa</th>
                            <?php foreach ($apartments as $apartment): ?>
                                <th scope="col" title="<?= e((string) $apartment['room_name']) ?>"><?= e((string) $apartment['room_name']) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($monthly as $monthNumber => $month): ?>
                            <tr>
                                <th scope="row"><?= e($month['label']) ?></th>
                                <td><span class="admin-report-occupancy <?= e(admin_report_occupancy_class($month['occupancy'])) ?>"><?= e(admin_report_percent($month['occupancy'])) ?></span></td>
                                <?php foreach ($apartments as $apartment): ?>
                                    <?php
                                    $room = $byRoom[(string) $apartment['id']];
                                    $roomOccupancy = $room['monthly_occupancy'][$monthNumber] ?? 0.0;
                                    ?>
                                    <td><span class="admin-report-occupancy <?= e(admin_report_occupancy_class($roomOccupancy)) ?>"><?= e(admin_report_percent($roomOccupancy)) ?></span></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </section>

        <div class="admin-report-breakdown">
            <section class="admin-report-section" aria-labelledby="source-report-heading">
                <header class="admin-report-section__header">
                    <div>
                        <p class="eyebrow">Channels</p>
                        <h2 id="source-report-heading">Revenue by source</h2>
                    </div>
                </header>
                <div class="admin-report-table-wrap">
                    <table class="table admin-report-table admin-report-table--compact">
                        <thead>
                            <tr>
                                <th scope="col">Source</th>
                                <th scope="col">Bookings</th>
                                <th scope="col">Booked value</th>
                                <th scope="col">Paid</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if ($bySource === []): ?>
                                <tr><td colspan="4">No bookings for this year.</td></tr>
                            <?php else: ?>
                                <?php foreach ($bySource as $source): ?>
                                    <tr>
                                        <th scope="row"><?= e($source['name']) ?></th>
                                        <td><?= $source['bookings'] ?></td>
                                        <td><?= e(admin_report_money($source['booked_value'])) ?> €</td>
                                        <td><?= e(admin_report_money($source['paid'])) ?> €</td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>

            <section class="admin-report-section" aria-labelledby="room-report-heading">
                <header class="admin-report-section__header">
                    <div>
                        <p class="eyebrow">Accommodation</p>
                        <h2 id="room-report-heading">Revenue by room</h2>
                    </div>
                </header>
                <div class="admin-report-table-wrap">
                    <table class="table admin-report-table admin-report-table--compact">
                        <thead>
                            <tr>
                                <th scope="col">Room</th>
                                <th scope="col">Bookings</th>
                                <th scope="col">Booked value</th>
                                <th scope="col">Paid</th>
                                <th scope="col">Occupancy</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($byRoom as $room): ?>
                                <tr>
                                    <th scope="row"><?= e($room['name']) ?></th>
                                    <td><?= $room['bookings'] ?></td>
                                    <td><?= e(admin_report_money($room['booked_value'])) ?> €</td>
                                    <td><?= e(admin_report_money($room['paid'])) ?> €</td>
                                    <td><?= $room['in_inventory'] ? e(admin_report_percent($room['occupancy'])) : '—' ?></td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if ($byRoom === []): ?>
                                <tr><td colspan="5">No rooms are configured.</td></tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    <?php endif; ?>
</div>
<?php admin_render_footer();
