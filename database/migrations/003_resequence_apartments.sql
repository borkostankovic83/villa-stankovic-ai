ALTER TABLE villa_stankovic.bookings
    ADD COLUMN apartment_name_snapshot VARCHAR(255) NULL AFTER apartment_id;

UPDATE villa_stankovic.bookings b
JOIN villa_stankovic.apartments a ON a.id = b.apartment_id
SET b.apartment_name_snapshot = a.room_name;

ALTER TABLE villa_stankovic.bookings
    DROP FOREIGN KEY fk_bookings_apartment,
    MODIFY COLUMN apartment_id INT(11) NULL;

ALTER TABLE villa_stankovic.bookings
    ADD CONSTRAINT fk_bookings_apartment
    FOREIGN KEY (apartment_id) REFERENCES villa_stankovic.apartments (id)
    ON DELETE SET NULL
    ON UPDATE CASCADE;

UPDATE villa_stankovic.apartments
SET id = id + 1000;

DELETE FROM villa_stankovic.apartments
WHERE id = 1005 AND room_name = 'ONE BEDROOM CONDO';

UPDATE villa_stankovic.apartments
SET id = CASE id
    WHEN 1001 THEN 1
    WHEN 1002 THEN 2
    WHEN 1003 THEN 3
    WHEN 1004 THEN 10
    WHEN 1006 THEN 8
    WHEN 1007 THEN 7
    WHEN 1008 THEN 4
    WHEN 1009 THEN 5
    WHEN 1010 THEN 6
    WHEN 1011 THEN 9
END
WHERE id IN (1001, 1002, 1003, 1004, 1006, 1007, 1008, 1009, 1010, 1011);

ALTER TABLE villa_stankovic.bookings
    MODIFY COLUMN apartment_name_snapshot VARCHAR(255) NOT NULL;
