<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

$arrivalGroups = [];
$departures = [];
$loadError = '';

function admin_arrival_day_label(string $date): string
{
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $dateValue === false ? $date : $dateValue->format('D, j M');
}

function admin_arrival_date_label(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    $timestamp = strtotime($date);

    return $timestamp === false ? $date : date('j M', $timestamp);
}

try {
    $connection = database_connection();
    $dateResult = $connection->query(
        "SELECT
            DATE_FORMAT(CURDATE() - INTERVAL 1 DAY, '%Y-%m-%d') AS yesterday,
            DATE_FORMAT(CURDATE(), '%Y-%m-%d') AS today,
            DATE_FORMAT(CURDATE() + INTERVAL 1 DAY, '%Y-%m-%d') AS tomorrow,
            DATE_FORMAT(CURDATE() + INTERVAL 2 DAY, '%Y-%m-%d') AS day_after_tomorrow"
    );
    $dates = $dateResult->fetch_assoc();

    if (!is_array($dates)) {
        throw new RuntimeException('The database did not return arrival dates.');
    }

    $arrivalGroups = [
        'yesterday' => [
            'title' => 'Yesterday',
            'date' => (string) $dates['yesterday'],
            'bookings' => [],
        ],
        'today' => [
            'title' => 'Today',
            'date' => (string) $dates['today'],
            'bookings' => [],
        ],
        'tomorrow' => [
            'title' => 'Tomorrow',
            'date' => (string) $dates['tomorrow'],
            'bookings' => [],
        ],
    ];
    $groupKeysByDate = [];
    foreach ($arrivalGroups as $groupKey => $group) {
        $groupKeysByDate[$group['date']] = $groupKey;
    }
    $windowStart = $arrivalGroups['yesterday']['date'] . ' 00:00:00';
    $windowEnd = (string) $dates['day_after_tomorrow'] . ' 00:00:00';

    $statement = $connection->prepare(
        'SELECT
            b.id,
            b.guest_name,
            b.start_date,
            b.end_date,
            b.booking_source,
            DATE(b.start_date) AS arrival_day,
            COALESCE(NULLIF(b.apartment_name_snapshot, \'\'), r.room_name, \'Unassigned\') AS room_name
        FROM bookings b
        LEFT JOIN apartments r ON r.id = b.apartment_id
        WHERE COALESCE(b.is_active, 1) = 1
            AND COALESCE(b.is_blocked, 0) = 0
            AND b.booking_source <> \'blocked\'
            AND b.start_date >= ?
            AND b.start_date < ?
        ORDER BY b.start_date ASC, room_name ASC, b.id DESC'
    );
    $statement->bind_param('ss', $windowStart, $windowEnd);
    $statement->execute();

    foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $booking) {
        $arrivalDay = (string) ($booking['arrival_day'] ?? '');
        $groupKey = $groupKeysByDate[$arrivalDay] ?? null;
        if (is_string($groupKey) && isset($arrivalGroups[$groupKey])) {
            $arrivalGroups[$groupKey]['bookings'][] = $booking;
        }
    }

    $departureStart = $arrivalGroups['tomorrow']['date'] . ' 00:00:00';
    $departureEnd = (string) $dates['day_after_tomorrow'] . ' 00:00:00';
    $statement = $connection->prepare(
        'SELECT
            b.id,
            b.guest_name,
            b.start_date,
            b.end_date,
            b.booking_source,
            COALESCE(NULLIF(b.apartment_name_snapshot, \'\'), r.room_name, \'Unassigned\') AS room_name
        FROM bookings b
        LEFT JOIN apartments r ON r.id = b.apartment_id
        WHERE COALESCE(b.is_active, 1) = 1
            AND COALESCE(b.is_blocked, 0) = 0
            AND b.booking_source <> \'blocked\'
            AND b.end_date >= ?
            AND b.end_date < ?
        ORDER BY b.end_date ASC, room_name ASC, b.id DESC'
    );
    $statement->bind_param('ss', $departureStart, $departureEnd);
    $statement->execute();
    $departures = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin arrivals dashboard failed: ' . $exception->getMessage());
    $loadError = 'Arrivals could not be loaded. Check the existing database connection and required booking tables.';
}

require __DIR__ . '/layout.php';
admin_render_header('Arrivals', 'dashboard');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Daily overview</p>
            <h1>Arrivals</h1>
            <p class="admin-page-heading__description">See guests checking in yesterday, today, and tomorrow.</p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-booking-action" href="bookings.php">All bookings</a>
            <a class="button button--small" href="create-booking.php">Add booking</a>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <div class="admin-arrival-groups">
            <?php foreach ($arrivalGroups as $groupKey => $group): ?>
                <?php $arrivalCount = count($group['bookings']); ?>
                <section class="admin-arrival-day admin-arrival-day--<?= e($groupKey) ?>" aria-labelledby="arrivals-<?= e($groupKey) ?>-heading">
                    <header class="admin-arrival-day__header">
                        <div>
                            <p class="eyebrow"><?= e(admin_arrival_day_label($group['date'])) ?></p>
                            <h2 id="arrivals-<?= e($groupKey) ?>-heading"><?= e($group['title']) ?></h2>
                        </div>
                        <span class="admin-arrival-day__count"><?= $arrivalCount ?> <?= $arrivalCount === 1 ? 'arrival' : 'arrivals' ?></span>
                    </header>

                    <?php if ($arrivalCount === 0): ?>
                        <p class="admin-arrival-day__empty">No arrivals scheduled.</p>
                    <?php else: ?>
                        <div class="admin-arrival-list">
                            <?php foreach ($group['bookings'] as $booking): ?>
                                <?php
                                $guestName = trim((string) ($booking['guest_name'] ?? ''));
                                $guestName = $guestName !== '' ? $guestName : 'Guest name not provided';
                                $source = strtolower(trim((string) ($booking['booking_source'] ?? '')));
                                $source = $source !== '' ? $source : 'other';
                                $sourceClass = in_array($source, ['private', 'booking', 'airbnb', 'expedia', 'vrbo', 'tripadvisor', 'other'], true)
                                    ? 'source-badge--' . $source
                                    : 'source-badge--other';
                                ?>
                                <article class="admin-arrival-card">
                                    <div class="admin-arrival-card__top">
                                        <div>
                                            <h3><?= e($guestName) ?></h3>
                                            <p><?= e((string) $booking['room_name']) ?></p>
                                        </div>
                                        <span class="source-badge <?= e($sourceClass) ?>"><?= e(ucfirst($source)) ?></span>
                                    </div>
                                    <p class="admin-arrival-card__dates">
                                        <span><?= e(admin_arrival_date_label(is_string($booking['start_date']) ? $booking['start_date'] : null)) ?></span>
                                        <span aria-label="to">→</span>
                                        <span><?= e(admin_arrival_date_label(is_string($booking['end_date']) ? $booking['end_date'] : null)) ?></span>
                                    </p>
                                    <a class="admin-arrival-card__link" href="edit-booking.php?id=<?= e((string) $booking['id']) ?>">Open booking <span aria-hidden="true">→</span></a>
                                </article>
                            <?php endforeach; ?>
                        </div>

                    <?php endif; ?>
                </section>
            <?php endforeach; ?>
        </div>
        <section class="admin-arrival-day admin-cleaning-preview" aria-labelledby="cleaning-preview-heading">
            <header class="admin-arrival-day__header">
                <div>
                    <p class="eyebrow">Cleaning preview</p>
                    <h2 id="cleaning-preview-heading">Departures tomorrow</h2>
                </div>
                <span class="admin-arrival-day__count"><?= count($departures) ?> <?= count($departures) === 1 ? 'room to prepare' : 'rooms to prepare' ?></span>
            </header>

            <?php if ($departures === []): ?>
                <p class="admin-arrival-day__empty">No rooms are scheduled for checkout tomorrow.</p>
            <?php else: ?>
                <div class="admin-arrival-list">
                    <?php foreach ($departures as $booking): ?>
                        <?php
                        $guestName = trim((string) ($booking['guest_name'] ?? ''));
                        $guestName = $guestName !== '' ? $guestName : 'Guest name not provided';
                        $source = strtolower(trim((string) ($booking['booking_source'] ?? '')));
                        $source = $source !== '' ? $source : 'other';
                        $sourceClass = in_array($source, ['private', 'booking', 'airbnb', 'expedia', 'vrbo', 'tripadvisor', 'other'], true)
                            ? 'source-badge--' . $source
                            : 'source-badge--other';
                        ?>
                        <article class="admin-arrival-card">
                            <div class="admin-arrival-card__top">
                                <div>
                                    <h3><?= e($guestName) ?></h3>
                                    <p><?= e((string) $booking['room_name']) ?></p>
                                </div>
                                <span class="source-badge <?= e($sourceClass) ?>"><?= e(ucfirst($source)) ?></span>
                            </div>
                            <p class="admin-arrival-card__dates">
                                <span>Check-out</span>
                                <span><?= e(admin_arrival_date_label(is_string($booking['end_date']) ? $booking['end_date'] : null)) ?> · 10:00</span>
                            </p>
                            <a class="admin-arrival-card__link" href="edit-booking.php?id=<?= e((string) $booking['id']) ?>">Open booking <span aria-hidden="true">→</span></a>
                        </article>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php admin_render_footer();
