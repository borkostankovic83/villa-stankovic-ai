CREATE TABLE villa_stankovic.guest_credits (
    id INT NOT NULL AUTO_INCREMENT,
    request_token CHAR(32) NOT NULL,
    guest_name VARCHAR(120) NOT NULL,
    guest_email VARCHAR(254) NOT NULL DEFAULT '',
    original_booking_id INT NULL,
    amount DECIMAL(10,2) NOT NULL,
    issued_on DATE NOT NULL,
    expires_on DATE NOT NULL,
    note TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_credits_request_token (request_token),
    KEY idx_guest_credits_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE villa_stankovic.guest_credit_uses (
    id INT NOT NULL AUTO_INCREMENT,
    credit_id INT NOT NULL,
    request_token CHAR(32) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    booking_id INT NULL,
    note TEXT NOT NULL,
    used_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guest_credit_uses_request_token (request_token),
    KEY idx_guest_credit_uses_credit (credit_id),
    CONSTRAINT fk_guest_credit_uses_credit FOREIGN KEY (credit_id) REFERENCES guest_credits (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
