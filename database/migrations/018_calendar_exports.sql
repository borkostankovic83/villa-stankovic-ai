CREATE TABLE calendar_exports (
    apartment_id INT(11) NOT NULL,
    token CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (apartment_id),
    UNIQUE KEY uniq_calendar_export_token (token),
    CONSTRAINT fk_calendar_export_apartment
        FOREIGN KEY (apartment_id) REFERENCES apartments (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
