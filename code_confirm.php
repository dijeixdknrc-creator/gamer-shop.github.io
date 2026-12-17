<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/coupons.php';

if (!is_post()) {
    redirect(BASE_URL . '/index.php');
}
csrf_verify();

$scope = (string) ($_POST['scope'] ?? '') === 'direct' ? 'direct' : 'cart';
$label = '';
$slug = '';
$back = BASE_URL . '/cart.php';
$product = null;

if ($scope === 'direct') {
    $productId = (int) ($_POST['product_id'] ?? 0);
    $st = db()->prepare("SELECT * FROM products WHERE id = ? AND status = 'published' AND deleted_at IS NULL");
    $st->execute([$productId]);
    $product = $st->fetch() ?: null;
    if (!$product) {
        flash('error', 'ไม่พบสินค้านี้ หรือสินค้าถูกปิดการขายแล้ว');
        redirect(BASE_URL . '/index.php');
    }
    $slug = (string) $product['slug'];
    $back = BASE_URL . '/product.php?slug=' . urlencode($slug) . '#orderForm';
    $scopeKey = 'direct:' . $productId;
} else {
    $key = (string) ($_POST['code_key'] ?? '');
    $parsed = cart_parse_key($key);
    if (!$parsed) {
        flash('error', 'ไม่พบรายการที่ต้องการยืนยันโค้ด');
        redirect(BASE_URL . '/cart.php');
    }
    [$line, $err] = cart_build_line((int) $parsed['product_id'], (string) $parsed['option_type'], (int) $parsed['option_id']);
    if ($err !== null || $line === null) {
        flash('error', $err ?? 'ไม่พบสินค้าในตะกร้า');
        redirect(BASE_URL . '/cart.php');
    }
    $product = $line;
    $scopeKey = 'cart:' . $key;
}

if ($scope === 'direct' && (string) ($_POST['code_clear'] ?? '') === '1') {
    code_session_forget($scopeKey);
    direct_coupon_forget((int) $productId);
    flash('success', 'ยกเลิกโค้ดแล้ว');
    redirect($back);
}

$cfg = (string) $scope === 'direct'
    ? product_code_config($product)
    : (array) ($product['code'] ?? product_code_config($product));
if (empty($cfg['enabled'])) {
    flash('error', 'สินค้านี้ไม่มีการกรอกโค้ด');
    redirect($back);
}

if ($scope === 'direct') {
    $posted = trim((string) ($_POST['order_code'] ?? ''));
} else {
    $codeArr = $_POST['code'] ?? [];
    $posted = trim((string) (is_array($codeArr) ? ($codeArr[$key] ?? '') : ''));
}

$existing = code_session_get($scopeKey);
if ($existing) {
    if ($posted === '' || hash_equals((string) $existing['code'], $posted)) {
        flash('success', 'คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว');
    } else {
        flash('error', 'โค้ดนี้ถูกล็อกหลังยืนยันแล้ว ไม่สามารถแก้ไขได้ — หากต้องการเปลี่ยน ให้ลบรายการแล้วเพิ่มใหม่');
    }
    redirect($back);
}

$verr = code_validate_value($posted);
if ($verr !== null) {
    flash('error', $verr);
    redirect($back);
}

/* ถ้าโค้ดที่กรอกตรงกับคูปองของร้าน ให้ใช้ส่วนลดทันที */
$coupon = $scope === 'direct' ? coupon_find_by_code($posted) : null;
if ($coupon) {
    $qty = (int) ($_POST['qty'] ?? 1);
    if ($qty < 1 || $qty > 9999) {
        $qty = 1;
    }
    $unit = 0.0;
    $selType = '';
    $selId = 0;
    $opts = product_options((int) $product['id']);
    if ($product['pricing_type'] === 'packages') {
        $pkgId = (int) ($_POST['package_id'] ?? 0);
        $selType = 'package';
        $selId = $pkgId;
        foreach ($opts['packages'] as $pkg) {
            if ((int) $pkg['id'] === $pkgId) {
                $unit = (float) $pkg['price'];
                break;
            }
        }
    } elseif ($product['pricing_type'] === 'variant') {
        $vrId = (int) ($_POST['variant_id'] ?? 0);
        $selType = 'variant';
        $selId = $vrId;
        foreach ($opts['variants'] as $vr) {
            if ((int) $vr['id'] === $vrId) {
                $unit = (float) $vr['price'];
                break;
            }
        }
    } else {
        [$unit] = product_effective_price($product);
    }
    if ($unit <= 0) {
        flash('error', 'กรุณาเลือกแพ็กเกจ/ตัวเลือกสินค้าก่อนใช้โค้ดส่วนลด');
        redirect($back);
    }
    $lineTotal = round($unit * $qty, 2);
    $cv = coupon_validate($coupon, [[
        'product_id'  => (int) $product['id'],
        'category_id' => (int) ($product['category_id'] ?? 0),
        'line_total'  => $lineTotal,
    ]], $lineTotal);
    if (!$cv['ok']) {
        flash('error', 'คูปอง ' . $coupon['code'] . ': ' . $cv['message']);
        redirect($back);
    }
    code_session_put($scopeKey, $posted, (string) $cfg['label']);
    direct_coupon_store((int) $product['id'], (string) $coupon['code'],
        ['type' => $selType, 'id' => $selId, 'qty' => $qty]);
    flash('success', 'คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว — ใช้คูปอง ' . $coupon['code']
        . ' ลด ' . money($cv['discount']) . ' (เหลือชำระ ' . money(max(0, $lineTotal - $cv['discount'])) . ')');
    redirect($back);
}

code_session_put($scopeKey, $posted, (string) $cfg['label']);
flash('success', 'คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว');
redirect($back);
