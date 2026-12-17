<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/order_audit_helper.php';
require_once __DIR__ . '/includes/refunds.php';

$no    = trim((string) ($_GET['no'] ?? ''));
$phone = trim((string) ($_GET['phone'] ?? ''));
$order = null;
$error = '';
$audit = null;

if ($no !== '' || $phone !== '') {
    if ($no === '' || $phone === '') {
        $error = 'กรุณากรอกทั้งเลขที่คำสั่งซื้อและเบอร์โทรศัพท์';
    } else {
        $normPhone = preg_replace('/\D+/', '', $phone) ?: '';
        if (strlen($normPhone) === 11 && str_starts_with($normPhone, '66')) {
            $normPhone = '0' . substr($normPhone, 2);
        }
        $order = order_find_by_number(db(), $no, $normPhone !== '' ? $normPhone : null);
        if (!$order) {
            $error = 'ไม่พบคำสั่งซื้อที่ตรงกับข้อมูลนี้ กรุณาตรวจสอบอีกครั้ง';
        } else {
            $_SESSION['last_orders'][(string) $order['order_no']] = true;
            $audit = order_handler_summary(db(), (int) $order['id']);
        }
    }
}

$steps = [
    'new'              => ['สร้างคำสั่งซื้อ', 'รับคำสั่งซื้อเข้าระบบแล้ว'],
    'awaiting_payment' => ['รอชำระเงิน', 'แนบสลิปเพื่อให้ร้านตรวจสอบ'],
    'paid'             => ['ชำระเงินแล้ว', 'ร้านตรวจสอบการชำระเงินเรียบร้อย'],
    'processing'       => ['กำลังดำเนินการ', 'ร้านกำลังให้บริการตามคำสั่งซื้อ'],
    'completed'        => ['สำเร็จ', 'ดำเนินการครบถ้วนแล้ว'],
];

$logs = [];
$payments = [];
if ($order) {
    $lg = db()->prepare('SELECT l.*, a.display_name AS admin_name, r.name AS role_name
                         FROM order_logs l
                         LEFT JOIN admins a ON a.id = l.admin_id
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE l.order_id = ? ORDER BY l.id');
    $lg->execute([(int) $order['id']]);
    $logs = $lg->fetchAll();

    $pm = db()->prepare('SELECT p.*, a.display_name AS admin_name, r.name AS role_name
                         FROM payments p
                         LEFT JOIN admins a ON a.id = p.verified_by
                         LEFT JOIN admin_roles r ON r.id = a.role_id
                         WHERE p.order_id = ? ORDER BY p.id DESC');
    $pm->execute([(int) $order['id']]);
    $payments = $pm->fetchAll();

    $it = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
    $it->execute([(int) $order['id']]);
    $items = $it->fetchAll();

    $fv = db()->prepare('SELECT * FROM order_form_values WHERE order_id = ? ORDER BY id');
    $fv->execute([(int) $order['id']]);
    $formValues = $fv->fetchAll();
}

$pageTitle = 'ติดตามคำสั่งซื้อ - ' . site_name();
$metaDesc = 'ตรวจสอบสถานะคำสั่งซื้อด้วยเลขที่คำสั่งซื้อและเบอร์โทรศัพท์';
$robots = 'noindex,nofollow';
require __DIR__ . '/includes/header.php';
?>
<div class="wrap track-wrap">
  <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a> <span>/</span> <span>ติดตามคำสั่งซื้อ</span></div>

  <div class="panel">
    <h1 style="font-size:1.35rem;color:var(--navy);margin-bottom:4px">ติดตามคำสั่งซื้อ</h1>
    <p class="muted small">กรอกเลขที่คำสั่งซื้อและเบอร์โทรที่ใช้สั่งซื้อ เพื่อตรวจสอบสถานะล่าสุด</p>
    <form method="get" action="<?= BASE_URL ?>/track.php" style="display:grid;grid-template-columns:1fr 1fr auto;gap:12px;margin-top:14px;align-items:end" class="track-form">
      <label class="f-label">เลขที่คำสั่งซื้อ
        <input type="text" name="no" value="<?= e($no) ?>" placeholder="ORD-YYYYMMDD-XXXX" required>
      </label>
      <label class="f-label">เบอร์โทรศัพท์
        <input type="text" name="phone" value="<?= e($phone) ?>" placeholder="08x-xxx-xxxx" inputmode="tel" required>
      </label>
      <button class="btn btn-primary" type="submit" style="height:44px">ค้นหา</button>
    </form>
    <?php if ($error !== ''): ?>
      <div class="note" style="background:#fee2e2;color:#991b1b;margin-top:14px"><?= e($error) ?></div>
    <?php endif; ?>
  </div>

  <?php if ($order): ?>
    <div class="panel" style="margin-top:20px">
      <div style="display:flex;justify-content:space-between;gap:12px;flex-wrap:wrap;align-items:center">
        <div>
          <div class="muted small">คำสั่งซื้อ</div>
          <div class="order-badge"><?= e($order['order_no']) ?></div>
        </div>
        <div style="text-align:right">
          <span class="status-pill st-<?= e($order['status']) ?>"><?= e(status_label((string) $order['status'])) ?></span>
          <div class="muted small" style="margin-top:6px"><?= e(date('d/m/Y H:i', strtotime((string) $order['created_at']))) ?></div>
        </div>
      </div>

      <div class="info-list" style="margin-top:16px">
        <div class="row"><span>สินค้า/บริการ</span><span><?= e($order['product_name']) ?><?= $order['selected_option'] ? ' · ' . e($order['selected_option']) : '' ?></span></div>
        <div class="row"><span>จำนวน</span><span><?= (int) $order['qty'] ?></span></div>
        <?php if (!empty($order['coupon_code'])): ?>
          <div class="row"><span>คูปอง</span><span><span class="coupon-code"><?= e($order['coupon_code']) ?></span> · -<?= money($order['coupon_discount']) ?></span></div>
        <?php endif; ?>
        <div class="row"><span>ยอดชำระ</span><span style="color:var(--purple);font-weight:800"><?= money($order['total']) ?></span></div>
        <div class="row"><span>การชำระเงิน</span><span><?= e(payment_label((string) $order['payment_status'])) ?></span></div>
        <?php if (!empty($audit['summary_lines'])): ?>
          <div class="row">
            <span>ผู้ดูแลคำสั่งซื้อ</span>
            <span style="text-align:right">
              <?php foreach ($audit['summary_lines'] as $sl): ?>
                <div style="font-weight:600;color:var(--navy)"><?= e($sl) ?></div>
              <?php endforeach; ?>
            </span>
          </div>
        <?php endif; ?>
      </div>

      <?= render_order_deliveries_box(db(), $order, false) ?>

      <h2 style="margin-top:20px">ความคืบหน้า</h2>
      <ol class="timeline">
        <?php
        $current = (string) $order['status'];
        $reached = $current === 'cancelled' ? -1 : array_search($current, array_keys($steps), true);
        if ($reached === false) {
            $reached = 0;
        }
        $i = 0;
        foreach ($steps as $key => $step):
            $logForStep = null;
            foreach ($logs as $log) {
                if ((string) $log['to_status'] === $key) {
                    $logForStep = $log;
                    break;
                }
            }
            $isDone = $reached > $i;
            $isCurrent = $reached === $i && $current !== 'cancelled';
            ?>
          <li class="<?= $isDone ? 'is-done' : '' ?> <?= $isCurrent ? 'is-current' : '' ?>">
            <span class="tl-dot"><?= $isDone ? '✓' : $i + 1 ?></span>
            <span class="tl-body">
              <strong><?= e($step[0]) ?></strong>
              <span><?= e($step[1]) ?><?= $logForStep ? ' · ' . e(date('d/m/Y H:i', strtotime((string) $logForStep['created_at']))) : '' ?><?= ($logForStep && !empty($logForStep['admin_id'])) ? ' · โดย ' . e(order_admin_badge((string) ($logForStep['admin_name'] ?? ''), (string) ($logForStep['role_name'] ?? ''))) : '' ?></span>
            </span>
          </li>
        <?php $i++; endforeach; ?>
        <?php if ($current === 'cancelled'): ?>
          <?php
          $cancelLog = null;
          foreach (array_reverse($logs) as $log) {
              if ((string) $log['to_status'] === 'cancelled') {
                  $cancelLog = $log;
                  break;
              }
          }
          $cancelActor = ($cancelLog && !empty($cancelLog['admin_id']))
              ? order_admin_badge((string) ($cancelLog['admin_name'] ?? ''), (string) ($cancelLog['role_name'] ?? ''))
              : null;
          ?>
          <li class="is-current" style="--navy:#991b1b">
            <span class="tl-dot" style="background:#991b1b;color:#fff">×</span>
            <span class="tl-body">
              <strong>ยกเลิกคำสั่งซื้อ<?= $cancelActor ? ' (โดย ' . e($cancelActor) . ')' : '' ?></strong>
              <span><?= $cancelActor ? e($cancelActor) . ' ได้ยกเลิกออเดอร์นี้แล้ว' : 'กรุณาติดต่อร้านหากต้องการสอบถามเพิ่มเติม' ?><?= $cancelLog ? ' · ' . e(date('d/m/Y H:i', strtotime((string) $cancelLog['created_at']))) : '' ?></span>
              <?php if ($cancelLog && trim((string) $cancelLog['note']) !== ''): ?>
                <span style="display:block;color:#991b1b;font-weight:700;margin-top:2px">เหตุผล: <?= e((string) $cancelLog['note']) ?></span>
              <?php endif; ?>
            </span>
          </li>
        <?php endif; ?>
      </ol>

      <div style="margin-top:18px;display:flex;gap:10px;flex-wrap:wrap;align-items:center">
        <a class="btn btn-primary" href="<?= BASE_URL ?>/thanks.php?no=<?= urlencode((string) $order['order_no']) ?>&phone=<?= urlencode((string) $order['customer_phone']) ?>">รายละเอียด / แนบสลิป</a>
        <?php if (refund_order_is_eligible($order)): ?>
          <?php if (customer_user()): ?>
            <a class="btn btn-outline" href="<?= BASE_URL ?>/portal.php?tab=refunds&order_id=<?= (int) $order['id'] ?>">↩ ขอคืนเงินสำหรับออเดอร์นี้</a>
          <?php else: ?>
            <a class="btn btn-outline" href="<?= BASE_URL ?>/login.php?next=<?= urlencode('/portal.php?tab=refunds&order_id=' . (int) $order['id']) ?>">↩ เข้าสู่ระบบเพื่อขอคืนเงิน</a>
          <?php endif; ?>
        <?php endif; ?>
      </div>

      <?php if ($items): ?>
        <h3 style="margin:20px 0 8px;font-size:1rem;color:var(--navy)">รายการสินค้า</h3>
        <div class="table-wrap">
          <table class="table" style="min-width:0">
            <thead><tr><th>รายการ</th><th class="num">ราคา</th><th class="num">จำนวน</th><th class="num">รวม</th></tr></thead>
            <tbody>
              <?php foreach ($items as $it): ?>
                <tr>
                  <td>
                    <?= e($it['product_name']) ?>
                    <?php if (!empty($it['code_value'])): ?>
                      <br><span class="small muted"><?= e($it['code_label'] ?: 'โค้ด') ?>: <code><?= e((string) $it['code_value']) ?></code></span>
                    <?php endif; ?>
                  </td>
                  <td class="num"><?= money($it['price']) ?></td>
                  <td class="num"><?= (int) $it['qty'] ?></td>
                  <td class="num"><?= money($it['line_total']) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
            <tfoot>
              <?php
              $promoOnly = round((float) $order['discount'] - (float) $order['coupon_discount'], 2);
              ?>
              <?php if (!empty($order['coupon_code']) && (float) $order['coupon_discount'] > 0): ?>
                <tr><td colspan="3" class="num">ส่วนลดคูปอง <?= e($order['coupon_code']) ?></td><td class="num">-<?= money($order['coupon_discount']) ?></td></tr>
              <?php endif; ?>
              <?php if ($promoOnly > 0): ?>
                <tr><td colspan="3" class="num">ส่วนลดโปรโมชั่น</td><td class="num">-<?= money($promoOnly) ?></td></tr>
              <?php endif; ?>
              <tr><td colspan="3" class="num"><strong>ยอดชำระทั้งสิ้น</strong></td><td class="num"><strong style="color:var(--purple)"><?= money($order['total']) ?></strong></td></tr>
            </tfoot>
          </table>
        </div>
      <?php endif; ?>

      <?php if ($formValues): ?>
        <h3 style="margin:20px 0 8px;font-size:1rem;color:var(--navy)">ข้อมูลที่ให้บริการ</h3>
        <div class="info-list">
          <?php foreach ($formValues as $fv): ?>
            <div class="row"><span><?= e($fv['field_label']) ?></span><span><?= e((string) $fv['field_value']) ?></span></div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?php if ($payments): ?>
        <h3 style="margin:20px 0 8px;font-size:1rem;color:var(--navy)">สลิปที่ส่ง</h3>
        <div class="info-list">
          <?php foreach ($payments as $pay): ?>
            <?php $payColor = $pay['status'] === 'verified' ? '#15803d' : ($pay['status'] === 'rejected' ? '#991b1b' : '#b45309'); ?>
            <div class="row">
              <span><?= e(date('d/m/Y H:i', strtotime((string) $pay['created_at']))) ?></span>
              <span>
                <?php $payActor = !empty($pay['verified_by']) ? order_admin_badge((string) ($pay['admin_name'] ?? ''), (string) ($pay['role_name'] ?? '')) : ''; ?>
                <strong style="color:<?= $payColor ?>"><?= e(payment_label((string) $pay['status'])) ?></strong><?= $payActor !== '' ? ' (โดย ' . e($payActor) . ')' : '' ?><?= !empty($pay['note']) ? ' · ' . e($pay['note']) : '' ?>
                <?php if (!empty($pay['slip_image'])): ?>
                  <a href="<?= e(media_url((string) $pay['slip_image'])) ?>" target="_blank" rel="noopener" style="margin-left:6px">ดูสลิป ↗</a>
                <?php endif; ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div>
<style>@media (max-width:640px){ .track-form { grid-template-columns:1fr !important; } }</style>
<?php require __DIR__ . '/includes/footer.php'; ?>
