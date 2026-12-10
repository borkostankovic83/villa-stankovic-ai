<?php

require __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/admin-users.php';

admin_require_auth();
$actorId = $_SESSION['villa_admin_user_id'];
$version = $_SESSION['villa_admin_session_version'];
$error = '';
$loadError = '';
$users = [];
$createName = '';
$createEmail = '';
$profileName = (string) $_SESSION['villa_admin_display_name'];
$confirmUser = null;
$confirmActive = null;
$confirmAvatar = false;

try {
    $connection = database_connection();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        try {
            if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
                throw new InvalidArgumentException('Your session expired. Reload the page and try again.');
            }
            $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
            if ($action === 'profile') {
                if (!is_string($_POST['display_name'] ?? null)) {
                    throw new InvalidArgumentException('Enter a valid display name.');
                }
                $profileName = admin_users_name($_POST['display_name']);
                $statement = $connection->prepare('UPDATE admin_users SET display_name = ? WHERE id = ?');
                $statement->bind_param('si', $profileName, $actorId);
                $statement->execute();
                $statement->close();
            } elseif ($action === 'avatar') {
                if (!is_array($_FILES['photo'] ?? null)) {
                    throw new InvalidArgumentException('Choose a photo and try again.');
                }
                admin_users_upload_avatar($connection, $actorId, $_FILES['photo']);
            } elseif ($action === 'confirm_avatar') {
                $confirmAvatar = true;
            } elseif ($action === 'remove_avatar') {
                $statement = $connection->prepare('UPDATE admin_users SET avatar_data = NULL, avatar_mime = NULL WHERE id = ?');
                $statement->bind_param('i', $actorId);
                $statement->execute();
                $statement->close();
            } elseif (in_array($action, ['create', 'password', 'status', 'confirm_status'], true)) {
                $input = [];
                if ($action !== 'create') {
                    $target = filter_var($_POST['user_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
                    if (!is_int($target)) {
                        throw new InvalidArgumentException('Choose a valid user.');
                    }
                    $input['user_id'] = $target;
                }
                if ($action === 'status' || $action === 'confirm_status') {
                    $status = $_POST['is_active'] ?? null;
                    if (!is_string($status) || !in_array($status, ['0', '1'], true) || ($target === $actorId && $status === '0')) {
                        throw new InvalidArgumentException('Choose a valid account status.');
                    }
                    $input['is_active'] = (int) $status;
                    if ($action === 'confirm_status') {
                        $statement = $connection->prepare('SELECT email, display_name, is_active FROM admin_users WHERE id = ?');
                        $statement->bind_param('i', $target);
                        $statement->execute();
                        $confirmUser = $statement->get_result()->fetch_assoc();
                        $statement->close();
                        if (!$confirmUser || (int) $confirmUser['is_active'] === (int) $status) {
                            throw new InvalidArgumentException('This account no longer has the expected status.');
                        }
                        $confirmActive = (int) $status;
                    }
                }
                if ($action === 'create' || $action === 'password') {
                    foreach (['password', 'password_confirmation'] as $field) {
                        if (!is_string($_POST[$field] ?? null)) {
                            throw new InvalidArgumentException('Enter and confirm the new password.');
                        }
                        $input[$field] = $_POST[$field];
                    }
                }
                if ($action === 'create') {
                    if (!is_string($_POST['email'] ?? null) || !is_string($_POST['display_name'] ?? null)) {
                        throw new InvalidArgumentException('Enter a valid email address and display name.');
                    }
                    $input['email'] = $createEmail = trim($_POST['email']);
                    $input['display_name'] = $createName = trim($_POST['display_name']);
                }
                if ($action !== 'confirm_status') {
                    if (!is_string($_POST['current_password'] ?? null)) {
                        throw new InvalidArgumentException('Enter your current password.');
                    }
                    admin_users_sensitive_action($connection, $actorId, $version, $_POST['current_password'], $action, $input);
                }
            } else {
                throw new InvalidArgumentException('Unknown account action.');
            }
            if ($action !== 'confirm_status' && $action !== 'confirm_avatar') {
                if ($action === 'password' && $input['user_id'] === $actorId) {
                    $_SESSION = [];
                    session_destroy();
                    header('Location: login.php?password_changed=1', true, 303);
                } else {
                    header('Location: users.php?updated=1', true, 303);
                }
                exit;
            }
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        }
    }
    $users = $connection->query('SELECT id, email, display_name, is_active, last_login_at FROM admin_users ORDER BY id')->fetch_all(MYSQLI_ASSOC);
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin user management failed: ' . $exception->getMessage());
    $loadError = 'User management is unavailable. Check the database and migration 016.';
}

require __DIR__ . '/layout.php';
admin_render_header('Admin users', 'users');
?>
<div class="container admin-content">
    <div class="admin-page-heading"><div><p class="eyebrow">Admin workspace</p><h1>Profile &amp; users</h1><p class="admin-page-heading__description">Manage your profile and the people who can access the admin workspace.</p></div></div>
    <?php if ($loadError !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <?php if ($error !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($error) ?></div>
        <?php elseif (isset($_GET['updated'])): ?><div class="admin-alert" role="status">Account changes saved.</div><?php endif; ?>
        <?php if ($confirmAvatar): ?>
            <section class="admin-inquiry-confirm"><h2>Remove your profile photo?</h2><p>Your photo will be removed from your profile and the admin header.</p>
                <div class="admin-inquiry__actions"><a class="admin-booking-action" href="users.php">Cancel</a><form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="remove_avatar"><button type="submit" class="admin-booking-action admin-booking-action--delete">Remove photo</button></form></div>
            </section>
        <?php elseif ($confirmUser !== null): ?>
            <section class="admin-inquiry-confirm">
                <h2><?= $confirmActive === 1 ? 'Re-enable' : 'Disable' ?> this account?</h2>
                <p><?= e($confirmUser['display_name'] !== '' ? $confirmUser['display_name'] : $confirmUser['email']) ?><?= $confirmActive === 0 ? ' will lose access and all their sessions will be signed out.' : ' will be able to sign in again.' ?></p>
                <form method="post" class="admin-user-stack">
                    <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="user_id" value="<?= e((string) $target) ?>"><input type="hidden" name="is_active" value="<?= e((string) $confirmActive) ?>">
                    <label class="admin-facility-field"><span>Your current password</span><input type="password" name="current_password" autocomplete="current-password" required></label>
                    <div class="admin-inquiry__actions"><a class="admin-booking-action" href="users.php">Cancel</a><button type="submit" class="admin-booking-action<?= $confirmActive === 0 ? ' admin-booking-action--delete' : '' ?>"><?= $confirmActive === 1 ? 'Re-enable' : 'Disable' ?></button></div>
                </form>
            </section>
        <?php else: ?>
            <div class="admin-user-layout">
                <section class="admin-booking-create">
                    <div><p class="eyebrow">Your account</p><h2 class="admin-room-heading">Your profile</h2></div>
                    <div class="admin-user-profile">
                        <?php if ($_SESSION['villa_admin_has_avatar']): ?><img class="admin-user-avatar admin-user-avatar--large" src="avatar.php" alt="Your profile photo"><?php else: ?><span class="admin-user-avatar admin-user-avatar--large" aria-hidden="true"><?= e(mb_strtoupper(mb_substr($profileName !== '' ? $profileName : $_SESSION['villa_admin_email'], 0, 1, 'UTF-8'), 'UTF-8')) ?></span><?php endif; ?>
                        <div><strong><?= e($profileName !== '' ? $profileName : $_SESSION['villa_admin_email']) ?></strong><p class="admin-room-help"><?= e($_SESSION['villa_admin_email']) ?></p></div>
                    </div>
                    <form method="post" class="admin-user-stack"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="profile"><label class="admin-facility-field"><span>Display name</span><input name="display_name" maxlength="100" value="<?= e($profileName) ?>"></label><div><button class="button button--small" type="submit">Save name</button></div></form>
                    <form method="post" enctype="multipart/form-data" class="admin-user-stack" data-avatar-form><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="avatar"><label class="admin-facility-field"><span>Profile photo</span><input type="file" name="photo" accept="image/jpeg,image/png,image/webp" required><small>JPEG, PNG or WebP. Photos are resized in your browser; without JavaScript use an image under 512 KB.</small></label><p class="admin-room-help" data-avatar-error role="alert"></p><div><button class="button button--small" type="submit">Upload photo</button></div></form>
                    <?php if ($_SESSION['villa_admin_has_avatar']): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="confirm_avatar"><button class="admin-booking-action" type="submit">Remove photo</button></form><?php endif; ?>
                </section>
                <section class="admin-booking-create">
                    <div><p class="eyebrow">Access</p><h2 class="admin-room-heading">Add an admin</h2><p class="admin-room-help">Every admin has full access, including managing users. Share the initial password privately.</p></div>
                    <form method="post" class="admin-user-stack">
                        <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="create">
                        <label class="admin-facility-field"><span>Display name</span><input name="display_name" maxlength="100" value="<?= e($createName) ?>"></label>
                        <label class="admin-facility-field"><span>Email address</span><input type="email" name="email" maxlength="254" value="<?= e($createEmail) ?>" required></label>
                        <label class="admin-facility-field"><span>Initial password</span><input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                        <label class="admin-facility-field"><span>Confirm initial password</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label>
                        <label class="admin-facility-field"><span>Your current password</span><input type="password" name="current_password" autocomplete="current-password" required></label>
                        <div><button class="button button--small" type="submit">Add admin</button></div>
                    </form>
                </section>
            </div>
            <section class="admin-booking-create admin-user-list"><div><p class="eyebrow">Access</p><h2 class="admin-room-heading">Admin users</h2><p class="admin-room-help">Password changes and disabling an account sign out its existing sessions.</p></div>
                <?php foreach ($users as $user): $userId = (int) $user['id']; ?>
                    <article class="admin-user-row"><div><strong><?= e($user['display_name'] !== '' ? $user['display_name'] : $user['email']) ?><?= $userId === $actorId ? ' (you)' : '' ?></strong><p class="admin-room-help"><?= e($user['email']) ?> · <?= (int) $user['is_active'] === 1 ? 'Active' : 'Disabled' ?> · Last sign-in: <?= $user['last_login_at'] !== null ? e($user['last_login_at']) : 'Not recorded' ?></p></div>
                        <details><summary>Change password</summary><form method="post" class="admin-user-stack"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="password"><input type="hidden" name="user_id" value="<?= e((string) $userId) ?>">
                            <label class="admin-facility-field"><span>New password</span><input type="password" name="password" autocomplete="new-password" minlength="12" maxlength="72" required></label><label class="admin-facility-field"><span>Confirm new password</span><input type="password" name="password_confirmation" autocomplete="new-password" minlength="12" maxlength="72" required></label><label class="admin-facility-field"><span>Your current password</span><input type="password" name="current_password" autocomplete="current-password" required></label><div><button class="admin-booking-action" type="submit">Change password</button></div>
                        </form></details>
                        <?php if ($userId !== $actorId): ?><form method="post"><input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="confirm_status"><input type="hidden" name="user_id" value="<?= e((string) $userId) ?>"><input type="hidden" name="is_active" value="<?= (int) $user['is_active'] === 1 ? '0' : '1' ?>"><button class="admin-booking-action" type="submit"><?= (int) $user['is_active'] === 1 ? 'Disable account' : 'Re-enable account' ?></button></form><?php endif; ?>
                    </article>
                <?php endforeach; ?>
            </section>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_render_footer('admin-users.js');
