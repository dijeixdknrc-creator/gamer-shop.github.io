<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/refunds.php';
require_once __DIR__ . '/includes/member_otp.php';
require_once __DIR__ . '/includes/social_auth.php';

$account = require_customer();
$pdo = db();
refund_ensure_schema($pdo);
member_otp_ensure_schema($pdo);
$nameParts = member_split_name($account);
$accountId = (int) $account['id'];
$googleLinked = google_account_linked($accountId);
$tabs = ['overview','orders','refunds','chat','notifications','profile','security','settings'];
$tab = (string) ($_GET['tab'] ?? 'overview');
if (!in_array($tab, $tabs, true)) $tab = 'overview';

if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'profile') {
        $first = mb_substr(trim((string) ($_POST['first_name'] ?? '')), 0, 80);
        $last  = mb_substr(trim((string) ($_POST['last_name'] ?? '')), 0, 80);
        $name  = trim((string) ($_POST['display_name'] ?? ''));
        if ($name === '' && ($first !== '' || $last !== '')) {
            $name = trim($first . ' ' . $last);
        }
        $phone = trim((string) ($_POST['phone'] ?? ''));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120 || ($phone !== '' && !preg_match('/^[0-9+\-\s()]{8,30}$/', $phone))) {
            flash('error', 'กรุณาตรวจสอบชื่อ-นามสกุล และเบอร์โทรศัพท์ให้ถูกต้อง');
        } else {
            $pdo->prepare('UPDATE customer_accounts SET display_name=?, first_name=?, last_name=?, phone=? WHERE id=?')
                ->execute([$name, $first !== '' ? $first : null, $last !== '' ? $last : null, $phone, $accountId]);
            customer_activity_log($accountId, 'profile_update', 'แก้ไขข้อมูลโปรไฟล์ (' . $name . ')');
            flash('success', 'บันทึกข้อมูลบัญชีแล้ว');
        }
        redirect(BASE_URL . '/portal.php?tab=profile');
    }

    if ($action === 'password') {
        $current = (string) ($_POST['current_password'] ?? '');
        $password = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        $st = $pdo->prepare('SELECT password_hash FROM customer_accounts WHERE id=? AND status="active"');
        $st->execute([$accountId]);
        $hash = (string) ($st->fetchColumn() ?: '');
        if (!password_verify($current, $hash)) {
            flash('error', 'รหัสผ่านปัจจุบันไม่ถูกต้อง');
        } elseif (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
            flash('error', 'รหัสผ่านใหม่ต้องมีอย่างน้อย 10 ตัวอักษร และประกอบด้วยตัวอักษรกับตัวเลข');
        } elseif ($password !== $confirm) {
            flash('error', 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน');
        } else {
            $tokenHash = (string) ($account['token_hash'] ?? '');
            $pdo->prepare('UPDATE customer_accounts SET password_hash=?, password_changed_at=NOW() WHERE id=?')
                ->execute([password_hash($password, PASSWORD_DEFAULT), $accountId]);
            $pdo->prepare('UPDATE customer_sessions SET revoked_at=NOW()
                           WHERE account_id=? AND revoked_at IS NULL AND token_hash<>?')
                ->execute([$accountId, $tokenHash]);
            customer_activity_log($accountId, 'password_change', 'เปลี่ยนรหัสผ่านและยกเลิกเซสชันอื่น');
            if (!empty($account['email'])) {
                member_otp_send_security_notice((string) $account['email'], 'แจ้งเตือนการเปลี่ยนรหัสผ่าน', 'รหัสผ่านบัญชีสมาชิกของคุณถูกเปลี่ยนเรียบร้อยแล้ว และระบบออกจากอุปกรณ์อื่นทั้งหมดให้แล้วครับ');
            }
            flash('success', 'เปลี่ยนรหัสผ่านแล้ว ระบบออกจากระบบในอุปกรณ์อื่นให้เรียบร้อย');
        }
        redirect(BASE_URL . '/portal.php?tab=security');
    }

    if ($action === 'revoke_session') {
        $sessionId = (int) ($_POST['session_id'] ?? 0);
        $st = $pdo->prepare('SELECT id, token_hash FROM customer_sessions WHERE id=? AND account_id=? AND revoked_at IS NULL LIMIT 1');
        $st->execute([$sessionId, $accountId]);
        $targetSession = $st->fetch();
        if ($targetSession) {
            if (hash_equals((string) $account['token_hash'], (string) $targetSession['token_hash'])) {
                customer_logout();
                flash('success', 'ออกจากระบบแล้ว');
                redirect(BASE_URL . '/login.php');
            }
            $pdo->prepare('UPDATE customer_sessions SET revoked_at=NOW() WHERE id=? AND account_id=?')
                ->execute([$sessionId, $accountId]);
            customer_activity_log($accountId, 'session_revoke', 'ยกเลิกเซสชันจากอุปกรณ์อื่น');
            flash('success', 'ยกเลิกเซสชันที่เลือกแล้ว');
        }
        redirect(BASE_URL . '/portal.php?tab=security');
    }

    if ($action === 'logout_all') {
        $pdo->prepare('UPDATE customer_sessions SET revoked_at=NOW() WHERE account_id=? AND revoked_at IS NULL')
            ->execute([$accountId]);
        customer_activity_log($accountId, 'logout_all', 'ออกจากระบบทุกอุปกรณ์');
        customer_logout();
        flash('success', 'ออกจากระบบทุกอุปกรณ์แล้ว');
        redirect(BASE_URL . '/login.php');
    }

    if ($action === 'unlink_social') {
        $prov = strtolower(trim((string) ($_POST['provider'] ?? '')));
        if (in_array($prov, ['google', 'facebook', 'line'], true)) {
            social_auth_unlink_provider($pdo, $accountId, $prov);
            customer_activity_log($accountId, 'social_unlink', 'ยกเลิกการเชื่อมต่อบัญชี ' . ucfirst($prov));
            flash('success', 'ยกเลิกการเชื่อมต่อบัญชี ' . ucfirst($prov) . ' เรียบร้อยแล้ว');
        }
        redirect(BASE_URL . '/portal.php?tab=profile');
    }

    if ($action === 'preferences') {
        $theme = (string) ($_POST['theme'] ?? 'system');
        if (!in_array($theme, ['system','light','dark'], true)) $theme = 'system';
        $pdo->prepare('INSERT INTO customer_preferences (account_id, theme, personalization_enabled, order_notifications, chat_notifications)
                       VALUES (?, ?, ?, ?, ?)
                       ON DUPLICATE KEY UPDATE theme=VALUES(theme), personalization_enabled=VALUES(personalization_enabled),
                                               order_notifications=VALUES(order_notifications), chat_notifications=VALUES(chat_notifications)')
            ->execute([
                $accountId,
                $theme,
                isset($_POST['personalization_enabled']) ? 1 : 0,
                isset($_POST['order_notifications']) ? 1 : 0,
                isset($_POST['chat_notifications']) ? 1 : 0,
            ]);
        customer_activity_log($accountId, 'preferences_update', 'แก้ไขการตั้งค่าบัญชี');
        flash('success', 'บันทึกการตั้งค่าแล้ว');
        redirect(BASE_URL . '/portal.php?tab=settings');
    }

    if ($action === 'mark_notification') {
        $noticeId = (int) ($_POST['notification_id'] ?? 0);
        $pdo->prepare('UPDATE customer_notifications SET read_at=NOW() WHERE id=? AND account_id=? AND read_at IS NULL')
            ->execute([$noticeId, $accountId]);
        redirect(BASE_URL . '/portal.php?tab=notifications');
    }

    if ($action === 'mark_all_notifications') {
        $pdo->prepare('UPDATE customer_notifications SET read_at=NOW() WHERE account_id=? AND read_at IS NULL')
            ->execute([$accountId]);
        redirect(BASE_URL . '/portal.php?tab=notifications');
    }

    if ($action === 'link_order') {
        $orderNo = strtoupper(trim((string) ($_POST['order_no'] ?? '')));
        $phone = preg_replace('/\D+/', '', (string) ($_POST['phone'] ?? '')) ?: '';
        if (strlen($phone) === 11 && str_starts_with($phone, '66')) $phone = '0' . substr($phone, 2);
        $redirectTab = (string) ($_POST['redirect_tab'] ?? 'orders') === 'refunds' ? 'refunds' : 'orders';
        $st = $pdo->prepare('SELECT id, order_no FROM orders
                             WHERE REPLACE(UPPER(order_no),"-","") = REPLACE(?,"-","")
                               AND REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(customer_phone,"-","")," ",""),"+",""),"(",""),")","")=?
                             LIMIT 1');
        $st->execute([$orderNo, $phone]);
        $order = $st->fetch();
        if (!$order) {
            flash('error', 'ไม่พบออเดอร์ที่ตรงกับเลขและเบอร์โทร กรุณาตรวจสอบข้อมูลอีกครั้ง');
            redirect(BASE_URL . '/portal.php?tab=' . $redirectTab);
        } elseif (!customer_link_order($pdo, $accountId, (int) $order['id'], 'verified_order')) {
            flash('error', 'ออเดอร์นี้เชื่อมกับบัญชีอื่นแล้ว หากเป็นเจ้าของรายการให้ติดต่อเจ้าหน้าที่');
            redirect(BASE_URL . '/portal.php?tab=' . $redirectTab);
        } else {
            customer_activity_log($accountId, 'order_link', 'เชื่อมออเดอร์ ' . (string) $order['order_no'] . ' หลังยืนยันข้อมูล');
            flash('success', 'เชื่อมออเดอร์ ' . (string) $order['order_no'] . ' กับบัญชีแล้ว');
            redirect(BASE_URL . '/portal.php?tab=' . $redirectTab . ($redirectTab === 'refunds' ? '&order_id=' . (int) $order['id'] : ''));
        }
    }

    if ($action === 'refund_request') {
        $res = refund_submit_request($pdo, $accountId, (string) ($account['phone'] ?? ''), $_POST, $_FILES['evidence'] ?? null);
        flash(!empty($res['ok']) ? 'success' : 'error', (string) $res['message']);
        redirect(BASE_URL . '/portal.php?tab=refunds');
    }

    if ($action === 'refund_cancel') {
        $refundId = (int) ($_POST['refund_id'] ?? 0);
        $res = refund_cancel_by_customer($pdo, $accountId, $refundId);
        flash(!empty($res['ok']) ? 'success' : 'error', (string) $res['message']);
        redirect(BASE_URL . '/portal.php?tab=refunds');
    }

    if ($action === 'logout') {
        customer_logout();
        flash('success', 'ออกจากระบบแล้ว');
        redirect(BASE_URL . '/login.php');
    }
    http_response_code(400);
    exit('คำขอไม่ถูกต้อง');
}

$prefSt = $pdo->prepare('SELECT * FROM customer_preferences WHERE account_id=?');
$prefSt->execute([$accountId]);
$preferences = $prefSt->fetch() ?: ['theme'=>'system','personalization_enabled'=>1,'order_notifications'=>1,'chat_notifications'=>1];
$statsSt = $pdo->prepare("SELECT COUNT(*) AS total,
                                 COALESCE(SUM(o.status IN ('new','awaiting_payment','paid','processing')),0) AS active,
                                 COALESCE(SUM(o.status='completed'),0) AS completed,
                                 COALESCE(SUM(o.status='cancelled'),0) AS cancelled
                          FROM customer_order_links l JOIN orders o ON o.id=l.order_id
                          WHERE l.account_id=?");
$statsSt->execute([$accountId]);
$stats = $statsSt->fetch() ?: ['total'=>0,'active'=>0,'completed'=>0,'cancelled'=>0];
$refundCountSt = $pdo->prepare('SELECT COUNT(*) FROM customer_refund_requests WHERE account_id=? AND status IN ("pending","approved")');
$refundCountSt->execute([$accountId]);
$pendingRefundCount = (int) $refundCountSt->fetchColumn();
$unreadSt = $pdo->prepare('SELECT COUNT(*) FROM customer_notifications WHERE account_id=? AND read_at IS NULL');
$unreadSt->execute([$accountId]);
$unreadCount = (int) $unreadSt->fetchColumn();

$orderFilter = (string) ($_GET['state'] ?? 'all');
$orderSearch = trim((string) ($_GET['q'] ?? ''));
$orderWhere = ['l.account_id = ?'];
$orderParams = [$accountId];
if ($orderSearch !== '') {
    $orderWhere[] = 'o.order_no LIKE ?';
    $orderParams[] = '%' . $orderSearch . '%';
}
if ($orderFilter === 'active') $orderWhere[] = "o.status IN ('new','awaiting_payment','paid','processing')";
elseif ($orderFilter === 'completed') $orderWhere[] = "o.status='completed'";
elseif ($orderFilter === 'cancelled') $orderWhere[] = "o.status='cancelled'";
elseif ($orderFilter === 'issue') $orderWhere[] = "o.payment_status='rejected'";
elseif ($orderFilter === 'refunded') $orderWhere[] = 'EXISTS (SELECT 1 FROM customer_refund_requests r WHERE r.order_id=o.id AND r.account_id=l.account_id AND r.status="completed")';
$orderWhereSql = implode(' AND ', $orderWhere);
$page = max(1, (int) ($_GET['p'] ?? 1));
$perPage = 15;
$countSt = $pdo->prepare('SELECT COUNT(*) FROM customer_order_links l JOIN orders o ON o.id=l.order_id WHERE ' . $orderWhereSql);
$countSt->execute($orderParams);
$orderTotal = (int) $countSt->fetchColumn();
$pages = max(1, (int) ceil($orderTotal / $perPage));
$page = min($page, $pages);
$orderSt = $pdo->prepare('SELECT o.id,o.order_no,o.product_name,o.selected_option,o.qty,o.total,o.status,o.payment_status,o.created_at
                          FROM customer_order_links l JOIN orders o ON o.id=l.order_id
                          WHERE ' . $orderWhereSql . ' ORDER BY o.id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
$orderSt->execute($orderParams);
$orders = $orderSt->fetchAll();

$selectedOrder = null;
$orderItems = [];
$orderValues = [];
$orderLogs = [];
$refundForOrder = null;
if ($tab === 'orders' && !empty($_GET['order_id'])) {
    $orderId = (int) $_GET['order_id'];
    $st = $pdo->prepare('SELECT o.* FROM orders o JOIN customer_order_links l ON l.order_id=o.id
                         WHERE l.account_id=? AND o.id=? LIMIT 1');
    $st->execute([$accountId, $orderId]);
    $selectedOrder = $st->fetch() ?: null;
    if ($selectedOrder) {
        $st = $pdo->prepare('SELECT * FROM order_items WHERE order_id=? ORDER BY id');
        $st->execute([$orderId]);
        $orderItems = $st->fetchAll();
        $st = $pdo->prepare('SELECT field_label, field_type, field_value, file_path FROM order_form_values WHERE order_id=? ORDER BY id');
        $st->execute([$orderId]);
        $orderValues = $st->fetchAll();
        $st = $pdo->prepare('SELECT from_status, to_status, note, created_at FROM order_logs WHERE order_id=? ORDER BY id');
        $st->execute([$orderId]);
        $orderLogs = $st->fetchAll();
        $st = $pdo->prepare('SELECT * FROM customer_refund_requests WHERE account_id=? AND order_id=? ORDER BY id DESC LIMIT 1');
        $st->execute([$accountId, $orderId]);
        $refundForOrder = $st->fetch() ?: null;
    }
}

$notifications = [];
if ($tab === 'notifications') {
    $st = $pdo->prepare('SELECT * FROM customer_notifications WHERE account_id=? ORDER BY id DESC LIMIT 100');
    $st->execute([$accountId]);
    $notifications = $st->fetchAll();
}
$refunds = [];
$eligibleRefundOrders = [];
$preselectRefundOrderId = (int) ($_GET['order_id'] ?? 0);
if ($tab === 'refunds') {
    $st = $pdo->prepare('SELECT r.*, o.order_no, o.product_name, o.total AS order_total, o.status AS order_status,
                                a.display_name AS resolved_by_name
                         FROM customer_refund_requests r
                         JOIN orders o ON o.id = r.order_id
                         LEFT JOIN admins a ON a.id = r.resolved_by
                         WHERE r.account_id = ?
                         ORDER BY r.id DESC LIMIT 50');
    $st->execute([$accountId]);
    $refunds = $st->fetchAll();
    $eligibleRefundOrders = refund_eligible_orders($pdo, $accountId, (string) ($account['phone'] ?? ''));
}
$recentOrders = array_slice($orders, 0, 5);
$recentNotifications = [];
if ($tab === 'overview') {
    $st = $pdo->prepare('SELECT * FROM customer_notifications WHERE account_id=? ORDER BY id DESC LIMIT 5');
    $st->execute([$accountId]);
    $recentNotifications = $st->fetchAll();
}
$sessions = [];
if ($tab === 'security') {
    $st = $pdo->prepare('SELECT id,user_agent,created_at,last_seen_at,expires_at,token_hash FROM customer_sessions
                         WHERE account_id=? AND revoked_at IS NULL AND expires_at>NOW() ORDER BY last_seen_at DESC');
    $st->execute([$accountId]);
    $sessions = $st->fetchAll();
}
/* แนะนำสินค้าจากหมวดที่เคยสั่ง — ทำงานเฉพาะเมื่อลูกค้าเปิดการปรับแต่ง */
$suggestedProducts = [];
if ($tab === 'overview' && !empty($preferences['personalization_enabled'])) {
    $suggestSt = $pdo->prepare('SELECT DISTINCT p.id, p.name, p.slug, p.short_desc
                                FROM customer_order_links l
                                JOIN orders o ON o.id = l.order_id
                                JOIN products bought ON bought.id = o.product_id
                                JOIN products p ON p.category_id = bought.category_id AND p.id <> bought.id
                                WHERE l.account_id = ? AND p.status = "published" AND p.deleted_at IS NULL
                                ORDER BY p.is_featured DESC, p.id DESC LIMIT 4');
    $suggestSt->execute([$accountId]);
    $suggestedProducts = $suggestSt->fetchAll();
    if (!$suggestedProducts) {
        $fallbackSt = $pdo->prepare('SELECT id, name, slug, short_desc FROM products
                                     WHERE status="published" AND deleted_at IS NULL AND is_featured=1
                                     ORDER BY id DESC LIMIT 4');
        $fallbackSt->execute();
        $suggestedProducts = $fallbackSt->fetchAll();
    }
}

$chatSessions = [];
if ($tab === 'chat') {
    $st = $pdo->prepare('SELECT id,public_key,status,last_message_at,created_at FROM support_sessions
                         WHERE customer_account_id=? ORDER BY COALESCE(last_message_at,created_at) DESC LIMIT 30');
    $st->execute([$accountId]);
    $chatSessions = $st->fetchAll();
}

$pageTitle = 'บัญชีของฉัน - ' . site_name();
$metaDesc = 'จัดการบัญชีและดูประวัติออเดอร์ที่เชื่อมกับสมาชิก';
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
$tabLabels = [
    'overview'=>'ภาพรวม','orders'=>'ออเดอร์','refunds'=>'คำขอคืนเงิน','chat'=>'แชทกับร้าน',
    'notifications'=>'แจ้งเตือน','profile'=>'โปรไฟล์','security'=>'ความปลอดภัย','settings'=>'ตั้งค่า',
];
$tabIconNames = ['overview'=>'home','orders'=>'orders','refunds'=>'refund','chat'=>'chat','notifications'=>'bell','profile'=>'user','security'=>'lock','settings'=>'settings'];
$payStatusTh = ['unpaid'=>'ยังไม่ชำระ','pending'=>'รอตรวจสลิป','verified'=>'ยืนยันชำระแล้ว','rejected'=>'สลิปไม่ผ่าน'];
$chatStatusTh = ['open'=>'กำลังสนทนา','awaiting_admin'=>'รอแอดมินตอบ','closed'=>'ปิดบทสนทนา'];
$accountInitial = mb_strtoupper(mb_substr((string) $account['display_name'], 0, 1));
?>
<section class="portal-page wrap" data-theme="<?= e((string)$preferences['theme']) ?>">
  <div class="portal-shell">
    <aside class="portal-sidebar">
      <a class="portal-user" href="<?= BASE_URL ?>/portal.php?tab=profile" title="ดูและจัดการโปรไฟล์">
        <span class="portal-avatar" data-gs-avatar-slot="1" data-gs-initial="<?= e($accountInitial) ?>"><?= customer_avatar_inner($account) ?></span>
        <span class="portal-user-meta"><strong><?= e($account['display_name']) ?></strong><small>@<?= e($account['username']) ?></small></span>
      </a>
      <nav class="portal-nav" aria-label="เมนูบัญชีลูกค้า">
        <?php foreach ($tabLabels as $key=>$label): ?><a class="<?= $tab===$key?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=<?= e($key) ?>"><span class="pnav-ico" data-ico="<?= e($tabIconNames[$key]) ?>" aria-hidden="true"><?= ui_icon($tabIconNames[$key], 17) ?></span><span class="pnav-txt"><?= e($label) ?></span><?= $key==='notifications' ? ' <b class="pnav-badge" data-customer-notify-badge'.($unreadCount?'':' hidden').'>'.(int)$unreadCount.'</b>' : '' ?><?= $key==='refunds' && $pendingRefundCount > 0 ? ' <b class="pnav-badge is-amber">'.(int)$pendingRefundCount.'</b>' : '' ?></a><?php endforeach; ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="portal-logout" type="submit"><span class="pnav-ico" data-ico="logout" aria-hidden="true"><?= ui_icon('logout', 17) ?></span><span class="pnav-txt">ออกจากระบบ</span></button></form>
      </nav>
    </aside>

    <div class="portal-content">
      <div class="portal-head">
        <div>
          <h1><span class="portal-head-ico" aria-hidden="true"><?= ui_icon($tabIconNames[$tab], 22) ?></span> <?= e($tabLabels[$tab]) ?></h1>
          <p>บัญชี <?= e(site_name()) ?> · สมัครเมื่อ <?= e(date('d/m/Y', strtotime((string)$account['created_at']))) ?></p>
        </div>
        <div class="portal-head-actions">
          <button class="btn btn-outline btn-sm" type="button" onclick="openPhoneProfile('profile')"><?= ui_icon('smartphone', 15) ?> โหมดโทรศัพท์</button>
          <a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/index.php"><?= ui_icon('products', 15) ?> เลือกซื้อสินค้า</a>
        </div>
      </div>

      <?php if ($tab === 'overview'): ?>
        <div class="portal-stats">
          <div class="portal-stat is-blue"><span>ออเดอร์ที่เชื่อมบัญชี</span><strong><?= (int)$stats['total'] ?></strong></div>
          <div class="portal-stat is-amber"><span>กำลังดำเนินการ</span><strong><?= (int)$stats['active'] ?></strong></div>
          <div class="portal-stat is-green"><span>สำเร็จ</span><strong><?= (int)$stats['completed'] ?></strong></div>
          <div class="portal-stat is-rose"><span>คำขอคืนเงินค้างอยู่</span><strong><?= $pendingRefundCount ?></strong></div>
        </div>
        <div class="portal-card">
          <h2>ออเดอร์ล่าสุด</h2>
          <?php if (!$recentOrders): ?><div class="portal-empty">ยังไม่มีออเดอร์ที่เชื่อมกับบัญชีนี้ <a href="<?= BASE_URL ?>/portal.php?tab=orders">เชื่อมออเดอร์เดิม</a> หรือสั่งซื้อแบบ Guest ได้ตามปกติ</div>
          <?php else: ?><div class="portal-order-list"><?php foreach ($recentOrders as $o): ?>
            <div class="portal-order-card">
              <div><strong><?= e($o['order_no']) ?></strong><small><?= e($o['product_name']) ?><?= $o['selected_option'] ? ' · ' . e($o['selected_option']) : '' ?></small></div>
              <div><strong><?= money($o['total']) ?></strong><small>ยอดรวม</small></div>
              <div><span class="status-pill st-<?= e($o['status']) ?>"><?= e(status_label((string)$o['status'])) ?></span></div>
              <div><strong><?= e(date('d/m/Y', strtotime((string)$o['created_at']))) ?></strong><small>วันที่สั่ง</small></div>
              <a class="btn btn-sm" href="<?= BASE_URL ?>/portal.php?tab=orders&order_id=<?= (int)$o['id'] ?>">รายละเอียด</a>
            </div>
          <?php endforeach; ?></div><p style="margin:14px 0 0"><a href="<?= BASE_URL ?>/portal.php?tab=orders">ดูออเดอร์ทั้งหมด →</a></p><?php endif; ?>
        </div>
        <div class="portal-card"><h2>แจ้งเตือนล่าสุด</h2>
          <?php if (!$recentNotifications): ?><p class="muted small">ยังไม่มีการแจ้งเตือน</p><?php else: ?><div class="portal-notice-list"><?php foreach ($recentNotifications as $n): ?><div class="portal-notice <?= $n['read_at']===null?'is-unread':'' ?>"><strong><?= e($n['title']) ?></strong><p><?= e($n['body']) ?></p><time><?= e(date('d/m/Y H:i',strtotime((string)$n['created_at']))) ?></time></div><?php endforeach; ?></div><?php endif; ?>
        </div>
        <?php if ($suggestedProducts): ?>
          <div class="portal-card"><h2>สินค้าที่อาจสนใจ</h2><p class="muted small">แนะนำจากหมวดหมู่ที่เคยสั่ง หรือสินค้าแนะนำของร้าน ปิดการปรับแต่งได้ในการตั้งค่า</p>
            <div class="portal-notice-list"><?php foreach ($suggestedProducts as $sp): ?><div class="portal-notice"><strong><a href="<?= BASE_URL ?>/product.php?slug=<?= e($sp['slug']) ?>"><?= e($sp['name']) ?></a></strong><p><?= e($sp['short_desc'] ?: 'ดูรายละเอียดสินค้า') ?></p></div><?php endforeach; ?></div>
          </div>
        <?php endif; ?>

      <?php elseif ($tab === 'orders'): ?>
        <?php if ($selectedOrder): ?>
          <div class="portal-card">
            <div class="portal-head"><div><h2><?= e($selectedOrder['order_no']) ?></h2><p><?= e($selectedOrder['product_name']) ?> · <?= e(date('d/m/Y H:i',strtotime((string)$selectedOrder['created_at']))) ?></p></div><a class="btn btn-sm" href="<?= BASE_URL ?>/portal.php?tab=orders">กลับรายการ</a></div>
            <div class="portal-stats">
              <div class="portal-stat"><span>ยอดชำระ</span><strong><?= money($selectedOrder['total']) ?></strong></div>
              <div class="portal-stat"><span>สถานะ</span><strong><?= e(status_label((string)$selectedOrder['status'])) ?></strong></div>
              <div class="portal-stat"><span>ชำระเงิน</span><strong><?= e($payStatusTh[(string)$selectedOrder['payment_status']] ?? (string)$selectedOrder['payment_status']) ?></strong></div>
              <div class="portal-stat"><span>จำนวน</span><strong><?= (int)$selectedOrder['qty'] ?></strong></div>
            </div>
            <h3>รายการสินค้า</h3>
            <div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>สินค้า</th><th>ตัวเลือก</th><th>จำนวน</th><th>ราคา</th><th>รวม</th></tr></thead><tbody>
              <?php foreach ($orderItems as $item): ?><tr><td data-label="สินค้า"><?= e($item['product_name']) ?></td><td data-label="ตัวเลือก"><?= e((string)($item['option_label']??'')) ?></td><td data-label="จำนวน"><?= (int)$item['qty'] ?></td><td data-label="ราคา"><?= money($item['price']) ?></td><td data-label="รวม"><?= money($item['line_total']) ?></td></tr><?php endforeach; ?>
            </tbody></table></div>
            <?= render_order_deliveries_box(db(), $selectedOrder, false) ?>
            <?php if ($orderValues): ?><div class="portal-card"><h3>ข้อมูลที่ส่งในออเดอร์</h3><div class="info-list"><?php foreach($orderValues as $v): ?><div class="row"><span><?= e($v['field_label']) ?></span><span><?= e($v['field_value']) ?><?php if($v['file_path']): ?> · <a href="<?= e(media_url((string)$v['file_path'])) ?>" target="_blank" rel="noopener">ดูไฟล์แนบ</a><?php endif; ?></span></div><?php endforeach; ?></div></div><?php endif; ?>
            <div class="portal-card"><h3>ประวัติสถานะ</h3><?php if (!$orderLogs): ?><p class="muted small">ยังไม่มีรายการเปลี่ยนสถานะเพิ่มเติม</p><?php else: ?><div class="info-list"><?php foreach($orderLogs as $log): ?><div class="row"><span><?= e(status_label((string)$log['to_status'])) ?><?= $log['note'] ? ' · ' . e($log['note']) : '' ?></span><span><?= e(date('d/m/Y H:i',strtotime((string)$log['created_at']))) ?></span></div><?php endforeach; ?></div><?php endif; ?></div>
            <?php if (refund_order_is_eligible($selectedOrder) && (!$refundForOrder || in_array((string) $refundForOrder['status'], ['rejected', 'cancelled'], true))): ?>
              <div class="portal-card">
                <h3>↩ ขอคืนเงินสำหรับออเดอร์นี้</h3>
                <p class="muted small">กรอกช่องทางรับเงินคืนและสาเหตุให้ครบถ้วน เจ้าหน้าที่จะตรวจสอบและแจ้งผลให้ทราบครับ</p>
                <form method="post" enctype="multipart/form-data" class="portal-fields">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="refund_request">
                  <input type="hidden" name="order_id" value="<?= (int) $selectedOrder['id'] ?>">
                  <label class="f-label">สาเหตุหลัก
                    <select name="reason_preset" required>
                      <?php foreach (refund_reason_presets() as $rk => $rl): ?>
                        <option value="<?= e($rk) ?>"><?= e($rl) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="f-label">ยอดขอคืน (เว้นว่าง = คืนเต็มยอด <?= money($selectedOrder['total']) ?>)
                    <input type="number" step="0.01" min="0.01" max="<?= e((string) $selectedOrder['total']) ?>" name="requested_amount" placeholder="<?= e(number_format((float) $selectedOrder['total'], 2, '.', '')) ?>">
                  </label>
                  <label class="f-label full">รายละเอียดเพิ่มเติม
                    <textarea name="reason" rows="2" maxlength="1000" placeholder="อธิบายปัญหาที่พบเพิ่มเติม เช่น ไอดีเกม เวลาที่โอน หรือรายละเอียดที่ต้องการให้ตรวจสอบ"></textarea>
                  </label>
                  <label class="f-label">ช่องทางรับเงินคืน
                    <select name="refund_channel" required>
                      <?php foreach (refund_channels() as $ck => $cl): ?>
                        <option value="<?= e($ck) ?>"><?= e($cl) ?></option>
                      <?php endforeach; ?>
                    </select>
                  </label>
                  <label class="f-label">เลขบัญชี / เบอร์พร้อมเพย์รับเงินคืน
                    <input type="text" name="refund_account_no" maxlength="80" required placeholder="เช่น 08x-xxx-xxxx หรือเลขบัญชี">
                  </label>
                  <label class="f-label">ชื่อบัญชีผู้รับเงินคืน
                    <input type="text" name="refund_account_name" maxlength="150" required value="<?= e((string) $account['display_name']) ?>" placeholder="ชื่อ-นามสกุล เจ้าของบัญชี">
                  </label>
                  <label class="f-label">แนบรูปหลักฐาน (ไม่บังคับ)
                    <input type="file" name="evidence" accept="image/jpeg,image/png,image/webp,image/gif">
                  </label>
                  <div class="full"><button class="btn btn-primary" type="submit">↩ ส่งคำขอคืนเงินให้เจ้าหน้าที่ตรวจ</button></div>
                </form>
              </div>
            <?php elseif ($refundForOrder): ?>
              <?php $rm = refund_status_meta((string) $refundForOrder['status']); ?>
              <div class="portal-card">
                <h3>คำขอคืนเงิน #<?= (int) $refundForOrder['id'] ?></h3>
                <p style="margin:6px 0"><span style="display:inline-block;padding:4px 10px;border-radius:999px;font-size:.82rem;font-weight:700;background:<?= $rm['bg'] ?>;color:<?= $rm['fg'] ?>;border:1px solid <?= $rm['border'] ?>"><?= $rm['icon'] ?> <?= e($rm['label']) ?></span></p>
                <p class="small">ยอดที่ขอ: <strong><?= money((float) ($refundForOrder['requested_amount'] ?? $selectedOrder['total'])) ?></strong><?= $refundForOrder['approved_amount'] !== null ? ' · ยอดอนุมัติ: <strong style="color:#15803d">' . money((float) $refundForOrder['approved_amount']) . '</strong>' : '' ?></p>
                <?php if (!empty($refundForOrder['admin_note'])): ?><p class="small muted">หมายเหตุแอดมิน: <?= e((string) $refundForOrder['admin_note']) ?></p><?php endif; ?>
                <?php if (!empty($refundForOrder['refund_slip_image'])): ?><p class="small"><a class="btn btn-sm btn-outline" href="<?= e(media_url((string) $refundForOrder['refund_slip_image'])) ?>" target="_blank" rel="noopener">🧾 ดูสลิปโอนเงินคืน</a></p><?php endif; ?>
                <div style="margin-top:8px"><a class="btn btn-sm" href="<?= BASE_URL ?>/portal.php?tab=refunds">ดูหน้าคำขอคืนเงินทั้งหมด →</a></div>
              </div>
            <?php endif; ?>
            <div class="portal-card"><h3>ติดต่อร้านเกี่ยวกับออเดอร์</h3><p class="muted small">หากพบปัญหา ให้ติดต่อเจ้าหน้าที่พร้อมเลขออเดอร์นี้</p><a class="btn btn-primary btn-sm" href="<?= BASE_URL ?>/customer_chat.php?order_id=<?= (int)$selectedOrder['id'] ?>">เปิดแชท</a></div>
          </div>
        <?php else: ?>
          <div class="portal-card">
            <form method="get" class="portal-toolbar"><input type="hidden" name="tab" value="orders"><input type="search" name="q" value="<?= e($orderSearch) ?>" placeholder="ค้นหาเลขออเดอร์"><select name="state"><option value="all" <?= $orderFilter==='all'?'selected':'' ?>>ทุกสถานะ</option><?php foreach(['active'=>'กำลังดำเนินการ','completed'=>'สำเร็จ','cancelled'=>'ยกเลิก','issue'=>'มีปัญหา','refunded'=>'คืนเงินแล้ว'] as $k=>$label): ?><option value="<?= e($k) ?>" <?= $orderFilter===$k?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="btn btn-sm" type="submit">ค้นหา</button></form>
            <?php if (!$orders): ?><div class="portal-empty">ไม่พบออเดอร์ที่เชื่อมกับบัญชีนี้</div><?php else: ?><div class="portal-order-list"><?php foreach ($orders as $o): ?><div class="portal-order-card"><div><strong><?= e($o['order_no']) ?></strong><small><?= e($o['product_name']) ?><?= $o['selected_option'] ? ' · ' . e($o['selected_option']) : '' ?></small></div><div><strong><?= money($o['total']) ?></strong><small>ยอดรวม</small></div><div><span class="status-pill st-<?= e($o['status']) ?>"><?= e(status_label((string)$o['status'])) ?></span></div><div><strong><?= e(date('d/m/Y H:i',strtotime((string)$o['created_at']))) ?></strong><small>วันที่สั่ง</small></div><a class="btn btn-sm" href="<?= BASE_URL ?>/portal.php?tab=orders&order_id=<?= (int)$o['id'] ?>">รายละเอียด</a></div><?php endforeach; ?></div>
              <?php if($pages>1):?><div class="portal-pagination"><?php for($p=1;$p<=$pages;$p++):?><a href="<?= BASE_URL ?>/portal.php?tab=orders&p=<?= $p ?>&state=<?= e($orderFilter) ?>&q=<?= e(urlencode($orderSearch)) ?>"<?= $p===$page?' aria-current="page"':'' ?>><?= $p ?></a><?php endfor;?></div><?php endif;?>
            <?php endif; ?>
          </div>
          <div class="portal-card"><h2>เชื่อมออเดอร์เดิม</h2><p class="muted small">ยืนยันด้วยเลขออเดอร์และเบอร์โทรที่ใช้สั่ง ระบบจะเชื่อมเฉพาะออเดอร์นั้น ไม่เปิดออเดอร์อื่นที่ใช้เบอร์เดียวกันโดยอัตโนมัติ</p><form method="post" class="portal-fields"><?= csrf_field() ?><input type="hidden" name="action" value="link_order"><label class="f-label">เลขออเดอร์<input name="order_no" placeholder="ORD-YYYYMMDD-XXXX" required></label><label class="f-label">เบอร์โทรที่ใช้สั่ง<input name="phone" type="tel" inputmode="tel" required></label><div class="full"><button class="btn btn-primary" type="submit">ยืนยันและเชื่อมออเดอร์</button></div></form></div>
        <?php endif; ?>

      <?php elseif ($tab === 'refunds'): ?>
        <?php
        $rfStats = ['pending' => 0, 'approved' => 0, 'completed' => 0, 'total' => count($refunds)];
        foreach ($refunds as $rf) {
            $stKey = (string) $rf['status'];
            if (isset($rfStats[$stKey])) {
                $rfStats[$stKey]++;
            }
        }
        ?>
        <div class="portal-stats">
          <div class="portal-stat"><span>รอตรวจสอบ</span><strong><?= $rfStats['pending'] ?></strong></div>
          <div class="portal-stat"><span>อนุมัติแล้ว (รอโอน)</span><strong><?= $rfStats['approved'] ?></strong></div>
          <div class="portal-stat"><span>คืนเงินสำเร็จ</span><strong><?= $rfStats['completed'] ?></strong></div>
          <div class="portal-stat"><span>คำขอทั้งหมด</span><strong><?= $rfStats['total'] ?></strong></div>
        </div>

        <div class="portal-card" id="refundFormCard">
          <div class="portal-head">
            <div>
              <h2>↩ ส่งคำขอคืนเงินใหม่</h2>
              <p class="muted small">เลือกคำสั่งซื้อที่ชำระเงินแล้ว ระบุสาเหตุ และกรอกบัญชีรับเงินคืนเพื่อให้เจ้าหน้าที่ตรวจสอบและโอนคืนครับ</p>
            </div>
          </div>

          <?php if ($eligibleRefundOrders): ?>
            <form method="post" enctype="multipart/form-data" class="portal-fields" id="portalRefundForm">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="refund_request">

              <label class="f-label full">เลือกคำสั่งซื้อที่ต้องการขอคืนเงิน
                <select name="order_id" id="refundOrderSelect" required>
                  <option value="">-- เลือกคำสั่งซื้อ --</option>
                  <?php foreach ($eligibleRefundOrders as $eo): ?>
                    <option value="<?= (int) $eo['id'] ?>"
                            data-total="<?= e(number_format((float) $eo['total'], 2, '.', '')) ?>"
                            <?= $preselectRefundOrderId === (int) $eo['id'] ? 'selected' : '' ?>>
                      <?= e($eo['order_no']) ?> · <?= e($eo['product_name']) ?><?= !empty($eo['selected_option']) ? ' (' . e($eo['selected_option']) . ')' : '' ?> — <?= money($eo['total']) ?> [<?= e(status_label((string) $eo['status'])) ?>]
                    </option>
                  <?php endforeach; ?>
                </select>
              </label>

              <label class="f-label">รูปแบบยอดคืนเงิน
                <select name="amount_mode" id="refundAmountMode">
                  <option value="full">ขอคืนเต็มจำนวนตามยอดออเดอร์</option>
                  <option value="partial">ระบุยอดขอคืนบางส่วน</option>
                </select>
              </label>

              <label class="f-label" id="refundAmountWrap">ยอดที่ต้องการขอคืน (บาท)
                <input type="number" step="0.01" min="0.01" name="requested_amount" id="refundAmountInput" placeholder="ระบบจะเติมยอดเต็มให้อัตโนมัติ" readonly>
              </label>

              <label class="f-label full">สาเหตุที่ขอคืนเงิน
                <select name="reason_preset" id="refundReasonPreset" required>
                  <?php foreach (refund_reason_presets() as $rk => $rl): ?>
                    <option value="<?= e($rk) ?>"><?= e($rl) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>

              <label class="f-label full">รายละเอียดเพิ่มเติม
                <textarea name="reason" id="refundReasonDetail" rows="3" maxlength="1000" placeholder="ระบุรายละเอียดปัญหา เช่น เติมไม่เข้าหลังผ่านไป 30 นาที, ไอดีเกม, หรือหมายเหตุเพิ่มเติม"></textarea>
              </label>

              <label class="f-label">ช่องทางรับเงินคืน
                <select name="refund_channel" required>
                  <?php foreach (refund_channels() as $ck => $cl): ?>
                    <option value="<?= e($ck) ?>"><?= e($cl) ?></option>
                  <?php endforeach; ?>
                </select>
              </label>

              <label class="f-label">เลขบัญชี / เบอร์พร้อมเพย์รับเงินคืน
                <input type="text" name="refund_account_no" maxlength="80" required placeholder="เช่น 08x-xxx-xxxx หรือ 123-4-56789-0">
              </label>

              <label class="f-label">ชื่อบัญชีผู้รับเงินคืน
                <input type="text" name="refund_account_name" maxlength="150" required value="<?= e((string) $account['display_name']) ?>" placeholder="ชื่อ-นามสกุล เจ้าของบัญชี">
              </label>

              <label class="f-label">แนบรูปหลักฐานเพิ่มเติม (ไม่บังคับ, สูงสุด 5MB)
                <input type="file" name="evidence" accept="image/jpeg,image/png,image/webp,image/gif">
              </label>

              <div class="full" style="display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin-top:4px">
                <button class="btn btn-primary" type="submit">↩ ส่งคำขอคืนเงิน</button>
                <span class="muted small">เจ้าหน้าที่จะตรวจสอบหลักฐานและโอนเงินคืนตามคิวครับ</span>
              </div>
            </form>
            <script>
            (function () {
              var sel = document.getElementById('refundOrderSelect');
              var mode = document.getElementById('refundAmountMode');
              var inp = document.getElementById('refundAmountInput');
              var preset = document.getElementById('refundReasonPreset');
              var detail = document.getElementById('refundReasonDetail');
              function syncAmt() {
                if (!sel || !mode || !inp) return;
                var opt = sel.options[sel.selectedIndex];
                var total = opt ? (opt.getAttribute('data-total') || '') : '';
                if (total) inp.max = total;
                if (mode.value === 'full') {
                  inp.value = total;
                  inp.readOnly = true;
                  inp.required = false;
                } else {
                  inp.readOnly = false;
                  inp.required = true;
                  if (!inp.value && total) inp.value = total;
                }
              }
              function syncReason() {
                if (!preset || !detail) return;
                detail.required = (preset.value.indexOf('อื่น') === 0);
              }
              if (sel) sel.addEventListener('change', syncAmt);
              if (mode) mode.addEventListener('change', syncAmt);
              if (preset) preset.addEventListener('change', syncReason);
              syncAmt();
              syncReason();
            })();
            </script>
          <?php else: ?>
            <div class="portal-empty" style="text-align:left;padding:16px">
              <strong>ยังไม่มีออเดอร์ที่พร้อมส่งคำขอคืนเงินในบัญชีนี้</strong>
              <p class="muted small" style="margin:6px 0 0">ออเดอร์ที่จะขอคืนเงินได้ต้องมีการยืนยันการชำระเงินแล้ว หากคุณสั่งซื้อแบบไม่ได้ล็อกอิน สามารถกรอกเลขออเดอร์และเบอร์โทรด้านล่างเพื่อดึงออเดอร์มาขอคืนเงินได้ทันทีครับ</p>
            </div>
          <?php endif; ?>

          <details style="margin-top:14px" <?= $eligibleRefundOrders ? '' : 'open' ?>>
            <summary style="cursor:pointer;font-weight:700;font-size:.9rem;color:var(--blue)">🔗 ไม่พบออเดอร์ในรายการ? กดเพื่อดึงออเดอร์ด้วยเลขออเดอร์และเบอร์โทร</summary>
            <form method="post" class="portal-fields" style="margin-top:12px">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="link_order">
              <input type="hidden" name="redirect_tab" value="refunds">
              <label class="f-label">เลขที่คำสั่งซื้อ
                <input name="order_no" placeholder="เช่น ORD-20261212-XXXX" required>
              </label>
              <label class="f-label">เบอร์โทรที่ใช้สั่งซื้อ
                <input name="phone" type="tel" inputmode="tel" value="<?= e((string) $account['phone']) ?>" placeholder="08x-xxx-xxxx" required>
              </label>
              <div class="full"><button class="btn btn-outline btn-sm" type="submit">ยืนยันและดึงออเดอร์มาขอคืนเงิน</button></div>
            </form>
          </details>
        </div>

        <div class="portal-card">
          <h2>📋 ประวัติคำขอคืนเงินของคุณ</h2>
          <?php if (!$refunds): ?>
            <div class="portal-empty">ยังไม่มีประวัติคำขอคืนเงิน</div>
          <?php else: ?>
            <div style="display:flex;flex-direction:column;gap:12px">
              <?php foreach ($refunds as $r): ?>
                <?php $rm = refund_status_meta((string) $r['status']); ?>
                <div style="border:1px solid var(--line,#e2e8f0);border-radius:12px;padding:14px 16px;background:var(--surface,#fff)">
                  <div style="display:flex;justify-content:space-between;gap:10px;flex-wrap:wrap;align-items:center;margin-bottom:8px">
                    <div>
                      <strong style="font-size:.98rem"><?= e($r['order_no']) ?></strong>
                      <span class="muted small"> · คำขอ #<?= (int) $r['id'] ?> · <?= e(date('d/m/Y H:i', strtotime((string) $r['created_at']))) ?></span>
                      <?php if (!empty($r['product_name'])): ?>
                        <div class="small muted"><?= e((string) $r['product_name']) ?></div>
                      <?php endif; ?>
                    </div>
                    <span style="display:inline-block;padding:4px 11px;border-radius:999px;font-size:.82rem;font-weight:700;background:<?= $rm['bg'] ?>;color:<?= $rm['fg'] ?>;border:1px solid <?= $rm['border'] ?>">
                      <?= $rm['icon'] ?> <?= e($rm['label']) ?>
                    </span>
                  </div>

                  <div class="small" style="display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:8px;margin-bottom:8px">
                    <div>
                      <span class="muted">ยอดขอคืน:</span>
                      <strong><?= $r['requested_amount'] === null ? money($r['order_total']) : money($r['requested_amount']) ?></strong>
                      <?php if ($r['approved_amount'] !== null): ?>
                        <div><span class="muted">ยอดอนุมัติ:</span> <strong style="color:#15803d"><?= money($r['approved_amount']) ?></strong></div>
                      <?php endif; ?>
                    </div>
                    <?php if (!empty($r['refund_channel']) || !empty($r['refund_account_no'])): ?>
                      <div>
                        <span class="muted">บัญชีรับเงินคืน:</span>
                        <div><strong><?= e((string) ($r['refund_channel'] ?: '-')) ?></strong> · <code><?= e((string) ($r['refund_account_no'] ?: '-')) ?></code></div>
                        <?php if (!empty($r['refund_account_name'])): ?><div class="muted"><?= e((string) $r['refund_account_name']) ?></div><?php endif; ?>
                      </div>
                    <?php endif; ?>
                  </div>

                  <div class="small" style="margin-bottom:6px">
                    <span class="muted">สาเหตุ:</span> <?= e((string) $r['reason']) ?>
                  </div>

                  <?php if (!empty($r['admin_note'])): ?>
                    <div class="small" style="background:#f8fafc;border-left:3px solid <?= $rm['fg'] ?>;padding:8px 10px;border-radius:6px;margin:6px 0">
                      <strong>ข้อความจากเจ้าหน้าที่:</strong> <?= e((string) $r['admin_note']) ?>
                    </div>
                  <?php endif; ?>

                  <div style="display:flex;gap:8px;flex-wrap:wrap;align-items:center;margin-top:10px">
                    <a class="btn btn-sm btn-outline" href="<?= BASE_URL ?>/portal.php?tab=orders&order_id=<?= (int) $r['order_id'] ?>">ดูออเดอร์</a>
                    <a class="btn btn-sm btn-outline" href="<?= BASE_URL ?>/customer_chat.php?order_id=<?= (int) $r['order_id'] ?>">💬 แชทสอบถาม</a>
                    <?php if (!empty($r['customer_evidence'])): ?>
                      <a class="btn btn-sm btn-outline" href="<?= e(media_url((string) $r['customer_evidence'])) ?>" target="_blank" rel="noopener">📎 หลักฐานที่แนบ</a>
                    <?php endif; ?>
                    <?php if (!empty($r['refund_slip_image'])): ?>
                      <a class="btn btn-sm btn-primary" href="<?= e(media_url((string) $r['refund_slip_image'])) ?>" target="_blank" rel="noopener">🧾 ดูสลิปโอนเงินคืน</a>
                    <?php endif; ?>
                    <?php if ((string) $r['status'] === 'pending'): ?>
                      <form method="post" style="margin-left:auto" onsubmit="return confirm('ต้องการยกเลิกคำขอคืนเงินนี้ใช่หรือไม่?')">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="refund_cancel">
                        <input type="hidden" name="refund_id" value="<?= (int) $r['id'] ?>">
                        <button class="btn btn-sm btn-danger" type="submit">ยกเลิกคำขอ</button>
                      </form>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

      <?php elseif ($tab === 'notifications'): ?>
        <div class="portal-card"><div class="portal-head"><div><h2>การแจ้งเตือน</h2><p>มี <?= $unreadCount ?> รายการที่ยังไม่ได้อ่าน</p></div><?php if($unreadCount):?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="mark_all_notifications"><button class="btn btn-sm" type="submit">อ่านทั้งหมด</button></form><?php endif;?></div>
          <?php if(!$notifications):?><div class="portal-empty">ยังไม่มีการแจ้งเตือน</div><?php else:?><div class="portal-notice-list"><?php foreach($notifications as $n):?><div class="portal-notice <?= $n['read_at']===null?'is-unread':'' ?>"><strong><?= e($n['title']) ?></strong><p><?= e($n['body']) ?></p><time><?= e(date('d/m/Y H:i',strtotime((string)$n['created_at']))) ?></time><?php if($n['read_at']===null):?><form method="post" style="margin-top:8px"><?= csrf_field() ?><input type="hidden" name="action" value="mark_notification"><input type="hidden" name="notification_id" value="<?= (int)$n['id'] ?>"><button class="btn btn-sm" type="submit">ทำเครื่องหมายว่าอ่านแล้ว</button></form><?php endif;?></div><?php endforeach;?></div><?php endif;?>
        </div>

      <?php elseif ($tab === 'chat'): ?>
        <div class="portal-card"><h2>แชทกับเจ้าหน้าที่</h2><p class="muted small">บทสนทนาที่เริ่มจากบัญชีนี้จะถูกเก็บในระบบ หากเจ้าหน้าที่ออฟไลน์ คุณยังส่งข้อความทิ้งไว้ได้</p><a class="btn btn-primary" href="<?= BASE_URL ?>/customer_chat.php"><?= ui_icon('chat', 16) ?> เปิดหน้าต่างแชท</a><?php if($chatSessions):?><div class="portal-session-list" style="margin-top:14px"><?php foreach($chatSessions as $s):?><a href="<?= BASE_URL ?>/customer_chat.php?session_id=<?= (int)$s['id'] ?>"><span>แชท #<?= (int)$s['id'] ?></span><span class="status-pill st-<?= $s['status']==='closed'?'cancelled':($s['status']==='awaiting_admin'?'pending':'completed') ?>"><?= e($chatStatusTh[(string)$s['status']] ?? (string)$s['status']) ?></span></a><?php endforeach;?></div><?php else:?><div class="portal-empty" style="margin-top:14px">ยังไม่มีประวัติแชทที่ผูกกับบัญชี</div><?php endif;?></div>

      <?php elseif ($tab === 'profile'): ?>
        <div class="portal-card portal-profile-hero">
          <div class="portal-profile-row">
            <div class="portal-profile-avatar" data-gs-avatar-slot="1" data-gs-initial="<?= e($accountInitial) ?>">
              <?= customer_avatar_inner($account) ?>
            </div>
            <div class="portal-profile-info">
              <h2><?= e($account['display_name']) ?> <span class="portal-handle">@<?= e($account['username']) ?></span></h2>
              <p class="muted small">สมาชิก #<?= (int) $account['id'] ?> · รูปโปรไฟล์จะเปลี่ยนผ่าน <strong>โหมดโทรศัพท์</strong> เท่านั้น (เฉพาะเมื่อเข้าสู่ระบบแล้ว) และจะอัปเดตแสดงในระบบบัญชีสมาชิกทันที</p>
              <div class="portal-profile-actions">
                <button class="btn btn-primary btn-sm" type="button" onclick="openPhoneProfile('profile')"><?= ui_icon('smartphone', 15) ?> เปลี่ยนรูปโปรไฟล์ในโหมดโทรศัพท์</button>
                <button class="btn btn-outline btn-sm" type="button" onclick="openPhoneProfile('photos')"><?= ui_icon('media', 15) ?> เปิดคลังรูปส่วนตัว</button>
              </div>
            </div>
          </div>
        </div>
        <div class="portal-card">
          <div class="portal-head">
            <div>
              <h2>ข้อมูลบัญชี</h2>
              <p class="muted small">
                Member ID: <strong>#<?= (int) $account['id'] ?></strong>
                · สมัครเมื่อ: <strong><?= e(date('d/m/Y H:i', strtotime((string) $account['created_at']))) ?></strong>
                · สถานะอีเมล:
                <?php if (!empty($account['email_verified'])): ?>
                  <span class="badge badge-published">✓ ยืนยันอีเมลแล้ว</span>
                <?php else: ?>
                  <span class="badge badge-draft">⏳ รอยืนยันอีเมล</span>
                <?php endif; ?>
              </p>
            </div>
          </div>
          <form method="post" class="portal-fields">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="profile">
            <label class="f-label">ชื่อ<input name="first_name" maxlength="80" value="<?= e($nameParts['first_name']) ?>" placeholder="กรอกชื่อ"></label>
            <label class="f-label">นามสกุล<input name="last_name" maxlength="80" value="<?= e($nameParts['last_name']) ?>" placeholder="กรอกนามสกุล"></label>
            <label class="f-label">ชื่อที่แสดง<input name="display_name" maxlength="120" required value="<?= e($account['display_name']) ?>"></label>
            <label class="f-label">เบอร์โทรศัพท์<input name="phone" type="tel" inputmode="tel" maxlength="30" value="<?= e((string) $account['phone']) ?>" placeholder="08x-xxx-xxxx"></label>
            <label class="f-label">Member ID (แก้ไขไม่ได้)<input disabled value="#<?= (int) $account['id'] ?> (@<?= e($account['username']) ?>)"></label>
            <label class="f-label">อีเมลปัจจุบัน (เปลี่ยนด้านล่างด้วย OTP)<input disabled value="<?= e((string) ($account['email'] ?: 'ยังไม่ระบุอีเมล')) ?>"></label>
            <div class="full"><button class="btn btn-primary" type="submit">💾 บันทึกข้อมูลส่วนตัว</button></div>
          </form>
        </div>

        <div class="portal-card" id="change-email-box">
          <h2>📧 เปลี่ยน / ยืนยันอีเมลด้วย OTP 6 หลัก</h2>
          <p class="muted small" style="margin-top:0">เพื่อความปลอดภัย การเปลี่ยนหรือยืนยันอีเมลจะต้องกรอกรหัส OTP 6 หลักที่ส่งไปยังอีเมลใหม่ และระบบจะแจ้งเตือนไปยังทั้งอีเมลเดิมและอีเมลใหม่โดยอัตโนมัติ</p>
          <div id="chEmailAlert" class="auth-errors" hidden style="margin-bottom:10px"></div>
          <div class="portal-fields">
            <label class="f-label full">อีเมลใหม่ที่ต้องการใช้ (หรืออีเมลเดิมที่ต้องการยืนยัน)
              <input type="email" id="chEmailInput" maxlength="190" value="<?= e((string) ($account['email'] ?? '')) ?>" placeholder="new-email@example.com">
            </label>
            <div class="full">
              <button type="button" class="btn btn-outline" id="chEmailSendBtn">📧 ส่งรหัส OTP 6 หลักไปยังอีเมลนี้</button>
            </div>
            <div class="full" id="chEmailVerifyWrap" hidden style="padding:12px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe">
              <label class="f-label">กรอกรหัส OTP 6 หลักจากอีเมลใหม่
                <input type="text" id="chEmailOtp" maxlength="6" inputmode="numeric" placeholder="000000" style="letter-spacing:6px;font-weight:800;font-size:1.05rem;text-align:center;max-width:220px">
              </label>
              <button type="button" class="btn btn-primary" id="chEmailConfirmBtn" style="margin-top:8px">✓ ยืนยัน OTP และเปลี่ยนอีเมลทันที</button>
            </div>
          </div>
          <script>
          (function(){
            var csrf = <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
            var apiUrl = <?= json_encode(BASE_URL . '/api-member-otp.php', JSON_UNESCAPED_SLASHES) ?>;
            var al = document.getElementById('chEmailAlert');
            var sBtn = document.getElementById('chEmailSendBtn');
            var cBtn = document.getElementById('chEmailConfirmBtn');
            var wrap = document.getElementById('chEmailVerifyWrap');
            function show(m, ok){ al.hidden=false; al.textContent=m; al.style.background=ok?'#f0fdf4':''; al.style.borderColor=ok?'#bbf7d0':''; al.style.color=ok?'#166534':''; }
            if (sBtn) sBtn.addEventListener('click', async function(){
              var em = (document.getElementById('chEmailInput').value||'').trim();
              if (!em) { show('กรุณากรอกอีเมลก่อน', false); return; }
              sBtn.disabled = true; sBtn.textContent = 'กำลังส่งรหัส OTP...';
              try {
                var r = await fetch(apiUrl, { method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf}, body: JSON.stringify({ csrf_token:csrf, action:'request_otp', purpose:'change_email', email:em }) });
                var d = await r.json();
                if (!d.ok) { show(d.error||'ส่ง OTP ไม่สำเร็จ', false); sBtn.disabled=false; sBtn.textContent='📧 ส่งรหัส OTP 6 หลักไปยังอีเมลนี้'; return; }
                show(d.message||'ส่งรหัส OTP แล้ว', true); wrap.hidden=false; document.getElementById('chEmailOtp').focus();
                setTimeout(function(){ sBtn.disabled=false; sBtn.textContent='📧 ขอรหัส OTP ใหม่'; }, 45000);
              } catch(e){ show('เชื่อมต่อไม่สำเร็จ', false); sBtn.disabled=false; sBtn.textContent='📧 ส่งรหัส OTP 6 หลักไปยังอีเมลนี้'; }
            });
            if (cBtn) cBtn.addEventListener('click', async function(){
              var em = (document.getElementById('chEmailInput').value||'').trim();
              var otp = (document.getElementById('chEmailOtp').value||'').trim();
              cBtn.disabled = true; cBtn.textContent = 'กำลังยืนยัน...';
              try {
                var r = await fetch(apiUrl, { method:'POST', headers:{'Content-Type':'application/json','X-CSRF-Token':csrf}, body: JSON.stringify({ csrf_token:csrf, action:'verify_change_email', email:em, otp:otp }) });
                var d = await r.json();
                if (!d.ok) { show(d.error||'ยืนยันไม่สำเร็จ', false); cBtn.disabled=false; cBtn.textContent='✓ ยืนยัน OTP และเปลี่ยนอีเมลทันที'; return; }
                show(d.message||'เปลี่ยนอีเมลสำเร็จ!', true);
                setTimeout(function(){ location.reload(); }, 900);
              } catch(e){ show('เชื่อมต่อไม่สำเร็จ', false); cBtn.disabled=false; cBtn.textContent='✓ ยืนยัน OTP และเปลี่ยนอีเมลทันที'; }
            });
          })();
          </script>
        </div>

        <?php
          $socialProvs = social_auth_providers();
          $socialLinks = social_auth_user_links($pdo, $accountId);
        ?>
        <div class="portal-card" id="social-links-box">
          <h2>🔗 เชื่อมต่อบัญชีโซเชียล (Google / Facebook / LINE)</h2>
          <p class="muted small" style="margin-top:0">ผูกบัญชีโซเชียลไว้กับบัญชีสมาชิกนี้ เพื่อให้ครั้งต่อไปกดปุ่มเข้าสู่ระบบได้ทันทีในคลิกเดียว</p>
          <div style="display:flex;flex-direction:column;gap:10px;margin-top:10px">
            <?php foreach ($socialProvs as $spKey => $spCfg): ?>
              <?php if (empty($spCfg['enabled'])) continue; $linked = $socialLinks[$spKey] ?? null; ?>
              <div style="display:flex;align-items:center;justify-content:space-between;gap:10px;flex-wrap:wrap;padding:12px 14px;border-radius:12px;background:#ffffff;color:#0f172a;border:1.5px solid <?= $spKey === 'google' ? '#ef4444' : ($spKey === 'facebook' ? '#2563eb' : '#16a34a') ?>;box-shadow:0 2px 8px rgba(15,23,42,.05)">
                <div style="display:flex;align-items:center;gap:10px">
                  <?= social_auth_svg_icon($spKey) ?>
                  <div>
                    <div style="font-weight:700"><?= e($spCfg['name']) ?></div>
                    <?php if ($linked): ?>
                      <div style="font-size:.78rem;color:#15803d;font-weight:600">✓ เชื่อมต่อแล้ว<?= !empty($linked['provider_name']) ? (' (' . e((string) $linked['provider_name']) . ')') : '' ?></div>
                    <?php else: ?>
                      <div style="font-size:.78rem;color:#64748b">ยังไม่เชื่อมต่อ</div>
                    <?php endif; ?>
                  </div>
                </div>
                <div>
                  <?php if ($linked): ?>
                    <form method="post" style="display:inline" onsubmit="return confirm('ยืนยันยกเลิกการเชื่อมต่อ <?= e($spCfg['name']) ?>?')">
                      <?= csrf_field() ?>
                      <input type="hidden" name="action" value="unlink_social">
                      <input type="hidden" name="provider" value="<?= e($spKey) ?>">
                      <button type="submit" class="btn btn-sm" style="background:#fef2f2;color:#b91c1c;border:1px solid #fecaca">ยกเลิกการเชื่อมต่อ</button>
                    </form>
                  <?php else: ?>
                    <a class="btn btn-sm btn-primary" href="<?= e(BASE_URL . '/social_login.php?provider=' . rawurlencode($spKey) . '&mode=link') ?>">เชื่อมต่อ <?= e($spCfg['name']) ?></a>
                  <?php endif; ?>
                </div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

      <?php elseif ($tab === 'security'): ?>
        <div class="portal-card"><h2>เปลี่ยนรหัสผ่าน</h2><form method="post" class="portal-fields"><?= csrf_field() ?><input type="hidden" name="action" value="password"><label class="f-label full">รหัสผ่านปัจจุบัน<input name="current_password" type="password" autocomplete="current-password" required></label><label class="f-label">รหัสผ่านใหม่<input name="new_password" type="password" minlength="10" autocomplete="new-password" required></label><label class="f-label">ยืนยันรหัสผ่านใหม่<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label><div class="full"><button class="btn btn-primary" type="submit">เปลี่ยนรหัสผ่าน</button></div></form></div>
        <div class="portal-card"><h2>บัญชีโซเชียลที่เชื่อมต่อ</h2><p class="muted small">จัดการการเชื่อมต่อ Google Login เพื่อเข้าสู่ระบบอย่างรวดเร็วได้ที่แท็บโปรไฟล์</p><a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/portal.php?tab=profile#social-links-box">จัดการการเชื่อมต่อบัญชีโซเชียล →</a></div>
        <div class="portal-card"><div class="portal-head"><div><h2>อุปกรณ์ที่เข้าสู่ระบบ</h2><p>ยกเลิกอุปกรณ์อื่นได้โดยไม่กระทบอุปกรณ์นี้</p></div><form method="post" data-confirm="ออกจากระบบทุกอุปกรณ์หรือไม่?"><?= csrf_field() ?><input type="hidden" name="action" value="logout_all"><button class="btn btn-outline btn-sm" type="submit">ออกจากทุกอุปกรณ์</button></form></div><?php if(!$sessions):?><p class="muted small">ไม่พบ session ที่ใช้งานอยู่</p><?php else:?><div class="portal-table-wrap"><table class="portal-table"><thead><tr><th>อุปกรณ์/เบราว์เซอร์</th><th>เข้าสู่ระบบ</th><th>ใช้งานล่าสุด</th><th></th></tr></thead><tbody><?php foreach($sessions as $s):?><tr><td data-label="อุปกรณ์"><?= e($s['user_agent'] ?: 'Browser') ?><?= (int)$s['id']===(int)$account['session_id']?' · อุปกรณ์นี้':'' ?></td><td data-label="เข้าใช้"><?= e(date('d/m/Y H:i',strtotime((string)$s['created_at']))) ?></td><td data-label="ล่าสุด"><?= e(date('d/m/Y H:i',strtotime((string)$s['last_seen_at']))) ?></td><td><?php if((int)$s['id']!==(int)$account['session_id']):?><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="revoke_session"><input type="hidden" name="session_id" value="<?= (int)$s['id'] ?>"><button class="btn btn-sm btn-danger" type="submit">ออกจากระบบอุปกรณ์นี้</button></form><?php endif;?></td></tr><?php endforeach;?></tbody></table></div><?php endif;?></div>

      <?php elseif ($tab === 'settings'): ?>
        <div class="portal-card"><h2>การตั้งค่าความเป็นส่วนตัว</h2><form method="post" class="portal-fields"><?= csrf_field() ?><input type="hidden" name="action" value="preferences"><label class="f-label">ธีม<select name="theme"><option value="system" <?= $preferences['theme']==='system'?'selected':'' ?>>ตามอุปกรณ์</option><option value="light" <?= $preferences['theme']==='light'?'selected':'' ?>>สว่าง</option><option value="dark" <?= $preferences['theme']==='dark'?'selected':'' ?>>มืด</option></select></label><div class="full"><label class="auth-check"><input type="checkbox" name="personalization_enabled" value="1" <?= $preferences['personalization_enabled']?'checked':'' ?>> เปิดการปรับแต่งตามการใช้งาน</label><label class="auth-check"><input type="checkbox" name="order_notifications" value="1" <?= $preferences['order_notifications']?'checked':'' ?>> แจ้งเตือนออเดอร์</label><label class="auth-check"><input type="checkbox" name="chat_notifications" value="1" <?= $preferences['chat_notifications']?'checked':'' ?>> แจ้งเตือนข้อความแชท</label></div><div class="full"><button class="btn btn-primary" type="submit">บันทึกการตั้งค่า</button></div></form><p class="muted small" style="margin-top:16px">ระบบเก็บเฉพาะข้อมูลบัญชีและออเดอร์ที่จำเป็นต่อการให้บริการ คุณยังสั่งซื้อแบบ Guest ได้ทุกเวลา</p></div>
        <div class="portal-card"><div class="portal-head"><div><h2>ปรับแต่งหน้าจอแชท</h2><p>เลือกธีม สี ขนาดตัวอักษร และพื้นหลังห้องแชท การตั้งค่าเป็นของบัญชีนี้และจะคงอยู่เมื่อเปิดระบบใหม่</p></div></div><div id="chatThemeSettings"></div></div>
      <?php endif; ?>
    </div>
  </div>
</section>
<nav class="portal-mobile-nav" aria-label="เมนูบัญชีลูกค้าบนมือถือ">
  <a class="<?= $tab==='overview'?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=overview"><span aria-hidden="true"><?= ui_icon('home', 19) ?></span>ภาพรวม</a>
  <a class="<?= $tab==='orders'?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=orders"><span aria-hidden="true"><?= ui_icon('orders', 19) ?></span>ออเดอร์</a>
  <a class="<?= $tab==='chat'?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=chat"><span aria-hidden="true"><?= ui_icon('chat', 19) ?></span>แชท</a>
  <a class="<?= $tab==='notifications'?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=notifications"><span aria-hidden="true"><?= ui_icon('bell', 19) ?></span>แจ้งเตือน<b data-customer-notify-badge<?= $unreadCount?'':' hidden' ?>><?= (int)$unreadCount ?></b></a>
  <button type="button" id="portalDrawerOpen" aria-controls="portalDrawer" aria-expanded="false"><span aria-hidden="true"><?= ui_icon('menu', 19) ?></span>เมนู</button>
</nav>
<div class="portal-mobile-backdrop" id="portalDrawerBackdrop" hidden></div>
<aside class="portal-mobile-drawer" id="portalDrawer" aria-label="เมนูเพิ่มเติม" hidden>
  <div class="portal-mobile-drawer-head">
    <div style="display:flex;align-items:center;gap:10px;min-width:0">
      <span class="portal-avatar" style="width:38px;height:38px;flex-basis:38px" data-gs-avatar-slot="1" data-gs-initial="<?= e($accountInitial) ?>"><?= customer_avatar_inner($account) ?></span>
      <div style="min-width:0"><strong style="display:block;font-size:.9rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap"><?= e($account['display_name']) ?></strong><small style="color:var(--muted);font-size:.74rem">@<?= e($account['username']) ?></small></div>
    </div>
    <button type="button" id="portalDrawerClose" aria-label="ปิดเมนู">×</button>
  </div>
  <nav>
    <?php foreach ($tabLabels as $key=>$label): ?><a class="<?= $tab===$key?'is-active':'' ?>" href="<?= BASE_URL ?>/portal.php?tab=<?= e($key) ?>"><span aria-hidden="true"><?= ui_icon($tabIconNames[$key], 17) ?></span><?= e($label) ?></a><?php endforeach; ?>
    <button type="button" class="portal-drawer-phone-btn" onclick="openPhoneProfile('profile')"><span aria-hidden="true"><?= ui_icon('smartphone', 17) ?></span>เปลี่ยนรูปโปรไฟล์ (โหมดโทรศัพท์)</button>
  </nav>
  <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="logout"><button class="portal-logout" type="submit"><span aria-hidden="true"><?= ui_icon('logout', 17) ?></span>ออกจากระบบ</button></form>
</aside>
<script>
function openPhoneProfile(view) {
  var v = view || 'profile';
  var drawer = document.getElementById('portalDrawer');
  var backdrop = document.getElementById('portalDrawerBackdrop');
  if (drawer) drawer.hidden = true;
  if (backdrop) backdrop.hidden = true;
  if (typeof window.GS_OPEN_PHONE === 'function') {
    window.GS_OPEN_PHONE(v);
  } else {
    window.location.href = <?= json_encode(BASE_URL . '/phone-ui/index.php?view=', JSON_UNESCAPED_SLASHES) ?> + encodeURIComponent(v);
  }
}
(function () {
  var open = document.getElementById('portalDrawerOpen');
  var drawer = document.getElementById('portalDrawer');
  var backdrop = document.getElementById('portalDrawerBackdrop');
  var close = document.getElementById('portalDrawerClose');
  function setOpen(state) {
    if (!drawer) return;
    drawer.hidden = !state;
    if (backdrop) backdrop.hidden = !state;
    if (open) open.setAttribute('aria-expanded', state ? 'true' : 'false');
    document.body.classList.toggle('portal-drawer-open', !!state);
  }
  if (open) open.addEventListener('click', function () { setOpen(drawer.hidden); });
  if (close) close.addEventListener('click', function () { setOpen(false); });
  if (backdrop) backdrop.addEventListener('click', function () { setOpen(false); });
  if (drawer) drawer.querySelectorAll('a').forEach(function (a) { a.addEventListener('click', function () { setOpen(false); }); });
  document.addEventListener('keydown', function (e) { if (e.key === 'Escape') setOpen(false); });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
