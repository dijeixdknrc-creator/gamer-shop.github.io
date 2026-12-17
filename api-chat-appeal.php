<?php
declare(strict_types=1);
/**
 * Customer Chat Ban Status & Admin Appeal API
 * - GET ?action=status: ตรวจสถานะการระงับแชท + สถานะคำร้อง + สิทธิ์การโทรจาก Server (ไม่เปิดเผย IP/ข้อมูลภายใน)
 * - POST action=submit_appeal: ลูกค้าที่ถูกระงับยื่นคำร้องติดต่อแอดมิน (ระบุวันที่ เวลา สาเหตุ รายละเอียด)
 * - POST action=cancel_appeal: ลูกค้ายกเลิกคำร้องที่ยัง pending ของตนเอง
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/chat_ban_system.php';

$pdo = db();
chat_ban_ensure_schema($pdo);
phone_hub_ensure_schema($pdo);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$customer = customer_user();
$deviceToken = chat_ban_device_token(true);
$guestToken = phone_hub_guest_token(true);
$sessionKey = chat_ban_current_session_key();
$clientIp = chat_ban_client_ip();

$activeBan = chat_ban_resolve_active($pdo, $customer, $sessionKey, $deviceToken, $clientIp);

if ($method === 'GET') {
    $csrf = csrf_token();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!$activeBan) {
        phone_hub_json([
            'ok' => true,
            'csrf' => $csrf,
            'banned' => false,
            'ban' => ['banned' => false],
            'appeal_state' => null,
        ]);
    }
    $appealState = chat_ban_customer_appeal_status($pdo, $activeBan, $customer, $deviceToken, $guestToken);
    phone_hub_json([
        'ok' => true,
        'csrf' => $csrf,
        'banned' => true,
        'ban' => chat_ban_public_payload($activeBan),
        'appeal_state' => $appealState,
    ]);
}

if ($method !== 'POST') {
    phone_hub_json(['ok' => false, 'error' => 'method'], 405);
}

$body = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? phone_hub_read_json() : $_POST;
phone_hub_csrf_verify($body);
$action = (string) ($body['action'] ?? '');

if ($action === 'submit_appeal') {
    if (!$activeBan) {
        phone_hub_json(['ok' => false, 'error' => 'not_banned', 'message' => 'แชทของคุณไม่ได้ถูกระงับ สามารถใช้งานได้ตามปกติ'], 400);
    }
    $res = chat_appeal_submit($pdo, $activeBan, $customer, $deviceToken, $guestToken, $body);
    if (empty($res['ok'])) {
        phone_hub_json($res, ($res['error'] ?? '') === 'rate_limit' ? 429 : 422);
    }
    $appealState = chat_ban_customer_appeal_status($pdo, $activeBan, $customer, $deviceToken, $guestToken);
    phone_hub_json([
        'ok' => true,
        'appeal_id' => $res['appeal_id'],
        'appeal_code' => $res['appeal_code'],
        'status' => 'pending',
        'message' => $res['message'],
        'appeal_state' => $appealState,
    ]);
}

if ($action === 'cancel_appeal') {
    if (!$activeBan) {
        phone_hub_json(['ok' => false, 'error' => 'not_banned'], 400);
    }
    $appealId = (int) ($body['appeal_id'] ?? 0);
    $custId = $customer ? (int) $customer['id'] : null;
    $st = $pdo->prepare("SELECT * FROM chat_appeals WHERE id = ? AND ban_id = ? AND status = 'pending' LIMIT 1");
    $st->execute([$appealId, (int) $activeBan['id']]);
    $row = $st->fetch();
    $owns = $row && (
        ($custId !== null && (int) ($row['customer_account_id'] ?? 0) === $custId) ||
        ($row['customer_account_id'] === null && (
            ($deviceToken !== '' && (string) ($row['device_token'] ?? '') === $deviceToken) ||
            ($guestToken !== '' && (string) ($row['guest_token'] ?? '') === $guestToken)
        ))
    );
    if (!$owns) {
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบคำร้องที่สามารถยกเลิกได้'], 404);
    }
    $pdo->prepare("UPDATE chat_appeals SET status = 'cancelled', updated_at = NOW() WHERE id = ?")->execute([$appealId]);
    chat_ban_log($pdo, 'appeal', $appealId, 'appeal_cancelled', 'customer', $custId, null);
    $appealState = chat_ban_customer_appeal_status($pdo, $activeBan, $customer, $deviceToken, $guestToken);
    phone_hub_json(['ok' => true, 'message' => 'ยกเลิกคำร้องแล้ว', 'appeal_state' => $appealState]);
}

phone_hub_json(['ok' => false, 'error' => 'unknown_action'], 400);
