<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-rate-periods.php';
require_once __DIR__ . '/../includes/booking-search.php';

admin_require_auth();

$arrivalInput = is_string($_GET['arrival'] ?? null) ? trim($_GET['arrival']) : '';
$departureInput = is_string($_GET['departure'] ?? null) ? trim($_GET['departure']) : '';
$guestsInput = is_string($_GET['guests'] ?? null) ? trim($_GET['guests']) : '2';
$hasSearch = isset($_GET['arrival']) || isset($_GET['departure']) || isset($_GET['guests']);
$error = '';
$options = [];

if ($hasSearch) {
    $arrival = admin_rate_period_parse_date($arrivalInput);
    $departure = admin_rate_period_parse_date($departureInput);
    $guests = filter_var($guestsInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if ($arrival === null || $departure === null || $departure <= $arrival || !is_int($guests)) {
        $error = 'Choose valid arrival and departure dates and a positive number of guests.';
    } else {
        try {
            $rooms = booking_search_available_rooms(database_connection(), $arrival, $departure);
            $options = booking_search_combinations($rooms, $guests);
        } catch (RuntimeException | mysqli_sql_exception | InvalidArgumentException $exception) {
            error_log('Admin room search failed: ' . $exception->getMessage());
            $error = 'Rooms and prices could not be loaded. Check the database and room rate periods.';
        }
    }
}

require __DIR__ . '/layout.php';
admin_render_header('Find rooms', 'availability');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Room planning</p>
            <h1>Find rooms</h1>
            <p class="admin-page-heading__description">Compare room combinations and the total price for a stay.</p>
        </div>
        <a class="admin-booking-action" href="availability.php">Availability calendar</a>
    </div>
    <div class="admin-alert admin-alert--error" role="status">Platform calendars are not synced yet. Check Booking.com and Airbnb before offering or holding these rooms.</div>
    <form class="admin-booking-create" method="get">
        <div class="admin-room-search-fields">
            <label class="admin-facility-field"><span>Arrival</span><input type="date" name="arrival" value="<?= e($arrivalInput) ?>" required></label>
            <label class="admin-facility-field"><span>Departure</span><input type="date" name="departure" value="<?= e($departureInput) ?>" required></label>
            <label class="admin-facility-field"><span>Guests</span><input type="number" name="guests" min="1" step="1" value="<?= e($guestsInput) ?>" required></label>
        </div>
        <div><button class="button button--small" type="submit">Find rooms</button></div>
    </form>

    <?php if ($error !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($error) ?></div>
    <?php elseif ($hasSearch): ?>
        <section class="admin-room-search-results" aria-live="polite">
            <h2>Room options</h2>
            <?php if ($options === []): ?>
                <p>No room combination without a local booking conflict fits this group.</p>
            <?php else: ?>
                <p>Prices cover the full stay. Results reflect the local booking database only.</p>
                <?php foreach ($options as $option): ?>
                    <article class="admin-calendar-export">
                        <h3>Up to <?= e((string) $option['capacity']) ?> guests</h3>
                        <ul>
                            <?php foreach ($option['rooms'] as $room): ?>
                                <li><?= e((string) $room['room_name']) ?> · <?= e((string) $room['capacity']) ?> guests
                                    <?php if ($room['total_cents'] !== null): ?> · €<?= e(number_format($room['total_cents'] / 100, 2, '.', ',')) ?><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                        <strong><?= $option['total_cents'] === null ? 'Contact us for a quote' : 'Total: €' . e(number_format($option['total_cents'] / 100, 2, '.', ',')) ?></strong>
                    </article>
                <?php endforeach; ?>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php admin_render_footer(); ?>
