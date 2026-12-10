<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/booking-availability.php';
require_once __DIR__ . '/../includes/admin-rate-periods.php';

admin_require_auth();

$apartments = [];
$selectedApartment = null;
$roomCalendars = [];
$monthStart = null;
$today = '';
$calendarCells = [];
$loadError = '';
$rateError = '';
$ratePeriods = [];
$rateStorageReady = false;
$rateFormValues = [
    'start_date' => '',
    'end_date' => '',
    'nightly_rate' => '',
    'replace_overlapping' => false,
];
$isDetailView = array_key_exists('apartment_id', $_GET);

function admin_availability_date_label(string $date): string
{
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

    return $dateValue === false ? $date : $dateValue->format('j M');
}

function admin_availability_build_calendar(
    DateTimeImmutable $monthStart,
    string $today,
    array $occupiedRanges,
    array $ratePeriods = []
): array {
    $calendarCells = [];
    $monthEnd = $monthStart->modify('+1 month');
    $daysInMonth = (int) $monthEnd->modify('-1 day')->format('j');
    $firstWeekday = (int) $monthStart->format('N') - 1;

    for ($blank = 0; $blank < $firstWeekday; $blank++) {
        $calendarCells[] = null;
    }

    for ($dayNumber = 1; $dayNumber <= $daysInMonth; $dayNumber++) {
        $day = $monthStart->setDate(
            (int) $monthStart->format('Y'),
            (int) $monthStart->format('n'),
            $dayNumber
        );
        $dateKey = $day->format('Y-m-d');
        $nightStart = $day->setTime(11, 0)->format('Y-m-d H:i:s');
        $nightEnd = $day->modify('+1 day')->setTime(10, 0)->format('Y-m-d H:i:s');
        $isUnavailable = false;

        foreach ($occupiedRanges as $range) {
            $rangeStart = (string) $range['start_date'];
            $rangeEnd = (string) $range['end_date'];
            if ($rangeStart < $nightEnd && $rangeEnd > $nightStart) {
                $isUnavailable = true;
                break;
            }
        }

        $nightlyRate = null;
        foreach ($ratePeriods as $period) {
            if ($period['start_date'] <= $dateKey && $period['end_date'] >= $dateKey) {
                $nightlyRate = (float) $period['nightly_rate'];
                break;
            }
        }

        $calendarCells[] = [
            'date' => $dateKey,
            'day' => $dayNumber,
            'past' => $dateKey < $today,
            'today' => $dateKey === $today,
            'unavailable' => $isUnavailable,
            'nightly_rate' => $nightlyRate,
        ];
    }

    return $calendarCells;
}

try {
    $connection = database_connection();
    $apartmentResult = $connection->query('SELECT id, room_name FROM apartments ORDER BY id');
    $apartments = $apartmentResult->fetch_all(MYSQLI_ASSOC);

    $todayRow = $connection->query('SELECT CURDATE() AS today')->fetch_assoc();
    $today = is_array($todayRow) ? (string) $todayRow['today'] : '';
    $todayValue = DateTimeImmutable::createFromFormat('!Y-m-d', $today);
    if ($todayValue === false) {
        throw new RuntimeException('The database did not return a valid current date.');
    }

    $requestedMonth = $_GET['month'] ?? $todayValue->format('Y-m');
    if (
        !is_string($requestedMonth)
        || preg_match('/^\d{4}-\d{2}$/', $requestedMonth) !== 1
    ) {
        $loadError = 'Choose a valid month.';
    } else {
        $monthStart = DateTimeImmutable::createFromFormat('!Y-m-d', $requestedMonth . '-01');
        $dateErrors = DateTimeImmutable::getLastErrors();
        if (
            $monthStart === false
            || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
            || $monthStart->format('Y-m') !== $requestedMonth
        ) {
            $monthStart = null;
            $loadError = 'Choose a valid month.';
        }
    }

    if (isset($_GET['apartment_id'])) {
        $requestedApartmentId = filter_var(
            $_GET['apartment_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if (!is_int($requestedApartmentId)) {
            $loadError = 'Choose a valid room.';
        } else {
            foreach ($apartments as $apartment) {
                if ((int) $apartment['id'] === $requestedApartmentId) {
                    $selectedApartment = $apartment;
                    break;
                }
            }
            if ($selectedApartment === null) {
                $loadError = 'That room could not be found.';
            }
        }
    }

    if ($apartments === []) {
        $loadError = 'No rooms are available. Check the apartments table.';
    }

    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $loadError === '' && $monthStart !== null && $selectedApartment !== null) {
        try {
            if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
                throw new RuntimeException('Your session expired. Refresh the page and try again.');
            }

            $postedApartmentId = filter_var(
                $_POST['apartment_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]]
            );
            $action = $_POST['rate_action'] ?? '';
            if (
                !is_int($postedApartmentId)
                || $postedApartmentId !== (int) $selectedApartment['id']
                || !is_string($action)
                || !in_array($action, ['save', 'delete'], true)
            ) {
                throw new RuntimeException('The rate request is invalid. Reload the calendar and try again.');
            }

            $rateIdRaw = $_POST['rate_id'] ?? '';
            if (!is_string($rateIdRaw)) {
                throw new RuntimeException('Choose a valid rate period.');
            }

            if ($action === 'delete') {
                $rateId = filter_var($rateIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                if (!is_int($rateId)) {
                    throw new RuntimeException('Choose a valid rate period to delete.');
                }
                admin_rate_period_delete(
                    $connection,
                    $postedApartmentId,
                    (int) $monthStart->format('Y'),
                    $rateId
                );
            } else {
                $rateId = $rateIdRaw === ''
                    ? null
                    : filter_var($rateIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                $startDate = $_POST['start_date'] ?? null;
                $endDate = $_POST['end_date'] ?? null;
                $nightlyRate = $_POST['nightly_rate'] ?? null;
                if (
                    ($rateIdRaw !== '' && !is_int($rateId))
                    || !is_string($startDate)
                    || !is_string($endDate)
                    || !is_string($nightlyRate)
                ) {
                    throw new RuntimeException('Enter a valid date range and nightly rate.');
                }
                if ($rateId === null) {
                    $rateFormValues = [
                        'start_date' => $startDate,
                        'end_date' => $endDate,
                        'nightly_rate' => $nightlyRate,
                        'replace_overlapping' => ($_POST['replace_overlapping'] ?? '') === '1',
                    ];
                }

                admin_rate_period_save(
                    $connection,
                    $postedApartmentId,
                    (int) $monthStart->format('Y'),
                    $rateId,
                    $startDate,
                    $endDate,
                    $nightlyRate,
                    $rateId === null && ($_POST['replace_overlapping'] ?? '') === '1'
                );
            }

            header(
                'Location: availability.php?apartment_id=' . rawurlencode((string) $postedApartmentId)
                    . '&month=' . rawurlencode($monthStart->format('Y-m'))
                    . ($action === 'delete' ? '&rate_deleted=1' : '&rate_saved=1'),
                true,
                303
            );
            exit;
        } catch (mysqli_sql_exception $exception) {
            error_log('Room calendar rate update failed: ' . $exception->getMessage());
            $rateError = 'The rate could not be saved. Check the database connection and try again.';
        } catch (RuntimeException $exception) {
            $rateError = $exception->getMessage();
        }
    }

    if ($loadError === '' && $monthStart !== null && $isDetailView && $selectedApartment !== null) {
        $monthEnd = $monthStart->modify('+1 month');
        $pricingYear = (int) $monthStart->format('Y');
        $yearStart = sprintf('%04d-01-01', $pricingYear);
        $nextYearStart = sprintf('%04d-01-01', $pricingYear + 1);
        try {
            $rateStatement = $connection->prepare(
                'SELECT id, start_date, end_date, nightly_rate
                FROM apartment_rate_periods
                WHERE apartment_id = ? AND start_date >= ? AND start_date < ?
                ORDER BY start_date, id'
            );
            $pricingApartmentId = (int) $selectedApartment['id'];
            $rateStatement->bind_param('iss', $pricingApartmentId, $yearStart, $nextYearStart);
            $rateStatement->execute();
            $ratePeriods = $rateStatement->get_result()->fetch_all(MYSQLI_ASSOC);
            $rateStorageReady = true;
        } catch (mysqli_sql_exception $exception) {
            error_log('Room calendar pricing could not be loaded: ' . $exception->getMessage());
            $rateError = 'Room pricing is not ready. Apply database/migrations/007_manage_room_pricing.sql to enable it.';
        }
        $occupiedRanges = admin_booking_occupied_ranges(
            $connection,
            (int) $selectedApartment['id'],
            $monthStart->format('Y-m-d H:i:s'),
            $monthEnd->format('Y-m-d H:i:s')
        );
        $calendarCells = admin_availability_build_calendar($monthStart, $today, $occupiedRanges, $ratePeriods);
    } elseif ($loadError === '' && $monthStart !== null && !$isDetailView) {
        $monthEnd = $monthStart->modify('+1 month');
        foreach ($apartments as $apartment) {
            $occupiedRanges = admin_booking_occupied_ranges(
                $connection,
                (int) $apartment['id'],
                $monthStart->format('Y-m-d H:i:s'),
                $monthEnd->format('Y-m-d H:i:s')
            );
            $roomCalendars[] = [
                'id' => (int) $apartment['id'],
                'name' => (string) $apartment['room_name'],
                'cells' => admin_availability_build_calendar($monthStart, $today, $occupiedRanges),
            ];
        }
    }
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin availability calendar failed: ' . $exception->getMessage());
    $loadError = 'Availability could not be loaded. Check the existing database connection and required booking tables.';
}

require __DIR__ . '/layout.php';
admin_render_header('Availability', 'availability');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Room planning</p>
            <h1>Availability</h1>
            <p class="admin-page-heading__description"><?= $isDetailView ? 'Check open nights and existing bookings or date blocks for this room.' : 'Compare open nights across every room. Select a calendar to see its details.' ?></p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-booking-action" href="bookings.php">Bookings</a>
            <a class="admin-booking-action" href="room-search.php">Find rooms</a>
            <a class="button button--small" href="create-booking.php">Add booking</a>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php elseif ($monthStart !== null && !$isDetailView): ?>
        <?php
        $month = $monthStart->format('Y-m');
        $previousMonth = $monthStart->modify('-1 month')->format('Y-m');
        $nextMonth = $monthStart->modify('+1 month')->format('Y-m');
        ?>
        <section class="admin-availability-overview" aria-label="Availability by room">
            <div class="admin-availability-overview__header">
                <p class="eyebrow">Monthly overview</p>
                <nav class="admin-availability-month" aria-label="Choose month">
                    <a href="availability.php?month=<?= e($previousMonth) ?>" aria-label="Previous month">‹</a>
                    <h2><?= e($monthStart->format('F Y')) ?></h2>
                    <a href="availability.php?month=<?= e($nextMonth) ?>" aria-label="Next month">›</a>
                </nav>
            </div>

            <div class="admin-availability-room-grid">
                <?php foreach ($roomCalendars as $room): ?>
                    <a
                        class="admin-availability-room-card"
                        href="availability.php?apartment_id=<?= e((string) $room['id']) ?>&amp;month=<?= e($month) ?>"
                        aria-label="View availability calendar for <?= e($room['name']) ?>"
                    >
                        <div class="admin-availability-room-card__heading">
                            <h3><?= e($room['name']) ?></h3>
                            <span>Room details <span aria-hidden="true">→</span></span>
                        </div>
                        <div
                            class="admin-availability-room-card__calendar"
                            role="group"
                            aria-label="<?= e($room['name']) ?> availability for <?= e($monthStart->format('F Y')) ?>"
                        >
                            <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
                                <span class="admin-availability-room-card__weekday"><?= e($weekday) ?></span>
                            <?php endforeach; ?>
                            <?php foreach ($room['cells'] as $cell): ?>
                                <?php if ($cell === null): ?>
                                    <span class="admin-availability-room-card__empty" aria-hidden="true"></span>
                                <?php else: ?>
                                    <?php
                                    $status = $cell['unavailable'] ? 'Booked or blocked' : 'Available';
                                    $classes = [
                                        'admin-availability-room-card__day',
                                        $cell['unavailable'] ? 'is-unavailable' : 'is-available',
                                    ];
                                    if ($cell['today']) {
                                        $classes[] = 'is-today';
                                    }
                                    if ($cell['past']) {
                                        $classes[] = 'is-past';
                                    }
                                    ?>
                                    <time
                                        class="<?= e(implode(' ', $classes)) ?>"
                                        datetime="<?= e($cell['date']) ?>"
                                        aria-label="<?= e(admin_availability_date_label($cell['date']) . ': ' . $status) ?>"
                                        title="<?= e($status) ?>"
                                    ><?= e((string) $cell['day']) ?></time>
                                <?php endif; ?>
                            <?php endforeach; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>

            <div class="admin-availability-legend" aria-label="Calendar key">
                <span><i class="is-available"></i> Available</span>
                <span><i class="is-unavailable"></i> Booked or blocked</span>
                <span><i class="is-today"></i> Today</span>
            </div>
        </section>
    <?php elseif ($selectedApartment !== null && $monthStart !== null): ?>
        <?php
        $apartmentId = (int) $selectedApartment['id'];
        $month = $monthStart->format('Y-m');
        $previousMonth = $monthStart->modify('-1 month')->format('Y-m');
        $nextMonth = $monthStart->modify('+1 month')->format('Y-m');
        ?>
        <section class="admin-availability-panel" aria-label="Room availability calendar">
            <div class="admin-availability-toolbar">
                <a class="admin-booking-action" href="availability.php?month=<?= e($month) ?>">← All room calendars</a>
                <form method="get" action="availability.php" class="admin-availability-room-form">
                    <input type="hidden" name="month" value="<?= e($month) ?>">
                    <label class="admin-facility-field" for="availability-apartment">
                        <span>Room</span>
                        <select id="availability-apartment" name="apartment_id" data-auto-submit>
                            <?php foreach ($apartments as $apartment): ?>
                                <option value="<?= e((string) $apartment['id']) ?>"<?= (int) $apartment['id'] === $apartmentId ? ' selected' : '' ?>>
                                    <?= e((string) $apartment['room_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                </form>

                <div class="admin-availability-month">
                    <a href="availability.php?apartment_id=<?= e((string) $apartmentId) ?>&amp;month=<?= e($previousMonth) ?>" aria-label="Previous month">‹</a>
                    <h2><?= e($monthStart->format('F Y')) ?></h2>
                    <a href="availability.php?apartment_id=<?= e((string) $apartmentId) ?>&amp;month=<?= e($nextMonth) ?>" aria-label="Next month">›</a>
                </div>
            </div>

            <div class="admin-availability-calendar" role="group" aria-label="<?= e((string) $selectedApartment['room_name']) ?> availability and rates for <?= e($monthStart->format('F Y')) ?>" data-rate-calendar>
                <?php foreach (['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] as $weekday): ?>
                    <div class="admin-availability-calendar__weekday"><?= e($weekday) ?></div>
                <?php endforeach; ?>
                <?php foreach ($calendarCells as $cell): ?>
                    <?php if ($cell === null): ?>
                        <div class="admin-availability-calendar__empty" aria-hidden="true"></div>
                    <?php else: ?>
                        <?php
                        $status = $cell['unavailable'] ? 'Booked or blocked' : ($cell['past'] ? 'Past date' : 'Available');
                        $statusLabel = $cell['unavailable'] ? 'Busy' : ($cell['past'] ? 'Past' : 'Open');
                        $classes = ['admin-availability-calendar__day'];
                        if ($cell['unavailable']) {
                            $classes[] = 'is-unavailable';
                        } elseif ($cell['past']) {
                            $classes[] = 'is-past';
                        }
                        if ($cell['today']) {
                            $classes[] = 'is-today';
                        }
                        if ($cell['nightly_rate'] !== null) {
                            $classes[] = 'is-rate-set';
                        }
                        $formattedRate = $cell['nightly_rate'] === null
                            ? ''
                            : admin_rate_period_format_rate((float) $cell['nightly_rate']);
                        $priceLabel = $cell['nightly_rate'] === null
                            ? ''
                            : ' Rate: €' . $formattedRate . ' per night.';
                        ?>
                        <button
                            type="button"
                            class="<?= e(implode(' ', $classes)) ?>"
                            data-rate-date="<?= e($cell['date']) ?>"
                            aria-pressed="false"
                            aria-label="<?= e(admin_availability_date_label($cell['date']) . ': ' . $status . $priceLabel . ' Select for rate period.') ?>"
                            title="<?= e($status) ?>"
                        >
                            <time datetime="<?= e($cell['date']) ?>"><?= e((string) $cell['day']) ?></time>
                            <span><?= e($statusLabel) ?></span>
                            <?php if ($cell['nightly_rate'] !== null): ?>
                                <strong class="admin-availability-calendar__rate">€<?= e($formattedRate) ?></strong>
                            <?php endif; ?>
                        </button>
                    <?php endif; ?>
                <?php endforeach; ?>
            </div>

            <div class="admin-availability-legend" aria-label="Calendar key">
                <span><i class="is-available"></i> Available</span>
                <span><i class="is-unavailable"></i> Booked or blocked</span>
                <span><i class="is-past"></i> Past date</span>
                <span><i class="is-rate"></i> Rate set</span>
            </div>

            <?php if ($rateError !== ''): ?>
                <div class="admin-alert admin-alert--error" role="alert"><?= e($rateError) ?></div>
            <?php elseif (isset($_GET['rate_saved'])): ?>
                <div class="admin-alert" role="status">Rate period saved.</div>
            <?php elseif (isset($_GET['rate_deleted'])): ?>
                <div class="admin-alert" role="status">Rate period deleted.</div>
            <?php endif; ?>

            <?php if ($rateStorageReady): ?>
                <?php
                $pricingYear = (int) $monthStart->format('Y');
                $yearStartDate = new DateTimeImmutable(sprintf('%04d-01-01', $pricingYear));
                $yearEndDate = $yearStartDate->modify('+1 year -1 day');
                $rateFormAction = 'availability.php?apartment_id=' . rawurlencode((string) $apartmentId)
                    . '&month=' . rawurlencode($month);
                ?>
                <section class="admin-rate-editor" aria-labelledby="rate-editor-heading">
                    <div class="admin-rate-editor__heading">
                        <div>
                            <p class="eyebrow"><?= e((string) $pricingYear) ?> room rates</p>
                            <h3 id="rate-editor-heading">Set a price for a date range</h3>
                        </div>
                        <p>Click a start and end date on the calendar, or use the date fields for longer ranges. To change existing prices, select the replacement option below; prices outside your range stay unchanged.</p>
                    </div>
                    <form method="post" action="<?= e($rateFormAction) ?>" class="admin-rate-form" data-rate-form>
                        <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                        <input type="hidden" name="rate_action" value="save">
                        <input type="hidden" name="apartment_id" value="<?= e((string) $apartmentId) ?>">
                        <input type="hidden" name="rate_id" value="">
                        <label class="admin-facility-field">
                            <span>From · included</span>
                            <input type="date" name="start_date" min="<?= e($yearStartDate->format('Y-m-d')) ?>" max="<?= e($yearEndDate->format('Y-m-d')) ?>" value="<?= e($rateFormValues['start_date']) ?>" required>
                        </label>
                        <label class="admin-facility-field">
                            <span>To · included</span>
                            <input type="date" name="end_date" min="<?= e($yearStartDate->format('Y-m-d')) ?>" max="9998-12-31" value="<?= e($rateFormValues['end_date']) ?>" required>
                        </label>
                        <label class="admin-facility-field">
                            <span>Nightly rate (€)</span>
                            <input type="number" name="nightly_rate" min="0" max="99999.99" step="0.01" value="<?= e($rateFormValues['nightly_rate']) ?>" placeholder="e.g. 85.00" required>
                        </label>
                        <button class="button button--small" type="submit">Save period</button>
                        <label class="admin-rate-form__replace"><input type="checkbox" name="replace_overlapping" value="1"<?= $rateFormValues['replace_overlapping'] ? ' checked' : '' ?>> <span>Replace existing prices in this range</span></label>
                        <p class="admin-rate-form__status" role="status" aria-live="polite" data-rate-selection-status>Select a start date, then an end date.</p>
                    </form>

                    <details class="admin-rate-periods">
                        <summary>Manage existing rate periods (<?= count($ratePeriods) ?>)</summary>
                        <?php if ($ratePeriods === []): ?>
                            <p class="admin-empty-state">No rate periods are set for <?= e((string) $pricingYear) ?>.</p>
                        <?php else: ?>
                            <div class="admin-rate-period-list">
                                <?php foreach ($ratePeriods as $period): ?>
                                    <article class="admin-rate-period">
                                        <form method="post" action="<?= e($rateFormAction) ?>" class="admin-rate-period__form">
                                            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                                            <input type="hidden" name="rate_action" value="save">
                                            <input type="hidden" name="apartment_id" value="<?= e((string) $apartmentId) ?>">
                                            <input type="hidden" name="rate_id" value="<?= e((string) $period['id']) ?>">
                                            <label class="admin-facility-field">
                                                <span>From · included</span>
                                                <input type="date" name="start_date" value="<?= e((string) $period['start_date']) ?>" required>
                                            </label>
                                            <label class="admin-facility-field">
                                                <span>To · included</span>
                                                <input type="date" name="end_date" value="<?= e((string) $period['end_date']) ?>" required>
                                            </label>
                                            <label class="admin-facility-field">
                                                <span>Nightly rate (€)</span>
                                                <input type="number" name="nightly_rate" min="0" max="99999.99" step="0.01" value="<?= e((string) $period['nightly_rate']) ?>" required>
                                            </label>
                                            <button class="button button--small" type="submit">Save</button>
                                        </form>
                                        <form method="post" action="<?= e($rateFormAction) ?>" class="admin-rate-period__delete">
                                            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                                            <input type="hidden" name="rate_action" value="delete">
                                            <input type="hidden" name="apartment_id" value="<?= e((string) $apartmentId) ?>">
                                            <input type="hidden" name="rate_id" value="<?= e((string) $period['id']) ?>">
                                            <button class="admin-facility-delete__button" type="submit">Delete</button>
                                        </form>
                                    </article>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </details>
                </section>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</div>
<?php admin_render_footer($isDetailView ? 'admin-rate-calendar.js' : null);
