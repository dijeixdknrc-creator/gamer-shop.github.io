<?php
declare(strict_types=1);
/**
 * Real-Time Online Voice Call API (WebRTC + HTTPS Audio Relay + Multi-call + Auto-routing + Queue + Rating)
 * - รองรับหลายสายพร้อมกัน (แอดมินคนละบัญชีคุยแยกกันได้)
 * - ตรวจสถานะติดสาย (busy): ถ้าระดับผู้จัดการ (<=60) ติดสาย/ออฟไลน์ จะสลับสายอัตโนมัติไปยังแอดมินระดับเดียวกันที่ว่างและออนไลน์อยู่
 * - ถ้าสายเต็มทั้งหมด -> เข้าคิวรอสาย (status='queued') และเลื่อนคิวโทรเข้าอัตโนมัติทันทีที่แอดมินว่าง
 * - บันทึก ended_by ('caller'/'admin'/'system') เพื่อให้ฝั่งแอดมินแจ้ง "ลูกค้าวางสายแล้ว" และปิดอัตโนมัติ
 * - รองรับการให้ดาวประเมินบริการหลังวางสาย (ไม่บังคับ)
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/chat_ban_system.php';

$pdo = db();
phone_hub_ensure_schema($pdo);
chat_ban_ensure_schema($pdo);

function call_cleanup_stale(PDO $pdo): void
{
    try {
        $pdo->exec("UPDATE admin_voice_calls SET status = 'missed', ended_by = 'system', ended_at = NOW() WHERE status = 'ringing' AND created_at < DATE_SUB(NOW(), INTERVAL 75 SECOND)");
        $pdo->exec("UPDATE admin_voice_calls SET status = 'ended', ended_by = 'system', ended_at = NOW() WHERE status = 'queued' AND updated_at < DATE_SUB(NOW(), INTERVAL 45 SECOND)");
        $pdo->exec("DELETE FROM admin_voice_chunks WHERE created_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)");
    } catch (Throwable) {
    }
}

function call_busy_sets(PDO $pdo): array
{
    $contacts = [];
    $admins = [];
    foreach ($pdo->query("SELECT contact_id, target_admin_id, answered_by FROM admin_voice_calls WHERE status IN ('ringing','active')") as $r) {
        $contacts[(int) $r['contact_id']] = true;
        if (!empty($r['target_admin_id'])) { $admins[(int) $r['target_admin_id']] = true; }
        if (!empty($r['answered_by'])) { $admins[(int) $r['answered_by']] = true; }
    }
    return [$contacts, $admins];
}

function call_is_contact_busy(array $contact, array $busyContacts, array $busyAdmins): bool
{
    $cid = (int) $contact['id'];
    $aid = $contact['admin_id'] !== null ? (int) $contact['admin_id'] : null;
    return !empty($busyContacts[$cid]) || ($aid !== null && !empty($busyAdmins[$aid]));
}

function call_find_free_direct_contact(PDO $pdo, ?int $preferId = null): ?array
{
    [$busyContacts, $busyAdmins] = call_busy_sets($pdo);
    $rows = $pdo->query("SELECT c.*, COALESCE(r.level, c.role_level) AS live_level
                         FROM admin_contacts c
                         LEFT JOIN admins a ON a.id = c.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE c.is_active = 1 AND c.is_online = 1 AND c.allow_web_call = 1
                           AND COALESCE(r.level, c.role_level) <= 60
                         ORDER BY c.sort_order ASC, c.id ASC")->fetchAll();
    if ($preferId) {
        foreach ($rows as $r) {
            if ((int) $r['id'] === $preferId && !call_is_contact_busy($r, $busyContacts, $busyAdmins)) {
                return $r;
            }
        }
    }
    foreach ($rows as $r) {
        if (!call_is_contact_busy($r, $busyContacts, $busyAdmins)) {
            return $r;
        }
    }
    return null;
}

/** เลื่อนสายที่รอคิวอยู่ (queued) ให้เด้งโทรเข้าทันทีเมื่อมีแอดมินว่าง */
function call_promote_queue(PDO $pdo): void
{
    try {
        $queued = $pdo->query("SELECT v.*, COALESCE(r.level, c.role_level) AS live_level, c.display_name AS c_name, c.is_online AS c_online, c.allow_web_call AS c_allow, c.admin_id AS c_admin
                               FROM admin_voice_calls v
                               JOIN admin_contacts c ON c.id = v.contact_id
                               LEFT JOIN admins a ON a.id = c.admin_id
                               LEFT JOIN admin_roles r ON r.id = a.role_id
                               WHERE v.status = 'queued'
                               ORDER BY v.id ASC LIMIT 10")->fetchAll();
        if (!$queued) {
            return;
        }
        foreach ($queued as $q) {
            [$busyContacts, $busyAdmins] = call_busy_sets($pdo);
            $lvl = (int) $q['live_level'];
            $chosen = null;
            if ($lvl > 60) {
                $targetRow = ['id' => (int) $q['contact_id'], 'admin_id' => $q['c_admin'], 'display_name' => (string) $q['c_name']];
                if ((int) $q['c_online'] === 1 && (int) $q['c_allow'] === 1 && !call_is_contact_busy($targetRow, $busyContacts, $busyAdmins)) {
                    $chosen = $targetRow;
                }
            } else {
                $chosen = call_find_free_direct_contact($pdo, (int) $q['contact_id']);
            }
            if (!$chosen) {
                continue;
            }
            $upd = $pdo->prepare('UPDATE admin_voice_calls SET status = "ringing", contact_id = ?, target_admin_id = ?, created_at = NOW(), updated_at = NOW() WHERE id = ? AND status = "queued"');
            $upd->execute([
                (int) $chosen['id'],
                $chosen['admin_id'] !== null ? (int) $chosen['admin_id'] : null,
                (int) $q['id'],
            ]);
            if ($upd->rowCount() > 0) {
                $qCat = (string) ($q['call_category'] ?? 'normal');
                $qTitle = $qCat === 'ip_banned'
                    ? (CHAT_IP_BAN_CALL_TITLE . ' — ' . (string) $q['caller_name'])
                    : ($qCat === 'banned_chat'
                        ? ('สายจากคิว (คำร้องผู้ถูกระงับแชท): ' . (string) $q['caller_name'])
                        : ('สายจากคิวรอสาย: ' . (string) $q['caller_name']));
                notify_push('incoming_call', 0, 'CALL-' . (int) $q['id'], $qTitle, [
                    'call_key' => (string) $q['call_key'],
                    'call_id' => (int) $q['id'],
                    'call_category' => $qCat,
                    'special_header' => $qCat === 'ip_banned' ? CHAT_IP_BAN_CALL_TITLE : null,
                    'contact_id' => (int) $chosen['id'],
                    'contact_name' => (string) $chosen['display_name'],
                    'target_admin_id' => $chosen['admin_id'] !== null ? (int) $chosen['admin_id'] : null,
                    'customer' => (string) $q['caller_name'],
                    'caller_phone' => (string) ($q['caller_phone'] ?? ''),
                ]);
            }
        }
    } catch (Throwable) {
    }
}

function call_queue_position(PDO $pdo, int $callId): int
{
    $st = $pdo->prepare('SELECT COUNT(*) FROM admin_voice_calls WHERE status = "queued" AND id <= ?');
    $st->execute([$callId]);
    return max(1, (int) $st->fetchColumn());
}

call_cleanup_stale($pdo);
call_promote_queue($pdo);

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

function call_support_cookie_key(): string
{
    $cName = (defined('TENANT_MODE') && TENANT_MODE) ? ('support_chat_key_t' . TENANT_ID) : 'support_chat_key';
    $key = trim((string) ($_COOKIE[$cName] ?? ''));
    return preg_match('/^[a-f0-9]{32}$/', $key) ? $key : '';
}

function call_format_admin_name(?string $displayName, ?string $roleName = null): string
{
    $dn = trim((string) ($displayName ?? ''));
    $rn = trim((string) ($roleName ?? ''));
    if ($dn === '' && $rn === '') {
        return 'เจ้าหน้าที่ร้าน';
    }
    if ($dn === '') {
        return $rn;
    }
    if ($rn === '' || mb_strtolower($dn) === mb_strtolower($rn)) {
        return $dn;
    }
    return $dn . ' (' . $rn . ')';
}

/* ---------- Customer ตรวจสายโทรเข้าจากแอดมิน (เฉพาะ direction='outbound') ---------- */
if ($method === 'GET' && (string) ($_GET['action'] ?? '') === 'customer_incoming') {
    $customer = customer_user();
    $supportKey = call_support_cookie_key();
    $csrf = csrf_token();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    if (!$customer && $supportKey === '') {
        phone_hub_json(['ok' => true, 'csrf' => $csrf, 'incoming' => null]);
    }
    $sql = "SELECT v.*, a.display_name AS admin_display_name, r.name AS admin_role_name
            FROM admin_voice_calls v
            LEFT JOIN admins a ON a.id = v.initiated_by_admin_id
            LEFT JOIN admin_roles r ON r.id = a.role_id
            WHERE v.direction = 'outbound' AND v.status = 'ringing' AND (";
    $conds = [];
    $params = [];
    if ($customer) {
        $conds[] = 'v.customer_account_id = ?';
        $params[] = (int) $customer['id'];
    }
    if ($supportKey !== '') {
        $conds[] = 'v.target_support_key = ?';
        $params[] = $supportKey;
    }
    $sql .= implode(' OR ', $conds) . ') ORDER BY v.id DESC LIMIT 1';
    $st = $pdo->prepare($sql);
    $st->execute($params);
    $row = $st->fetch() ?: null;
    if (!$row) {
        phone_hub_json(['ok' => true, 'csrf' => $csrf, 'incoming' => null]);
    }
    $adminLabel = call_format_admin_name($row['admin_display_name'] ?? $row['caller_name'], $row['admin_role_name'] ?? '');
    phone_hub_json([
        'ok' => true,
        'csrf' => $csrf,
        'incoming' => [
            'id' => (int) $row['id'],
            'call_key' => (string) $row['call_key'],
            'direction' => 'outbound',
            'support_session_id' => $row['support_session_id'] !== null ? (int) $row['support_session_id'] : null,
            'admin_name' => $adminLabel,
            'admin_role' => (string) ($row['admin_role_name'] ?? ''),
            'status' => (string) $row['status'],
            'offer_sdp' => (string) ($row['offer_sdp'] ?? ''),
            'created_at' => (string) $row['created_at'],
        ],
    ]);
}

/* ---------- Admin ตรวจสายเรียกเข้าปัจจุบัน (เฉพาะลูกค้าโทรเข้ามา direction='inbound') ---------- */
if ($method === 'GET' && (string) ($_GET['action'] ?? '') === 'admin_incoming') {
    $admin = admin_user();
    if (!$admin) {
        phone_hub_json(['ok' => false, 'error' => 'auth'], 401);
    }
    $csrf = csrf_token();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $aid = (int) $admin['id'];
    $isTop = in_array((string) ($admin['role_code'] ?? ''), ['OWNER', 'SUPER_ADMIN'], true);
    $selectSql = "SELECT v.*, c.display_name AS contact_name, c.role_label,
                         ca.username AS customer_username,
                         cb.ban_scope, cb.ban_mode, cb.status AS ban_status, cb.public_reason AS ban_reason, cb.internal_note AS ban_internal_note,
                         ap.appeal_code, ap.contact_reason AS appeal_reason, ap.approved_start_at, ap.approved_end_at
                  FROM admin_voice_calls v
                  JOIN admin_contacts c ON c.id = v.contact_id
                  LEFT JOIN customer_accounts ca ON ca.id = v.customer_account_id
                  LEFT JOIN chat_bans cb ON cb.id = v.chat_ban_id
                  LEFT JOIN chat_appeals ap ON ap.id = v.chat_appeal_id";
    if ($isTop) {
        $st = $pdo->query($selectSql . " WHERE v.status = 'ringing' AND v.direction = 'inbound' ORDER BY v.id ASC LIMIT 5");
        $calls = $st->fetchAll();
    } else {
        $st = $pdo->prepare($selectSql . " WHERE v.status = 'ringing' AND v.direction = 'inbound' AND (v.target_admin_id = ? OR v.target_admin_id IS NULL) ORDER BY v.id ASC LIMIT 5");
        $st->execute([$aid]);
        $calls = $st->fetchAll();
    }
    $pendingReq = (int) $pdo->query("SELECT COUNT(*) FROM admin_call_requests WHERE status = 'pending'")->fetchColumn();
    $pendingAppeals = (int) $pdo->query("SELECT COUNT(*) FROM chat_appeals WHERE status = 'pending'")->fetchColumn();
    $queuedCount = (int) $pdo->query("SELECT COUNT(*) FROM admin_voice_calls WHERE status = 'queued'")->fetchColumn();
    phone_hub_json([
        'ok' => true,
        'csrf' => $csrf,
        'pending_requests' => $pendingReq,
        'pending_appeals' => $pendingAppeals,
        'queued_calls' => $queuedCount,
        'incoming' => array_map(static function ($r) {
            $cat = (string) ($r['call_category'] ?? 'normal');
            // ยืนยันหัวข้อพิเศษเฉพาะสาย ip_banned ที่มี ban_scope='ip' จริงจาก DB เท่านั้น
            $isIpBanned = ($cat === 'ip_banned' && (string) ($r['ban_scope'] ?? '') === 'ip');
            return [
                'id' => (int) $r['id'],
                'call_key' => (string) $r['call_key'],
                'call_category' => $isIpBanned ? 'ip_banned' : ($cat === 'banned_chat' ? 'banned_chat' : 'normal'),
                'special_header' => $isIpBanned ? CHAT_IP_BAN_CALL_TITLE : null,
                'contact_id' => (int) $r['contact_id'],
                'contact_name' => (string) $r['contact_name'],
                'role_label' => (string) $r['role_label'],
                'target_admin_id' => $r['target_admin_id'] !== null ? (int) $r['target_admin_id'] : null,
                'customer_account_id' => $r['customer_account_id'] !== null ? (int) $r['customer_account_id'] : null,
                'customer_username' => (string) ($r['customer_username'] ?? ''),
                'caller_name' => (string) $r['caller_name'],
                'caller_phone' => (string) ($r['caller_phone'] ?? ''),
                'ban_id' => $r['chat_ban_id'] !== null ? (int) $r['chat_ban_id'] : null,
                'ban_scope' => $r['ban_scope'] ?? null,
                'ban_mode' => $r['ban_mode'] ?? null,
                'ban_status' => $r['ban_status'] ?? null,
                'ban_reason' => (string) ($r['ban_reason'] ?? ''),
                'appeal_code' => (string) ($r['appeal_code'] ?? ''),
                'appeal_reason' => (string) ($r['appeal_reason'] ?? ''),
                'approved_start_at' => $r['approved_start_at'] ?? null,
                'approved_end_at' => $r['approved_end_at'] ?? null,
                'status' => (string) $r['status'],
                'offer_sdp' => (string) ($r['offer_sdp'] ?? ''),
                'created_at' => (string) $r['created_at'],
            ];
        }, $calls),
    ]);
}

$body = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? phone_hub_read_json() : $_POST;
phone_hub_csrf_verify($body);
$action = (string) ($body['action'] ?? '');

function call_find_authorized(PDO $pdo, string $callKey, ?array $customer, string $guestToken, ?array $admin, string $supportKey = ''): ?array
{
    if (!preg_match('/^[a-f0-9]{32}$/', $callKey)) {
        return null;
    }
    $st = $pdo->prepare('SELECT v.*, c.display_name AS contact_name FROM admin_voice_calls v LEFT JOIN admin_contacts c ON c.id = v.contact_id WHERE v.call_key = ? LIMIT 1');
    $st->execute([$callKey]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    if ($admin) {
        return $row;
    }
    if ($customer && (int) ($row['customer_account_id'] ?? 0) === (int) $customer['id']) {
        return $row;
    }
    if ($guestToken !== '' && (string) ($row['guest_token'] ?? '') === $guestToken) {
        return $row;
    }
    if ($supportKey !== '' && (string) ($row['target_support_key'] ?? '') === $supportKey) {
        return $row;
    }
    return null;
}

/* ---------- แอดมิน/เจ้าของร้าน โทรออกหาลูกค้าจากหน้าห้องแชท (เห็นและเริ่มได้เฉพาะฝั่งแอดมินเท่านั้น) ---------- */
if ($action === 'admin_start') {
    $admin = admin_user();
    if (!$admin || !can_access_support($admin)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden', 'message' => 'เฉพาะแอดมินที่มีสิทธิ์ดูแลแชทเท่านั้นที่โทรหาลูกค้าได้'], 403);
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $supportSessionId = max(0, (int) ($body['support_session_id'] ?? 0));
    if ($supportSessionId <= 0) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_session', 'message' => 'ไม่พบห้องแชทที่ต้องการโทร'], 422);
    }
    $sSt = $pdo->prepare('SELECT s.*, ca.display_name AS cust_display_name, ca.username AS cust_username, ca.phone AS cust_phone
                          FROM support_sessions s
                          LEFT JOIN customer_accounts ca ON ca.id = s.customer_account_id
                          WHERE s.id = ? LIMIT 1');
    $sSt->execute([$supportSessionId]);
    $sess = $sSt->fetch();
    if (!$sess) {
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบบทสนทนานี้ในระบบ'], 404);
    }
    if (empty($sess['customer_account_id']) && empty($sess['public_key'])) {
        phone_hub_json(['ok' => false, 'error' => 'unreachable', 'message' => 'ไม่พบช่องทางเชื่อมต่อของลูกค้าในห้องแชทนี้'], 422);
    }
    $offerSdp = (string) ($body['offer_sdp'] ?? '');
    if (strlen($offerSdp) > 65000) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_sdp'], 422);
    }

    /* เคลียร์สายค้างเก่าของห้องแชทนี้ก่อนเริ่มโทรใหม่ */
    $pdo->prepare("UPDATE admin_voice_calls SET status = 'ended', ended_by = 'admin', ended_at = NOW() WHERE direction = 'outbound' AND support_session_id = ? AND status = 'ringing'")
        ->execute([$supportSessionId]);

    /* ผูก contact_id ถ้ามี (หรือปล่อย NULL ได้) */
    $cSt = $pdo->prepare('SELECT id FROM admin_contacts WHERE admin_id = ? LIMIT 1');
    $cSt->execute([(int) $admin['id']]);
    $contactIdVal = $cSt->fetchColumn();
    $contactIdNullable = $contactIdVal !== false ? (int) $contactIdVal : null;

    $adminLabel = call_format_admin_name($admin['display_name'] ?? '', $admin['role_name'] ?? '');
    $custName = !empty($sess['cust_display_name'])
        ? (string) $sess['cust_display_name']
        : (!empty($sess['visitor_name']) ? (string) $sess['visitor_name'] : ('บทสนทนา #' . $supportSessionId));
    $callKey = bin2hex(random_bytes(16));

    $pdo->prepare('INSERT INTO admin_voice_calls (call_key, direction, contact_id, target_admin_id, support_session_id, initiated_by_admin_id, customer_account_id, target_support_key, caller_name, caller_phone, status, offer_sdp, caller_ice, callee_ice)
                   VALUES (?, "outbound", ?, ?, ?, ?, ?, ?, ?, ?, "ringing", ?, "[]", "[]")')
        ->execute([
            $callKey,
            $contactIdNullable,
            (int) $admin['id'],
            $supportSessionId,
            (int) $admin['id'],
            !empty($sess['customer_account_id']) ? (int) $sess['customer_account_id'] : null,
            !empty($sess['public_key']) ? (string) $sess['public_key'] : null,
            mb_substr($adminLabel, 0, 120),
            mb_substr((string) ($sess['cust_phone'] ?: $sess['visitor_phone'] ?: ''), 0, 40),
            $offerSdp,
        ]);
    $callId = (int) $pdo->lastInsertId();
    log_activity('admin_outbound_call', 'support_chat', $supportSessionId, 'โทรออกหาลูกค้า ' . $custName . ' (Call #' . $callId . ')');

    phone_hub_json([
        'ok' => true,
        'call_id' => $callId,
        'call_key' => $callKey,
        'direction' => 'outbound',
        'status' => 'ringing',
        'customer_name' => $custName,
        'admin_name' => $adminLabel,
    ]);
}

/* ---------- เริ่มโทรออนไลน์ (รองรับหลายสาย + สลับแอดมินว่างอัตโนมัติ + รอสายเมื่อเต็ม) ---------- */
if ($action === 'start') {
    if (!phone_hub_rate_limit('voice_call', 15)) {
        phone_hub_json(['ok' => false, 'error' => 'rate_limit', 'message' => 'กดโทรถี่เกินไป กรุณารอสักครู่'], 429);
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
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบรายชื่อแอดมิน'], 404);
    }
    if ((int) $contact['allow_web_call'] !== 1) {
        phone_hub_json(['ok' => false, 'error' => 'call_disabled', 'message' => 'แอดมินท่านนี้ปิดการโทรออนไลน์ชั่วคราว'], 403);
    }

    $customer = customer_user();
    $guestToken = $customer ? phone_hub_guest_token(false) : phone_hub_guest_token(true);
    $deviceToken = chat_ban_device_token(false);
    $sessionKey = chat_ban_current_session_key();
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_write_close();
    }
    $level = (int) $contact['live_level'];
    $callRequestId = null;
    $callCategory = 'normal';
    $chatBanId = null;
    $chatAppealId = null;
    $chatPermId = null;
    $banScopeLive = null;

    /* ตรวจสถานะการระงับแชทจาก Server DB ทุกครั้ง (Section 5 & 11.4):
       หากถูกระงับ ห้ามโทรทันทีแม้เป็นระดับผู้จัดการ ต้องมีสิทธิ์ chat_contact_permissions ที่อนุมัติแล้วและอยู่ในช่วงเวลาเท่านั้น! */
    $activeBan = chat_ban_resolve_active($pdo, $customer, $sessionKey, $deviceToken, chat_ban_client_ip());
    if ($activeBan !== null) {
        $permToken = trim((string) ($body['permission_token'] ?? ''));
        $permCheck = chat_ban_verify_call_permission($pdo, $activeBan, $customer, $deviceToken, $guestToken, $contactId, $permToken !== '' ? $permToken : null);
        if (empty($permCheck['ok'])) {
            phone_hub_json([
                'ok' => false,
                'error' => (string) ($permCheck['error'] ?? 'appeal_required'),
                'message' => (string) ($permCheck['message'] ?? 'ต้องยื่นคำร้องและรอแอดมินอนุมัติก่อนจึงโทรได้'),
            ], 403);
        }
        $permRow = $permCheck['permission'];
        $callCategory = (string) $permCheck['call_category']; // 'ip_banned' เฉพาะ ban_scope='ip' เท่านั้น!
        $chatBanId = (int) $activeBan['id'];
        $chatAppealId = (int) $permRow['appeal_id'];
        $chatPermId = (int) $permRow['id'];
        $banScopeLive = (string) $activeBan['ban_scope'];
    } elseif ($level > 60) {
        $reqId = (int) ($body['call_request_id'] ?? 0);
        if ($reqId <= 0) {
            phone_hub_json(['ok' => false, 'error' => 'appointment_required', 'message' => 'แอดมินระดับสูงกว่าผู้จัดการ ต้องส่งคำขอและรอการอนุมัตินัดเวลาก่อนจึงโทรได้'], 403);
        }
        $rq = $pdo->prepare('SELECT * FROM admin_call_requests WHERE id = ? AND contact_id = ? AND status = "approved" LIMIT 1');
        $rq->execute([$reqId, $contactId]);
        $reqRow = $rq->fetch();
        $ownsReq = $reqRow && (
            ($customer && (int) ($reqRow['customer_account_id'] ?? 0) === (int) $customer['id']) ||
            ($guestToken !== '' && (string) ($reqRow['guest_token'] ?? '') === $guestToken)
        );
        if (!$ownsReq) {
            phone_hub_json(['ok' => false, 'error' => 'appointment_required', 'message' => 'ยังไม่พบคำขอนัดหมายที่ได้รับอนุมัติสำหรับแอดมินท่านนี้'], 403);
        }
        $callRequestId = $reqId;
    }

    $callerName = trim((string) ($body['caller_name'] ?? ($customer['display_name'] ?? 'ลูกค้าหน้าร้าน')));
    if ($callerName === '') { $callerName = 'ลูกค้าหน้าร้าน'; }
    $callerPhone = trim((string) ($body['caller_phone'] ?? ($customer['phone'] ?? '')));
    $offerSdp = (string) ($body['offer_sdp'] ?? '');
    if (strlen($offerSdp) > 65000) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_sdp'], 422);
    }

    /* ตรวจติดสาย + สลับสายอัตโนมัติ (สำหรับ <= 60) + เข้าคิวรอสายเมื่อสายเต็มทั้งหมด */
    [$busyContacts, $busyAdmins] = call_busy_sets($pdo);
    $assigned = $contact;
    $autoRouted = false;
    $routedFrom = null;
    $initialStatus = 'ringing';

    if ($level <= 60) {
        $requestedFree = ((int) $contact['is_online'] === 1) && !call_is_contact_busy($contact, $busyContacts, $busyAdmins);
        if (!$requestedFree) {
            $freeAlt = call_find_free_direct_contact($pdo, null);
            if ($freeAlt) {
                $assigned = $freeAlt;
                $autoRouted = ((int) $freeAlt['id'] !== (int) $contact['id']);
                $routedFrom = $autoRouted ? (string) $contact['display_name'] : null;
            } else {
                $initialStatus = 'queued';
            }
        }
    } else {
        if (call_is_contact_busy($contact, $busyContacts, $busyAdmins)) {
            $initialStatus = 'queued';
        }
    }

    $callKey = bin2hex(random_bytes(16));
    $pdo->prepare('INSERT INTO admin_voice_calls (call_key, contact_id, target_admin_id, call_request_id, call_category, chat_ban_id, chat_appeal_id, chat_permission_id, customer_account_id, guest_token, caller_name, caller_phone, status, offer_sdp, caller_ice, callee_ice)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "[]", "[]")')
        ->execute([
            $callKey,
            (int) $assigned['id'],
            $assigned['admin_id'] !== null ? (int) $assigned['admin_id'] : null,
            $callRequestId,
            $callCategory,
            $chatBanId,
            $chatAppealId,
            $chatPermId,
            $customer ? (int) $customer['id'] : null,
            $guestToken !== '' ? $guestToken : null,
            mb_substr($callerName, 0, 120),
            mb_substr($callerPhone, 0, 40),
            $initialStatus,
            $offerSdp,
        ]);
    $callId = (int) $pdo->lastInsertId();

    if ($chatPermId !== null) {
        $pdo->prepare('UPDATE chat_contact_permissions SET used_calls = used_calls + 1, status = IF(used_calls + 1 >= max_calls, "used", status), updated_at = NOW() WHERE id = ?')
            ->execute([$chatPermId]);
        chat_ban_log($pdo, 'permission', $chatPermId, 'call_started', 'customer', $customer ? (int) $customer['id'] : null, [
            'call_id' => $callId,
            'call_category' => $callCategory,
            'ban_scope' => $banScopeLive,
            'contact_id' => (int) $assigned['id'],
        ]);
    }

    $queuePos = null;
    if ($initialStatus === 'ringing') {
        $notifyTitle = $callCategory === 'ip_banned'
            ? (CHAT_IP_BAN_CALL_TITLE . ' — ' . $callerName)
            : ($callCategory === 'banned_chat'
                ? ('สายเรียกเข้า (คำร้องแชทถูกระงับ): ' . $callerName)
                : ('สายเรียกเข้าออนไลน์จาก ' . $callerName));
        notify_push('incoming_call', 0, 'CALL-' . $callId, $notifyTitle, [
            'call_key' => $callKey,
            'call_id' => $callId,
            'call_category' => $callCategory,
            'special_header' => $callCategory === 'ip_banned' ? CHAT_IP_BAN_CALL_TITLE : null,
            'chat_ban_id' => $chatBanId,
            'chat_appeal_id' => $chatAppealId,
            'contact_id' => (int) $assigned['id'],
            'contact_name' => (string) $assigned['display_name'],
            'target_admin_id' => $assigned['admin_id'] !== null ? (int) $assigned['admin_id'] : null,
            'customer' => $callerName,
            'caller_phone' => $callerPhone,
        ]);
    } else {
        $queuePos = call_queue_position($pdo, $callId);
    }

    phone_hub_json([
        'ok' => true,
        'call_id' => $callId,
        'call_key' => $callKey,
        'call_category' => $callCategory,
        'status' => $initialStatus,
        'queue_position' => $queuePos,
        'auto_routed' => $autoRouted,
        'routed_from' => $routedFrom,
        'contact_id' => (int) $assigned['id'],
        'contact_name' => (string) $assigned['display_name'],
        'is_online' => (int) $assigned['is_online'] === 1,
    ]);
}

$callKey = (string) ($body['call_key'] ?? '');
$customer = customer_user();
$guestToken = phone_hub_guest_token(false);
$supportKey = call_support_cookie_key();
$admin = admin_user();
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$call = call_find_authorized($pdo, $callKey, $customer, $guestToken, $admin, $supportKey);
if (!$call) {
    phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบสายสนทนานี้'], 404);
}
$isOutbound = ((string) ($call['direction'] ?? 'inbound') === 'outbound');
/* ระบุบทบาทจริงในสายนี้:
   - inbound  (ลูกค้าโทรหาแอดมิน):  caller = ลูกค้า, callee = แอดมิน
   - outbound (แอดมินโทรหาลูกค้า): caller = แอดมิน, callee = ลูกค้า */
$isCustomerParticipant = ($customer && (int) ($call['customer_account_id'] ?? 0) === (int) $customer['id'])
    || ($guestToken !== '' && (string) ($call['guest_token'] ?? '') === $guestToken)
    || ($supportKey !== '' && (string) ($call['target_support_key'] ?? '') === $supportKey);
$canActAsCaller = $isOutbound ? (bool) $admin : $isCustomerParticipant;
$canActAsCallee = $isOutbound ? $isCustomerParticipant : (bool) $admin;

if ($action === 'poll') {
    if ((string) $call['status'] === 'queued') {
        $pdo->prepare('UPDATE admin_voice_calls SET updated_at = NOW() WHERE id = ? AND status = "queued"')->execute([(int) $call['id']]);
        call_promote_queue($pdo);
        $call = call_find_authorized($pdo, $callKey, $customer, $guestToken, $admin, $supportKey) ?: $call;
    }
    $qPos = (string) $call['status'] === 'queued' ? call_queue_position($pdo, (int) $call['id']) : null;
    $hasRelay = false;
    if ((string) $call['status'] === 'active') {
        $rChk = $pdo->prepare('SELECT 1 FROM admin_voice_chunks WHERE call_id = ? LIMIT 1');
        $rChk->execute([(int) $call['id']]);
        $hasRelay = (bool) $rChk->fetchColumn();
    }
    phone_hub_json([
        'ok' => true,
        'call_key' => (string) $call['call_key'],
        'direction' => $isOutbound ? 'outbound' : 'inbound',
        'contact_id' => $call['contact_id'] !== null ? (int) $call['contact_id'] : 0,
        'contact_name' => (string) ($call['contact_name'] ?? ($call['caller_name'] ?? 'แอดมิน')),
        'status' => (string) $call['status'],
        'ended_by' => $call['ended_by'] ?? null,
        'queue_position' => $qPos,
        'relay_active' => $hasRelay,
        'offer_sdp' => (string) ($call['offer_sdp'] ?? ''),
        'answer_sdp' => (string) ($call['answer_sdp'] ?? ''),
        'caller_ice' => json_decode((string) ($call['caller_ice'] ?? '[]'), true) ?: [],
        'callee_ice' => json_decode((string) ($call['callee_ice'] ?? '[]'), true) ?: [],
        'started_at' => $call['started_at'],
        'ended_at' => $call['ended_at'],
    ]);
}

if ($action === 'ice') {
    $side = (string) ($body['side'] ?? ($canActAsCallee && !$canActAsCaller ? 'callee' : ($isOutbound ? ($admin ? 'caller' : 'callee') : ($admin ? 'callee' : 'caller'))));
    if (($side === 'callee' && !$canActAsCallee) || ($side === 'caller' && !$canActAsCaller)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden'], 403);
    }
    $incoming = [];
    if (isset($body['candidates']) && is_array($body['candidates'])) {
        foreach ($body['candidates'] as $c) {
            if (is_array($c) && !empty($c['candidate'])) {
                $incoming[] = $c;
            }
        }
    } elseif (isset($body['candidate']) && is_array($body['candidate']) && !empty($body['candidate']['candidate'])) {
        $incoming[] = $body['candidate'];
    }
    if (!$incoming) {
        phone_hub_json(['ok' => true, 'added' => 0]);
    }
    $col = $side === 'callee' ? 'callee_ice' : 'caller_ice';
    $pdo->beginTransaction();
    try {
        $st = $pdo->prepare("SELECT {$col} FROM admin_voice_calls WHERE id = ? FOR UPDATE");
        $st->execute([(int) $call['id']]);
        $list = json_decode((string) ($st->fetchColumn() ?: '[]'), true) ?: [];
        $added = 0;
        foreach ($incoming as $cand) {
            if (count($list) >= 80) { break; }
            $list[] = $cand;
            $added++;
        }
        $pdo->prepare("UPDATE admin_voice_calls SET {$col} = ?, updated_at = NOW() WHERE id = ?")
            ->execute([json_encode($list, JSON_UNESCAPED_SLASHES), (int) $call['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        phone_hub_json(['ok' => false, 'error' => 'ice_failed'], 500);
    }
    phone_hub_json(['ok' => true, 'added' => $added]);
}

if ($action === 'answer') {
    if (!$canActAsCallee) {
        phone_hub_json(['ok' => false, 'error' => 'auth'], 401);
    }
    if ((string) $call['status'] !== 'ringing') {
        phone_hub_json(['ok' => false, 'error' => 'not_ringing', 'status' => (string) $call['status']], 409);
    }
    $answerSdp = (string) ($body['answer_sdp'] ?? '');
    if (strlen($answerSdp) > 65000) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_sdp'], 422);
    }
    $answeredBy = (!$isOutbound && $admin) ? (int) $admin['id'] : null;
    $pdo->prepare('UPDATE admin_voice_calls SET status = "active", answer_sdp = ?, answered_by = ?, started_at = NOW(), updated_at = NOW() WHERE id = ? AND status = "ringing"')
        ->execute([$answerSdp, $answeredBy, (int) $call['id']]);
    phone_hub_json(['ok' => true, 'status' => 'active']);
}

if ($action === 'decline') {
    if (!$canActAsCallee) {
        phone_hub_json(['ok' => false, 'error' => 'auth'], 401);
    }
    $declinedBy = $isOutbound ? 'customer' : 'admin';
    $pdo->prepare('UPDATE admin_voice_calls SET status = "declined", ended_by = ?, ended_at = NOW(), updated_at = NOW() WHERE id = ? AND status = "ringing"')
        ->execute([$declinedBy, (int) $call['id']]);
    call_promote_queue($pdo);
    phone_hub_json(['ok' => true, 'status' => 'declined', 'ended_by' => $declinedBy]);
}

if ($action === 'end') {
    $endedBy = (string) ($body['side'] ?? ($admin ? 'admin' : 'caller'));
    if (!in_array($endedBy, ['caller', 'admin', 'customer'], true)) {
        $endedBy = $admin ? 'admin' : 'caller';
    }
    $pdo->prepare('UPDATE admin_voice_calls SET status = "ended", ended_by = ?, ended_at = NOW(), updated_at = NOW() WHERE id = ? AND status IN ("queued","ringing","active")')
        ->execute([$endedBy, (int) $call['id']]);
    try {
        $pdo->prepare('DELETE FROM admin_voice_chunks WHERE call_id = ?')->execute([(int) $call['id']]);
    } catch (Throwable) {
    }
    call_promote_queue($pdo);
    phone_hub_json(['ok' => true, 'status' => 'ended', 'ended_by' => $endedBy]);
}

/* ---------- ประเมินการให้บริการหลังวางสาย (ไม่บังคับ — ดาว 1-5 + ข้อเสนอแนะไม่บังคับ) ---------- */
if ($action === 'rate') {
    $stars = (int) ($body['stars'] ?? 0);
    if ($stars < 1 || $stars > 5) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_stars', 'message' => 'กรุณาเลือกคะแนน 1–5 ดาว'], 422);
    }
    $comment = trim((string) ($body['comment'] ?? ''));
    if (mb_strlen($comment) > 500) {
        $comment = mb_substr($comment, 0, 500);
    }
    $raterName = (string) ($call['caller_name'] ?: ($customer['display_name'] ?? 'ลูกค้า'));
    $pdo->prepare('INSERT INTO admin_call_ratings (call_id, contact_id, answered_by, customer_account_id, guest_token, rater_name, stars, comment)
                   VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE stars = VALUES(stars), comment = VALUES(comment)')
        ->execute([
            (int) $call['id'],
            (int) $call['contact_id'],
            $call['answered_by'] !== null ? (int) $call['answered_by'] : null,
            $call['customer_account_id'] !== null ? (int) $call['customer_account_id'] : null,
            $call['guest_token'] ?: null,
            mb_substr($raterName, 0, 120),
            $stars,
            $comment !== '' ? $comment : null,
        ]);
    phone_hub_json(['ok' => true, 'message' => 'ขอบคุณสำหรับการประเมินบริการครับ ⭐']);
}

/* ---------- Fallback เสียงผ่าน HTTPS ---------- */
if ($action === 'relay_push') {
    if ((string) $call['status'] !== 'active') {
        phone_hub_json(['ok' => false, 'status' => (string) $call['status']], 409);
    }
    $side = (string) ($body['side'] ?? ($isOutbound ? ($admin ? 'caller' : 'callee') : ($admin ? 'callee' : 'caller')));
    if (($side === 'callee' && !$canActAsCallee) || ($side === 'caller' && !$canActAsCaller)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden'], 403);
    }
    if (!in_array($side, ['caller', 'callee'], true)) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_side'], 422);
    }
    $mime = trim((string) ($body['mime'] ?? 'audio/webm'));
    if (!preg_match('#^audio/[a-z0-9.+\-; =]+$#i', $mime) || strlen($mime) > 80) {
        $mime = 'audio/webm';
    }
    $b64 = (string) ($body['data'] ?? '');
    if ($b64 === '' || strlen($b64) > 350000) {
        phone_hub_json(['ok' => false, 'error' => 'invalid_chunk'], 422);
    }
    $pdo->prepare('INSERT INTO admin_voice_chunks (call_id, sender, mime, data_b64) VALUES (?, ?, ?, ?)')
        ->execute([(int) $call['id'], $side, $mime, $b64]);
    phone_hub_json(['ok' => true, 'chunk_id' => (int) $pdo->lastInsertId()]);
}

if ($action === 'relay_pull') {
    $side = (string) ($body['side'] ?? ($isOutbound ? ($admin ? 'caller' : 'callee') : ($admin ? 'callee' : 'caller')));
    if (($side === 'callee' && !$canActAsCallee) || ($side === 'caller' && !$canActAsCaller)) {
        phone_hub_json(['ok' => false, 'error' => 'forbidden'], 403);
    }
    $wantSender = $side === 'callee' ? 'caller' : 'callee';
    $since = max(0, (int) ($body['since'] ?? 0));
    $st = $pdo->prepare('SELECT id, mime, data_b64 FROM admin_voice_chunks WHERE call_id = ? AND sender = ? AND id > ? ORDER BY id ASC LIMIT 8');
    $st->execute([(int) $call['id'], $wantSender, $since]);
    $chunks = [];
    foreach ($st as $r) {
        $chunks[] = [
            'id' => (int) $r['id'],
            'mime' => (string) $r['mime'],
            'data' => (string) $r['data_b64'],
        ];
    }
    phone_hub_json([
        'ok' => true,
        'status' => (string) $call['status'],
        'chunks' => $chunks,
    ]);
}

phone_hub_json(['ok' => false, 'error' => 'bad_action'], 400);
