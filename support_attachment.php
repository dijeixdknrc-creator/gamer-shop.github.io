<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

function support_attachment_not_found(): never
{
    http_response_code(404);
    exit('ไม่พบไฟล์แนบ');
}

$messageId = max(0, (int) ($_GET['message_id'] ?? 0));
$customer = customer_user();
$admin = $customer ? null : admin_user();
$pdo = db();
$st = $pdo->prepare('SELECT s.customer_account_id,m.metadata_json FROM support_messages m
                     JOIN support_sessions s ON s.id=m.session_id WHERE m.id=? LIMIT 1');
$st->execute([$messageId]);
$row = $st->fetch();
if (!$row) support_attachment_not_found();

if ($customer) {
    if ((int) ($row['customer_account_id'] ?? 0) !== (int) $customer['id']) support_attachment_not_found();
} elseif ($admin) {
    if (!can_access_support($admin)) support_attachment_not_found();
} else {
    support_attachment_not_found();
}

$metadata = json_decode((string) $row['metadata_json'], true);
$relativePath = is_array($metadata) ? (string) ($metadata['attachment'] ?? '') : '';
if (!preg_match('#^uploads/support/([a-f0-9]{32}\.(jpg|png|webp))$#', $relativePath, $am)) support_attachment_not_found();
$supportRoot = realpath(UPLOAD_ROOT . '/support');
$filePath = $supportRoot !== false ? realpath($supportRoot . DIRECTORY_SEPARATOR . $am[1]) : false;
if ($filePath === false && (!defined('TENANT_MODE') || !TENANT_MODE)) {
    $filePath = realpath(ROOT_DIR . '/' . $relativePath);
}
if ($supportRoot === false || $filePath === false || !str_starts_with($filePath, $supportRoot . DIRECTORY_SEPARATOR) || !is_file($filePath)) {
    support_attachment_not_found();
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($filePath);
if (!in_array($mime, ['image/jpeg','image/png','image/webp'], true)) support_attachment_not_found();
header('Content-Type: ' . $mime);
header('Content-Length: ' . (string) filesize($filePath));
header('Content-Disposition: inline; filename="support-image.' . pathinfo($filePath, PATHINFO_EXTENSION) . '"');
header('Cache-Control: private, no-store, max-age=0');
header('X-Content-Type-Options: nosniff');
readfile($filePath);
exit;
