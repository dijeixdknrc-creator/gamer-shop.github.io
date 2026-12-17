<?php
declare(strict_types=1);
/**
 * Personal Customer Photo Library API (iPhone UI V2.2)
 * - เฉพาะบัญชีที่ล็อกอิน และเห็น/จัดการได้เฉพาะรูปของตนเองเท่านั้น (กัน IDOR)
 * - GET: รายการรูปของบัญชีปัจจุบัน
 * - POST action=upload: อัปโหลดรูปส่วนตัว (JPG/PNG/WEBP <= 8MB, rate limit)
 * - POST action=set_avatar: ตั้งรูปที่เป็นเจ้าของเป็นรูปโปรไฟล์
 * - POST action=delete: ลบรูปของตนเองและลบไฟล์จริง
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';

$pdo = db();
phone_hub_ensure_schema($pdo);

$customer = customer_user();
if (!$customer) {
    phone_hub_json(['ok' => false, 'error' => 'auth', 'message' => 'กรุณาเข้าสู่ระบบสมาชิกเพื่อใช้งานคลังรูปส่วนตัว'], 401);
}

$accountId = (int) $customer['id'];
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function phone_photos_list(PDO $pdo, int $accountId): array
{
    $avSt = $pdo->prepare('SELECT avatar_photo_id FROM customer_accounts WHERE id = ? LIMIT 1');
    $avSt->execute([$accountId]);
    $avatarId = (int) ($avSt->fetchColumn() ?: 0);

    $st = $pdo->prepare('SELECT id, original_name, mime_type, file_size, created_at FROM customer_photos WHERE account_id = ? ORDER BY id DESC LIMIT 120');
    $st->execute([$accountId]);
    $out = [];
    foreach ($st as $r) {
        $pid = (int) $r['id'];
        $out[] = [
            'id' => $pid,
            'original_name' => (string) ($r['original_name'] ?? 'photo'),
            'mime_type' => (string) $r['mime_type'],
            'file_size' => (int) $r['file_size'],
            'created_at' => (string) $r['created_at'],
            'url' => phone_hub_photo_url($pid),
            'is_avatar' => $pid === $avatarId,
        ];
    }
    return ['ok' => true, 'avatar_photo_id' => $avatarId ?: null, 'photos' => $out];
}

if ($method === 'GET') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    phone_hub_json(phone_photos_list($pdo, $accountId));
}

$jsonBody = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? phone_hub_read_json() : [];
phone_hub_csrf_verify($jsonBody);

$action = (string) ($_POST['action'] ?? $jsonBody['action'] ?? ($method === 'DELETE' ? 'delete' : ''));

if ($action === 'upload') {
    if (!phone_hub_rate_limit('photo_upload', 25)) {
        phone_hub_json(['ok' => false, 'error' => 'rate_limit', 'message' => 'อัปโหลดถี่เกินไป กรุณารอสักครู่'], 429);
    }

    $files = [];
    if (isset($_FILES['photos']) && is_array($_FILES['photos']['name'] ?? null)) {
        $n = count($_FILES['photos']['name']);
        for ($i = 0; $i < min($n, 10); $i++) {
            $files[] = [
                'name' => $_FILES['photos']['name'][$i] ?? '',
                'tmp_name' => $_FILES['photos']['tmp_name'][$i] ?? '',
                'error' => $_FILES['photos']['error'][$i] ?? UPLOAD_ERR_NO_FILE,
                'size' => $_FILES['photos']['size'][$i] ?? 0,
            ];
        }
    } elseif (isset($_FILES['photo']) && is_array($_FILES['photo'])) {
        $files[] = $_FILES['photo'];
    }
    if (!$files) {
        phone_hub_json(['ok' => false, 'error' => 'no_file', 'message' => 'กรุณาเลือกไฟล์รูปภาพ'], 422);
    }

    $map = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $userDir = phone_hub_photo_root() . '/' . $accountId;
    if (!is_dir($userDir)) {
        @mkdir($userDir, 0755, true);
    }

    $uploaded = [];
    $errors = [];
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    foreach ($files as $f) {
        if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            $errors[] = 'อัปโหลดบางไฟล์ไม่สำเร็จ';
            continue;
        }
        $size = (int) ($f['size'] ?? 0);
        if ($size <= 0 || $size > 8 * 1024 * 1024) {
            $errors[] = 'ไฟล์ ' . basename((string) ($f['name'] ?? '')) . ' มีขนาดเกิน 8 MB';
            continue;
        }
        $tmp = (string) ($f['tmp_name'] ?? '');
        $mime = $finfo ? (string) finfo_file($finfo, $tmp) : '';
        if (!isset($map[$mime])) {
            $errors[] = 'ไฟล์ ' . basename((string) ($f['name'] ?? '')) . ' ไม่ใช่ JPG/PNG/WEBP';
            continue;
        }
        $ext = $map[$mime];
        $randName = bin2hex(random_bytes(16)) . '.' . $ext;
        $rel = $accountId . '/' . $randName;
        $dest = $userDir . '/' . $randName;
        if (!move_uploaded_file($tmp, $dest)) {
            $errors[] = 'บันทึกไฟล์ ' . basename((string) ($f['name'] ?? '')) . ' ไม่สำเร็จ';
            continue;
        }
        $orig = mb_substr(basename((string) ($f['name'] ?? ('photo.' . $ext))), 0, 200);
        $pdo->prepare('INSERT INTO customer_photos (account_id, filename, original_name, mime_type, file_size) VALUES (?, ?, ?, ?, ?)')
            ->execute([$accountId, $rel, $orig, $mime, $size]);
        $uploaded[] = (int) $pdo->lastInsertId();
    }
    if ($finfo) { finfo_close($finfo); }

    if (!$uploaded) {
        phone_hub_json(['ok' => false, 'error' => 'upload_failed', 'message' => implode(' · ', $errors) ?: 'อัปโหลดไม่สำเร็จ'], 422);
    }
    customer_activity_log($accountId, 'upload_photos', 'อัปโหลดรูปเข้าคลัง ' . count($uploaded) . ' รูป');
    $res = phone_photos_list($pdo, $accountId);
    $res['uploaded_ids'] = $uploaded;
    if ($errors) { $res['warnings'] = $errors; }
    phone_hub_json($res);
}

if ($action === 'set_avatar') {
    $photoId = (int) ($_POST['photo_id'] ?? $jsonBody['photo_id'] ?? 0);
    $st = $pdo->prepare('SELECT id FROM customer_photos WHERE id = ? AND account_id = ? LIMIT 1');
    $st->execute([$photoId, $accountId]);
    if (!$st->fetchColumn()) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'ไม่พบรูปนี้ในบัญชีของคุณ'], 403);
    }
    $pdo->prepare('UPDATE customer_accounts SET avatar_photo_id = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$photoId, $accountId]);
    customer_activity_log($accountId, 'set_avatar', 'ตั้งรูปโปรไฟล์ #' . $photoId);
    $res = phone_photos_list($pdo, $accountId);
    $res['avatar_url'] = phone_hub_photo_url($photoId);
    phone_hub_json($res);
}

if ($action === 'delete') {
    $photoId = (int) ($_POST['photo_id'] ?? $jsonBody['photo_id'] ?? 0);
    $st = $pdo->prepare('SELECT id, filename FROM customer_photos WHERE id = ? AND account_id = ? LIMIT 1');
    $st->execute([$photoId, $accountId]);
    $row = $st->fetch();
    if (!$row) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'ไม่พบรูปนี้ในบัญชีของคุณ'], 403);
    }
    $pdo->prepare('UPDATE customer_accounts SET avatar_photo_id = NULL WHERE id = ? AND avatar_photo_id = ?')
        ->execute([$accountId, $photoId]);
    $pdo->prepare('DELETE FROM customer_photos WHERE id = ? AND account_id = ?')
        ->execute([$photoId, $accountId]);

    $rel = str_replace('\\', '/', (string) $row['filename']);
    if (preg_match('#^[0-9]+/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$#i', $rel)) {
        $fullPath = phone_hub_photo_root() . '/' . $rel;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }
    customer_activity_log($accountId, 'delete_photo', 'ลบรูปส่วนตัว #' . $photoId);
    phone_hub_json(phone_photos_list($pdo, $accountId));
}

phone_hub_json(['ok' => false, 'error' => 'bad_action', 'message' => 'คำสั่งไม่ถูกต้อง'], 400);
