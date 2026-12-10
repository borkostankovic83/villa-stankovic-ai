<?php

$stays = [
    [
        'apartment_id' => 1,
        'slug' => 'apartment-with-terrace',
        'name' => 'Apartment with Terrace',
        'category' => 'Apartment',
        'image' => 'stays/gallery/apartment-with-terrace-01.jpg',
        'gallery' => [
            'stays/gallery/apartment-with-terrace-01.jpg',
            'stays/gallery/apartment-with-terrace-02.jpg',
            'stays/gallery/apartment-with-terrace-03.jpg',
            'stays/gallery/apartment-with-terrace-04.jpg',
        ],
    ],
    [
        'apartment_id' => 2,
        'slug' => 'apartment-with-garden',
        'name' => 'Apartment with Garden',
        'category' => 'Apartment',
        'image' => 'stays/gallery/apartment-with-garden-01.jpg',
        'gallery' => [
            'stays/gallery/apartment-with-garden-01.jpg',
            'stays/gallery/apartment-with-garden-02.jpg',
            'stays/gallery/apartment-with-garden-03.jpg',
            'stays/gallery/apartment-with-garden-04.jpg',
        ],
    ],
    [
        'apartment_id' => 3,
        'slug' => 'studio-apartment',
        'name' => 'Studio Apartment',
        'category' => 'Studio',
        'image' => 'stays/gallery/studio-apartment-01.jpg',
        'gallery' => [
            'stays/gallery/studio-apartment-01.jpg',
            'stays/gallery/studio-apartment-02.jpg',
            'stays/gallery/studio-apartment-03.jpg',
            'stays/gallery/studio-apartment-04.jpg',
        ],
    ],
    [
        'apartment_id' => 4,
        'slug' => 'room-4',
        'name' => 'Room #4',
        'category' => 'Room',
        'image' => 'stays/gallery/room-4-01.png',
        'gallery' => [
            'stays/gallery/room-4-01.png',
            'stays/gallery/room-4-02.png',
            'stays/gallery/room-4-03.png',
            'stays/gallery/room-4-04.png',
        ],
    ],
    [
        'apartment_id' => 5,
        'slug' => 'room-5',
        'name' => 'Room #5',
        'category' => 'Room',
        'image' => 'stays/gallery/room-5-01.png',
        'gallery' => [
            'stays/gallery/room-5-01.png',
            'stays/gallery/room-5-02.png',
            'stays/gallery/room-5-03.png',
            'stays/gallery/room-5-04.png',
        ],
    ],
    [
        'apartment_id' => 6,
        'slug' => 'room-6',
        'name' => 'Room #6',
        'category' => 'Room',
        'image' => 'stays/gallery/room-6-01.png',
        'gallery' => [
            'stays/gallery/room-6-01.png',
            'stays/gallery/room-6-02.png',
            'stays/gallery/room-6-03.png',
            'stays/gallery/room-6-04.png',
        ],
    ],
    [
        'apartment_id' => 7,
        'slug' => 'sunrise-apartment',
        'name' => 'Sunrise Apartment',
        'category' => 'Apartment',
        'image' => 'stays/gallery/sunrise-apartment-01.png',
        'gallery' => [
            'stays/gallery/sunrise-apartment-01.png',
            'stays/gallery/sunrise-apartment-02.png',
            'stays/gallery/sunrise-apartment-03.png',
            'stays/gallery/sunrise-apartment-04.png',
        ],
    ],
    [
        'apartment_id' => 8,
        'slug' => 'penthouse-apartment',
        'name' => 'Penthouse Apartment',
        'category' => 'Apartment',
        'image' => 'stays/gallery/penthouse-apartment-01.png',
        'gallery' => [
            'stays/gallery/penthouse-apartment-01.png',
            'stays/gallery/penthouse-apartment-02.png',
            'stays/gallery/penthouse-apartment-03.png',
            'stays/gallery/penthouse-apartment-04.png',
        ],
    ],
    [
        'apartment_id' => 9,
        'slug' => 'room-9',
        'name' => 'Room #9',
        'category' => 'Room',
        'image' => 'stays/gallery/room-9-01.png',
        'gallery' => [
            'stays/gallery/room-9-01.png',
            'stays/gallery/room-9-02.png',
            'stays/gallery/room-9-03.png',
            'stays/gallery/room-9-04.png',
        ],
    ],
    [
        'apartment_id' => 10,
        'slug' => 'luxury-3-bedroom-condo',
        'name' => 'Luxury 3 Bedroom Condo',
        'category' => 'Condo',
        'image' => 'stays/gallery/luxury-3-bedroom-condo-01.jpg',
        'gallery' => [
            'stays/gallery/luxury-3-bedroom-condo-01.jpg',
            'stays/gallery/luxury-3-bedroom-condo-02.jpg',
            'stays/gallery/luxury-3-bedroom-condo-03.jpg',
            'stays/gallery/luxury-3-bedroom-condo-04.jpg',
        ],
    ],
];

require_once __DIR__ . '/database.php';
$connection = database_connection();
$contentRows = $connection->query(
    'SELECT c.*, a.capacity FROM room_public_content c JOIN apartments a ON a.id = c.apartment_id'
)->fetch_all(MYSQLI_ASSOC);
$contentByRoom = [];
foreach ($contentRows as $row) {
    $contentByRoom[(int) $row['apartment_id']] = $row;
}
$photoRows = $connection->query(
    'SELECT apartment_id, image_path, is_main FROM room_photos ORDER BY apartment_id, sort_order, id'
)->fetch_all(MYSQLI_ASSOC);
$photosByRoom = [];
foreach ($photoRows as $row) {
    $photosByRoom[(int) $row['apartment_id']][] = $row;
}

foreach ($stays as &$stay) {
    $id = $stay['apartment_id'];
    $content = $contentByRoom[$id] ?? null;
    $photos = $photosByRoom[$id] ?? [];
    $mainPhotos = array_values(array_filter($photos, static fn (array $photo): bool => (int) $photo['is_main'] === 1));
    if ($content === null || $photos === [] || count($mainPhotos) !== 1) {
        throw new RuntimeException('Room content is incomplete for apartment ' . $id . '.');
    }
    $stay['image'] = (string) $mainPhotos[0]['image_path'];
    $stay['gallery'] = array_column($photos, 'image_path');
    $stay['capacity'] = (int) $content['capacity'];
    foreach (['description_en', 'description_cnr', 'amenities_en', 'amenities_cnr'] as $field) {
        $stay[$field] = (string) $content[$field];
    }
}
unset($stay);

return $stays;
