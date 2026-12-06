CREATE TABLE villa_stankovic.contact_inquiries (
    id INT(11) NOT NULL AUTO_INCREMENT,
    name VARCHAR(30) NOT NULL,
    email VARCHAR(50) NOT NULL,
    phone VARCHAR(20) NOT NULL,
    message TEXT NOT NULL,
    submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    legacy_option TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    KEY idx_contact_inquiries_submitted_at (submitted_at),
    KEY idx_contact_inquiries_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.contact_inquiries (
    id,
    name,
    email,
    phone,
    message,
    submitted_at,
    legacy_option
)
SELECT
    id,
    ime,
    email,
    mobilni,
    pitanja,
    vreme,
    `option`
FROM u500084561_kontakti.musterije;
