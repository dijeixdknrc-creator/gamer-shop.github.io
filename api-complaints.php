<?php
declare(strict_types=1);

/**
 * Customer Complaint API (ใช้โดยแชทบอท Phone UI และหน้าเว็บ)
 * - GET: ดึงหมวดหมู่ รายชื่อแอดมิน ออเดอร์ของสมาชิก และประวัติเรื่องร้องเรียนของผู้ใช้นี้
 * - POST: ส่งเรื่องร้องเรียนใหม่ (+ แนบรูปหลักฐานได้) และซิงก์เข้าแชท/ฐานข้อมูลเดิมทันที
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/complaints.php';

$pdo = db();
complaint_ensure_schema($pdo);
$customer = customer_user();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function complaint_format_list(array $rows): array
{
    $out = [];
    foreach ($rows as $r) {
        $sm = complaint_status_meta((string) $r['status']);
        $out[] = [
            'id'                => (int) $r['id'],
            'complaint_code'    => (string) $r['complaint_code'],
            'category'          => (string) $r['category'],
            'priority'          => (string) $r['priority'],
            'subject'           => (string) $r['subject'],
            'detail'            => (string) $r['detail'],
            'order_no'          => (string) ($r['order_no'] ?? ''),
            'target_admin_name' => (string) ($r['target_admin_name'] ?? ''),
            'evidence_url'      => !empty($r['evidence_image']) ? media_url((string) $r['evidence_image']) : null,
            'status'            => (string) $r['status'],
            'status_label'      => $sm['label'],
            'status_icon'       => $sm['icon'],
            'admin_reply'       => (string) ($r['admin_reply'] ?? ''),
            'resolved_by_name'  => (string) ($r['resolved_by_name'] ?? ''),
            'created_at'        => date('d/m/Y H:i', strtotime((string) $r['created_at'])),
        ];
    }
    return $out;
}

if ($method === 'GET') {
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $admins = [];
    try {
        $admins = $pdo->query(
            'SELECT a.id, a.display_name, r.name AS role_name
             FROM admins a
             LEFT JOIN admin_roles r ON r.id = a.role_id
             WHERE a.is_active = 1
             ORDER BY a.id ASC LIMIT 40'
        )->fetchAll();
    } catch (Throwable) {
    }

    $myOrders = [];
    if ($customer) {
        try {
            $ost = $pdo->prepare(
                'SELECT o.id, o.order_no, o.product_name, o.total
                 FROM customer_order_links l
                 JOIN orders o ON o.id = l.order_id
                 WHERE l.account_id = ?
                 ORDER BY o.id DESC LIMIT 25'
            );
            $ost->execute([(int) $customer['id']]);
            $myOrders = $ost->fetchAll();
        } catch (Throwable) {
        }
    }

    phone_hub_json([
        'ok'         => true,
        'categories' => array_values(complaint_categories()),
        'admins'     => array_map(static fn ($a) => [
            'id'    => (int) $a['id'],
            'label' => trim((string) $a['display_name']) . (!empty($a['role_name']) && $a['role_name'] !== $a['display_name'] ? ' (' . $a['role_name'] . ')' : ''),
        ], $admins),
        'my_orders'  => array_map(static fn ($o) => [
            'order_no' => (string) $o['order_no'],
            'label'    => (string) $o['order_no'] . ' · ' . (string) $o['product_name'] . ' (' . money($o['total']) . ')',
        ], $myOrders),
        'customer'   => $customer ? [
            'display_name' => (string) $customer['display_name'],
            'phone'        => (string) $customer['phone'],
        ] : null,
        'complaints' => complaint_format_list(complaint_list_for_caller($pdo, $customer)),
    ]);
}

if ($method === 'POST') {
    $isJson = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false;
    $body = $isJson ? phone_hub_read_json() : $_POST;
    phone_hub_csrf_verify($body);

    if (!phone_hub_rate_limit('complaint_submit', 8)) {
        phone_hub_json(['ok' => false, 'message' => 'ส่งเรื่องร้องเรียนถี่เกินไป กรุณารอสักครู่แล้วลองใหม่'], 429);
    }

    $res = complaint_submit($pdo, $customer, $body, $_FILES['evidence'] ?? null);
    if (empty($res['ok'])) {
        phone_hub_json($res, 422);
    }
    $res['complaints'] = complaint_format_list(complaint_list_for_caller($pdo, $customer));
    phone_hub_json($res, 200);
}

phone_hub_json(['ok' => false, 'message' => 'Method not allowed'], 405);
