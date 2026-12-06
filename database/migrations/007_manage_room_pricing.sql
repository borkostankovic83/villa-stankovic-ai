CREATE TABLE villa_stankovic.apartment_rate_periods (
    id INT NOT NULL AUTO_INCREMENT,
    apartment_id INT(11) NOT NULL,
    start_date DATE NOT NULL,
    end_date DATE NOT NULL,
    nightly_rate DECIMAL(10, 2) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_apartment_rate_periods_dates (apartment_id, start_date, end_date),
    CONSTRAINT fk_apartment_rate_periods_apartment
        FOREIGN KEY (apartment_id) REFERENCES villa_stankovic.apartments (id)
        ON DELETE CASCADE
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.apartment_rate_periods (
    apartment_id,
    start_date,
    end_date,
    nightly_rate
)
SELECT
    a.id,
    DATE_ADD(MAKEDATE(YEAR(CURDATE()), 1), INTERVAL (months.month_number - 1) MONTH),
    LAST_DAY(DATE_ADD(MAKEDATE(YEAR(CURDATE()), 1), INTERVAL (months.month_number - 1) MONTH)),
    CASE months.month_number
        WHEN 5 THEN a.may
        WHEN 6 THEN a.jun
        WHEN 7 THEN a.jul
        WHEN 8 THEN a.aug
        WHEN 9 THEN a.sep
        ELSE a.min_price
    END
FROM villa_stankovic.apartments a
CROSS JOIN (
    SELECT 1 AS month_number UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
    UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8
    UNION ALL SELECT 9 UNION ALL SELECT 10 UNION ALL SELECT 11 UNION ALL SELECT 12
) months;
