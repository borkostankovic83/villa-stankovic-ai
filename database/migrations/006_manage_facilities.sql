CREATE TABLE villa_stankovic.facilities (
    id VARCHAR(64) NOT NULL,
    sort_order INT NOT NULL,
    title_en VARCHAR(255) NOT NULL,
    description_en TEXT NOT NULL,
    title_cnr VARCHAR(255) NOT NULL,
    description_cnr TEXT NOT NULL,
    image VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_facilities_sort_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO villa_stankovic.facilities (
    id,
    sort_order,
    title_en,
    description_en,
    title_cnr,
    description_cnr,
    image
) VALUES
    ('summer-kitchen', 1, 'Summer kitchen', 'A practical outdoor kitchen for slow meals and warm evenings.', 'Ljetnja kuhinja', 'Praktična ljetnja kuhinja za lagane obroke i tople večeri.', 'summer-kitchen.jpg'),
    ('outdoor-seating', 2, 'Outdoor seating', 'Take a seat, unwind and enjoy the fresh air.', 'Kutak za odmor na otvorenom', 'Sjedite, opustite se i uživajte na svježem vazduhu.', 'outdoor-seating.jpg'),
    ('parking', 3, 'Parking', 'Guest parking is available at the villa.', 'Parking', 'Gostima je na raspolaganju parking u vili.', 'parking.jpg'),
    ('nearby-beach', 4, 'Close to the beach', 'Enjoy the Adriatic coast and the beaches around Tivat.', 'Blizu plaže', 'Uživajte na jadranskoj obali i plažama oko Tivta.', 'nearby-beach.jpg'),
    ('villa-garden', 5, 'Villa garden', 'A green garden offers a calm place to pause between outings.', 'Bašta vile', 'Zelena bašta pruža mirno mjesto za predah između izleta.', 'villa-garden.jpg'),
    ('wifi-and-cable-tv', 6, 'Wi-Fi and cable TV', 'Wi-Fi and cable television are available in the apartments.', 'Wi-Fi i kablovska televizija', 'U apartmanima su dostupni Wi-Fi i kablovska televizija.', 'wifi-and-cable-tv.jpg'),
    ('porto-montenegro', 7, 'Porto Montenegro', 'The marina and its waterfront shops and cafes are within walking distance.', 'Porto Montenegro', 'Marina, prodavnice i kafići uz obalu nalaze se na pješačkoj udaljenosti.', 'porto-montenegro.jpg'),
    ('laundry', 8, 'Laundry', 'Laundry facilities are available for guests.', 'Vešeraj', 'Gostima su na raspolaganju sadržaji za pranje veša.', 'laundry.jpg');
