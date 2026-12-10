CREATE TABLE villa_stankovic.room_public_content (
    apartment_id INT(11) NOT NULL,
    description_en TEXT NOT NULL,
    description_cnr TEXT NOT NULL,
    amenities_en TEXT NOT NULL,
    amenities_cnr TEXT NOT NULL,
    PRIMARY KEY (apartment_id),
    CONSTRAINT fk_room_content_apartment FOREIGN KEY (apartment_id) REFERENCES apartments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE villa_stankovic.room_photos (
    id INT NOT NULL AUTO_INCREMENT,
    apartment_id INT(11) NOT NULL,
    image_path VARCHAR(255) NOT NULL,
    sort_order INT NOT NULL,
    is_main TINYINT(1) NOT NULL DEFAULT 0,
    upload_token CHAR(32) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_photos_upload_token (upload_token),
    KEY idx_room_photos_apartment (apartment_id, sort_order, id),
    CONSTRAINT fk_room_photos_apartment FOREIGN KEY (apartment_id) REFERENCES apartments (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.room_public_content (apartment_id, description_en, description_cnr, amenities_en, amenities_cnr)
SELECT id, '', '', '', '' FROM villa_stankovic.apartments WHERE id BETWEEN 1 AND 10;

INSERT INTO villa_stankovic.room_photos (apartment_id, image_path, sort_order, is_main) VALUES
(1, 'stays/gallery/apartment-with-terrace-01.jpg', 1, 1),
(1, 'stays/gallery/apartment-with-terrace-02.jpg', 2, 0),
(1, 'stays/gallery/apartment-with-terrace-03.jpg', 3, 0),
(1, 'stays/gallery/apartment-with-terrace-04.jpg', 4, 0),
(2, 'stays/gallery/apartment-with-garden-01.jpg', 1, 1),
(2, 'stays/gallery/apartment-with-garden-02.jpg', 2, 0),
(2, 'stays/gallery/apartment-with-garden-03.jpg', 3, 0),
(2, 'stays/gallery/apartment-with-garden-04.jpg', 4, 0),
(3, 'stays/gallery/studio-apartment-01.jpg', 1, 1),
(3, 'stays/gallery/studio-apartment-02.jpg', 2, 0),
(3, 'stays/gallery/studio-apartment-03.jpg', 3, 0),
(3, 'stays/gallery/studio-apartment-04.jpg', 4, 0),
(4, 'stays/gallery/room-4-01.png', 1, 1),
(4, 'stays/gallery/room-4-02.png', 2, 0),
(4, 'stays/gallery/room-4-03.png', 3, 0),
(4, 'stays/gallery/room-4-04.png', 4, 0),
(5, 'stays/gallery/room-5-01.png', 1, 1),
(5, 'stays/gallery/room-5-02.png', 2, 0),
(5, 'stays/gallery/room-5-03.png', 3, 0),
(5, 'stays/gallery/room-5-04.png', 4, 0),
(6, 'stays/gallery/room-6-01.png', 1, 1),
(6, 'stays/gallery/room-6-02.png', 2, 0),
(6, 'stays/gallery/room-6-03.png', 3, 0),
(6, 'stays/gallery/room-6-04.png', 4, 0),
(7, 'stays/gallery/sunrise-apartment-01.png', 1, 1),
(7, 'stays/gallery/sunrise-apartment-02.png', 2, 0),
(7, 'stays/gallery/sunrise-apartment-03.png', 3, 0),
(7, 'stays/gallery/sunrise-apartment-04.png', 4, 0),
(8, 'stays/gallery/penthouse-apartment-01.png', 1, 1),
(8, 'stays/gallery/penthouse-apartment-02.png', 2, 0),
(8, 'stays/gallery/penthouse-apartment-03.png', 3, 0),
(8, 'stays/gallery/penthouse-apartment-04.png', 4, 0),
(9, 'stays/gallery/room-9-01.png', 1, 1),
(9, 'stays/gallery/room-9-02.png', 2, 0),
(9, 'stays/gallery/room-9-03.png', 3, 0),
(9, 'stays/gallery/room-9-04.png', 4, 0),
(10, 'stays/gallery/luxury-3-bedroom-condo-01.jpg', 1, 1),
(10, 'stays/gallery/luxury-3-bedroom-condo-02.jpg', 2, 0),
(10, 'stays/gallery/luxury-3-bedroom-condo-03.jpg', 3, 0),
(10, 'stays/gallery/luxury-3-bedroom-condo-04.jpg', 4, 0);
