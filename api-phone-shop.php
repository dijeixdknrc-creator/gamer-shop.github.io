<?php
declare(strict_types=1);
/**
 * Storefront Products, Smart Search (Thai/English/Synonyms), Quick Order Detail & Cart API สำหรับ iPhone UI V2.2
 * - GET  ?action=products&q=...        : ค้นหาสินค้าจริง (รองรับภาษาไทย/คำพ้อง เช่น ฟีฟาย -> Free Fire, พับจี -> PUBG ฯลฯ)
 * - GET  ?action=product_detail&id=... : รายละเอียดสินค้า แพ็กเกจ/ตัวเลือก ฟอร์มข้อมูลเกม + checkout_token สำหรับสั่งซื้อจริงผ่าน order.php
 * - POST action=add_to_cart            : เพิ่มลงตะกร้าจริงผ่าน cart_add() เดิม
 * - GET  ?action=orders                : รายการออเดอร์ของสมาชิกที่ล็อกอิน
 * - GET  ?action=track&no=...          : เช็กสถานะออเดอร์จากหมายเลขออเดอร์จริง
 */
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/form_fields.php';
require_once __DIR__ . '/includes/cart.php';
require_once __DIR__ . '/includes/phone_hub.php';
require_once __DIR__ . '/includes/catalog_search.php';
require_once __DIR__ . '/includes/order_audit_helper.php';

$pdo = db();
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

/** ขยายคำค้นหาภาษาไทย/คำเรียกติดปาก/คำย่อ ให้ตรงกับชื่อสินค้าและหมวดหมู่จริงในร้าน */
function phone_shop_expand_terms(string $raw): array
{
    return catalog_expand_search_terms($raw);
}

if ($method === 'POST') {
    $body = stripos((string) ($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== false ? phone_hub_read_json() : $_POST;
    phone_hub_csrf_verify($body);
    $action = (string) ($body['action'] ?? '');

    if ($action === 'add_to_cart') {
        $productId = (int) ($body['product_id'] ?? 0);
        $optType = (string) ($body['option_type'] ?? 'fixed');
        $optId = (int) ($body['option_id'] ?? 0);
        $qty = max(1, min(9999, (int) ($body['qty'] ?? 1)));
        if (!in_array($optType, ['fixed', 'package', 'variant'], true)) {
            $optType = 'fixed';
        }
        [$ok, $msg] = cart_add($productId, $optType, $optId, $qty);
        if (!$ok) {
            phone_hub_json(['ok' => false, 'message' => $msg ?: 'เพิ่มลงตะกร้าไม่สำเร็จ'], 422);
        }
        phone_hub_json([
            'ok' => true,
            'message' => 'เพิ่มสินค้าลงตะกร้าแล้ว',
            'cart_count' => cart_count(),
            'cart_url' => BASE_URL . '/cart.php',
        ]);
    }
    phone_hub_json(['ok' => false, 'error' => 'bad_action'], 400);
}

$action = (string) ($_GET['action'] ?? 'products');

if ($action === 'products') {
    $q = trim((string) ($_GET['q'] ?? ''));
    $rows = $pdo->query("SELECT p.*, c.name AS category_name, c.slug AS category_slug
                         FROM products p
                         LEFT JOIN categories c ON c.id = p.category_id
                         WHERE p.status = 'published' AND p.deleted_at IS NULL
                         ORDER BY p.is_featured DESC, p.sort_order ASC, p.id ASC")->fetchAll();

    $minPrices = product_min_prices($rows);

    /* ดึงชื่อแพ็กเกจ/ตัวเลือกมาช่วยในการค้นหาด้วย */
    $optTextByProd = [];
    if ($q !== '' && $rows) {
        foreach ($pdo->query('SELECT product_id, label FROM product_prices WHERE is_active = 1') as $pr) {
            $pid = (int) $pr['product_id'];
            $optTextByProd[$pid] = ($optTextByProd[$pid] ?? '') . ' ' . mb_strtolower((string) $pr['label']);
        }
        foreach ($pdo->query('SELECT product_id, name FROM product_variants WHERE is_active = 1') as $vr) {
            $pid = (int) $vr['product_id'];
            $optTextByProd[$pid] = ($optTextByProd[$pid] ?? '') . ' ' . mb_strtolower((string) $vr['name']);
        }
    }

    $terms = phone_shop_expand_terms($q);
    $scored = [];
    foreach ($rows as $r) {
        $pid = (int) $r['id'];
        $nameLower = mb_strtolower((string) $r['name']);
        $haystack = mb_strtolower(
            (string) $r['name'] . ' ' .
            (string) ($r['short_desc'] ?? '') . ' ' .
            (string) ($r['code'] ?? '') . ' ' .
            (string) ($r['slug'] ?? '') . ' ' .
            (string) ($r['category_name'] ?? '') . ' ' .
            ($optTextByProd[$pid] ?? '')
        );
        $hayCompact = str_replace([' ', '-', '_', '.'], '', $haystack);

        $score = 0;
        if ($terms) {
            foreach ($terms as $t) {
                $tCompact = str_replace([' ', '-', '_', '.'], '', $t);
                if (str_contains($nameLower, $t)) {
                    $score += 10;
                } elseif (str_contains($haystack, $t) || ($tCompact !== '' && str_contains($hayCompact, $tCompact))) {
                    $score += 5;
                }
            }
            if ($score === 0) {
                continue;
            }
        }

        [$eff, $isPromo, $base] = product_effective_price($r);
        $displayNum = (float) ($minPrices[$pid] ?? $eff);
        $isRange = in_array((string) $r['pricing_type'], ['packages', 'variant'], true);
        $inStock = $r['stock'] === null || (int) $r['stock'] > 0;

        $scored[] = [
            '_score' => $score,
            'id' => $pid,
            'name' => (string) $r['name'],
            'slug' => (string) $r['slug'],
            'category' => (string) ($r['category_name'] ?? ''),
            'short_desc' => (string) ($r['short_desc'] ?? ''),
            'badge' => (string) ($r['badge'] ?? ''),
            'pricing_type' => (string) $r['pricing_type'],
            'price' => $displayNum,
            'display_price' => ($isRange && $displayNum > 0 ? 'เริ่มต้น ' : '') . ($displayNum > 0 ? money($displayNum) : 'เลือกแพ็กเกจ'),
            'original_price' => ($isPromo && !$isRange && $base > $eff) ? money($base) : null,
            'image' => !empty($r['image']) ? media_url((string) $r['image']) : null,
            'in_stock' => $inStock,
            'stock' => $r['stock'] !== null ? (int) $r['stock'] : null,
            'url' => BASE_URL . '/product.php?slug=' . rawurlencode((string) $r['slug']),
        ];
    }

    if ($terms) {
        usort($scored, static fn ($a, $b) => $b['_score'] <=> $a['_score']);
    }
    $items = array_map(static function ($x) {
        unset($x['_score']);
        return $x;
    }, array_slice($scored, 0, 40));

    phone_hub_json([
        'ok' => true,
        'query' => $q,
        'total' => count($items),
        'cart_count' => cart_count(),
        'cart_url' => BASE_URL . '/cart.php',
        'products' => $items,
    ]);
}

if ($action === 'product_detail') {
    $pid = (int) ($_GET['id'] ?? 0);
    $st = $pdo->prepare("SELECT p.*, c.name AS category_name
                         FROM products p LEFT JOIN categories c ON c.id = p.category_id
                         WHERE p.id = ? AND p.status = 'published' AND p.deleted_at IS NULL LIMIT 1");
    $st->execute([$pid]);
    $p = $st->fetch();
    if (!$p) {
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบสินค้านี้'], 404);
    }

    [$eff, $isPromo, $base] = product_effective_price($p);
    $opts = product_options($pid);
    $rawFields = product_form_fields($pid);
    $fields = [];
    foreach ($rawFields as $f) {
        $type = (string) $f['field_type'];
        if (in_array($type, ['static', 'divider', 'heading', 'image', 'file'], true)) {
            continue;
        }
        $fields[] = [
            'id' => (int) $f['id'],
            'input_name' => field_input_name($f),
            'label' => (string) $f['label'],
            'field_type' => $type,
            'placeholder' => (string) ($f['placeholder'] ?? ''),
            'is_required' => (int) ($f['is_required'] ?? 0) === 1,
            'options' => field_options($f),
        ];
    }

    /* สร้าง checkout_token เดียวกับ product.php เพื่อให้สั่งซื้อผ่าน order.php จริงได้เลย */
    $checkoutToken = bin2hex(random_bytes(16));
    $_SESSION['checkout_token'] = $checkoutToken;

    $packages = array_map(static fn ($x) => [
        'id' => (int) $x['id'],
        'label' => (string) $x['label'],
        'price' => (float) $x['price'],
        'price_text' => money($x['price']),
    ], $opts['packages']);

    $variants = array_map(static fn ($x) => [
        'id' => (int) $x['id'],
        'label' => (string) $x['name'],
        'price' => (float) $x['price'],
        'price_text' => money($x['price']),
    ], $opts['variants']);

    phone_hub_json([
        'ok' => true,
        'csrf' => csrf_token(),
        'checkout_token' => $checkoutToken,
        'order_action' => BASE_URL . '/order.php',
        'cart_url' => BASE_URL . '/cart.php',
        'product' => [
            'id' => $pid,
            'name' => (string) $p['name'],
            'slug' => (string) $p['slug'],
            'category' => (string) ($p['category_name'] ?? ''),
            'short_desc' => (string) ($p['short_desc'] ?? ''),
            'image' => !empty($p['image']) ? media_url((string) $p['image']) : null,
            'pricing_type' => (string) $p['pricing_type'],
            'unit_price' => (float) $eff,
            'unit_price_text' => money($eff),
            'in_stock' => $p['stock'] === null || (int) $p['stock'] > 0,
            'stock' => $p['stock'] !== null ? (int) $p['stock'] : null,
            'url' => BASE_URL . '/product.php?slug=' . rawurlencode((string) $p['slug']),
            'packages' => $packages,
            'variants' => $variants,
            'fields' => $fields,
        ],
    ]);
}

if ($action === 'orders') {
    $customer = customer_user();
    if (!$customer) {
        phone_hub_json(['ok' => true, 'authenticated' => false, 'orders' => []]);
    }
    $cid = (int) $customer['id'];
    $phone = trim((string) ($customer['phone'] ?? ''));
    if ($phone !== '') {
        $st = $pdo->prepare("SELECT DISTINCT o.id, o.order_no, o.product_name, o.total, o.status, o.payment_status, o.created_at
                             FROM orders o
                             LEFT JOIN customer_order_links l ON l.order_id = o.id
                             WHERE l.account_id = ? OR o.customer_phone = ?
                             ORDER BY o.id DESC LIMIT 20");
        $st->execute([$cid, $phone]);
    } else {
        $st = $pdo->prepare("SELECT o.id, o.order_no, o.product_name, o.total, o.status, o.payment_status, o.created_at
                             FROM orders o
                             JOIN customer_order_links l ON l.order_id = o.id
                             WHERE l.account_id = ?
                             ORDER BY o.id DESC LIMIT 20");
        $st->execute([$cid]);
    }
    $orders = [];
    foreach ($st as $r) {
        $audit = order_handler_summary($pdo, (int) $r['id']);
        $orders[] = [
            'id' => (int) $r['id'],
            'order_no' => (string) $r['order_no'],
            'product_name' => (string) $r['product_name'],
            'total_text' => money($r['total']),
            'status' => (string) $r['status'],
            'status_label' => status_label((string) $r['status']),
            'payment_status' => (string) $r['payment_status'],
            'payment_label' => payment_label((string) $r['payment_status']),
            'handler' => $audit['handler'],
            'summary_lines' => $audit['summary_lines'],
            'created_at' => (string) $r['created_at'],
            'track_url' => BASE_URL . '/track.php?no=' . rawurlencode((string) $r['order_no']),
        ];
    }
    phone_hub_json(['ok' => true, 'authenticated' => true, 'orders' => $orders]);
}

if ($action === 'track') {
    $rawNo = trim((string) ($_GET['no'] ?? ''));
    if ($rawNo === '' || mb_strlen($rawNo) > 100) {
        phone_hub_json(['ok' => false, 'error' => 'missing', 'message' => 'กรุณากรอกหมายเลขออเดอร์ (เช่น ORD-20261212-24D5 หรือ ORD20261212-24D5)'], 422);
    }
    $o = order_find_by_number($pdo, $rawNo, null);
    if (!$o) {
        $disp = order_extract_number($rawNo) ?? $rawNo;
        phone_hub_json(['ok' => false, 'error' => 'not_found', 'message' => 'ไม่พบหมายเลขออเดอร์ ' . $disp], 404);
    }
    $audit = order_handler_summary($pdo, (int) $o['id']);
    phone_hub_json([
        'ok' => true,
        'order' => [
            'order_no' => (string) $o['order_no'],
            'product_name' => (string) $o['product_name'],
            'total_text' => money($o['total']),
            'status' => (string) $o['status'],
            'status_label' => status_label((string) $o['status']),
            'payment_status' => (string) $o['payment_status'],
            'payment_label' => payment_label((string) $o['payment_status']),
            'handler' => $audit['handler'],
            'summary_lines' => $audit['summary_lines'],
            'history' => $audit['history'],
            'created_at' => (string) $o['created_at'],
            'track_url' => BASE_URL . '/track.php?no=' . rawurlencode((string) $o['order_no']),
        ],
    ]);
}

phone_hub_json(['ok' => false, 'error' => 'bad_action'], 400);
