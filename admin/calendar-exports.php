<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';
require_once __DIR__ . '/../includes/calendar-export.php';

admin_require_auth();
header('Cache-Control: no-store');
header('Referrer-Policy: no-referrer');

$rooms = [];
$error = '';
$isLocal = request_is_localhost();
$baseUrl = '';
try {
    $baseUrl = calendar_export_base_url($isLocal, $_SERVER['SERVER_PORT'] ?? null, $_SERVER['SCRIPT_NAME'] ?? null);
    $connection = database_connection();
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $roomId = filter_var($_POST['apartment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null) || !is_int($roomId)) {
            $error = 'Your session expired or the room is invalid. Reload the page and try again.';
        } else {
            $token = bin2hex(random_bytes(32));
            $insert = $connection->prepare(
                'INSERT INTO calendar_exports (apartment_id, token)
                 SELECT id, ? FROM apartments WHERE id = ?
                 ON DUPLICATE KEY UPDATE apartment_id = apartment_id'
            );
            $insert->bind_param('si', $token, $roomId);
            $insert->execute();
            $check = $connection->prepare('SELECT apartment_id FROM calendar_exports WHERE apartment_id = ?');
            $check->bind_param('i', $roomId);
            $check->execute();
            if ($check->get_result()->num_rows !== 1) {
                throw new RuntimeException('Calendar export room was not found.');
            }
            header('Location: calendar-exports.php?generated=1', true, 303);
            exit;
        }
    }
    $rooms = $connection->query(
        'SELECT a.id, a.room_name, c.token FROM apartments a
         LEFT JOIN calendar_exports c ON c.apartment_id = a.id ORDER BY a.id'
    )->fetch_all(MYSQLI_ASSOC);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Calendar export management failed: ' . $exception->getMessage());
    $error = 'Calendar links could not be loaded or generated. Check the database and apply migration 018.';
}

require __DIR__ . '/layout.php';
admin_render_header('Calendar exports', 'bookings');
?>
<div class="container admin-content">
    <div class="admin-page-heading"><div>
        <p class="eyebrow">Calendar sharing</p>
        <h1>Room calendar links</h1>
        <p class="admin-page-heading__description">Share each room's link with Booking.com and Airbnb to block private bookings and closed dates. Platform bookings are not exported.</p>
    </div></div>
    <?php if ($error !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($error) ?></div><?php endif; ?>
    <?php if (isset($_GET['generated'])): ?><div class="admin-alert" role="status">Calendar link created for this site's database.</div><?php endif; ?>
    <?php if ($isLocal): ?>
        <p>These links are for testing on this computer only. Airbnb and Booking.com cannot access them. After deployment, generate links in the live admin; local links are not automatically copied to the live database.</p>
    <?php else: ?>
        <p>Keep these links private: anyone with a link can see that room's reserved dates.</p>
    <?php endif; ?>
    <div class="admin-calendar-export-list">
        <?php foreach ($rooms as $room): ?>
            <section class="admin-calendar-export">
                <h2><?= e((string) $room['room_name']) ?></h2>
                <?php if (is_string($room['token']) && $room['token'] !== ''): ?>
                    <?php $calendarUrl = $baseUrl . '/calendar.php?token=' . $room['token']; ?>
                    <label class="admin-facility-field">
                        <span>Calendar link</span>
                        <input type="text" readonly value="<?= e($calendarUrl) ?>" onclick="this.select()">
                    </label>
                    <a class="admin-booking-action" href="<?= e($calendarUrl) ?>" target="_blank" rel="noopener noreferrer">Open calendar</a>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                        <input type="hidden" name="apartment_id" value="<?= e((string) $room['id']) ?>">
                        <button class="button button--small" type="submit">Create link</button>
                    </form>
                <?php endif; ?>
            </section>
        <?php endforeach; ?>
    </div>
</div>
<?php admin_render_footer(); ?>
