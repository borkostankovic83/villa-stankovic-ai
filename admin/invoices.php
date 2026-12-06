<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-invoices.php';

admin_require_auth();

$invoices = [];
$loadError = '';
try {
    $connection = database_connection();
    $result = $connection->query(
        'SELECT id, invoice_number, guest_name, guest_email, start_date, end_date, total_with_tax, created_at
        FROM invoices
        ORDER BY created_at DESC, id DESC
        LIMIT 200'
    );
    $invoices = $result->fetch_all(MYSQLI_ASSOC);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin invoices could not be loaded: ' . $exception->getMessage());
    $loadError = 'Invoices are not ready. Apply database/migrations/008_manage_invoices.sql, 009_invoice_content_settings.sql, 010_invoice_payment_plans.sql, and 011_invoice_policy_toggles.sql and try again.';
}

require __DIR__ . '/layout.php';
admin_render_header('Invoices', 'invoices');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Guest documents</p>
            <h1>Invoices</h1>
            <p class="admin-page-heading__description">Create an invoice, review it, then print or share its PDF from your phone.</p>
        </div>
        <?php if ($loadError === ''): ?>
            <div class="admin-page-heading__actions">
                <a class="admin-booking-action" href="invoice-settings.php">Invoice settings</a>
                <a class="button button--small" href="invoice.php">Create invoice</a>
            </div>
        <?php endif; ?>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php elseif ($invoices === []): ?>
        <div class="admin-empty-state">
            <h2>No saved invoices yet</h2>
            <p>Create a preview, save the invoice, then share its PDF through Viber or another app.</p>
            <a class="button button--small" href="invoice.php">Create your first invoice</a>
        </div>
    <?php else: ?>
        <div class="admin-report-section">
            <div class="admin-report-table-wrap">
                <table class="table admin-report-table admin-invoices-table">
                    <thead>
                        <tr>
                            <th scope="col">Invoice</th>
                            <th scope="col">Guest</th>
                            <th scope="col">Stay</th>
                            <th scope="col">Issued</th>
                            <th scope="col">Total</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($invoices as $invoice): ?>
                            <tr>
                                <th scope="row"><?= e((string) $invoice['invoice_number']) ?></th>
                                <td>
                                    <strong><?= e((string) $invoice['guest_name']) ?></strong>
                                    <?php if (!empty($invoice['guest_email'])): ?><small><?= e((string) $invoice['guest_email']) ?></small><?php endif; ?>
                                </td>
                                <td><?= e(admin_invoice_date_label((string) $invoice['start_date'])) ?> – <?= e(admin_invoice_date_label((string) $invoice['end_date'])) ?></td>
                                <td><?= e(admin_invoice_date_label(substr((string) $invoice['created_at'], 0, 10))) ?></td>
                                <td><?= e(admin_invoice_money($invoice['total_with_tax'])) ?> €</td>
                                <td><a class="admin-booking-action" href="invoice.php?id=<?= e((string) $invoice['id']) ?>">Open</a></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if (count($invoices) === 200): ?>
                <p class="admin-report-note">Showing the 200 most recent invoices.</p>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>
<?php admin_render_footer();
