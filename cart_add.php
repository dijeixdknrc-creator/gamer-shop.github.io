<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/cart.php';

if (!is_post()) {
    redirect(BASE_URL . '/cart.php');
}
csrf_verify();

$productId = (int) ($_POST['product_id'] ?? 0);
$qty       = (int) ($_POST['qty'] ?? 1);

if (isset($_POST['package_id'])) {
    $type = 'package';
    $optionId = (int) $_POST['package_id'];
} elseif (isset($_POST['variant_id'])) {
    $type = 'variant';
    $optionId = (int) $_POST['variant_id'];
} else {
    $type = 'fixed';
    $optionId = 0;
}

[$ok, $err] = cart_add($productId, $type, $optionId, $qty);
if ($ok) {
    flash('success', 'เพิ่มลงตะกร้าแล้ว');
} else {
    flash('error', $err ?? 'เพิ่มลงตะกร้าไม่สำเร็จ');
}
redirect(BASE_URL . '/cart.php');
