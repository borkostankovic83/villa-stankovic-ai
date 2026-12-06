<?php

require_once __DIR__ . '/database.php';

$result = database_connection()->query(
    'SELECT id, sort_order, title_en, description_en, title_cnr, description_cnr, image
    FROM facilities
    ORDER BY sort_order, id'
);
$facilities = [];

while ($facility = $result->fetch_assoc()) {
    $facility['number'] = str_pad((string) $facility['sort_order'], 2, '0', STR_PAD_LEFT);
    $facilities[] = $facility;
}

return $facilities;
