<?php
declare(strict_types=1);
/**
 * Admin Contacts & High-Rank Call Appointment API
 * - GET (public): รายชื่อแอดมินที่เปิดแสดงจริงจาก DB + สถานะคำขอนัดโทรของลูกค้า/Guest
 *   - ระดับผู้จัดการ (level <= 60): โทรออนไลน์ทันที / กด tel: ได้เลย
 *   - ระดับสูงกว่าผู้จัดการ (level > 60 เช่น SUPER_ADMIN/OWNER): ต้องส่งคำขอนัดเวลาและรอแอดมินอนุมัติก่อนจึงปลดล็อกการโทร
 * - POST action=request_appointment: ส่งคำขอนัดเวลาโทร (รองรับทั้งสมาชิกและ Guest)
 * - Admin CRUD (GET ?scope=admin, POST admin_create/admin_update/admin_delete):
 *   ตรวจสิทธิ์ can_manage_admin_contacts() ฝั่ง Backend ทุกครั้ง (OWNER หรือผู้ที่ OWNER อนุญาตเท่านั้น)
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/chat_ban_system.php';

$pdo = db();
phone_hub_ensure_schema($pdo);
chat_ban_ensure_schema($pdo);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$scope = (string) ($_GET['scope'] ?? '');

function format_contact_row(array $r, ?array $approvedReq, bool $forAdmin = false, array $busyInfo = [], array $ratingMap = []): array
{
    $level = (int) ($r['live_level'] ?? $r['role_level'] ?? 60);
    $requiresAppt = $level > 60;
    $canCallNow = !$requiresAppt || $approvedReq !== null;
    $rawPhone = (string) $r['phone_number'];
    $maskedPhone = preg_replace('/(\d{3})\d+(\d{2})/', '$1-xxx-xx$2', preg_replace('/[^0-9+]/', '', $rawPhone)) ?: $rawPhone;
    $cid = (int) $r['id'];
    $aid = $r['admin_id'] !== null ? (int) $r['admin_id'] : null;
    $isBusy = !empty($busyInfo['contacts'][$cid]) || ($aid !== null && !empty($busyInfo['admins'][$aid]));
    $rat = $ratingMap[$cid] ?? null;

    return [
        'id' => $cid,
        'admin_id' => $aid,
        'display_name' => (string) $r['display_name'],
        'phone_number' => ($forAdmin || $canCallNow) ? $rawPhone : $maskedPhone,
        'phone_visible' => ($forAdmin || $canCallNow),
        'role_label' => (string) $r['role_label'],
        'role_code' => (string) ($r['role_code'] ?? ($level >= 100 ? 'OWNER' : ($level >= 80 ? 'SUPER_ADMIN' : ($level >= 60 ? 'MANAGER' : 'SUPPORT')))),
        'role_name' => (string) ($r['role_name'] ?? ($level >= 100 ? 'เจ้าของร้าน' : ($level >= 80 ? 'ผู้ดูแลสูงสุด' : ($level >= 60 ? 'ผู้จัดการ' : 'ฝ่ายสนับสนุน')))),
        'role_level' => $level,
        'requires_appointment' => $requiresAppt,
        'can_call_now' => $canCallNow,
        'is_active' => (int) $r['is_active'] === 1,
        'is_online' => (int) $r['is_online'] === 1,
        'is_busy' => $isBusy,
        'allow_web_call' => (int) $r['allow_web_call'] === 1,
        'sort_order' => (int) $r['sort_order'],
        'avg_rating' => $rat ? round((float) $rat['avg'], 1) : null,
        'rating_count' => $rat ? (int) $rat['cnt'] : 0,
        'approved_request' => $approvedReq,
    ];
}

if ($method === 'GET' && $scope === 'admin') {
    $admin = admin_user();
    if (!$admin) {
        phone_hub_json(['ok' => false, 'error' => 'auth'], 401);
    }
    if (!can_manage_admin_contacts($admin)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'เฉพาะเจ้าของร้านหรือผู้ที่ได้รับอนุญาตเท่านั้น'], 403);
    }
    $csrf = csrf_token();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $rows = $pdo->query("SELECT c.*, r.code AS role_code, r.name AS role_name, COALESCE(r.level, c.role_level) AS live_level
                         FROM admin_contacts c
                         LEFT JOIN admins a ON a.id = c.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         ORDER BY c.sort_order ASC, c.id ASC")->fetchAll();
    $list = array_map(static fn ($r) => format_contact_row($r, null, true), $rows);
    phone_hub_json(['ok' => true, 'csrf' => $csrf, 'contacts' => $list]);
}

if ($method === 'GET') {
    $customer = customer_user();
    $admin = admin_user();
    $csrf = csrf_token();
    $guestToken = phone_hub_guest_token(false);
    $deviceToken = chat_ban_device_token(false);
    $sessionKey = chat_ban_current_session_key();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $activeBan = chat_ban_resolve_active($pdo, $customer, $sessionKey, $deviceToken, chat_ban_client_ip());
    $appealState = $activeBan ? chat_ban_customer_appeal_status($pdo, $activeBan, $customer, $deviceToken, $guestToken) : null;

    $myRequests = [];
    $approvedByContact = [];
    if ($customer || $guestToken !== '') {
        if ($customer && $guestToken !== '') {
            $rq = $pdo->prepare("SELECT r.*, c.display_name AS contact_name
                                 FROM admin_call_requests r
                                 JOIN admin_contacts c ON c.id = r.contact_id
                                 WHERE r.customer_account_id = ? OR r.guest_token = ?
                                 ORDER BY r.id DESC LIMIT 20");
            $rq->execute([(int) $customer['id'], $guestToken]);
        } elseif ($customer) {
            $rq = $pdo->prepare("SELECT r.*, c.display_name AS contact_name
                                 FROM admin_call_requests r
                                 JOIN admin_contacts c ON c.id = r.contact_id
                                 WHERE r.customer_account_id = ?
                                 ORDER BY r.id DESC LIMIT 20");
            $rq->execute([(int) $customer['id']]);
        } else {
            $rq = $pdo->prepare("SELECT r.*, c.display_name AS contact_name
                                 FROM admin_call_requests r
                                 JOIN admin_contacts c ON c.id = r.contact_id
                                 WHERE r.guest_token = ?
                                 ORDER BY r.id DESC LIMIT 20");
            $rq->execute([$guestToken]);
        }
        foreach ($rq->fetchAll() as $row) {
            $item = [
                'id' => (int) $row['id'],
                'contact_id' => (int) $row['contact_id'],
                'contact_name' => (string) $row['contact_name'],
                'requester_name' => (string) $row['requester_name'],
                'requester_phone' => (string) $row['requester_phone'],
                'topic' => (string) $row['topic'],
                'preferred_at' => (string) $row['preferred_at'],
                'status' => (string) $row['status'],
                'admin_note' => (string) ($row['admin_note'] ?? ''),
                'created_at' => (string) $row['created_at'],
            ];
            $myRequests[] = $item;
            if ($item['status'] === 'approved' && !isset($approvedByContact[$item['contact_id']])) {
                $approvedByContact[$item['contact_id']] = $item;
            }
        }
    }

    /* ตรวจสถานะติดสายจริงของแต่ละแอดมิน + คะแนนประเมิน */
    try {
        $pdo->exec("UPDATE admin_voice_calls SET status = 'missed', ended_by = 'system', ended_at = NOW() WHERE status = 'ringing' AND created_at < DATE_SUB(NOW(), INTERVAL 75 SECOND)");
        $pdo->exec("UPDATE admin_voice_calls SET status = 'ended', ended_by = 'system', ended_at = NOW() WHERE status = 'queued' AND updated_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)");
    } catch (Throwable) {
    }
    $busyInfo = ['contacts' => [], 'admins' => []];
    foreach ($pdo->query("SELECT contact_id, target_admin_id, answered_by FROM admin_voice_calls WHERE status IN ('ringing','active')") as $bc) {
        $busyInfo['contacts'][(int) $bc['contact_id']] = true;
        if (!empty($bc['target_admin_id'])) { $busyInfo['admins'][(int) $bc['target_admin_id']] = true; }
        if (!empty($bc['answered_by'])) { $busyInfo['admins'][(int) $bc['answered_by']] = true; }
    }
    $ratingMap = [];
    try {
        foreach ($pdo->query('SELECT contact_id, AVG(stars) AS avg_s, COUNT(*) AS cnt FROM admin_call_ratings GROUP BY contact_id') as $rt) {
            $ratingMap[(int) $rt['contact_id']] = ['avg' => (float) $rt['avg_s'], 'cnt' => (int) $rt['cnt']];
        }
    } catch (Throwable) {
    }
    $queuedCount = (int) $pdo->query("SELECT COUNT(*) FROM admin_voice_calls WHERE status = 'queued'")->fetchColumn();

    $rows = $pdo->query("SELECT c.*, r.code AS role_code, r.name AS role_name, COALESCE(r.level, c.role_level) AS live_level
                         FROM admin_contacts c
                         LEFT JOIN admins a ON a.id = c.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE c.is_active = 1
                         ORDER BY live_level ASC, c.sort_order ASC, c.id ASC")->fetchAll();
    $contacts = [];
    $hasFreeDirect = false;
    foreach ($rows as $r) {
        $cid = (int) $r['id'];
        $item = format_contact_row($r, $approvedByContact[$cid] ?? null, false, $busyInfo, $ratingMap);
        // หากลูกค้าถูกระงับแชท ห้ามเปิดปุ่มโทรทันทีทุกกรณี ต้องผ่านคำร้องและช่วงเวลาอนุมัติเท่านั้น
        if ($activeBan !== null) {
            $item['can_call_now'] = false;
            $item['phone_visible'] = false;
            $item['phone_number'] = preg_replace('/(\d{3})\d+(\d{2})/', '$1-xxx-xx$2', preg_replace('/[^0-9+]/', '', (string) $r['phone_number'])) ?: '***';
            $item['banned_locked'] = true;
        }
        if (!$item['requires_appointment'] && $item['is_online'] && $item['allow_web_call'] && !$item['is_busy'] && $activeBan === null) {
            $hasFreeDirect = true;
        }
        $contacts[] = $item;
    }

    phone_hub_json([
        'ok' => true,
        'csrf' => $csrf,
        'can_manage' => false,
        'manage_url' => null,
        'has_free_direct' => $hasFreeDirect,
        'queued_calls' => $queuedCount,
        'chat_banned' => $activeBan !== null,
        'ban' => chat_ban_public_payload($activeBan),
        'appeal_state' => $appealState,
        'contacts' => $contacts,
        'my_requests' => $myRequests,
    ]);
}

$body = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? phone_hub_read_json() : $_POST;
phone_hub_csrf_verify($body);
$action = (string) ($body['action'] ?? '');

/* ---------- ลูกค้า/Guest ส่งคำขอนัดเวลาโทรหาแอดมินระดับสูง (>60) ---------- */
if ($action === 'request_appointment') {
    if (!phone_hub_rate_limit('call_req', 8)) {
        phone_hub_json(['ok' => false, 'error' => 'rate_limit', 'message' => 'ส่งคำขอถี่เกินไป กรุณารอสักครู่'], 429);
    }
    $contactId = (int) ($body['contact_id'] ?? 0);
    $st = $pdo->prepare("SELECT c.*, COALESCE(r.level, c.role_level) AS live_level
                         FROM admin_contacts c
                         LEFT JOIN admins a ON a.id = c.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE c.id = ? AND c.is_active = 1 LIMIT 1");
    $st->execute([$contactId]);
    $contact = $st->fetch();
    if (!$contact) {
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบรายชื่อแอดมินนี้'], 404);
    }

    $customer = customer_user();
    $guestToken = $customer ? phone_hub_guest_token(false) : phone_hub_guest_token(true);
    $name = trim((string) ($body['requester_name'] ?? ($customer['display_name'] ?? '')));
    $phone = trim((string) ($body['requester_phone'] ?? ($customer['phone'] ?? '')));
    $topic = trim((string) ($body['topic'] ?? ''));
    $prefRaw = trim((string) ($body['preferred_at'] ?? ''));

    if ($name === '' || mb_strlen($name) > 120) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_name', 'message' => 'กรุณากรอกชื่อผู้ติดต่อ'], 422);
    }
    if (!phone_hub_valid_phone($phone)) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_phone', 'message' => 'กรุณากรอกเบอร์โทรศัพท์ที่ถูกต้อง'], 422);
    }
    if ($topic === '' || mb_strlen($topic) > 255) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_topic', 'message' => 'กรุณาระบุเรื่องที่ต้องการติดต่อ'], 422);
    }
    $ts = strtotime(str_replace('T', ' ', $prefRaw));
    if ($ts === false || $ts < time() - 300) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_time', 'message' => 'กรุณาเลือกวันและเวลานัดหมายให้ถูกต้อง'], 422);
    }
    $preferredAt = date('Y-m-d H:i:s', $ts);

    $pdo->prepare('INSERT INTO admin_call_requests (contact_id, target_admin_id, customer_account_id, guest_token, requester_name, requester_phone, topic, preferred_at, status)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, "pending")')
        ->execute([
            $contactId,
            $contact['admin_id'] !== null ? (int) $contact['admin_id'] : null,
            $customer ? (int) $customer['id'] : null,
            $guestToken !== '' ? $guestToken : null,
            $name,
            $phone,
            $topic,
            $preferredAt,
        ]);
    $reqId = (int) $pdo->lastInsertId();

    notify_push('call_request', 0, 'APPT-' . $reqId, 'คำขอนัดโทรหา ' . (string) $contact['display_name'], [
        'request_id' => $reqId,
        'contact_id' => $contactId,
        'contact_name' => (string) $contact['display_name'],
        'target_admin_id' => $contact['admin_id'] !== null ? (int) $contact['admin_id'] : null,
        'customer' => $name,
        'preferred_at' => $preferredAt,
        'topic' => $topic,
    ]);

    phone_hub_json([
        'ok' => true,
        'message' => 'ส่งคำขอนัดหมายเรียบร้อยแล้ว รอการอนุมัติจากผู้ดูแล',
        'request_id' => $reqId,
        'preferred_at' => $preferredAt,
    ]);
}

/* ---------- ฝั่งแอดมินเท่านั้น (ตรวจสิทธิ์ Backend ทุกคำสั่ง) ---------- */
$admin = admin_user();
if (!$admin) {
    phone_hub_json(['ok' => false, 'error' => 'auth', 'message' => 'ต้องเข้าสู่ระบบแอดมิน'], 401);
}

if ($action === 'toggle_online') {
    $id = (int) ($body['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM admin_contacts WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $c = $st->fetch();
    if (!$c) {
        phone_hub_json(['ok' => false, 'error' => 'not_found'], 404);
    }
    $isOwnerSelf = $c['admin_id'] !== null && (int) $c['admin_id'] === (int) $admin['id'];
    if (!$isOwnerSelf && !can_manage_admin_contacts($admin)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'ไม่มีสิทธิ์เปลี่ยนสถานะรายชื่อนี้'], 403);
    }
    $next = isset($body['is_online']) ? ((int) $body['is_online'] ? 1 : 0) : ((int) $c['is_online'] ? 0 : 1);
    $pdo->prepare('UPDATE admin_contacts SET is_online = ?, updated_by = ?, updated_at = NOW() WHERE id = ?')
        ->execute([$next, (int) $admin['id'], $id]);
    phone_hub_json(['ok' => true, 'id' => $id, 'is_online' => $next === 1]);
}

if ($action === 'review_request') {
    $reqId = (int) ($body['request_id'] ?? 0);
    $decision = (string) ($body['decision'] ?? '');
    $note = trim((string) ($body['admin_note'] ?? ''));
    if (!in_array($decision, ['approved', 'rejected', 'completed'], true)) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_decision'], 422);
    }
    $st = $pdo->prepare('SELECT r.*, c.display_name AS contact_name FROM admin_call_requests r JOIN admin_contacts c ON c.id = r.contact_id WHERE r.id = ? LIMIT 1');
    $st->execute([$reqId]);
    $req = $st->fetch();
    if (!$req) {
        phone_hub_json(['ok' => false, 'error' => 'not_found'], 404);
    }
    $isTarget = $req['target_admin_id'] !== null && (int) $req['target_admin_id'] === (int) $admin['id'];
    if (!$isTarget && !can_manage_admin_contacts($admin)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'ไม่มีสิทธิ์อนุมัติคำขอนัดนี้'], 403);
    }
    $pdo->prepare('UPDATE admin_call_requests SET status = ?, admin_note = ?, decided_by = ?, decided_at = NOW() WHERE id = ?')
        ->execute([$decision, mb_substr($note, 0, 255), (int) $admin['id'], $reqId]);
    if (!empty($req['customer_account_id'])) {
        $label = $decision === 'approved' ? 'อนุมัติคำขอนัดโทรแล้ว — สามารถกดโทรได้ทันที' : ($decision === 'rejected' ? 'คำขอนัดโทรไม่ผ่าน' : 'การนัดโทรเสร็จสิ้นแล้ว');
        customer_notify($pdo, (int) $req['customer_account_id'], 'call_request_' . $decision, $label,
            'ติดต่อ: ' . (string) $req['contact_name'] . ' · เวลานัด ' . (string) $req['preferred_at'] . ($note !== '' ? ' · ' . $note : ''));
    }
    log_activity('review_call_request', 'call_request', $reqId, $decision . ' | ' . $req['contact_name'], ['status' => $req['status']], ['status' => $decision, 'note' => $note]);
    phone_hub_json(['ok' => true, 'request_id' => $reqId, 'status' => $decision]);
}

if (!can_manage_admin_contacts($admin)) {
    phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'เฉพาะเจ้าของร้านหรือผู้ที่ได้รับอนุญาตเท่านั้นจึงจัดการรายชื่อแอดมินได้'], 403);
}

if ($action === 'admin_create') {
    $name = trim((string) ($body['display_name'] ?? ''));
    $phone = trim((string) ($body['phone_number'] ?? ''));
    $roleLabel = trim((string) ($body['role_label'] ?? ''));
    $adminId = isset($body['admin_id']) && (int) $body['admin_id'] > 0 ? (int) $body['admin_id'] : null;
    $roleLevel = max(10, min(100, (int) ($body['role_level'] ?? 60)));
    if ($adminId) {
        $rl = $pdo->prepare('SELECT r.level FROM admins a JOIN admin_roles r ON r.id = a.role_id WHERE a.id = ? LIMIT 1');
        $rl->execute([$adminId]);
        $foundLvl = $rl->fetchColumn();
        if ($foundLvl !== false) {
            $roleLevel = (int) $foundLvl;
        }
    }
    if ($name === '' || !phone_hub_valid_phone($phone)) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_input', 'message' => 'กรุณากรอกชื่อและเบอร์โทรศัพท์ให้ถูกต้อง'], 422);
    }
    $sortOrder = (int) ($body['sort_order'] ?? 50);
    $allowWeb = isset($body['allow_web_call']) ? ((int) $body['allow_web_call'] ? 1 : 0) : 1;
    $pdo->prepare('INSERT INTO admin_contacts (admin_id, display_name, phone_number, role_label, role_level, is_active, is_online, allow_web_call, sort_order, updated_by)
                   VALUES (?, ?, ?, ?, ?, 1, 1, ?, ?, ?)')
        ->execute([$adminId, mb_substr($name, 0, 120), mb_substr($phone, 0, 40), mb_substr($roleLabel, 0, 120), $roleLevel, $allowWeb, $sortOrder, (int) $admin['id']]);
    $newId = (int) $pdo->lastInsertId();
    log_activity('create_admin_contact', 'admin_contact', $newId, $name . ' | ' . $phone, null, ['display_name' => $name, 'phone_number' => $phone, 'role_level' => $roleLevel]);
    phone_hub_json(['ok' => true, 'id' => $newId]);
}

if ($action === 'admin_update') {
    $id = (int) ($body['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM admin_contacts WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $old = $st->fetch();
    if (!$old) {
        phone_hub_json(['ok' => false, 'error' => 'not_found'], 404);
    }
    $name = trim((string) ($body['display_name'] ?? $old['display_name']));
    $phone = trim((string) ($body['phone_number'] ?? $old['phone_number']));
    $roleLabel = trim((string) ($body['role_label'] ?? $old['role_label']));
    $adminId = array_key_exists('admin_id', $body) ? ((int) $body['admin_id'] > 0 ? (int) $body['admin_id'] : null) : ($old['admin_id'] !== null ? (int) $old['admin_id'] : null);
    $roleLevel = max(10, min(100, (int) ($body['role_level'] ?? $old['role_level'])));
    if ($adminId) {
        $rl = $pdo->prepare('SELECT r.level FROM admins a JOIN admin_roles r ON r.id = a.role_id WHERE a.id = ? LIMIT 1');
        $rl->execute([$adminId]);
        $foundLvl = $rl->fetchColumn();
        if ($foundLvl !== false) {
            $roleLevel = (int) $foundLvl;
        }
    }
    if ($name === '' || !phone_hub_valid_phone($phone)) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_input', 'message' => 'กรุณากรอกชื่อและเบอร์โทรศัพท์ให้ถูกต้อง'], 422);
    }
    $isActive = array_key_exists('is_active', $body) ? ((int) $body['is_active'] ? 1 : 0) : (int) $old['is_active'];
    $isOnline = array_key_exists('is_online', $body) ? ((int) $body['is_online'] ? 1 : 0) : (int) $old['is_online'];
    $allowWeb = array_key_exists('allow_web_call', $body) ? ((int) $body['allow_web_call'] ? 1 : 0) : (int) $old['allow_web_call'];
    $sortOrder = array_key_exists('sort_order', $body) ? (int) $body['sort_order'] : (int) $old['sort_order'];

    $pdo->prepare('UPDATE admin_contacts SET admin_id=?, display_name=?, phone_number=?, role_label=?, role_level=?, is_active=?, is_online=?, allow_web_call=?, sort_order=?, updated_by=?, updated_at=NOW() WHERE id=?')
        ->execute([$adminId, mb_substr($name, 0, 120), mb_substr($phone, 0, 40), mb_substr($roleLabel, 0, 120), $roleLevel, $isActive, $isOnline, $allowWeb, $sortOrder, (int) $admin['id'], $id]);
    log_activity('update_admin_contact', 'admin_contact', $id, $name . ' | ' . $phone, $old, ['display_name' => $name, 'phone_number' => $phone, 'is_active' => $isActive]);
    phone_hub_json(['ok' => true, 'id' => $id]);
}

if ($action === 'admin_delete') {
    $id = (int) ($body['id'] ?? 0);
    $st = $pdo->prepare('SELECT * FROM admin_contacts WHERE id = ? LIMIT 1');
    $st->execute([$id]);
    $old = $st->fetch();
    if (!$old) {
        phone_hub_json(['ok' => false, 'error' => 'not_found'], 404);
    }
    $pdo->prepare('UPDATE admin_contacts SET is_active = 0, updated_by = ?, updated_at = NOW() WHERE id = ?')
        ->execute([(int) $admin['id'], $id]);
    log_activity('deactivate_admin_contact', 'admin_contact', $id, $old['display_name'], $old, ['is_active' => 0]);
    phone_hub_json(['ok' => true, 'id' => $id]);
}

phone_hub_json(['ok' => false, 'error' => 'bad_action'], 400);
