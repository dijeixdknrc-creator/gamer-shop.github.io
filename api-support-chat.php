<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/catalog_search.php';
require_once __DIR__ . '/includes/order_audit_helper.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/chat_ban_system.php';
if (is_file(__DIR__ . '/ai-core/Bootstrap.php')) {
    require_once __DIR__ . '/ai-core/Bootstrap.php';
}

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, max-age=0');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok'=>false,'error'=>'method']);
    exit;
}

$raw = file_get_contents('php://input');
$input = json_decode((string) $raw, true);
if (!is_array($input)) {
    $input = $_POST;
}
$action = (string) ($input['action'] ?? '');

/* CSRF: ทุก action เป็น POST และต้องมีโทเค็นจากหน้าเว็บเดียวกัน */
$csrf = (string) ($input['csrf'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!is_string($csrf) || !hash_equals(csrf_token(), $csrf)) {
    http_response_code(419);
    echo json_encode(['ok' => false, 'error' => 'csrf']);
    exit;
}

$pdo = db();
try {
    $pdo->query('SELECT 1 FROM support_sessions LIMIT 0');
    $pdo->query('SELECT 1 FROM support_ip_bans LIMIT 0');
} catch (Throwable $e) {
error_log('Support chat schema is unavailable: ' . $e->getMessage());
http_response_code(503);
echo json_encode(['ok'=>false,'error'=>'service_unavailable']);
exit;
}

function support_setting(PDO $pdo, string $key, string $fallback = ''): string
{
    $st = $pdo->prepare('SELECT svalue FROM support_settings WHERE skey = ?');
    $st->execute([$key]);
    $value = $st->fetchColumn();
    return $value === false || $value === null || $value === '' ? $fallback : (string) $value;
}

function support_ip_is_banned(PDO $pdo, string $ipAddress): bool
{
    $ipAddress = trim($ipAddress);
    if (!support_is_public_ip($ipAddress)) {
        return false;
    }
    $st = $pdo->prepare('SELECT 1 FROM support_ip_bans WHERE ip_address = ? AND revoked_at IS NULL LIMIT 1');
    $st->execute([$ipAddress]);
    return (bool) $st->fetchColumn();
}

function support_is_public_ip(string $ipAddress): bool
{
    return filter_var(
        trim($ipAddress),
        FILTER_VALIDATE_IP,
        FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
    ) !== false;
}

function support_client_ip(): string
{
    $remote = ip();
    $isLoopbackProxy = in_array($remote, ['127.0.0.1', '::1'], true);
    if ($isLoopbackProxy && !empty($_SERVER['HTTP_CF_RAY'])) {
        $forwarded = trim((string) ($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
        if (support_is_public_ip($forwarded)) {
            return $forwarded;
        }
    }
    return $remote;
}

function support_normalize(string $text): string
{
    $text = mb_strtolower(trim($text), 'UTF-8');
    $text = str_replace(['ครับ','ค่ะ','คะ','นะ','น้า','จ้า','จร้า','ค่ะะ'], '', $text);
    $text = preg_replace('/[\p{P}\p{S}\s]+/u', ' ', $text);
    return trim(preg_replace('/\s+/u', ' ', $text) ?: '');
}

function support_extract_order_no(string $text): ?string
{
    return order_extract_number($text);
}

function support_normalize_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone) ?: '';
    if (strlen($digits) === 11 && str_starts_with($digits, '66')) {
        $digits = '0' . substr($digits, 2);
    }
    return $digits;
}

function support_extract_phone(string $text): ?string
{
    $withoutOrder = preg_replace('/(?<![A-Z0-9])ORD[\s\-_]*\d{8}[\s\-_]*[A-Z0-9]{4}(?![A-Z0-9])/iu', ' ', $text) ?: $text;
    $digits = support_normalize_phone($withoutOrder);
    return strlen($digits) >= 9 && strlen($digits) <= 11 ? $digits : null;
}

function support_wants_order_history(string $text): bool
{
    foreach (['ประวัติ', 'ใครยกเลิก', 'ใครอนุมัติ', 'ใครดูแล', 'ใครตรวจ', 'ใครทำ', 'ผู้ดูแล', 'ตรวจสอบประวัติ', 'เช็กประวัติ', 'เช็คประวัติ'] as $kw) {
        if (mb_stripos($text, $kw) !== false) {
            return true;
        }
    }
    return false;
}

function support_format_order_reply(PDO $pdo, array $order, bool $frustrated, bool $wantHistory, string $prefix = 'ตรวจพบออเดอร์'): string
{
    $statusMap = [
        'new'=>'รับออเดอร์ใหม่','awaiting_payment'=>'รอชำระเงิน','awaiting_slip'=>'รอตรวจสลิป',
        'paid'=>'ชำระเงินแล้ว','processing'=>'กำลังดำเนินการ','completed'=>'ดำเนินการสำเร็จ','cancelled'=>'ยกเลิก',
    ];
    $paymentMap = ['unpaid'=>'ยังไม่ชำระ','pending'=>'รอตรวจสอบ','verified'=>'ยืนยันแล้ว','rejected'=>'สลิปไม่ผ่าน','paid'=>'ชำระแล้ว'];
    $statusLabel = $statusMap[(string) $order['status']] ?? (string) $order['status'];
    $paymentLabel = $paymentMap[(string) $order['payment_status']] ?? (string) $order['payment_status'];

    $audit = order_handler_summary($pdo, (int) $order['id']);
    $lines = [];
    $head = ($frustrated ? 'ขออภัยที่ทำให้ต้องรอครับ เข้าใจว่าการรอโดยไม่มีความคืบหน้าน่ากังวล ' : '')
        . $prefix . ' ' . (string) $order['order_no']
        . ' (' . mask_customer_name((string) $order['customer_name']) . ')'
        . (!empty($order['product_name']) ? ' · ' . (string) $order['product_name'] : '')
        . ' ขณะนี้สถานะ "' . $statusLabel . '" และการชำระเงิน "' . $paymentLabel . '" ยอด '
        . number_format((float) $order['total'], 2) . ' บาท อัปเดตล่าสุด '
        . date('d/m/Y H:i', strtotime((string) $order['updated_at'])) . ' ครับ';
    $lines[] = $head;

    if (!empty($audit['summary_lines'])) {
        foreach ($audit['summary_lines'] as $sl) {
            $lines[] = '• ' . $sl;
        }
    } else {
        $lines[] = '• ผู้ดูแลออเดอร์: รอเจ้าหน้าที่รับเรื่องตรวจสอบ';
    }

    if ($wantHistory && !empty($audit['history'])) {
        $lines[] = '📋 ประวัติการดำเนินการ:';
        foreach (array_slice($audit['history'], -6) as $h) {
            $hLine = '  - ' . $h['time'] . ' | ' . $h['label'] . ' (โดย ' . $h['actor'] . ')';
            if ($h['note'] !== '' && $h['note'] !== 'ยืนยันสลิป') {
                $hLine .= ' — ' . $h['note'];
            }
            $lines[] = $hLine;
        }
    }

    if ((string) $order['status'] === 'completed') {
        $lines[] = 'หากสินค้าไม่เข้า/ได้ไม่ครบ กรุณาตรวจ UID หรือเซิร์ฟเวอร์ที่กรอกก่อน แล้วพิมพ์ “ขอคุยกับแอดมิน” หรือกด 📞 ติดต่อแอดมิน ได้ครับ';
    } elseif ((string) $order['status'] === 'cancelled') {
        $lines[] = 'ออเดอร์นี้ถูกยกเลิกแล้ว หากมีการชำระเงินหรือขอคืนเงิน เจ้าหน้าที่ต้องตรวจสอบหลักฐานก่อนครับ';
    } elseif (in_array((string) $order['status'], ['processing', 'paid', 'new', 'awaiting_payment'], true)) {
        $lines[] = 'หากต้องการให้เจ้าหน้าที่ช่วยตรวจเพิ่ม พิมพ์ “ขอคุยกับแอดมิน” หรือกด 📞 ติดต่อแอดมิน ได้ครับ';
    }

    return implode("\n", $lines);
}

function support_is_short_order_followup(string $text): bool
{
    $normalized = support_normalize($text);
    $phrases = [
        'ยัง', 'ยัง?', 'อีกนาน', 'อีกนานไหม', 'ถึงไหน', 'ไงบ้าง', 'เป็นไงบ้าง',
        'ได้ยัง', 'เสร็จยัง', 'ยังไม่มา', 'ยังไม่ได้', 'รออยู่', 'เงียบเลย',
        'อัปเดตหน่อย', 'อัพเดทหน่อย', 'เช็กที', 'เช็คที', 'ดูให้หน่อย',
        'ช่วยเช็ก', 'ช่วยเช็ค', 'เร่งที', 'สรุป', 'ตกลง', 'วันนี้ไหม',
        'แล้วเมื่อไหร่', 'มีอะไรไหม', 'แล้วไง', 'ไหน',
    ];
    foreach ($phrases as $phrase) {
        if ($normalized === support_normalize($phrase)) return true;
    }
    return false;
}

function support_is_frustrated(string $text): bool
{
    $phrases = [
        'ช้าจัง', 'ช้าเกิน', 'ชักช้า', 'โคตรช้า', 'ช้าอะไร', 'นานเกิน',
        'รอนาน', 'รอจน', 'รากงอก', 'เป็นชาติ', 'โคตรนาน', 'แม่งนาน',
        'นานมาก', 'เสียเวลารอ', 'ผิดหวัง', 'เบื่อมาก', 'ไม่ไหวแล้ว',
        'ห่วยแตก', 'แย่มาก', 'ทำงานกันอยู่ไหม', 'เงียบเลย', 'ไม่มีใครตอบ',
        'แอดมินหาย', 'แอดมินไม่ตอบ', 'ตอบช้า', 'ตอบหน่อย', 'อ่านแล้วตอบ',
        'รอชาติหน้า', 'ไวจริง', 'เร็วมากเลย', 'สุดยอด รอ', 'เยี่ยมเลย รอ',
        'ควย', 'เหี้ย', 'แม่ง', 'วะ', 'ว่ะ',
    ];
    foreach ($phrases as $phrase) {
        if (mb_stripos($text, $phrase) !== false) return true;
    }
    return false;
}

function support_cookie_name(): string
{
    return (defined('TENANT_MODE') && TENANT_MODE) ? ('support_chat_key_t' . TENANT_ID) : 'support_chat_key';
}

function support_find_key(array $input = []): ?string
{
    /* กุญแจsessionมาจาก cookie เท่านั้น — ไม่เชื่อค่าที่ JS ส่งมา */
    $key = trim((string) ($_COOKIE[support_cookie_name()] ?? ''));
    return preg_match('/^[a-f0-9]{32}$/', $key) ? $key : null;
}

function support_set_key_cookie(string $key): void
{
    $cName = support_cookie_name();
    setcookie($cName, $key, [
        'expires'  => time() + 60 * 60 * 24 * 30,
        'path'     => customer_cookie_path(),
        'domain'   => '',
        'secure'   => customer_secure_request(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    $_COOKIE[$cName] = $key;
}

function support_session(PDO $pdo, ?string $key): ?array
{
    if ($key === null) return null;
    $st = $pdo->prepare('SELECT * FROM support_sessions WHERE public_key = ?');
    $st->execute([$key]);
    $row = $st->fetch();
    return $row ?: null;
}

function support_insert_message(PDO $pdo, int $sessionId, string $sender, string $message, ?string $intent = null, ?float $confidence = null, ?array $metadata = null, ?int $adminId = null): int
{
    $st = $pdo->prepare('INSERT INTO support_messages (session_id, sender_type, message, intent, confidence, metadata_json, admin_id)
                         VALUES (?, ?, ?, ?, ?, ?, ?)');
    $st->execute([
        $sessionId,
        $sender,
        mb_substr($message, 0, 4000),
        $intent,
        $confidence,
        $metadata ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        $adminId,
    ]);
    $insertedId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE support_sessions SET last_message_at = NOW(), updated_at = NOW() WHERE id = ?')->execute([$sessionId]);
    return $insertedId;
}

function support_detect_intents(string $text): array
{
    $t = support_normalize($text);
    $rules = [
        'human_handoff' => [
            'ขอคุยกับแอดมิน','คุยกับแอดมิน','ขอคุยกับคน','คุยกับคนจริง','ขอคนจริง',
            'ไม่อยากคุยกับบอท','ขอเจ้าหน้าที่','ติดต่อเจ้าหน้าที่','ติดต่อแอดมิน',
            'ขอเบอร์','ขอไลน์','ขอ line','ขอช่องทางติดต่อ','คุยกับผู้ดูแล',
            'ขอร้องเรียนกับเจ้าหน้าที่','มีแอดมินไหม','แอดมินอยู่ไหม',
            'ติดต่อใครได้บ้าง','ขอคนช่วย','ขอคุยกับคนจริง',
        ],
        'admin_complaint' => [
            'แอดมินตอบช้า','แอดมินไม่ตอบ','แอดมินหาย','แอดมินไปไหน','แอดมินเห็นไหม',
            'ไม่มีใครตอบ','ทักไปแล้วเงียบ','อ่านแล้วไม่ตอบ','ตอบหน่อย','ช่วยตอบที',
            'ติดต่อไม่ได้','รอแอดมิน','แอดมินตอบช้าควย','แอดมินหายหัว',
            'บริการแย่มาก','บริการห่วย','ผิดหวังมาก','แบบนี้ก็ได้เหรอ','ไม่ไหวแล้ว',
        ],
        'order_status' => [
            'เช็กออเดอร์','เช็คออเดอร์','เช็กออเดอร์ให้','เช็คออเดอร์ให้',
            'ตรวจสอบออเดอร์','เช็กสถานะ','เช็คสถานะ','สถานะออเดอร์','สถานะอะไร',
            'ของอยู่ไหน','ส่งถึงไหน','ถึงไหน','ไปถึงไหน','ประวัติออเดอร์',
            'ออเดอร์หาย','ออเดอร์ล่าสุด','ดูรายการ','ดูให้หน่อย','เช็กที','เช็คที',
            'เช็กหน่อย','เช็คหน่อย','ดูหน่อย','ได้ยัง','เสร็จยัง',
            'ใครยกเลิก','ใครดูแล','ใครอนุมัติ','ใครตรวจ','เช็กประวัติ','เช็คประวัติ',
            'ประวัติคำสั่งซื้อ','เลขที่คำสั่งซื้อ',
            'pending','processing','completed','อัปเดต','อัพเดท','ไม่ขยับ','สถานะเหมือนเดิม',
        ],
        'progress_delay' => [
            'อีกกี่นาที','อีกนาน','รอนาน','รอมา','รอจน','อีกกี่ชาติ','ช้ามาก',
            'ช้า','ช้าจัง','ช้าเกิน','ชักช้า','โคตรช้า','นานเกิน','นานมาก','นานจัด',
            'รากงอก','รอเป็นชาติ','เมื่อไหร่','เมื่อไหร่จะได้','เมื่อไหร่จะเสร็จ',
            'ได้วันนี้','คืนนี้ทัน','พรุ่งนี้ได้','เร็วๆ','เร็ว ๆ','เร่งที','ช่วยเร่ง',
            'ค้างนาน','ยังอีกเหรอ','ยังไม่เสร็จ','สั่งตั้งนาน','สั่งไปแล้วเงียบ',
            'รออยู่','เสียเวลารอ','เออ รอไป','ทำอะไรอยู่','ทำงานกันอยู่ไหม','มีคนทำออเดอร์ไหม','ตกลงทำอยู่',
            'เงียบเลย','อัปเดตหน่อย','อัพเดทหน่อย','สรุปจะได้ไหม','ถ้าทำไม่ได้',
            'ไวจริง','เร็วมากเลย','บริการดีจัง','สุดยอด รอ','เยี่ยมเลย รอ',
        ],
        'payment' => [
            'จ่ายแล้ว','ชำระแล้ว','สลิป','แนบสลิป','ชำระเงิน','qr','โอนเงิน',
            'เงินตัดแล้ว','ตัดเงินแล้ว','จ่ายไปแล้ว','จ่ายซ้ำ','ชำระซ้ำ',
            'ขึ้นรอชำระ','รอตรวจสลิป','สลิปไม่ผ่าน','ชำระไม่ผ่าน','จ่ายแล้วไม่ขึ้น',
        ],
        'refund' => [
            'เงินคืน','ขอคืนเงิน','คืนกี่วัน','คืนเข้าบัญชี','คืนเข้าวอลเล็ต',
            'คืนเต็ม','เงินหาย','จ่ายซ้ำ','ได้เงินคืนหรือยัง','คืนหรือยัง','refund',
        ],
        'cancel' => ['ยกเลิก','cancel','เลิกสั่ง','ปิดออเดอร์','ออเดอร์ถูกยกเลิก','ใครยกเลิก'],
        'product' => [
            'ราคาเท่าไหร่','ราคาเท่าไร','เท่าไหร่','แพ็กเล็ก','แพ็กเกจ','คุ้มกว่า',
            'สินค้า','มีโปร','โปรโมชั่น','โปร','coupon','คูปอง','หมวด','ของหมด',
            'สินค้าหมด','มีขายไหม','มีอันนี้ไหม',
        ],
        'how_to' => [
            'สั่งยังไง','สั่งซื้อยังไง','กดตรงไหน','ใส่ uid','ใส่ id','เซิร์ฟเวอร์',
            'กรอกอะไร','ต้องทำอะไร','วิธีสั่ง','สั่งผ่านมือถือ','ต้องล็อกอินเกมไหม',
        ],
        'safety' => [
            'ปลอดภัย','รหัสผ่าน','รหัสเกม','otp','ข้อมูลส่วนตัว','สลิปเก็บไหม',
            'uid จะมีปัญหา','ต้องให้รหัส','ต้องบอกรหัส','ขอรหัสเกม',
        ],
        'website_issue' => [
            'เว็บค้าง','หน้าจอขาว','กดแล้วไม่มี','เข้าเว็บไม่ได้','ใช้ safari',
            'มือถือ','สมัครไม่ได้','ล็อกอินไม่ได้','ล็อกอินไม่เข้า','เว็บล่ม',
            'แอปค้าง','ปุ่มไม่ทำงาน','จ่ายแล้วหน้าเว็บค้าง',
        ],
        'not_received' => [
            'ของไม่เข้า','เติมไม่เข้า','ยังไม่เข้า','ไม่เข้า','ไม่มา','ยังไม่มา',
            'ยอดไม่ขึ้น','เพชรไม่มา','เติมผิด','ได้ไม่ครบ','ของไม่ครบ',
            'หายไปไหน','completed แต่','ขึ้นสำเร็จแต่','ได้รับไม่ครบ',
        ],
        'greeting' => ['สวัสดี','หวัดดี','hello','hi','เฮ้','มีคนไหม'],
    ];
    $hits = [];
    foreach ($rules as $intent => $phrases) {
        foreach ($phrases as $phrase) {
            $normalizedPhrase = support_normalize($phrase);
            if ($t !== '' && $normalizedPhrase !== '' && mb_stripos($t, $normalizedPhrase) !== false) {
                $hits[$intent] = true;
                break;
            }
        }
    }
    if (!$hits) $hits['unknown'] = true;
    return array_keys($hits);
}

function support_mask_phone(string $phone): string
{
    $digits = preg_replace('/\D+/', '', $phone);
    if (strlen($digits) < 4) return '***';
    return substr($digits, 0, 3) . '***' . substr($digits, -3);
}

function support_knowledge_match(PDO $pdo, string $text): ?array
{
    $rows = $pdo->query('SELECT * FROM support_knowledge WHERE is_active = 1')->fetchAll();
    $target = support_normalize($text);
    if ($target === '') return null;
    $best = null;
    $bestScore = 0;
    foreach ($rows as $row) {
        $candidates = [(string) $row['question']];
        $keywords = preg_split('/[\s,;|]+/u', (string) ($row['keywords'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $variants = json_decode((string) ($row['variants_json'] ?? '[]'), true);
        if (is_array($variants)) $candidates = array_merge($candidates, $variants);
        foreach ($candidates as $candidate) {
            $candidate = support_normalize((string) $candidate);
            if ($candidate === '') continue;
            $score = 0;
            if ($target === $candidate) $score = 1;
            elseif (mb_strlen($candidate) >= 2 && mb_stripos($target, $candidate) !== false) $score = .88;
            elseif (mb_strlen($target) >= 4 && mb_stripos($candidate, $target) !== false) $score = .78;
            else {
                $a = array_filter(explode(' ', $candidate));
                $b = array_filter(explode(' ', $target));
                $overlap = count(array_intersect($a, $b));
                $score = $overlap > 0 ? $overlap / max(count($a), 1) : 0;
            }
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [$row, $score];
            }
        }
        $keywordMatches = 0;
        if (is_array($keywords)) {
            foreach ($keywords as $keyword) {
                $keyword = support_normalize((string) $keyword);
                if (mb_strlen($keyword) >= 2 && mb_stripos($target, $keyword) !== false) {
                    $keywordMatches++;
                }
            }
        }
        if ($keywordMatches >= 2) {
            $score = min(.72, .52 + (.05 * min($keywordMatches, 4)));
            if ($score > $bestScore) {
                $bestScore = $score;
                $best = [$row, $score];
            }
        }
    }
    return $bestScore >= .55 ? $best : null;
}

if ($action === 'start') {
    $clientIp = support_client_ip();
    $deviceToken = chat_ban_device_token(true);
    $existingKey = support_find_key();
    $loggedCust = customer_user();
    $activeBan = chat_ban_resolve_active($pdo, $loggedCust, $existingKey ?? '', $deviceToken, $clientIp);
    if ($activeBan !== null) {
        $guestTok = phone_hub_guest_token(true);
        http_response_code(403);
        echo json_encode([
            'ok' => false,
            'error' => 'banned',
            'banned' => true,
            'ban' => chat_ban_public_payload($activeBan),
            'appeal_state' => chat_ban_customer_appeal_status($pdo, $activeBan, $loggedCust, $deviceToken, $guestTok),
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    /* เปิดแชทซ้ำต้องได้บทสนทนาเดิม ไม่สร้าง session ใหม่ทุกครั้งที่รีเฟรช */
    $existing = support_session($pdo, $existingKey);
    if ($existing !== null && !support_ip_is_banned($pdo, (string) ($existing['visitor_ip'] ?? ''))) {
        if ($loggedCust && empty($existing['customer_account_id'])) {
            try {
                $pdo->prepare('UPDATE support_sessions SET customer_account_id = ?, visitor_name = COALESCE(visitor_name, ?), visitor_phone = COALESCE(visitor_phone, ?) WHERE id = ?')
                    ->execute([
                        (int) $loggedCust['id'],
                        (string) $loggedCust['display_name'],
                        $loggedCust['phone'] !== '' ? (string) $loggedCust['phone'] : null,
                        (int) $existing['id'],
                    ]);
            } catch (Throwable) {
            }
        }
        support_set_key_cookie((string) $existingKey);
        echo json_encode([
            'ok'=>true, 'session_id'=>(int) $existing['id'], 'restored'=>true,
            'status'=>(string) $existing['status'],
        ]);
        exit;
    }
    if (filter_var($clientIp, FILTER_VALIDATE_IP) !== false) {
        $newSt = $pdo->prepare('SELECT COUNT(*) FROM support_sessions
                                WHERE visitor_ip=? AND created_at>=DATE_SUB(NOW(), INTERVAL 10 MINUTE)');
        $newSt->execute([$clientIp]);
        if ((int) $newSt->fetchColumn() >= 20) {
            http_response_code(429);
            echo json_encode(['ok'=>false,'error'=>'rate']);
            exit;
        }
    }
    $key = bin2hex(random_bytes(16));
    $welcome = support_setting($pdo, 'welcome', 'สวัสดีครับ มีอะไรให้ช่วยเช็กหรือสอบถามได้เลยครับ');
    $customer = customer_user();
    $st = $pdo->prepare('INSERT INTO support_sessions (public_key, customer_account_id, visitor_name, visitor_phone, visitor_ip, context_json, status, last_message_at)
                         VALUES (?, ?, ?, ?, ?, ?, "open", NOW())');
    $st->execute([
        $key,
        $customer ? (int) $customer['id'] : null,
        $customer ? (string) $customer['display_name'] : null,
        $customer && $customer['phone'] !== '' ? (string) $customer['phone'] : null,
        filter_var($clientIp, FILTER_VALIDATE_IP) ? $clientIp : null,
        json_encode(['page'=>(string)($_SERVER['HTTP_REFERER'] ?? '')], JSON_UNESCAPED_UNICODE),
    ]);
    $sessionId = (int) $pdo->lastInsertId();
    support_insert_message($pdo, $sessionId, 'assistant', $welcome, 'greeting', 1);
    support_set_key_cookie($key);
    echo json_encode(['ok'=>true,'session_id'=>$sessionId,'restored'=>false,'message'=>$welcome]);
    exit;
}

$key = support_find_key($input);
$session = support_session($pdo, $key);
if (!$session) {
    http_response_code(401);
    echo json_encode(['ok'=>false,'error'=>'session']);
    exit;
}
$clientIp = support_client_ip();
$deviceToken = chat_ban_device_token(true);
$loggedCust = customer_user();
$activeBan = chat_ban_resolve_active($pdo, $loggedCust, $key ?? '', $deviceToken, $clientIp);
if ($activeBan !== null) {
    $guestTok = phone_hub_guest_token(true);
    http_response_code(403);
    echo json_encode([
        'ok' => false,
        'error' => 'banned',
        'banned' => true,
        'ban' => chat_ban_public_payload($activeBan),
        'appeal_state' => chat_ban_customer_appeal_status($pdo, $activeBan, $loggedCust, $deviceToken, $guestTok),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
$sessionId = (int) $session['id'];
// ปลดล็อกไฟล์ Session ทันทีหลังอ่านข้อมูลครบ เพื่อไม่ให้ poll / send / โทรออนไลน์ ค้างรอกันเอง
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

if ($action === 'unsend') {
    $msgId = max(0, (int) ($input['message_id'] ?? 0));
    if ($msgId <= 0) {
        echo json_encode(['ok' => false, 'error' => 'invalid_id']);
        exit;
    }
    $mSt = $pdo->prepare('SELECT id, sender_type, metadata_json FROM support_messages WHERE id = ? AND session_id = ? LIMIT 1');
    $mSt->execute([$msgId, $sessionId]);
    $mRow = $mSt->fetch();
    if (!$mRow || (string) $mRow['sender_type'] !== 'customer') {
        http_response_code(403);
        echo json_encode(['ok' => false, 'error' => 'forbidden', 'message' => 'ยกเลิกได้เฉพาะข้อความที่คุณส่งเท่านั้น']);
        exit;
    }
    $oldMeta = json_decode((string) ($mRow['metadata_json'] ?? ''), true);
    if (is_array($oldMeta) && preg_match('#^uploads/support/([a-f0-9]{32}\.(jpg|png|webp))$#', (string) ($oldMeta['attachment'] ?? ''), $am)) {
        @unlink(rtrim(str_replace('\\', '/', UPLOAD_ROOT), '/') . '/support/' . $am[1]);
    }
    $newMeta = json_encode(['unsent' => true, 'unsent_by' => 'customer', 'unsent_at' => date('Y-m-d H:i:s')], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $pdo->prepare('UPDATE support_messages SET message = "", metadata_json = ? WHERE id = ? AND session_id = ?')
        ->execute([$newMeta, $msgId, $sessionId]);
    echo json_encode(['ok' => true, 'message_id' => $msgId], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'poll') {
    $since = max(0, (int) ($input['since'] ?? 0));
    $st = $pdo->prepare('SELECT m.id, m.sender_type, m.message, m.metadata_json, m.intent, m.confidence, m.created_at,
                                m.admin_id, a.display_name AS admin_name, r.name AS role_name
                         FROM support_messages m
                         LEFT JOIN admins a ON a.id = m.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE m.session_id = ? AND m.id > ?
                         ORDER BY m.id ASC LIMIT 100');
    $st->execute([$sessionId, $since]);
    $messages = [];
    foreach ($st->fetchAll() as $row) {
        $meta = is_string($row['metadata_json'] ?? null) && $row['metadata_json'] !== '' ? (json_decode((string) $row['metadata_json'], true) ?: []) : [];
        $isUnsent = !empty($meta['unsent']);
        $senderLabel = null;
        if ((string) $row['sender_type'] === 'admin') {
            $senderLabel = order_admin_badge(
                isset($row['admin_name']) ? (string) $row['admin_name'] : null,
                isset($row['role_name']) ? (string) $row['role_name'] : null
            );
        }
        $messages[] = [
            'id'           => (int) $row['id'],
            'sender_type'  => (string) $row['sender_type'],
            'sender_label' => $senderLabel,
            'message'      => $isUnsent ? '' : (string) $row['message'],
            'unsent'       => $isUnsent,
            'unsent_by'    => $isUnsent ? (string) ($meta['unsent_by'] ?? '') : null,
            'intent'       => $row['intent'],
            'confidence'   => $row['confidence'],
            'created_at'   => (string) $row['created_at'],
        ];
    }
    $uSt = $pdo->prepare('SELECT id FROM support_messages WHERE session_id = ? AND metadata_json LIKE \'%"unsent":true%\' ORDER BY id DESC LIMIT 100');
    $uSt->execute([$sessionId]);
    $unsentIds = array_map('intval', $uSt->fetchAll(PDO::FETCH_COLUMN));
    echo json_encode(['ok'=>true,'status'=>$session['status'],'messages'=>$messages,'unsent_ids'=>$unsentIds], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

if ($action === 'send') {
    $text = trim((string) ($input['message'] ?? ''));
    if ($text === '') {
        echo json_encode(['ok'=>false,'error'=>'empty']);
        exit;
    }
    if (mb_strlen($text) > 4000) $text = mb_substr($text, 0, 4000);
    $clientMsgId = preg_replace('/[^A-Za-z0-9_\-:.]/', '', (string) ($input['client_msg_id'] ?? ''));
    if (strlen($clientMsgId) > 64) {
        $clientMsgId = substr($clientMsgId, 0, 64);
    }

    // ล็อกคิวต่อห้องแชทใน MySQL ป้องกันการกดส่งรัว ๆ พร้อมกันแล้วคำตอบซ้อน/หน่วยความจำ AI พัง
    $lockName = 'gs_chat_send_' . DB_NAME . '_' . $sessionId;
    $lockAcquired = false;
    try {
        $lkSt = $pdo->prepare('SELECT GET_LOCK(?, 6)');
        $lkSt->execute([$lockName]);
        $lockAcquired = ((int) $lkSt->fetchColumn()) === 1;
        if ($lockAcquired) {
            register_shutdown_function(static function () use ($pdo, $lockName): void {
                try {
                    $rel = $pdo->prepare('SELECT RELEASE_LOCK(?)');
                    $rel->execute([$lockName]);
                } catch (Throwable) {
                }
            });
        }
    } catch (Throwable) {
    }

    // กันข้อความซ้ำจากดับเบิลคลิก / กดปุ่มลัดรัว ๆ / รีไทร์เครือข่าย (ภายใน 4 วินาที หรือ client_msg_id ซ้ำ)
    try {
        $normIn = mb_strtolower(preg_replace('/\s+/u', ' ', $text) ?? $text, 'UTF-8');
        $recentSt = $pdo->prepare(
            'SELECT id, message, metadata_json, TIMESTAMPDIFF(SECOND, created_at, NOW()) AS age_sec
             FROM support_messages
             WHERE session_id = ? AND sender_type = "customer"
             ORDER BY id DESC LIMIT 3'
        );
        $recentSt->execute([$sessionId]);
        foreach ($recentSt->fetchAll() as $rm) {
            $rmMeta = json_decode((string) ($rm['metadata_json'] ?? '{}'), true);
            $sameClientId = $clientMsgId !== '' && is_array($rmMeta) && ($rmMeta['client_msg_id'] ?? '') === $clientMsgId;
            $rmNorm = mb_strtolower(preg_replace('/\s+/u', ' ', trim((string) $rm['message'])) ?? '', 'UTF-8');
            $sameRecentText = ((int) $rm['age_sec'] <= 4) && ($rmNorm === $normIn);
            if ($sameClientId || $sameRecentText) {
                $ansSt = $pdo->prepare(
                    'SELECT id, message, intent, confidence FROM support_messages
                     WHERE session_id = ? AND id > ? AND sender_type = "assistant"
                     ORDER BY id ASC LIMIT 1'
                );
                $ansSt->execute([$sessionId, (int) $rm['id']]);
                $ansRow = $ansSt->fetch();
                echo json_encode([
                    'ok' => true,
                    'deduplicated' => true,
                    'message' => $ansRow ? (string) $ansRow['message'] : '',
                    'message_id' => $ansRow ? (int) $ansRow['id'] : (int) $rm['id'],
                    'customer_message_id' => (int) $rm['id'],
                    'intent' => $ansRow ? (string) ($ansRow['intent'] ?? 'dedup') : 'dedup',
                    'confidence' => $ansRow ? (float) ($ansRow['confidence'] ?? 1.0) : 1.0,
                    'status' => $pdo->query('SELECT status FROM support_sessions WHERE id=' . (int) $sessionId)->fetchColumn(),
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }
        }
    } catch (Throwable) {
    }

    $rate = $pdo->prepare('SELECT COUNT(*) FROM support_messages
                           WHERE session_id=? AND sender_type="customer" AND created_at>=DATE_SUB(NOW(), INTERVAL 1 MINUTE)');
    $rate->execute([$sessionId]);
    if ((int) $rate->fetchColumn() >= 16) {
        http_response_code(429);
        echo json_encode([
            'ok' => false,
            'error' => 'rate',
            'retry_after' => 10,
            'message' => 'ส่งข้อความเร็วเกินไปนิดนึงครับ พักประมาณ 10 วินาทีแล้วส่งต่อได้เลยนะ',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    $context = json_decode((string) ($session['context_json'] ?? '{}'), true);
    $context = is_array($context) ? $context : [];
    $orderFromText = support_extract_order_no($text);
    $phoneFromText = support_extract_phone($text);
    if ($orderFromText !== null) $input['order_no'] = $orderFromText;
    if ($phoneFromText !== null) $input['phone'] = $phoneFromText;

    $customerMessageId = support_insert_message(
        $pdo,
        $sessionId,
        'customer',
        $text,
        null,
        null,
        $clientMsgId !== '' ? ['client_msg_id' => $clientMsgId] : null
    );

    // ===== GamerShop AI Brain (Offline Local PHP+MySQL) =====
    // ใช้สมอง AI ใหม่เมื่อเปิดใช้งาน และยังคงระบบเดิมไว้เป็น Fallback หากปิด AI Brain
    if (class_exists('\\GamerShopAI\\Bootstrap')) {
        try {
            \GamerShopAI\Bootstrap::ensureReady($pdo);
            $aiEnabled = \GamerShopAI\Bootstrap::getSetting($pdo, 'enabled', '1') === '1';
            $aiAutoReply = \GamerShopAI\Bootstrap::getSetting($pdo, 'auto_reply', '1') === '1'
                && support_setting($pdo, 'auto_reply', '1') !== '0';

            if ($aiEnabled && !$aiAutoReply) {
                $pdo->prepare('UPDATE support_sessions SET status = "awaiting_admin", updated_at = NOW() WHERE id = ?')->execute([$sessionId]);
                notify_push('chat_waiting', 0, 'CHAT-' . $sessionId, '💬 ลูกค้าทักแชท (รอแอดมินตอบ)', [
                    'session_id' => $sessionId,
                    'customer'   => (string) ($session['visitor_name'] ?? 'ลูกค้า'),
                    'preview'    => mb_substr($text, 0, 120),
                ]);
                echo json_encode([
                    'ok' => true,
                    'message' => '',
                    'message_id' => 0,
                    'customer_message_id' => $customerMessageId,
                    'intent' => 'manual_admin',
                    'confidence' => 1.0,
                    'auto_reply_paused' => true,
                    'status' => 'awaiting_admin',
                ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                exit;
            }

            if ($aiEnabled && $aiAutoReply) {
                $brain = new \GamerShopAI\Brain($pdo);
                $loggedCust = customer_user();
                $custAcctId = !empty($session['customer_account_id'])
                    ? (int) $session['customer_account_id']
                    : ($loggedCust ? (int) $loggedCust['id'] : null);

                $aiRes = $brain->processMessage($text, [
                    'support_session_id' => $sessionId,
                    'customer_account_id' => $custAcctId,
                    'logged_customer' => $loggedCust,
                    'session_order_id' => !empty($session['order_id']) ? (int) $session['order_id'] : null,
                    'customer_message_id' => $customerMessageId,
                    'explicit_order_no' => $orderFromText ?? ($input['order_no'] ?? null),
                    'explicit_phone' => $phoneFromText ?? ($input['phone'] ?? null),
                ]);

                if (!empty($aiRes['ok']) && trim((string) ($aiRes['reply'] ?? '')) !== '') {
                    if (!empty($aiRes['verified_order_id'])) {
                        $pdo->prepare('UPDATE support_sessions SET order_id = ?, updated_at = NOW() WHERE id = ?')
                            ->execute([(int) $aiRes['verified_order_id'], $sessionId]);
                    }
                    if (!empty($aiRes['needs_handoff'])) {
                        $pdo->prepare('UPDATE support_sessions SET status = "awaiting_admin", assigned_admin_id = NULL, updated_at = NOW() WHERE id = ?')
                            ->execute([$sessionId]);
                        notify_push('chat_waiting', 0, 'CHAT-' . $sessionId, '💬 AI ส่งต่อลูกค้าให้แอดมิน', [
                            'session_id' => $sessionId,
                            'customer'   => (string) ($session['visitor_name'] ?? 'ลูกค้า'),
                            'preview'    => mb_substr($text, 0, 120),
                        ]);
                        $pdo->prepare('INSERT INTO support_unknowns (session_id, message, detected_intent, response_attempt, reason, status)
                                       VALUES (?, ?, ?, ?, ?, "new")')
                            ->execute([
                                $sessionId,
                                $text,
                                (string) ($aiRes['intent'] ?? 'unknown'),
                                (string) $aiRes['reply'],
                                (string) ($aiRes['trace']['decision_reason'] ?? 'AI ส่งต่อให้แอดมิน'),
                            ]);
                    }
                    $aiMeta = [
                        'engine' => 'gamershop_ai_brain',
                        'decision_id' => $aiRes['decision_id'] ?? null,
                        'emotion' => $aiRes['emotion'] ?? 'normal',
                        'action' => $aiRes['action'] ?? '',
                        'used_learned_example' => !empty($aiRes['used_learned_example']),
                    ];
                    $assistantMessageId = support_insert_message(
                        $pdo,
                        $sessionId,
                        'assistant',
                        (string) $aiRes['reply'],
                        (string) ($aiRes['intent'] ?? 'unknown'),
                        (float) ($aiRes['confidence'] ?? 0.5),
                        $aiMeta
                    );
                    $brain->attachAssistantMessageId(
                        isset($aiRes['decision_id']) ? (int) $aiRes['decision_id'] : null,
                        $assistantMessageId
                    );
                    $pdo->prepare('UPDATE support_sessions SET updated_at = NOW() WHERE id = ?')->execute([$sessionId]);

                    echo json_encode([
                        'ok' => true,
                        'message' => (string) $aiRes['reply'],
                        'message_id' => $assistantMessageId,
                        'customer_message_id' => $customerMessageId,
                        'intent' => (string) ($aiRes['intent'] ?? 'unknown'),
                        'confidence' => (float) ($aiRes['confidence'] ?? 0.5),
                        'emotion' => (string) ($aiRes['emotion'] ?? 'normal'),
                        'decision_id' => $aiRes['decision_id'] ?? null,
                        'status' => $pdo->query('SELECT status FROM support_sessions WHERE id=' . (int) $sessionId)->fetchColumn(),
                    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                    exit;
                }
            }
        } catch (Throwable $aiErr) {
            error_log('GamerShop AI Brain fallback triggered: ' . $aiErr->getMessage());
        }
    }

    $intents = support_detect_intents($text);
    $hasOrderContext = !empty($context['order_no']);
    $shortFollowup = support_is_short_order_followup($text);
    if ($orderFromText !== null || $phoneFromText !== null || $shortFollowup) {
        $intents[] = 'order_status';
    }
    $intents = array_values(array_unique(array_filter($intents, static fn ($intent) => $intent !== 'unknown')));
    if (!$intents) $intents = ['unknown'];
    $primary = $intents[0];
    $isOrderInquiry = $orderFromText !== null
        || $phoneFromText !== null
        || $shortFollowup
        || in_array('order_status', $intents, true)
        || in_array('progress_delay', $intents, true)
        || in_array('not_received', $intents, true)
        || in_array('refund', $intents, true)
        || in_array('cancel', $intents, true);
    $wantsHandoff = in_array('human_handoff', $intents, true) || in_array('admin_complaint', $intents, true);
    $frustrated = support_is_frustrated($text);
    $confidence = .55;
    $answer = '';

    if ($wantsHandoff && !$isOrderInquiry) {
        $confidence = .95;
        $contactExtras = [];
        $cPhone = trim(setting('contact_phone', ''));
        $cLine  = trim(setting('contact_line', ''));
        if ($cPhone !== '') $contactExtras[] = 'โทร ' . $cPhone;
        if ($cLine !== '')  $contactExtras[] = 'LINE ' . $cLine;
        $contactHint = ' สามารถกดปุ่ม 📞 ติดต่อแอดมิน ด้านล่างเพื่อโทรออนไลน์หาผู้จัดการได้ทันที (หรือส่งคำขอนัดเวลาสำหรับผู้บริหารระดับสูง)'
            . ($contactExtras ? ' หรือติดต่อผ่าน ' . implode(' / ', $contactExtras) : '')
            . ' ครับ';
        $answer = ($frustrated ? 'ขออภัยที่ทำให้คุณไม่สะดวกและต้องรอครับ ' : '')
            . support_setting($pdo, 'handoff', 'กำลังส่งเรื่องให้แอดมินตรวจสอบครับ')
            . $contactHint
            . ' หากเป็นเรื่องออเดอร์ ส่งเลขออเดอร์และเบอร์โทรที่ใช้สั่งมาได้เลยครับ';
        $pdo->prepare('UPDATE support_sessions SET status = "awaiting_admin", assigned_admin_id = NULL, updated_at = NOW() WHERE id = ?')->execute([$sessionId]);
        $pdo->prepare('INSERT INTO support_unknowns (session_id, message, detected_intent, response_attempt, reason, status)
                       VALUES (?, ?, ?, ?, ?, "new")')->execute([$sessionId, $text, $primary, $answer, 'ลูกค้าขอเจ้าหน้าที่หรือร้องเรียนการบริการ']);
    } else {
        $knowledge = $isOrderInquiry ? null : support_knowledge_match($pdo, $text);
        if ($knowledge) {
            [$row, $score] = $knowledge;
            $confidence = max(.55, min(.99, (float) $score));
            $answer = (string) $row['answer'];
            $primary = (string) ($row['category'] !== '' ? $row['category'] : $primary);
        } elseif ($isOrderInquiry) {
            $orderNo = support_extract_order_no((string) ($input['order_no'] ?? ''))
                ?? trim((string) ($context['order_no'] ?? ''));
            $phone = support_normalize_phone((string) ($input['phone'] ?? ($context['phone'] ?? '')));
            $wantHistory = support_wants_order_history($text);
            $loggedCustomer = customer_user();

            // กรณีถามต่อเนื่อง (เช่น "ใครยกเลิก", "ใครดูแล", "เช็กประวัติ") โดยก่อนหน้านี้ยืนยันออเดอร์ในห้องแชทนี้แล้ว
            if ($orderNo === '' && $wantHistory && !empty($session['order_id'])) {
                $prevSt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
                $prevSt->execute([(int) $session['order_id']]);
                $prevOrder = $prevSt->fetch();
                if ($prevOrder) {
                    $confidence = .96;
                    $answer = support_format_order_reply($pdo, $prevOrder, $frustrated, true, 'ข้อมูลออเดอร์');
                }
            }

            if ($answer === '' && $orderNo === '' && $loggedCustomer) {
                $custPhone = trim((string) ($loggedCustomer['phone'] ?? ''));
                if ($custPhone !== '') {
                    $mySt = $pdo->prepare('SELECT o.*
                                           FROM orders o
                                           LEFT JOIN customer_order_links l ON l.order_id = o.id
                                           WHERE l.account_id = ? OR REPLACE(REPLACE(REPLACE(o.customer_phone, "-", ""), " ", ""), "+", "") = ?
                                           ORDER BY o.id DESC LIMIT 1');
                    $mySt->execute([(int) $loggedCustomer['id'], support_normalize_phone($custPhone)]);
                } else {
                    $mySt = $pdo->prepare('SELECT o.*
                                           FROM orders o
                                           JOIN customer_order_links l ON l.order_id = o.id
                                           WHERE l.account_id = ?
                                           ORDER BY o.id DESC LIMIT 1');
                    $mySt->execute([(int) $loggedCustomer['id']]);
                }
                $myOrder = $mySt->fetch();
                if ($myOrder) {
                    $pdo->prepare('UPDATE support_sessions SET order_id = ? WHERE id = ?')->execute([(int) $myOrder['id'], $sessionId]);
                    $confidence = .95;
                    $answer = support_format_order_reply($pdo, $myOrder, $frustrated, $wantHistory, 'ออเดอร์ล่าสุดในบัญชีของคุณคือ');
                }
            }

            // กรณีสมาชิกที่ล็อกอินพิมพ์เลขออเดอร์ของตัวเองโดยไม่ได้พิมพ์เบอร์โทรซ้ำ -> ยืนยันสิทธิ์จากบัญชีสมาชิกอัตโนมัติ
            if ($answer === '' && $orderNo !== '' && $phone === '' && $loggedCustomer) {
                $candOrder = order_find_by_number($pdo, $orderNo, null);
                if ($candOrder) {
                    $owns = false;
                    $custPhoneNorm = support_normalize_phone((string) ($loggedCustomer['phone'] ?? ''));
                    if ($custPhoneNorm !== '' && $custPhoneNorm === support_normalize_phone((string) ($candOrder['customer_phone'] ?? ''))) {
                        $owns = true;
                    } else {
                        $lkSt = $pdo->prepare('SELECT 1 FROM customer_order_links WHERE account_id = ? AND order_id = ? LIMIT 1');
                        $lkSt->execute([(int) $loggedCustomer['id'], (int) $candOrder['id']]);
                        $owns = (bool) $lkSt->fetchColumn();
                    }
                    if ($owns) {
                        unset($context['order_no'], $context['order_id']);
                        $pdo->prepare('UPDATE support_sessions SET order_id = ?, context_json = ? WHERE id = ?')
                            ->execute([(int) $candOrder['id'], json_encode($context, JSON_UNESCAPED_UNICODE), $sessionId]);
                        $confidence = .98;
                        $answer = support_format_order_reply($pdo, $candOrder, $frustrated, $wantHistory);
                    }
                }
            }

            if ($answer !== '') {
                // ตอบเรียบร้อยแล้ว
            } elseif ($orderNo === '') {
                $confidence = .58;
                $answer = ($frustrated ? 'ขออภัยที่ทำให้กังวลหรือรอนานครับ ' : '')
                    . ($phone !== ''
                        ? 'ได้รับเบอร์โทรแล้วครับ กรุณาส่งเลขออเดอร์ (เช่น ORD-20261212-24D5 หรือ ORD20261212-24D5) เพื่อค้นหารายการให้ถูกต้อง'
                        : 'ช่วยส่งเลขออเดอร์ (เช่น ORD-20261212-24D5 หรือ ORD20261212-24D5) และเบอร์โทรที่ใช้สั่ง เพื่อยืนยันรายการก่อนตรวจสอบครับ');
            } elseif ($phone === '') {
                $context['order_no'] = $orderNo;
                $pdo->prepare('UPDATE support_sessions SET context_json = ? WHERE id = ?')->execute([json_encode($context, JSON_UNESCAPED_UNICODE), $sessionId]);
                $confidence = .58;
                $answer = ($frustrated ? 'ขออภัยที่ทำให้ต้องรอครับ ' : '')
                    . 'พบเลขออเดอร์ ' . $orderNo . ' แล้ว กรุณาส่งเบอร์โทรที่ใช้สั่งเพื่อยืนยันตัวตนก่อนตรวจสอบสถานะครับ';
            } else {
                $order = order_find_by_number($pdo, $orderNo, $phone);
                if (!$order) {
                    $confidence = .35;
                    $answer = 'ยังไม่พบออเดอร์ที่ตรงกับเลข ' . $orderNo . ' และเบอร์ที่ให้มาครับ กรุณาตรวจรูปแบบเลขออเดอร์/เบอร์โทรอีกครั้ง หากถูกต้องแล้วให้พิมพ์ “ขอคุยกับแอดมิน” เพื่อส่งต่อให้ตรวจสอบ';
                } else {
                    // เก็บ order_id ไว้อ้างอิงในคอลัมน์ sessions ตามเดิม แต่ไม่วาง order_no ไว้ใน context_json
                    // เพื่อไม่ให้ข้อความใหม่ถูกนำไปตรวจสอบออเดอร์เดิมซ้ำโดยอัตโนมัติ
                    unset($context['order_no'], $context['order_id']);
                    $context['phone'] = $phone;
                    $pdo->prepare('UPDATE support_sessions SET order_id = ?, visitor_phone = ?, context_json = ? WHERE id = ?')
                        ->execute([(int) $order['id'], $phone, json_encode($context, JSON_UNESCAPED_UNICODE), $sessionId]);
                    $confidence = .98;
                    $answer = support_format_order_reply($pdo, $order, $frustrated, $wantHistory);
                }
            }
        } elseif (in_array('refund', $intents, true)) {
            $confidence = .7;
            $answer = 'เรื่องเงิน/การคืนเงินจะตรวจสอบเป็นรายออเดอร์และต้องยืนยันหลักฐานการชำระเงินก่อนครับ กรุณาส่งเลขออเดอร์ เบอร์ที่ใช้สั่ง และปัญหาที่พบ';
        } elseif (in_array('cancel', $intents, true)) {
            $confidence = .68;
            $answer = 'การยกเลิกออเดอร์ตรวจสอบตามสถานะปัจจุบันและเงื่อนไขการชำระเงินครับ หากระบุเลขออเดอร์และเบอร์ที่ใช้สั่ง ระบบจะเช็กสถานะให้ แต่การยกเลิกต้องผู้ดูแลอนุมัติ';
        } elseif (in_array('payment', $intents, true)) {
            $confidence = .82;
            $ppHint = setting('promptpay_dynamic_enabled', '0') === '1'
                ? 'ระบบรองรับสแกน PromptPay QR ล็อกยอดเงินอัตโนมัติและโอนผ่านบัญชีธนาคารในหน้าขอบคุณครับ '
                : 'สามารถสแกน QR หรือโอนตามเลขบัญชีในหน้าขอบคุณได้เลยครับ ';
            $answer = $ppHint . 'เมื่อโอนเรียบร้อยแล้วให้แนบสลิปในหน้าขอบคุณหรือหน้าติดตามคำสั่งซื้อ จากนั้นแอดมินจะตรวจสอบและอัปเดตสถานะให้ครับ';
        } elseif (in_array('how_to', $intents, true)) {
            $confidence = .84;
            $answer = 'วิธีสั่งซื้อ: กดไอคอน 🛍️ สินค้า (หรือเลือกจากหน้าเว็บ) → ค้นหาเกมและเลือกแพ็กเกจ → กรอก UID/Player ID → กดสั่งซื้อ → สแกน QR ชำระเงินและแนบสลิปในหน้าขอบคุณได้เลยครับ';
        } elseif (in_array('safety', $intents, true)) {
            $confidence = .84;
            $answer = 'ไม่ควรส่งรหัสผ่าน OTP หรือรหัสเกมให้แชทหรือบุคคลใดครับ ระบบโดยปกติใช้ UID/Player ID เท่านั้น หากถูกขอข้อมูลที่ละเอียดกว่านี้ให้ส่งต่อแอดมินเพื่อยืนยันได้ทันที';
        } elseif (in_array('product', $intents, true) || ($matchedProducts = catalog_chat_match_products($pdo, $text, 3))) {
            $matchedProducts = $matchedProducts ?? catalog_chat_match_products($pdo, $text, 3);
            if ($matchedProducts) {
                $lines = [];
                foreach ($matchedProducts as $mp) {
                    $line = '• ' . $mp['name'] . ' — เริ่มต้น ฿' . number_format((float) $mp['price'], 2);
                    if (!empty($mp['packages'])) {
                        $pkTxt = [];
                        foreach ($mp['packages'] as $pk) {
                            $pkTxt[] = $pk['label'] . ' (฿' . number_format((float) $pk['price'], 2) . ')';
                        }
                        $line .= ' | แพ็กเกจ: ' . implode(', ', $pkTxt);
                    }
                    $lines[] = $line;
                }
                $primary = 'product';
                $confidence = .9;
                $answer = "พบสินค้าที่ตรงกับคำถามครับ:\n" . implode("\n", $lines)
                    . "\nกดไอคอน 🛍️ สินค้า เพื่อเลือกแพ็กเกจและกดสั่งซื้อได้ทันทีเลยครับ";
            } else {
                // ใช้คลังความจำสินค้า AI ของร้านนี้ช่วยจับคำพ้อง/คำสะกดผิด/งบราคา
                $brainHit = null;
                try {
                    require_once __DIR__ . '/includes/ai_robot_brain.php';
                    $brainHit = ai_robot_brain_search($text, false, $pdo);
                } catch (Throwable) {
                    $brainHit = null;
                }
                if ($brainHit && !empty($brainHit['best'])) {
                    $b = $brainHit['best'];
                    $primary = 'product';
                    $confidence = .88;
                    $pricePart = ((float) ($b['minPrice'] ?? 0) > 0) ? (' — เริ่มต้น ฿' . number_format((float) $b['minPrice'], 2)) : '';
                    $pkgPart = !empty($b['packages']) ? ("\nตัวเลือก/แพ็กเกจ: " . $b['packages']) : '';
                    $answer = 'พบสินค้า "' . $b['name'] . '"' . $pricePart . ' ในร้าน ' . site_name() . ' ครับ' . $pkgPart . "\nกดไอคอน 🛍️ สินค้า เพื่อเลือกสั่งซื้อได้เลยครับ";
                } else {
                    $st = $pdo->query("SELECT id, name, pricing_type, unit_price, promo_price, promo_start, promo_end FROM products
                                       WHERE status = 'published' AND deleted_at IS NULL
                                       ORDER BY is_featured DESC, sort_order ASC, id DESC LIMIT 5");
                    $products = $st->fetchAll();
                    if ($products) {
                        $minPrices = product_min_prices($products);
                        $lines = [];
                        foreach ($products as $p) {
                            [$eff] = product_effective_price($p);
                            $pid = (int) $p['id'];
                            $price = isset($minPrices[$pid]) ? (float) $minPrices[$pid] : $eff;
                            $lines[] = $p['name'] . ' เริ่มต้น ฿' . number_format($price, 2);
                        }
                        $sampleNames = implode(', ', array_slice(array_column($products, 'name'), 0, 3));
                        $confidence = .82;
                        $answer = 'สินค้ายอดนิยมในร้าน ' . site_name() . ' ครับ: ' . implode(' • ', $lines)
                            . ' — พิมพ์ชื่อสินค้าที่สนใจ (เช่น ' . $sampleNames . ') หรือกดไอคอน 🛍️ สินค้า เพื่อดูรายการทั้งหมดได้เลยครับ';
                    } else {
                        $answer = 'ขณะนี้ยังไม่มีข้อมูลสินค้าพร้อมแสดงราคาในระบบครับ';
                        $confidence = .4;
                    }
                }
            }
        } elseif (in_array('website_issue', $intents, true)) {
            $confidence = .65;
            $answer = 'ลองรีเฟรชหน้า/ปิดเปิดแท็บและใช้เบราว์เซอร์ล่าสุดก่อนครับ หากยังค้างหรือหน้าจอขาว กรุณาส่งรูปหน้าจอและอุปกรณ์/เบราว์เซอร์ที่ใช้เพื่อให้แอดมินตรวจสอบ';
        } elseif (in_array('greeting', $intents, true)) {
            $confidence = .9;
            $answer = 'สวัสดีครับ! ยินดีต้อนรับสู่ ' . site_name() . ' สามารถพิมพ์ชื่อสินค้าเพื่อเช็กราคา สอบถามสถานะออเดอร์ วิธีชำระเงิน หรือกดปุ่ม 📞 ติดต่อแอดมิน เพื่อติดต่อเจ้าหน้าที่ได้เลยครับ';
        } else {
            // ตรวจคลังความจำสินค้า AI ของร้านนี้ก่อน (รองรับร้านเช่าที่ขายสินค้าทุกประเภท + คำพ้อง/คำสะกดผิด)
            $brainFallback = null;
            try {
                require_once __DIR__ . '/includes/ai_robot_brain.php';
                $brainFallback = ai_robot_brain_search($text, false, $pdo);
            } catch (Throwable) {
                $brainFallback = null;
            }
            if ($brainFallback && !empty($brainFallback['best']) && (int) ($brainFallback['best']['score'] ?? 0) >= 64) {
                $b = $brainFallback['best'];
                $primary = 'product';
                $confidence = .86;
                $pricePart = ((float) ($b['minPrice'] ?? 0) > 0) ? (' — เริ่มต้น ฿' . number_format((float) $b['minPrice'], 2)) : '';
                $pkgPart = !empty($b['packages']) ? ("\nตัวเลือก/แพ็กเกจ: " . $b['packages']) : '';
                $answer = 'พบสินค้า "' . $b['name'] . '"' . $pricePart . ' ในร้าน ' . site_name() . ' ครับ' . $pkgPart . "\nกดไอคอน 🛍️ สินค้า เพื่อเข้าไปเลือกสั่งซื้อได้ทันทีเลยครับ";
            } elseif ($brainFallback && ($brainFallback['mode'] ?? '') === 'overview' && !empty($brainFallback['reply'])) {
                $primary = 'product';
                $confidence = .84;
                $answer = (string) $brainFallback['reply'];
            } else {
                $confidence = .35;
                $answer = support_setting($pdo, 'unknown', 'ตอนนี้ยังไม่พบข้อมูลที่ยืนยันได้ชัดเจนครับ')
                    . ' ลองพิมพ์ชื่อสินค้าที่ต้องการเช็กราคา ส่งเลขออเดอร์ หรือกดปุ่ม 📞 ติดต่อแอดมิน เพื่อคุยกับเจ้าหน้าที่ได้ครับ';
                $pdo->prepare('INSERT INTO support_unknowns (session_id, message, detected_intent, response_attempt, reason, status)
                               VALUES (?, ?, ?, ?, ?, "new")')->execute([$sessionId, $text, $primary, $answer, 'ไม่พบ knowledge ที่มีความมั่นใจเพียงพอ']);
            }
        }
        if ($isOrderInquiry && in_array('refund', $intents, true)) {
            $answer .= ' ส่วนการคืนเงินต้องให้เจ้าหน้าที่ตรวจสอบออเดอร์และหลักฐานชำระเงินก่อน ระบบยังไม่ยืนยันยอดหรือเวลาคืนเงินครับ';
        }
        if ($isOrderInquiry && in_array('cancel', $intents, true)) {
            $answer .= ' ระบบยังไม่ได้ยกเลิกออเดอร์ให้อัตโนมัติ การยกเลิกต้องตรวจสถานะและให้เจ้าหน้าที่ดำเนินการครับ';
        }
        if ($isOrderInquiry && in_array('payment', $intents, true)) {
            $answer .= ' หากเพิ่งชำระเงิน กรุณาแนบสลิปในหน้าขอบคุณ/ติดตามออเดอร์ และอย่าชำระซ้ำจนกว่าจะตรวจสถานะล่าสุดครับ';
        }
        if ($wantsHandoff && $isOrderInquiry) {
            $pdo->prepare('UPDATE support_sessions SET status = "awaiting_admin", assigned_admin_id = NULL, updated_at = NOW() WHERE id = ?')->execute([$sessionId]);
            notify_push('chat_waiting', 0, 'CHAT-' . $sessionId, '💬 ลูกค้าขอคุยกับแอดมิน', [
                'session_id' => $sessionId,
                'customer'   => (string) ($session['visitor_name'] ?? 'ลูกค้า'),
                'preview'    => mb_substr($text, 0, 120),
            ]);
            $pdo->prepare('INSERT INTO support_unknowns (session_id, message, detected_intent, response_attempt, reason, status)
                           VALUES (?, ?, ?, ?, ?, "new")')->execute([$sessionId, $text, $primary, $answer, 'ลูกค้าถามออเดอร์และร้องขอเจ้าหน้าที่']);
            $answer .= ' ส่งบทสนทนานี้ให้เจ้าหน้าที่ตรวจต่อแล้วครับ ขณะนี้ยังไม่มีเวลาตอบกลับที่ยืนยันได้';
            $confidence = max($confidence, .88);
        }
    }

    $assistantMessageId = support_insert_message($pdo, $sessionId, 'assistant', $answer, $primary, $confidence);
    $pdo->prepare('UPDATE support_sessions SET updated_at = NOW() WHERE id = ?')->execute([$sessionId]);

    echo json_encode([
        'ok'=>true,
        'message'=>$answer,
        'message_id'=>$assistantMessageId,
        'customer_message_id'=>$customerMessageId,
        'intent'=>$primary,
        'confidence'=>$confidence,
        'status'=>$pdo->query('SELECT status FROM support_sessions WHERE id=' . (int)$sessionId)->fetchColumn(),
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

http_response_code(400);
echo json_encode(['ok'=>false,'error'=>'unknown_action']);
