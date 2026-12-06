<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

function admin_parse_booking_datetime(string $value): ?DateTimeImmutable
{
    foreach (['!Y-m-d\TH:i:s', '!Y-m-d\TH:i'] as $format) {
        $date = DateTimeImmutable::createFromFormat($format, $value);
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $date !== false
            && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        ) {
            return $date;
        }
    }

    return null;
}

$bookingId = filter_var(
    $_POST['booking_id'] ?? $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
$booking = null;
$apartments = [];
$errorMessage = '';

try {
    if (!is_int($bookingId)) {
        $errorMessage = 'Choose a valid booking to edit.';
    } else {
        $connection = database_connection();
        $lookup = $connection->prepare('SELECT * FROM bookings WHERE id = ?');
        $lookup->bind_param('i', $bookingId);
        $lookup->execute();
        $booking = $lookup->get_result()->fetch_assoc();

        if (!is_array($booking)) {
            $errorMessage = 'That booking no longer exists.';
        } else {
            $apartmentResult = $connection->query('SELECT id, room_name FROM apartments ORDER BY id');
            $apartments = $apartmentResult->fetch_all(MYSQLI_ASSOC);

            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
                    $errorMessage = 'Your session expired. Reload the page and try again.';
                } else {
                    $textFields = ['guest_name', 'guest_email', 'guest_phone', 'start_date', 'end_date', 'booking_source', 'payment_status', 'note', 'apartment_id'];
                    $values = [];
                    foreach ($textFields as $field) {
                        $value = $_POST[$field] ?? '';
                        if (!is_string($value)) {
                            $values = [];
                            break;
                        }
                        $values[$field] = trim($value);
                    }

                    $sourceValues = ['private', 'booking', 'airbnb', 'expedia', 'blocked'];
                    $paymentValues = ['unpaid', 'partial', 'paid'];
                    $totalInput = $_POST['total_price'] ?? '';
                    $paidInput = $_POST['advance_paid'] ?? '';
                    $activeInput = $_POST['is_active'] ?? '';
                    $blockedInput = $_POST['is_blocked'] ?? '';
                    $startDate = isset($values['start_date']) ? admin_parse_booking_datetime($values['start_date']) : null;
                    $endDate = isset($values['end_date']) ? admin_parse_booking_datetime($values['end_date']) : null;

                    if (
                        count($values) !== count($textFields)
                        || !is_string($totalInput)
                        || !is_string($paidInput)
                        || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $totalInput)
                        || !preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $paidInput)
                        || !is_string($activeInput)
                        || !in_array($activeInput, ['0', '1'], true)
                        || !is_string($blockedInput)
                        || !in_array($blockedInput, ['0', '1'], true)
                        || $startDate === null
                        || $endDate === null
                        || $endDate <= $startDate
                        || !in_array($values['booking_source'] ?? '', $sourceValues, true)
                        || !in_array($values['payment_status'] ?? '', $paymentValues, true)
                        || strlen($values['guest_name'] ?? '') > 400
                        || strlen($values['guest_email'] ?? '') > 1020
                        || strlen($values['guest_phone'] ?? '') > 200
                        || strlen($values['note'] ?? '') > 1020
                        || (
                            ($values['guest_email'] ?? '') !== ''
                            && filter_var($values['guest_email'], FILTER_VALIDATE_EMAIL) === false
                        )
                    ) {
                        $errorMessage = 'Check the booking details, dates, email address, and payment amounts.';
                    } else {
                        $apartmentId = null;
                        $snapshot = (string) $booking['apartment_name_snapshot'];
                        if ($values['apartment_id'] !== '') {
                            $apartmentId = filter_var($values['apartment_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                            $selectedApartment = null;
                            foreach ($apartments as $apartment) {
                                if ((int) $apartment['id'] === $apartmentId) {
                                    $selectedApartment = $apartment;
                                    break;
                                }
                            }
                            if (!is_int($apartmentId) || !is_array($selectedApartment)) {
                                $errorMessage = 'Choose an available apartment or keep the historical apartment unassigned.';
                            } else {
                                $snapshot = (string) $selectedApartment['room_name'];
                            }
                        }

                        if ($errorMessage === '') {
                            $guestName = $values['guest_name'] === '' ? null : $values['guest_name'];
                            $guestEmail = $values['guest_email'] === '' ? null : $values['guest_email'];
                            $guestPhone = $values['guest_phone'] === '' ? null : $values['guest_phone'];
                            $note = $values['note'] === '' ? null : $values['note'];
                            $startValue = $startDate->format('Y-m-d H:i:s');
                            $endValue = $endDate->format('Y-m-d H:i:s');
                            $source = $values['booking_source'];
                            $totalPrice = (float) $totalInput;
                            $advancePaid = (float) $paidInput;
                            $paymentStatus = $values['payment_status'];
                            $isActive = (int) $activeInput;
                            $isBlocked = (int) $blockedInput;
                            $manualOverride = 1;

                            $update = $connection->prepare(
                                'UPDATE bookings
                                SET apartment_id = ?, apartment_name_snapshot = ?, guest_name = ?, guest_email = ?,
                                    guest_phone = ?, start_date = ?, end_date = ?, booking_source = ?,
                                    total_price = ?, advance_paid = ?, payment_status = ?, note = ?,
                                    is_active = ?, is_blocked = ?, manual_override = ?
                                WHERE id = ?'
                            );
                            $update->bind_param(
                                'isssssssddssiiii',
                                $apartmentId,
                                $snapshot,
                                $guestName,
                                $guestEmail,
                                $guestPhone,
                                $startValue,
                                $endValue,
                                $source,
                                $totalPrice,
                                $advancePaid,
                                $paymentStatus,
                                $note,
                                $isActive,
                                $isBlocked,
                                $manualOverride,
                                $bookingId
                            );
                            $update->execute();

                            header('Location: bookings.php?updated=1', true, 303);
                            exit;
                        }
                    }

                    foreach ($textFields as $field) {
                        if (is_string($_POST[$field] ?? null)) {
                            $booking[$field] = trim($_POST[$field]);
                        }
                    }
                    if (is_string($totalInput)) {
                        $booking['total_price'] = $totalInput;
                    }
                    if (is_string($paidInput)) {
                        $booking['advance_paid'] = $paidInput;
                    }
                    $booking['is_active'] = $activeInput === '1' ? 1 : 0;
                    $booking['is_blocked'] = $blockedInput === '1' ? 1 : 0;
                }
            }
        }
    }
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin booking edit failed: ' . $exception->getMessage());
    $errorMessage = 'The booking could not be loaded or saved. Check the database connection and try again.';
}

if (is_array($booking)) {
    foreach (['start_date', 'end_date'] as $dateField) {
        $dateValue = $booking[$dateField] ?? '';
        $booking[$dateField . '_input'] = is_string($dateValue)
            ? str_replace(' ', 'T', substr($dateValue, 0, 19))
            : '';
    }
}

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header('Edit booking', 'bookings');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Reservation details</p>
            <h1>Edit booking</h1>
            <p class="admin-page-heading__description">Changes are saved to the Villa Stankovic database only. They do not update Booking.com, Airbnb, or calendar feeds.</p>
        </div>
        <a class="admin-booking-action" href="bookings.php">Back to bookings</a>
    </div>

    <?php if ($errorMessage !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <?php if (is_array($booking)): ?>
        <section class="admin-facility-create admin-booking-edit" aria-labelledby="booking-edit-heading">
            <h2 id="booking-edit-heading">Booking #<?= e((string) $booking['id']) ?></h2>
            <form method="post" action="edit-booking.php" class="admin-facility-form">
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="booking_id" value="<?= e((string) $booking['id']) ?>">
                <div class="admin-booking-edit-grid">
                    <label class="admin-facility-field">
                        <span>Apartment / room</span>
                        <select name="apartment_id">
                            <option value=""<?= $booking['apartment_id'] === null ? ' selected' : '' ?>>Unassigned — keep “<?= e((string) $booking['apartment_name_snapshot']) ?>” as the historical name</option>
                            <?php foreach ($apartments as $apartment): ?>
                                <option value="<?= e((string) $apartment['id']) ?>"<?= (string) $booking['apartment_id'] === (string) $apartment['id'] ? ' selected' : '' ?>><?= e((string) $apartment['room_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="admin-facility-field">
                        <span>Booking source</span>
                        <select name="booking_source" required>
                            <?php foreach (['private' => 'Private', 'booking' => 'Booking.com', 'airbnb' => 'Airbnb', 'expedia' => 'Expedia', 'blocked' => 'Blocked'] as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $booking['booking_source'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="admin-facility-field">
                        <span>Guest name</span>
                        <input type="text" name="guest_name" maxlength="100" value="<?= e((string) ($booking['guest_name'] ?? '')) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Email address</span>
                        <input type="email" name="guest_email" maxlength="255" value="<?= e((string) ($booking['guest_email'] ?? '')) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Phone</span>
                        <input type="text" name="guest_phone" maxlength="50" value="<?= e((string) ($booking['guest_phone'] ?? '')) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Payment status</span>
                        <select name="payment_status" required>
                            <?php foreach (['unpaid' => 'Unpaid', 'partial' => 'Partial', 'paid' => 'Paid'] as $value => $label): ?>
                                <option value="<?= e($value) ?>"<?= $booking['payment_status'] === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label class="admin-facility-field">
                        <span>Check-in</span>
                        <input type="datetime-local" name="start_date" step="1" value="<?= e((string) $booking['start_date_input']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Check-out</span>
                        <input type="datetime-local" name="end_date" step="1" value="<?= e((string) $booking['end_date_input']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Total price (€)</span>
                        <input type="number" name="total_price" min="0" max="99999999.99" step="0.01" value="<?= e(number_format((float) $booking['total_price'], 2, '.', '')) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Paid (€)</span>
                        <input type="number" name="advance_paid" min="0" max="99999999.99" step="0.01" value="<?= e(number_format((float) $booking['advance_paid'], 2, '.', '')) ?>" required>
                    </label>
                    <label class="admin-facility-field admin-booking-edit__note">
                        <span>Note</span>
                        <textarea name="note" rows="3" maxlength="255"><?= e((string) ($booking['note'] ?? '')) ?></textarea>
                    </label>
                </div>
                <div class="admin-booking-edit__flags">
                    <label><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1"<?= (int) $booking['is_active'] === 1 ? ' checked' : '' ?>> Active booking</label>
                    <label><input type="hidden" name="is_blocked" value="0"><input type="checkbox" name="is_blocked" value="1"<?= (int) $booking['is_blocked'] === 1 ? ' checked' : '' ?>> Block dates</label>
                </div>
                <div class="admin-booking-edit__actions">
                    <button class="button button--small" type="submit">Save booking</button>
                    <a class="admin-booking-action" href="bookings.php">Cancel</a>
                </div>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php
admin_render_footer();
?>
