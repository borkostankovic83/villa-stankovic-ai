<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';

admin_start_session();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit('Invalid sign-out request.');
}
if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
    http_response_code(403);
    exit('Your sign-out request expired. Please return to the admin page and try again.');
}

$_SESSION = [];
session_destroy();
header('Location: login.php', true, 303);
exit;
