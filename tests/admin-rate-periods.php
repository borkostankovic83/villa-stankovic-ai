<?php

declare(strict_types=1);

require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/admin-rate-periods.php';

$connection = database_connection();
$connection->query("SET SESSION sql_mode = 'STRICT_ALL_TABLES'");
$connection->query('CREATE TEMPORARY TABLE apartments (id INT PRIMARY KEY) ENGINE=InnoDB');
$connection->query('CREATE TEMPORARY TABLE apartment_rate_periods (
    id INT AUTO_INCREMENT PRIMARY KEY, apartment_id INT NOT NULL,
    start_date DATE NOT NULL, end_date DATE NOT NULL, nightly_rate DECIMAL(5,2) NOT NULL
) ENGINE=InnoDB');
$connection->query('INSERT INTO apartments VALUES (1), (2)');

function expect_periods(mysqli $connection, array $expected): void
{
    $actual = $connection->query(
        'SELECT start_date, end_date, nightly_rate FROM apartment_rate_periods WHERE apartment_id = 1 ORDER BY start_date'
    )->fetch_all(MYSQLI_NUM);
    if ($actual !== $expected) {
        throw new RuntimeException('Unexpected periods: ' . json_encode($actual));
    }
}

$connection->query("INSERT INTO apartment_rate_periods (apartment_id, start_date, end_date, nightly_rate) VALUES
    (1, '2026-01-01', '2026-01-31', 65.25),
    (1, '2026-02-01', '2026-02-28', 75.00),
    (1, '2026-03-01', '2026-03-31', 85.00),
    (2, '2026-01-01', '2026-12-31', 42.00)");
$initial = [
    ['2026-01-01', '2026-01-31', '65.25'],
    ['2026-02-01', '2026-02-28', '75.00'],
    ['2026-03-01', '2026-03-31', '85.00'],
];

try {
    admin_rate_period_save($connection, 1, 2026, null, '2026-01-10', '2026-01-20', '100');
    throw new LogicException('An overlapping save must require confirmation.');
} catch (RuntimeException $exception) {
    if (!str_contains($exception->getMessage(), 'Replace existing prices')) {
        throw $exception;
    }
}
expect_periods($connection, $initial);

try {
    admin_rate_period_save($connection, 1, 2026, null, '2026-01-10', '2026-02-20', '1000', true);
    throw new LogicException('A storage failure must roll back the entire replacement.');
} catch (mysqli_sql_exception $exception) {
    expect_periods($connection, $initial);
}

admin_rate_period_save($connection, 1, 2026, null, '2026-01-10', '2026-01-20', '100', true);
expect_periods($connection, [
    ['2026-01-01', '2026-01-09', '65.25'],
    ['2026-01-10', '2026-01-20', '100.00'],
    ['2026-01-21', '2026-01-31', '65.25'],
    ['2026-02-01', '2026-02-28', '75.00'],
    ['2026-03-01', '2026-03-31', '85.00'],
]);

admin_rate_period_save($connection, 1, 2026, null, '2026-01-20', '2026-03-15', '123.45', true);
expect_periods($connection, [
    ['2026-01-01', '2026-01-09', '65.25'],
    ['2026-01-10', '2026-01-19', '100.00'],
    ['2026-01-20', '2026-03-15', '123.45'],
    ['2026-03-16', '2026-03-31', '85.00'],
]);

admin_rate_period_save($connection, 1, 2026, null, '2026-12-30', '2027-01-02', '90');
admin_rate_period_save($connection, 1, 2026, null, '2026-12-31', '2027-01-01', '95', true);
expect_periods($connection, [
    ['2026-01-01', '2026-01-09', '65.25'],
    ['2026-01-10', '2026-01-19', '100.00'],
    ['2026-01-20', '2026-03-15', '123.45'],
    ['2026-03-16', '2026-03-31', '85.00'],
    ['2026-12-30', '2026-12-30', '90.00'],
    ['2026-12-31', '2026-12-31', '95.00'],
    ['2027-01-01', '2027-01-01', '95.00'],
    ['2027-01-02', '2027-01-02', '90.00'],
]);

$otherRoom = $connection->query('SELECT nightly_rate FROM apartment_rate_periods WHERE apartment_id = 2')->fetch_row();
if ($otherRoom !== ['42.00']) {
    throw new RuntimeException('A different room was modified.');
}

echo "Rate replacement tests passed.\n";
