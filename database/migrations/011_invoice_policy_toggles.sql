ALTER TABLE villa_stankovic.invoices
    ADD COLUMN include_reservation_terms TINYINT(1) NOT NULL DEFAULT 1 AFTER include_payment_info,
    ADD COLUMN include_cancellation_policy TINYINT(1) NOT NULL DEFAULT 1 AFTER include_reservation_terms;
