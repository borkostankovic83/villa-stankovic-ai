<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function admin_room_lock(mysqli $connection, int $roomId): void
{
    $statement = $connection->prepare('SELECT apartment_id FROM room_public_content WHERE apartment_id = ? FOR UPDATE');
    $statement->bind_param('i', $roomId);
    $statement->execute();
    $exists = $statement->get_result()->num_rows === 1;
    $statement->close();
    if (!$exists) {
        throw new InvalidArgumentException('This room is no longer available.');
    }
}

function admin_room_save(mysqli $connection, int $roomId, array $values): void
{
    $capacity = filter_var($values['capacity'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 100]]);
    if (!is_int($capacity)) {
        throw new InvalidArgumentException('Enter a capacity between 1 and 100 guests.');
    }
    foreach (['description_en', 'description_cnr', 'amenities_en', 'amenities_cnr'] as $field) {
        if (strlen($values[$field]) > 12000) {
            throw new InvalidArgumentException('Descriptions and amenities must be at most 12,000 bytes each.');
        }
    }
    $connection->begin_transaction();
    try {
        admin_room_lock($connection, $roomId);
        $statement = $connection->prepare('UPDATE apartments SET capacity = ? WHERE id = ?');
        $statement->bind_param('ii', $capacity, $roomId);
        $statement->execute();
        $statement->close();
        $statement = $connection->prepare(
            'UPDATE room_public_content SET description_en = ?, description_cnr = ?, amenities_en = ?, amenities_cnr = ? WHERE apartment_id = ?'
        );
        $statement->bind_param('ssssi', $values['description_en'], $values['description_cnr'], $values['amenities_en'], $values['amenities_cnr'], $roomId);
        $statement->execute();
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_room_photo_action(mysqli $connection, int $roomId, int $photoId, string $action): void
{
    $connection->begin_transaction();
    try {
        admin_room_lock($connection, $roomId);
        $statement = $connection->prepare('SELECT id, is_main FROM room_photos WHERE apartment_id = ? ORDER BY sort_order, id');
        $statement->bind_param('i', $roomId);
        $statement->execute();
        $photos = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
        $statement->close();
        $selected = null;
        foreach ($photos as $photo) {
            if ((int) $photo['id'] === $photoId) {
                $selected = $photo;
                break;
            }
        }
        if ($selected === null) {
            throw new InvalidArgumentException('That photo is no longer in this room.');
        }
        if ($action === 'main') {
            $statement = $connection->prepare('UPDATE room_photos SET is_main = (id = ?) WHERE apartment_id = ?');
            $statement->bind_param('ii', $photoId, $roomId);
            $statement->execute();
            $statement->close();
        } elseif ($action === 'remove') {
            if (count($photos) <= 1) {
                throw new InvalidArgumentException('Keep at least one photo for this room.');
            }
            $statement = $connection->prepare('DELETE FROM room_photos WHERE id = ? AND apartment_id = ?');
            $statement->bind_param('ii', $photoId, $roomId);
            $statement->execute();
            $statement->close();
            if ((int) $selected['is_main'] === 1) {
                foreach ($photos as $photo) {
                    if ((int) $photo['id'] !== $photoId) {
                        $replacementId = (int) $photo['id'];
                        $statement = $connection->prepare('UPDATE room_photos SET is_main = 1 WHERE id = ? AND apartment_id = ?');
                        $statement->bind_param('ii', $replacementId, $roomId);
                        $statement->execute();
                        $statement->close();
                        break;
                    }
                }
            }
        } else {
            throw new InvalidArgumentException('Unknown photo action.');
        }
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        throw $exception;
    }
}

function admin_room_upload(mysqli $connection, int $roomId, array $upload, string $token): void
{
    if (!preg_match('/^[a-f0-9]{32}$/D', $token)) {
        throw new InvalidArgumentException('This upload form has expired. Reload and try again.');
    }
    $error = $upload['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($error !== UPLOAD_ERR_OK || !is_string($upload['tmp_name'] ?? null) || !is_uploaded_file($upload['tmp_name'])) {
        throw new InvalidArgumentException('The photo upload did not complete. Choose a JPEG, PNG or WebP under the server upload limit.');
    }
    if (!is_int($upload['size'] ?? null) || $upload['size'] < 1 || $upload['size'] > 12 * 1024 * 1024) {
        throw new InvalidArgumentException('Choose a photo no larger than 12 MB.');
    }
    $info = getimagesize($upload['tmp_name']);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_array($info) || !is_string($mime) || !isset($extensions[$mime]) || ($info['mime'] ?? '') !== $mime
        || $info[0] < 200 || $info[1] < 200 || $info[0] > 12000 || $info[1] > 12000) {
        throw new InvalidArgumentException('Choose a valid JPEG, PNG or WebP between 200 and 12,000 pixels on each side.');
    }

    $directory = dirname(__DIR__) . '/assets/images/stays/uploads';
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('The room photo directory could not be created.');
    }
    $destination = '';
    $connection->begin_transaction();
    try {
        admin_room_lock($connection, $roomId);
        $statement = $connection->prepare('SELECT apartment_id FROM room_photos WHERE upload_token = ?');
        $statement->bind_param('s', $token);
        $statement->execute();
        $existing = $statement->get_result()->fetch_assoc();
        $statement->close();
        if ($existing) {
            if ((int) $existing['apartment_id'] !== $roomId) {
                throw new InvalidArgumentException('This upload form has expired. Reload and try again.');
            }
            $connection->commit();
            return;
        }
        $filename = 'room-' . $roomId . '-' . bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
        $destination = $directory . '/' . $filename;
        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
            throw new RuntimeException('The uploaded room photo could not be saved.');
        }
        $imagePath = 'stays/uploads/' . $filename;
        $statement = $connection->prepare(
            'INSERT INTO room_photos (apartment_id, image_path, sort_order, is_main, upload_token)
             SELECT ?, ?, COALESCE(MAX(sort_order), 0) + 1, 0, ? FROM room_photos WHERE apartment_id = ?'
        );
        $statement->bind_param('issi', $roomId, $imagePath, $token, $roomId);
        $statement->execute();
        $statement->close();
        $connection->commit();
    } catch (Throwable $exception) {
        $connection->rollback();
        if ($destination !== '' && is_file($destination) && !unlink($destination)) {
            error_log('Could not remove a failed room photo upload: ' . $destination);
        }
        throw $exception;
    }
}
