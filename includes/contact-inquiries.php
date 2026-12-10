<?php

declare(strict_types=1);

require_once __DIR__ . '/database.php';

function contact_inquiry_save(array $message): int
{
    $connection = database_connection();
    $statement = $connection->prepare(
        "INSERT INTO contact_inquiries (name, email, phone, message, notification_status)
         VALUES (?, ?, ?, ?, 'pending')"
    );
    $statement->bind_param('ssss', $message['name'], $message['email'], $message['phone'], $message['message']);
    $statement->execute();
    $id = (int) $connection->insert_id;
    $statement->close();

    return $id;
}

function contact_inquiry_set_notification(int $id, bool $sent): void
{
    $status = $sent ? 'sent' : 'failed';
    $statement = database_connection()->prepare('UPDATE contact_inquiries SET notification_status = ? WHERE id = ?');
    $statement->bind_param('si', $status, $id);
    $statement->execute();
    $statement->close();
}
