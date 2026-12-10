<?php

declare(strict_types=1);

function admin_rate_period_parse_date(string $value): ?DateTimeImmutable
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

function admin_rate_period_format_rate(float $rate): string
{
    return number_format($rate, floor($rate) === $rate ? 0 : 2, '.', ',');
}

function admin_rate_period_save(
    mysqli $connection,
    int $apartmentId,
    int $year,
    ?int $rateId,
    string $startDateRaw,
    string $endDateRaw,
    string $nightlyRateRaw,
    bool $replaceOverlapping = false
): void {
    if ($year < 1000 || $year > 9998 || preg_match('/^\d{1,5}(?:\.\d{1,2})?$/', $nightlyRateRaw) !== 1) {
        throw new RuntimeException('Enter a valid nightly rate from 0 to 99,999.99 €.');
    }

    $startDate = admin_rate_period_parse_date($startDateRaw);
    $endDate = admin_rate_period_parse_date($endDateRaw);
    if (
        $startDate === null
        || $endDate === null
        || $endDate < $startDate
        || (int) $startDate->format('Y') !== $year
        || (int) $endDate->format('Y') > 9998
        || ($rateId !== null && (int) $endDate->format('Y') !== $year)
    ) {
        throw new RuntimeException($rateId === null
            ? 'Choose valid dates in order, starting in the selected year and ending by 9998.'
            : 'Both dates must be valid, in order, and within the selected year.');
    }

    $startValue = $startDate->format('Y-m-d');
    $endValue = $endDate->format('Y-m-d');
    $yearStart = sprintf('%04d-01-01', $year);
    $nextYearStart = sprintf('%04d-01-01', $year + 1);
    $nightlyRate = (float) $nightlyRateRaw;

    $connection->begin_transaction();
    try {
        $lockApartment = $connection->prepare('SELECT id FROM apartments WHERE id = ? FOR UPDATE');
        $lockApartment->bind_param('i', $apartmentId);
        $lockApartment->execute();
        if ($lockApartment->get_result()->num_rows === 0) {
            throw new RuntimeException('That room no longer exists. Reload the page and try again.');
        }

        if ($rateId !== null) {
            $findRate = $connection->prepare(
                'SELECT id FROM apartment_rate_periods
                WHERE id = ? AND apartment_id = ? AND start_date >= ? AND start_date < ?
                FOR UPDATE'
            );
            $findRate->bind_param('iiss', $rateId, $apartmentId, $yearStart, $nextYearStart);
            $findRate->execute();
            if ($findRate->get_result()->num_rows === 0) {
                throw new RuntimeException('That rate period no longer exists. Reload the page and try again.');
            }

            $overlap = $connection->prepare(
                'SELECT id, start_date, end_date, nightly_rate FROM apartment_rate_periods
                WHERE apartment_id = ? AND id <> ? AND start_date <= ? AND end_date >= ?
                ORDER BY start_date, id FOR UPDATE'
            );
            $overlap->bind_param('iiss', $apartmentId, $rateId, $endValue, $startValue);
        } else {
            $overlap = $connection->prepare(
                'SELECT id, start_date, end_date, nightly_rate FROM apartment_rate_periods
                WHERE apartment_id = ? AND start_date <= ? AND end_date >= ?
                ORDER BY start_date, id FOR UPDATE'
            );
            $overlap->bind_param('iss', $apartmentId, $endValue, $startValue);
        }
        $overlap->execute();
        $overlappingPeriods = $overlap->get_result()->fetch_all(MYSQLI_ASSOC);
        if ($overlappingPeriods !== [] && (!$replaceOverlapping || $rateId !== null)) {
            throw new RuntimeException($rateId === null
                ? 'This date range overlaps existing prices. Select “Replace existing prices in this range” to override them.'
                : 'This date range overlaps another rate period. Use the date range form above to replace existing prices.');
        }

        if ($rateId === null) {
            foreach ($overlappingPeriods as $period) {
                $periodId = (int) $period['id'];
                $keepBefore = $period['start_date'] < $startValue;
                $keepAfter = $period['end_date'] > $endValue;
                if ($keepBefore && $keepAfter) {
                    $beforeEnd = $startDate->modify('-1 day')->format('Y-m-d');
                    $afterStart = $endDate->modify('+1 day')->format('Y-m-d');
                    $update = $connection->prepare('UPDATE apartment_rate_periods SET end_date = ? WHERE id = ? AND apartment_id = ?');
                    $update->bind_param('sii', $beforeEnd, $periodId, $apartmentId);
                    $update->execute();
                    $insert = $connection->prepare('INSERT INTO apartment_rate_periods (apartment_id, start_date, end_date, nightly_rate) VALUES (?, ?, ?, ?)');
                    $insert->bind_param('isss', $apartmentId, $afterStart, $period['end_date'], $period['nightly_rate']);
                    $insert->execute();
                } elseif ($keepBefore || $keepAfter) {
                    $newStart = $keepAfter ? $endDate->modify('+1 day')->format('Y-m-d') : $period['start_date'];
                    $newEnd = $keepBefore ? $startDate->modify('-1 day')->format('Y-m-d') : $period['end_date'];
                    $update = $connection->prepare('UPDATE apartment_rate_periods SET start_date = ?, end_date = ? WHERE id = ? AND apartment_id = ?');
                    $update->bind_param('ssii', $newStart, $newEnd, $periodId, $apartmentId);
                    $update->execute();
                } else {
                    $delete = $connection->prepare('DELETE FROM apartment_rate_periods WHERE id = ? AND apartment_id = ?');
                    $delete->bind_param('ii', $periodId, $apartmentId);
                    $delete->execute();
                }
            }
            $save = $connection->prepare(
                'INSERT INTO apartment_rate_periods (apartment_id, start_date, end_date, nightly_rate)
                VALUES (?, ?, ?, ?)'
            );
            $save->bind_param('issd', $apartmentId, $segmentStart, $segmentEnd, $nightlyRate);
            $segmentDate = $startDate;
            while ($segmentDate <= $endDate) {
                $segmentStart = $segmentDate->format('Y-m-d');
                $yearEnd = $segmentDate->setDate((int) $segmentDate->format('Y'), 12, 31);
                $segmentEndDate = $yearEnd < $endDate ? $yearEnd : $endDate;
                $segmentEnd = $segmentEndDate->format('Y-m-d');
                $save->execute();
                $segmentDate = $segmentEndDate->modify('+1 day');
            }
        } else {
            $save = $connection->prepare(
                'UPDATE apartment_rate_periods
                SET start_date = ?, end_date = ?, nightly_rate = ?
                WHERE id = ? AND apartment_id = ?'
            );
            $save->bind_param('ssdii', $startValue, $endValue, $nightlyRate, $rateId, $apartmentId);
        }
        if ($rateId !== null) {
            $save->execute();
        }
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_rate_period_delete(mysqli $connection, int $apartmentId, int $year, int $rateId): void
{
    if ($year < 1000 || $year > 9998) {
        throw new RuntimeException('Choose a valid pricing year.');
    }

    $yearStart = sprintf('%04d-01-01', $year);
    $nextYearStart = sprintf('%04d-01-01', $year + 1);
    $connection->begin_transaction();
    try {
        $lockApartment = $connection->prepare('SELECT id FROM apartments WHERE id = ? FOR UPDATE');
        $lockApartment->bind_param('i', $apartmentId);
        $lockApartment->execute();
        if ($lockApartment->get_result()->num_rows === 0) {
            throw new RuntimeException('That room no longer exists. Reload the page and try again.');
        }

        $delete = $connection->prepare(
            'DELETE FROM apartment_rate_periods
            WHERE id = ? AND apartment_id = ? AND start_date >= ? AND start_date < ?'
        );
        $delete->bind_param('iiss', $rateId, $apartmentId, $yearStart, $nextYearStart);
        $delete->execute();
        if ($delete->affected_rows !== 1) {
            throw new RuntimeException('That rate period no longer exists. Reload the page and try again.');
        }
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}
