<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/admin-credits.php';

admin_require_auth();

$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$id = is_int($id) ? $id : null;
$creating = ($_GET['new'] ?? '') === '1';
$values = [
    'guest_name' => '', 'guest_email' => '', 'amount' => '', 'booking_id' => '',
    'note' => '', 'expires_on' => '', 'request_token' => bin2hex(random_bytes(16)),
];
$errorMessage = '';
$loadError = '';
$credit = null;
$uses = [];
$credits = [];
$bookings = [];
$today = '';
$connection = null;

try {
    $connection = database_connection();
    $today = (string) $connection->query('SELECT CURDATE()')->fetch_row()[0];
    $issueDay = new DateTimeImmutable($today);
    $values['expires_on'] = $issueDay->format('m-d') === '02-29'
        ? $issueDay->modify('+1 year')->modify('-1 day')->format('Y-m-d')
        : $issueDay->modify('+1 year')->format('Y-m-d');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $values['request_token'] = '';
        foreach ($values as $key => $default) {
            if (array_key_exists($key, $_POST) && !is_string($_POST[$key])) {
                throw new InvalidArgumentException('Please check the form and try again.');
            }
            if (is_string($_POST[$key] ?? null)) {
                $values[$key] = trim($_POST[$key]);
            }
        }
        $action = is_string($_POST['action'] ?? null) ? $_POST['action'] : '';
        if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null)) {
            throw new InvalidArgumentException('Your session expired. Reload the page and try again.');
        }
        if ($action === 'create' && $creating && $id === null) {
            $newId = admin_credit_create($connection, $values);
            header('Location: credits.php?id=' . $newId . '&created=1', true, 303);
            exit;
        }
        if ($id === null) {
            throw new InvalidArgumentException('Choose a credit first.');
        }
        if ($action === 'use') {
            admin_credit_record_use($connection, $id, $values);
            header('Location: credits.php?id=' . $id . '&used=1', true, 303);
            exit;
        }
        if ($action === 'expiry') {
            admin_credit_update_expiry($connection, $id, $values['expires_on']);
            header('Location: credits.php?id=' . $id . '&expiry_saved=1', true, 303);
            exit;
        }
        throw new InvalidArgumentException('Unknown credit action.');
    }
} catch (InvalidArgumentException $exception) {
    $errorMessage = $exception->getMessage();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Guest credits request failed: ' . $exception->getMessage());
    if (!$connection instanceof mysqli) {
        $loadError = 'Credits could not be loaded. Check the database connection and apply migrations 013 and 014.';
    } elseif (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $errorMessage = 'The credit could not be saved. Check the database connection and try again.';
    } else {
        $loadError = 'Credits could not be loaded. Check the database connection and apply migrations 013 and 014.';
    }
}

if ($errorMessage !== '' && ($_POST['action'] ?? '') === 'expiry') {
    $values['request_token'] = bin2hex(random_bytes(16));
}

if ($loadError === '') {
    try {
        if ($id !== null) {
            $statement = $connection->prepare(
                'SELECT c.*, (SELECT COALESCE(SUM(amount), 0) FROM guest_credit_uses WHERE credit_id = c.id) AS used,
                    EXISTS(SELECT 1 FROM bookings WHERE id = c.original_booking_id) AS original_booking_exists
                 FROM guest_credits c WHERE c.id = ?'
            );
            $statement->bind_param('i', $id);
            $statement->execute();
            $credit = $statement->get_result()->fetch_assoc();
            $statement->close();
            if ($credit) {
                $statement = $connection->prepare(
                    'SELECT u.*, EXISTS(SELECT 1 FROM bookings WHERE id = u.booking_id) AS booking_exists
                     FROM guest_credit_uses u WHERE u.credit_id = ? ORDER BY u.used_at DESC, u.id DESC'
                );
                $statement->bind_param('i', $id);
                $statement->execute();
                $uses = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
                $statement->close();
            }
        } elseif (!$creating) {
            $result = $connection->query(
                'SELECT c.id, c.guest_name, c.guest_email, c.legacy_reference, c.amount, c.expires_on,
                    (SELECT COALESCE(SUM(amount), 0) FROM guest_credit_uses WHERE credit_id = c.id) AS used
                 FROM guest_credits c ORDER BY c.created_at DESC, c.id DESC'
            );
            $credits = $result->fetch_all(MYSQLI_ASSOC);
        }
        if ($creating || $credit) {
            $result = $connection->query(
                "SELECT id, guest_name, start_date, COALESCE(apartment_name_snapshot, 'Unassigned') AS room_name
                 FROM bookings ORDER BY start_date DESC, id DESC"
            );
            $bookings = $result->fetch_all(MYSQLI_ASSOC);
        }
    } catch (RuntimeException | mysqli_sql_exception $exception) {
        error_log('Guest credits could not be loaded: ' . $exception->getMessage());
        $loadError = 'Credits could not be loaded. Check the database connection and apply migrations 013 and 014.';
    }
}

function admin_credit_booking_options(array $bookings, string $selected): void
{
    ?>
    <option value="">No booking linked</option>
    <?php foreach ($bookings as $booking): ?>
        <?php $bookingId = (string) $booking['id']; ?>
        <option value="<?= e($bookingId) ?>"<?= $selected === $bookingId ? ' selected' : '' ?>>#<?= e($bookingId) ?> · <?= e((string) ($booking['guest_name'] ?: 'Unnamed guest')) ?> · <?= e(substr((string) $booking['start_date'], 0, 10)) ?> · <?= e((string) $booking['room_name']) ?></option>
    <?php endforeach; ?>
    <?php
}

function admin_credit_booking_label(mixed $id, mixed $exists): string
{
    return $id === null ? 'No booking linked' : 'Booking #' . (string) $id . (!$exists ? ' (deleted)' : '');
}

require __DIR__ . '/layout.php';
admin_render_header('Guest credits', 'credits');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Cancellation credits</p>
            <h1><?= $creating ? 'Create credit' : ($id !== null ? 'Credit details' : 'Guest credits') ?></h1>
            <p class="admin-page-heading__description">Credits are recorded manually. Recording use does not change booking payments.</p>
        </div>
        <div class="admin-page-heading__actions">
            <?php if ($credit): ?><a class="button button--small" href="credit-voucher.php?id=<?= e((string) $id) ?>">View voucher</a><?php endif; ?>
            <?php if ($id !== null || $creating): ?><a class="admin-booking-action" href="credits.php">All credits</a><?php else: ?><a class="button button--small" href="credits.php?new=1">Create credit</a><?php endif; ?>
        </div>
    </div>
    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <?php if ($errorMessage !== ''): ?><div class="admin-alert admin-alert--error" role="alert"><?= e($errorMessage) ?></div>
        <?php elseif (isset($_GET['created'])): ?><div class="admin-alert" role="status">Credit created.</div>
        <?php elseif (isset($_GET['used'])): ?><div class="admin-alert" role="status">Credit use recorded. Booking payment fields were not changed.</div>
        <?php elseif (isset($_GET['expiry_saved'])): ?><div class="admin-alert" role="status">Expiry date updated.</div><?php endif; ?>

        <?php if ($creating && $id === null): ?>
            <form method="post" class="admin-booking-create">
                <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                <input type="hidden" name="action" value="create">
                <input type="hidden" name="request_token" value="<?= e($values['request_token']) ?>">
                <div class="admin-booking-edit-grid">
                    <label class="admin-facility-field"><span>Guest name</span><input name="guest_name" maxlength="120" value="<?= e($values['guest_name']) ?>" required></label>
                    <label class="admin-facility-field"><span>Guest email (optional)</span><input name="guest_email" type="email" maxlength="254" value="<?= e($values['guest_email']) ?>"></label>
                    <label class="admin-facility-field"><span>Credit amount (€)</span><input name="amount" type="number" min="0.01" max="99999999.99" step="0.01" value="<?= e($values['amount']) ?>" required></label>
                    <label class="admin-facility-field"><span>Valid through</span><input name="expires_on" type="date" min="<?= e($today) ?>" value="<?= e($values['expires_on']) ?>" required><small>Defaults to one year from today; you can change it.</small></label>
                    <label class="admin-facility-field admin-booking-edit__note"><span>Original booking (optional)</span><select name="booking_id"><?php admin_credit_booking_options($bookings, $values['booking_id']); ?></select></label>
                    <label class="admin-facility-field admin-booking-edit__note"><span>Note (optional)</span><textarea name="note" rows="3" maxlength="4000"><?= e($values['note']) ?></textarea></label>
                </div>
                <div><button class="button button--small" type="submit">Create credit</button></div>
            </form>
        <?php elseif ($id !== null && !$credit): ?>
            <div class="admin-empty-state"><h2>Credit not found</h2><p>Return to the list and choose a credit.</p></div>
        <?php elseif ($credit): ?>
            <?php
            $balance = admin_credit_cents((string) $credit['amount']) - admin_credit_cents((string) $credit['used']);
            $expired = $credit['expires_on'] < $today;
            ?>
            <div class="admin-credit-summary">
                <div><span>Guest</span><strong><?= e((string) $credit['guest_name']) ?></strong><?php if ($credit['guest_email'] !== ''): ?><small><?= e((string) $credit['guest_email']) ?></small><?php endif; ?><?php if ($credit['guest_phone'] !== ''): ?><small><?= e((string) $credit['guest_phone']) ?></small><?php endif; ?></div>
                <div><span>Issued</span><strong><?= e((string) $credit['issued_on']) ?></strong></div>
                <div><span>Original credit</span><strong><?= e(admin_credit_amount(admin_credit_cents((string) $credit['amount']))) ?> €</strong></div>
                <div><span>Remaining<?= $expired ? ' · Expired' : '' ?></span><strong><?= e(admin_credit_amount($balance)) ?> €</strong></div>
            </div>
            <div class="admin-credit-sections">
                <section class="admin-booking-create">
                    <h2>Credit details</h2>
                    <?php if ($credit['legacy_reference'] !== null): ?><p>Legacy reference: <?= e((string) $credit['legacy_reference']) ?></p><?php endif; ?>
                    <p><?= e(admin_credit_booking_label($credit['original_booking_id'], $credit['original_booking_exists'])) ?></p>
                    <?php if ($credit['note'] !== ''): ?><p class="admin-inquiry__message"><?= e((string) $credit['note']) ?></p><?php endif; ?>
                    <form method="post" class="admin-credit-inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="expiry">
                        <label class="admin-facility-field"><span>Valid through</span><input name="expires_on" type="date" value="<?= e($errorMessage !== '' && ($_POST['action'] ?? '') === 'expiry' ? $values['expires_on'] : (string) $credit['expires_on']) ?>" required></label>
                        <button class="admin-booking-action admin-credit-auto-width" type="submit">Save expiry</button>
                    </form>
                </section>
                <section class="admin-booking-create">
                    <h2>Record credit use</h2>
                    <?php if ($balance <= 0): ?><p>This credit has been fully used.</p>
                    <?php elseif ($expired): ?><p>This credit has expired. Update its expiry date before recording use.</p>
                    <?php else: ?>
                        <form method="post" class="admin-credit-use-form">
                            <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>"><input type="hidden" name="action" value="use"><input type="hidden" name="request_token" value="<?= e($values['request_token']) ?>">
                            <label class="admin-facility-field"><span>Amount used (€)</span><input name="amount" type="number" min="0.01" max="<?= e(admin_credit_amount($balance)) ?>" step="0.01" value="<?= e($values['amount']) ?>" required></label>
                            <label class="admin-facility-field"><span>New booking (optional)</span><select name="booking_id"><?php admin_credit_booking_options($bookings, $values['booking_id']); ?></select></label>
                            <label class="admin-facility-field"><span>Note (optional)</span><textarea name="note" rows="2" maxlength="4000"><?= e($values['note']) ?></textarea></label>
                            <p>Recording this use does not change the booking's paid amount or invoice.</p>
                            <div><button class="button button--small" type="submit">Record use</button></div>
                        </form>
                    <?php endif; ?>
                </section>
            </div>
            <section class="admin-booking-create admin-credit-history">
                <h2>Usage history</h2>
                <?php if ($uses === []): ?><p>No credit use recorded yet.</p><?php else: ?>
                    <?php foreach ($uses as $use): ?>
                        <div class="admin-credit-history__item">
                            <strong><?= e((string) $use['amount']) ?> €</strong>
                            <span><?= e((string) $use['used_at']) ?> · <?= e(admin_credit_booking_label($use['booking_id'], $use['booking_exists'])) ?></span>
                            <?php if ($use['note'] !== ''): ?><p class="admin-inquiry__message"><?= e((string) $use['note']) ?></p><?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </section>
        <?php elseif ($credits === []): ?>
            <div class="admin-empty-state"><h2>No credits yet</h2><p>Create a credit to track what a guest can use on a future stay.</p><a class="button button--small" href="credits.php?new=1">Create credit</a></div>
        <?php else: ?>
            <div class="admin-credit-list">
                <?php foreach ($credits as $item): ?>
                    <?php $balance = admin_credit_cents((string) $item['amount']) - admin_credit_cents((string) $item['used']); ?>
                    <a class="admin-credit-card" href="credits.php?id=<?= e((string) $item['id']) ?>">
                        <div><strong><?= e((string) $item['guest_name']) ?></strong><?php if ($item['legacy_reference'] !== null): ?><small><?= e((string) $item['legacy_reference']) ?></small><?php endif; ?><?php if ($item['guest_email'] !== ''): ?><small><?= e((string) $item['guest_email']) ?></small><?php endif; ?></div>
                        <div><span>Remaining</span><strong><?= e(admin_credit_amount($balance)) ?> €</strong></div>
                        <div><span>Valid through</span><strong><?= e((string) $item['expires_on']) ?></strong></div>
                        <span class="admin-inquiry__status<?= $balance === 0 ? ' admin-inquiry__status--replied' : '' ?>"><?= $balance === 0 ? 'Used' : ($item['expires_on'] < $today ? 'Expired' : 'Available') ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_render_footer();
