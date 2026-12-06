<?php

declare(strict_types=1);

function admin_invoice_parse_date(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        $date === false
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        return null;
    }

    return $date;
}

function admin_invoice_post_text(array $input, string $field, int $maxLength, bool $required = false): string
{
    $value = $input[$field] ?? '';
    if (!is_string($value)) {
        throw new RuntimeException('Check the invoice details and try again.');
    }

    $value = trim($value);
    if (($required && $value === '') || strlen($value) > $maxLength) {
        throw new RuntimeException('Check the invoice details and try again.');
    }

    return $value;
}

function admin_invoice_post_decimal(
    array $input,
    string $field,
    string $label,
    float $maximum,
    string $default = '0'
): float {
    $value = $input[$field] ?? $default;
    if (
        !is_string($value)
        || preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $value) !== 1
        || (float) $value > $maximum
    ) {
        throw new RuntimeException('Enter a valid ' . $label . '.');
    }

    return (float) $value;
}

function admin_invoice_build_data(array $input, array $apartmentsById, array $contentSettings = []): array
{
    $contentSettings = array_merge(admin_invoice_default_settings(), $contentSettings);
    $guestName = admin_invoice_post_text($input, 'guest_name', 255, true);
    $companyName = admin_invoice_post_text($input, 'company_name', 255);
    $guestEmail = admin_invoice_post_text($input, 'guest_email', 255);
    $guestPhone = admin_invoice_post_text($input, 'guest_phone', 100);
    $guestAddress = admin_invoice_post_text($input, 'guest_address', 500);
    $paymentDetails = (string) $contentSettings['payment_details'];
    $invoiceNotes = admin_invoice_post_text($input, 'invoice_notes', 3000);
    $includePaymentInfo = $input['include_payment_info'] ?? '1';
    if (!is_string($includePaymentInfo) || !in_array($includePaymentInfo, ['0', '1'], true)) {
        throw new RuntimeException('Choose whether to include payment information.');
    }
    $includeReservationTerms = $input['include_reservation_terms'] ?? '1';
    $includeCancellationPolicy = $input['include_cancellation_policy'] ?? '1';
    if (
        !is_string($includeReservationTerms)
        || !in_array($includeReservationTerms, ['0', '1'], true)
        || !is_string($includeCancellationPolicy)
        || !in_array($includeCancellationPolicy, ['0', '1'], true)
    ) {
        throw new RuntimeException('Choose which reservation terms to include.');
    }

    if ($guestEmail !== '' && filter_var($guestEmail, FILTER_VALIDATE_EMAIL) === false) {
        throw new RuntimeException('Enter a valid guest email address.');
    }

    $startRaw = $input['start_date'] ?? null;
    $endRaw = $input['end_date'] ?? null;
    if (!is_string($startRaw) || !is_string($endRaw)) {
        throw new RuntimeException('Choose valid arrival and departure dates.');
    }
    $startDate = admin_invoice_parse_date($startRaw);
    $endDate = admin_invoice_parse_date($endRaw);
    if ($startDate === null || $endDate === null || $endDate <= $startDate) {
        throw new RuntimeException('Departure must be after arrival.');
    }
    $nightCount = (int) $startDate->diff($endDate)->format('%a');
    if ($nightCount > 3650) {
        throw new RuntimeException('The invoice date range is too long.');
    }

    $peopleRaw = $input['people_count'] ?? null;
    $peopleCount = filter_var(
        $peopleRaw,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1, 'max_range' => 100]]
    );
    if (!is_int($peopleCount)) {
        throw new RuntimeException('Enter a valid number of guests.');
    }

    $roomIds = $input['room_id'] ?? null;
    $roomPrices = $input['room_price'] ?? null;
    if (!is_array($roomIds) || !is_array($roomPrices) || count($roomIds) !== count($roomPrices) || count($roomIds) > 10) {
        throw new RuntimeException('Add at least one valid room to the invoice.');
    }

    $rooms = [];
    $subtotal = 0.0;
    foreach ($roomIds as $index => $roomIdRaw) {
        $priceRaw = $roomPrices[$index] ?? null;
        if (!is_string($roomIdRaw) || !is_string($priceRaw)) {
            throw new RuntimeException('Check the invoice room entries and try again.');
        }
        if ($roomIdRaw === '' && $priceRaw === '') {
            continue;
        }

        $roomId = filter_var($roomIdRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($roomId) || !isset($apartmentsById[$roomId])) {
            throw new RuntimeException('Choose a valid room for every priced invoice line.');
        }
        if (preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', $priceRaw) !== 1) {
            throw new RuntimeException('Enter a valid amount for every invoice room.');
        }

        $price = (float) $priceRaw;
        $rooms[] = [
            'apartment_id' => $roomId,
            'name' => (string) $apartmentsById[$roomId]['room_name'],
            'price' => $price,
        ];
        $subtotal += $price;
    }
    if ($rooms === []) {
        throw new RuntimeException('Add at least one room to the invoice.');
    }

    $discountPercent = admin_invoice_post_decimal($input, 'discount_percent', 'discount percentage', 100, '10');
    $touristTaxRate = admin_invoice_post_decimal($input, 'tourist_tax_rate', 'tourist tax per person per night', 1000, '1');
    $advancePayment = admin_invoice_post_decimal($input, 'advance_payment', 'amount already paid', 99999999);
    $paymentPercentRaw = $input['payment_percent'] ?? '100';
    if (!is_string($paymentPercentRaw) || !in_array($paymentPercentRaw, ['50', '100'], true)) {
        throw new RuntimeException('Choose full payment or the 50% deposit plan.');
    }
    $paymentPercent = (int) $paymentPercentRaw;
    $reservationTemplate = (string) $contentSettings['reservation_description'];
    $reservationDescription = strtr($reservationTemplate, [
        '{people_count}' => (string) $peopleCount,
        '{start_date}' => admin_invoice_long_date_label($startRaw),
        '{end_date}' => admin_invoice_long_date_label($endRaw),
    ]);

    $subtotal = round($subtotal, 2);
    $discountAmount = round($subtotal * ($discountPercent / 100), 2);
    $totalAmount = round($subtotal - $discountAmount, 2);
    $touristTaxAmount = round($touristTaxRate * $peopleCount * $nightCount, 2);
    $totalWithTax = round($totalAmount + $touristTaxAmount, 2);
    if ($advancePayment > $totalWithTax) {
        throw new RuntimeException('Amount already paid cannot exceed the invoice total.');
    }
    $amountDueNow = round(max(0, ($totalWithTax * $paymentPercent / 100) - $advancePayment), 2);
    $balanceAtCheckin = round(max(0, $totalWithTax - $advancePayment - $amountDueNow), 2);
    $reservationTerms = (string) ($paymentPercent === 100
        ? $contentSettings['full_payment_terms']
        : $contentSettings['reservation_terms']);

    return [
        'guest_name' => $guestName,
        'company_name' => $companyName,
        'guest_email' => $guestEmail,
        'guest_phone' => $guestPhone,
        'guest_address' => $guestAddress,
        'start_date' => $startDate->format('Y-m-d'),
        'end_date' => $endDate->format('Y-m-d'),
        'people_count' => $peopleCount,
        'night_count' => $nightCount,
        'rooms' => $rooms,
        'subtotal' => $subtotal,
        'discount_percent' => $discountPercent,
        'discount_amount' => $discountAmount,
        'total_amount' => $totalAmount,
        'tourist_tax_rate' => $touristTaxRate,
        'tourist_tax_amount' => $touristTaxAmount,
        'total_with_tax' => $totalWithTax,
        'advance_payment' => $advancePayment,
        'remaining_balance' => round($totalWithTax - $advancePayment, 2),
        'include_payment_info' => $includePaymentInfo === '1' ? 1 : 0,
        'include_reservation_terms' => $includeReservationTerms === '1' ? 1 : 0,
        'include_cancellation_policy' => $includeCancellationPolicy === '1' ? 1 : 0,
        'payment_plan_available' => true,
        'payment_percent' => $paymentPercent,
        'amount_due_now' => $amountDueNow,
        'balance_at_checkin' => $balanceAtCheckin,
        'reservation_description' => $reservationDescription,
        'payment_due_text' => (string) $contentSettings['payment_due_text'],
        'reservation_terms' => $reservationTerms,
        'cancellation_policy' => (string) $contentSettings['cancellation_policy'],
        'cancellation_note' => (string) $contentSettings['cancellation_note'],
        'contact_info' => (string) $contentSettings['contact_info'],
        'payment_details' => $paymentDetails,
        'invoice_notes' => $invoiceNotes,
    ];
}

function admin_invoice_default_settings(): array
{
    return [
        'reservation_description' => 'This invoice is for reservation for ({people_count} beds) in period from {start_date} to {end_date}.',
        'payment_details' => '',
        'full_payment_terms' => 'Full payment is required to confirm the reservation.',
        'payment_due_text' => 'Payment is due within 7 days.',
        'reservation_terms' => 'Reservation: 50% deposit required. Remaining 50% paid at check-in. By paying, the guest agrees to these terms.',
        'cancellation_policy' => "60+ days: Refund less €30 fee or full credit.\n30–60 days: No refund; 100% credit valid for 12 months.\nLess than 30 days: No refund or credit.",
        'cancellation_note' => 'If dates are rebooked, a refund or credit may be issued at our discretion. Credit requires a new reservation and is subject to availability.',
        'contact_info' => 'For questions about this invoice, contact Momirka Stankovic | +382 67 557 770 | momirkas@gmail.com.',
    ];
}

function admin_invoice_load_settings(mysqli $connection): array
{
    $defaults = admin_invoice_default_settings();
    $result = $connection->query(
        'SELECT reservation_description, payment_details, payment_due_text, reservation_terms, full_payment_terms,
            cancellation_policy, cancellation_note, contact_info
        FROM invoice_settings
        WHERE id = 1'
    );
    $settings = $result->fetch_assoc();

    return is_array($settings) ? array_merge($defaults, $settings) : $defaults;
}

function admin_invoice_save_settings(mysqli $connection, array $settings): void
{
    $statement = $connection->prepare(
        'INSERT INTO invoice_settings (
            id, reservation_description, payment_details, payment_due_text, reservation_terms, full_payment_terms,
            cancellation_policy, cancellation_note, contact_info
        ) VALUES (1, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
            reservation_description = VALUES(reservation_description),
            payment_details = VALUES(payment_details),
            payment_due_text = VALUES(payment_due_text),
            reservation_terms = VALUES(reservation_terms),
            full_payment_terms = VALUES(full_payment_terms),
            cancellation_policy = VALUES(cancellation_policy),
            cancellation_note = VALUES(cancellation_note),
            contact_info = VALUES(contact_info)'
    );
    $statement->bind_param(
        'ssssssss',
        $settings['reservation_description'],
        $settings['payment_details'],
        $settings['payment_due_text'],
        $settings['reservation_terms'],
        $settings['full_payment_terms'],
        $settings['cancellation_policy'],
        $settings['cancellation_note'],
        $settings['contact_info']
    );
    $statement->execute();
}

function admin_invoice_save(mysqli $connection, array $invoice): int
{
    $roomsSnapshot = json_encode($invoice['rooms'], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    $companyName = $invoice['company_name'] === '' ? null : $invoice['company_name'];
    $guestEmail = $invoice['guest_email'] === '' ? null : $invoice['guest_email'];
    $guestPhone = $invoice['guest_phone'] === '' ? null : $invoice['guest_phone'];
    $guestAddress = $invoice['guest_address'] === '' ? null : $invoice['guest_address'];
    $paymentDetails = $invoice['payment_details'] === '' ? null : $invoice['payment_details'];
    $invoiceNotes = $invoice['invoice_notes'] === '' ? null : $invoice['invoice_notes'];
    $paymentDueText = $invoice['payment_due_text'] === '' ? null : $invoice['payment_due_text'];
    $reservationTerms = $invoice['reservation_terms'] === '' ? null : $invoice['reservation_terms'];
    $cancellationPolicy = $invoice['cancellation_policy'] === '' ? null : $invoice['cancellation_policy'];
    $cancellationNote = $invoice['cancellation_note'] === '' ? null : $invoice['cancellation_note'];
    $contactInfo = $invoice['contact_info'] === '' ? null : $invoice['contact_info'];

    $connection->begin_transaction();
    try {
        $statement = $connection->prepare(
            'INSERT INTO invoices (
                invoice_number, guest_name, company_name, guest_email, guest_phone, guest_address,
                start_date, end_date, people_count, night_count, rooms_snapshot, subtotal,
                discount_percent, discount_amount, total_amount, tourist_tax_rate, tourist_tax_amount,
                total_with_tax, advance_payment, include_payment_info, include_reservation_terms,
                include_cancellation_policy, payment_percent, amount_due_now,
                balance_at_checkin, reservation_description,
                payment_due_text, reservation_terms, cancellation_policy, cancellation_note, contact_info,
                payment_details, invoice_notes
            ) VALUES (NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $statement->bind_param(
            'sssssssiisddddddddiiidddssssssss',
            $invoice['guest_name'],
            $companyName,
            $guestEmail,
            $guestPhone,
            $guestAddress,
            $invoice['start_date'],
            $invoice['end_date'],
            $invoice['people_count'],
            $invoice['night_count'],
            $roomsSnapshot,
            $invoice['subtotal'],
            $invoice['discount_percent'],
            $invoice['discount_amount'],
            $invoice['total_amount'],
            $invoice['tourist_tax_rate'],
            $invoice['tourist_tax_amount'],
            $invoice['total_with_tax'],
            $invoice['advance_payment'],
            $invoice['include_payment_info'],
            $invoice['include_reservation_terms'],
            $invoice['include_cancellation_policy'],
            $invoice['payment_percent'],
            $invoice['amount_due_now'],
            $invoice['balance_at_checkin'],
            $invoice['reservation_description'],
            $paymentDueText,
            $reservationTerms,
            $cancellationPolicy,
            $cancellationNote,
            $contactInfo,
            $paymentDetails,
            $invoiceNotes
        );
        $statement->execute();
        $invoiceId = (int) $connection->insert_id;

        $yearRow = $connection->query('SELECT YEAR(CURDATE()) AS invoice_year')->fetch_assoc();
        $year = is_array($yearRow) ? (int) $yearRow['invoice_year'] : 0;
        if ($year < 1000 || $year > 9999) {
            throw new RuntimeException('The database did not return a valid invoice year.');
        }
        $invoiceNumber = sprintf('VS-%04d-%06d', $year, $invoiceId);
        $update = $connection->prepare('UPDATE invoices SET invoice_number = ? WHERE id = ?');
        $update->bind_param('si', $invoiceNumber, $invoiceId);
        $update->execute();
        $connection->commit();

        return $invoiceId;
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_invoice_from_row(array $row): array
{
    $rooms = json_decode((string) $row['rooms_snapshot'], true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($rooms)) {
        throw new RuntimeException('The saved invoice room details are invalid.');
    }

    $invoice = $row;
    $invoice['rooms'] = $rooms;
    $invoice['payment_plan_available'] = $row['payment_percent'] !== null;
    $invoice['payment_percent'] = $invoice['payment_plan_available'] ? (float) $row['payment_percent'] : 100.0;
    $invoice['amount_due_now'] = $invoice['payment_plan_available']
        ? (float) $row['amount_due_now']
        : 0.0;
    $invoice['balance_at_checkin'] = $invoice['payment_plan_available']
        ? (float) $row['balance_at_checkin']
        : 0.0;
    $invoice['remaining_balance'] = round((float) $row['total_with_tax'] - (float) $row['advance_payment'], 2);

    return $invoice;
}

function admin_invoice_money(mixed $value): string
{
    return number_format((float) $value, 2, '.', ',');
}

function admin_invoice_date_label(string $value): string
{
    $date = admin_invoice_parse_date($value);

    return $date === null ? $value : $date->format('d M Y');
}

function admin_invoice_long_date_label(string $value): string
{
    $date = admin_invoice_parse_date($value);
    if ($date === null) {
        return $value;
    }

    $day = (int) $date->format('j');
    $suffix = ($day % 100 >= 11 && $day % 100 <= 13)
        ? 'th'
        : match ($day % 10) {
            1 => 'st',
            2 => 'nd',
            3 => 'rd',
            default => 'th',
        };

    return $date->format('F') . ' ' . $day . $suffix . ' ' . $date->format('Y');
}

function admin_invoice_render_document(array $invoice): void
{
    $isPreview = !is_string($invoice['invoice_number'] ?? null);
    $invoiceNumber = $isPreview ? 'PREVIEW' : $invoice['invoice_number'];
    $issuedDate = is_string($invoice['created_at'] ?? null)
        ? substr($invoice['created_at'], 0, 10)
        : date('Y-m-d');
    ?>
    <article class="admin-invoice-paper" id="invoice-document">
        <header class="admin-invoice-paper__header">
            <div class="admin-invoice-paper__seller">
                <img src="../assets/images/brand/logo-public.png" alt="Villa Stankovic">
                <p>
                    Villa Stankovic<br>
                    Brace Stipanic 22, Tivat, Montenegro
                </p>
            </div>
            <div class="admin-invoice-paper__number">
                <p class="eyebrow">Invoice</p>
                <strong class="<?= $isPreview ? 'admin-invoice-paper__number-preview' : '' ?>"><?= e($invoiceNumber) ?></strong>
                <span><?= $isPreview ? 'Not saved - no invoice number assigned' : 'Issued ' . e(admin_invoice_date_label($issuedDate)) ?></span>
            </div>
        </header>

        <div class="admin-invoice-paper__parties">
            <section>
                <p class="eyebrow">Bill to</p>
                <strong><?= e((string) $invoice['guest_name']) ?></strong>
                <?php if (!empty($invoice['company_name'])): ?><span><?= e((string) $invoice['company_name']) ?></span><?php endif; ?>
                <?php if (!empty($invoice['guest_address'])): ?><span><?= nl2br(e((string) $invoice['guest_address'])) ?></span><?php endif; ?>
                <?php if (!empty($invoice['guest_email'])): ?><span><?= e((string) $invoice['guest_email']) ?></span><?php endif; ?>
                <?php if (!empty($invoice['guest_phone'])): ?><span><?= e((string) $invoice['guest_phone']) ?></span><?php endif; ?>
            </section>
            <section class="admin-invoice-paper__stay">
                <p class="eyebrow">Reservation</p>
                <strong><?= e(admin_invoice_date_label((string) $invoice['start_date'])) ?> – <?= e(admin_invoice_date_label((string) $invoice['end_date'])) ?></strong>
                <span><?= e((string) $invoice['night_count']) ?> nights · <?= e((string) $invoice['people_count']) ?> guests</span>
            </section>
        </div>
        <?php if (!empty($invoice['reservation_description'])): ?>
            <p class="admin-invoice-paper__reservation-description"><?= e((string) $invoice['reservation_description']) ?></p>
        <?php endif; ?>

        <div class="admin-invoice-paper__table-wrap">
            <table class="admin-invoice-paper__table">
                <thead>
                    <tr><th>Accommodation</th><th>Amount</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($invoice['rooms'] as $room): ?>
                        <tr>
                            <td><?= e((string) $room['name']) ?></td>
                            <td><?= e(admin_invoice_money($room['price'])) ?> €</td>
                        </tr>
                    <?php endforeach; ?>
                    <tr class="admin-invoice-paper__total"><th>Subtotal</th><td><?= e(admin_invoice_money($invoice['subtotal'])) ?> €</td></tr>
                    <?php if ((float) $invoice['discount_percent'] > 0): ?>
                        <tr><th>Discount (<?= e(admin_invoice_money($invoice['discount_percent'])) ?>%)</th><td>−<?= e(admin_invoice_money($invoice['discount_amount'])) ?> €</td></tr>
                    <?php endif; ?>
                    <tr><th>Accommodation total</th><td><?= e(admin_invoice_money($invoice['total_amount'])) ?> €</td></tr>
                    <tr>
                        <th>Tourist tax (<?= e((string) $invoice['people_count']) ?> guests × <?= e((string) $invoice['night_count']) ?> nights × <?= e(admin_invoice_money($invoice['tourist_tax_rate'])) ?> €)</th>
                        <td><?= e(admin_invoice_money($invoice['tourist_tax_amount'])) ?> €</td>
                    </tr>
                    <tr class="admin-invoice-paper__grand-total"><th>Total including tax</th><td><?= e(admin_invoice_money($invoice['total_with_tax'])) ?> €</td></tr>
                    <tr><th>Amount already paid</th><td><?= e(admin_invoice_money($invoice['advance_payment'])) ?> €</td></tr>
                    <?php if (!empty($invoice['payment_plan_available'])): ?>
                        <tr class="admin-invoice-paper__due-now">
                            <th><?= (float) $invoice['payment_percent'] === 50.0 ? '50% deposit due' : 'Full amount due' ?></th>
                            <td><?= e(admin_invoice_money($invoice['amount_due_now'])) ?> €</td>
                        </tr>
                        <?php if ((float) $invoice['payment_percent'] < 100): ?>
                            <tr><th>Balance due at check-in</th><td><?= e(admin_invoice_money($invoice['balance_at_checkin'])) ?> €</td></tr>
                        <?php endif; ?>
                    <?php else: ?>
                        <tr class="admin-invoice-paper__balance"><th>Remaining balance</th><td><?= e(admin_invoice_money($invoice['remaining_balance'])) ?> €</td></tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>

        <?php if (!empty($invoice['include_payment_info']) && !empty($invoice['payment_details'])): ?>
            <section class="admin-invoice-paper__details">
                <h2>Payment details</h2>
                <p><?= nl2br(e((string) $invoice['payment_details'])) ?></p>
            </section>
        <?php endif; ?>
        <?php if (!empty($invoice['include_payment_info']) && !empty($invoice['payment_due_text'])): ?>
            <p class="admin-invoice-paper__payment-due"><?= e((string) $invoice['payment_due_text']) ?></p>
        <?php endif; ?>
        <?php if (!empty($invoice['include_reservation_terms']) && !empty($invoice['reservation_terms'])): ?>
            <section class="admin-invoice-paper__details">
                <h2>Reservation terms</h2>
                <p><?= nl2br(e((string) $invoice['reservation_terms'])) ?></p>
            </section>
        <?php endif; ?>
        <?php if (!empty($invoice['include_cancellation_policy']) && !empty($invoice['cancellation_policy'])): ?>
            <section class="admin-invoice-paper__details">
                <h2>Reservation and cancellation policy</h2>
                <p><?= nl2br(e((string) $invoice['cancellation_policy'])) ?></p>
            </section>
        <?php endif; ?>
        <?php if (!empty($invoice['include_cancellation_policy']) && !empty($invoice['cancellation_note'])): ?>
            <p class="admin-invoice-paper__contact"><?= e((string) $invoice['cancellation_note']) ?></p>
        <?php endif; ?>
        <?php if (!empty($invoice['invoice_notes'])): ?>
            <section class="admin-invoice-paper__details">
                <h2>Additional notes</h2>
                <p><?= nl2br(e((string) $invoice['invoice_notes'])) ?></p>
            </section>
        <?php endif; ?>
        <?php if (!empty($invoice['contact_info'])): ?>
            <p class="admin-invoice-paper__contact"><?= e((string) $invoice['contact_info']) ?></p>
        <?php endif; ?>

        <p class="admin-invoice-paper__thanks">Thank you for choosing Villa Stankovic.</p>
    </article>
    <?php
}

function admin_invoice_pdf_logo(): array
{
    $logoPath = dirname(__DIR__) . '/assets/images/brand/logo-public.png';
    if (!is_file($logoPath)) {
        throw new RuntimeException('The invoice logo file is missing.');
    }

    $imageInfo = getimagesize($logoPath);
    $imageData = file_get_contents($logoPath);
    if (
        !is_array($imageInfo)
        || ($imageInfo['mime'] ?? '') !== 'image/png'
        || !is_string($imageData)
        || strlen($imageData) < 33
        || substr($imageData, 0, 8) !== "\x89PNG\r\n\x1A\n"
    ) {
        throw new RuntimeException('The invoice logo file is invalid.');
    }

    $width = (int) $imageInfo[0];
    $height = (int) $imageInfo[1];
    if (ord($imageData[24]) !== 8 || ord($imageData[25]) !== 6 || ord($imageData[28]) !== 0) {
        throw new RuntimeException('The invoice logo must be a non-interlaced RGBA PNG.');
    }

    $idatData = '';
    $chunkOffset = 8;
    $imageLength = strlen($imageData);
    while ($chunkOffset + 12 <= $imageLength) {
        $chunkLength = unpack('Nlength', substr($imageData, $chunkOffset, 4))['length'];
        if ($chunkOffset + 12 + $chunkLength > $imageLength) {
            throw new RuntimeException('The invoice logo PNG is incomplete.');
        }

        $chunkType = substr($imageData, $chunkOffset + 4, 4);
        if ($chunkType === 'IDAT') {
            $idatData .= substr($imageData, $chunkOffset + 8, $chunkLength);
        }
        $chunkOffset += 12 + $chunkLength;
        if ($chunkType === 'IEND') {
            break;
        }
    }
    if ($idatData === '' || !function_exists('zlib_decode') || !function_exists('gzcompress')) {
        throw new RuntimeException('The invoice logo PNG could not be decoded.');
    }

    $decodedData = zlib_decode($idatData);
    $rowLength = $width * 4;
    if (!is_string($decodedData) || strlen($decodedData) !== ($rowLength + 1) * $height) {
        throw new RuntimeException('The invoice logo PNG pixel data is invalid.');
    }

    $rgbData = str_repeat("\0", $width * $height * 3);
    $alphaData = str_repeat("\0", $width * $height);
    $previousRow = str_repeat("\0", $rowLength);
    $decodedOffset = 0;
    $paeth = static function (int $left, int $above, int $upperLeft): int {
        $estimate = $left + $above - $upperLeft;
        $leftDistance = abs($estimate - $left);
        $aboveDistance = abs($estimate - $above);
        $upperLeftDistance = abs($estimate - $upperLeft);
        if ($leftDistance <= $aboveDistance && $leftDistance <= $upperLeftDistance) {
            return $left;
        }
        return $aboveDistance <= $upperLeftDistance ? $above : $upperLeft;
    };

    for ($y = 0; $y < $height; $y++) {
        $filterType = ord($decodedData[$decodedOffset++]);
        if ($filterType > 4) {
            throw new RuntimeException('The invoice logo PNG uses an unsupported row filter.');
        }

        $row = str_repeat("\0", $rowLength);
        for ($x = 0; $x < $rowLength; $x++) {
            $filteredByte = ord($decodedData[$decodedOffset++]);
            $left = $x >= 4 ? ord($row[$x - 4]) : 0;
            $above = ord($previousRow[$x]);
            $upperLeft = $x >= 4 ? ord($previousRow[$x - 4]) : 0;
            $predictor = match ($filterType) {
                1 => $left,
                2 => $above,
                3 => intdiv($left + $above, 2),
                4 => $paeth($left, $above, $upperLeft),
                default => 0,
            };
            $row[$x] = chr(($filteredByte + $predictor) & 0xFF);
        }

        $rgbRowOffset = $y * $width * 3;
        $alphaRowOffset = $y * $width;
        for ($x = 0; $x < $width; $x++) {
            $sourceOffset = $x * 4;
            $rgbOffset = $rgbRowOffset + $x * 3;
            $rgbData[$rgbOffset] = $row[$sourceOffset];
            $rgbData[$rgbOffset + 1] = $row[$sourceOffset + 1];
            $rgbData[$rgbOffset + 2] = $row[$sourceOffset + 2];
            $alphaData[$alphaRowOffset + $x] = $row[$sourceOffset + 3];
        }
        $previousRow = $row;
    }

    $compressedRgb = gzcompress($rgbData);
    $compressedAlpha = gzcompress($alphaData);
    if (!is_string($compressedRgb) || !is_string($compressedAlpha)) {
        throw new RuntimeException('The invoice logo PNG could not be compressed for the PDF.');
    }

    return [
        'data' => $compressedRgb,
        'alpha' => $compressedAlpha,
        'width' => $width,
        'height' => $height,
    ];
}

function admin_invoice_pdf(array $invoice): string
{
    $logo = admin_invoice_pdf_logo();
    $lines = [];
    $addLine = static function (string $text, bool $bold = false, int $size = 10, int $gap = 0) use (&$lines): void {
        $text = iconv('UTF-8', 'Windows-1252//TRANSLIT', $text);
        if (!is_string($text)) {
            $text = '';
        }
        $wrapped = wordwrap($text, 88, "\n", true);
        foreach (explode("\n", $wrapped) as $index => $line) {
            $lines[] = [
                'text' => $line,
                'bold' => $bold,
                'size' => $size,
                'gap' => $index === 0 ? $gap : 0,
            ];
        }
    };

    $addLine('VILLA STANKOVIC', true, 18, 4);
    $addLine('Brace Stipanic 22, Tivat, Montenegro');
    $isPreview = !is_string($invoice['invoice_number'] ?? null);
    $addLine('INVOICE  ' . ($isPreview ? 'PREVIEW' : (string) $invoice['invoice_number']));
    $addLine($isPreview
        ? 'Not saved - no invoice number assigned.'
        : 'Issued: ' . admin_invoice_date_label(substr((string) $invoice['created_at'], 0, 10)));
    $addLine('');
    $addLine('BILL TO', true, 11, 3);
    $addLine((string) $invoice['guest_name']);
    foreach (['company_name', 'guest_address', 'guest_email', 'guest_phone'] as $field) {
        $value = trim((string) ($invoice[$field] ?? ''));
        if ($value !== '') {
            foreach (preg_split('/\R/u', $value) ?: [$value] as $valueLine) {
                $addLine($valueLine);
            }
        }
    }
    $addLine('');
    $addLine(
        'Reservation: ' . admin_invoice_date_label((string) $invoice['start_date'])
            . ' to ' . admin_invoice_date_label((string) $invoice['end_date'])
            . '  |  ' . (string) $invoice['night_count'] . ' nights  |  '
            . (string) $invoice['people_count'] . ' guests',
        true,
        10,
        2
    );
    if (!empty($invoice['reservation_description'])) {
        $addLine((string) $invoice['reservation_description']);
    }
    $addLine('');
    $addLine('ACCOMMODATION AND CHARGES', true, 11, 3);
    foreach ($invoice['rooms'] as $room) {
        $addLine((string) $room['name'] . ' — ' . admin_invoice_money($room['price']) . ' EUR');
    }
    $addLine('');
    $addLine('Subtotal: ' . admin_invoice_money($invoice['subtotal']) . ' EUR');
    if ((float) $invoice['discount_percent'] > 0) {
        $addLine(
            'Discount (' . admin_invoice_money($invoice['discount_percent']) . '%): -'
                . admin_invoice_money($invoice['discount_amount']) . ' EUR'
        );
    }
    $addLine('Accommodation total: ' . admin_invoice_money($invoice['total_amount']) . ' EUR');
    $addLine(
        'Tourist tax (' . (string) $invoice['people_count'] . ' x ' . (string) $invoice['night_count']
            . ' x ' . admin_invoice_money($invoice['tourist_tax_rate']) . ' EUR): '
            . admin_invoice_money($invoice['tourist_tax_amount']) . ' EUR'
    );
    $addLine('TOTAL INCLUDING TAX: ' . admin_invoice_money($invoice['total_with_tax']) . ' EUR', true, 12, 3);
    $addLine('Amount already paid: ' . admin_invoice_money($invoice['advance_payment']) . ' EUR');
    if (!empty($invoice['payment_plan_available'])) {
        $dueLabel = (float) $invoice['payment_percent'] === 50.0
            ? '50% deposit due: '
            : 'Full amount due: ';
        $addLine($dueLabel . admin_invoice_money($invoice['amount_due_now']) . ' EUR', true, 10);
        if ((float) $invoice['payment_percent'] < 100) {
            $addLine('Balance due at check-in: ' . admin_invoice_money($invoice['balance_at_checkin']) . ' EUR');
        }
    } else {
        $addLine('REMAINING BALANCE: ' . admin_invoice_money($invoice['remaining_balance']) . ' EUR', true, 12);
    }

    if (!empty($invoice['include_payment_info'])) {
        foreach (['payment_details' => 'PAYMENT INFORMATION', 'payment_due_text' => ''] as $field => $heading) {
            $value = trim((string) ($invoice[$field] ?? ''));
            if ($value !== '') {
                $addLine('');
                if ($heading !== '') {
                    $addLine($heading, true, 11, 2);
                }
                foreach (preg_split('/\R/u', $value) ?: [$value] as $valueLine) {
                    $addLine($valueLine);
                }
            }
        }
    }
    $policyFields = [];
    if (!empty($invoice['include_reservation_terms'])) {
        $policyFields['reservation_terms'] = 'RESERVATION TERMS';
    }
    if (!empty($invoice['include_cancellation_policy'])) {
        $policyFields['cancellation_policy'] = 'RESERVATION AND CANCELLATION POLICY';
        $policyFields['cancellation_note'] = 'CANCELLATION NOTE';
    }
    $policyFields['invoice_notes'] = 'ADDITIONAL NOTES';
    $policyFields['contact_info'] = 'CONTACT';
    foreach ($policyFields as $field => $heading) {
        $value = trim((string) ($invoice[$field] ?? ''));
        if ($value !== '') {
            $addLine('');
            $addLine($heading, true, 11, 2);
            foreach (preg_split('/\R/u', $value) ?: [$value] as $valueLine) {
                $addLine($valueLine);
            }
        }
    }
    $addLine('');
    $addLine('Thank you for choosing Villa Stankovic.', true, 11, 4);

    $pages = [];
    $currentLines = [];
    $currentY = 790.0;
    foreach ($lines as $line) {
        $requiredHeight = $line['gap'] + max(14, $line['size'] + 5);
        if ($currentY - $requiredHeight < 48 && $currentLines !== []) {
            $pages[] = $currentLines;
            $currentLines = [];
            $currentY = 790.0;
        }
        $currentY -= $line['gap'];
        if ($line['text'] !== '') {
            $fontId = $line['bold'] ? 2 : 1;
            $currentLines[] = sprintf(
                'BT /F%d %d Tf 1 0 0 1 50 %.2F Tm <%s> Tj ET',
                $fontId,
                $line['size'],
                $currentY,
                strtoupper(bin2hex($line['text']))
            );
        }
        $currentY -= max(14, $line['size'] + 5);
    }
    if ($currentLines !== [] || $pages === []) {
        $pages[] = $currentLines;
    }

    $objects = [];
    $objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    $pageObjectIds = [];
    $objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
    $objects[4] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
    $logoObjectId = 5;
    $logoMaskObjectId = 6;
    $objects[$logoObjectId] = '<< /Type /XObject /Subtype /Image /Width ' . $logo['width']
        . ' /Height ' . $logo['height']
        . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /SMask '
        . $logoMaskObjectId . ' 0 R /Length '
        . strlen($logo['data']) . " >>\nstream\n" . $logo['data'] . "\nendstream";
    $objects[$logoMaskObjectId] = '<< /Type /XObject /Subtype /Image /Width ' . $logo['width']
        . ' /Height ' . $logo['height']
        . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length '
        . strlen($logo['alpha']) . " >>\nstream\n" . $logo['alpha'] . "\nendstream";
    $nextObjectId = 7;
    foreach ($pages as $pageIndex => $pageLines) {
        $pageId = $nextObjectId++;
        $contentId = $nextObjectId++;
        $pageObjectIds[] = $pageId;
        $content = implode("\n", $pageLines);
        if ($pageIndex === 0) {
            $logoWidth = 150.0;
            $logoHeight = $logoWidth * $logo['height'] / $logo['width'];
            $logoCommand = sprintf(
                'q %.2F 0 0 %.2F 395 790 cm /Im1 Do Q',
                $logoWidth,
                $logoHeight
            );
            $content = $logoCommand . "\n" . $content;
        }
        $objects[$pageId] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> /XObject << /Im1 ' . $logoObjectId . ' 0 R >> >> /Contents ' . $contentId . ' 0 R >>';
        $objects[$contentId] = '<< /Length ' . strlen($content) . " >>\nstream\n" . $content . "\nendstream";
    }
    $children = implode(' ', array_map(static fn (int $id): string => $id . ' 0 R', $pageObjectIds));
    $objects[2] = '<< /Type /Pages /Kids [' . $children . '] /Count ' . count($pageObjectIds) . ' >>';

    ksort($objects, SORT_NUMERIC);
    $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
    $offsets = [0];
    foreach ($objects as $id => $object) {
        $offsets[$id] = strlen($pdf);
        $pdf .= $id . " 0 obj\n" . $object . "\nendobj\n";
    }
    $xrefOffset = strlen($pdf);
    $objectCount = max(array_keys($objects)) + 1;
    $pdf .= "xref\n0 " . $objectCount . "\n0000000000 65535 f \n";
    for ($id = 1; $id < $objectCount; $id++) {
        $pdf .= sprintf("%010d 00000 n \n", $offsets[$id] ?? 0);
    }
    $pdf .= "trailer\n<< /Size " . $objectCount . " /Root 1 0 R >>\nstartxref\n" . $xrefOffset . "\n%%EOF";

    return $pdf;
}
