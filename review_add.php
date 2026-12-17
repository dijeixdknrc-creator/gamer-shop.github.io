<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$slug = trim((string) ($_POST['slug'] ?? ''));
$back = BASE_URL . '/product.php?slug=' . rawurlencode($slug) . '#reviews';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ' . $back);
    exit;
}
csrf_verify();

$st = db()->prepare('SELECT id FROM products WHERE slug = ? AND status = ? AND deleted_at IS NULL');
$st->execute([$slug, 'published']);
$product = $st->fetch();
if (!$product) {
    flash('error', 'ไม่พบสินค้าที่ต้องการรีวิว');
    header('Location: ' . BASE_URL . '/index.php');
    exit;
}
$productId = (int) $product['id'];

$orderNo = trim((string) ($_POST['order_no'] ?? ''));
$phone = trim((string) ($_POST['phone'] ?? ''));
$rating = (int) ($_POST['rating'] ?? 0);
$content = trim((string) ($_POST['content'] ?? ''));
$name = trim((string) ($_POST['customer_name'] ?? ''));

if ($orderNo === '' || $phone === '' || $name === '') {
    flash('error', 'กรุณากรอกเลขที่คำสั่งซื้อ เบอร์โทร และชื่อให้ครบ');
    header('Location: ' . $back);
    exit;
}
if ($rating < 1 || $rating > 5) {
    flash('error', 'กรุณาเลือกคะแนน 1-5 ดาว');
    header('Location: ' . $back);
    exit;
}
if (mb_strlen($content) < 5) {
    flash('error', 'กรุณาเขียนรีวิวอย่างน้อย 5 ตัวอักษร');
    header('Location: ' . $back);
    exit;
}

/* ยืนยันว่าเป็นลูกค้าที่สั่งซื้อจริงและชำระแล้ว */
$os = db()->prepare("SELECT o.id, o.status FROM orders o
                     JOIN order_items oi ON oi.order_id = o.id
                     WHERE o.order_no = ? AND o.customer_phone = ? AND oi.product_id = ?
                       AND o.status IN ('paid', 'processing', 'completed')
                     LIMIT 1");
$os->execute([$orderNo, $phone, $productId]);
$order = $os->fetch();
if (!$order) {
    flash('error', 'รีวิวได้เฉพาะลูกค้าที่สั่งซื้อและชำระเงินสินค้านี้แล้ว กรุณาตรวจสอบเลขที่คำสั่งซื้อและเบอร์โทร');
    header('Location: ' . $back);
    exit;
}
$orderId = (int) $order['id'];

$dup = db()->prepare('SELECT id FROM product_reviews WHERE order_id = ? LIMIT 1');
$dup->execute([$orderId]);
if ($dup->fetch()) {
    flash('error', 'คำสั่งซื้อนี้ส่งรีวิวไปแล้ว รอการตรวจสอบหรือดูรีวิวที่ส่งไว้');
    header('Location: ' . $back);
    exit;
}

$image = null;
if (!empty($_FILES['image']['name'])) {
    [$path, $err] = save_upload($_FILES['image'], 'reviews', ['image'], 3);
    if ($path === null) {
        flash('error', $err ?? 'อัปโหลดรูปไม่สำเร็จ');
        header('Location: ' . $back);
        exit;
    }
    $image = $path;
}

$ins = db()->prepare("INSERT INTO product_reviews
                      (product_id, order_id, order_no, rating, content, image, customer_name, customer_phone, is_verified, status)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, 'pending')");
$ins->execute([$productId, $orderId, $orderNo, $rating, mb_substr($content, 0, 2000), $image, mb_substr($name, 0, 150), mb_substr($phone, 0, 30)]);

flash('success', 'ส่งรีวิวเรียบร้อยแล้ว ร้านจะตรวจสอบและเผยแพร่ให้เร็ว ๆ นี้');
header('Location: ' . $back);
exit;
