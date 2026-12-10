<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-invoices.php';

admin_require_auth();

$connection = null;
$apartments = [];
$apartmentsById = [];
$savedInvoice = null;
$previewInvoice = null;
$invoiceSettings = admin_invoice_default_settings();
$loadError = '';
$errorMessage = '';
$isSavedView = isset($_GET['id']);
$formValues = [
    'guest_name' => '',
    'company_name' => '',
    'guest_email' => '',
    'guest_phone' => '',
    'guest_address' => '',
    'start_date' => '',
    'end_date' => '',
    'people_count' => '1',
    'discount_percent' => '10',
    'tourist_tax_rate' => '1',
    'payment_percent' => '100',
    'advance_payment' => '0',
    'include_payment_info' => '1',
    'include_reservation_terms' => '1',
    'include_cancellation_policy' => '1',
    'invoice_notes' => '',
];
$roomEntries = [['room_id' => '', 'room_price' => '']];

try {
    $connection = database_connection();
    $invoiceSettings = admin_invoice_load_settings($connection);
    $apartmentResult = $connection->query('SELECT id, room_name FROM apartments ORDER BY id');
    $apartments = $apartmentResult->fetch_all(MYSQLI_ASSOC);
    foreach ($apartments as $apartment) {
        $apartmentsById[(int) $apartment['id']] = $apartment;
    }

    if ($isSavedView) {
        $invoiceId = filter_var(
            $_GET['id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]]
        );
        if (!is_int($invoiceId)) {
            $loadError = 'Choose a valid invoice.';
        } else {
            $statement = $connection->prepare('SELECT * FROM invoices WHERE id = ?');
            $statement->bind_param('i', $invoiceId);
            $statement->execute();
            $row = $statement->get_result()->fetch_assoc();
            if (is_array($row)) {
                $savedInvoice = admin_invoice_from_row($row);
            } else {
                $loadError = 'That invoice could not be found.';
            }
        }
    } elseif ($_SERVER['REQUEST_METHOD'] === 'POST') {
        foreach (array_keys($formValues) as $field) {
            if (is_string($_POST[$field] ?? null)) {
                $formValues[$field] = trim($_POST[$field]);
            }
        }

        $roomIds = $_POST['room_id'] ?? [];
        $roomPrices = $_POST['room_price'] ?? [];
        if (is_array($roomIds) && is_array($roomPrices)) {
            $roomEntries = [];
            foreach ($roomIds as $index => $roomId) {
                $roomEntries[] = [
                    'room_id' => is_string($roomId) ? $roomId : '',
                    'room_price' => is_string($roomPrices[$index] ?? null) ? $roomPrices[$index] : '',
                ];
                if (count($roomEntries) >= 10) {
                    break;
                }
            }
            if ($roomEntries === []) {
                $roomEntries = [['room_id' => '', 'room_price' => '']];
            }
        }

        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Your session expired. Reload the page and try again.');
        }
        $action = $_POST['action'] ?? '';
        if (!is_string($action) || !in_array($action, ['preview', 'save'], true)) {
            throw new RuntimeException('Choose preview or save to continue.');
        }

        $previewInvoice = admin_invoice_build_data($_POST, $apartmentsById, $invoiceSettings);
        if ($action === 'save') {
            $savedId = admin_invoice_save($connection, $previewInvoice);
            header('Location: invoice.php?id=' . rawurlencode((string) $savedId), true, 303);
            exit;
        }
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Admin invoice page failed: ' . $exception->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isSavedView) {
        $errorMessage = 'The invoice could not be saved. Check the database connection and try again.';
    } else {
        $loadError = 'Invoices are not ready. Apply database/migrations/008_manage_invoices.sql, 009_invoice_content_settings.sql, 010_invoice_payment_plans.sql, and 011_invoice_policy_toggles.sql, then check the database connection.';
    }
} catch (JsonException $exception) {
    error_log('Admin invoice data could not be encoded: ' . $exception->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$isSavedView) {
        $errorMessage = 'The invoice contains text that could not be saved. Check the details and try again.';
    } else {
        $loadError = 'The saved invoice details could not be read.';
    }
} catch (RuntimeException $exception) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errorMessage = $exception->getMessage();
    } else {
        error_log('Admin invoice page failed: ' . $exception->getMessage());
        $loadError = 'The invoice could not be loaded.';
    }
}

$formStartDate = admin_invoice_parse_date($formValues['start_date']);
$formEndDate = admin_invoice_parse_date($formValues['end_date']);
$formNightCount = $formStartDate !== null && $formEndDate !== null && $formEndDate > $formStartDate
    ? (string) $formStartDate->diff($formEndDate)->format('%a')
    : '—';

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header($savedInvoice !== null ? 'Invoice ' . (string) $savedInvoice['invoice_number'] : 'Invoice generator', 'invoices');
?>
<div class="container admin-content">
    <div class="admin-page-heading admin-invoice-page-heading">
        <div>
            <p class="eyebrow"><?= $savedInvoice !== null ? 'Saved guest document' : 'Guest documents' ?></p>
            <h1><?= $savedInvoice !== null ? 'Invoice ' . e((string) $savedInvoice['invoice_number']) : 'Invoice generator' ?></h1>
            <p class="admin-page-heading__description">
                <?= $savedInvoice !== null
                    ? 'This saved invoice is a fixed snapshot. Print it as a PDF or share the PDF from your phone.'
                    : 'Enter the guest and room details, preview the totals, then save before sharing.' ?>
            </p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-booking-action" href="invoice-settings.php">Invoice settings</a>
            <a class="admin-booking-action" href="invoices.php">All invoices</a>
            <?php if ($savedInvoice !== null): ?><a class="button button--small" href="invoice.php">Create invoice</a><?php endif; ?>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php elseif ($errorMessage !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
    <?php endif; ?>

    <?php if ($savedInvoice !== null): ?>
        <div class="admin-invoice-actions">
            <button class="button button--small" type="button" data-pdf-print>Print / Save PDF</button>
            <button
                class="button button--small admin-invoice-share"
                type="button"
                data-pdf-share
                data-pdf-name="<?= e((string) $savedInvoice['invoice_number']) ?>"
                data-pdf-label="invoice <?= e((string) $savedInvoice['invoice_number']) ?>"
                data-pdf-url="invoice-pdf.php?id=<?= e((string) $savedInvoice['id']) ?>"
            >Share PDF</button>
            <p role="status" aria-live="polite" data-pdf-share-status>On a phone, choose Viber or an email app in the share sheet. No email is sent automatically.</p>
        </div>
        <?php admin_invoice_render_document($savedInvoice); ?>
    <?php elseif (!$isSavedView && $loadError === ''): ?>
        <?php if ($previewInvoice !== null): ?>
            <div class="admin-alert admin-invoice-preview-status" role="status">Preview ready. Review the invoice, then save it to get a shareable PDF.</div>
        <?php endif; ?>

        <form method="post" action="invoice.php" class="admin-invoice-form" data-invoice-form>
            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">

            <section class="admin-invoice-form__section" aria-labelledby="invoice-guest-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Guest</p>
                    <h2 id="invoice-guest-heading">Guest details</h2>
                </header>
                <div class="admin-invoice-fields admin-invoice-fields--three">
                    <label class="admin-facility-field admin-invoice-field--payment-plan">
                        <span>Guest name *</span>
                        <input type="text" name="guest_name" maxlength="255" value="<?= e($formValues['guest_name']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Company (optional)</span>
                        <input type="text" name="company_name" maxlength="255" value="<?= e($formValues['company_name']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Email</span>
                        <input type="email" name="guest_email" maxlength="255" value="<?= e($formValues['guest_email']) ?>">
                    </label>
                    <label class="admin-facility-field">
                        <span>Phone</span>
                        <input type="tel" name="guest_phone" maxlength="100" value="<?= e($formValues['guest_phone']) ?>">
                    </label>
                    <label class="admin-facility-field admin-invoice-fields__wide">
                        <span>Address</span>
                        <input type="text" name="guest_address" maxlength="500" value="<?= e($formValues['guest_address']) ?>">
                    </label>
                </div>
            </section>

            <section class="admin-invoice-form__section" aria-labelledby="invoice-stay-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Stay</p>
                    <h2 id="invoice-stay-heading">Reservation dates and guests</h2>
                </header>
                <div class="admin-invoice-fields admin-invoice-fields--four">
                    <label class="admin-facility-field">
                        <span>Arrival *</span>
                        <input type="date" name="start_date" value="<?= e($formValues['start_date']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Departure *</span>
                        <input type="date" name="end_date" value="<?= e($formValues['end_date']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Number of people / beds</span>
                        <input type="number" name="people_count" min="1" max="100" value="<?= e($formValues['people_count']) ?>" required>
                    </label>
                    <div class="admin-facility-field">
                        <span>Nights</span>
                        <output class="admin-invoice-night-count" data-invoice-night-count><?= e($formNightCount) ?></output>
                    </div>
                </div>
            </section>

            <section class="admin-invoice-form__section" aria-labelledby="invoice-rooms-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Charges</p>
                    <h2 id="invoice-rooms-heading">Rooms and amounts</h2>
                </header>
                <div class="admin-invoice-room-list" data-invoice-room-list>
                    <?php foreach ($roomEntries as $entry): ?>
                        <div class="admin-invoice-room-entry">
                            <label class="admin-facility-field">
                                <span>Apartment / room</span>
                                <select name="room_id[]" required>
                                    <option value="">Select a room</option>
                                    <?php foreach ($apartments as $apartment): ?>
                                        <option value="<?= e((string) $apartment['id']) ?>"<?= $entry['room_id'] === (string) $apartment['id'] ? ' selected' : '' ?>><?= e((string) $apartment['room_name']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <label class="admin-facility-field">
                                <span>Total for this stay (€)</span>
                                <input type="number" name="room_price[]" min="0" max="99999999.99" step="0.01" value="<?= e($entry['room_price']) ?>" placeholder="e.g. 450.00" required>
                            </label>
                            <button class="admin-facility-delete__button" type="button" data-invoice-remove-room>Remove</button>
                        </div>
                    <?php endforeach; ?>
                </div>
                <template data-invoice-room-template>
                    <div class="admin-invoice-room-entry">
                        <label class="admin-facility-field">
                            <span>Apartment / room</span>
                            <select name="room_id[]" required>
                                <option value="">Select a room</option>
                                <?php foreach ($apartments as $apartment): ?>
                                    <option value="<?= e((string) $apartment['id']) ?>"><?= e((string) $apartment['room_name']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label class="admin-facility-field">
                            <span>Total for this stay (€)</span>
                            <input type="number" name="room_price[]" min="0" max="99999999.99" step="0.01" placeholder="e.g. 450.00" required>
                        </label>
                        <button class="admin-facility-delete__button" type="button" data-invoice-remove-room>Remove</button>
                    </div>
                </template>
                <button class="admin-booking-action" type="button" data-invoice-add-room>+ Add room</button>
            </section>

            <section class="admin-invoice-form__section" aria-labelledby="invoice-totals-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Totals</p>
                    <h2 id="invoice-totals-heading">Discount, tax and advance payment</h2>
                </header>
                <div class="admin-invoice-fields admin-invoice-fields--four">
                    <label class="admin-facility-field">
                        <span>Discount (%)</span>
                        <input type="number" name="discount_percent" min="0" max="100" step="1" value="<?= e($formValues['discount_percent']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Tourist tax per guest per night (€)</span>
                        <input type="number" name="tourist_tax_rate" min="0" max="1000" step="0.01" value="<?= e($formValues['tourist_tax_rate']) ?>" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Payment plan</span>
                        <select name="payment_percent" required>
                            <option value="100"<?= $formValues['payment_percent'] === '100' ? ' selected' : '' ?>>Full payment (100%)</option>
                            <option value="50"<?= $formValues['payment_percent'] === '50' ? ' selected' : '' ?>>50% deposit</option>
                        </select>
                        <small data-payment-plan-hint>Full amount is due within the stated payment deadline.</small>
                    </label>
                    <label class="admin-facility-field">
                        <span>Already paid / received (€)</span>
                        <input type="number" name="advance_payment" min="0" max="99999999.99" step="1" value="<?= e($formValues['advance_payment']) ?>" required>
                        <small>Enter only money already received; the invoice calculates what is due next.</small>
                    </label>
                </div>
                <div class="admin-invoice-payment-options">
                    <input type="hidden" name="include_payment_info" value="0">
                    <label>
                        <input type="checkbox" name="include_payment_info" value="1"<?= $formValues['include_payment_info'] === '1' ? ' checked' : '' ?>>
                        <span>Include payment information</span>
                    </label>
                    <input type="hidden" name="include_reservation_terms" value="0">
                    <label>
                        <input type="checkbox" name="include_reservation_terms" value="1"<?= $formValues['include_reservation_terms'] === '1' ? ' checked' : '' ?>>
                        <span>Include reservation terms</span>
                    </label>
                    <input type="hidden" name="include_cancellation_policy" value="0">
                    <label>
                        <input type="checkbox" name="include_cancellation_policy" value="1"<?= $formValues['include_cancellation_policy'] === '1' ? ' checked' : '' ?>>
                        <span>Include cancellation and credit policy</span>
                    </label>
                    <a href="invoice-settings.php">Edit payment information and terms</a>
                </div>
                <div class="admin-invoice-fields">
                    <label class="admin-facility-field">
                        <span>Additional note for this invoice (optional)</span>
                        <textarea name="invoice_notes" rows="3" maxlength="3000"><?= e($formValues['invoice_notes']) ?></textarea>
                    </label>
                </div>
            </section>

            <div class="admin-invoice-form__actions">
                <button class="button button--small" type="submit" name="action" value="preview" data-invoice-action>Preview invoice</button>
                <?php if ($previewInvoice !== null): ?>
                    <button class="button button--small" type="submit" name="action" value="save" data-invoice-action>Save invoice</button>
                <?php endif; ?>
                <span>Tourist tax defaults to €1 per guest per night; adjust it if needed.</span>
            </div>
        </form>

        <?php if ($previewInvoice !== null): ?>
            <div class="admin-invoice-preview-heading">
                <div>
                    <p class="eyebrow">Review before saving</p>
                    <h2>Invoice preview</h2>
                </div>
                <button class="admin-booking-action" type="button" data-invoice-print>Print / Save PDF</button>
            </div>
            <?php admin_invoice_render_document($previewInvoice); ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_render_footer('admin-invoice.js', true);
