<?php
declare(strict_types=1);
/**
 * Unified JSON API สำหรับ Email OTP ของสมาชิก (สมัครสมาชิก / เข้าสู่ระบบ / กู้คืนรหัสผ่าน / เปลี่ยนอีเมล)
 * - ตรวจ CSRF ทุกคำสั่ง POST
 * - แยกฐานข้อมูล 100% ระหว่างร้านหลักและร้านเช่า
 */

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/member_otp.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$raw = file_get_contents('php://input');
$body = is_string($raw) && $raw !== '' ? json_decode($raw, true) : null;
if (!is_array($body)) {
    $body = $_POST;
}

$csrf = (string) ($body['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if ($csrf === '' || !hash_equals(csrf_token(), $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'โทเคนความปลอดภัยหมดอายุ กรุณารีเฟรชหน้าแล้วลองใหม่'], JSON_UNESCAPED_UNICODE);
    exit;
}

$action = trim((string) ($body['action'] ?? ($_GET['action'] ?? '')));
$pdo = db();
member_otp_ensure_schema($pdo);

try {
    /* 1. ขอรหัส OTP 6 หลัก */
    if ($action === 'request_otp') {
        $purpose = (string) ($body['purpose'] ?? '');
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            echo json_encode(['ok' => false, 'error' => 'กรุณากรอกอีเมลให้ถูกต้อง'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $accountId = null;
        if ($purpose === 'change_email') {
            $me = customer_user();
            if (!$me) {
                http_response_code(401);
                echo json_encode(['ok' => false, 'error' => 'กรุณาเข้าสู่ระบบก่อนเปลี่ยนอีเมล'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $accountId = (int) $me['id'];
            $chk = $pdo->prepare('SELECT id FROM customer_accounts WHERE email = ? AND id <> ? LIMIT 1');
            $chk->execute([$email, $accountId]);
            if ($chk->fetchColumn()) {
                echo json_encode(['ok' => false, 'error' => 'อีเมลนี้ถูกใช้งานกับบัญชีสมาชิกอื่นแล้ว'], JSON_UNESCAPED_UNICODE);
                exit;
            }
        } elseif ($purpose === 'login' || $purpose === 'reset_password') {
            $st = $pdo->prepare('SELECT id, status FROM customer_accounts WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $acc = $st->fetch();
            if (!$acc) {
                echo json_encode(['ok' => false, 'error' => 'ไม่พบบัญชีสมาชิกที่ผูกกับอีเมลนี้ในระบบ'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            if ((string) $acc['status'] !== 'active') {
                echo json_encode(['ok' => false, 'error' => 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อแอดมิน'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $accountId = (int) $acc['id'];
        } elseif ($purpose === 'register') {
            $st = $pdo->prepare('SELECT id, status FROM customer_accounts WHERE email = ? LIMIT 1');
            $st->execute([$email]);
            $existing = $st->fetch();
            if ($existing) {
                if ((string) $existing['status'] !== 'active') {
                    echo json_encode(['ok' => false, 'error' => 'บัญชีที่ผูกกับอีเมลนี้ถูกระงับการใช้งาน กรุณาติดต่อแอดมิน'], JSON_UNESCAPED_UNICODE);
                    exit;
                }
                $accountId = (int) $existing['id'];
            }
        }

        $res = member_otp_issue($pdo, $purpose, $email, $accountId);
        if (!empty($res['ok']) && $purpose === 'register' && $accountId) {
            $res['existing_account'] = true;
            $res['message'] = 'พบอีเมลนี้ในระบบแล้ว — ส่งรหัส OTP 6 หลักเพื่อยืนยันตัวตนเข้าสู่บัญชีเดิมให้แล้วครับ (หมดอายุใน 5 นาที)';
        }
        echo json_encode($res, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* 2. ยืนยัน OTP เพื่อสมัครสมาชิกอัตโนมัติ หรือเข้าสู่ระบบบัญชีเดิม (ห้ามสร้างซ้ำ!) */
    if ($action === 'verify_register' || $action === 'verify_login') {
        $purpose = $action === 'verify_register' ? 'register' : 'login';
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $code = (string) ($body['otp'] ?? '');
        $firstName = mb_substr(trim((string) ($body['first_name'] ?? '')), 0, 80);
        $lastName = mb_substr(trim((string) ($body['last_name'] ?? '')), 0, 80);
        $phone = mb_substr(trim((string) ($body['phone'] ?? '')), 0, 30);
        $remember = !empty($body['remember']);

        $v = member_otp_verify($pdo, $purpose, $email, $code);
        if (empty($v['ok'])) {
            echo json_encode($v, JSON_UNESCAPED_UNICODE);
            exit;
        }

        $st = $pdo->prepare('SELECT * FROM customer_accounts WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $existing = $st->fetch();

        if ($existing) {
            if ((string) $existing['status'] !== 'active') {
                echo json_encode(['ok' => false, 'error' => 'บัญชีนี้ถูกระงับการใช้งาน กรุณาติดต่อแอดมิน'], JSON_UNESCAPED_UNICODE);
                exit;
            }
            $accId = (int) $existing['id'];
            $pdo->prepare('UPDATE customer_accounts SET email_verified = 1, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
                ->execute([$accId]);
            customer_activity_log($accId, 'login_email_otp', 'เข้าสู่ระบบด้วย Email OTP');
            customer_login(['id' => $accId], $remember);
            echo json_encode([
                'ok'       => true,
                'redirect' => BASE_URL . '/portal.php',
                'message'  => 'ยืนยัน OTP สำเร็จ! เข้าสู่ระบบเรียบร้อยแล้ว',
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }

        if ($action === 'verify_login') {
            echo json_encode(['ok' => false, 'error' => 'ไม่พบบัญชีสมาชิกสำหรับอีเมลนี้'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        // สร้างสมาชิกใหม่อัตโนมัติ (ไม่ซ้ำซ้อน)
        $disp = trim($firstName . ' ' . $lastName);
        if (mb_strlen($disp) < 2) {
            $disp = trim((string) strstr($email, '@', true)) ?: 'สมาชิกใหม่';
            if ($firstName === '') {
                $firstName = $disp;
            }
        }
        $username = member_generate_unique_username($pdo, $email);
        $randPassHash = password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT);

        $pdo->beginTransaction();
        try {
            $pdo->prepare('INSERT INTO customer_accounts
                (username, display_name, first_name, last_name, phone, email, email_verified, email_verified_at, password_hash)
                VALUES (?, ?, ?, ?, ?, ?, 1, NOW(), ?)')
                ->execute([
                    $username,
                    mb_substr($disp, 0, 120),
                    $firstName !== '' ? $firstName : null,
                    $lastName !== '' ? $lastName : null,
                    $phone !== '' ? $phone : '',
                    $email,
                    $randPassHash,
                ]);
            $accId = (int) $pdo->lastInsertId();
            $pdo->prepare('INSERT IGNORE INTO customer_preferences (account_id) VALUES (?)')->execute([$accId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        customer_activity_log($accId, 'register_email_otp', 'สมัครสมาชิกและยืนยันอีเมลด้วย OTP อัตโนมัติ');
        customer_login(['id' => $accId], $remember);
        member_otp_send_security_notice($email, 'ยินดีต้อนรับสู่ ' . site_name(), "บัญชีสมาชิกของคุณ ({$email}) ถูกสร้างและยืนยันอีเมลเรียบร้อยแล้วครับ");

        echo json_encode([
            'ok'       => true,
            'redirect' => BASE_URL . '/portal.php',
            'message'  => 'สมัครสมาชิกและยืนยันอีเมลเรียบร้อยแล้ว! กำลังเข้าสู่หน้าบัญชีของคุณ...',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* 3. ยืนยัน OTP สำหรับกู้คืนบัญชี (ลืมรหัสผ่าน -> ตั้งรหัสผ่านใหม่ทันที) */
    if ($action === 'verify_reset_otp') {
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $code = (string) ($body['otp'] ?? '');
        $newPass = (string) ($body['new_password'] ?? '');
        $confirm = (string) ($body['confirm_password'] ?? '');

        if (strlen($newPass) < 8 || !preg_match('/[A-Za-z]/', $newPass) || !preg_match('/[0-9]/', $newPass)) {
            echo json_encode(['ok' => false, 'error' => 'รหัสผ่านใหม่ต้องมีอย่างน้อย 8 ตัวอักษร และมีทั้งตัวอักษรกับตัวเลข'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        if ($newPass !== $confirm) {
            echo json_encode(['ok' => false, 'error' => 'ยืนยันรหัสผ่านใหม่ไม่ตรงกัน'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $v = member_otp_verify($pdo, 'reset_password', $email, $code);
        if (empty($v['ok'])) {
            echo json_encode($v, JSON_UNESCAPED_UNICODE);
            exit;
        }

        $st = $pdo->prepare('SELECT id, username, status FROM customer_accounts WHERE email = ? LIMIT 1');
        $st->execute([$email]);
        $acc = $st->fetch();
        if (!$acc || (string) $acc['status'] !== 'active') {
            echo json_encode(['ok' => false, 'error' => 'ไม่พบบัญชีสมาชิกที่ใช้งานได้'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $accId = (int) $acc['id'];

        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE customer_accounts SET password_hash = ?, password_changed_at = NOW(), email_verified = 1, email_verified_at = COALESCE(email_verified_at, NOW()) WHERE id = ?')
                ->execute([password_hash($newPass, PASSWORD_DEFAULT), $accId]);
            // ยกเลิก Session เก่าทั้งหมดเพื่อความปลอดภัย
            $pdo->prepare('UPDATE customer_sessions SET revoked_at = NOW() WHERE account_id = ? AND revoked_at IS NULL')
                ->execute([$accId]);
            $pdo->commit();
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        customer_activity_log($accId, 'password_reset_otp', 'กู้คืนบัญชีและตั้งรหัสผ่านใหม่ผ่าน Email OTP อัตโนมัติ');
        customer_notify($pdo, $accId, 'security', 'เปลี่ยนรหัสผ่านสำเร็จ', 'บัญชีของคุณตั้งรหัสผ่านใหม่ผ่าน Email OTP และออกจากระบบอุปกรณ์เดิมทั้งหมดแล้ว');
        member_otp_send_security_notice($email, 'แจ้งเตือนการเปลี่ยนรหัสผ่าน', 'รหัสผ่านบัญชีสมาชิกของคุณถูกตั้งใหม่เรียบร้อยแล้วผ่านการยืนยัน Email OTP และระบบได้ออกจากอุปกรณ์เดิมทั้งหมดเพื่อความปลอดภัยครับ');

        echo json_encode([
            'ok'       => true,
            'redirect' => BASE_URL . '/login.php',
            'message'  => 'เปลี่ยนรหัสผ่านเรียบร้อยแล้ว! สามารถเข้าสู่ระบบด้วยรหัสผ่านใหม่ได้ทันที',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    /* 4. ยืนยัน OTP เพื่อเปลี่ยนอีเมลในโปรไฟล์ลูกค้า (แจ้งเตือนทั้งอีเมลเดิมและอีเมลใหม่!) */
    if ($action === 'verify_change_email') {
        $me = customer_user();
        if (!$me) {
            http_response_code(401);
            echo json_encode(['ok' => false, 'error' => 'กรุณาเข้าสู่ระบบก่อน'], JSON_UNESCAPED_UNICODE);
            exit;
        }
        $accId = (int) $me['id'];
        $newEmail = strtolower(trim((string) ($body['email'] ?? '')));
        $code = (string) ($body['otp'] ?? '');

        $chk = $pdo->prepare('SELECT id FROM customer_accounts WHERE email = ? AND id <> ? LIMIT 1');
        $chk->execute([$newEmail, $accId]);
        if ($chk->fetchColumn()) {
            echo json_encode(['ok' => false, 'error' => 'อีเมลใหม่นี้ถูกใช้งานกับสมาชิกอื่นแล้ว'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        $v = member_otp_verify($pdo, 'change_email', $newEmail, $code);
        if (empty($v['ok'])) {
            echo json_encode($v, JSON_UNESCAPED_UNICODE);
            exit;
        }

        $oldEmail = strtolower(trim((string) ($me['email'] ?? '')));
        $pdo->prepare('UPDATE customer_accounts SET email = ?, email_verified = 1, email_verified_at = NOW() WHERE id = ?')
            ->execute([$newEmail, $accId]);
        customer_activity_log($accId, 'email_change_otp', 'เปลี่ยนอีเมลจาก ' . ($oldEmail ?: '-') . ' เป็น ' . $newEmail . ' ผ่าน OTP');
        customer_notify($pdo, $accId, 'security', 'เปลี่ยนอีเมลบัญชีสำเร็จ', 'อีเมลบัญชีของคุณถูกเปลี่ยนเป็น ' . $newEmail . ' เรียบร้อยแล้ว');

        if ($oldEmail !== '' && $oldEmail !== $newEmail) {
            member_otp_send_security_notice($oldEmail, 'แจ้งเตือนการเปลี่ยนอีเมลบัญชี', "อีเมลของบัญชีสมาชิกคุณถูกเปลี่ยนจาก {$oldEmail} เป็น {$newEmail} เรียบร้อยแล้ว");
        }
        member_otp_send_security_notice($newEmail, 'ยืนยันการเปลี่ยนอีเมลบัญชีสำเร็จ', "อีเมล {$newEmail} ถูกตั้งเป็นอีเมลหลักและยืนยันเรียบร้อยแล้วครับ");

        echo json_encode([
            'ok'      => true,
            'email'   => $newEmail,
            'message' => 'เปลี่ยนและยืนยันอีเมลใหม่เป็น ' . $newEmail . ' เรียบร้อยแล้ว!',
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'ไม่รู้จักคำสั่งที่ร้องขอ'], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    error_log('api-member-otp error: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'เกิดข้อผิดพลาดในระบบ กรุณาลองใหม่อีกครั้ง'], JSON_UNESCAPED_UNICODE);
}
