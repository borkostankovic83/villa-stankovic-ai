<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function facility_create_response(int $statusCode, array $response): void
{
    http_response_code($statusCode);
    echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    facility_create_response(405, ['success' => false, 'message' => 'Use POST to add a facility.']);
}
if (!admin_is_authenticated()) {
    facility_create_response(401, ['success' => false, 'message' => 'Your admin session has expired. Sign in again.']);
}
if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    facility_create_response(403, ['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

$fields = [];
foreach (['title_en', 'description_en', 'title_cnr', 'description_cnr'] as $field) {
    $value = $_POST[$field] ?? null;
    if (!is_string($value)) {
        facility_create_response(400, ['success' => false, 'message' => 'Enter all facility titles and descriptions.']);
    }
    $fields[$field] = trim($value);
}
if (
    $fields['title_en'] === ''
    || $fields['description_en'] === ''
    || $fields['title_cnr'] === ''
    || $fields['description_cnr'] === ''
    || strlen($fields['title_en']) > 1020
    || strlen($fields['title_cnr']) > 1020
    || strlen($fields['description_en']) > 12000
    || strlen($fields['description_cnr']) > 12000
) {
    facility_create_response(400, ['success' => false, 'message' => 'Enter both titles (up to 255 characters) and descriptions (up to 3,000 characters).']);
}

if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
    facility_create_response(400, ['success' => false, 'message' => 'Choose a photo for the new facility.']);
}
$upload = $_FILES['photo'];
if (
    ($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK
    || !is_string($upload['tmp_name'] ?? null)
    || !is_uploaded_file($upload['tmp_name'])
) {
    facility_create_response(400, ['success' => false, 'message' => 'The photo upload did not complete. Please try again.']);
}
if (!is_int($upload['size'] ?? null) || $upload['size'] < 1 || $upload['size'] > 2 * 1024 * 1024) {
    facility_create_response(413, ['success' => false, 'message' => 'The processed photo must be smaller than 2 MB.']);
}

$imageInfo = getimagesize($upload['tmp_name']);
if (
    !is_array($imageInfo)
    || ($imageInfo[0] ?? 0) !== 620
    || ($imageInfo[1] ?? 0) !== 400
    || ($imageInfo[2] ?? 0) !== IMAGETYPE_JPEG
    || ($imageInfo['mime'] ?? '') !== 'image/jpeg'
) {
    facility_create_response(415, ['success' => false, 'message' => 'The photo is not a valid 620 × 400 JPEG. Choose the image again.']);
}

$facilityId = bin2hex(random_bytes(16));
$imageFilename = 'facility-' . $facilityId . '.jpg';
$destination = __DIR__ . '/../assets/images/facilities/' . $imageFilename;
$temporaryDestination = $destination . '.' . bin2hex(random_bytes(12)) . '.tmp';
if (!move_uploaded_file($upload['tmp_name'], $temporaryDestination)) {
    facility_create_response(500, ['success' => false, 'message' => 'The server could not save the photo. Check the facilities image folder permissions.']);
}
if (!rename($temporaryDestination, $destination)) {
    unlink($temporaryDestination);
    facility_create_response(500, ['success' => false, 'message' => 'The server could not store the photo. Check the facilities image folder permissions.']);
}

try {
    $db = database_connection();
    $sortOrder = (int) $db->query('SELECT COALESCE(MAX(sort_order), 0) + 1 FROM facilities')->fetch_row()[0];
    $statement = $db->prepare(
        'INSERT INTO facilities (id, sort_order, title_en, description_en, title_cnr, description_cnr, image)
        VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $statement->bind_param(
        'sisssss',
        $facilityId,
        $sortOrder,
        $fields['title_en'],
        $fields['description_en'],
        $fields['title_cnr'],
        $fields['description_cnr'],
        $imageFilename
    );
    $statement->execute();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    unlink($destination);
    error_log('Facility creation failed: ' . $exception->getMessage());
    facility_create_response(500, ['success' => false, 'message' => 'The facility could not be created. Check the database connection and try again.']);
}

facility_create_response(201, [
    'success' => true,
    'message' => 'Facility added.',
    'facility_id' => $facilityId,
]);
