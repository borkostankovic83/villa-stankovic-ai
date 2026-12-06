<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';

admin_require_auth();
header('Location: availability.php', true, 303);
exit;
