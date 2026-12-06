<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-invoices.php';

admin_require_auth();

$invoiceId = filter_var(
    $_GET['id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]]
);
if (!is_int($invoiceId)) {
    http_response_code(400);
    exit('A valid invoice is required.');
}

try {
    $connection = database_connection();
    $statement = $connection->prepare('SELECT * FROM invoices WHERE id = ?');
    $statement->bind_param('i', $invoiceId);
    $statement->execute();
    $row = $statement->get_result()->fetch_assoc();
    if (!is_array($row)) {
        http_response_code(404);
        exit('Invoice not found.');
    }

    $invoice = admin_invoice_from_row($row);
    $pdf = admin_invoice_pdf($invoice);
    $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '-', (string) $invoice['invoice_number']) . '.pdf';
    header('Content-Type: application/pdf');
    header('Content-Disposition: attachment; filename="' . $fileName . '"');
    header('Content-Length: ' . strlen($pdf));
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    echo $pdf;
} catch (mysqli_sql_exception $exception) {
    error_log('Invoice PDF generation failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The invoice PDF could not be generated.');
} catch (RuntimeException | JsonException $exception) {
    error_log('Invoice PDF generation failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The invoice PDF could not be generated.');
}
