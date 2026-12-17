<?php
declare(strict_types=1);

/**
 * Storefront Self-Learning AI Robot Brain API
 * - ทำงานภายใต้ฐานข้อมูลของร้านปัจจุบัน 100% (Main Shop หรือ Tenant Shop ที่ได้รับอนุญาต)
 * - action=search     : ค้นหาสินค้า/หมวดหมู่/ราคา/ภาพรวมจากคลังความรู้ของร้านนี้ + บันทึกสถิติและเรียนรู้คำพ้อง
 * - action=learn_pick : เรียนรู้ทันทีเมื่อลูกค้ากดเลือกสินค้าจากคำแนะนำหลังค้นหา
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/ai_robot.php';
require_once __DIR__ . '/includes/ai_robot_brain.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (!ai_robot_is_allowed()) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'ฟีเจอร์หุ่นยนต์เอไอยังไม่ได้รับอนุญาตสำหรับร้านนี้'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = trim((string) ($_GET['action'] ?? ($_POST['action'] ?? 'search')));
$rawBody = file_get_contents('php://input');
$jsonBody = is_string($rawBody) && $rawBody !== '' ? json_decode($rawBody, true) : null;
if (!is_array($jsonBody)) {
    $jsonBody = [];
}

if ($action === 'search') {
    $q = trim((string) ($jsonBody['q'] ?? ($_POST['q'] ?? ($_GET['q'] ?? ''))));
    if ($q === '' || mb_strlen($q, 'UTF-8') > 160) {
        echo json_encode(['ok' => false, 'mode' => 'empty', 'best' => null, 'matches' => [], 'reply' => ''], JSON_UNESCAPED_UNICODE);
        exit;
    }
    try {
        $res = ai_robot_brain_search($q, true);
        echo json_encode(array_merge(['ok' => true], $res), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'ไม่สามารถค้นหาคลังความรู้ได้ชั่วคราว'], JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if ($action === 'learn_pick') {
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        http_response_code(405);
        echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
        exit;
    }
    $q = trim((string) ($jsonBody['q'] ?? ($_POST['q'] ?? '')));
    $brainId = (int) ($jsonBody['brain_id'] ?? ($_POST['brain_id'] ?? 0));
    if ($q === '' || $brainId <= 0) {
        echo json_encode(['ok' => false, 'learned' => false]);
        exit;
    }
    try {
        $ok = ai_robot_brain_learn_alias($brainId, $q);
        echo json_encode(['ok' => true, 'learned' => $ok], JSON_UNESCAPED_UNICODE);
    } catch (Throwable) {
        echo json_encode(['ok' => false, 'learned' => false]);
    }
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action']);
