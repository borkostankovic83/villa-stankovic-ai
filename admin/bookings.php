<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

$bookings = [];
$loadError = '';
try {
    $connection = database_connection();
    $result = $connection->query(
        'SELECT
            b.id,
            b.guest_name,
            b.guest_email,
            b.guest_phone,
            b.start_date,
            b.end_date,
            b.booking_source,
            b.total_price,
            b.advance_paid,
            (b.total_price - b.advance_paid) AS balance_due,
            b.note,
            COALESCE(b.apartment_name_snapshot, r.room_name, \'Unassigned\') AS room_name
        FROM bookings b
        LEFT JOIN apartments r ON r.id = b.apartment_id
        ORDER BY (b.end_date < CURDATE()), b.start_date ASC, b.id DESC'
    );
    $bookings = $result->fetch_all(MYSQLI_ASSOC);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin booking list failed: ' . $exception->getMessage());
    $loadError = 'Bookings could not be loaded. Check the existing database connection and required booking tables.';
}

function admin_format_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }

    $timestamp = strtotime($date);
    return $timestamp === false ? $date : date('d M Y', $timestamp);
}

function admin_source_class(?string $source): string
{
    $source = strtolower($source ?? '');
    $knownSources = ['private', 'booking', 'airbnb', 'expedia', 'blocked', 'vrbo', 'tripadvisor', 'other'];

    return in_array($source, $knownSources, true) ? 'source-badge--' . $source : 'source-badge--other';
}

function admin_source_label(?string $source): string
{
    $labels = [
        'private' => 'Private',
        'booking' => 'Booking',
        'airbnb' => 'Airbnb',
        'expedia' => 'Expedia',
        'blocked' => 'Blocked',
    ];
    $normalizedSource = strtolower($source ?? '');

    return $labels[$normalizedSource] ?? ($source ?? 'Other');
}

function admin_money(mixed $value): string
{
    return number_format((float) $value, 2, '.', ',');
}

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header('Bookings', 'bookings');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Your reservation overview</p>
            <h1>Bookings</h1>
            <p class="admin-page-heading__description">Review arrivals, guests, booking sources and outstanding balances.</p>
        </div>
        <?php if ($loadError === ''): ?>
            <div class="admin-page-heading__actions">
                <span class="admin-count"><?= count($bookings) ?> <?= count($bookings) === 1 ? 'booking' : 'bookings' ?></span>
                <a class="button button--small" href="calendar-exports.php">Calendar links</a>
                <a class="button button--small" href="create-booking.php">Add booking</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
        <div class="admin-setup-note">
            <h2>Booking tables are unavailable</h2>
            <p>Import the legacy booking data into the <code>bookings</code> and <code>apartments</code> tables before reservations can appear. Creating an admin account does not change booking data.</p>
        </div>
    <?php else: ?>
        <?php if (isset($_GET['deleted'])): ?>
            <div class="admin-alert" role="status">Booking deleted from the Villa Stankovic database only.</div>
        <?php elseif (isset($_GET['created'])): ?>
            <div class="admin-alert" role="status">Booking saved to the Villa Stankovic database.</div>
        <?php elseif (isset($_GET['updated'])): ?>
            <div class="admin-alert" role="status">Booking updated in the Villa Stankovic database.</div>
        <?php elseif (isset($_GET['not_found'])): ?>
            <div class="admin-alert admin-alert--error" role="alert">That booking no longer exists.</div>
        <?php elseif (isset($_GET['delete_error'])): ?>
            <div class="admin-alert admin-alert--error" role="alert">The booking could not be deleted. Refresh the list and try again.</div>
        <?php endif; ?>
        <div class="admin-list-toolbar">
            <label for="booking-search">Search bookings</label>
            <input class="form-control" id="booking-search" type="search" placeholder="Guest, room, source or note" autocomplete="off">
        </div>
        <div class="admin-table-wrap">
            <table class="table admin-bookings-table">
                <thead>
                    <tr>
                        <th scope="col">Apartment / room</th>
                        <th scope="col">Guest</th>
                        <th scope="col">Dates</th>
                        <th scope="col">Source</th>
                        <th scope="col">Paid</th>
                        <th scope="col">Total</th>
                        <th scope="col">Due</th>
                        <th scope="col" aria-label="Booking actions"></th>
                    </tr>
                </thead>
                <tbody id="booking-table-body">
                    <?php foreach ($bookings as $booking): ?>
                        <?php $balanceDue = (float) $booking['balance_due']; ?>
                        <tr>
                            <td data-label="Room"><strong><?= e((string) $booking['room_name']) ?></strong></td>
                            <td data-label="Guest">
                                <strong><?= e((string) $booking['guest_name']) ?></strong>
                                <?php if (!empty($booking['guest_email'])): ?><a class="admin-booking-contact" href="mailto:<?= e((string) $booking['guest_email']) ?>"><?= e((string) $booking['guest_email']) ?></a><?php endif; ?>
                                <?php if (!empty($booking['guest_phone'])): ?><a class="admin-booking-contact" href="tel:<?= e((string) $booking['guest_phone']) ?>"><?= e((string) $booking['guest_phone']) ?></a><?php endif; ?>
                            </td>
                            <td data-label="Dates">
                                <span class="admin-booking-date"><?= e(admin_format_date(is_string($booking['start_date']) ? $booking['start_date'] : null)) ?></span>
                                <span class="admin-booking-date"><span class="admin-date-separator" aria-label="to">→</span><?= e(admin_format_date(is_string($booking['end_date']) ? $booking['end_date'] : null)) ?></span>
                            </td>
                            <td data-label="Source"><span class="source-badge <?= e(admin_source_class(is_string($booking['booking_source']) ? $booking['booking_source'] : null)) ?>"><?= e(admin_source_label(is_string($booking['booking_source']) ? $booking['booking_source'] : null)) ?></span></td>
                            <td data-label="Paid"><?= e(admin_money($booking['advance_paid'])) ?> €</td>
                            <td data-label="Total"><?= e(admin_money($booking['total_price'])) ?> €</td>
                            <td data-label="Due" class="<?= $balanceDue > 0 ? 'admin-balance-due' : 'admin-balance-settled' ?>"><?= e(admin_money($balanceDue)) ?> €</td>
                            <td data-label="Actions">
                                <div class="admin-booking-actions">
                                    <?php if (!empty($booking['note'])): ?><span class="admin-booking-note"><strong>Note:</strong> <?= e((string) $booking['note']) ?></span><?php endif; ?>
                                    <a class="admin-booking-action" href="edit-booking.php?id=<?= e((string) $booking['id']) ?>">Edit</a>
                                    <form method="post" action="delete-booking.php" onsubmit="return confirm('Delete this booking permanently from the Villa Stankovic database? This will not update Airbnb or Booking.com.')">
                                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                        <input type="hidden" name="booking_id" value="<?= e((string) $booking['id']) ?>">
                                        <button class="admin-booking-action admin-booking-action--delete" type="submit">Delete</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if ($bookings === []): ?>
                <div class="admin-empty-state">
                    <h2>No bookings yet</h2>
                    <p>When bookings are added to the existing system, they will appear here.</p>
                </div>
            <?php else: ?>
                <p class="admin-no-results" id="booking-no-results" hidden>No bookings match that search.</p>
            <?php endif; ?>
        </div>
        <p class="admin-booking-sync-note">Edits and deletions here only change the Villa Stankovic database. They do not update Booking.com, Airbnb, or calendar feeds.</p>
    <?php endif; ?>
</div>
<?php
admin_render_footer('admin-bookings.js');
?>
