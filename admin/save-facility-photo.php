<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function admin_json_response(int $statusCode, array $response): void
{
    http_response_code($statusCode);
    echo json_encode($response, JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    admin_json_response(405, ['success' => false, 'message' => 'Use POST to upload a photo.']);
}
if (!admin_is_authenticated()) {
    admin_json_response(401, ['success' => false, 'message' => 'Your admin session has expired. Sign in again.']);
}
if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    admin_json_response(403, ['success' => false, 'message' => 'Your session expired. Refresh the page and try again.']);
}

try {
    $facilities = require __DIR__ . '/../includes/facilities.php';
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Facility photo lookup failed: ' . $exception->getMessage());
    admin_json_response(500, ['success' => false, 'message' => 'Facility storage is not available. Check the database connection and try again.']);
}
$facilityId = $_POST['facility_id'] ?? '';
$facility = null;
foreach ($facilities as $candidate) {
    if (is_string($facilityId) && hash_equals($candidate['id'], $facilityId)) {
        $facility = $candidate;
        break;
    }
}
if ($facility === null) {
    admin_json_response(400, ['success' => false, 'message' => 'Choose a valid facility photo slot.']);
}
if (basename($facility['image']) !== $facility['image']) {
    admin_json_response(400, ['success' => false, 'message' => 'This facility photo path is invalid.']);
}
if (!isset($_FILES['photo']) || !is_array($_FILES['photo'])) {
    admin_json_response(400, ['success' => false, 'message' => 'Choose a photo to upload.']);
}

$upload = $_FILES['photo'];
if ($upload['error'] !== UPLOAD_ERR_OK || !is_string($upload['tmp_name']) || !is_uploaded_file($upload['tmp_name'])) {
    admin_json_response(400, ['success' => false, 'message' => 'The photo upload did not complete. Please try again.']);
}
if (!is_int($upload['size']) || $upload['size'] < 1 || $upload['size'] > 2 * 1024 * 1024) {
    admin_json_response(413, ['success' => false, 'message' => 'The resized photo must be smaller than 2 MB.']);
}

$imageInfo = getimagesize($upload['tmp_name']);
if (
    !is_array($imageInfo)
    || ($imageInfo[0] ?? 0) !== 620
    || ($imageInfo[1] ?? 0) !== 400
    || ($imageInfo[2] ?? 0) !== IMAGETYPE_JPEG
    || ($imageInfo['mime'] ?? '') !== 'image/jpeg'
) {
    admin_json_response(415, ['success' => false, 'message' => 'The processed photo is not a valid 620 × 400 JPEG. Please choose the image again.']);
}

$destination = __DIR__ . '/../assets/images/facilities/' . $facility['image'];
$temporaryDestination = $destination . '.' . bin2hex(random_bytes(12)) . '.tmp';
if (!move_uploaded_file($upload['tmp_name'], $temporaryDestination)) {
    admin_json_response(500, ['success' => false, 'message' => 'The server could not save this photo. Check the facilities image folder permissions.']);
}
if (!rename($temporaryDestination, $destination)) {
    unlink($temporaryDestination);
    admin_json_response(500, ['success' => false, 'message' => 'The server could not replace this photo. Check the facilities image folder permissions.']);
}

admin_json_response(200, [
    'success' => true,
    'message' => 'Photo updated.',
    'image_url' => '../assets/images/facilities/' . rawurlencode($facility['image']) . '?v=' . time(),
]);
