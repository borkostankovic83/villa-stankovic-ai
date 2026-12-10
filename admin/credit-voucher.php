<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-credit-voucher.php';

admin_require_auth();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!is_int($id)) {
    http_response_code(400);
    exit('A valid credit is required.');
}

try {
    $credit = admin_credit_voucher_load(database_connection(), $id);
    if ($credit === null) {
        http_response_code(404);
        exit('Credit not found.');
    }
    $voucher = admin_credit_voucher_render($credit);
    $stylesheet = file_get_contents(__DIR__ . '/../assets/css/credit-voucher.css');
    if (!is_string($stylesheet)) {
        throw new RuntimeException('Voucher stylesheet is missing.');
    }
    $reference = admin_credit_voucher_reference($credit);
    $pdfUrl = 'credit-voucher.php?id=' . $id . '&pdf=1';
    header('Cache-Control: private, no-store, max-age=0');
    header('X-Content-Type-Options: nosniff');
    if (($_GET['pdf'] ?? '') === '1') {
        $pdf = admin_credit_voucher_pdf($voucher, $stylesheet);
        $fileName = preg_replace('/[^a-zA-Z0-9._-]/', '-', $reference) . '.pdf';
        header('Content-Type: application/pdf');
        header('Content-Disposition: attachment; filename="' . $fileName . '"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }
} catch (Exception | Error $exception) {
    error_log('Credit voucher failed: ' . $exception->getMessage());
    http_response_code(500);
    exit('The credit voucher could not be prepared. Check the database and PDF dependencies.');
}

require __DIR__ . '/layout.php';
admin_render_header('Credit voucher', 'credits');
?>
<style><?= $stylesheet ?></style>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Guest documents</p>
            <h1>Credit voucher</h1>
            <p class="admin-page-heading__description">The voucher shows the balance at the time it is generated. Generate a new one after credit is used or the expiry changes.</p>
        </div>
        <div class="admin-page-heading__actions"><a class="admin-booking-action admin-credit-auto-width" href="credits.php?id=<?= e((string) $id) ?>">Back to credit</a></div>
    </div>
    <div class="admin-invoice-actions">
        <a class="button button--small" href="<?= e($pdfUrl) ?>">Download PDF</a>
        <button class="button button--small admin-invoice-share" type="button" data-pdf-share data-pdf-name="<?= e($reference) ?>" data-pdf-label="credit voucher <?= e($reference) ?>" data-pdf-url="<?= e($pdfUrl) ?>">Share PDF</button>
        <p role="status" aria-live="polite" data-pdf-share-status>Choose Viber or an email app on your phone. On desktop, download the PDF and attach it to your message.</p>
    </div>
    <?= $voucher ?>
</div>
<?php admin_render_footer(null, true);
