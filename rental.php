<?php
declare(strict_types=1);
/**
 * GamerShop โชค — หน้าหมวดหมู่ "เช่าเว็บไซต์" & สมัครเปิดร้านเช่า (Central Website Rental System)
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/rental_platform.php';
require_once __DIR__ . '/includes/promptpay_qr.php';

$pdo = db();
rental_ensure_schema($pdo);

/* ---------- AJAX ตรวจสอบความว่างของรหัส URL ร้าน (slug) ---------- */
if (isset($_GET['check_slug'])) {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    [$ok, $msgOrSlug] = rental_validate_slug($pdo, (string) $_GET['check_slug']);
    echo json_encode([
        'ok' => $ok,
        'slug' => $ok ? $msgOrSlug : rental_normalize_slug((string) $_GET['check_slug']),
        'message' => $ok ? 'สามารถใช้ชื่อ URL นี้ได้' : $msgOrSlug,
        'preview_url' => $ok ? rental_tenant_url($msgOrSlug) : '',
        'subdomain_preview' => $ok ? rental_future_subdomain_preview($msgOrSlug) : '',
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

$plans = $pdo->query('SELECT * FROM rental_plans WHERE is_active = 1 ORDER BY sort_order ASC, price ASC')->fetchAll();
$paySet = payment_settings_row();
$errors = [];

/* ---------- POST: สมัครเช่าเว็บไซต์ หรือ แนบสลิปค่าเช่า ---------- */
if (is_post()) {
    csrf_verify();
    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'apply_rental') {
        $planId    = (int) ($_POST['plan_id'] ?? 0);
        $shopName  = trim((string) ($_POST['shop_name'] ?? ''));
        $slugRaw   = trim((string) ($_POST['slug'] ?? ''));
        $ownerName = trim((string) ($_POST['owner_name'] ?? ''));
        $ownerMail = trim((string) ($_POST['owner_email'] ?? ''));
        $ownerTel  = trim((string) ($_POST['owner_phone'] ?? ''));
        $username  = trim((string) ($_POST['admin_username'] ?? ''));
        $password  = (string) ($_POST['admin_password'] ?? '');

        $planSt = $pdo->prepare('SELECT * FROM rental_plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $planSt->execute([$planId]);
        $plan = $planSt->fetch();
        if (!$plan) {
            $errors[] = 'กรุณาเลือกแพ็กเกจเช่าที่เปิดให้บริการ';
        }
        if (mb_strlen($shopName) < 2 || mb_strlen($shopName) > 150) {
            $errors[] = 'กรุณากรอกชื่อร้าน 2–150 ตัวอักษร';
        }
        [$slugOk, $slugRes] = rental_validate_slug($pdo, $slugRaw);
        if (!$slugOk) {
            $errors[] = $slugRes;
        }
        if (mb_strlen($ownerName) < 2 || mb_strlen($ownerName) > 140) {
            $errors[] = 'กรุณากรอกชื่อเจ้าของร้าน';
        }
        if (!filter_var($ownerMail, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'กรุณากรอกอีเมลให้ถูกต้อง';
        }
        if (!preg_match('/^[0-9+\-\s()]{8,25}$/', $ownerTel)) {
            $errors[] = 'กรุณากรอกเบอร์โทรศัพท์ติดต่อให้ถูกต้อง';
        }
        if (!preg_match('/^[a-zA-Z0-9_.-]{4,40}$/', $username)) {
            $errors[] = 'ชื่อผู้ใช้หลังร้าน (Username) ต้องเป็นภาษาอังกฤษ/ตัวเลข 4–40 ตัวอักษร';
        }
        if (strlen($password) < 6) {
            $errors[] = 'รหัสผ่านหลังร้านต้องมีอย่างน้อย 6 ตัวอักษร';
        }

        $pendingLogo = null;
        $logoFile = $_FILES['shop_logo'] ?? [];
        if (($logoFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            [$lp, $le] = save_upload($logoFile, 'rental_logos', ['image']);
            if ($le) {
                $errors[] = 'โลโก้ร้าน: ' . $le;
            } else {
                $pendingLogo = $lp;
            }
        }

        if (!$errors && $plan) {
            $tenantCode = rental_generate_tenant_code($pdo);
            $contractNo = rental_generate_contract_no($pdo);
            $pwHash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("INSERT INTO tenants
                    (tenant_code, slug, shop_name, owner_name, owner_email, owner_phone, pending_username, pending_password_hash, pending_logo, plan_id, status, features_json)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', ?)")
                    ->execute([
                        $tenantCode, $slugRes, $shopName, $ownerName, $ownerMail, $ownerTel,
                        $username, $pwHash, $pendingLogo, (int) $plan['id'], (string) ($plan['features_json'] ?? '{}'),
                    ]);
                $tenantId = (int) $pdo->lastInsertId();

                $pdo->prepare("INSERT INTO tenant_subscriptions
                    (contract_no, tenant_id, plan_id, plan_name, duration_days, amount, payment_status, status, is_renewal)
                    VALUES (?, ?, ?, ?, ?, ?, 'unpaid', 'pending', 0)")
                    ->execute([
                        $contractNo, $tenantId, (int) $plan['id'], (string) $plan['name'],
                        (int) $plan['duration_days'], (float) $plan['price'],
                    ]);
                $pdo->commit();
                $_SESSION['rental_contracts'][$contractNo] = true;
                rental_audit($pdo, $tenantId, 'system', null, $ownerName, 'rental_applied', 'สมัครเช่าแพ็กเกจ ' . $plan['name'] . ' รหัสสัญญา ' . $contractNo . ' URL /s/' . $slugRes);
                flash('success', 'ส่งคำขอเช่าเว็บไซต์เรียบร้อยแล้ว! รหัสสัญญา ' . $contractNo . ' กรุณาชำระค่าบริการและแนบสลิปเพื่อรอแอดมินอนุมัติ');
                redirect(BASE_URL . '/rental.php?contract=' . rawurlencode($contractNo) . '#contract-status');
            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $errors[] = 'ไม่สามารถบันทึกคำขอได้ในขณะนี้: ' . $e->getMessage();
            }
        }
    } elseif ($action === 'upload_rental_slip') {
        $contractNo = trim((string) ($_POST['contract_no'] ?? ''));
        $st = $pdo->prepare('SELECT s.*, t.tenant_code, t.slug, t.shop_name FROM tenant_subscriptions s JOIN tenants t ON t.id = s.tenant_id WHERE s.contract_no = ? LIMIT 1');
        $st->execute([$contractNo]);
        $sub = $st->fetch();
        if (!$sub) {
            flash('error', 'ไม่พบรหัสสัญญาเช่านี้');
            redirect(BASE_URL . '/rental.php#contract-status');
        }
        $file = $_FILES['slip'] ?? [];
        [$path, $err] = save_upload($file, 'rental_slips', ['image']);
        if ($err || !$path) {
            flash('error', $err ?: 'กรุณาแนบไฟล์สลิปการโอนเงิน');
            redirect(BASE_URL . '/rental.php?contract=' . rawurlencode($contractNo) . '#contract-status');
        }
        $pdo->prepare("INSERT INTO tenant_payments (tenant_id, subscription_id, amount, slip_image, status, note) VALUES (?, ?, ?, ?, 'pending', 'ลูกค้าแนบสลิปค่าเช่าเว็บไซต์')")
            ->execute([(int) $sub['tenant_id'], (int) $sub['id'], (float) $sub['amount'], $path]);
        $pdo->prepare("UPDATE tenant_subscriptions SET payment_status = 'pending' WHERE id = ?")->execute([(int) $sub['id']]);
        rental_audit($pdo, (int) $sub['tenant_id'], 'system', null, 'ผู้เช่า', 'rental_slip_uploaded', 'แนบสลิปสัญญา ' . $contractNo);
        flash('success', 'ส่งสลิปค่าเช่าเรียบร้อยแล้ว กรุณารอแอดมินศูนย์กลางตรวจสอบและเปิดใช้งานเว็บไซต์ให้คุณ');
        redirect(BASE_URL . '/rental.php?contract=' . rawurlencode($contractNo) . '#contract-status');
    }
}

/* ---------- ตรวจสอบสถานะสัญญาเช่า ---------- */
$viewContract = null;
$viewPayments = [];
$contractQuery = trim((string) ($_GET['contract'] ?? ''));
$phoneQuery = trim((string) ($_GET['phone'] ?? ''));
if ($contractQuery !== '') {
    $cst = $pdo->prepare('SELECT s.*, t.tenant_code, t.slug, t.shop_name, t.owner_name, t.owner_phone, t.status AS tenant_status, t.expires_at AS tenant_expires_at, t.suspend_reason
                          FROM tenant_subscriptions s
                          JOIN tenants t ON t.id = s.tenant_id
                          WHERE s.contract_no = ? LIMIT 1');
    $cst->execute([$contractQuery]);
    $cand = $cst->fetch() ?: null;
    if ($cand) {
        $canView = !empty($_SESSION['rental_contracts'][$contractQuery]) || admin_user() !== null;
        if (!$canView && $phoneQuery !== '') {
            $p1 = preg_replace('/\D+/', '', $phoneQuery);
            $p2 = preg_replace('/\D+/', '', (string) $cand['owner_phone']);
            $canView = ($p1 !== '' && $p1 === $p2);
        }
        if ($canView) {
            $viewContract = $cand;
            $pst = $pdo->prepare('SELECT * FROM tenant_payments WHERE subscription_id = ? ORDER BY id DESC');
            $pst->execute([(int) $cand['id']]);
            $viewPayments = $pst->fetchAll();
        } else {
            $errors[] = 'กรุณากรอกเบอร์โทรศัพท์ที่สมัครคู่กับรหัสสัญญา ' . $contractQuery . ' เพื่อตรวจสอบสถานะ';
        }
    } else {
        $errors[] = 'ไม่พบรหัสสัญญาเช่า ' . $contractQuery;
    }
}

$activeShopsCount = (int) $pdo->query("SELECT COUNT(*) FROM tenants WHERE status = 'active'")->fetchColumn();

$pageTitle = 'เช่าเว็บไซต์ร้านเติมเกม - ' . site_name();
$metaDesc = 'บริการเช่าเว็บไซต์ร้านเติมเกมแบบครบวงจรโดย ' . site_name() . ' แยกหน้าร้าน หลังร้าน สินค้า ออเดอร์ สมาชิก และลิงก์เฉพาะร้าน พร้อมเปิดขายทันที';
require __DIR__ . '/includes/header.php';
?>
<div class="wrap" style="padding-top:24px;padding-bottom:48px">
  <!-- Hero Section: Blue Neon Gaming Style -->
  <section class="rent-hero">
    <div class="rent-hero-copy">
      <span class="rent-pill">🌐 CENTRAL WEBSITE RENTAL PLATFORM · <?= e(site_name()) ?></span>
      <h1>เปิดร้านเติมเกมออนไลน์ของคุณเอง<br><span class="rent-glow">แยกหน้าร้าน · หลังร้าน · ลิงก์เฉพาะร้าน</span></h1>
      <p>ระบบเช่าเว็บไซต์แบบหลายร้านควบคุมโดยศูนย์กลาง <strong><?= e(site_name()) ?></strong> ไม่ต้องเขียนโค้ดเอง ไม่ต้องเช่าโฮสต์แยก ได้ครบทั้งหน้าร้าน หลังร้านจัดการสินค้า ราคา ออเดอร์ ตรวจสลิป สมาชิก พนักงาน แชท และรายงานยอดขาย</p>
      <div class="rent-hero-cta">
        <a class="btn btn-primary" href="#packages">ดูแพ็กเกจและราคาเช่า</a>
        <a class="btn btn-ghost" href="#apply-form" style="background:rgba(255,255,255,.12);color:#fff;border-color:rgba(147,197,253,.4)">สมัครเช่าเว็บไซต์ทันที</a>
        <a class="btn btn-ghost" href="<?= BASE_URL ?>/phone-ui/?view=contacts" style="background:rgba(14,165,233,.18);color:#e0f2fe;border-color:rgba(56,189,248,.45)">📞 ติดต่อแอดมิน</a>
      </div>
      <div class="rent-hero-stats">
        <div><b>12 ระบบ</b><span>ครบจบในที่เดียว</span></div>
        <div><b>100% แยกข้อมูล</b><span>สินค้า/ออเดอร์ไม่ปะปน</span></div>
        <div><b><?= $activeShopsCount ?>+ ร้าน</b><span>กำลังเปิดให้บริการ</span></div>
      </div>
    </div>

    <!-- Mockup Preview of Rented Storefront & Admin -->
    <div class="rent-preview-stack" aria-label="ตัวอย่างเว็บไซต์ที่ผู้เช่าจะได้รับ">
      <div class="rent-mock">
        <div class="rent-mock-bar"><i></i><i></i><i></i><span><?= e(rtrim(BASE_URL, '/')) ?>/s/shop001</span></div>
        <div class="rent-mock-body">
          <div class="rent-mock-top">
            <strong>⚡ ร้านเช่าของคุณ (SHOP-001)</strong>
            <span>PromptPay QR · แชทสด</span>
          </div>
          <div class="rent-mock-grid">
            <div class="rent-mock-card"><b>💎 เติมเพชรเกม</b><small>แพ็กเกจ + กรอก UID</small></div>
            <div class="rent-mock-card"><b>🎟 บัตรเติมเกม</b><small>ตั้งราคาเองได้อิสระ</small></div>
            <div class="rent-mock-card"><b>🧾 หลังร้านแยก</b><small>ตรวจสลิป + รายงานยอด</small></div>
            <div class="rent-mock-card"><b>👥 ทีมงานร้าน</b><small>เพิ่มพนักงาน/กำหนดสิทธิ์</small></div>
          </div>
          <div class="rent-mock-foot">รองรับทั้งคอมพิวเตอร์ & มือถือ · พร้อมต่อยอด Subdomain ในอนาคต</div>
        </div>
      </div>
    </div>
  </section>

  <!-- 12 Included Features -->
  <section style="margin-top:34px">
    <div class="section-head">
      <div>
        <h2><span class="h-ico">⚡</span> สิ่งที่ผู้เช่าจะได้รับครบทั้ง 12 ระบบ</h2>
        <p>บริหารร้านของคุณผ่านหลังร้านส่วนตัวโดยสมบูรณ์ ไม่ปะปนกับร้านอื่น</p>
      </div>
    </div>
    <div class="rent-feat-grid">
      <?php
      $feats = [
        ['🏪', '1. หน้าร้านของตัวเอง', 'ธีมเกมมิ่ง Blue Neon ทันสมัย รองรับมือถือและคอมพิวเตอร์ ปรับชื่อร้าน โลโก้ และสีได้'],
        ['🛠', '2. หลังร้านส่วนตัว', 'ล็อกอินแยกเฉพาะร้านผ่าน /s/ชื่อร้าน/admin จัดการทุกอย่างได้เองทันที'],
        ['🎮', '3. จัดการสินค้า & หมวดหมู่', 'เพิ่ม/แก้ไข/เปิด-ปิดสินค้า อัปโหลดรูปสินค้าแยกพื้นที่เฉพาะร้าน'],
        ['💰', '4. จัดการแพ็กเกจ & ราคา', 'ตั้งราคาสินค้าและเพิ่มแพ็กเกจเติมเกมได้หลายระดับตามต้องการ'],
        ['🧾', '5. จัดการออเดอร์ & ตรวจสลิป', 'รับออเดอร์พร้อมข้อมูล UID/Player ID ดูรูปสลิป กดยืนยันหรือปฏิเสธได้ทันที'],
        ['👤', '6. ระบบจัดการลูกค้า', 'เก็บประวัติลูกค้าและยอดซื้อของร้านคุณโดยเฉพาะ'],
        ['🪪', '7. ระบบสมาชิกหน้าร้าน', 'ลูกค้าสมัครสมาชิก ล็อกอิน และเช็กประวัติออเดอร์ในร้านของคุณได้'],
        ['🧑‍💼', '8. จัดการพนักงาน & สิทธิ์', 'เพิ่มบัญชีผู้จัดการ/พนักงานร้าน พร้อมกำหนดสิทธิ์เข้าถึงแต่ละเมนู'],
        ['💬', '9. ระบบแชทของร้าน', 'ลูกค้าทักแชทสอบถามที่หน้าร้าน และเจ้าของร้านตอบกลับจากหลังร้านได้ทันที'],
        ['⚙', '10. ตั้งค่าร้าน & PromptPay QR', 'ใส่เลขบัญชี/พร้อมเพย์ของร้านคุณเอง สร้าง QR ล็อกยอดเงินอัตโนมัติทุกออเดอร์'],
        ['🖼', '11. จัดการรูปภาพ & แบนเนอร์', 'อัปโหลดโลโก้และแบนเนอร์โปรโมชันของร้านแยกโฟลเดอร์ปลอดภัย'],
        ['📊', '12. รายงานยอดขาย & ต่ออายุ', 'สรุปยอดขายรายวัน/เดือน/รวม สินค้าขายดี และดูวันหมดอายุสัญญาชัดเจน'],
      ];
      foreach ($feats as $ft): ?>
        <div class="rent-feat-card">
          <div class="rent-feat-ico"><?= $ft[0] ?></div>
          <div>
            <h3><?= e($ft[1]) ?></h3>
            <p><?= e($ft[2]) ?></p>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Packages & Pricing -->
  <section id="packages" style="margin-top:38px">
    <div class="section-head">
      <div>
        <h2><span class="h-ico">💎</span> แพ็กเกจและราคาเช่าเว็บไซต์</h2>
        <p>เลือกแพ็กเกจที่เหมาะกับขนาดร้านของคุณ — เมื่อหมดอายุระบบระงับชั่วคราวโดยไม่ลบข้อมูลร้านและลูกค้า</p>
      </div>
    </div>
    <div class="rent-plan-grid">
      <?php foreach ($plans as $pl):
        $pf = json_decode((string) ($pl['features_json'] ?? '{}'), true) ?: [];
        $isFeat = !empty($pl['is_featured']);
      ?>
        <div class="rent-plan-card <?= $isFeat ? 'is-featured' : '' ?>">
          <?php if ($isFeat): ?><span class="rent-plan-badge">🔥 แนะนำคุ้มสุด</span><?php endif; ?>
          <h3><?= e($pl['name']) ?></h3>
          <div class="rent-plan-price">
            <strong><?= money($pl['price']) ?></strong>
            <span>/ <?= (int) $pl['duration_days'] ?> วัน</span>
          </div>
          <p class="small muted"><?= e((string) ($pl['description'] ?? '')) ?></p>
          <ul class="rent-plan-list">
            <li>✓ หน้าร้าน + หลังร้านส่วนตัว (URL แยกร้านไม่ซ้ำ)</li>
            <li>✓ เพิ่มสินค้าได้สูงสุด <strong><?= (int) $pl['max_products'] ?> รายการ</strong></li>
            <li>✓ บัญชีพนักงานได้สูงสุด <strong><?= (int) $pl['max_staff'] ?> บัญชี</strong></li>
            <li>✓ พื้นที่เก็บรูป/สลิป <strong><?= (int) $pl['storage_mb'] ?> MB</strong></li>
            <li>✓ ระบบแชท สมาชิก แบนเนอร์ รายงานยอดขาย & PromptPay QR</li>
            <li><?= !empty($pf['custom_domain']) ? '✓ รองรับเชื่อมต่อ Subdomain/โดเมนในอนาคต' : '• ใช้ Path URL (/shop/s/ชื่อร้าน) พร้อมอัปเกรดได้ภายหลัง' ?></li>
          </ul>
          <button type="button" class="btn <?= $isFeat ? 'btn-primary' : 'btn-ghost' ?> btn-block" data-pick-plan="<?= (int) $pl['id'] ?>">เลือกแพ็กเกจนี้</button>
        </div>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Contract Status / Payment Slip Panel -->
  <section id="contract-status" style="margin-top:38px">
    <div class="panel">
      <div style="display:flex;justify-content:space-between;align-items:center;gap:12px;flex-wrap:wrap">
        <div>
          <h2 style="margin:0;font-size:1.2rem;color:var(--navy)">🔎 ตรวจสอบสถานะคำขอเช่า / แนบสลิปค่าเช่า</h2>
          <p class="small muted" style="margin:4px 0 0">กรอกรหัสสัญญาเช่า (เช่น CTR-20261212-XXXX) และเบอร์โทรที่ใช้สมัคร</p>
        </div>
      </div>
      <form method="get" action="<?= BASE_URL ?>/rental.php#contract-status" class="rent-track-form" style="margin-top:12px">
        <input type="text" name="contract" value="<?= e($contractQuery) ?>" placeholder="รหัสสัญญา เช่น CTR-20261212-XXXX" required>
        <input type="text" name="phone" value="<?= e($phoneQuery) ?>" placeholder="เบอร์โทรศัพท์ที่ใช้สมัคร" required>
        <button class="btn btn-primary" type="submit">ตรวจสอบสัญญา</button>
      </form>

      <?php if ($viewContract): ?>
        <?php
          $liveShopUrl = rental_tenant_url((string) $viewContract['slug']);
          $liveAdminUrl = rental_tenant_url((string) $viewContract['slug'], 'admin');
          $ppId = setting('promptpay_id', '');
          $ppOn = setting('promptpay_dynamic_enabled', '0') === '1' && promptpay_is_valid_id($ppId) && (float) $viewContract['amount'] > 0;
          $ppPl = $ppOn ? promptpay_payload($ppId, (float) $viewContract['amount']) : null;
        ?>
        <div class="rent-contract-box">
          <div class="rent-contract-head">
            <div>
              <div class="small muted">รหัสสัญญาเช่า</div>
              <strong style="font-size:1.15rem;color:var(--navy)"><?= e($viewContract['contract_no']) ?></strong>
              <span class="small muted"> · รหัสร้าน <?= e($viewContract['tenant_code']) ?></span>
            </div>
            <span class="status-pill st-<?= e($viewContract['tenant_status'] === 'active' ? 'completed' : ($viewContract['tenant_status'] === 'pending' ? 'awaiting_payment' : 'cancelled')) ?>">
              <?= e(rental_status_label((string) $viewContract['tenant_status'])) ?>
            </span>
          </div>
          <div class="info-list" style="margin-top:12px">
            <div class="row"><span>ชื่อร้าน</span><strong><?= e($viewContract['shop_name']) ?></strong></div>
            <div class="row"><span>แพ็กเกจ / ระยะเวลา</span><span><?= e($viewContract['plan_name']) ?> (<?= (int) $viewContract['duration_days'] ?> วัน)</span></div>
            <div class="row"><span>ยอดค่าเช่า</span><strong style="color:var(--purple)"><?= money($viewContract['amount']) ?></strong></div>
            <div class="row"><span>สถานะการชำระเงิน</span><strong><?= e(payment_label((string) $viewContract['payment_status'])) ?></strong></div>
            <div class="row"><span>ลิงก์หน้าร้าน (อัปเดตตาม Host ปัจจุบัน)</span><code><?= e($liveShopUrl) ?></code></div>
            <?php if (!empty($viewContract['tenant_expires_at'])): ?>
              <div class="row"><span>วันหมดอายุสัญญา</span><strong><?= e(date('d/m/Y H:i', strtotime((string) $viewContract['tenant_expires_at']))) ?></strong></div>
            <?php endif; ?>
          </div>

          <?php if ((string) $viewContract['tenant_status'] === 'active'): ?>
            <div class="note" style="background:#dcfce7;color:#166534;margin-top:14px">
              ✓ เว็บไซต์ร้านของคุณเปิดใช้งานเรียบร้อยแล้ว! สามารถเปิดหน้าร้านหรือเข้าสู่หลังร้านผู้เช่าด้วยบัญชีที่ตั้งไว้ตอนสมัครได้ทันที
              <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:10px">
                <a class="btn btn-primary btn-sm" href="<?= e($liveShopUrl) ?>" target="_blank">🏪 เปิดหน้าร้านของคุณ</a>
                <a class="btn btn-ghost btn-sm" href="<?= e($liveAdminUrl) ?>" target="_blank">🛠 เข้าหลังร้านผู้เช่า</a>
              </div>
            </div>
          <?php elseif ((string) $viewContract['payment_status'] === 'pending'): ?>
            <div class="note" style="background:#fef3c7;color:#92400e;margin-top:14px">
              ⏳ ได้รับสลิปการโอนเงินแล้ว กรุณารอแอดมินศูนย์กลางตรวจสอบและกดอนุมัติเปิดร้านให้คุณครับ
            </div>
          <?php else: ?>
            <div class="rent-pay-grid" style="margin-top:14px">
              <div class="rent-pay-col">
                <h4 style="margin:0 0 8px;color:var(--navy)">ช่องทางชำระค่าเช่า <?= money($viewContract['amount']) ?></h4>
                <?php if ($ppPl): ?>
                  <div style="text-align:center;background:#fff;border:1px solid #cbd5e1;border-radius:12px;padding:12px;margin-bottom:10px">
                    <div class="small" style="font-weight:700;color:#003d6a;margin-bottom:6px">🇹🇭 PromptPay QR ล็อกยอด <?= money($viewContract['amount']) ?></div>
                    <?= promptpay_qr_svg($ppPl, 180) ?>
                  </div>
                <?php elseif (!empty($paySet['qr_image'])): ?>
                  <div class="qr-box" style="margin-bottom:10px"><img src="<?= e(media_url($paySet['qr_image'])) ?>" alt="QR ชำระเงิน" style="max-width:190px"></div>
                <?php endif; ?>
                <?php if ($paySet): ?>
                  <div class="bank-info">
                    <?php if (!empty($paySet['bank_name'])): ?><div>ธนาคาร: <strong><?= e($paySet['bank_name']) ?></strong></div><?php endif; ?>
                    <?php if (!empty($paySet['account_name'])): ?><div>ชื่อบัญชี: <strong><?= e($paySet['account_name']) ?></strong></div><?php endif; ?>
                    <?php if (!empty($paySet['account_no'])): ?><div>เลขบัญชี: <strong><?= e($paySet['account_no']) ?></strong></div><?php endif; ?>
                  </div>
                <?php endif; ?>
              </div>
              <div class="rent-pay-col">
                <h4 style="margin:0 0 8px;color:var(--navy)">แนบสลิปยืนยันการชำระค่าเช่า</h4>
                <form method="post" enctype="multipart/form-data">
                  <?= csrf_field() ?>
                  <input type="hidden" name="action" value="upload_rental_slip">
                  <input type="hidden" name="contract_no" value="<?= e($viewContract['contract_no']) ?>">
                  <label class="f-label">เลือกไฟล์สลิปการโอน <span class="req">*</span>
                    <input type="file" name="slip" accept="image/*" required>
                    <span class="field-help">รองรับ JPG, PNG, WEBP ไม่เกิน 5 MB</span>
                  </label>
                  <button class="btn btn-purple btn-block" type="submit" style="margin-top:10px">ส่งสลิปเพื่อขออนุมัติเปิดร้าน</button>
                </form>
              </div>
            </div>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>
  </section>

  <!-- Rental Application Form -->
  <section id="apply-form" style="margin-top:38px">
    <div class="panel">
      <h2 style="margin:0 0 4px;font-size:1.3rem;color:var(--navy)">🚀 สมัครเช่าเว็บไซต์ร้านเติมเกม</h2>
      <p class="small muted" style="margin:0 0 16px">กรอกข้อมูลร้านและตั้งบัญชีเจ้าของร้าน เมื่อแอดมินอนุมัติระบบจะสร้างหน้าร้านและหลังร้านให้คุณโดยอัตโนมัติ</p>

      <?php if ($errors): ?>
        <div class="note" style="background:#fee2e2;color:#991b1b;margin-bottom:14px">
          <?php foreach ($errors as $er): ?><div>• <?= e($er) ?></div><?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" enctype="multipart/form-data" class="rent-form-grid">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="apply_rental">

        <label class="f-label span-2">เลือกแพ็กเกจเช่า <span class="req">*</span>
          <select name="plan_id" id="rentalPlanSelect" required>
            <?php foreach ($plans as $pl): ?>
              <option value="<?= (int) $pl['id'] ?>" <?= ((int) ($_POST['plan_id'] ?? 0) === (int) $pl['id'] || (!isset($_POST['plan_id']) && !empty($pl['is_featured']))) ? 'selected' : '' ?>>
                <?= e($pl['name']) ?> — <?= money($pl['price']) ?> / <?= (int) $pl['duration_days'] ?> วัน (<?= (int) $pl['max_products'] ?> สินค้า, <?= (int) $pl['max_staff'] ?> พนักงาน)
              </option>
            <?php endforeach; ?>
          </select>
        </label>

        <label class="f-label">ชื่อร้านของคุณ <span class="req">*</span>
          <input type="text" name="shop_name" required maxlength="150" value="<?= e((string) ($_POST['shop_name'] ?? '')) ?>" placeholder="เช่น TopupPro Shop">
        </label>

        <label class="f-label">รหัส URL ร้าน (ภาษาอังกฤษ/ตัวเลข 3–32 ตัว) <span class="req">*</span>
          <input type="text" name="slug" id="rentalSlugInput" required minlength="3" maxlength="32" pattern="[a-z0-9][a-z0-9\-]{1,30}[a-z0-9]" value="<?= e((string) ($_POST['slug'] ?? '')) ?>" placeholder="เช่น shop001 หรือ topuppro">
          <span class="field-help" id="slugStatusHelp">ลิงก์ร้านของคุณจะเป็น: <code><?= e(rtrim(BASE_URL, '/')) ?>/s/ชื่อร้าน</code></span>
        </label>

        <label class="f-label">ชื่อ-นามสกุล เจ้าของร้าน <span class="req">*</span>
          <input type="text" name="owner_name" required maxlength="140" value="<?= e((string) ($_POST['owner_name'] ?? '')) ?>" placeholder="ชื่อเจ้าของร้าน">
        </label>

        <label class="f-label">เบอร์โทรศัพท์ติดต่อ <span class="req">*</span>
          <input type="tel" name="owner_phone" required maxlength="25" value="<?= e((string) ($_POST['owner_phone'] ?? '')) ?>" placeholder="08x-xxx-xxxx">
        </label>

        <label class="f-label span-2">อีเมลเจ้าของร้าน <span class="req">*</span>
          <input type="email" name="owner_email" required maxlength="160" value="<?= e((string) ($_POST['owner_email'] ?? '')) ?>" placeholder="you@example.com">
        </label>

        <label class="f-label">ชื่อผู้ใช้เข้าหลังร้านผู้เช่า (Username) <span class="req">*</span>
          <input type="text" name="admin_username" required minlength="4" maxlength="40" pattern="[A-Za-z0-9_.\-]{4,40}" value="<?= e((string) ($_POST['admin_username'] ?? '')) ?>" placeholder="เช่น owner_topup">
        </label>

        <label class="f-label">รหัสผ่านเข้าหลังร้านผู้เช่า <span class="req">*</span>
          <input type="password" name="admin_password" required minlength="6" autocomplete="new-password" placeholder="อย่างน้อย 6 ตัวอักษร">
        </label>

        <label class="f-label span-2">โลโก้ร้านของคุณ (ไม่บังคับ — หากยังไม่ใส่จะเป็นโลโก้สีขาวเปล่า เปลี่ยนทีหลังในหลังร้านได้)
          <input type="file" name="shop_logo" accept="image/jpeg,image/png,image/webp">
          <span class="field-help">รองรับ JPG, PNG, WEBP — คุณสามารถปรับแต่งสินค้า หมวดหมู่ รูปภาพ โลโก้ และลิงก์ Discord เองได้อิสระหลังเปิดร้าน</span>
        </label>

        <div class="span-2" style="margin-top:4px">
          <div class="note" style="margin-bottom:12px">
            <strong>หมายเหตุการทำงานบนระบบศูนย์กลาง:</strong> ร้านเช่าทุกแห่งทำงานผ่านเครื่องเซิร์ฟเวอร์ศูนย์กลาง <?= e(site_name()) ?> เมื่อศูนย์กลางออนไลน์ทุกร้านใช้งานได้ทันที พร้อมข้อมูลและบัญชีแยกออกจากร้านอื่นอย่างเด็ดขาด
          </div>
          <div style="display:flex;gap:10px;flex-wrap:wrap">
            <button type="submit" class="btn btn-primary" style="min-width:220px">🚀 ยืนยันสมัครเช่าเว็บไซต์</button>
            <a class="btn btn-ghost" href="<?= BASE_URL ?>/phone-ui/?view=contacts">📞 สอบถามผู้ดูแลระบบก่อนสมัคร</a>
          </div>
        </div>
      </form>
    </div>
  </section>
</div>

<style>
.rent-hero{display:grid;grid-template-columns:minmax(0,1.15fr) minmax(0,.85fr);gap:24px;align-items:center;padding:28px;border-radius:22px;background:radial-gradient(circle at 15% 15%,rgba(56,189,248,.28),transparent 45%),linear-gradient(135deg,#0b1120,#172554 55%,#1e3a8a);color:#f8fafc;border:1px solid rgba(56,189,248,.35);box-shadow:0 18px 46px rgba(15,23,42,.24)}
.rent-hero-copy,.rent-hero>*,.rent-feat-card>div:last-child,.rent-plan-card,.rent-pay-col{min-width:0}
.rent-pill{display:inline-block;max-width:100%;box-sizing:border-box;white-space:normal;overflow-wrap:anywhere;padding:5px 12px;border-radius:999px;background:rgba(56,189,248,.18);border:1px solid rgba(125,211,252,.4);color:#bae6fd;font-size:.76rem;font-weight:700;letter-spacing:.04em;margin-bottom:10px}
.rent-hero h1{margin:0 0 10px;font-size:1.85rem;line-height:1.28;color:#fff;overflow-wrap:anywhere}
.rent-glow{color:#38bdf8;text-shadow:0 0 22px rgba(56,189,248,.55)}
.rent-hero p{margin:0;color:#cbd5e1;font-size:.95rem;line-height:1.65;overflow-wrap:anywhere}
.rent-hero-cta{display:flex;gap:10px;flex-wrap:wrap;margin-top:18px}
.rent-hero-cta .btn{min-height:44px}
.rent-hero-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:10px;margin-top:20px;padding-top:16px;border-top:1px solid rgba(148,163,184,.22)}
.rent-hero-stats b{display:block;font-size:1.05rem;color:#7dd3fc}
.rent-hero-stats span{font-size:.76rem;color:#cbd5e1}
.rent-mock{background:rgba(15,23,42,.86);border:1px solid rgba(96,165,250,.4);border-radius:16px;overflow:hidden;box-shadow:0 14px 36px rgba(0,0,0,.35)}
.rent-mock-bar{display:flex;align-items:center;gap:6px;padding:9px 12px;background:rgba(2,6,23,.7);border-bottom:1px solid rgba(148,163,184,.18);font-size:.74rem;color:#93c5fd}
.rent-mock-bar i{width:9px;height:9px;border-radius:50%;background:#38bdf8;display:inline-block;opacity:.75}
.rent-mock-bar span{min-width:0;margin-left:6px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap}
.rent-mock-body{padding:14px}
.rent-mock-top{display:flex;justify-content:space-between;align-items:center;gap:8px;margin-bottom:12px;font-size:.82rem}
.rent-mock-top>*{min-width:0;overflow-wrap:anywhere}
.rent-mock-top span{font-size:.72rem;color:#86efac;background:rgba(34,197,94,.16);padding:2px 8px;border-radius:999px}
.rent-mock-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:9px}
.rent-mock-card{background:rgba(30,58,138,.45);border:1px solid rgba(96,165,250,.28);border-radius:11px;padding:10px}
.rent-mock-card b{display:block;font-size:.82rem;color:#e0f2fe;overflow-wrap:anywhere}
.rent-mock-card small{display:block;font-size:.72rem;color:#94a3b8;margin-top:2px}
.rent-mock-foot{margin-top:12px;text-align:center;font-size:.74rem;color:#93c5fd;overflow-wrap:anywhere}
.rent-feat-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(250px,1fr));gap:14px}
.rent-feat-card{display:flex;gap:12px;padding:15px;border-radius:14px;background:#fff;border:1px solid #e2e8f0;box-shadow:0 4px 14px rgba(15,23,42,.04)}
.rent-feat-ico{width:40px;height:40px;border-radius:11px;background:linear-gradient(135deg,#eff6ff,#dbeafe);display:grid;place-items:center;font-size:1.25rem;flex:none}
.rent-feat-card h3{margin:0 0 4px;font-size:.95rem;color:var(--navy)}
.rent-feat-card p{margin:0;font-size:.82rem;color:#475569;line-height:1.5}
.rent-plan-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(265px,1fr));gap:18px}
.rent-plan-card{position:relative;background:#fff;border:1.5px solid #e2e8f0;border-radius:18px;padding:22px;display:flex;flex-direction:column;gap:10px;box-shadow:0 8px 22px rgba(15,23,42,.05)}
.rent-plan-card.is-featured{border-color:#2563eb;box-shadow:0 12px 32px rgba(37,99,235,.16);background:linear-gradient(180deg,#f8fbff,#fff)}
.rent-plan-badge{position:absolute;top:-11px;right:16px;background:linear-gradient(135deg,#2563eb,#0ea5e9);color:#fff;font-size:.74rem;font-weight:700;padding:3px 11px;border-radius:999px}
.rent-plan-card h3{margin:0;color:var(--navy);font-size:1.08rem}
.rent-plan-price strong{font-size:1.75rem;color:#2563eb}
.rent-plan-price span{color:#64748b;font-size:.88rem}
.rent-plan-list{list-style:none;padding:0;margin:4px 0 auto;display:flex;flex-direction:column;gap:7px;font-size:.85rem;color:#334155;overflow-wrap:anywhere}
.rent-form-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}
.rent-form-grid>*{min-width:0}
.rent-form-grid .span-2{grid-column:1/-1}
.rent-form-grid input,.rent-form-grid select{min-width:0;max-width:100%;box-sizing:border-box}
.rent-form-grid .field-help,.rent-form-grid code{overflow-wrap:anywhere;word-break:break-word}
.rent-track-form{display:grid;grid-template-columns:repeat(2,minmax(0,1fr)) auto;gap:10px}
.rent-track-form input{width:100%;min-width:0;box-sizing:border-box;height:44px;padding:0 12px;border:1px solid #cbd5e1;border-radius:10px;font:inherit}
.rent-contract-box{margin-top:16px;padding:16px;border-radius:14px;border:1.5px solid #cbd5e1;background:#f8fafc}
.rent-contract-head{display:flex;justify-content:space-between;align-items:center;gap:10px;flex-wrap:wrap}
.rent-contract-head>div,.rent-contract-box .row>*{min-width:0;overflow-wrap:anywhere}
.rent-pay-grid{display:grid;grid-template-columns:1fr 1fr;gap:16px}
.rent-pay-col{background:#fff;border:1px solid #e2e8f0;border-radius:12px;padding:14px}
@media (max-width:860px){
  .rent-hero{grid-template-columns:1fr;padding:20px}
  .rent-hero h1{font-size:1.45rem}
  .rent-form-grid,.rent-track-form,.rent-pay-grid{grid-template-columns:1fr}
}
@media (max-width:640px){
  .rent-hero{gap:18px;padding:clamp(14px,4.5vw,20px);border-radius:18px}
  .rent-hero h1{font-size:clamp(1.25rem,5vw,1.45rem)}
  .rent-hero-cta{display:grid;grid-template-columns:minmax(0,1fr)}
  .rent-hero-cta .btn{width:100%;box-sizing:border-box}
  .rent-hero-stats{grid-template-columns:1fr;gap:0}
  .rent-hero-stats>div{display:grid;grid-template-columns:minmax(110px,.8fr) minmax(0,1fr);align-items:baseline;gap:8px;padding:8px 0}
  .rent-hero-stats>div+div{border-top:1px solid rgba(148,163,184,.14)}
  .rent-mock-body{padding:12px}
  .rent-mock-top{align-items:flex-start;flex-direction:column}
  .rent-mock-grid{gap:8px}
  .rent-mock-card{padding:8px}
  .rent-feat-grid,.rent-plan-grid{grid-template-columns:minmax(0,1fr);gap:12px}
  .rent-feat-card{padding:13px}
  .rent-plan-card{padding:18px}
  .rent-plan-badge{right:12px}
  .rent-track-form button{width:100%}
  .rent-contract-box{padding:12px}
  .rent-form-grid input:not([type=file]),.rent-form-grid select,.rent-track-form input{font-size:16px}
  .rent-form-grid input[type=file]{max-width:100%;font-size:16px}
}
@media (max-width:380px){
  .rent-hero{padding:14px}
  .rent-hero-stats>div{grid-template-columns:minmax(96px,.75fr) minmax(0,1fr);gap:6px}
  .rent-hero-stats b{font-size:.98rem}
  .rent-mock-top{font-size:.78rem}
  .rent-plan-card{padding:16px}
}
</style>
<script>
(function () {
  var sel = document.getElementById('rentalPlanSelect');
  document.querySelectorAll('[data-pick-plan]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      if (sel) sel.value = btn.getAttribute('data-pick-plan');
      var f = document.getElementById('apply-form');
      if (f) f.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
  });

  var slugInp = document.getElementById('rentalSlugInput');
  var help = document.getElementById('slugStatusHelp');
  var timer = 0;
  if (slugInp && help) {
    slugInp.addEventListener('input', function () {
      var val = slugInp.value.toLowerCase().replace(/[^a-z0-9-]/g, '');
      if (slugInp.value !== val) slugInp.value = val;
      clearTimeout(timer);
      if (val.length < 3) {
        help.innerHTML = 'กรอกอย่างน้อย 3 ตัวอักษร (ภาษาอังกฤษพิมพ์เล็ก/ตัวเลข เช่น shop001)';
        return;
      }
      help.textContent = 'กำลังตรวจสอบชื่อ URL...';
      timer = setTimeout(function () {
        fetch('<?= BASE_URL ?>/rental.php?check_slug=' + encodeURIComponent(val))
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d.ok) {
              help.innerHTML = '<span style="color:#15803d;font-weight:700">✓ ใช้ได้!</span> ลิงก์ร้าน: <code>' + d.preview_url + '</code>';
            } else {
              help.innerHTML = '<span style="color:#dc2626;font-weight:700">✕ ' + (d.message || 'ชื่อนี้ใช้ไม่ได้') + '</span>';
            }
          }).catch(function () {});
      }, 280);
    });
  }
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
