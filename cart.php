<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/form_fields.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/coupons.php';

if (is_post() && ($_POST['do'] ?? '') === 'apply_coupon') {
    csrf_verify();
    $code = coupon_normalize_code((string) ($_POST['coupon_code'] ?? ''));
    [$tmpLines] = cart_lines();
    $tmpTotal = 0.0;
    foreach ($tmpLines as $ln) {
        $tmpTotal += (float) $ln['line_total'];
    }
    $tmpTotal = round($tmpTotal, 2);
    $c = coupon_find_by_code($code);
    if ($code === '' || !$c) {
        flash('error', 'ไม่พบรหัสคูปองนี้');
    } else {
        $v = coupon_validate($c, $tmpLines, $tmpTotal);
        if (!$v['ok']) {
            flash('error', $v['message']);
        } else {
            $_SESSION['coupon_code'] = $code;
            flash('success', 'ใช้คูปอง ' . $code . ' แล้ว — ลด ' . money($v['discount']));
        }
    }
    redirect(BASE_URL . '/cart.php');
}

if (is_post() && ($_POST['do'] ?? '') === 'remove_coupon') {
    csrf_verify();
    unset($_SESSION['coupon_code']);
    flash('success', 'นำคูปองออกแล้ว');
    redirect(BASE_URL . '/cart.php');
}

if (is_post()) {
    csrf_verify();
    if (isset($_POST['remove_key'])) {
        cart_remove((string) $_POST['remove_key']);
        flash('success', 'ลบรายการออกจากตะกร้าแล้ว');
        redirect(BASE_URL . '/cart.php');
    }
    if (($_POST['do'] ?? '') === 'clear') {
        cart_clear();
        flash('success', 'ล้างตะกร้าแล้ว');
        redirect(BASE_URL . '/cart.php');
    }
    if (($_POST['do'] ?? '') === 'update') {
        $qtys = $_POST['qty'] ?? [];
        if (is_array($qtys)) {
            foreach ($qtys as $k => $q) {
                [$ok, $err] = cart_set_qty((string) $k, (int) $q);
                if (!$ok && $err) {
                    flash('error', $err);
                }
            }
        }
        flash('success', 'อัปเดตจำนวนแล้ว');
        redirect(BASE_URL . '/cart.php');
    }
}

[$lines, $notices] = cart_lines();
$subtotal = 0.0;
$total = 0.0;
foreach ($lines as $ln) {
    $subtotal += $ln['base_total'];
    $total += $ln['line_total'];
}
$discount = max(0, round($subtotal - $total, 2));
$activeCoupon = coupon_current();
$couponDiscount = 0.0;
$couponError = '';
$couponInfo = null;
if ($activeCoupon) {
    $cv = coupon_validate($activeCoupon, $lines, round($total, 2));
    if ($cv['ok']) {
        $couponInfo = $cv;
        $couponDiscount = (float) $cv['discount'];
    } else {
        $couponError = $cv['message'];
    }
}
$payable = max(0, round($total - $couponDiscount, 2));
$needsUpload = false;

$pageTitle = 'ตะกร้าสินค้า - ' . site_name();
$metaTitle = $pageTitle;
$robots = 'noindex,follow';
require __DIR__ . '/includes/header.php';
?>
<div class="wrap">
  <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a><span>/</span><strong>ตะกร้าสินค้า</strong></div>
  <h1 style="margin:8px 0 18px">ตะกร้าสินค้า</h1>

  <?php foreach ($notices as $n): ?>
    <div class="flash flash-info" style="margin-bottom:10px"><?= e($n) ?></div>
  <?php endforeach; ?>

  <?php if (!$lines): ?>
    <div class="empty-box" style="margin:30px 0">
      <h2>ตะกร้ายังว่าง</h2>
      <p class="muted">เลือกสินค้าหรือบริการที่ต้องการแล้วกด “เพิ่มลงตะกร้า”</p>
      <a class="btn btn-primary" href="<?= BASE_URL ?>/index.php">เลือกสินค้า</a>
    </div>
  <?php else: ?>
  <form method="post" action="<?= BASE_URL ?>/checkout.php" enctype="multipart/form-data" id="cartForm">
    <?= csrf_field() ?>
    <input type="hidden" name="scope" value="cart">
    <?php
    if (empty($_SESSION['checkout_token'])) {
        $_SESSION['checkout_token'] = bin2hex(random_bytes(16));
    }
    ?>
    <input type="hidden" name="checkout_token" value="<?= e((string) $_SESSION['checkout_token']) ?>">
    <div class="cart-layout">
      <div class="cart-main">
        <?php foreach ($lines as $key => $ln):
            $fields = product_form_fields((int) $ln['product_id']);
            $pfx = 'c' . preg_replace('/[^a-z0-9]/', '_', (string) $key) . '_';
            foreach ($fields as $f) {
                if (in_array((string) $f['field_type'], ['image', 'file'], true)) { $needsUpload = true; }
            }
        ?>
        <div class="cart-item" data-line="<?= e((string) $key) ?>">
          <div class="cart-thumb">
            <img src="<?= e($ln['image'] !== '' ? media_url($ln['image']) : BASE_URL . '/assets/placeholder.svg') ?>" alt="<?= e($ln['name']) ?>">
          </div>
          <div class="cart-body">
            <div class="cart-head">
              <a class="cart-name" href="<?= BASE_URL ?>/product.php?slug=<?= e(urlencode($ln['slug'])) ?>"><?= e($ln['name']) ?></a>
              <?php if ($ln['option_label'] !== null): ?><span class="tag tag-purple"><?= e($ln['option_label']) ?></span><?php endif; ?>
            </div>
            <div class="cart-meta">
              <span>ราคาต่อชิ้น <strong class="unit" data-price="<?= e((string) $ln['unit_price']) ?>"><?= money($ln['unit_price']) ?></strong></span>
              <?php if ($ln['promo']): ?><span class="price-old"><?= money($ln['base_price']) ?></span><?php endif; ?>
            </div>
            <div class="qty-row">
              <input type="number" name="qty[<?= e((string) $key) ?>]" class="cart-qty" value="<?= (int) $ln['qty'] ?>" min="1" max="<?= $ln['stock'] !== null ? max(1, (int) $ln['stock']) : 9999 ?>" step="1">
              <span class="muted small">ราคารวม <strong class="line-total" data-line-total><?= money($ln['line_total']) ?></strong></span>
              <button class="btn btn-sm btn-outline" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="remove_key" value="<?= e((string) $key) ?>" formnovalidate>ลบรายการ</button>
            </div>
            <?php if (!empty($ln['code']['enabled'])):
                $scopeKey = 'cart:' . $key;
                $confirmedCode = code_session_get($scopeKey);
            ?>
            <div class="code-block<?= $confirmedCode ? ' is-confirmed' : '' ?>" data-code-block>
              <div class="code-head">
                <strong><?= e($ln['code']['label']) ?></strong>
                <?php if ($confirmedCode): ?><span class="code-tag">ยืนยันแล้ว</span><?php else: ?><span class="small muted">(ไม่บังคับ)</span><?php endif; ?>
              </div>
              <?php if ($confirmedCode): ?>
                <div class="code-value"><code><?= e((string) $confirmedCode['code']) ?></code></div>
                <p class="code-ok">คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว</p>
                <p class="small muted" style="margin:4px 0 0">โค้ดถูกล็อกไว้กับรายการนี้ ระบบจะบันทึกพร้อมคำสั่งซื้อ</p>
              <?php else: ?>
                <?php if ($ln['code']['help'] !== ''): ?><p class="small muted" style="margin:0 0 8px"><?= e($ln['code']['help']) ?></p><?php endif; ?>
                <div class="code-form">
                  <input type="text" name="code[<?= e((string) $key) ?>]" maxlength="255" autocomplete="off" placeholder="<?= e($ln['code']['placeholder'] !== '' ? $ln['code']['placeholder'] : 'กรอก' . $ln['code']['label']) ?>">
                  <button class="btn btn-primary btn-sm" type="submit" formaction="<?= BASE_URL ?>/code_confirm.php" name="code_key" value="<?= e((string) $key) ?>" formnovalidate>ยืนยันโค้ด</button>
                </div>
                <p class="small muted" style="margin:6px 0 0">ไม่บังคับ: มีโค้ดกรอกเพื่อรับส่วนลด — ไม่มีโค้ดก็สั่งซื้อได้เลย</p>
              <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($fields): ?>
              <details class="cart-fields" <?= $ln['qty'] === 1 && count($lines) === 1 ? 'open' : '' ?>>
                <summary>ข้อมูลสำหรับให้บริการ</summary>
                <?= render_product_dynamic_fields($fields, [], false, $pfx) ?>
              </details>
            <?php endif; ?>
          </div>
        </div>
        <?php endforeach; ?>

        <div class="cart-tools">
          <button class="btn btn-outline" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="do" value="update" formnovalidate>อัปเดตจำนวน</button>
          <button class="btn btn-outline" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="do" value="clear" formnovalidate onclick="return confirm('ล้างสินค้าทั้งหมดในตะกร้า?')">ล้างตะกร้า</button>
          <a class="btn btn-outline" href="<?= BASE_URL ?>/index.php">เลือกสินค้าเพิ่ม</a>
        </div>

        <?php
          $loggedCartCust = customer_user();
          $cfFirst = ''; $cfLast = ''; $cfEmail = ''; $cfPhone = '';
          if ($loggedCartCust) {
              require_once __DIR__ . '/includes/member_otp.php';
              $csp = member_split_name($loggedCartCust);
              $cfFirst = $csp['first_name'];
              $cfLast  = $csp['last_name'];
              $cfEmail = (string) ($loggedCartCust['email'] ?? '');
              $cfPhone = (string) ($loggedCartCust['phone'] ?? '');
          }
        ?>
        <div class="sec-card" style="margin-top:18px">
          <h2 style="margin-top:0">ข้อมูลผู้สั่งซื้อ<?= $loggedCartCust ? ' <span class="small muted" style="font-size:.82rem;font-weight:600">(ดึงจากโปรไฟล์สมาชิกอัตโนมัติ)</span>' : '' ?></h2>
          <div class="field-grid">
            <label class="f-label">ชื่อ <span class="req">*</span>
              <input type="text" name="customer_first_name" required maxlength="75" value="<?= e($cfFirst) ?>" placeholder="กรอกชื่อจริง หรือชื่อเล่น">
            </label>
            <label class="f-label">นามสกุล <span class="req">*</span>
              <input type="text" name="customer_last_name" required maxlength="75" value="<?= e($cfLast) ?>" placeholder="กรอกนามสกุล">
            </label>
            <label class="f-label">อีเมล
              <input type="email" name="customer_email" maxlength="150" value="<?= e($cfEmail) ?>" placeholder="you@email.com (ใช้รับข้อมูลสินค้า/ใบเสร็จ)">
            </label>
            <label class="f-label">เบอร์โทรศัพท์ <span class="req">*</span>
              <input type="text" name="customer_phone" required maxlength="30" inputmode="tel" value="<?= e($cfPhone) ?>" placeholder="08x-xxx-xxxx (ใช้ติดตามคำสั่งซื้อ)">
            </label>
            <label class="f-label span-2">หมายเหตุถึงร้าน (ถ้ามี)
              <textarea name="customer_note" rows="2" maxlength="500" placeholder="เช่น เวลาที่สะดวกให้ดำเนินการ"></textarea>
            </label>
          </div>
        </div>
      </div>

      <aside class="cart-side">
        <div class="sec-card coupon-card" id="couponBox">
          <h2 style="margin-top:0">คูปองส่วนลด</h2>
          <?php if ($activeCoupon && $couponInfo): ?>
            <div class="coupon-applied">
              <div>
                <strong class="coupon-code"><?= e($activeCoupon['code']) ?></strong>
                <div class="small muted"><?= e($activeCoupon['name']) ?></div>
              </div>
              <button class="btn btn-sm" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="do" value="remove_coupon" formnovalidate>นำออก</button>
            </div>
            <div class="coupon-save">ประหยัด <?= money($couponDiscount) ?></div>
          <?php elseif ($activeCoupon && $couponError !== ''): ?>
            <div class="flash flash-error" style="margin-bottom:10px"><?= e($couponError) ?></div>
            <button class="btn btn-sm" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="do" value="remove_coupon" formnovalidate>นำคูปองออก</button>
          <?php else: ?>
            <div class="coupon-form">
              <input type="text" name="coupon_code" maxlength="50" placeholder="กรอกรหัสคูปอง" class="coupon-input" autocomplete="off">
              <button class="btn btn-primary btn-sm" type="submit" formaction="<?= BASE_URL ?>/cart.php" name="do" value="apply_coupon" formnovalidate>ใช้คูปอง</button>
            </div>
            <p class="small muted" style="margin:8px 0 0">กรอกโค้ดแล้วกดใช้คูปอง ระบบจะตรวจเงื่อนไขให้อัตโนมัติ</p>
          <?php endif; ?>
        </div>

        <div class="sec-card">
          <h2 style="margin-top:0">สรุปยอด</h2>
          <div class="tot-row"><span>ราคารวม</span><span id="sumSubtotal"><?= money($subtotal) ?></span></div>
          <?php if ($discount > 0): ?>
            <div class="tot-row"><span>ส่วนลดโปรโมชั่น</span><span style="color:#dc2626">-<?= money($discount) ?></span></div>
          <?php endif; ?>
          <div class="tot-row" id="couponRow" <?= $couponDiscount > 0 ? '' : 'hidden' ?>><span>คูปอง<?= $activeCoupon ? ' (' . e($activeCoupon['code']) . ')' : '' ?></span><span style="color:#dc2626" id="couponAmount"><?= $couponDiscount > 0 ? '-' . money($couponDiscount) : '' ?></span></div>
          <div class="tot-row is-grand"><span>ยอดชำระ</span><span id="sumTotal"><?= money($payable) ?></span></div>
          <button class="btn btn-purple btn-lg" type="submit" style="width:100%;margin-top:12px">สั่งซื้อ & ชำระเงิน</button>
          <p class="small muted" style="margin:10px 0 0">ระบบตรวจราคา จำนวน และคูปองจากฐานข้อมูลอีกครั้งก่อนสร้างคำสั่งซื้อ</p>
        </div>
      </aside>
    </div>
  </form>
  <?php endif; ?>
</div>


<script>
(function () {
  var form = document.getElementById('cartForm');
  if (!form) return;
  var subEl = document.getElementById('sumSubtotal');
  var sumEl = document.getElementById('sumTotal');
  var couponAmount = <?= json_encode(round($couponDiscount, 2)) ?>;
  function fmt(n) {
    n = Math.round((n + Number.EPSILON) * 100) / 100;
    var dec = Math.abs(n - Math.round(n)) < 0.005 ? 0 : 2;
    return '฿' + n.toLocaleString('th-TH', { minimumFractionDigits: dec, maximumFractionDigits: dec });
  }
  function recalc() {
    var subtotal = 0, total = 0;
    form.querySelectorAll('.cart-item').forEach(function (row) {
      var q = row.querySelector('.cart-qty');
      var price = parseFloat((row.querySelector('.unit') || {}).dataset ? row.querySelector('.unit').dataset.price : '0') || 0;
      var qty = Math.max(1, parseInt((q && q.value) || '1', 10) || 1);
      var line = Math.round((price * qty + Number.EPSILON) * 100) / 100;
      var out = row.querySelector('[data-line-total]');
      if (out) out.textContent = fmt(line);
      total += line;
    });
    if (sumEl) sumEl.textContent = fmt(Math.max(0, total - couponAmount));
    if (subEl) subEl.textContent = fmt(total);
  }
  form.addEventListener('input', function (ev) {
    if (ev.target.classList.contains('cart-qty')) recalc();
  });
  var couponInput = form.querySelector('.coupon-input');
  var couponBtn = form.querySelector('button[name=do][value=apply_coupon]');
  if (couponInput && couponBtn) {
    couponInput.addEventListener('keydown', function (ev) {
      if (ev.key === 'Enter') {
        ev.preventDefault();
        couponBtn.click();
      }
    });
  }
  recalc();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
