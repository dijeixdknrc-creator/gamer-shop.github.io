<?php
declare(strict_types=1);
/**
 * Customer Profile API (iPhone UI V2.2)
 * - GET: โปรไฟล์ของบัญชีที่ล็อกอิน (หรือ authenticated=false สำหรับ Guest)
 * - POST action=update_profile / PATCH: แก้ไข display_name ของตนเองเท่านั้น
 * - POST action=upload_avatar: อัปโหลดรูปโปรไฟล์ (ตรวจ MIME/ขนาด <= 8MB + rate limit)
 * - POST action=remove_avatar / DELETE: ลบรูปโปรไฟล์ของตนเอง
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';

$pdo = db();
phone_hub_ensure_schema($pdo);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$customer = customer_user();
$csrf = csrf_token();

function phone_profile_payload(PDO $pdo, array $customer, string $csrf): array
{
    $st = $pdo->prepare('SELECT id, username, display_name, phone, email, avatar_photo_id FROM customer_accounts WHERE id = ? LIMIT 1');
    $st->execute([(int) $customer['id']]);
    $row = $st->fetch() ?: $customer;
    $avatarId = isset($row['avatar_photo_id']) && $row['avatar_photo_id'] !== null ? (int) $row['avatar_photo_id'] : null;
    if ($avatarId) {
        $chk = $pdo->prepare('SELECT id FROM customer_photos WHERE id = ? AND account_id = ? LIMIT 1');
        $chk->execute([$avatarId, (int) $customer['id']]);
        if (!$chk->fetchColumn()) {
            $avatarId = null;
        }
    }
    return [
        'ok' => true,
        'authenticated' => true,
        'csrf' => $csrf,
        'profile' => [
            'id' => (int) $row['id'],
            'username' => (string) $row['username'],
            'display_name' => (string) $row['display_name'],
            'phone' => (string) ($row['phone'] ?? ''),
            'email' => (string) ($row['email'] ?? ''),
            'avatar_photo_id' => $avatarId,
            'avatar_url' => $avatarId ? phone_hub_photo_url($avatarId) : null,
        ],
    ];
}

if ($method === 'GET') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!$customer) {
        phone_hub_json([
            'ok' => true,
            'authenticated' => false,
            'csrf' => $csrf,
            'profile' => null,
        ]);
    }
    phone_hub_json(phone_profile_payload($pdo, $customer, $csrf));
}

if (!$customer) {
    phone_hub_json(['ok' => false, 'error' => 'auth', 'message' => 'กรุณาเข้าสู่ระบบสมาชิกก่อนดำเนินการ'], 401);
}

$accountId = (int) $customer['id'];
$jsonBody = ($method !== 'POST' || stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false)
    ? phone_hub_read_json()
    : [];
phone_hub_csrf_verify($jsonBody);

$action = (string) ($_POST['action'] ?? $jsonBody['action'] ?? ($method === 'PATCH' ? 'update_profile' : ($method === 'DELETE' ? 'remove_avatar' : '')));

if ($action === 'update_profile') {
    $displayName = trim((string) ($_POST['display_name'] ?? $jsonBody['display_name'] ?? ''));
    if ($displayName === '' || mb_strlen($displayName) > 120) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_name', 'message' => 'กรุณากรอกชื่อแสดงผล 1–120 ตัวอักษร'], 422);
    }
    $pdo->prepare('UPDATE customer_accounts SET display_name = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$displayName, $accountId]);
    customer_activity_log($accountId, 'update_profile', 'แก้ไขชื่อแสดงผลผ่าน Phone UI');
    phone_hub_json(phone_profile_payload($pdo, $customer, $csrf));
}

if ($action === 'remove_avatar') {
    $pdo->prepare('UPDATE customer_accounts SET avatar_photo_id = NULL, updated_at = NOW() WHERE id = ?')
        ->execute([$accountId]);
    customer_activity_log($accountId, 'remove_avatar', 'ลบรูปโปรไฟล์');
    phone_hub_json(phone_profile_payload($pdo, $customer, $csrf));
}

if ($action === 'upload_avatar') {
    if (!phone_hub_rate_limit('avatar_upload', 15)) {
        phone_hub_json(['ok' => false, 'error' => 'rate_limit', 'message' => 'อัปโหลดถี่เกินไป กรุณารอสักครู่'], 429);
    }
    $file = $_FILES['avatar'] ?? $_FILES['photo'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        phone_hub_json(['ok' => false, 'error' => 'no_file', 'message' => 'ไม่พบไฟล์รูปภาพที่อัปโหลด'], 422);
    }
    $size = (int) ($file['size'] ?? 0);
    if ($size <= 0 || $size > 8 * 1024 * 1024) {
        phone_hub_json(['ok' => false, 'error' => 'file_size', 'message' => 'ขนาดไฟล์ต้องไม่เกิน 8 MB'], 422);
    }
    $tmp = (string) ($file['tmp_name'] ?? '');
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
    if ($finfo) { finfo_close($finfo); }
    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!isset($map[$mime])) {
        phone_hub_json(['ok' => false, 'error' => 'file_type', 'message' => 'รองรับเฉพาะไฟล์ JPG, PNG และ WEBP'], 422);
    }
    $ext = $map[$mime];
    $userDir = phone_hub_photo_root() . '/' . $accountId;
    if (!is_dir($userDir)) {
        @mkdir($userDir, 0755, true);
    }
    $name = bin2hex(random_bytes(16)) . '.' . $ext;
    $rel = $accountId . '/' . $name;
    $dest = $userDir . '/' . $name;
    if (!move_uploaded_file($tmp, $dest)) {
        phone_hub_json(['ok' => false, 'error' => 'save_failed', 'message' => 'บันทึกไฟล์ไม่สำเร็จ'], 500);
    }
    $orig = mb_substr(basename((string) ($file['name'] ?? ('avatar.' . $ext))), 0, 200);
    $pdo->prepare('INSERT INTO customer_photos (account_id, filename, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?)')
        ->execute([$accountId, $rel, $orig, $mime, $size]);
    $photoId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE customer_accounts SET avatar_photo_id = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$photoId, $accountId]);
    customer_activity_log($accountId, 'upload_avatar', 'อัปโหลดรูปโปรไฟล์ #' . $photoId);
    phone_hub_json(phone_profile_payload($pdo, $customer, $csrf));
}

phone_hub_json(['ok' => false, 'error' => 'bad_action', 'message' => 'คำสั่งไม่ถูกต้อง'], 400);
