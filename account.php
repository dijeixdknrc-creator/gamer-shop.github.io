<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$error = '';
$verifiedPhone = (string) ($_SESSION['cust_phone'] ?? '');

if (($_POST['action'] ?? '') === 'logout') {
    unset($_SESSION['cust_phone']);
    $verifiedPhone = '';
}

if ($verifiedPhone === '' && ($_GET['no'] ?? '') !== '' && ($_GET['phone'] ?? '') !== '') {
    $no = trim((string) $_GET['no']);
    $phone = trim((string) $_GET['phone']);
    $st = $pdo->prepare('SELECT id FROM orders WHERE order_no = ? AND customer_phone = ? LIMIT 1');
    $st->execute([$no, $phone]);
    if ($st->fetch()) {
        $_SESSION['cust_phone'] = $phone;
        $verifiedPhone = $phone;
    } else {
        $error = 'ไม่พบคำสั่งซื้อที่ตรงกับข้อมูลนี้ กรุณาตรวจสอบอีกครั้ง';
    }
}

$orders = [];
$myCoupons = [];
$couponHistory = [];
if ($verifiedPhone !== '') {
    $st = $pdo->prepare('SELECT * FROM orders WHERE customer_phone = ? ORDER BY id DESC LIMIT 50');
    $st->execute([$verifiedPhone]);
    $orders = $st->fetchAll();

    $now = date('Y-m-d H:i:s');
    $usedByPhone = [];
    $hs = $pdo->prepare('SELECT coupon_code, COUNT(*) AS c FROM coupon_redemptions WHERE customer_phone = ? GROUP BY coupon_code');
    $hs->execute([$verifiedPhone]);
    foreach ($hs as $row) {
        $usedByPhone[(string) $row['coupon_code']] = (int) $row['c'];
    }
    $cs = $pdo->prepare("SELECT * FROM coupons WHERE is_active = 1 AND deleted_at IS NULL
                       AND (start_at IS NULL OR start_at <= ?) AND (end_at IS NULL OR end_at >= ?)
                       AND (total_limit IS NULL OR used_count < total_limit)
                       ORDER BY id");
    $cs->execute([$now, $now]);
    $myCoupons = [];
    foreach ($cs as $c) {
        $per = $c['per_customer_limit'] === null ? null : (int) $c['per_customer_limit'];
        if ($per !== null && ($usedByPhone[(string) $c['code']] ?? 0) >= $per) {
            continue;
        }
        $myCoupons[] = $c;
    }

    $hh = $pdo->prepare('SELECT * FROM coupon_redemptions WHERE customer_phone = ? ORDER BY id DESC LIMIT 30');
    $hh->execute([$verifiedPhone]);
    $couponHistory = $hh->fetchAll();
}

$pageTitle = 'บัญชีของฉัน - ' . site_name();
$metaDesc = 'ตรวจสอบคำสั่งซื้อและคูปองของคุณด้วยเบอร์โทรศัพท์ที่ใช้สั่งซื้อ';
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
?>
<div class="wrap track-wrap">
  <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a> <span>/</span> <span>บัญชีของฉัน</span></div>

  <?php if ($verifiedPhone === ''): ?>
    <div class="panel">
      <h1 style="font-size:1.35rem;color:var(--navy);margin-bottom:4px">บัญชีของฉัน</h1>
      <p class="muted small">ยืนยันตัวตนด้วยเลขที่คำสั่งซื้อและเบอร์โทรที่ใช้สั่งซื้อ เพื่อเปิดดูคำสั่งซื้อทั้งหมดและคูปองของคุณ</p>
      <form method="get" action="<?= BASE_URL ?>/account.php" style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;margin-top:14px;align-items:end" class="track-form">
        <label class="f-label">เลขที่คำสั่งซื้อ
          <input type="text" name="no" value="<?= e((string) ($_GET['no'] ?? '')) ?>" placeholder="ORD-YYYYMMDD-XXXX" required>
        </label>
        <label class="f-label">เบอร์โทรศัพท์
          <input type="text" name="phone" value="<?= e((string) ($_GET['phone'] ?? '')) ?>" placeholder="08x-xxx-xxxx" inputmode="tel" required>
        </label>
        <button class="btn btn-primary" type="submit" style="height:44px">เข้าสู่บัญชี</button>
      </form>
      <?php if ($error !== ''): ?>
        <div class="note" style="background:#fee2e2;color:#991b1b;margin-top:14px"><?= e($error) ?></div>
      <?php endif; ?>
      <p class="help" style="margin-top:12px">ไม่มีรหัสผ่าน — ระบบยืนยันจากคำสั่งซื้อจริงของคุณ และจดจำเฉพาะเซสชันนี้เท่านั้น</p>
    </div>
  <?php else: ?>
    <div class="panel">
      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
        <div>
          <div class="muted small">บัญชีของฉัน</div>
          <div class="order-badge"><?= e($verifiedPhone) ?></div>
        </div>
        <form method="post" action="<?= BASE_URL ?>/account.php">
          <input type="hidden" name="action" value="logout">
          <button class="btn btn-sm" type="submit">ออกจากระบบ</button>
        </form>
      </div>
    </div>

    <div class="panel" style="margin-top:20px">
      <h2 style="font-size:1.1rem;color:var(--navy)">คำสั่งซื้อของฉัน (<?= count($orders) ?>)</h2>
      <?php if (!$orders): ?>
        <div class="empty-box" style="margin-top:12px"><p>ยังไม่มีคำสั่งซื้อในเบอร์นี้</p><a class="btn btn-primary" href="<?= BASE_URL ?>/index.php">เลือกสินค้า</a></div>
      <?php else: ?>
        <div class="table-wrap" style="margin-top:12px">
          <table class="table" style="min-width:640px">
            <thead><tr><th>เลขที่</th><th>สินค้า</th><th>วันที่</th><th class="num">ยอด</th><th>สถานะ</th><th></th></tr></thead>
            <tbody>
              <?php foreach ($orders as $o): ?>
                <tr>
                  <td><code><?= e($o['order_no']) ?></code></td>
                  <td><?= e($o['product_name']) ?><?= $o['selected_option'] ? ' · ' . e($o['selected_option']) : '' ?></td>
                  <td><?= e(date('d/m/Y H:i', strtotime((string) $o['created_at']))) ?></td>
                  <td class="num"><?= money($o['total']) ?></td>
                  <td><span class="status-pill st-<?= e($o['status']) ?>"><?= e(status_label((string) $o['status'])) ?></span></td>
                  <td><a class="btn btn-sm" href="<?= BASE_URL ?>/track.php?no=<?= urlencode((string) $o['order_no']) ?>&phone=<?= urlencode($verifiedPhone) ?>">ติดตาม</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <div class="panel" style="margin-top:20px">
      <h2 style="font-size:1.1rem;color:var(--navy)">คูปองที่ใช้ได้ (<?= count($myCoupons) ?>)</h2>
      <?php if (!$myCoupons): ?>
        <p class="muted small" style="margin-top:8px">ยังไม่มีคูปองที่ใช้งานได้ในขณะนี้</p>
      <?php else: ?>
        <div class="cat-grid" style="margin-top:12px">
          <?php foreach ($myCoupons as $c): ?>
            <div class="cat-card" style="cursor:default">
              <div class="cat-body">
                <h3><span class="coupon-code"><?= e($c['code']) ?></span></h3>
                <p><?= e($c['name']) ?><?= trim((string) $c['description']) !== '' ? ' — ' . e(short_text((string) $c['description'], 80)) : '' ?></p>
                <div class="cat-children">
                  <span class="chip"><?= $c['discount_type'] === 'percent' ? 'ลด ' . rtrim(rtrim(number_format((float) $c['discount_value'], 2), '0'), '.') . '%' : 'ลด ' . money($c['discount_value']) ?></span>
                  <?php if ((float) $c['min_subtotal'] > 0): ?><span class="chip">ขั้นต่ำ <?= money($c['min_subtotal']) ?></span><?php endif; ?>
                  <?php if (!empty($c['end_at'])): ?><span class="chip">ถึง <?= e(date('d/m/Y', strtotime((string) $c['end_at']))) ?></span><?php endif; ?>
                </div>
                <button class="btn btn-outline btn-sm" type="button" data-copy="<?= e($c['code']) ?>" style="margin-top:10px">คัดลอกโค้ด</button>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($couponHistory): ?>
        <h3 style="margin:20px 0 8px;font-size:1rem;color:var(--navy)">ประวัติการใช้คูปอง</h3>
        <div class="info-list">
          <?php foreach ($couponHistory as $h): ?>
            <div class="row">
              <span><?= e(date('d/m/Y H:i', strtotime((string) $h['created_at']))) ?> · <code><?= e($h['coupon_code']) ?></code></span>
              <span>-<?= money($h['discount_amount']) ?> · <?= e($h['status'] === 'completed' ? 'ใช้สำเร็จ' : ($h['status'] === 'cancelled' ? 'ยกเลิกแล้ว' : 'คืนเงิน')) ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<style>@media (max-width:640px){ .track-form { grid-template-columns:1fr !important; } }</style>
<script>
document.querySelectorAll('[data-copy]').forEach(function (el) {
  el.addEventListener('click', function () {
    var text = el.getAttribute('data-copy') || '';
    var done = function () {
      var old = el.textContent;
      el.textContent = 'คัดลอกแล้ว';
      if (window.FX) { FX.toast('คัดลอกโค้ดแล้ว'); }
      setTimeout(function () { el.textContent = old; }, 1200);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(text).then(done, done);
    } else {
      done();
    }
  });
});
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
