CREATE TABLE villa_stankovic.apartments LIKE u500084561_kontakti.apartmani;

ALTER TABLE villa_stankovic.apartments
    CHANGE COLUMN spava capacity INT(10) NOT NULL,
    CHANGE COLUMN vreme_promene updated_at DATE NOT NULL DEFAULT CURRENT_TIMESTAMP;

INSERT INTO villa_stankovic.apartments (
    id,
    room_name,
    capacity,
    min_price,
    may,
    jun,
    jul,
    aug,
    sep,
    updated_at
)
SELECT
    id,
    room_name,
    spava,
    min_price,
    may,
    jun,
    jul,
    aug,
    sep,
    vreme_promene
FROM u500084561_kontakti.apartmani;

CREATE TABLE villa_stankovic.bookings LIKE u500084561_kontakti.booking;

ALTER TABLE villa_stankovic.bookings
    CHANGE COLUMN apartmani_id apartment_id INT(11) NOT NULL,
    CHANGE COLUMN reservation_date created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CHANGE COLUMN last_updated updated_at TIMESTAMP NULL DEFAULT NULL ON UPDATE CURRENT_TIMESTAMP;

ALTER TABLE villa_stankovic.bookings
    DROP INDEX apartmani_id,
    ADD INDEX idx_bookings_apartment_dates (apartment_id, start_date, end_date);

ALTER TABLE villa_stankovic.bookings
    ADD CONSTRAINT fk_bookings_apartment
    FOREIGN KEY (apartment_id) REFERENCES villa_stankovic.apartments (id);

INSERT INTO villa_stankovic.bookings (
    id,
    apartment_id,
    note,
    start_date,
    end_date,
    created_at,
    guest_name,
    guest_email,
    guest_phone,
    booking_source,
    total_price,
    advance_paid,
    external_uid,
    is_blocked,
    is_active,
    updated_at,
    payment_status,
    manual_override
)
SELECT
    id,
    apartmani_id,
    note,
    start_date,
    end_date,
    reservation_date,
    guest_name,
    guest_email,
    guest_phone,
    booking_source,
    total_price,
    advance_paid,
    external_uid,
    is_blocked,
    is_active,
    last_updated,
    payment_status,
    manual_override
FROM u500084561_kontakti.booking;
