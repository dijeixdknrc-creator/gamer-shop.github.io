<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

if (customer_user()) redirect(BASE_URL . '/portal.php?tab=security');
$sent = false;
$error = '';
if (is_post()) {
    csrf_verify();
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $contactPhone = trim((string) ($_POST['contact_phone'] ?? ''));
    $reason = trim((string) ($_POST['reason'] ?? ''));
    $lastRequest = (int) ($_SESSION['customer_reset_request_after'] ?? 0);
    if ($lastRequest > time()) {
        $sent = true;
    } elseif (mb_strlen($identifier) < 3 || mb_strlen($identifier) > 190
        || ($contactPhone !== '' && !preg_match('/^[0-9+\-\s()]{8,30}$/', $contactPhone))
        || mb_strlen($reason) > 500) {
        $error = 'กรุณาตรวจสอบข้อมูลที่กรอก';
    } else {
        $pdo = db();
        $normalized = strtolower($identifier);
        $st = $pdo->prepare('SELECT id FROM customer_accounts WHERE username=? OR email=? OR phone=? LIMIT 1');
        $st->execute([$identifier, $normalized, preg_replace('/\D+/', '', $identifier)]);
        $accountId = (int) ($st->fetchColumn() ?: 0);
        $phone = $contactPhone !== '' ? $contactPhone : (preg_match('/^\+?[0-9\-\s()]+$/', $identifier) ? $identifier : '');
        $pdo->prepare('INSERT INTO customer_password_reset_requests (account_id,identifier,contact_phone,reason)
                       VALUES (?,?,?,?)')
            ->execute([$accountId ?: null, mb_substr($identifier, 0, 190), $phone !== '' ? mb_substr($phone,0,30) : null, $reason !== '' ? $reason : null]);
        if ($accountId > 0) customer_activity_log($accountId, 'password_reset_request', 'ส่งคำร้องรีเซ็ตรหัสผ่าน');
        $_SESSION['customer_reset_request_after'] = time() + 60;
        $sent = true;
    }
}

$pageTitle='ขอความช่วยเหลือเรื่องรหัสผ่าน - '.site_name();
$robots='noindex,nofollow';
require __DIR__.'/includes/header.php';
?>
<section class="auth-page wrap">
  <div class="auth-card auth-card-login">
    <aside class="auth-aside"><a class="auth-back" href="<?= BASE_URL ?>/login.php">← กลับไปเข้าสู่ระบบ</a><div class="auth-aside-content"><?php if (setting('logo') !== ''): ?><img src="<?= e(media_url(setting('logo'))) ?>" alt="<?= e(site_name()) ?>" style="width:auto;height:auto;max-width:112px;max-height:112px;object-fit:contain;display:block;margin-bottom:14px;filter:drop-shadow(0 6px 18px rgba(0,0,0,.28))"><?php else: ?><span class="auth-mark">?</span><?php endif; ?><h1>ลืมรหัสผ่าน</h1><p>เพื่อป้องกันการเข้าถึงบัญชีผิดคน คำขอจะถูกตรวจสอบโดยเจ้าหน้าที่ก่อนออกลิงก์รีเซ็ตแบบใช้ครั้งเดียว</p><ul><li>แอดมินจะไม่ส่งหรือขอรหัสผ่านเดิม</li><li>ไม่เปิดเผยว่าชื่อบัญชีที่กรอกมีอยู่หรือไม่</li></ul></div></aside>
    <div class="auth-form-wrap"><div class="auth-heading"><h2>กู้คืนบัญชี / ตั้งรหัสผ่านใหม่อัตโนมัติ</h2><p>ยืนยันตัวตนด้วยรหัส Email OTP 6 หลัก ไม่ต้องรอแอดมินอนุมัติ</p></div>
      <div id="fpOtpBox" class="auth-form" style="margin-bottom:16px">
        <div id="fpOtpAlert" class="auth-errors" hidden></div>
        <label class="f-label">อีเมลที่ผูกกับบัญชีสมาชิก<input type="email" id="fpEmail" maxlength="190" autocomplete="email" placeholder="you@email.com"></label>
        <button type="button" class="btn btn-primary auth-submit" id="fpSendBtn">📧 ส่งรหัส OTP 6 หลักเพื่อตั้งรหัสผ่านใหม่</button>
        <div id="fpVerifyWrap" hidden style="margin-top:8px;padding:14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe">
          <label class="f-label">รหัส OTP 6 หลักจากอีเมล<input type="text" id="fpOtp" maxlength="6" inputmode="numeric" placeholder="กรอกตัวเลข 6 หลัก" style="letter-spacing:6px;font-weight:800;font-size:1.1rem;text-align:center"></label>
          <label class="f-label">รหัสผ่านใหม่ (อย่างน้อย 8 ตัวอักษร มีตัวอักษรและตัวเลข)<input type="password" id="fpPass" minlength="8" autocomplete="new-password"></label>
          <label class="f-label">ยืนยันรหัสผ่านใหม่<input type="password" id="fpPass2" minlength="8" autocomplete="new-password"></label>
          <button type="button" class="btn btn-primary auth-submit" id="fpResetBtn" style="margin-top:6px">✓ ยืนยัน OTP และเปลี่ยนรหัสผ่านทันที</button>
        </div>
      </div>

      <details style="border-top:1px solid #e2e8f0;padding-top:12px">
        <summary style="cursor:pointer;font-size:.88rem;font-weight:700;color:#475569">กรณีบัญชีเก่าที่ยังไม่ได้ผูกอีเมล — ส่งคำร้องให้แอดมินช่วยตรวจสอบ</summary>
        <?php if($sent):?><div class="auth-errors" style="margin-top:10px;border-color:#bbf7d0;background:#f0fdf4;color:#166534" role="status">หากพบข้อมูลที่ตรงกัน ระบบจะส่งคำร้องให้เจ้าหน้าที่ตรวจสอบ กรุณาติดต่อร้านผ่านช่องทางที่ยืนยันตัวตนได้</div>
        <?php elseif($error!==''):?><div class="auth-errors" style="margin-top:10px" role="alert"><?= e($error) ?></div><?php endif;?>
        <form method="post" class="auth-form" style="margin-top:10px"><?= csrf_field() ?><label class="f-label">ชื่อผู้ใช้ / อีเมล / เบอร์โทร<input name="identifier" maxlength="190" required autocomplete="username"></label><label class="f-label">เบอร์ติดต่อกลับ (ถ้ามี)<input name="contact_phone" type="tel" inputmode="tel" maxlength="30"></label><label class="f-label">รายละเอียดเพิ่มเติม (ไม่บังคับ)<textarea name="reason" maxlength="500" rows="3"></textarea></label><button class="btn btn-outline auth-submit" type="submit">ส่งคำร้องให้เจ้าหน้าที่</button></form>
      </details>
    </div>
  </div>
</section>
<script>
(function(){
  var csrf = <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
  var apiUrl = <?= json_encode(BASE_URL . '/api-member-otp.php', JSON_UNESCAPED_SLASHES) ?>;
  var alertEl = document.getElementById('fpOtpAlert');
  var sendBtn = document.getElementById('fpSendBtn');
  var resetBtn = document.getElementById('fpResetBtn');
  var wrap = document.getElementById('fpVerifyWrap');
  var cd = 0;
  function showMsg(msg, ok) {
    alertEl.hidden = false;
    alertEl.textContent = msg;
    alertEl.style.background = ok ? '#f0fdf4' : '';
    alertEl.style.borderColor = ok ? '#bbf7d0' : '';
    alertEl.style.color = ok ? '#166534' : '';
  }
  function startCd(sec) {
    clearInterval(cd);
    var left = sec;
    sendBtn.disabled = true;
    sendBtn.textContent = 'ขอรหัสใหม่ได้ใน ' + left + ' วิ';
    cd = setInterval(function () {
      left--;
      if (left <= 0) { clearInterval(cd); sendBtn.disabled = false; sendBtn.textContent = '📧 ขอรหัส OTP ใหม่'; }
      else sendBtn.textContent = 'ขอรหัสใหม่ได้ใน ' + left + ' วิ';
    }, 1000);
  }
  sendBtn.addEventListener('click', async function () {
    var email = (document.getElementById('fpEmail').value || '').trim();
    if (!email) { showMsg('กรุณากรอกอีเมลบัญชีของคุณ', false); return; }
    sendBtn.disabled = true; sendBtn.textContent = 'กำลังส่งรหัส OTP...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf_token: csrf, action: 'request_otp', purpose: 'reset_password', email: email })
      });
      var d = await r.json();
      if (!d.ok) {
        showMsg(d.error || 'ส่งรหัส OTP ไม่สำเร็จ', false);
        if (d.retry_after) startCd(Number(d.retry_after));
        else { sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลักเพื่อตั้งรหัสผ่านใหม่'; }
        return;
      }
      showMsg(d.message || 'ส่งรหัส OTP แล้ว', true);
      wrap.hidden = false;
      document.getElementById('fpOtp').focus();
      startCd(45);
    } catch (e) {
      showMsg('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ', false);
      sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลักเพื่อตั้งรหัสผ่านใหม่';
    }
  });
  resetBtn.addEventListener('click', async function () {
    var email = (document.getElementById('fpEmail').value || '').trim();
    var otp = (document.getElementById('fpOtp').value || '').trim();
    var p1 = document.getElementById('fpPass').value || '';
    var p2 = document.getElementById('fpPass2').value || '';
    if (otp.length !== 6) { showMsg('กรุณากรอกรหัส OTP 6 หลัก', false); return; }
    resetBtn.disabled = true; resetBtn.textContent = 'กำลังเปลี่ยนรหัสผ่าน...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf_token: csrf, action: 'verify_reset_otp', email: email, otp: otp, new_password: p1, confirm_password: p2 })
      });
      var d = await r.json();
      if (!d.ok) {
        showMsg(d.error || 'เปลี่ยนรหัสผ่านไม่สำเร็จ', false);
        resetBtn.disabled = false; resetBtn.textContent = '✓ ยืนยัน OTP และเปลี่ยนรหัสผ่านทันที';
        return;
      }
      showMsg(d.message || 'เปลี่ยนรหัสผ่านสำเร็จ!', true);
      setTimeout(function () { window.location.href = d.redirect || <?= json_encode(BASE_URL . '/login.php', JSON_UNESCAPED_SLASHES) ?>; }, 900);
    } catch (e) {
      showMsg('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ', false);
      resetBtn.disabled = false; resetBtn.textContent = '✓ ยืนยัน OTP และเปลี่ยนรหัสผ่านทันที';
    }
  });
})();
</script>
<?php require __DIR__.'/includes/footer.php'; ?>
