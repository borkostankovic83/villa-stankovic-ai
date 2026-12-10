ALTER TABLE villa_stankovic.guest_credits
    ADD COLUMN legacy_reference VARCHAR(50) NULL,
    ADD COLUMN guest_phone VARCHAR(50) NOT NULL DEFAULT '',
    ADD UNIQUE KEY uq_guest_credits_legacy_reference (legacy_reference);
