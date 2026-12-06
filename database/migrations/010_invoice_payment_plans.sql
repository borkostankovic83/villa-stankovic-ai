ALTER TABLE villa_stankovic.invoice_settings
    ADD COLUMN full_payment_terms TEXT NULL AFTER reservation_terms;

UPDATE villa_stankovic.invoice_settings
SET full_payment_terms = 'Full payment is required to confirm the reservation.'
WHERE id = 1 AND full_payment_terms IS NULL;

ALTER TABLE villa_stankovic.invoices
    ADD COLUMN payment_percent DECIMAL(5, 2) NULL AFTER include_payment_info,
    ADD COLUMN amount_due_now DECIMAL(10, 2) NULL AFTER payment_percent,
    ADD COLUMN balance_at_checkin DECIMAL(10, 2) NULL AFTER amount_due_now;
