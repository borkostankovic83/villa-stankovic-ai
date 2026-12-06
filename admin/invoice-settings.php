<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-invoices.php';

admin_require_auth();

$settings = admin_invoice_default_settings();
$errorMessage = '';
$loadError = '';

try {
    $connection = database_connection();
    $settings = admin_invoice_load_settings($connection);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
            throw new RuntimeException('Your session expired. Reload the page and try again.');
        }

        $settings = [
            'reservation_description' => admin_invoice_post_text($_POST, 'reservation_description', 1000),
            'payment_details' => admin_invoice_post_text($_POST, 'payment_details', 3000),
            'payment_due_text' => admin_invoice_post_text($_POST, 'payment_due_text', 500),
            'full_payment_terms' => admin_invoice_post_text($_POST, 'full_payment_terms', 3000),
            'reservation_terms' => admin_invoice_post_text($_POST, 'reservation_terms', 3000),
            'cancellation_policy' => admin_invoice_post_text($_POST, 'cancellation_policy', 5000),
            'cancellation_note' => admin_invoice_post_text($_POST, 'cancellation_note', 3000),
            'contact_info' => admin_invoice_post_text($_POST, 'contact_info', 1000),
        ];
        admin_invoice_save_settings($connection, $settings);
        header('Location: invoice-settings.php?saved=1', true, 303);
        exit;
    }
} catch (mysqli_sql_exception $exception) {
    error_log('Invoice settings could not be loaded or saved: ' . $exception->getMessage());
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errorMessage = 'Invoice settings could not be saved. Check the database connection and try again.';
    } else {
        $loadError = 'Invoice settings are not ready. Apply database/migrations/009_invoice_content_settings.sql and 010_invoice_payment_plans.sql and try again.';
    }
} catch (RuntimeException $exception) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $errorMessage = $exception->getMessage();
        foreach (array_keys($settings) as $field) {
            if (is_string($_POST[$field] ?? null)) {
                $settings[$field] = trim($_POST[$field]);
            }
        }
    } else {
        error_log('Invoice settings could not be loaded: ' . $exception->getMessage());
        $loadError = 'Invoice settings could not be loaded.';
    }
}

require __DIR__ . '/layout.php';
admin_render_header('Invoice settings', 'invoices');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Invoice defaults</p>
            <h1>Invoice settings</h1>
            <p class="admin-page-heading__description">Edit transfer details, payment timing, reservation terms, cancellation credits, and contact text. New invoices default to full payment, with a 50% deposit option.</p>
        </div>
        <div class="admin-page-heading__actions">
            <a class="admin-booking-action" href="invoices.php">All invoices</a>
            <a class="button button--small" href="invoice.php">Create invoice</a>
        </div>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php elseif ($errorMessage !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
    <?php elseif (isset($_GET['saved'])): ?>
        <div class="admin-alert" role="status">Invoice settings saved. New invoices will use these defaults; saved invoices remain unchanged.</div>
    <?php endif; ?>

    <?php if ($loadError === ''): ?>
        <form method="post" action="invoice-settings.php" class="admin-invoice-settings-form">
            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
            <section class="admin-invoice-form__section" aria-labelledby="invoice-settings-payment-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Transfer</p>
                    <h2 id="invoice-settings-payment-heading">Payment information</h2>
                </header>
                <p class="admin-invoice-settings-note">This stays in the configured application database, not in source files. Each new invoice includes it by default; uncheck the option on an invoice to omit it.</p>
                <div class="admin-invoice-fields admin-invoice-fields--two">
                    <label class="admin-facility-field">
                        <span>Bank and transfer details</span>
                        <textarea name="payment_details" rows="6" maxlength="3000"><?= e((string) $settings['payment_details']) ?></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>Payment timing</span>
                        <textarea name="payment_due_text" rows="6" maxlength="500"><?= e((string) $settings['payment_due_text']) ?></textarea>
                    </label>
                </div>
            </section>

            <section class="admin-invoice-form__section" aria-labelledby="invoice-settings-terms-heading">
                <header class="admin-invoice-form__section-heading">
                    <p class="eyebrow">Reservation and credits</p>
                    <h2 id="invoice-settings-terms-heading">Reservation and cancellation terms</h2>
                </header>
                <div class="admin-invoice-fields">
                    <label class="admin-facility-field">
                        <span>Reservation description</span>
                        <textarea name="reservation_description" rows="2" maxlength="1000"><?= e((string) $settings['reservation_description']) ?></textarea>
                        <small>Available placeholders: {people_count}, {start_date}, {end_date}. Dates use long English format.</small>
                    </label>
                    <label class="admin-facility-field">
                        <span>Full payment terms (default plan)</span>
                        <textarea name="full_payment_terms" rows="3" maxlength="3000"><?= e((string) $settings['full_payment_terms']) ?></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>50% deposit terms (optional plan)</span>
                        <textarea name="reservation_terms" rows="3" maxlength="3000"><?= e((string) $settings['reservation_terms']) ?></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>Cancellation policy and credit periods</span>
                        <textarea name="cancellation_policy" rows="5" maxlength="5000"><?= e((string) $settings['cancellation_policy']) ?></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>Cancellation note</span>
                        <textarea name="cancellation_note" rows="3" maxlength="3000"><?= e((string) $settings['cancellation_note']) ?></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>Contact information</span>
                        <textarea name="contact_info" rows="2" maxlength="1000"><?= e((string) $settings['contact_info']) ?></textarea>
                    </label>
                </div>
            </section>

            <div class="admin-invoice-form__actions">
                <button class="button button--small" type="submit">Save invoice settings</button>
                <span>Settings changes apply to new invoices only.</span>
            </div>
        </form>
    <?php endif; ?>
</div>
<?php admin_render_footer();
