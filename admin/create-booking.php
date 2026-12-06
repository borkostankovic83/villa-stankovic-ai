<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/booking-availability.php';

admin_require_auth();

function admin_parse_booking_day(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        $date === false
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $date;
}

$connection = null;
$apartments = [];
$apartmentImages = [];
$errorMessage = '';
$values = [
    'entry_type' => 'private',
    'apartment_id' => '',
    'start_date' => '',
    'end_date' => '',
    'guest_name' => '',
    'guest_email' => '',
    'guest_phone' => '',
    'total_price' => '0.00',
    'advance_paid' => '0.00',
    'note' => '',
];
$transactionOpen = false;

try {
    $connection = database_connection();
    $apartmentResult = $connection->query('SELECT id, room_name, capacity FROM apartments ORDER BY id');
    $apartments = $apartmentResult->fetch_all(MYSQLI_ASSOC);

    $stayDefinitions = require __DIR__ . '/../includes/stays.php';
    foreach ($stayDefinitions as $stay) {
        $apartmentImages[strtolower((string) $stay['name'])] = (string) $stay['image'];
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
            $errorMessage = 'Your session expired. Reload the page and try again.';
        } else {
            foreach ($values as $field => $default) {
                if (is_string($_POST[$field] ?? null)) {
                    $values[$field] = trim($_POST[$field]);
                }
            }

            $apartmentId = filter_var(
                $values['apartment_id'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $startDay = admin_parse_booking_day($values['start_date']);
            $endDay = admin_parse_booking_day($values['end_date']);
            $entryType = $values['entry_type'];

            if (
                !is_int($apartmentId)
                || !in_array($entryType, ['private', 'blocked'], true)
                || $startDay === null
                || $endDay === null
                || $endDay <= $startDay
            ) {
                $errorMessage = 'Choose a room and valid arrival and departure dates.';
            } elseif (strlen($values['note']) > 255) {
                $errorMessage = 'Notes must be 255 characters or fewer.';
            }

            $guestName = null;
            $guestEmail = null;
            $guestPhone = null;
            $totalPrice = 0.0;
            $advancePaid = 0.0;
            $paymentStatus = 'unpaid';
            $bookingSource = 'blocked';
            $isBlocked = 1;
            $note = $values['note'] === '' ? null : $values['note'];

            if ($errorMessage === '' && $entryType === 'private') {
                $totalInput = $values['total_price'] === '' ? '0' : $values['total_price'];
                $paidInput = $values['advance_paid'] === '' ? '0' : $values['advance_paid'];
                if (
                    $values['guest_name'] === ''
                    || strlen($values['guest_name']) > 100
                    || strlen($values['guest_email']) > 255
                    || strlen($values['guest_phone']) > 50
                    || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $totalInput)
                    || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $paidInput)
                    || (
                        $values['guest_email'] !== ''
                        && filter_var($values['guest_email'], FILTER_VALIDATE_EMAIL) === false
                    )
                ) {
                    $errorMessage = 'Enter a guest name, valid contact details, and non-negative payment amounts.';
                } else {
                    $guestName = $values['guest_name'];
                    $guestEmail = $values['guest_email'] === '' ? null : $values['guest_email'];
                    $guestPhone = $values['guest_phone'] === '' ? null : $values['guest_phone'];
                    $totalPrice = (float) $totalInput;
                    $advancePaid = (float) $paidInput;
                    if ($advancePaid > $totalPrice) {
                        $errorMessage = 'The paid amount cannot be greater than the total price.';
                    } elseif ($totalPrice > 0 && $advancePaid >= $totalPrice) {
                        $paymentStatus = 'paid';
                    } elseif ($advancePaid > 0) {
                        $paymentStatus = 'partial';
                    }
                    $bookingSource = 'private';
                    $isBlocked = 0;
                }
            }

            if ($errorMessage === '') {
                $startDateTime = $startDay->setTime(11, 0);
                $endDateTime = $endDay->setTime(10, 0);
                $connection->begin_transaction();
                $transactionOpen = true;

                $roomLock = $connection->prepare('SELECT room_name FROM apartments WHERE id = ? FOR UPDATE');
                $roomLock->bind_param('i', $apartmentId);
                $roomLock->execute();
                $room = $roomLock->get_result()->fetch_assoc();

                if (!is_array($room)) {
                    $errorMessage = 'That room could not be found. Refresh and choose another room.';
                } elseif (admin_booking_has_conflict($connection, $apartmentId, $startDateTime, $endDateTime)) {
                    $errorMessage = 'Those dates are no longer available for that room. Choose another range.';
                } else {
                    $snapshot = (string) $room['room_name'];
                    $startValue = $startDateTime->format('Y-m-d H:i:s');
                    $endValue = $endDateTime->format('Y-m-d H:i:s');
                    $insert = $connection->prepare(
                        'INSERT INTO bookings (
                            apartment_id, apartment_name_snapshot, guest_name, guest_email, guest_phone,
                            start_date, end_date, booking_source, total_price, advance_paid, external_uid,
                            is_blocked, is_active, payment_status, note, manual_override
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NULL, ?, 1, ?, ?, 1)'
                    );
                    $insert->bind_param(
                        'isssssssddiss',
                        $apartmentId,
                        $snapshot,
                        $guestName,
                        $guestEmail,
                        $guestPhone,
                        $startValue,
                        $endValue,
                        $bookingSource,
                        $totalPrice,
                        $advancePaid,
                        $isBlocked,
                        $paymentStatus,
                        $note
                    );
                    $insert->execute();
                    $connection->commit();
                    $transactionOpen = false;

                    header('Location: bookings.php?created=1', true, 303);
                    exit;
                }

                if ($transactionOpen) {
                    $connection->rollback();
                    $transactionOpen = false;
                }
            }
        }
    }
} catch (RuntimeException | mysqli_sql_exception $exception) {
    if ($transactionOpen && $connection instanceof mysqli) {
        $connection->rollback();
    }
    error_log('Admin booking creation failed: ' . $exception->getMessage());
    $errorMessage = 'The booking could not be saved. Check the database connection and try again.';
}

$selectedApartmentId = filter_var(
    $values['apartment_id'],
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if (!is_int($selectedApartmentId) && $apartments !== []) {
    $selectedApartmentId = (int) $apartments[0]['id'];
}
$selectedApartment = null;
foreach ($apartments as $apartment) {
    if ((int) $apartment['id'] === $selectedApartmentId) {
        $selectedApartment = $apartment;
        break;
    }
}
$selectedImage = is_array($selectedApartment)
    ? ($apartmentImages[strtolower((string) $selectedApartment['room_name'])] ?? 'stays/stay-terrace.jpg')
    : 'stays/stay-terrace.jpg';

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header('Add booking', 'bookings');
?>
<div class="container admin-content admin-booking-page">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Reservation calendar</p>
            <h1>Add booking</h1>
            <p class="admin-page-heading__description">Choose a room and dates. Imported bookings and blocks are included in availability.</p>
        </div>
        <a class="admin-booking-action" href="bookings.php">Back to bookings</a>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <?php if ($apartments === []): ?>
        <div class="admin-alert admin-alert--error" role="alert">No rooms are available to book. Check the apartments table.</div>
    <?php else: ?>
        <form method="post" action="create-booking.php" class="admin-booking-create" id="booking-create-form">
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
            <input type="hidden" name="start_date" id="booking-start-date" value="<?= e($values['start_date']) ?>">
            <input type="hidden" name="end_date" id="booking-end-date" value="<?= e($values['end_date']) ?>">

            <fieldset class="admin-booking-create__mode">
                <legend>What are you adding?</legend>
                <label>
                    <input type="radio" name="entry_type" value="private"<?= $values['entry_type'] === 'private' ? ' checked' : '' ?>>
                    <span>Private booking</span>
                </label>
                <label>
                    <input type="radio" name="entry_type" value="blocked"<?= $values['entry_type'] === 'blocked' ? ' checked' : '' ?>>
                    <span>Close dates</span>
                </label>
            </fieldset>

            <div class="admin-booking-create__room">
                <label class="admin-facility-field" for="booking-apartment">
                    <span>Room</span>
                    <select id="booking-apartment" name="apartment_id" required>
                        <?php foreach ($apartments as $apartment): ?>
                            <?php $roomImage = $apartmentImages[strtolower((string) $apartment['room_name'])] ?? 'stays/stay-terrace.jpg'; ?>
                            <option
                                value="<?= e((string) $apartment['id']) ?>"
                                data-image="../assets/images/<?= e($roomImage) ?>"
                                data-name="<?= e((string) $apartment['room_name']) ?>"
                                data-capacity="<?= e((string) $apartment['capacity']) ?>"
                                <?= (int) $apartment['id'] === $selectedApartmentId ? 'selected' : '' ?>
                            ><?= e((string) $apartment['room_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <div class="admin-booking-room-preview">
                    <img src="../assets/images/<?= e($selectedImage) ?>" alt="" id="booking-room-image">
                    <div>
                        <strong id="booking-room-name"><?= e(is_array($selectedApartment) ? (string) $selectedApartment['room_name'] : '') ?></strong>
                        <?php if (is_array($selectedApartment)): ?>
                            <span id="booking-room-capacity"><?= e((string) $selectedApartment['capacity']) ?> guests maximum</span>
                        <?php else: ?>
                            <span id="booking-room-capacity"></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <section class="admin-booking-calendar" aria-labelledby="booking-calendar-heading">
                <div class="admin-booking-calendar__heading">
                    <div>
                        <h2 id="booking-calendar-heading">Choose dates</h2>
                        <p>Tap an arrival date, then a departure date. Busy nights are unavailable.</p>
                    </div>
                    <div class="admin-booking-calendar__controls">
                        <button type="button" class="admin-booking-calendar__nav" id="booking-month-previous" aria-label="Previous month">‹</button>
                        <strong id="booking-month-label"></strong>
                        <button type="button" class="admin-booking-calendar__nav" id="booking-month-next" aria-label="Next month">›</button>
                    </div>
                </div>
                <div class="admin-booking-calendar__grid" id="booking-calendar-grid" aria-live="polite"></div>
                <p class="admin-booking-calendar__selection" id="booking-calendar-selection" role="status">No dates selected.</p>
                <div class="admin-booking-calendar__legend" aria-label="Calendar key">
                    <span><i class="is-available"></i> Available</span>
                    <span><i class="is-unavailable"></i> Unavailable</span>
                    <span><i class="is-selected"></i> Selected</span>
                </div>
                <p class="admin-booking-calendar__message" id="booking-calendar-message" role="status"></p>
            </section>

            <section class="admin-booking-private-fields" id="booking-private-fields" aria-label="Private booking details">
                <h2>Guest and payment details</h2>
                <div class="admin-booking-create__fields">
                    <label class="admin-facility-field">
                        <span>Guest name</span>
                        <input type="text" name="guest_name" maxlength="100" autocomplete="name" value="<?= e($values['guest_name']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Email address <small>(optional)</small></span>
                        <input type="email" name="guest_email" maxlength="255" autocomplete="email" value="<?= e($values['guest_email']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Phone <small>(optional)</small></span>
                        <input type="tel" name="guest_phone" maxlength="50" autocomplete="tel" value="<?= e($values['guest_phone']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Total price (€) <small>(optional)</small></span>
                        <input type="number" name="total_price" min="0" max="99999999.99" step="0.01" value="<?= e($values['total_price']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Paid (€) <small>(optional)</small></span>
                        <input type="number" name="advance_paid" min="0" max="99999999.99" step="0.01" value="<?= e($values['advance_paid']) ?>">
                    </label>
                </div>
            </section>

            <label class="admin-facility-field admin-booking-create__note">
                <span>Note <small>(optional)</small></span>
                <textarea name="note" rows="3" maxlength="255"><?= e($values['note']) ?></textarea>
            </label>

            <div class="admin-booking-create__actions">
                <button class="button button--small" type="submit">Save booking</button>
                <a class="admin-booking-action" href="bookings.php">Cancel</a>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php
admin_render_footer('admin-create-booking.js');
?>
