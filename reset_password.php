<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
header('Referrer-Policy: no-referrer');

$token = (string) ($_POST['token'] ?? $_GET['token'] ?? '');
$tokenValid = preg_match('/^[a-f0-9]{64}$/', $token) === 1;
$error = '';
$done = false;
if ($tokenValid && is_post()) {
    csrf_verify();
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');
    if (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $error = 'รหัสผ่านต้องมีอย่างน้อย 10 ตัวอักษร และประกอบด้วยตัวอักษรกับตัวเลข';
    } elseif ($password !== $confirm) {
        $error = 'ยืนยันรหัสผ่านไม่ตรงกัน';
    } else {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare('SELECT t.id,t.account_id,t.request_id,a.status FROM customer_password_reset_tokens t
                                 JOIN customer_accounts a ON a.id=t.account_id
                                 WHERE t.token_hash=? AND t.used_at IS NULL AND t.expires_at>NOW()
                                 FOR UPDATE');
            $st->execute([hash('sha256',$token)]);
            $reset = $st->fetch();
            if (!$reset || $reset['status'] !== 'active') {
                $pdo->rollBack();
                $tokenValid = false;
            } else {
                $accountId=(int)$reset['account_id'];
                $pdo->prepare('UPDATE customer_accounts SET password_hash=?,password_changed_at=NOW() WHERE id=?')
                    ->execute([password_hash($password,PASSWORD_DEFAULT),$accountId]);
                $pdo->prepare('UPDATE customer_password_reset_tokens SET used_at=NOW() WHERE account_id=? AND used_at IS NULL')
                    ->execute([$accountId]);
                $pdo->prepare('UPDATE customer_sessions SET revoked_at=NOW() WHERE account_id=? AND revoked_at IS NULL')->execute([$accountId]);
                if (!empty($reset['request_id'])) {
                    $pdo->prepare('UPDATE customer_password_reset_requests SET status="completed",updated_at=NOW() WHERE id=?')
                        ->execute([(int)$reset['request_id']]);
                }
                $pdo->commit();
                customer_activity_log($accountId,'password_reset','ตั้งรหัสผ่านใหม่จากลิงก์ที่เจ้าหน้าที่ออกให้');
                $done=true;
            }
        } catch (Throwable $e) {
            if($pdo->inTransaction())$pdo->rollBack();
            throw $e;
        }
    }
}
if ($tokenValid && !$done && !$error) {
    $st=db()->prepare('SELECT 1 FROM customer_password_reset_tokens WHERE token_hash=? AND used_at IS NULL AND expires_at>NOW()');
    $st->execute([hash('sha256',$token)]);
    $tokenValid=(bool)$st->fetchColumn();
}

$pageTitle='ตั้งรหัสผ่านใหม่ - '.site_name();
$robots='noindex,nofollow';
require __DIR__.'/includes/header.php';
?>
<section class="auth-page wrap"><div class="auth-card auth-card-login">
  <aside class="auth-aside"><a class="auth-back" href="<?= BASE_URL ?>/login.php">← กลับไปเข้าสู่ระบบ</a><div class="auth-aside-content"><?php if (setting('logo') !== ''): ?><img src="<?= e(media_url(setting('logo'))) ?>" alt="<?= e(site_name()) ?>" style="width:auto;height:auto;max-width:112px;max-height:112px;object-fit:contain;display:block;margin-bottom:14px;filter:drop-shadow(0 6px 18px rgba(0,0,0,.28))"><?php else: ?><span class="auth-mark">G</span><?php endif; ?><h1>ตั้งรหัสผ่านใหม่</h1><p>ลิงก์นี้ใช้ได้ครั้งเดียวและหมดอายุภายในเวลาที่กำหนด</p></div></aside>
  <div class="auth-form-wrap"><div class="auth-heading"><h2>รหัสผ่านบัญชี</h2><p>เลือกใช้รหัสผ่านที่ไม่ซ้ำกับบริการอื่น</p></div>
    <?php if($done):?><div class="auth-errors" style="border-color:#bbf7d0;background:#f0fdf4;color:#166534">เปลี่ยนรหัสผ่านแล้ว กรุณาเข้าสู่ระบบใหม่</div><a class="btn btn-primary auth-submit" href="<?= BASE_URL ?>/login.php">เข้าสู่ระบบ</a>
    <?php elseif(!$tokenValid):?><div class="auth-errors" role="alert">ลิงก์นี้ไม่ถูกต้อง หมดอายุ หรือถูกใช้งานไปแล้ว กรุณาติดต่อร้านเพื่อขอความช่วยเหลืออีกครั้ง</div><a class="auth-guest" href="<?= BASE_URL ?>/forgot_password.php">ส่งคำร้องใหม่</a>
    <?php else:?><?php if($error!==''):?><div class="auth-errors" role="alert"><?= e($error) ?></div><?php endif;?>
    <form method="post" class="auth-form"><?= csrf_field() ?><input type="hidden" name="token" value="<?= e($token) ?>"><label class="f-label">รหัสผ่านใหม่<input name="password" type="password" minlength="10" autocomplete="new-password" required></label><label class="f-label">ยืนยันรหัสผ่าน<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label><p class="auth-hint">อย่างน้อย 10 ตัวอักษร มีตัวอักษรและตัวเลข</p><button class="btn btn-primary auth-submit" type="submit">ตั้งรหัสผ่านใหม่</button></form>
    <?php endif;?>
  </div>
</div></section>
<?php require __DIR__.'/includes/footer.php'; ?>
