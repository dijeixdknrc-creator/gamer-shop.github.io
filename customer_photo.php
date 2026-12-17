<?php
declare(strict_types=1);
/** เสิร์ฟรูปส่วนตัวจากคลังรูปของลูกค้าเฉพาะเจ้าของบัญชีเท่านั้น (กัน IDOR) */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';

$customer = customer_user();
$adminUser = !$customer ? admin_user() : null;
if (!$customer && (!$adminUser || !can($adminUser, 'members'))) {
    http_response_code(401);
    exit('Unauthorized');
}

$photoId = (int) ($_GET['id'] ?? 0);
if ($photoId <= 0) {
    http_response_code(404);
    exit('Not found');
}

$pdo = db();
phone_hub_ensure_schema($pdo);

if ($customer) {
    $st = $pdo->prepare('SELECT id, account_id, filename, mime_type FROM customer_photos WHERE id = ? AND account_id = ? LIMIT 1');
    $st->execute([$photoId, (int) $customer['id']]);
    $photo = $st->fetch();
} else {
    // แอดมินที่มีสิทธิ์ members ดูได้เฉพาะรูปที่สมาชิกตั้งเป็นรูปโปรไฟล์ปัจจุบันเท่านั้น (ไม่เปิดคลังรูปส่วนตัวอื่น)
    $st = $pdo->prepare('SELECT p.id, p.account_id, p.filename, p.mime_type
                         FROM customer_photos p
                         JOIN customer_accounts a ON a.id = p.account_id AND a.avatar_photo_id = p.id
                         WHERE p.id = ? LIMIT 1');
    $st->execute([$photoId]);
    $photo = $st->fetch();
}
if (!$photo) {
    http_response_code(404);
    exit('Not found');
}

$rel = str_replace('\\', '/', (string) $photo['filename']);
if (!preg_match('#^[0-9]+/[a-f0-9]{32}\.(jpg|jpeg|png|webp)$#i', $rel)) {
    http_response_code(404);
    exit('Not found');
}

$fullPath = phone_hub_photo_root() . '/' . $rel;
if (!is_file($fullPath)) {
    http_response_code(404);
    exit('Not found');
}

$mime = (string) $photo['mime_type'];
if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
    $mime = 'application/octet-stream';
}

header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($fullPath));
header('Content-Disposition: inline');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=3600');
readfile($fullPath);
