<?php
declare(strict_types=1);
/**
 * Multi-Tenant Isolated Media Proxy (/shop/s/<slug>/tenant_media.php?f=...)
 * ทำงานภายใต้ Session แยกของร้านเช่านั้นๆ โดยตรง ตรวจสิทธิ์สลิปและกัน Path Traversal 100%
 */
require_once __DIR__ . '/includes/functions.php';

if (!defined('TENANT_MODE') || !TENANT_MODE) {
    http_response_code(404);
    exit('Not found');
}

$rel = trim((string) ($_GET['f'] ?? ''));
if (!preg_match('#^([a-z0-9_]+)/([A-Za-z0-9._-]+)$#', $rel, $m)) {
    http_response_code(404);
    exit('Not found');
}

$subDir = $m[1];
if ($subDir === 'slips') {
    $isStaff = admin_user() !== null;
    $isOrderSession = !empty($_SESSION['last_orders']);
    if (!$isStaff && !$isOrderSession) {
        http_response_code(403);
        exit('Forbidden');
    }
}

$baseDir = realpath(UPLOAD_ROOT);
if ($baseDir === false) {
    http_response_code(404);
    exit('Not found');
}
$target = realpath($baseDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $rel));
if ($target === false || !is_file($target) || !str_starts_with($target, $baseDir . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    exit('Not found');
}

$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($target);
$extLower = strtolower(pathinfo($target, PATHINFO_EXTENSION));
$isAllowedVideo = ($subDir === 'bg_studio') && (
    in_array($mime, ['video/mp4', 'video/webm', 'video/x-m4v', 'video/quicktime'], true)
    || in_array($extLower, ['mp4', 'webm'], true)
);
if ($isAllowedVideo && !str_starts_with($mime, 'video/')) {
    $mime = ($extLower === 'webm') ? 'video/webm' : 'video/mp4';
}
if (!str_starts_with($mime, 'image/') && !str_starts_with($mime, 'audio/') && !$isAllowedVideo) {
    http_response_code(403);
    exit('Forbidden');
}

$fsize = (int) filesize($target);
header('Content-Type: ' . $mime);
header('Cache-Control: private, max-age=3600');
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');

/* Support HTTP Byte-Range streaming for smooth HTML5 video playback & looping */
if ($isAllowedVideo && isset($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', (string) $_SERVER['HTTP_RANGE'], $rm)) {
    $start = ($rm[1] !== '') ? (int) $rm[1] : 0;
    $end = ($rm[2] !== '') ? (int) $rm[2] : ($fsize - 1);
    if ($start > $end || $start >= $fsize) {
        http_response_code(416);
        header("Content-Range: bytes */{$fsize}");
        exit;
    }
    $end = min($end, $fsize - 1);
    $len = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$fsize}");
    header('Content-Length: ' . (string) $len);
    $fp = fopen($target, 'rb');
    if ($fp !== false) {
        fseek($fp, $start);
        $left = $len;
        while ($left > 0 && !feof($fp)) {
            $chunk = fread($fp, (int) min(65536, $left));
            if ($chunk === false) {
                break;
            }
            echo $chunk;
            $left -= strlen($chunk);
        }
        fclose($fp);
    }
    exit;
}

header('Content-Length: ' . (string) $fsize);
readfile($target);
exit;
