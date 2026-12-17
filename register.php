<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/social_auth.php';

if (customer_user()) {
    redirect(BASE_URL . '/portal.php');
}

$errors = [];
$name = '';
$username = '';
$phone = '';
$email = '';

if (is_post()) {
    csrf_verify();
    $registrationBlocked = customer_auth_is_blocked('register');
    $name = trim((string) ($_POST['display_name'] ?? ''));
    $username = trim((string) ($_POST['username'] ?? ''));
    $phone = trim((string) ($_POST['phone'] ?? ''));
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    $password = (string) ($_POST['password'] ?? '');
    $confirm = (string) ($_POST['confirm_password'] ?? '');

    if ($registrationBlocked) $errors[] = 'มีการส่งคำขอหลายครั้ง กรุณารอสักครู่แล้วลองใหม่';
    if (mb_strlen($name) < 2 || mb_strlen($name) > 120) $errors[] = 'กรุณากรอกชื่อ 2–120 ตัวอักษร';
    if (!preg_match('/^[A-Za-z0-9._-]{3,30}$/', $username)) $errors[] = 'ชื่อผู้ใช้ต้องมี 3–30 ตัว และใช้ a-z, 0-9, จุด, ขีดกลาง หรือขีดล่าง';
    if (!preg_match('/^[0-9+\-\s()]{8,30}$/', $phone)) $errors[] = 'กรุณากรอกเบอร์โทรศัพท์ให้ถูกต้อง';
    if ($email !== '' && (mb_strlen($email) > 190 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) $errors[] = 'รูปแบบอีเมลไม่ถูกต้อง';
    if (strlen($password) < 10 || !preg_match('/[A-Za-z]/', $password) || !preg_match('/[0-9]/', $password)) {
        $errors[] = 'รหัสผ่านต้องมีอย่างน้อย 10 ตัวอักษร และประกอบด้วยตัวอักษรกับตัวเลข';
    }
    if ($password !== $confirm) $errors[] = 'ยืนยันรหัสผ่านไม่ตรงกัน';
    if (!isset($_POST['accept_terms'])) $errors[] = 'กรุณายอมรับเงื่อนไขการใช้บัญชี';

    if (!$errors) {
        $pdo = db();
        $check = $pdo->prepare('SELECT 1 FROM customer_accounts WHERE username = ? OR (? <> "" AND email = ?) LIMIT 1');
        $check->execute([$username, $email, $email]);
        if ($check->fetchColumn()) {
            $errors[] = 'ชื่อผู้ใช้หรืออีเมลนี้ถูกใช้งานแล้ว';
        } else {
            try {
                $pdo->beginTransaction();
                $st = $pdo->prepare('INSERT INTO customer_accounts (username, display_name, phone, email, password_hash)
                                     VALUES (?, ?, ?, ?, ?)');
                $st->execute([
                    $username,
                    $name,
                    $phone,
                    $email !== '' ? $email : null,
                    password_hash($password, PASSWORD_DEFAULT),
                ]);
                $accountId = (int) $pdo->lastInsertId();
                $pdo->prepare('INSERT INTO customer_preferences (account_id) VALUES (?)')->execute([$accountId]);
                $pdo->commit();
                customer_activity_log($accountId, 'register', 'สมัครสมาชิก');
                customer_login(['id' => $accountId], isset($_POST['remember']));
                flash('success', 'สมัครสมาชิกเรียบร้อย ยินดีต้อนรับครับ');
                redirect(BASE_URL . '/portal.php');
            } catch (PDOException $e) {
                if ($pdo->inTransaction()) $pdo->rollBack();
                if ((string) $e->getCode() === '23000') {
                    $errors[] = 'ชื่อผู้ใช้หรืออีเมลนี้ถูกใช้งานแล้ว';
                } else {
                    throw $e;
                }
            }
            if ($errors && !$registrationBlocked) customer_auth_failed('register');
        }
    }
}

$pageTitle = 'สมัครสมาชิก - ' . site_name();
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
?>
<section class="auth-page wrap">
  <div class="auth-card">
    <aside class="auth-aside">
      <a class="auth-back" href="<?= BASE_URL ?>/index.php">← กลับไปหน้าร้าน</a>
      <div class="auth-aside-content">
        <?php if (setting('logo') !== ''): ?>
          <img src="<?= e(media_url(setting('logo'))) ?>" alt="<?= e(site_name()) ?>" style="width:auto;height:auto;max-width:112px;max-height:112px;object-fit:contain;display:block;margin-bottom:14px;filter:drop-shadow(0 6px 18px rgba(0,0,0,.28))">
        <?php else: ?>
          <span class="auth-mark">G</span>
        <?php endif; ?>
        <h1>บัญชี GamerShop</h1>
        <p>สมัครสมาชิกเพื่อเก็บประวัติออเดอร์ ดูสถานะ และกลับมาใช้งานได้สะดวกขึ้น</p>
        <ul><li>ซื้อสินค้าแบบ Guest ได้ตามปกติ</li><li>ออเดอร์เดิมจะเชื่อมบัญชีได้หลังยืนยันด้วยเลขออเดอร์และเบอร์โทร</li></ul>
      </div>
    </aside>
    <div class="auth-form-wrap">
      <div class="auth-heading">
        <h2>สร้างบัญชีใหม่</h2>
        <p>มีบัญชีอยู่แล้ว? <a href="<?= BASE_URL ?>/login.php">เข้าสู่ระบบ</a></p>
      </div>
      <?= social_auth_render_block('register') ?>
      <div style="display:grid;grid-template-columns:1fr 1fr;gap:6px;margin-bottom:14px;background:#f1f5f9;padding:4px;border-radius:11px">
        <button type="button" class="btn btn-sm btn-primary" id="regTabOtp" style="width:100%">📧 สมัครด้วยอีเมล (OTP)</button>
        <button type="button" class="btn btn-sm" id="regTabPass" style="width:100%;background:transparent;border-color:transparent">👤 สมัครด้วยรหัสผ่าน</button>
      </div>
      <?php if ($errors): ?><div class="auth-errors" role="alert"><?php foreach ($errors as $error): ?><div><?= e($error) ?></div><?php endforeach; ?></div><?php endif; ?>

      <!-- Email OTP Registration Flow -->
      <div id="regOtpPane" class="auth-form">
        <div id="regOtpAlert" class="auth-errors" hidden></div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:10px">
          <label class="f-label">ชื่อ<input type="text" id="regOtpFirst" maxlength="80" autocomplete="given-name" placeholder="กรอกชื่อ"></label>
          <label class="f-label">นามสกุล<input type="text" id="regOtpLast" maxlength="80" autocomplete="family-name" placeholder="กรอกนามสกุล"></label>
        </div>
        <label class="f-label">อีเมล <span class="req">*</span><input type="email" id="regOtpEmail" maxlength="190" autocomplete="email" placeholder="you@email.com" required></label>
        <label class="f-label">เบอร์โทรศัพท์ (ไม่บังคับ กรอกภายหลังได้)<input type="tel" id="regOtpPhone" maxlength="30" inputmode="tel" autocomplete="tel" placeholder="08x-xxx-xxxx"></label>
        <button type="button" class="btn btn-primary auth-submit" id="regSendOtpBtn">📧 ส่งรหัส OTP 6 หลักไปที่อีเมล</button>

        <div id="regOtpVerifyWrap" hidden style="margin-top:8px;padding:14px;border-radius:12px;background:#eff6ff;border:1px solid #bfdbfe">
          <label class="f-label">รหัส OTP 6 หลัก (ตรวจสอบในกล่องจดหมาย / สแปม)<input type="text" id="regOtpCode" maxlength="6" inputmode="numeric" pattern="[0-9]{6}" placeholder="กรอกตัวเลข 6 หลัก" style="letter-spacing:6px;font-weight:800;font-size:1.1rem;text-align:center"></label>
          <label class="auth-check"><input type="checkbox" id="regOtpRemember" checked> จดจำการเข้าสู่ระบบ 30 วัน</label>
          <button type="button" class="btn btn-primary auth-submit" id="regVerifyOtpBtn" style="margin-top:6px">✓ ยืนยัน OTP และเข้าสู่ระบบทันที</button>
        </div>
        <a class="auth-guest" href="<?= BASE_URL ?>/index.php">ซื้อสินค้าโดยไม่สมัครสมาชิก</a>
      </div>

      <form method="post" class="auth-form" id="registerForm" hidden>
        <?= csrf_field() ?>
        <label class="f-label">ชื่อที่ใช้แสดง<input name="display_name" maxlength="120" autocomplete="name" required value="<?= e($name) ?>"></label>
        <label class="f-label">ชื่อผู้ใช้<input name="username" minlength="3" maxlength="30" autocomplete="username" pattern="[A-Za-z0-9._-]{3,30}" required value="<?= e($username) ?>"></label>
        <label class="f-label">เบอร์โทรศัพท์<input name="phone" type="tel" inputmode="tel" autocomplete="tel" maxlength="30" required value="<?= e($phone) ?>"></label>
        <label class="f-label">อีเมล <span class="muted">(ไม่บังคับ)</span><input name="email" type="email" autocomplete="email" maxlength="190" value="<?= e($email) ?>"></label>
        <div class="auth-password-grid">
          <label class="f-label">รหัสผ่าน<input name="password" type="password" minlength="10" autocomplete="new-password" required></label>
          <label class="f-label">ยืนยันรหัสผ่าน<input name="confirm_password" type="password" minlength="10" autocomplete="new-password" required></label>
        </div>
        <p class="auth-hint" id="passwordHint">อย่างน้อย 10 ตัวอักษร มีตัวอักษรและตัวเลข</p>
        <label class="auth-check"><input type="checkbox" name="remember" value="1" checked> จดจำการเข้าสู่ระบบในอุปกรณ์นี้ 30 วัน</label>
        <label class="auth-check"><input type="checkbox" name="accept_terms" value="1" required> ยอมรับเงื่อนไขการใช้บัญชีและการจัดการข้อมูลที่จำเป็น</label>
        <button class="btn btn-primary auth-submit" type="submit">สมัครสมาชิก</button>
        <a class="auth-guest" href="<?= BASE_URL ?>/index.php">ซื้อสินค้าโดยไม่สมัครสมาชิก</a>
      </form>
    </div>
  </div>
</section>
<script>
(function () {
  var form = document.getElementById('registerForm');
  var otpPane = document.getElementById('regOtpPane');
  var tabOtp = document.getElementById('regTabOtp');
  var tabPass = document.getElementById('regTabPass');
  var hasPostErr = <?= $errors ? 'true' : 'false' ?>;
  function setMode(mode) {
    var isOtp = mode === 'otp';
    if (otpPane) otpPane.hidden = !isOtp;
    if (form) form.hidden = isOtp;
    if (tabOtp) { tabOtp.classList.toggle('btn-primary', isOtp); tabOtp.style.background = isOtp ? '' : 'transparent'; }
    if (tabPass) { tabPass.classList.toggle('btn-primary', !isOtp); tabPass.style.background = !isOtp ? '' : 'transparent'; }
  }
  if (tabOtp) tabOtp.addEventListener('click', function () { setMode('otp'); });
  if (tabPass) tabPass.addEventListener('click', function () { setMode('pass'); });
  if (hasPostErr) setMode('pass');

  var csrf = <?= json_encode(csrf_token(), JSON_UNESCAPED_UNICODE) ?>;
  var apiUrl = <?= json_encode(BASE_URL . '/api-member-otp.php', JSON_UNESCAPED_SLASHES) ?>;
  var alertBox = document.getElementById('regOtpAlert');
  var sendBtn = document.getElementById('regSendOtpBtn');
  var verifyBtn = document.getElementById('regVerifyOtpBtn');
  var verifyWrap = document.getElementById('regOtpVerifyWrap');
  var cdTimer = 0;

  function showAlert(msg, ok) {
    if (!alertBox) return;
    alertBox.hidden = false;
    alertBox.textContent = msg;
    alertBox.style.background = ok ? '#f0fdf4' : '';
    alertBox.style.borderColor = ok ? '#bbf7d0' : '';
    alertBox.style.color = ok ? '#166534' : '';
  }
  function startCooldown(sec) {
    clearInterval(cdTimer);
    var left = sec;
    sendBtn.disabled = true;
    sendBtn.textContent = 'ส่งรหัส OTP อีกครั้ง (' + left + ' วิ)';
    cdTimer = setInterval(function () {
      left--;
      if (left <= 0) {
        clearInterval(cdTimer);
        sendBtn.disabled = false;
        sendBtn.textContent = '📧 ขอรหัส OTP ใหม่อีกครั้ง';
      } else {
        sendBtn.textContent = 'ส่งรหัส OTP อีกครั้ง (' + left + ' วิ)';
      }
    }, 1000);
  }

  if (sendBtn) sendBtn.addEventListener('click', async function () {
    var email = (document.getElementById('regOtpEmail').value || '').trim();
    if (!email) { showAlert('กรุณากรอกอีเมลก่อนขอรหัส OTP', false); return; }
    sendBtn.disabled = true;
    sendBtn.textContent = 'กำลังส่งรหัส OTP...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({ csrf_token: csrf, action: 'request_otp', purpose: 'register', email: email })
      });
      var d = await r.json();
      if (!d.ok) {
        showAlert(d.error || 'ส่งรหัส OTP ไม่สำเร็จ', false);
        if (d.retry_after) startCooldown(Number(d.retry_after));
        else { sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลักไปที่อีเมล'; }
        return;
      }
      showAlert(d.message || 'ส่งรหัส OTP แล้ว กรุณาตรวจสอบอีเมล', true);
      if (verifyWrap) verifyWrap.hidden = false;
      var codeInp = document.getElementById('regOtpCode');
      if (codeInp) codeInp.focus();
      startCooldown(45);
    } catch (e) {
      showAlert('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ กรุณาลองใหม่', false);
      sendBtn.disabled = false; sendBtn.textContent = '📧 ส่งรหัส OTP 6 หลักไปที่อีเมล';
    }
  });

  if (verifyBtn) verifyBtn.addEventListener('click', async function () {
    var email = (document.getElementById('regOtpEmail').value || '').trim();
    var otp = (document.getElementById('regOtpCode').value || '').trim();
    if (otp.length !== 6) { showAlert('กรุณากรอกรหัส OTP 6 หลักให้ครบ', false); return; }
    verifyBtn.disabled = true;
    verifyBtn.textContent = 'กำลังตรวจสอบรหัส...';
    try {
      var r = await fetch(apiUrl, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
        body: JSON.stringify({
          csrf_token: csrf, action: 'verify_register', email: email, otp: otp,
          first_name: (document.getElementById('regOtpFirst').value || '').trim(),
          last_name: (document.getElementById('regOtpLast').value || '').trim(),
          phone: (document.getElementById('regOtpPhone').value || '').trim(),
          remember: !!document.getElementById('regOtpRemember').checked
        })
      });
      var d = await r.json();
      if (!d.ok) {
        showAlert(d.error || 'ยืนยัน OTP ไม่สำเร็จ', false);
        verifyBtn.disabled = false; verifyBtn.textContent = '✓ ยืนยัน OTP และเข้าสู่ระบบทันที';
        return;
      }
      showAlert(d.message || 'สมัครสมาชิกสำเร็จ!', true);
      window.location.href = d.redirect || <?= json_encode(BASE_URL . '/portal.php', JSON_UNESCAPED_SLASHES) ?>;
    } catch (e) {
      showAlert('เชื่อมต่อเซิร์ฟเวอร์ไม่สำเร็จ', false);
      verifyBtn.disabled = false; verifyBtn.textContent = '✓ ยืนยัน OTP และเข้าสู่ระบบทันที';
    }
  });

  var password = form && form.querySelector('[name="password"]');
  var hint = document.getElementById('passwordHint');
  if (password && hint) {
    password.addEventListener('input', function () {
      var strong = password.value.length >= 10 && /[A-Za-z]/.test(password.value) && /[0-9]/.test(password.value);
      hint.textContent = strong ? 'รหัสผ่านผ่านเกณฑ์ขั้นต่ำ' : 'อย่างน้อย 10 ตัวอักษร มีตัวอักษรและตัวเลข';
      hint.classList.toggle('is-ready', strong);
    });
  }
  if (form) form.addEventListener('submit', function () {
    var button = form.querySelector('[type="submit"]');
    if (button) { button.disabled = true; button.textContent = 'กำลังสมัคร...'; }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
