<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/form_fields.php';
require_once __DIR__ . '/includes/coupons.php';

if (!is_post()) {
    redirect(BASE_URL . '/index.php');
}

csrf_verify();

$productId = (int) ($_POST['product_id'] ?? 0);
$back      = BASE_URL . '/product.php?slug=';

$st = db()->prepare("SELECT p.*, c.name AS category_name, c.slug AS category_slug
                     FROM products p LEFT JOIN categories c ON c.id = p.category_id
                     WHERE p.id = ? AND p.status = 'published' AND p.deleted_at IS NULL");
$st->execute([$productId]);
$product = $st->fetch();

if (!$product) {
    flash('error', 'ไม่พบสินค้านี้ หรือสินค้าถูกปิดการขายแล้ว');
    redirect(BASE_URL . '/index.php');
}

$back = BASE_URL . '/product.php?slug=' . urlencode((string) $product['slug']);

/* กันการส่งซ้ำ: token ใช้ได้ครั้งเดียวต่อการสร้างคำสั่งซื้อ */
$submitToken = (string) ($_POST['checkout_token'] ?? '');
$sessionToken = (string) ($_SESSION['checkout_token'] ?? '');
if ($submitToken === '' || $sessionToken === '' || !hash_equals($sessionToken, $submitToken)) {
    flash('error', 'แบบฟอร์มนี้ถูกส่งไปแล้วหรือหมดอายุ กรุณากรอกข้อมูลและลองอีกครั้ง');
    redirect($back);
}
unset($_SESSION['checkout_token']);

/* ---------- 1) คำนวณราคาฝั่งเซิร์ฟเวอร์เท่านั้น (ไม่เชื่อค่าจากเบราว์เซอร์) ---------- */
[$effPrice, $isPromo, $basePrice] = product_effective_price($product);
$pricingType = (string) $product['pricing_type'];
$options     = product_options((int) $product['id']);

$unitPrice    = $effPrice;
$optionLabel  = null;
$optionBase   = $basePrice; // ราคาก่อนโปรฯ ใช้คำนวณส่วนลด
$optionPromo  = $isPromo;
$errors       = [];

$qty = (int) ($_POST['qty'] ?? 1);
if ($qty < 1 || $qty > 9999) {
    $errors[] = 'จำนวนต้องอยู่ระหว่าง 1 - 9999';
    $qty = 1;
}

if ($pricingType === 'packages') {
    if (!$options['packages']) {
        $errors[] = 'สินค้านี้ยังไม่มีแพ็กเกจราคาที่เปิดใช้งาน';
    } else {
        $pkgId = (int) ($_POST['package_id'] ?? 0);
        $found = null;
        foreach ($options['packages'] as $pkg) {
            if ((int) $pkg['id'] === $pkgId) {
                $found = $pkg;
                break;
            }
        }
        if (!$found) {
            $errors[] = 'กรุณาเลือกแพ็กเกจที่ถูกต้อง';
        } else {
            $unitPrice   = (float) $found['price'];
            $optionLabel = (string) $found['label'];
            $optionBase  = (float) $found['price'];
            $optionPromo = false;
        }
    }
} elseif ($pricingType === 'variant') {
    if (!$options['variants']) {
        $errors[] = 'สินค้านี้ยังไม่มีตัวเลือกที่เปิดใช้งาน';
    } else {
        $vrId  = (int) ($_POST['variant_id'] ?? 0);
        $found = null;
        foreach ($options['variants'] as $vr) {
            if ((int) $vr['id'] === $vrId) {
                $found = $vr;
                break;
            }
        }
        if (!$found) {
            $errors[] = 'กรุณาเลือกตัวเลือกที่ถูกต้อง';
        } else {
            $unitPrice   = (float) $found['price'];
            $optionLabel = (string) $found['name'];
            $optionBase  = (float) $found['price'];
            $optionPromo = false;
        }
    }
}

/* ---------- 2) ข้อมูลผู้สั่งซื้อ (รองรับทั้งแยก ชื่อ + นามสกุล และ customer_name เดิม) ---------- */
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

/* ---------- 3) โค้ดสินค้า (ไม่บังคับ — กรอกเมื่อมีโค้ดเพื่อรับส่วนลดเท่านั้น) ---------- */
$codeCfg = product_code_config($product);
$confirmedCode = null;
if ($codeCfg['enabled']) {
    $confirmedCode = code_session_get('direct:' . (int) $product['id']);
}

/* ---------- 4) ตรวจสอบฟิลด์ฟอร์มแบบ Dynamic + เงื่อนไข Conditional Logic + ไฟล์แนบ ---------- */
$fields       = product_form_fields((int) $product['id']);
$formValues   = [];
$pendingFiles = [];
$submittedMap = [];
foreach ($fields as $fTmp) {
    $fnTmp = field_input_name($fTmp);
    $submittedMap[(string) ($fTmp['name'] ?? '')] = $_POST[$fnTmp] ?? '';
}

foreach ($fields as $field) {
    $type  = (string) $field['field_type'];
    if (in_array($type, ['static', 'divider', 'heading', 'price_calc'], true)) {
        continue;
    }
    $condState = evaluate_field_condition($field, $submittedMap, $optionLabel);
    if (!$condState['visible']) {
        continue;
    }
    $fname = field_input_name($field);
    $value = $_POST[$fname] ?? '';
    $file  = ($type === 'image' || $type === 'file') ? ($_FILES[$fname] ?? null) : null;

    if ($type === 'checkbox' && is_array($value)) {
        $allowed = field_options($field);
        if ($allowed) {
            $value = array_values(array_intersect(array_map('strval', $value), $allowed));
        } else {
            $value = array_map('strval', $value);
        }
    }

    $err = validate_customer_field($field, $value, $file, $condState['required']);
    if ($err !== null) {
        $errors[] = $err;
        continue;
    }

    if ($type === 'hidden') {
        $str = trim(is_array($value) ? implode(', ', $value) : (string) $value);
        if ($str !== '') {
            $formValues[] = ['label' => (string) $field['label'], 'type' => $type, 'value' => mb_substr($str, 0, 2000), 'file' => null];
        }
        continue;
    }

    if ($type === 'image' || $type === 'file') {
        if ($file !== null && (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $maxMb   = max(1, (int) ($field['max_size'] ?? 5));
            $kinds   = $type === 'image' ? ['image'] : ['pdf', 'doc'];
            $accept  = strtolower((string) ($field['accept'] ?? ''));
            if ($type === 'file' && (str_contains($accept, 'image') || str_contains($accept, '.jpg') || str_contains($accept, '.png'))) {
                $kinds[] = 'image';
            }
            $pendingFiles[] = ['field' => $field, 'file' => $file, 'maxMb' => $maxMb, 'kinds' => array_values(array_unique($kinds))];
        }
        continue;
    }

    $str = trim(is_array($value) ? implode(', ', $value) : (string) $value);
    if ($str !== '') {
        $formValues[] = [
            'label' => (string) $field['label'],
            'type'  => $type,
            'value' => mb_substr($str, 0, 4000),
            'file'  => null,
        ];
    }
}

if (!$errors && $pendingFiles) {
    foreach ($pendingFiles as $pf) {
        [$path, $upErr] = save_upload($pf['file'], 'orders', $pf['kinds'], $pf['maxMb']);
        if ($upErr !== null || $path === null) {
            $errors[] = 'แนบไฟล์ ' . $pf['field']['label'] . ' ไม่สำเร็จ: ' . ($upErr ?? 'ไม่ทราบสาเหตุ');
            continue;
        }
        $formValues[] = [
            'label' => (string) $pf['field']['label'],
            'type'  => (string) $pf['field']['field_type'],
            'value' => (string) ($pf['file']['name'] ?? ''),
            'file'  => $path,
        ];
    }
}

if ($errors) {
    flash('error', implode(' • ', $errors));
    redirect($back);
}

/* ---------- 5) ตรวจสต็อก ---------- */
$stock = $product['stock'] === null ? null : (int) $product['stock'];
if ($stock !== null && $stock < $qty) {
    flash('error', 'สินค้าเหลือไม่พอ (คงเหลือ ' . $stock . ' รายการ)');
    redirect($back);
}

/* ---------- 6) บันทึกคำสั่งซื้อ (transaction) ---------- */
$subtotal = round($optionBase * $qty, 2);
$total    = round($unitPrice * $qty, 2);
$discount = round(max(0, $subtotal - $total), 2);

/* ---------- 6.1) คูปองที่ผูกกับโค้ดหน้าร้าน ---------- */
$coupon     = direct_coupon_current((int) $product['id']);
$couponLines = [[
    'product_id'  => (int) $product['id'],
    'category_id' => (int) ($product['category_id'] ?? 0),
    'line_total'  => $total,
]];
$couponDiscount = 0.0;
$couponRecord   = null;
if ($coupon) {
    $cv = coupon_validate($coupon, $couponLines, $total, $phone);
    if (!$cv['ok']) {
        flash('error', 'คูปอง ' . $coupon['code'] . ': ' . $cv['message'] . ' — กรุณายกเลิกโค้ดหรือแก้ไขรายการ');
        redirect($back);
    }
    $couponDiscount = (float) $cv['discount'];
}
$orderDiscount = round($discount + $couponDiscount, 2);
$orderTotal    = max(0, round($total - $couponDiscount, 2));

$snapshot = [
    'name'         => (string) $product['name'],
    'code'         => (string) $product['code'],
    'slug'         => (string) $product['slug'],
    'category'     => (string) ($product['category_name'] ?? ''),
    'category_slug'=> (string) ($product['category_slug'] ?? ''),
    'pricing_type' => $pricingType,
    'unit_price'   => $unitPrice,
    'base_price'   => $optionBase,
    'promo'        => $optionPromo,
    'option'       => $optionLabel,
    'qty'          => $qty,
    'at'           => date('c'),
];

$pdo = db();
$orderNo = '';
try {
    $pdo->beginTransaction();

    $lock = $pdo->prepare('SELECT stock FROM products WHERE id = ? AND deleted_at IS NULL FOR UPDATE');
    $lock->execute([(int) $product['id']]);
    $freshStock = $lock->fetchColumn();
    if ($freshStock !== null && $freshStock !== false && (int) $freshStock < $qty) {
        throw new RuntimeException('สินค้าเหลือไม่พอ กรุณาลองใหม่');
    }

    $up = $pdo->prepare('INSERT INTO profiles (name, phone, email) VALUES (?, ?, ?)
                         ON DUPLICATE KEY UPDATE name = VALUES(name), email = COALESCE(VALUES(email), email), id = LAST_INSERT_ID(id)');
    $up->execute([$name, $phone, $email !== '' ? $email : null]);
    $profileId = (int) $pdo->lastInsertId();

    if ($coupon) {
        $locked = coupon_lock_and_validate($pdo, (int) $coupon['id'], $couponLines, $total, $phone);
        $couponDiscount = (float) $locked['discount'];
        $couponRecord   = $locked['coupon'];
        $orderDiscount  = round($discount + $couponDiscount, 2);
        $orderTotal     = max(0, round($total - $couponDiscount, 2));
    }

    $orderNo = new_order_no();
    $ins = $pdo->prepare(
        'INSERT INTO orders (order_no, profile_id, customer_name, customer_phone, customer_email, customer_note,
                             product_id, product_name, product_slug, product_snapshot, selected_option,
                             qty, unit_price, subtotal, discount, total, coupon_id, coupon_code, coupon_discount,
                             status, payment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        $orderNo, $profileId, $name, $phone, $email !== '' ? $email : null, $note !== '' ? $note : null,
        (int) $product['id'], $product['name'], $product['slug'],
        json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        $optionLabel, $qty, $unitPrice, $subtotal, $orderDiscount, $orderTotal,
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
    $item->execute([
        $orderId, (int) $product['id'], $product['name'], $optionLabel, $unitPrice, $qty, $total,
        $confirmedCode ? (string) ($confirmedCode['label'] ?? $codeCfg['label']) : null,
        $confirmedCode ? (string) $confirmedCode['code'] : null,
        $confirmedCode ? date('Y-m-d H:i:s', (int) ($confirmedCode['at'] ?? time())) : null,
    ]);

    if ($formValues) {
        $fv = $pdo->prepare('INSERT INTO order_form_values (order_id, field_label, field_type, field_value, file_path)
                             VALUES (?, ?, ?, ?, ?)');
        foreach ($formValues as $row) {
            $fv->execute([$orderId, $row['label'], $row['type'], $row['value'], $row['file']]);
        }
    }

    if ($stock !== null) {
        $dec = $pdo->prepare('UPDATE products SET stock = stock - ?, updated_at = NOW() WHERE id = ?');
        $dec->execute([$qty, (int) $product['id']]);
    }

    order_log($orderId, null, 'new', 'สร้างคำสั่งซื้อจากหน้าร้าน'
        . ($couponRecord ? ' (ใช้คูปอง ' . $couponRecord['code'] . ' ลด ' . money($couponDiscount) . ')' : ''));

    notify_push('new_order', $orderId, $orderNo, 'มีคำสั่งซื้อใหม่เข้ามา', [
        'customer' => $name,
        'items'    => [$product['name'] . ' x' . (int) $qty],
        'qty'      => (int) $qty,
        'total'    => $orderTotal,
    ]);

    $pdo->commit();
} catch (Throwable $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    flash('error', $ex instanceof RuntimeException ? $ex->getMessage() : 'เกิดข้อผิดพลาด กรุณาลองใหม่อีกครั้ง');
    redirect($back);
}

code_session_forget('direct:' . (int) $product['id']);
direct_coupon_forget((int) $product['id']);
$_SESSION['last_orders'][$orderNo] = true;
if (count($_SESSION['last_orders']) > 20) {
    $_SESSION['last_orders'] = array_slice($_SESSION['last_orders'], -20, null, true);
}
$_SESSION['order_conversions'][$orderNo] = [
    'value'     => $orderTotal,
    'item_id'   => (string) $product['id'],
    'item_name' => (string) $product['name'],
];
if (count($_SESSION['order_conversions']) > 5) {
    $_SESSION['order_conversions'] = array_slice($_SESSION['order_conversions'], -5, null, true);
}

flash('success', 'สร้างคำสั่งซื้อ ' . $orderNo . ' แล้ว กรุณาชำระเงินและแนบสลิป');
redirect(BASE_URL . '/thanks.php?no=' . urlencode($orderNo));
?>
