<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();
$errorMessage = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $facilityId = $_POST['facility_id'] ?? '';

    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Your session expired. Refresh the page and try again.';
    } elseif (!is_string($action) || !is_string($facilityId) || $facilityId === '') {
        $errorMessage = 'The facility request is invalid.';
    } else {
        try {
            $db = database_connection();

            if ($action === 'update') {
                $fields = [];
                foreach (['title_en', 'description_en', 'title_cnr', 'description_cnr'] as $field) {
                    $value = $_POST[$field] ?? null;
                    if (!is_string($value)) {
                        $fields = [];
                        break;
                    }
                    $fields[$field] = trim($value);
                }

                if (
                    count($fields) !== 4
                    || $fields['title_en'] === ''
                    || $fields['description_en'] === ''
                    || $fields['title_cnr'] === ''
                    || $fields['description_cnr'] === ''
                    || strlen($fields['title_en']) > 1020
                    || strlen($fields['title_cnr']) > 1020
                    || strlen($fields['description_en']) > 12000
                    || strlen($fields['description_cnr']) > 12000
                ) {
                    $errorMessage = 'Enter both titles (up to 255 characters) and descriptions (up to 3,000 characters).';
                } else {
                    $statement = $db->prepare(
                        'UPDATE facilities
                        SET title_en = ?, description_en = ?, title_cnr = ?, description_cnr = ?
                        WHERE id = ?'
                    );
                    $statement->bind_param(
                        'sssss',
                        $fields['title_en'],
                        $fields['description_en'],
                        $fields['title_cnr'],
                        $fields['description_cnr'],
                        $facilityId
                    );
                    $statement->execute();

                    if ($statement->affected_rows === 0) {
                        $check = $db->prepare('SELECT id FROM facilities WHERE id = ?');
                        $check->bind_param('s', $facilityId);
                        $check->execute();
                        if ($check->get_result()->num_rows === 0) {
                            $errorMessage = 'That facility no longer exists. Reload the page and try again.';
                        }
                    }

                    if ($errorMessage === '') {
                        header('Location: facilities.php?saved=1', true, 303);
                        exit;
                    }
                }
            } elseif ($action === 'delete') {
                $find = $db->prepare('SELECT image FROM facilities WHERE id = ?');
                $find->bind_param('s', $facilityId);
                $find->execute();
                $facility = $find->get_result()->fetch_assoc();

                if (!is_array($facility)) {
                    $errorMessage = 'That facility no longer exists. Reload the page and try again.';
                } else {
                    $delete = $db->prepare('DELETE FROM facilities WHERE id = ?');
                    $delete->bind_param('s', $facilityId);
                    $delete->execute();

                    $cleanupFailed = false;
                    $image = $facility['image'];
                    if (
                        preg_match('/^facility-[a-f0-9]{32}\.jpg$/', $image) === 1
                        && is_file(__DIR__ . '/../assets/images/facilities/' . $image)
                        && !unlink(__DIR__ . '/../assets/images/facilities/' . $image)
                    ) {
                        error_log('Could not remove deleted facility image: ' . $image);
                        $cleanupFailed = true;
                    }

                    header('Location: facilities.php?deleted=1' . ($cleanupFailed ? '&image_cleanup=failed' : ''), true, 303);
                    exit;
                }
            } else {
                $errorMessage = 'Choose a valid facility action.';
            }
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Facility update failed: ' . $exception->getMessage());
            $errorMessage = 'The facility could not be saved. Check the database connection and try again.';
        }
    }
}

$facilities = [];
$facilityStorageError = '';
try {
    $facilities = require __DIR__ . '/../includes/facilities.php';
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Facility list could not be loaded: ' . $exception->getMessage());
    $facilityStorageError = 'Facility storage is not ready. Apply database/migrations/006_manage_facilities.sql, then reload this page.';
}

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header('Facilities', 'facilities');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Public website content</p>
            <h1>Facilities</h1>
            <p class="admin-page-heading__description">Add facilities, edit their English and Montenegrin descriptions, change photos, or remove them from the website.</p>
        </div>
        <span class="admin-count">620 × 400 px · JPEG photos</span>
    </div>

    <?php if ($errorMessage !== '' || $facilityStorageError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage !== '' ? $errorMessage : $facilityStorageError) ?></div>
    <?php elseif (isset($_GET['saved'])): ?>
        <div class="admin-alert" role="status">Facility details saved.</div>
    <?php elseif (isset($_GET['deleted'])): ?>
        <div class="admin-alert" role="status">
            Facility removed from the website.
            <?= isset($_GET['image_cleanup']) ? 'Its uploaded image could not be removed from storage.' : '' ?>
        </div>
    <?php endif; ?>

    <?php if ($facilityStorageError === ''): ?>
        <section class="admin-facility-create" aria-labelledby="add-facility-title">
            <div class="admin-facility-create__heading">
                <div>
                    <p class="eyebrow">New website content</p>
                    <h2 id="add-facility-title">Add a facility</h2>
                    <p>Provide text in both languages and choose a photo. Photos are center-cropped to the site’s 3:2 layout.</p>
                </div>
                <img src="../assets/images/facilities/summer-kitchen.jpg" alt="" width="155" height="100" data-new-facility-preview hidden>
            </div>
            <form class="admin-facility-form" data-facility-create-form>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <div class="admin-facility-fields">
                    <label class="admin-facility-field">
                        <span>English title</span>
                        <input type="text" name="title_en" maxlength="255" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>Montenegrin title</span>
                        <input type="text" name="title_cnr" maxlength="255" required>
                    </label>
                    <label class="admin-facility-field">
                        <span>English description</span>
                        <textarea name="description_en" rows="3" maxlength="3000" required></textarea>
                    </label>
                    <label class="admin-facility-field">
                        <span>Montenegrin description</span>
                        <textarea name="description_cnr" rows="3" maxlength="3000" required></textarea>
                    </label>
                </div>
                <div class="admin-facility-create__actions">
                    <label class="admin-file-picker">
                        <span>Choose photo</span>
                        <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required data-new-facility-photo>
                    </label>
                    <button class="button button--small" type="submit" disabled data-create-facility-save>Add facility</button>
                    <span class="admin-photo-status" role="status" aria-live="polite" data-create-facility-status>JPG, PNG or WebP · up to 8 MB</span>
                </div>
            </form>
        </section>

        <?php if ($facilities === []): ?>
            <p class="admin-empty-state">No facilities are published yet.</p>
        <?php else: ?>
            <div class="admin-facility-grid">
                <?php foreach ($facilities as $facility): ?>
                    <article class="admin-facility-card">
                        <img
                            class="admin-facility-card__image"
                            src="../assets/images/facilities/<?= e($facility['image']) ?>"
                            width="310"
                            height="200"
                            alt="<?= e($facility['title_en']) ?>"
                            loading="lazy"
                            data-facility-preview
                        >
                        <div class="admin-facility-card__body">
                            <div class="admin-facility-card__title">
                                <span><?= e($facility['number']) ?></span>
                                <h2><?= e($facility['title_en']) ?></h2>
                            </div>
                            <form method="post" action="facilities.php" class="admin-facility-form">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="facility_id" value="<?= e($facility['id']) ?>">
                                <input type="hidden" name="action" value="update">
                                <div class="admin-facility-fields admin-facility-fields--card">
                                    <label class="admin-facility-field">
                                        <span>English title</span>
                                        <input type="text" name="title_en" maxlength="255" value="<?= e($facility['title_en']) ?>" required>
                                    </label>
                                    <label class="admin-facility-field">
                                        <span>Montenegrin title</span>
                                        <input type="text" name="title_cnr" maxlength="255" value="<?= e($facility['title_cnr']) ?>" required>
                                    </label>
                                    <label class="admin-facility-field">
                                        <span>English description</span>
                                        <textarea name="description_en" rows="3" maxlength="3000" required><?= e($facility['description_en']) ?></textarea>
                                    </label>
                                    <label class="admin-facility-field">
                                        <span>Montenegrin description</span>
                                        <textarea name="description_cnr" rows="3" maxlength="3000" required><?= e($facility['description_cnr']) ?></textarea>
                                    </label>
                                </div>
                                <button class="button button--small" type="submit">Save details</button>
                            </form>
                            <form class="admin-photo-form" data-photo-form>
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="facility_id" value="<?= e($facility['id']) ?>">
                                <label class="admin-file-picker">
                                    <span>Choose photo</span>
                                    <input type="file" accept="image/jpeg,image/png,image/webp" data-photo-input>
                                </label>
                                <button class="button button--small admin-photo-save" type="submit" disabled>Save photo</button>
                                <p class="admin-photo-status" role="status" aria-live="polite" data-photo-status>JPG, PNG or WebP · up to 8 MB</p>
                            </form>
                            <form method="post" action="facilities.php" class="admin-facility-delete" onsubmit="return confirm('Remove this facility from the website?')">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="facility_id" value="<?= e($facility['id']) ?>">
                                <input type="hidden" name="action" value="delete">
                                <button class="admin-facility-delete__button" type="submit">Remove facility</button>
                            </form>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php
admin_render_footer('admin-facilities.js');
?>
