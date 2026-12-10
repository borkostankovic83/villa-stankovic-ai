<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function admin_credit_cents(string $value): ?int
{
    if (!preg_match('/^(\d{1,8})(?:\.(\d{1,2}))?$/D', $value, $matches)) {
        return null;
    }

    return (int) $matches[1] * 100 + (int) str_pad($matches[2] ?? '', 2, '0');
}

function admin_credit_amount(int $cents): string
{
    return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
}

function admin_credit_date(string $value): ?DateTimeImmutable
{
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    return $date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $date->format('Y-m-d') === $value ? $date : null;
}

function admin_credit_booking_id(mysqli $connection, string $value): ?int
{
    if ($value === '') {
        return null;
    }
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!is_int($id)) {
        throw new InvalidArgumentException('Choose a valid booking or leave it unlinked.');
    }
    $statement = $connection->prepare('SELECT id FROM bookings WHERE id = ?');
    $statement->bind_param('i', $id);
    $statement->execute();
    $exists = $statement->get_result()->num_rows === 1;
    $statement->close();
    if (!$exists) {
        throw new InvalidArgumentException('The selected booking no longer exists.');
    }
    return $id;
}

function admin_credit_request_token(string $token): void
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
        throw new InvalidArgumentException('This form has expired. Reload the page and try again.');
    }
}

function admin_credit_create(mysqli $connection, array $values): int
{
    admin_credit_request_token($values['request_token']);
    $amount = admin_credit_cents($values['amount']);
    $expiry = admin_credit_date($values['expires_on']);
    $today = (string) $connection->query('SELECT CURDATE()')->fetch_row()[0];
    if ($values['guest_name'] === '' || strlen($values['guest_name']) > 120
        || strlen($values['guest_email']) > 254
        || ($values['guest_email'] !== '' && !filter_var($values['guest_email'], FILTER_VALIDATE_EMAIL))
        || strlen($values['note']) > 4000 || $amount === null || $amount <= 0
        || $expiry === null || $expiry->format('Y-m-d') < $today) {
        throw new InvalidArgumentException('Enter a guest name, valid email and positive amount, and an expiry date no earlier than today.');
    }

    $existing = $connection->prepare('SELECT id FROM guest_credits WHERE request_token = ?');
    $existing->bind_param('s', $values['request_token']);
    $existing->execute();
    $row = $existing->get_result()->fetch_assoc();
    $existing->close();
    if ($row) {
        return (int) $row['id'];
    }

    $bookingId = admin_credit_booking_id($connection, $values['booking_id']);
    $amountValue = admin_credit_amount($amount);
    $statement = $connection->prepare(
        'INSERT INTO guest_credits (request_token, guest_name, guest_email, original_booking_id, amount, issued_on, expires_on, note)
         VALUES (?, ?, ?, ?, ?, CURDATE(), ?, ?)'
    );
    $statement->bind_param('sssisss', $values['request_token'], $values['guest_name'], $values['guest_email'], $bookingId, $amountValue, $values['expires_on'], $values['note']);
    try {
        $statement->execute();
    } catch (mysqli_sql_exception $exception) {
        if ($exception->getCode() !== 1062) {
            throw $exception;
        }
        $existing = $connection->prepare('SELECT id FROM guest_credits WHERE request_token = ?');
        $existing->bind_param('s', $values['request_token']);
        $existing->execute();
        $row = $existing->get_result()->fetch_assoc();
        $existing->close();
        if (!$row) {
            throw $exception;
        }
        $statement->close();
        return (int) $row['id'];
    }
    $id = (int) $connection->insert_id;
    $statement->close();
    return $id;
}

function admin_credit_record_use(mysqli $connection, int $creditId, array $values): void
{
    admin_credit_request_token($values['request_token']);
    $amount = admin_credit_cents($values['amount']);
    if ($amount === null || $amount <= 0 || strlen($values['note']) > 4000) {
        throw new InvalidArgumentException('Enter a positive amount and a note of at most 4,000 characters.');
    }

    $connection->begin_transaction();
    try {
        $statement = $connection->prepare('SELECT amount, expires_on, CURDATE() AS today FROM guest_credits WHERE id = ? FOR UPDATE');
        $statement->bind_param('i', $creditId);
        $statement->execute();
        $credit = $statement->get_result()->fetch_assoc();
        $statement->close();
        if (!$credit) {
            throw new InvalidArgumentException('This credit no longer exists.');
        }

        $statement = $connection->prepare('SELECT credit_id FROM guest_credit_uses WHERE request_token = ?');
        $statement->bind_param('s', $values['request_token']);
        $statement->execute();
        $existing = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($existing) {
            if ((int) $existing['credit_id'] !== $creditId) {
                throw new InvalidArgumentException('This form has expired. Reload the page and try again.');
            }
            $connection->commit();
            return;
        }
        if ($credit['expires_on'] < $credit['today']) {
            throw new InvalidArgumentException('This credit has expired. Update its expiry date before recording use.');
        }

        $statement = $connection->prepare('SELECT COALESCE(SUM(amount), 0) AS used FROM guest_credit_uses WHERE credit_id = ?');
        $statement->bind_param('i', $creditId);
        $statement->execute();
        $used = (string) $statement->get_result()->fetch_assoc()['used'];
        $statement->close();
        $balance = admin_credit_cents((string) $credit['amount']) - admin_credit_cents($used);
        if ($amount > $balance) {
            throw new InvalidArgumentException('The amount exceeds the remaining credit balance.');
        }
        $bookingId = admin_credit_booking_id($connection, $values['booking_id']);
        $amountValue = admin_credit_amount($amount);
        $statement = $connection->prepare(
            'INSERT INTO guest_credit_uses (credit_id, request_token, amount, booking_id, note) VALUES (?, ?, ?, ?, ?)'
        );
        $statement->bind_param('issis', $creditId, $values['request_token'], $amountValue, $bookingId, $values['note']);
        $statement->execute();
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_credit_update_expiry(mysqli $connection, int $creditId, string $expiresOn): void
{
    if (admin_credit_date($expiresOn) === null) {
        throw new InvalidArgumentException('Enter a valid expiry date.');
    }
    $connection->begin_transaction();
    try {
        $statement = $connection->prepare('SELECT issued_on FROM guest_credits WHERE id = ? FOR UPDATE');
        $statement->bind_param('i', $creditId);
        $statement->execute();
        $credit = $statement->get_result()->fetch_assoc();
        $statement->close();
        if (!$credit) {
            throw new InvalidArgumentException('This credit no longer exists.');
        }
        $statement = $connection->prepare('SELECT MAX(DATE(used_at)) AS last_use FROM guest_credit_uses WHERE credit_id = ?');
        $statement->bind_param('i', $creditId);
        $statement->execute();
        $lastUse = $statement->get_result()->fetch_assoc()['last_use'];
        $statement->close();
        if ($expiresOn < $credit['issued_on'] || ($lastUse !== null && $expiresOn < $lastUse)) {
            throw new InvalidArgumentException('Expiry cannot be before the issue date or a recorded use.');
        }
        $statement = $connection->prepare('UPDATE guest_credits SET expires_on = ? WHERE id = ?');
        $statement->bind_param('si', $expiresOn, $creditId);
        $statement->execute();
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}
