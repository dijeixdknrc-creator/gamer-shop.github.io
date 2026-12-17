<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/social_auth.php';

if (customer_user()) {
    redirect(BASE_URL . '/portal.php');
}

$error = '';
$identifier = '';
if (is_post()) {
    csrf_verify();
    $identifier = trim((string) ($_POST['identifier'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');
    if ($identifier === '' || $password === '') {
        $error = 'กรุณากรอกชื่อผู้ใช้/อีเมลและรหัสผ่าน';
    } elseif (customer_auth_is_blocked($identifier)) {
        $error = 'ไม่สามารถเข้าสู่ระบบได้ในขณะนี้ กรุณารอสักครู่แล้วลองใหม่';
    } else {
        $st = db()->prepare('SELECT id, username, display_name, password_hash, status
                             FROM customer_accounts
                             WHERE username = ? OR email = ?
                             LIMIT 1');
        $st->execute([$identifier, strtolower($identifier)]);
        $account = $st->fetch();
        if (!$account || $account['status'] !== 'active' || !password_verify($password, (string) $account['password_hash'])) {
            customer_auth_failed($identifier);
            $error = 'ชื่อผู้ใช้หรือรหัสผ่านไม่ถูกต้อง';
        } else {
            customer_auth_succeeded($identifier);
            if (password_needs_rehash((string) $account['password_hash'], PASSWORD_DEFAULT)) {
                db()->prepare('UPDATE customer_accounts SET password_hash = ? WHERE id = ?')
                    ->execute([password_hash($password, PASSWORD_DEFAULT), (int) $account['id']]);
            }
            customer_login($account, isset($_POST['remember']));
            flash('success', 'เข้าสู่ระบบเรียบร้อย');
            redirect(BASE_URL . '/portal.php');
        }
    }
}

$pageTitle = 'เข้าสู่ระบบ - ' . site_name();
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-page wrap">
  <div class="auth-card auth-card-login">
    <aside class="auth-aside">
      <a class="auth-back" href="<?= BASE_URL ?>/index.php">← กลับไปหน้าร้าน</a>
      <div class="auth-aside-content">
        <?php if (setting('logo') !== ''): ?>
          <img src="<?= e(media_url(setting('logo'))) ?>" alt="<?= e(site_name()) ?>" style="width:auto;height:auto;max-width:112px;max-height:112px;object-fit:contain;display:block;margin-bottom:14px;filter:drop-shadow(0 6px 18px rgba(0,0,0,.28))">
        <?php else: ?>
          <span class="auth-mark">G</span>
        <?php endif; ?>
        <h1>ยินดีต้อนรับกลับ</h1>
        <p>เข้าสู่บัญชีเพื่อดูออเดอร์ที่เชื่อมไว้ การแจ้งเตือน และข้อความที่คุยกับร้าน</p>
        <ul><li>ข้อมูลบัญชีอยู่ในระบบ ไม่เก็บรหัสผ่านใน Browser</li><li>ยังเลือกซื้อแบบไม่เข้าสู่ระบบได้</li></ul>
      </div>
    </aside>
    <div class="auth-form-wrap">
      <div class="auth-heading">
        <h2>เข้าสู่ระบบ</h2>
        <p>ยังไม่มีบัญชี? <a href="<?= BASE_URL ?>/register.php">สมัครสมาชิก</a></p>
      </div>
      <?= social_auth_render_block('login') ?>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:14px;background:#f1f5f9;padding:4px;border-radius:11px">
        <button type="button" class="btn btn-sm btn-primary" id="loginTabPass" style="width:100%">🔑 รหัสผ่าน</button>
        <button type="button" class="btn btn-sm" id="loginTabOtp" style="width:100%;background:transparent;border-color:transparent">📧 อีเมล + OTP</button>
      </div>
      <?php if ($error !== ''): ?><div class="auth-errors" role="alert"><?= e($error) ?></div><?php endif; ?>

      <!-- Passwordless Email OTP Login Pane -->
      <div id="loginOtpPane" class="auth-form" hidden>
        <div id="loginOtpAlert" class="auth-errors" hidden></div>
        <label class="f-label">อีเมลสมาชิก<input type="email" id="loginOtpEmail" maxlength="190" autocomplete="email" placeholder="you@email.com"></label>
        <button type="button" class="btn btn-primary auth-submit" id="loginSendOtpBtn">📧 ส่งรหัส OTP 6 หลัก</button>
        <div id="loginOtpVerifyWrap" hidden style="margin-top:8px;padding:14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe">
          <label class="f-label">รหัส OTP 6 หลัก<input type="text" id="loginOtpCode" maxlength="6" inputmode="numeric" placeholder="กรอกตัวเลข 6 หลัก" style="letter-spacing:6px;font-weight:800;font-size:1.1rem;text-align:center"></label>
          <label class="auth-check"><input type="checkbox" id="loginOtpRemember" checked> จดจำการเข้าสู่ระบบ 30 วัน</label>
          <button type="button" class="btn btn-primary auth-submit" id="loginVerifyOtpBtn" style="margin-top:6px">✓ ยืนยัน OTP เพื่อเข้าสู่ระบบ</button>
        </div>
        <a class="auth-guest" href="<?= BASE_URL ?>/index.php">เลือกซื้อสินค้าโดยไม่เข้าสู่ระบบ</a>
      </div>

      <form method="post" class="auth-form" id="loginForm">
        <?= csrf_field() ?>
        <label class="f-label">ชื่อผู้ใช้หรืออีเมล<input name="identifier" autocomplete="username" required value="<?= e($identifier) ?>"></label>
        <label class="f-label">รหัสผ่าน<input name="password" type="password" autocomplete="current-password" required></label>
        <label class="auth-check"><input type="checkbox" name="remember" value="1" checked> จดจำการเข้าสู่ระบบ 30 วันบนอุปกรณ์นี้</label>
        <div class="auth-form-meta"><a href="<?= BASE_URL ?>/forgot_password.php">ลืมรหัสผ่าน?</a></div>
        <button class="btn btn-primary auth-submit" type="submit">เข้าสู่ระบบ</button>
        <a class="auth-guest" href="<?= BASE_URL ?>/index.php">เลือกซื้อสินค้าโดยไม่เข้าสู่ระบบ</a>
      </form>
    </div>
  </div>
</section>
<script>
(function () {
  var form = document.getElementById('loginForm');
  var otpPane = document.getElementById('loginOtpPane');
  var tabPass = document.getElementById('loginTabPass');
  var tabOtp = document.getElementById('loginTabOtp');
  function setMode(mode) {
    var isOtp = mode === 'otp';
    if (otpPane) otpPane.hidden = !isOtp;
    if (form) form.hidden = isOtp;
    if (tabPass) { tabPass.classList.toggle('btn-primary', !isOtp); tabPass.style.background = !isOtp ? '' : 'transparent'; }
    if (tabOtp) { tabOtp.classList.toggle('btn-primary', isOtp); tabOtp.style.background = isOtp ? '' : 'transparent'; }
  }
  if (tabPass) tabPass.addEventListener('click', function () { setMode('pass'); });
  if (tabOtp) tabOtp.addEventListener('click', function () { setMode('otp'); });

  var csrf = <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
  var apiUrl = <?= json_encode(BASE_URL . '/api-member-otp.php', JSON_UNESCAPED_SLASHES) ?>;
  var alertBox = document.getElementById('loginOtpAlert');
  var sendBtn = document.getElementById('loginSendOtpBtn');
  var verifyBtn = document.getElementById('loginVerifyOtpBtn');
  var verifyWrap = document.getElementById('loginOtpVerifyWrap');
  var cd = 0;

  function showAlert(msg, ok) {
    if (!alertBox) return;
    alertBox.hidden = false;
    alertBox.textContent = msg;
    alertBox.style.background = ok ? '#f0fdf4' : '';
    alertBox.style.borderColor = ok ? '#bbf7d0' : '';
    alertBox.style.color = ok ? '#166534' : '';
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

  if (sendBtn) sendBtn.addEventListener('click', async function () {
    var email = (document.getElementById('loginOtpEmail').value || '').trim();
    if (!email) { showAlert('กรุณากรอกอีเมลก่อน', false); return; }
    sendBtn.disabled = true; sendBtn.textContent = 'กำลังส่งรหัส OTP...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf_token: csrf, action: 'request_otp', purpose: 'login', email: email })
      });
      var d = await r.json();
      if (!d.ok) {
        showAlert(d.error || 'ส่ง OTP ไม่สำเร็จ', false);
        if (d.retry_after) startCd(Number(d.retry_after));
        else { sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลัก'; }
        return;
      }
      showAlert(d.message || 'ส่งรหัส OTP แล้ว', true);
      verifyWrap.hidden = false;
      document.getElementById('loginOtpCode').focus();
      startCd(45);
    } catch (e) {
      showAlert('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ', false);
      sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลัก';
    }
  });

  if (verifyBtn) verifyBtn.addEventListener('click', async function () {
    var email = (document.getElementById('loginOtpEmail').value || '').trim();
    var otp = (document.getElementById('loginOtpCode').value || '').trim();
    if (otp.length !== 6) { showAlert('กรุณากรอกรหัส OTP 6 หลัก', false); return; }
    verifyBtn.disabled = true; verifyBtn.textContent = 'กำลังยืนยัน...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({
          csrf_token: csrf, action: 'verify_login', email: email, otp: otp,
          remember: !!document.getElementById('loginOtpRemember').checked
        })
      });
      var d = await r.json();
      if (!d.ok) {
        showAlert(d.error || 'รหัส OTP ไม่ถูกต้อง', false);
        verifyBtn.disabled = false; verifyBtn.textContent = '✓ ยืนยัน OTP เพื่อเข้าสู่ระบบ';
        return;
      }
      showAlert(d.message || 'เข้าสู่ระบบสำเร็จ!', true);
      window.location.href = d.redirect || <?= json_encode(BASE_URL . '/portal.php', JSON_UNESCAPED_SLASHES) ?>;
    } catch (e) {
      showAlert('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ', false);
      verifyBtn.disabled = false; verifyBtn.textContent = '✓ ยืนยัน OTP เพื่อเข้าสู่ระบบ';
    }
  });

  if (form) form.addEventListener('submit', function () {
    var button = form.querySelector('[type="submit"]');
    if (button) { button.disabled = true; button.textContent = 'กำลังเข้าสู่ระบบ...'; }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
