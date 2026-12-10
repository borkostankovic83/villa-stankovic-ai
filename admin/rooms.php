<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-rooms.php';

admin_require_auth();

$roomId = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$roomId = is_int($roomId) ? $roomId : null;
$room = null;
$rooms = [];
$photos = [];
$errorMessage = '';
$loadError = '';
$values = ['capacity' => '', 'description_en' => '', 'description_cnr' => '', 'amenities_en' => '', 'amenities_cnr' => ''];

try {
    $connection = database_connection();
    $rooms = require __DIR__ . '/../includes/stays.php';
    foreach ($rooms as $candidate) {
        if ($candidate['apartment_id'] === $roomId) {
            $room = $candidate;
            break;
        }
    }
    if ($room !== null) {
        foreach ($values as $field => $default) {
            $values[$field] = (string) $room[$field];
        }
    }

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
            throw new InvalidArgumentException('Your session expired. Reload the page and try again.');
        }
        if ($room === null || $roomId === null) {
            throw new InvalidArgumentException('Choose a valid room.');
        }
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if ($action === 'save') {
            foreach ($values as $field => $default) {
                if (!is_string($_POST[$field] ?? null)) {
                    throw new InvalidArgumentException('Please check the room details and try again.');
                }
                $values[$field] = trim($_POST[$field]);
            }
            admin_room_save($connection, $roomId, $values);
            $result = 'saved';
        } elseif ($action === 'upload') {
            if (!is_array($_FILES['photo'] ?? null) || !is_string($_POST['upload_token'] ?? null)) {
                throw new InvalidArgumentException('Choose a photo and try again.');
            }
            admin_room_upload($connection, $roomId, $_FILES['photo'], $_POST['upload_token']);
            $result = 'uploaded';
        } elseif (in_array($action, ['main', 'remove', 'confirm_remove'], true)) {
            $photoId = filter_var($_POST['photo_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($photoId)) {
                throw new InvalidArgumentException('Choose a valid photo.');
            }
            if ($action === 'confirm_remove') {
                require __DIR__ . '/layout.php';
                admin_render_header('Remove room photo', 'rooms');
                ?>
                <div class="container admin-content"><div class="admin-inquiry-confirm">
                    <h1>Remove this photo?</h1>
                    <p>The photo will no longer appear in this room's gallery. The image file is kept on the server.</p>
                    <div class="admin-inquiry__actions">
                        <a class="admin-booking-action" href="rooms.php?id=<?= e((string) $roomId) ?>">Cancel</a>
                        <form method="post" action="rooms.php?id=<?= e((string) $roomId) ?>">
                            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                            <input type="hidden" name="photo_id" value="<?= e((string) $photoId) ?>">
                            <input type="hidden" name="action" value="remove">
                            <button class="admin-booking-action admin-booking-action--delete" type="submit">Remove</button>
                        </form>
                    </div>
                </div></div>
                <?php
                admin_render_footer();
                exit;
            }
            admin_room_photo_action($connection, $roomId, $photoId, $action);
            $result = $action === 'main' ? 'main' : 'removed';
        } else {
            throw new InvalidArgumentException('Unknown room action.');
        }
        header('Location: rooms.php?id=' . $roomId . '&result=' . $result, true, 303);
        exit;
    }

} catch (InvalidArgumentException $exception) {
    $errorMessage = $exception->getMessage();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Room management failed: ' . $exception->getMessage());
    if ($room !== null && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $errorMessage = 'The room change could not be saved. Check the database and photo folder permissions.';
    } else {
        $loadError = 'Rooms could not be loaded. Check the database connection and apply migration 015.';
    }
}

if ($room !== null && $loadError === '') {
    try {
        $statement = $connection->prepare('SELECT id, image_path, is_main FROM room_photos WHERE apartment_id = ? ORDER BY sort_order, id');
        $statement->bind_param('i', $roomId);
        $statement->execute();
        $photos = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
    } catch (mysqli_sql_exception $exception) {
        error_log('Room photos could not be loaded: ' . $exception->getMessage());
        $loadError = 'Room photos could not be loaded. Check the database connection and apply migration 015.';
    }
}

require __DIR__ . '/layout.php';
admin_render_header('Rooms', 'rooms');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Accommodation</p>
            <h1><?= $room ? e((string) $room['name']) : 'Rooms' ?></h1>
            <p class="admin-page-heading__description">Manage public room details and photos. Pricing stays in Availability.</p>
        </div>
        <?php if ($room): ?><div class="admin-page-heading__actions"><a class="admin-booking-action admin-credit-auto-width" href="rooms.php">All rooms</a><a class="admin-booking-action admin-credit-auto-width" href="availability.php?apartment_id=<?= e((string) $roomId) ?>">Room pricing</a></div><?php endif; ?>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <?php if ($errorMessage !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
        <?php elseif (isset($_GET['result'])):
            $messages = ['saved' => 'Room details saved.', 'uploaded' => 'Photo added to the gallery.', 'main' => 'Main photo updated.', 'removed' => 'Photo removed from the gallery.'];
            $message = is_string($_GET['result']) ? ($messages[$_GET['result']] ?? '') : '';
            if ($message !== ''): ?><div class="admin-alert" role="status"><?= e($message) ?></div><?php endif;
        endif; ?>

        <?php if ($roomId !== null && $room === null): ?>
            <div class="admin-empty-state"><h2>Room not found</h2><p>Choose a room from the list.</p></div>
        <?php elseif ($room === null): ?>
            <div class="admin-room-list">
                <?php foreach ($rooms as $item): ?>
                    <a class="admin-room-card" href="rooms.php?id=<?= e((string) $item['apartment_id']) ?>">
                        <img src="../assets/images/<?= e((string) $item['image']) ?>" alt="" loading="lazy">
                        <div><strong><?= e((string) $item['name']) ?></strong><span>Up to <?= e((string) $item['capacity']) ?> guests · <?= count($item['gallery']) ?> photos</span><span>Edit room →</span></div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <form method="post" class="admin-booking-create">
                <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="save">
                <h2 class="admin-room-heading">Room details</h2>
                <div class="admin-booking-edit-grid">
                    <label class="admin-facility-field"><span>Maximum guests</span><input type="number" name="capacity" min="1" max="100" step="1" value="<?= e($values['capacity']) ?>" required></label>
                    <div></div>
                    <label class="admin-facility-field"><span>Description in English</span><textarea name="description_en" rows="5" maxlength="4000"><?= e($values['description_en']) ?></textarea></label>
                    <label class="admin-facility-field"><span>Description in Montenegrin</span><textarea name="description_cnr" rows="5" maxlength="4000"><?= e($values['description_cnr']) ?></textarea></label>
                    <label class="admin-facility-field"><span>Amenities in English</span><textarea name="amenities_en" rows="5" maxlength="4000" placeholder="One amenity per line"><?= e($values['amenities_en']) ?></textarea></label>
                    <label class="admin-facility-field"><span>Amenities in Montenegrin</span><textarea name="amenities_cnr" rows="5" maxlength="4000" placeholder="One amenity per line"><?= e($values['amenities_cnr']) ?></textarea></label>
                </div>
                <p class="admin-room-help">Leave a description blank to use the existing general text. Enter one amenity per line in each language.</p>
                <div><button class="button button--small" type="submit">Save room details</button></div>
            </form>

            <section class="admin-booking-create admin-room-photos">
                <div><h2 class="admin-room-heading">Room photos</h2><p class="admin-room-help">The main photo appears on room cards and the room page. Removing a photo hides it from the gallery but keeps its file on the server.</p></div>
                <div class="admin-room-photo-grid">
                    <?php foreach ($photos as $photo): ?>
                        <article class="admin-room-photo">
                            <img src="../assets/images/<?= e((string) $photo['image_path']) ?>" alt="<?= e((string) $room['name']) ?> photo" loading="lazy">
                            <div class="admin-room-photo__actions">
                                <?php if ((int) $photo['is_main'] === 1): ?><span class="admin-inquiry__status admin-inquiry__status--replied">Main photo</span>
                                <?php else: ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="photo_id" value="<?= e((string) $photo['id']) ?>"><input type="hidden" name="action" value="main"><button class="admin-booking-action admin-credit-auto-width" type="submit">Make main</button></form><?php endif; ?>
                                <form method="post" data-room-photo-remove><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="photo_id" value="<?= e((string) $photo['id']) ?>"><input type="hidden" name="action" value="confirm_remove"><button class="admin-booking-action admin-booking-action--delete" type="submit">Remove</button></form>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
                <form method="post" enctype="multipart/form-data" class="admin-room-upload">
                    <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="upload"><input type="hidden" name="upload_token" value="<?= e(bin2hex(random_bytes(16))) ?>">
                    <label class="admin-facility-field"><span>Add photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><small>JPEG, PNG or WebP, up to 12 MB and within the server upload limit.</small></label>
                    <button class="button button--small" type="submit">Upload photo</button>
                </form>
            </section>
            <dialog class="admin-inquiry-dialog" aria-labelledby="room-photo-remove-title" aria-describedby="room-photo-remove-description">
                <h2 id="room-photo-remove-title">Remove this photo?</h2>
                <p id="room-photo-remove-description">It will no longer appear in this room's gallery. The image file stays on the server.</p>
                <div class="admin-inquiry__actions">
                    <button class="admin-booking-action" type="button" data-room-photo-cancel>Cancel</button>
                    <form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="photo_id" value=""><input type="hidden" name="action" value="remove"><button class="admin-booking-action admin-booking-action--delete" type="submit">Remove</button></form>
                </div>
            </dialog>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_render_footer('admin-rooms.js');
