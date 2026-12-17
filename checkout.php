<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/form_fields.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/coupons.php';

if (!is_post()) {
    redirect(BASE_URL . '/cart.php');
}
csrf_verify();

/* กันการกดส่งซ้ำ: token ใช้ได้ครั้งเดียวต่อการสร้างคำสั่งซื้อ */
$submitToken = (string) ($_POST['checkout_token'] ?? '');
$sessionToken = (string) ($_SESSION['checkout_token'] ?? '');
if ($submitToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $submitToken)) {
    flash('error', 'แบบฟอร์มนี้ถูกส่งไปแล้วหรือหมดอายุ กรุณาตรวจสอบตะกร้าแล้วลองอีกครั้ง');
    redirect(BASE_URL . '/cart.php');
}
unset($_SESSION['checkout_token']);

[$lines, $notices] = cart_lines();
if (!$lines) {
    flash('error', 'ตะกร้าว่าง หรือสินค้าในตะกร้าไม่พร้อมขายแล้ว');
    redirect(BASE_URL . '/cart.php');
}

$errors = [];

/* จำนวนที่ส่งมา: ใช้จากตะกร้า แต่ต้องอยู่ในช่วงที่ถูกต้อง */
$postedQty = $_POST['qty'] ?? [];
if (is_array($postedQty)) {
    foreach ($postedQty as $k => $q) {
        if (!isset($lines[$k])) {
            continue;
        }
        $q = (int) $q;
        if ($q < 1 || $q > 9999) {
            $errors[] = $lines[$k]['name'] . ': จำนวนต้องอยู่ระหว่าง 1 - 9999';
            continue;
        }
        if ($lines[$k]['stock'] !== null && $q > $lines[$k]['stock']) {
            $errors[] = $lines[$k]['name'] . ': สินค้าเหลือไม่พอ (คงเหลือ ' . $lines[$k]['stock'] . ')';
            continue;
        }
        $lines[$k]['qty'] = $q;
        $lines[$k]['line_total'] = round($lines[$k]['unit_price'] * $q, 2);
        $lines[$k]['base_total'] = round($lines[$k]['base_price'] * $q, 2);
    }
}

/* โค้ดสินค้า: ไม่บังคับ — บันทึกเฉพาะรายการที่ลูกค้ายืนยันโค้ดเอง (เพื่อรับส่วนลด) */
$confirmedCodes = [];
foreach ($lines as $key => $ln) {
    if (empty($ln['code']['enabled'])) {
        continue;
    }
    $cf = code_session_get('cart:' . $key);
    if ($cf) {
        $confirmedCodes[$key] = $cf;
    }
}

/* ข้อมูลผู้สั่งซื้อ (รองรับทั้งแยก ชื่อ + นามสกุล และ customer_name เดิม) */
$firstName = trim((string) ($_POST['customer_first_name'] ?? ''));
$lastName  = trim((string) ($_POST['customer_last_name'] ?? ''));
$name = ($firstName !== '' || $lastName !== '')
    ? trim($firstName . ' ' . $lastName)
    : trim((string) ($_POST['customer_name'] ?? ''));
$phone = trim((string) ($_POST['customer_phone'] ?? ''));
$email = trim((string) ($_POST['customer_email'] ?? ''));
$note  = trim((string) ($_POST['customer_note'] ?? ''));

if (mb_strlen($name) < 2 || mb_strlen($name) > 150) {
    $errors[] = 'กรุณากรอกชื่อผู้สั่งซื้อ 2 - 150 ตัวอักษร';
}
if (!preg_match('/^[0-9+\-\s()]{8,30}$/', $phone)) {
    $errors[] = 'เบอร์โทรศัพท์ไม่ถูกต้อง (ตัวเลข 8 - 30 หลัก)';
}
if ($email !== '' && (mb_strlen($email) > 150 || filter_var($email, FILTER_VALIDATE_EMAIL) === false)) {
    $errors[] = 'อีเมลไม่ถูกต้อง';
}
if (mb_strlen($note) > 500) {
    $errors[] = 'หมายเหตุยาวเกิน 500 ตัวอักษร';
}

/* ฟิลด์เฉพาะสินค้า (แยกตามบรรทัด + เงื่อนไข Conditional Logic) + ไฟล์แนบ */
$itemFormValues = [];
foreach ($lines as $key => $ln) {
    $prefix = 'c' . preg_replace('/[^a-z0-9]/', '_', (string) $key) . '_';
    $fields = product_form_fields((int) $ln['product_id']);
    $itemFormValues[$key] = [];
    $submittedMap = [];
    foreach ($fields as $fTmp) {
        $submittedMap[(string) ($fTmp['name'] ?? '')] = $_POST[$prefix . field_input_name($fTmp)] ?? '';
    }
    $optLabelForCond = (string) ($ln['option_label'] ?? '');
    foreach ($fields as $field) {
        $type = (string) $field['field_type'];
        if (in_array($type, ['static', 'divider', 'heading', 'price_calc'], true)) {
            continue;
        }
        $condState = evaluate_field_condition($field, $submittedMap, $optLabelForCond);
        if (!$condState['visible']) {
            continue;
        }
        $fname = $prefix . field_input_name($field);
        $value = $_POST[$fname] ?? '';
        $file  = in_array($type, ['image', 'file'], true) ? ($_FILES[$fname] ?? null) : null;

        if ($type === 'checkbox' && is_array($value)) {
            $allowed = field_options($field);
            $value = $allowed
                ? array_values(array_intersect(array_map('strval', $value), $allowed))
                : array_map('strval', $value);
        }

        $err = validate_customer_field($field, $value, $file, $condState['required']);
        if ($err !== null) {
            $errors[] = $ln['name'] . ': ' . $err;
            continue;
        }

        if ($type === 'hidden') {
            $str = trim(is_array($value) ? implode(', ', $value) : (string) $value);
            if ($str !== '') {
                $itemFormValues[$key][] = ['label' => (string) $field['label'], 'type' => $type, 'value' => mb_substr($str, 0, 2000), 'file' => null];
            }
            continue;
        }

        if ($type === 'image' || $type === 'file') {
            if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $maxMb  = max(1, (int) ($field['max_size'] ?? 5));
                $kinds  = $type === 'image' ? ['image'] : ['pdf', 'doc'];
                $accept = strtolower((string) ($field['accept'] ?? ''));
                if ($type === 'file' && (str_contains($accept, 'image') || str_contains($accept, '.jpg') || str_contains($accept, '.png'))) {
                    $kinds[] = 'image';
                }
                if (!$errors) {
                    [$path, $upErr] = save_upload($file, 'orders', array_values(array_unique($kinds)), $maxMb);
                    if ($upErr !== null || $path === null) {
                        $errors[] = $ln['name'] . ': แนบไฟล์ ' . $field['label'] . ' ไม่สำเร็จ: ' . ($upErr ?? 'ไม่ทราบสาเหตุ');
                    } else {
                        $itemFormValues[$key][] = ['label' => (string) $field['label'], 'type' => $type, 'value' => (string) ($file['name'] ?? ''), 'file' => $path];
                    }
                }
            }
            continue;
        }

        $str = trim(is_array($value) ? implode(', ', $value) : (string) $value);
        if ($str !== '') {
            $itemFormValues[$key][] = ['label' => (string) $field['label'], 'type' => $type, 'value' => mb_substr($str, 0, 4000), 'file' => null];
        }
    }
}

if ($errors) {
    foreach ($notices as $n) {
        $errors[] = $n;
    }
    flash('error', implode(' • ', array_unique($errors)));
    redirect(BASE_URL . '/cart.php');
}

/* ยอดรวม */
$subtotal = 0.0;
$total = 0.0;
$qtyTotal = 0;
$snapshotItems = [];
foreach ($lines as $key => $ln) {
    $subtotal += $ln['base_total'];
    $total += $ln['line_total'];
    $qtyTotal += $ln['qty'];
    $snapshotItems[] = [
        'key' => (string) $key,
        'product_id' => (int) $ln['product_id'],
        'name' => $ln['name'],
        'option' => $ln['option_label'],
        'unit_price' => $ln['unit_price'],
        'base_price' => $ln['base_price'],
        'qty' => (int) $ln['qty'],
        'line_total' => $ln['line_total'],
    ];
}
$subtotal = round($subtotal, 2);
$total = round($total, 2);
$discount = max(0, round($subtotal - $total, 2));
$single = count($lines) === 1 ? reset($lines) : null;

$coupon = coupon_current();
$couponPreview = null;
if ($coupon) {
    $cv = coupon_validate($coupon, $lines, $total, $phone);
    if (!$cv['ok']) {
        flash('error', 'คูปอง ' . $coupon['code'] . ': ' . $cv['message']);
        redirect(BASE_URL . '/cart.php');
    }
    $couponPreview = $cv;
}
$couponDiscount = $couponPreview['discount'] ?? 0.0;
$orderDiscount = round($discount + $couponDiscount, 2);
$orderTotal = max(0, round($total - $couponDiscount, 2));
$couponRecord = null;

$pdo = db();
$orderNo = '';
try {
    $pdo->beginTransaction();

    /* ล็อกสต็อกทุกสินค้าตามลำดับ id เพื่อกันการขายเกิน */
    $needPerProduct = [];
    foreach ($lines as $ln) {
        $pid = (int) $ln['product_id'];
        $needPerProduct[$pid] = ($needPerProduct[$pid] ?? 0) + (int) $ln['qty'];
    }
    ksort($needPerProduct);
    foreach ($needPerProduct as $pid => $need) {
        $lock = $pdo->prepare('SELECT stock FROM products WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
        $lock->execute([$pid]);
        $fresh = $lock->fetchColumn();
        if ($fresh !== null && $fresh !== false && (int) $fresh < $need) {
            throw new RuntimeException('สินค้าเหลือไม่พอ: ' . ($lines[array_key_first(array_filter($lines, fn ($x) => (int) $x['product_id'] === $pid))]['name'] ?? ('#' . $pid)));
        }
    }

    $up = $pdo->prepare('INSERT INTO profiles (name, phone, email) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE name = VALUES(name), email = COALESCE(VALUES(email), email), id = LAST_INSERT_ID(id)');
    $up->execute([$name, $phone, $email !== '' ? $email : null]);
    $profileId = (int) $pdo->lastInsertId();

    /* ตรวจคูปองซ้ำแบบล็อกแถว กันใช้เกินจำนวนเมื่อมีคนสั่งพร้อมกัน */
    if ($coupon) {
        $locked = coupon_lock_and_validate($pdo, (int) $coupon['id'], $lines, $total, $phone);
        $couponDiscount = (float) $locked['discount'];
        $couponRecord = $locked['coupon'];
        $orderDiscount = round($discount + $couponDiscount, 2);
        $orderTotal = max(0, round($total - $couponDiscount, 2));
    }

    $orderNo = new_order_no();
    $productName = $single !== null ? (string) $single['name'] : ('สินค้า ' . count($lines) . ' รายการ');
    $snapshot = $single !== null
        ? [
            'name' => (string) $single['name'],
            'pricing_type' => (string) $single['pricing_type'],
            'unit_price' => $single['unit_price'],
            'base_price' => $single['base_price'],
            'promo' => (bool) $single['promo'],
            'option' => $single['option_label'],
            'qty' => (int) $single['qty'],
            'at' => date('c'),
        ]
        : ['type' => 'cart', 'items' => $snapshotItems, 'at' => date('c')];

    $ins = $pdo->prepare(
        'INSERT INTO orders (order_no, profile_id, customer_name, customer_phone, customer_email, customer_note,
                             product_id, product_name, product_slug, product_snapshot, selected_option,
                             qty, unit_price, subtotal, discount, total, coupon_id, coupon_code, coupon_discount,
                             status, payment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $orderNo, $profileId, $name, $phone, $email !== '' ? $email : null, $note !== '' ? $note : null,
        $single !== null ? (int) $single['product_id'] : null,
        $productName,
        $single !== null ? (string) $single['slug'] : null,
        json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $single !== null ? $single['option_label'] : null,
        $qtyTotal,
        $single !== null ? $single['unit_price'] : 0,
        $subtotal, $orderDiscount, $orderTotal,
        $couponRecord ? (int) $couponRecord['id'] : null,
        $couponRecord ? (string) $couponRecord['code'] : null,
        $couponRecord ? $couponDiscount : 0,
        'new', 'unpaid',
    ]);
    $orderId = (int) $pdo->lastInsertId();
    $customerAccount = customer_user();
    if ($customerAccount) {
        customer_link_order($pdo, (int) $customerAccount['id'], $orderId, 'checkout');
        customer_activity_log((int) $customerAccount['id'], 'order_create', 'สร้างออเดอร์ ' . $orderNo);
    }

    if ($couponRecord) {
        coupon_record_redemption($pdo, $couponRecord, $orderId, ['id' => $profileId], $name, $phone,
            $total, $couponDiscount, $orderTotal);
    }

    $item = $pdo->prepare('INSERT INTO order_items (order_id, product_id, product_name, option_label, price, qty, line_total, code_label, code_value, code_confirmed_at)
                           VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');
    $fv = $pdo->prepare('INSERT INTO order_form_values (order_id, order_item_id, field_label, field_type, field_value, file_path)
                         VALUES (?, ?, ?, ?, ?, ?)');

    foreach ($lines as $key => $ln) {
        $cf = $confirmedCodes[$key] ?? null;
        $item->execute([
            $orderId, (int) $ln['product_id'], $ln['name'], $ln['option_label'], $ln['unit_price'], (int) $ln['qty'], $ln['line_total'],
            $cf ? ($cf['label'] ?? $ln['code']['label']) : null,
            $cf ? (string) $cf['code'] : null,
            $cf ? date('Y-m-d H:i:s', (int) ($cf['at'] ?? time())) : null,
        ]);
        $itemId = (int) $pdo->lastInsertId();
        foreach (($itemFormValues[$key] ?? []) as $row) {
            $fv->execute([$orderId, $itemId, $row['label'], $row['type'], $row['value'], $row['file']]);
        }
    }

    $dec = $pdo->prepare('UPDATE products SET stock = stock - ?, updated_at = NOW() WHERE id = ? AND stock IS NOT NULL');
    foreach ($needPerProduct as $pid => $need) {
        $dec->execute([$need, $pid]);
    }

    order_log($orderId, null, 'new', 'สร้างคำสั่งซื้อจากตะกร้า ' . count($lines) . ' รายการ'
        . ($couponRecord ? ' · ใช้คูปอง ' . $couponRecord['code'] . ' ลด ' . money($couponDiscount) : ''));

    notify_push('new_order', $orderId, $orderNo, 'มีคำสั่งซื้อใหม่เข้ามา', [
        'customer' => $name,
        'items'    => array_map(static fn (array $ln): string => $ln['name'] . ' x' . (int) $ln['qty'], array_values($lines)),
        'qty'      => $qtyTotal,
        'total'    => $orderTotal,
    ]);

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง');
    redirect(BASE_URL . '/cart.php');
}

cart_clear();
unset($_SESSION['coupon_code']);
$_SESSION['last_orders'][$orderNo] = true;
if (count($_SESSION['last_orders']) > 20) {
    $_SESSION['last_orders'] = array_slice($_SESSION['last_orders'], -20, null, true);
}
$_SESSION['order_conversions'][$orderNo] = [
    'value' => $orderTotal,
    'item_id' => $single !== null ? (string) $single['product_id'] : 'cart',
    'item_name' => $productName,
];
if (count($_SESSION['order_conversions']) > 5) {
    $_SESSION['order_conversions'] = array_slice($_SESSION['order_conversions'], -5, null, true);
}

flash('success', 'สร้างคำสั่งซื้อ ' . $orderNo . ' แล้ว กรุณาชำระเงินและแนบสลิป');
redirect(BASE_URL . '/thanks.php?no=' . urlencode($orderNo));
