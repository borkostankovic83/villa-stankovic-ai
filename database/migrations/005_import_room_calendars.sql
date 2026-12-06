CREATE TABLE villa_stankovic.room_calendars (
    id INT(11) NOT NULL AUTO_INCREMENT,
    apartment_id INT(11) NULL,
    legacy_apartment_id INT(11) NOT NULL,
    source VARCHAR(50) NOT NULL,
    ical_url TEXT NOT NULL,
    active TINYINT(1) NULL,
    last_import TIMESTAMP NULL DEFAULT NULL,
    PRIMARY KEY (id),
    KEY idx_room_calendars_apartment_source (apartment_id, source),
    CONSTRAINT fk_room_calendars_apartment
        FOREIGN KEY (apartment_id) REFERENCES villa_stankovic.apartments (id)
        ON DELETE SET NULL
        ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.room_calendars (
    id,
    apartment_id,
    legacy_apartment_id,
    source,
    ical_url,
    active,
    last_import
)
SELECT
    id,
    CASE apartment_id
        WHEN 1 THEN 1
        WHEN 2 THEN 2
        WHEN 3 THEN 3
        WHEN 4 THEN 10
        WHEN 5 THEN NULL
        WHEN 6 THEN 8
        WHEN 7 THEN 7
        WHEN 8 THEN 4
        WHEN 9 THEN 5
        WHEN 10 THEN 6
        WHEN 11 THEN 9
    END,
    apartment_id,
    source,
    ical_url,
    active,
    last_import
FROM u500084561_kontakti.room_calendars;
