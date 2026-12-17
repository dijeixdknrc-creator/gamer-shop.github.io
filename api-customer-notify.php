<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

$customer = customer_user();
if (!$customer) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'auth']);
    exit;
}

$pdo = db();
$accountId = (int) $customer['id'];

$maxSt = $pdo->prepare('SELECT COALESCE(MAX(id),0) FROM customer_notifications WHERE account_id=?');
$maxSt->execute([$accountId]);
$maxId = (int) $maxSt->fetchColumn();

$unreadSt = $pdo->prepare('SELECT COUNT(*) FROM customer_notifications
                           WHERE account_id=? AND read_at IS NULL');
$unreadSt->execute([$accountId]);
$unread = (int) $unreadSt->fetchColumn();

$listSt = $pdo->prepare('SELECT id, order_id, type, title, body, read_at, created_at
                         FROM customer_notifications WHERE account_id=?
                         ORDER BY id DESC LIMIT 10');
$listSt->execute([$accountId]);
$notifications = array_reverse($listSt->fetchAll());

$prefSt = $pdo->prepare('SELECT order_notifications, chat_notifications, personalization_enabled
                         FROM customer_preferences WHERE account_id=?');
$prefSt->execute([$accountId]);
$prefs = $prefSt->fetch() ?: [];

echo json_encode([
    'ok'      => true,
    'now'     => time(),
    'max_id'  => $maxId,
    'unread'  => $unread,
    'notifications' => $notifications,
    'prefs'   => [
        'orders' => !isset($prefs['order_notifications']) || (int) $prefs['order_notifications'] === 1,
        'chat'   => !isset($prefs['chat_notifications']) || (int) $prefs['chat_notifications'] === 1,
        'personalization' => !isset($prefs['personalization_enabled']) || (int) $prefs['personalization_enabled'] === 1,
    ],
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
