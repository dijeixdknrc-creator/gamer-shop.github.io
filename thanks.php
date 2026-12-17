<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/promptpay_qr.php';

$no = trim((string) ($_GET['no'] ?? ''));
$access = false;
if ($no !== '') {
    $access = isset($_SESSION['last_orders'][$no]) || admin_user() !== null;
    if (!$access && isset($_GET['phone'])) {
        $access = trim((string) $_GET['phone']) !== '';
    }
}
if (!$access) {
    flash('info', 'กรุณาค้นหาคำสั่งซื้อด้วยเลขที่คำสั่งซื้อและเบอร์โทร');
    redirect(BASE_URL . '/track.php');
}

$st = db()->prepare('SELECT * FROM orders WHERE order_no = ?');
$st->execute([$no]);
$order = $st->fetch();
if (!$order) {
    http_response_code(404);
    $pageTitle = 'ไม่พบคำสั่งซื้อ - ' . site_name();
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap"><div class="empty-box" style="margin:40px 0"><h2>ไม่พบคำสั่งซื้อนี้</h2><a class="btn btn-primary" href="' . BASE_URL . '/track.php">ค้นหาคำสั่งซื้อ</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

/* phone ยืนยันตัวตนอีกชั้นเมื่อไม่ได้มาจาก session */
if (!isset($_SESSION['last_orders'][$no]) && admin_user() === null && ($_GET['phone'] ?? '') !== $order['customer_phone']) {
    flash('error', 'เบอร์โทรไม่ตรงกับคำสั่งซื้อ');
    redirect(BASE_URL . '/track.php');
}

$orderId = (int) $order['id'];

/* ---------- ยืนยันการชำระเงิน + แนบสลิป (ทำได้ครั้งเดียวต่อการตรวจสอบ) ---------- */
if (is_post() && ($_POST['action'] ?? '') === 'slip') {
    csrf_verify();
    $backUrl = BASE_URL . '/thanks.php?no=' . urlencode($no);

    $file = $_FILES['slip'] ?? null;
    if (!$file || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        flash('error', 'กรุณาแนบสลิปหลักฐานการชำระเงินก่อนกดยืนยัน');
        redirect($backUrl);
    }
    if ((int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        flash('error', 'แนบสลิปไม่สำเร็จ กรุณาเลือกไฟล์รูปภาพอีกครั้ง');
        redirect($backUrl);
    }

    $pdo = db();
    $path = null;
    try {
        $pdo->beginTransaction();

        /* ล็อกคำสั่งซื้อเพื่อกันการกดยืนยันซ้ำพร้อมกัน */
        $lock = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
        $lock->execute([$orderId]);
        $fresh = $lock->fetch();
        if (!$fresh) {
            throw new RuntimeException('ไม่พบคำสั่งซื้อนี้');
        }
        if ($fresh['status'] === 'cancelled') {
            throw new RuntimeException('คำสั่งซื้อนี้ถูกยกเลิกแล้ว ไม่สามารถยืนยันการชำระเงินได้');
        }

        $lastStmt = $pdo->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC LIMIT 1 FOR UPDATE');
        $lastStmt->execute([$orderId]);
        $lastPayment = $lastStmt->fetch();
        if ($lastPayment && in_array((string) $lastPayment['status'], ['pending', 'verified'], true)) {
            throw new RuntimeException($lastPayment['status'] === 'pending'
                ? 'ส่งหลักฐานการชำระเงินแล้ว กรุณารอทีมงานตรวจสอบ'
                : 'การชำระเงินนี้ได้รับการตรวจสอบแล้ว ไม่ต้องส่งซ้ำ');
        }

        [$path, $upErr] = save_upload($file, 'orders', ['image'], 5);
        if ($upErr !== null || $path === null) {
            throw new RuntimeException('แนบสลิปไม่สำเร็จ: ' . ($upErr ?? 'ไม่ทราบสาเหตุ'));
        }

        $ps = $pdo->prepare("INSERT INTO payments (order_id, amount, slip_image, status, note) VALUES (?, ?, ?, 'pending', ?)");
        $ps->execute([$orderId, (float) $fresh['total'], $path, 'ลูกค้ายืนยันการชำระเงินและแนบสลิป']);
        $from = (string) $fresh['status'];
        $newStatus = $from === 'new' ? 'awaiting_payment' : $from;
        $upd = $pdo->prepare('UPDATE orders SET payment_status = ?, status = ?, updated_at = NOW() WHERE id = ?');
        $upd->execute(['pending', $newStatus, $orderId]);
        order_log($orderId, $from, $newStatus, 'ลูกค้ายืนยันการชำระเงินและแนบสลิป');
        notify_push('new_slip', $orderId, (string) $fresh['order_no'], 'มีหลักฐานการชำระเงินใหม่', ['amount' => (float) $fresh['total']]);
        $pdo->commit();
    } catch (Throwable $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($path !== null) {
            delete_media_file($path);
        }
        flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'บันทึกหลักฐานการชำระเงินไม่สำเร็จ กรุณาลองใหม่');
        redirect($backUrl);
    }
    flash('success', 'ส่งหลักฐานการชำระเงินเรียบร้อยแล้ว กรุณารอทีมงานตรวจสอบ');
    redirect($backUrl);
}

$items = db()->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id');
$items->execute([$orderId]);
$items = $items->fetchAll();

$fvs = db()->prepare('SELECT * FROM order_form_values WHERE order_id = ? ORDER BY id');
$fvs->execute([$orderId]);
$fvs = $fvs->fetchAll();

$pays = db()->prepare('SELECT * FROM payments WHERE order_id = ? ORDER BY id DESC');
$pays->execute([$orderId]);
$pays = $pays->fetchAll();
$lastPay = $pays[0] ?? null;
$canPay  = $order['status'] !== 'cancelled' && (!$lastPay || $lastPay['status'] === 'rejected');

$paySet = payment_settings_row();
$pageTitle = 'คำสั่งซื้อ ' . $order['order_no'] . ' - ' . site_name();
$metaDesc = 'รายละเอียดคำสั่งซื้อและขั้นตอนชำระเงิน';
$robots = 'noindex,nofollow';
$conversion = $_SESSION['order_conversions'][$no] ?? null;
unset($_SESSION['order_conversions'][$no]);
require __DIR__ . '/includes/header.php';
?>
<div class="wrap checkout-wrap">
  <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a> <span>/</span> <span>คำสั่งซื้อสำเร็จ</span></div>

  <div class="panel" style="margin-bottom:20px;border-color:#bbf7d0;background:linear-gradient(135deg,#f0fdf4,#ffffff)">
    <div style="display:flex;gap:16px;align-items:center;flex-wrap:wrap">
      <div style="width:58px;height:58px;border-radius:50%;background:#dcfce7;color:#166534;display:grid;place-items:center;font-size:26px;flex:0 0 58px">✓</div>
      <div style="flex:1;min-width:220px">
        <h1 style="font-size:1.4rem;color:var(--navy);margin-bottom:4px">สร้างคำสั่งซื้อสำเร็จ</h1>
        <div class="muted small">เลขที่คำสั่งซื้อ <span class="order-badge" style="margin-left:6px"><?= e($order['order_no']) ?></span></div>
      </div>
      <a class="btn btn-ghost" href="<?= BASE_URL ?>/track.php?no=<?= urlencode($order['order_no']) ?>&phone=<?= urlencode($order['customer_phone']) ?>">ติดตามสถานะ</a>
    </div>
  </div>

  <div class="checkout-grid">
    <div class="panel">
      <h2>รายละเอียดคำสั่งซื้อ</h2>
      <div class="info-list">
        <div class="row"><span>ผู้สั่งซื้อ</span><span><?= e($order['customer_name']) ?></span></div>
        <div class="row"><span>เบอร์โทร</span><span><?= e($order['customer_phone']) ?></span></div>
        <?php if (!empty($order['customer_email'])): ?>
          <div class="row"><span>อีเมล</span><span><?= e($order['customer_email']) ?></span></div>
        <?php endif; ?>
        <div class="row"><span>วันที่สั่ง</span><span><?= e(date('d/m/Y H:i', strtotime((string) $order['created_at']))) ?></span></div>
        <div class="row"><span>สถานะ</span><span class="status-pill st-<?= e($order['status']) ?>"><?= e(status_label((string) $order['status'])) ?></span></div>
        <div class="row"><span>การชำระเงิน</span><span><?= e(payment_label((string) $order['payment_status'])) ?></span></div>
      </div>

      <div class="table-wrap" style="margin-top:14px">
        <table class="table" style="min-width:0">
          <thead><tr><th>รายการ</th><th class="num">ราคา</th><th class="num">จำนวน</th><th class="num">รวม</th></tr></thead>
          <tbody>
            <?php foreach ($items as $it): ?>
              <tr>
                <td>
                  <?= e($it['product_name']) ?>
                  <?= !empty($it['option_label']) ? '<br><span class="small muted">' . e($it['option_label']) . '</span>' : '' ?>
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
            <?php if (!empty($order['coupon_code'])): ?>
              <tr><td colspan="3" class="num">คูปอง <strong><?= e($order['coupon_code']) ?></strong></td><td class="num" style="color:#dc2626">-<?= money($order['coupon_discount']) ?></td></tr>
            <?php endif; ?>
            <?php $promoOnly = (float) $order['discount'] - (float) $order['coupon_discount']; ?>
            <?php if ($promoOnly > 0): ?>
              <tr><td colspan="3" class="num">ส่วนลดโปรโมชั่น</td><td class="num" style="color:#dc2626">-<?= money($promoOnly) ?></td></tr>
            <?php endif; ?>
            <tr><td colspan="3" class="num"><strong>ยอดชำระทั้งสิ้น</strong></td><td class="num"><strong style="color:var(--purple);font-size:1.1rem"><?= money($order['total']) ?></strong></td></tr>
          </tfoot>
        </table>
      </div>

      <?php if ($fvs): ?>
        <h3 style="margin:18px 0 8px;font-size:1rem;color:var(--navy)">ข้อมูลที่ให้บริการ</h3>
        <div class="info-list">
          <?php foreach ($fvs as $fv): ?>
            <div class="row">
              <span><?= e($fv['field_label']) ?></span>
              <span>
                <?php if (!empty($fv['file_path'])): ?>
                  <a href="<?= e(media_url($fv['file_path'])) ?>" target="_blank" rel="noopener"><?= e($fv['field_value'] ?: 'เปิดไฟล์') ?></a>
                <?php else: ?>
                  <?= e((string) $fv['field_value']) ?>
                <?php endif; ?>
              </span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <?= render_order_deliveries_box(db(), $order, false) ?>

      <div class="note" style="margin-top:16px">เก็บเลขที่คำสั่งซื้อและเบอร์โทรไว้ใช้ติดตามสถานะได้ที่หน้า “ติดตามคำสั่งซื้อ”</div>
    </div>

    <div class="panel">
      <h2>ชำระเงิน</h2>

      <div class="pay-summary">
        <div class="pay-sum-row"><span>ยอดที่ต้องชำระ</span><strong style="color:var(--purple);font-size:1.25rem"><?= money($order['total']) ?></strong></div>
        <div class="pay-sum-row"><span>สถานะการชำระเงิน</span>
          <span class="pay-state pay-state-<?= e((string) $order['payment_status']) ?>"><?= e(payment_label((string) $order['payment_status'])) ?></span>
        </div>
        <?php if ($lastPay): ?>
          <div class="pay-sum-row"><span>หลักฐานล่าสุด</span><span class="small muted"><?= e(date('d/m/Y H:i', strtotime((string) $lastPay['created_at']))) ?></span></div>
        <?php endif; ?>
      </div>

      <?php if ($order['status'] === 'cancelled'): ?>
        <div class="note" style="background:#fee2e2;color:#991b1b;margin-top:10px">คำสั่งซื้อนี้ถูกยกเลิกแล้ว</div>
      <?php elseif ($lastPay && $lastPay['status'] === 'pending'): ?>
        <div class="note" style="background:#fef3c7;color:#92400e;margin-top:10px">
          ส่งหลักฐานการชำระเงินเรียบร้อยแล้ว กรุณารอทีมงานตรวจสอบ
          <div class="small" style="margin-top:4px">ส่งเมื่อ <?= e(date('d/m/Y H:i', strtotime((string) $lastPay['created_at']))) ?></div>
        </div>
        <?php if (!empty($lastPay['slip_image'])): ?>
          <div class="qr-box" style="margin-top:14px"><img src="<?= e(media_url($lastPay['slip_image'])) ?>" alt="สลิปที่แนบ"></div>
        <?php endif; ?>
        <p class="small muted">ทีมงานจะตรวจสอบและอัปเดตสถานะให้เห็นบนหน้านี้</p>
      <?php elseif ($lastPay && $lastPay['status'] === 'verified'): ?>
        <div class="note" style="background:#dcfce7;color:#166534;margin-top:10px">
          ✓ ชำระเงินแล้ว (ตรวจสอบแล้ว)
          <?php if (!empty($lastPay['verified_at'])): ?>
            <div class="small" style="margin-top:4px">ตรวจสอบเมื่อ <?= e(date('d/m/Y H:i', strtotime((string) $lastPay['verified_at']))) ?></div>
          <?php endif; ?>
        </div>
        <?php if (!empty($lastPay['note'])): ?><p class="small muted">หมายเหตุจากร้าน: <?= e($lastPay['note']) ?></p><?php endif; ?>
      <?php else: ?>
        <?php if ($lastPay && $lastPay['status'] === 'rejected'): ?>
          <div class="note" style="background:#fee2e2;color:#991b1b;margin-top:10px">
            การชำระเงินไม่ผ่าน<?= !empty($lastPay['note']) ? ': ' . e($lastPay['note']) : '' ?>
            <div class="small" style="margin-top:4px">กรุณาตรวจสอบและแนบสลิปใหม่</div>
          </div>
        <?php endif; ?>

        <?php
        $ppId = setting('promptpay_id', '');
        $ppEnabled = setting('promptpay_dynamic_enabled', '0') === '1'
            && $ppId !== ''
            && promptpay_is_valid_id($ppId)
            && (float) $order['total'] > 0;
        $ppPayload = $ppEnabled ? promptpay_payload($ppId, (float) $order['total']) : null;
        ?>
        <?php if ($ppPayload): ?>
          <div class="pp-qr-card" id="ppQrCard"
               data-order="<?= e((string) $order['order_no']) ?>"
               data-amount="<?= e(number_format((float) $order['total'], 2)) ?>"
               data-shop="<?= e(site_name()) ?>"
               data-pp="<?= e(promptpay_format_display($ppId)) ?>">
            <div class="pp-qr-head">
              <span class="pp-qr-brand">🇹🇭 Thai QR Payment • PromptPay</span>
              <span class="pp-qr-lock">🔒 ล็อกยอดอัตโนมัติ</span>
            </div>
            <div class="pp-qr-svg" id="ppQrSvgWrap"><?= promptpay_qr_svg($ppPayload, 232) ?></div>
            <div class="pp-qr-amt"><?= money($order['total']) ?></div>
            <div class="pp-qr-sub">สแกนผ่านแอปธนาคารใดก็ได้ ยอดเงินจะขึ้นตรงอัตโนมัติ ไม่ต้องกรอกเอง</div>
            <div class="pp-qr-meta">พร้อมเพย์: <strong><?= e(promptpay_format_display($ppId)) ?></strong></div>
            <div class="pp-qr-actions">
              <button type="button" class="btn btn-primary btn-sm" id="ppDownloadBtn">📥 บันทึกรูป QR (PNG)</button>
              <button type="button" class="btn btn-ghost btn-sm" id="ppCopyIdBtn" data-copy-pp="<?= e(promptpay_clean_id($ppId)) ?>">คัดลอกเลขพร้อมเพย์</button>
            </div>
          </div>
        <?php endif; ?>

        <?php if ($paySet): ?>
          <?php if (!empty($paySet['qr_image']) && !$ppPayload): ?>
            <div class="qr-box">
              <img src="<?= e(media_url($paySet['qr_image'])) ?>" alt="QR ชำระเงิน">
              <div class="small muted">สแกนเพื่อชำระ <?= money($order['total']) ?></div>
            </div>
          <?php elseif (!empty($paySet['qr_image']) && $ppPayload): ?>
            <details class="pp-fallback-qr">
              <summary class="small muted" style="cursor:pointer">ดูรูป QR สำรองของร้าน</summary>
              <div class="qr-box" style="margin-top:8px">
                <img src="<?= e(media_url($paySet['qr_image'])) ?>" alt="QR สำรอง">
                <div class="small muted">สแกนเพื่อชำระ <?= money($order['total']) ?></div>
              </div>
            </details>
          <?php endif; ?>
          <div class="bank-info">
            <?php if (!empty($paySet['bank_name'])): ?><div>ธนาคาร: <strong><?= e($paySet['bank_name']) ?></strong></div><?php endif; ?>
            <?php if (!empty($paySet['account_name'])): ?><div>ชื่อบัญชี: <strong><?= e($paySet['account_name']) ?></strong></div><?php endif; ?>
            <?php if (!empty($paySet['account_no'])): ?><div>เลขบัญชี: <strong><?= e($paySet['account_no']) ?></strong></div><?php endif; ?>
            <?php if (!empty($paySet['note'])): ?><div class="small muted" style="margin-top:6px"><?= e($paySet['note']) ?></div><?php endif; ?>
          </div>
        <?php elseif (!$ppPayload): ?>
          <div class="note" style="margin-top:10px">ร้านจะติดต่อกลับเพื่อแจ้งช่องทางชำระเงินโดยเร็ว</div>
        <?php endif; ?>

        <?php if ($canPay): ?>
          <form method="post" enctype="multipart/form-data" class="slip-form" id="payConfirmForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="slip">
            <label class="f-label">แนบสลิปหลักฐานการโอน <span class="req">*</span>
              <input type="file" name="slip" accept="image/*" required>
              <span class="field-help">ต้องแนบสลิปก่อนกดยืนยัน — รองรับ JPG, PNG, WEBP ไม่เกิน 5 MB</span>
            </label>
            <button class="btn btn-purple btn-block" type="submit" style="margin-top:10px">ยืนยันการชำระเงิน</button>
            <p class="small muted" style="margin:8px 0 0">กดยืนยันได้ครั้งเดียว ระบบจะส่งหลักฐานให้ทีมงานตรวจสอบ</p>
          </form>
        <?php endif; ?>
      <?php endif; ?>

      <div class="pay-steps">
        <div class="pay-step"><b>1</b><span>สแกน QR หรือโอนตามบัญชี <?= money($order['total']) ?></span></div>
        <div class="pay-step"><b>2</b><span>แนบสลิป แล้วกด “ยืนยันการชำระเงิน”</span></div>
        <div class="pay-step"><b>3</b><span>รอทีมงานตรวจสอบและอัปเดตสถานะ</span></div>
      </div>
    </div>
  </div>

  <div style="text-align:center;margin-top:22px">
    <a class="btn btn-ghost" href="<?= BASE_URL ?>/index.php">กลับไปเลือกซื้อสินค้า</a>
  </div>
</div>
<?php if ($conversion): ?>
<?php
$adsLabel = trim(setting('google_ads_conversion_label'));
$convData = [
    'transaction_id' => (string) $order['order_no'],
    'value'          => (float) $order['total'],
    'currency'       => 'THB',
    'item_id'        => (string) ($conversion['item_id'] ?? ''),
    'item_name'      => (string) ($conversion['item_name'] ?? ''),
];
$convJson = json_encode($convData, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);
?>
<script>
(function () {
  var d = <?= $convJson ?>;
  if (typeof gtag === 'function') {
    gtag('event', 'purchase', {
      transaction_id: d.transaction_id,
      value: d.value,
      currency: d.currency,
      items: [{ item_id: d.item_id, item_name: d.item_name, price: d.value, quantity: 1 }]
    });
    <?php if ($adsLabel !== '' && preg_match('#^AW-[0-9]+/[A-Za-z0-9_\-]+$#', $adsLabel)): ?>
    gtag('event', 'conversion', {
      send_to: <?= json_encode($adsLabel) ?>,
      value: d.value,
      currency: d.currency,
      transaction_id: d.transaction_id
    });
    <?php endif; ?>
  } else {
    window.dataLayer = window.dataLayer || [];
    window.dataLayer.push({
      event: 'purchase',
      ecommerce: {
        transaction_id: d.transaction_id,
        value: d.value,
        currency: d.currency,
        items: [{ item_id: d.item_id, item_name: d.item_name, price: d.value, quantity: 1 }]
      }
    });
  }
})();
</script>
<?php endif; ?>
<style>
.pay-summary{margin-top:10px;padding:10px 12px;border:1px solid #e2e8f0;border-radius:12px;background:#f8fafc}
.pay-sum-row{display:flex;justify-content:space-between;align-items:center;gap:10px;padding:6px 0;border-bottom:1px dashed #e2e8f0}
.pay-sum-row:last-child{border-bottom:0}
.pay-state{font-size:.78rem;font-weight:800;padding:4px 10px;border-radius:999px}
.pay-state-unpaid{background:#f1f5f9;color:#334155}
.pay-state-pending{background:#fef3c7;color:#92400e}
.pay-state-verified{background:#dcfce7;color:#166534}
.pay-state-rejected{background:#fee2e2;color:#991b1b}
.pp-qr-card{margin-top:14px;border:1.5px solid #cbd5e1;border-radius:16px;overflow:hidden;background:#fff;text-align:center;box-shadow:0 8px 24px rgba(15,23,42,.06)}
.pp-qr-head{background:linear-gradient(135deg,#003d6a,#0c4a6e);color:#fff;padding:10px 14px;display:flex;justify-content:space-between;align-items:center;gap:8px;flex-wrap:wrap;font-size:.82rem;font-weight:700}
.pp-qr-lock{background:rgba(34,197,94,.22);border:1px solid rgba(134,239,172,.55);color:#dcfce7;padding:2px 9px;border-radius:999px;font-size:.74rem}
.pp-qr-svg{padding:14px 14px 6px;display:flex;justify-content:center}
.pp-qr-svg svg{max-width:232px;width:100%;height:auto;border-radius:10px;border:1px solid #e2e8f0}
.pp-qr-amt{font-size:1.35rem;font-weight:800;color:var(--purple);margin-top:2px}
.pp-qr-sub{font-size:.78rem;color:#475569;padding:2px 14px 0}
.pp-qr-meta{font-size:.82rem;color:#0f172a;margin-top:6px}
.pp-qr-actions{display:flex;justify-content:center;gap:8px;flex-wrap:wrap;padding:12px 14px 14px}
.pp-fallback-qr{margin-top:10px;padding:8px 12px;border:1px dashed #cbd5e1;border-radius:10px;background:#f8fafc}
</style>
<script>
(function () {
  var card = document.getElementById('ppQrCard');
  if (card) {
    var copyBtn = document.getElementById('ppCopyIdBtn');
    if (copyBtn) {
      copyBtn.addEventListener('click', function () {
        var val = copyBtn.getAttribute('data-copy-pp') || '';
        if (!val) return;
        var done = function () {
          var orig = copyBtn.textContent;
          copyBtn.textContent = '✓ คัดลอกแล้ว';
          setTimeout(function () { copyBtn.textContent = orig; }, 1600);
        };
        if (navigator.clipboard && navigator.clipboard.writeText) {
          navigator.clipboard.writeText(val).then(done).catch(function () {});
        } else {
          var ta = document.createElement('textarea');
          ta.value = val;
          document.body.appendChild(ta);
          ta.select();
          try { document.execCommand('copy'); done(); } catch (e) {}
          document.body.removeChild(ta);
        }
      });
    }
    var dlBtn = document.getElementById('ppDownloadBtn');
    if (dlBtn) {
      dlBtn.addEventListener('click', function () {
        var svg = card.querySelector('svg');
        if (!svg) return;
        var xml = new XMLSerializer().serializeToString(svg);
        var blob = new Blob([xml], { type: 'image/svg+xml;charset=utf-8' });
        var url = URL.createObjectURL(blob);
        var img = new Image();
        img.onload = function () {
          var W = 540, H = 680;
          var cv = document.createElement('canvas');
          cv.width = W; cv.height = H;
          var ctx = cv.getContext('2d');
          ctx.fillStyle = '#ffffff';
          ctx.fillRect(0, 0, W, H);
          ctx.fillStyle = '#003d6a';
          ctx.fillRect(0, 0, W, 78);
          ctx.fillStyle = '#ffffff';
          ctx.font = 'bold 24px sans-serif';
          ctx.textAlign = 'center';
          ctx.fillText('Thai QR Payment • PromptPay', W / 2, 48);
          ctx.drawImage(img, 70, 98, 400, 400);
          ctx.fillStyle = '#0f172a';
          ctx.font = 'bold 34px sans-serif';
          ctx.fillText('฿' + (card.getAttribute('data-amount') || ''), W / 2, 545);
          ctx.fillStyle = '#475569';
          ctx.font = '18px sans-serif';
          ctx.fillText('พร้อมเพย์: ' + (card.getAttribute('data-pp') || ''), W / 2, 582);
          ctx.fillText((card.getAttribute('data-shop') || '') + ' • ' + (card.getAttribute('data-order') || ''), W / 2, 616);
          ctx.fillStyle = '#15803d';
          ctx.font = 'bold 16px sans-serif';
          ctx.fillText('ยอดเงินล็อกอัตโนมัติ สแกนผ่านแอปธนาคารได้เลย', W / 2, 650);
          URL.revokeObjectURL(url);
          var a = document.createElement('a');
          a.download = 'PromptPay-' + (card.getAttribute('data-order') || 'QR') + '.png';
          a.href = cv.toDataURL('image/png');
          a.click();
        };
        img.src = url;
      });
    }
  }
  var form = document.getElementById('payConfirmForm');
  if (!form) return;
  form.addEventListener('submit', function (ev) {
    var input = form.querySelector('input[name=slip]');
    if (!input || !input.files || !input.files.length) {
      ev.preventDefault();
      alert('กรุณาแนบสลิปหลักฐานการชำระเงินก่อนกดยืนยัน');
      return;
    }
    var btn = form.querySelector('button[type=submit]');
    if (btn) { btn.disabled = true; btn.textContent = 'กำลังส่งหลักฐาน...'; }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
