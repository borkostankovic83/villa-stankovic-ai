<?php

require __DIR__ . '/../includes/functions.php';
require __DIR__ . '/../includes/admin-auth.php';
require_once __DIR__ . '/../includes/database.php';

admin_require_auth();

$search = is_string($_GET['search'] ?? null) ? trim($_GET['search']) : '';
$filter = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['open', 'replied'], true)
    ? $_GET['status']
    : 'all';
$page = filter_var($_GET['page'] ?? 1, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$page = is_int($page) ? $page : 1;
$queryParams = ['search' => $search, 'status' => $filter, 'page' => $page];

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $id = filter_var($_POST['inquiry_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $action = $_POST['action'] ?? 'reply_status';
    $replyStatus = $_POST['reply_status'] ?? null;
    if (!admin_csrf_is_valid($_POST['csrf_token'] ?? null) || !is_int($id) || !is_string($action)) {
        $queryParams['result'] = in_array($action, ['delete', 'confirm_delete'], true) ? 'delete_error' : 'error';
    } elseif ($action === 'confirm_delete') {
        require __DIR__ . '/layout.php';
        admin_render_header('Delete inquiry', 'inquiries');
        ?>
        <div class="container admin-content">
            <div class="admin-inquiry-confirm">
                <h1>Delete this inquiry?</h1>
                <p>This permanently removes the inquiry. This cannot be undone.</p>
                <div class="admin-inquiry__actions">
                    <a class="admin-booking-action" href="inquiries.php?<?= e(http_build_query($queryParams)) ?>">Cancel</a>
                    <form method="post" action="inquiries.php?<?= e(http_build_query($queryParams)) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e(admin_csrf_token()) ?>">
                        <input type="hidden" name="inquiry_id" value="<?= e((string) $id) ?>">
                        <input type="hidden" name="action" value="delete">
                        <button class="admin-booking-action admin-booking-action--delete" type="submit">Delete</button>
                    </form>
                </div>
            </div>
        </div>
        <?php
        admin_render_footer();
        exit;
    } elseif ($action === 'delete') {
        try {
            $statement = database_connection()->prepare('DELETE FROM contact_inquiries WHERE id = ?');
            $statement->bind_param('i', $id);
            $statement->execute();
            $queryParams['result'] = $statement->affected_rows === 1 ? 'deleted' : 'missing';
            $statement->close();
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Inquiry deletion failed: ' . $exception->getMessage());
            $queryParams['result'] = 'delete_error';
        }
    } elseif ($action !== 'reply_status' || !is_string($replyStatus) || !in_array($replyStatus, ['open', 'replied'], true)) {
        $queryParams['result'] = 'error';
    } else {
        try {
            $statement = database_connection()->prepare('UPDATE contact_inquiries SET reply_status = ? WHERE id = ?');
            $statement->bind_param('si', $replyStatus, $id);
            $statement->execute();
            $changed = $statement->affected_rows;
            $statement->close();
            if ($changed === 0) {
                $statement = database_connection()->prepare('SELECT id FROM contact_inquiries WHERE id = ?');
                $statement->bind_param('i', $id);
                $statement->execute();
                $exists = $statement->get_result()->num_rows > 0;
                $statement->close();
                $queryParams['result'] = $exists ? 'updated' : 'missing';
            } else {
                $queryParams['result'] = 'updated';
            }
        } catch (RuntimeException | mysqli_sql_exception $exception) {
            error_log('Inquiry status update failed: ' . $exception->getMessage());
            $queryParams['result'] = 'error';
        }
    }
    header('Location: inquiries.php?' . http_build_query($queryParams), true, 303);
    exit;
}

$inquiries = [];
$loadError = '';
$total = 0;
$pageCount = 1;
try {
    $connection = database_connection();
    $conditions = [];
    $types = '';
    $parameters = [];
    if ($search !== '') {
        $conditions[] = '(name LIKE ? OR email LIKE ? OR phone LIKE ? OR message LIKE ?)';
        $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $search) . '%';
        $types .= 'ssss';
        array_push($parameters, $term, $term, $term, $term);
    }
    if ($filter !== 'all') {
        $conditions[] = 'reply_status = ?';
        $types .= 's';
        $parameters[] = $filter;
    }
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    $statement = $connection->prepare('SELECT COUNT(*) FROM contact_inquiries' . $where);
    if ($types !== '') {
        $statement->bind_param($types, ...$parameters);
    }
    $statement->execute();
    $total = (int) $statement->get_result()->fetch_row()[0];
    $statement->close();

    $pageCount = max(1, (int) ceil($total / 25));
    $page = min($page, $pageCount);
    $offset = ($page - 1) * 25;
    $statement = $connection->prepare(
        'SELECT id, name, email, phone, message, submitted_at, reply_status, notification_status
         FROM contact_inquiries' . $where . ' ORDER BY submitted_at DESC, id DESC LIMIT 25 OFFSET ?'
    );
    $parameters[] = $offset;
    $types .= 'i';
    $statement->bind_param($types, ...$parameters);
    $statement->execute();
    $inquiries = $statement->get_result()->fetch_all(MYSQLI_ASSOC);
    $statement->close();
} catch (RuntimeException | mysqli_sql_exception $exception) {
    error_log('Admin inquiries could not be loaded: ' . $exception->getMessage());
    $loadError = 'Inquiries could not be loaded. Check the database connection and apply migrations 004 and 012.';
}

$csrfToken = admin_csrf_token();
require __DIR__ . '/layout.php';
admin_render_header('Guest inquiries', 'inquiries');
?>
<div class="container admin-content">
    <div class="admin-page-heading">
        <div>
            <p class="eyebrow">Guest messages</p>
            <h1>Inquiries</h1>
            <p class="admin-page-heading__description">Reply opens your email app. If it does not open, copy the address and reply in your email service.</p>
        </div>
        <?php if ($loadError === ''): ?><span class="admin-count"><?= $total ?> <?= $total === 1 ? 'inquiry' : 'inquiries' ?></span><?php endif; ?>
    </div>

    <?php if ($loadError !== ''): ?>
        <div class="admin-alert admin-alert--error" role="alert"><?= e($loadError) ?></div>
    <?php else: ?>
        <?php if (($_GET['result'] ?? '') === 'updated'): ?>
            <div class="admin-alert" role="status">Reply status updated.</div>
        <?php elseif (($_GET['result'] ?? '') === 'deleted'): ?>
            <div class="admin-alert" role="status">Inquiry deleted.</div>
        <?php elseif (($_GET['result'] ?? '') === 'delete_error'): ?>
            <div class="admin-alert admin-alert--error" role="alert">The inquiry could not be deleted. Please try again.</div>
        <?php elseif (($_GET['result'] ?? '') === 'error'): ?>
            <div class="admin-alert admin-alert--error" role="alert">Reply status could not be updated. Please try again.</div>
        <?php elseif (($_GET['result'] ?? '') === 'missing'): ?>
            <div class="admin-alert admin-alert--error" role="alert">That inquiry no longer exists.</div>
        <?php endif; ?>
        <form class="admin-inquiry-search" method="get">
            <div>
                <label for="inquiry-search">Search inquiries</label>
                <input class="form-control" id="inquiry-search" name="search" type="search" maxlength="200" value="<?= e($search) ?>" placeholder="Name, email, phone or message">
            </div>
            <div>
                <label for="inquiry-status">Reply status</label>
                <select class="form-select" id="inquiry-status" name="status">
                    <option value="all"<?= $filter === 'all' ? ' selected' : '' ?>>All inquiries</option>
                    <option value="open"<?= $filter === 'open' ? ' selected' : '' ?>>Not marked replied</option>
                    <option value="replied"<?= $filter === 'replied' ? ' selected' : '' ?>>Replied</option>
                </select>
            </div>
            <button class="button button--small" type="submit">Search</button>
        </form>

        <?php if ($inquiries === []): ?>
            <div class="admin-empty-state"><h2>No inquiries found</h2><p>Try a different search or reply status.</p></div>
        <?php else: ?>
            <div class="admin-inquiry-list">
                <?php foreach ($inquiries as $inquiry): ?>
                    <?php
                    $email = (string) $inquiry['email'];
                    $validEmail = filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
                    $emailUrl = str_replace('%40', '@', rawurlencode($email));
                    $phone = (string) $inquiry['phone'];
                    $replied = $inquiry['reply_status'] === 'replied';
                    $timestamp = strtotime((string) $inquiry['submitted_at']);
                    ?>
                    <article class="admin-inquiry">
                        <div class="admin-inquiry__heading">
                            <div>
                                <h2><?= e((string) $inquiry['name']) ?></h2>
                                <p><?= e($timestamp === false ? (string) $inquiry['submitted_at'] : date('d M Y, H:i', $timestamp)) ?></p>
                            </div>
                            <span class="admin-inquiry__status<?= $replied ? ' admin-inquiry__status--replied' : '' ?>"><?= $replied ? 'Replied' : 'Not marked replied' ?></span>
                        </div>
                        <div class="admin-inquiry__contact">
                            <?php if ($validEmail): ?><a href="mailto:<?= e($emailUrl) ?>"><?= e($email) ?></a><?php elseif ($email !== ''): ?><span><?= e($email) ?></span><?php endif; ?>
                            <?php if ($phone !== ''): ?><span><?= e($phone) ?></span><?php endif; ?>
                        </div>
                        <p class="admin-inquiry__message"><?= e((string) $inquiry['message']) ?></p>
                        <?php if ($inquiry['notification_status'] === 'failed' || $inquiry['notification_status'] === 'pending'): ?>
                            <p class="admin-inquiry__warning"><?= $inquiry['notification_status'] === 'failed' ? 'Email notification failed; please review this inquiry.' : 'Email notification status is unconfirmed; please review this inquiry.' ?></p>
                        <?php endif; ?>
                        <div class="admin-inquiry__actions">
                            <?php if ($validEmail): ?>
                                <a class="admin-booking-action" href="mailto:<?= e($emailUrl) ?>">Reply</a>
                                <button class="admin-booking-action admin-inquiry__copy" type="button" data-copy-email="<?= e($email) ?>" hidden>Copy email</button>
                            <?php endif; ?>
                            <form method="post" action="inquiries.php?<?= e(http_build_query(['search' => $search, 'status' => $filter, 'page' => $page])) ?>">
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="inquiry_id" value="<?= e((string) $inquiry['id']) ?>">
                                <input type="hidden" name="reply_status" value="<?= $replied ? 'open' : 'replied' ?>">
                                <button class="admin-booking-action admin-inquiry__status-button" type="submit"><?= $replied ? 'Mark not replied' : 'Mark replied' ?></button>
                            </form>
                            <form method="post" action="inquiries.php?<?= e(http_build_query(['search' => $search, 'status' => $filter, 'page' => $page])) ?>" data-inquiry-delete>
                                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                                <input type="hidden" name="inquiry_id" value="<?= e((string) $inquiry['id']) ?>">
                                <input type="hidden" name="action" value="confirm_delete">
                                <button class="admin-booking-action admin-booking-action--delete" type="submit">Delete</button>
                            </form>
                        </div>
                        <p class="admin-inquiry__feedback" role="status" aria-live="polite"></p>
                    </article>
                <?php endforeach; ?>
            </div>
            <dialog class="admin-inquiry-dialog" aria-labelledby="inquiry-delete-title" aria-describedby="inquiry-delete-description">
                <h2 id="inquiry-delete-title">Delete this inquiry?</h2>
                <p id="inquiry-delete-description">This permanently removes the inquiry. This cannot be undone.</p>
                <div class="admin-inquiry__actions">
                    <button class="admin-booking-action" type="button" data-inquiry-cancel>Cancel</button>
                    <form method="post" action="inquiries.php?<?= e(http_build_query(['search' => $search, 'status' => $filter, 'page' => $page])) ?>">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="inquiry_id" value="">
                        <input type="hidden" name="action" value="delete">
                        <button class="admin-booking-action admin-booking-action--delete" type="submit">Delete</button>
                    </form>
                </div>
            </dialog>
            <?php if ($pageCount > 1): ?>
                <nav class="admin-inquiry-pagination" aria-label="Inquiry pages">
                    <?php if ($page > 1): ?><a href="?<?= e(http_build_query(['search' => $search, 'status' => $filter, 'page' => $page - 1])) ?>">← Previous</a><?php endif; ?>
                    <span>Page <?= $page ?> of <?= $pageCount ?></span>
                    <?php if ($page < $pageCount): ?><a href="?<?= e(http_build_query(['search' => $search, 'status' => $filter, 'page' => $page + 1])) ?>">Next →</a><?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php endif; ?>
    <?php endif; ?>
</div>
<?php admin_render_footer('admin-inquiries.js');
