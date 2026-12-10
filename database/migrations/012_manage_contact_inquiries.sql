ALTER TABLE villa_stankovic.contact_inquiries
    MODIFY name VARCHAR(120) NOT NULL,
    MODIFY email VARCHAR(254) NOT NULL,
    MODIFY phone VARCHAR(40) NOT NULL,
    ADD COLUMN reply_status ENUM('open', 'replied') NOT NULL DEFAULT 'open',
    ADD COLUMN notification_status ENUM('unknown', 'pending', 'sent', 'failed') NOT NULL DEFAULT 'unknown',
    ADD KEY idx_contact_inquiries_reply_status (reply_status, submitted_at);
