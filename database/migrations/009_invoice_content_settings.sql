CREATE TABLE villa_stankovic.invoice_settings (
    id TINYINT UNSIGNED NOT NULL,
    reservation_description VARCHAR(1000) NOT NULL DEFAULT '',
    payment_details TEXT NULL,
    payment_due_text VARCHAR(500) NOT NULL DEFAULT '',
    reservation_terms TEXT NULL,
    cancellation_policy TEXT NULL,
    cancellation_note TEXT NULL,
    contact_info TEXT NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.invoice_settings (
    id,
    reservation_description,
    payment_due_text,
    reservation_terms,
    cancellation_policy,
    cancellation_note,
    contact_info
) VALUES (
    1,
    'This invoice is for reservation for ({people_count} beds) in period from {start_date} to {end_date}.',
    'Payment is due within 7 days.',
    'Reservation: 50% deposit required. Remaining 50% paid at check-in. By paying, the guest agrees to these terms.',
    CONCAT(
        '60+ days: Refund less €30 fee or full credit.',
        CHAR(10),
        '30–60 days: No refund; 100% credit valid for 12 months.',
        CHAR(10),
        'Less than 30 days: No refund or credit.'
    ),
    'If dates are rebooked, a refund or credit may be issued at our discretion. Credit requires a new reservation and is subject to availability.',
    'For questions about this invoice, contact Momirka Stankovic | +382 67 557 770 | momirkas@gmail.com.'
);

ALTER TABLE villa_stankovic.invoices
    ADD COLUMN include_payment_info TINYINT(1) NOT NULL DEFAULT 1 AFTER advance_payment,
    ADD COLUMN reservation_description TEXT NULL AFTER include_payment_info,
    ADD COLUMN payment_due_text VARCHAR(500) NULL AFTER reservation_description,
    ADD COLUMN reservation_terms TEXT NULL AFTER payment_due_text,
    ADD COLUMN cancellation_policy TEXT NULL AFTER reservation_terms,
    ADD COLUMN cancellation_note TEXT NULL AFTER cancellation_policy,
    ADD COLUMN contact_info TEXT NULL AFTER cancellation_note;
