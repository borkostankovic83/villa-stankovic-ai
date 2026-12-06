<?php

require_once __DIR__ . '/database.php';

function format_stay_nightly_rate(float $rate): string
{
    return number_format($rate, floor($rate) === $rate ? 0 : 2, '.', ',');
}

function stay_pricing_for_current_year(): array
{
    static $prices = null;
    if ($prices !== null) {
        return $prices;
    }

    $prices = [];
    try {
        $connection = database_connection();
        $yearRow = $connection->query('SELECT YEAR(CURDATE()) AS current_year')->fetch_assoc();
        $year = is_array($yearRow) ? (int) $yearRow['current_year'] : 0;
        if ($year < 1000 || $year > 9998) {
            throw new RuntimeException('The database did not return a valid pricing year.');
        }

        $yearStart = sprintf('%04d-01-01', $year);
        $nextYearStart = sprintf('%04d-01-01', $year + 1);
        $yearDays = (int) (new DateTimeImmutable($yearStart))->diff(new DateTimeImmutable($nextYearStart))->format('%a');
        $statement = $connection->prepare(
            'SELECT
                apartment_id,
                SUM(DATEDIFF(end_date, start_date) + 1) AS covered_days,
                MIN(nightly_rate) AS minimum_rate
            FROM apartment_rate_periods
            WHERE start_date >= ? AND end_date < ?
            GROUP BY apartment_id'
        );
        $statement->bind_param('ss', $yearStart, $nextYearStart);
        $statement->execute();

        foreach ($statement->get_result()->fetch_all(MYSQLI_ASSOC) as $row) {
            if ((int) $row['covered_days'] === $yearDays) {
                $prices[(int) $row['apartment_id']] = (float) $row['minimum_rate'];
            }
        }
    } catch (RuntimeException | mysqli_sql_exception $exception) {
        error_log('Public stay prices could not be loaded: ' . $exception->getMessage());
    }

    return $prices;
}
