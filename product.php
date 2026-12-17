<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/form_fields.php';
require_once __DIR__ . '/includes/sections.php';
require_once __DIR__ . '/includes/coupons.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$st = db()->prepare("SELECT p.*, c.name AS category_name, c.slug AS category_slug FROM products p
                     LEFT JOIN categories c ON c.id = p.category_id
                     WHERE p.slug = ? AND p.status = 'published' AND p.deleted_at IS NULL");
$st->execute([$slug]);
$p = $st->fetch();

if (!$p) {
    http_response_code(404);
    $pageTitle = 'ไม่พบสินค้า - ' . site_name();
    $robots = 'noindex,follow';
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap"><div class="empty-box" style="margin:40px 0"><h2>ไม่พบสินค้านี้</h2><p>สินค้าอาจถูกปิดการเผยแพร่หรือถูกลบ</p><a class="btn btn-primary" href="' . BASE_URL . '/index.php">กลับหน้าแรก</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

[$effPrice, $isPromo, $basePrice] = product_effective_price($p);
$options = product_options((int) $p['id']);
$fields = product_form_fields((int) $p['id']);
$sections = product_sections((int) $p['id']);
$detailStmt = db()->prepare('SELECT * FROM product_detail_images WHERE product_id = ? ORDER BY sort_order, id');
$detailStmt->execute([(int) $p['id']]);
$detailImgs = $detailStmt->fetchAll();

$imgs = db()->prepare('SELECT path FROM product_images WHERE product_id = ? ORDER BY sort_order, id');
$imgs->execute([(int) $p['id']]);
$gallery = $imgs->fetchAll();
$allImages = [];
if (!empty($p['image'])) {
    $allImages[] = $p['image'];
}
foreach ($gallery as $g) {
    if (!in_array($g['path'], $allImages, true)) {
        $allImages[] = $g['path'];
    }
}
if (!$allImages) {
    $allImages[] = null;
}

$rel = db()->prepare("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
                      WHERE p.status = 'published' AND p.id <> ? AND p.category_id = ? ORDER BY RAND() LIMIT 4");
$rel->execute([(int) $p['id'], $p['category_id']]);
$related = $rel->fetchAll();
$revSummary = review_summary((int) $p['id']);
$revList = reviews_approved((int) $p['id']);

$hasStock = $p['stock'] === null || (int) $p['stock'] > 0;
$minPrice = $effPrice;
if ($p['pricing_type'] === 'packages' && $options['packages']) {
    $minPrice = min(array_map(fn ($x) => (float) $x['price'], $options['packages']));
} elseif ($p['pricing_type'] === 'variant' && $options['variants']) {
    $minPrice = min(array_map(fn ($x) => (float) $x['price'], $options['variants']));
}

/* ---------- โค้ดที่ยืนยันแล้ว + คูปองที่ใช้ลดทันที ---------- */
$confirmedCode   = null;
$directCoupon    = null;
$couponPreview   = null;
$couponNote      = '';
$couponApplies   = false;
$couponSel       = null;
$previewUnit     = $effPrice;
$previewQty      = 1;
if ($p['pricing_type'] === 'packages' && $options['packages']) {
    $previewUnit = (float) $options['packages'][0]['price'];
} elseif ($p['pricing_type'] === 'variant' && $options['variants']) {
    $previewUnit = (float) $options['variants'][0]['price'];
}
$liveInitial = $minPrice;
if (!empty($p['code_enabled'])) {
    $confirmedCode = code_session_get('direct:' . (int) $p['id']);
    if ($confirmedCode) {
        $directCoupon = direct_coupon_current((int) $p['id']);
        if ($directCoupon) {
            $couponSel = direct_coupon_selection((int) $p['id']);
            if ($couponSel) {
                $previewQty = max(1, (int) ($couponSel['qty'] ?? 1));
                if ($couponSel['type'] === 'package') {
                    foreach ($options['packages'] as $pkg) {
                        if ((int) $pkg['id'] === (int) $couponSel['id']) {
                            $previewUnit = (float) $pkg['price'];
                            break;
                        }
                    }
                } elseif ($couponSel['type'] === 'variant') {
                    foreach ($options['variants'] as $vr) {
                        if ((int) $vr['id'] === (int) $couponSel['id']) {
                            $previewUnit = (float) $vr['price'];
                            break;
                        }
                    }
                }
            }
            $couponApplies = coupon_applies_to_product($directCoupon, (int) $p['id'], (int) ($p['category_id'] ?? 0));
            $previewTotal  = round($previewUnit * $previewQty, 2);
            $liveInitial   = $previewTotal;
            $pv = coupon_validate($directCoupon, [[
                'product_id'  => (int) $p['id'],
                'category_id' => (int) ($p['category_id'] ?? 0),
                'line_total'  => $previewTotal,
            ]], $previewTotal);
            if ($pv['ok']) {
                $couponPreview = $pv;
                $liveInitial   = max(0, round($previewTotal - $pv['discount'], 2));
            } else {
                $couponNote = $pv['message'];
            }
        }
    }
}
$couponJs = $directCoupon ? [
    'code'    => (string) $directCoupon['code'],
    'type'    => (string) $directCoupon['discount_type'],
    'value'   => (float) $directCoupon['discount_value'],
    'max'     => $directCoupon['max_discount'] !== null ? (float) $directCoupon['max_discount'] : null,
    'min'     => (float) $directCoupon['min_subtotal'],
    'applies' => $couponApplies,
] : null;

$pageTitle = $p['name'] . ' - ' . site_name();
$metaTitle = $p['name'] . ' - ' . site_name();
$metaDesc = $p['short_desc'] ?: short_text((string) $p['description'], 156);
$canonical = BASE_URL . '/product.php?slug=' . rawurlencode((string) $p['slug']);
$ogImage = $allImages[0] ? media_url($allImages[0]) : BASE_URL . '/assets/placeholder.svg';
$ogType = 'product';
$robots = 'index,follow';

$crumbItems = [
    ['@type' => 'ListItem', 'position' => 1, 'name' => 'หน้าแรก', 'item' => BASE_URL . '/'],
];
$crumbPos = 2;
if (!empty($p['category_name'])) {
    $crumbItems[] = [
        '@type'    => 'ListItem',
        'position' => $crumbPos++,
        'name'     => $p['category_name'],
        'item'     => BASE_URL . '/category.php?slug=' . rawurlencode((string) $p['category_slug']),
    ];
}
$crumbItems[] = ['@type' => 'ListItem', 'position' => $crumbPos, 'name' => $p['name'], 'item' => $canonical];

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph'   => [
        [
            '@type'       => 'Product',
            'name'        => $p['name'],
            'description' => $metaDesc,
            'sku'         => $p['code'] ?: (string) $p['id'],
            'url'         => $canonical,
            'image'       => array_map(fn ($i) => media_url($i), array_filter($allImages)),
            'brand'       => ['@type' => 'Brand', 'name' => site_name()],
            'offers'      => [
                '@type'         => 'Offer',
                'url'           => $canonical,
                'priceCurrency' => 'THB',
                'price'         => number_format($minPrice, 2, '.', ''),
                'availability'  => $hasStock ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
                'seller'        => ['@type' => 'Organization', 'name' => site_name()],
            ],
        ],
        [
            '@type'           => 'BreadcrumbList',
            'itemListElement' => $crumbItems,
        ],
    ],
];

require __DIR__ . '/includes/header.php';
?>
<div class="wrap">
  <div class="breadcrumb">
    <a href="<?= BASE_URL ?>/index.php">หน้าแรก</a>
    <?php if (!empty($p['category_name'])): ?>
      <span>/</span><a href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($p['category_slug'])) ?>"><?= e($p['category_name']) ?></a>
    <?php endif; ?>
    <span>/</span><strong><?= e($p['name']) ?></strong>
  </div>

  <div class="product-layout">
    <div class="product-media">
      <div class="gallery-main">
        <img id="mainImage" src="<?= e(media_url($allImages[0])) ?>" alt="<?= e($p['name']) ?>" style="object-fit:<?= ($p['cover_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover' ?>;object-position:<?= e($p['cover_position'] ?? 'center') ?>">
      </div>
      <?php if (count($allImages) > 1): ?>
        <div class="gallery-thumbs">
          <?php foreach ($allImages as $i => $img): ?>
            <img class="<?= $i === 0 ? 'is-active' : '' ?>" src="<?= e(media_url($img)) ?>" alt="" data-main="<?= e(media_url($img)) ?>">
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <div class="media-notes">
        <div class="media-note"><span class="ico">🧾</span> ตรวจสลิปโดยแอดมินทุกคำสั่งซื้อ</div>
        <div class="media-note"><span class="ico">⚡</span> ดำเนินการเร็วภายในเวลาทำการ</div>
        <div class="media-note"><span class="ico">🎧</span> ติดตามสถานะได้ตลอด 24 ชั่วโมง</div>
      </div>
    </div>

    <div class="detail-panel" id="orderForm">
      <div class="detail-tags">
        <?php if (!empty($p['category_name'])): ?><span class="tag"><?= e($p['category_name']) ?></span><?php endif; ?>
        <?php if ($p['code']): ?><span class="tag tag-purple">รหัส <?= e($p['code']) ?></span><?php endif; ?>
        <?php if (!empty($p['badge'])): ?><span class="tag tag-purple"><?= e($p['badge']) ?></span><?php endif; ?>
      </div>
      <h1><?= e($p['name']) ?></h1>
      <?php if ($p['short_desc']): ?><p class="short-desc"><?= e($p['short_desc']) ?></p><?php endif; ?>

      <div class="price-line">
        <span class="price"><?= money($minPrice) ?><?= $p['pricing_type'] === 'custom' ? '<small style="font-size:.8rem;font-weight:600;color:#64748b"> / หน่วย</small>' : '' ?></span>
        <?php if ($isPromo && $basePrice > $effPrice): ?><span class="price-old"><?= money($basePrice) ?></span><?php endif; ?>
        <?php if ($isPromo): ?><span class="promo-flag">🔥 ลดพิเศษ</span><?php endif; ?>
      </div>
      <?php if ($isPromo): ?>
        <p class="promo-note">ราคาโปรโมชั่น<?= !empty($p['promo_end']) ? ' ถึง ' . e(date('d/m/Y H:i', strtotime((string) $p['promo_end']))) : '' ?></p>
      <?php endif; ?>
      <p class="stock-note<?= $hasStock ? '' : ' is-out' ?>"><span class="dot"></span><?= $hasStock ? 'พร้อมให้บริการ' : 'สินค้าหมดชั่วคราว' ?><?= $p['stock'] !== null ? ' · คงเหลือ ' . (int) $p['stock'] : '' ?></p>
      <?php
        $prodDelivMode = (string) ($p['delivery_mode'] ?? 'manual');
        if (in_array($prodDelivMode, ['auto_inventory', 'hybrid'], true) && function_exists('smart_delivery_available_count')):
          $availDigital = smart_delivery_available_count(db(), (int) $p['id']);
      ?>
        <p class="small" style="margin:6px 0 12px;padding:8px 12px;border-radius:10px;background:<?= $availDigital > 0 ? '#ecfdf5' : '#fffbeb' ?>;border:1px solid <?= $availDigital > 0 ? '#6ee7b7' : '#fde68a' ?>;color:<?= $availDigital > 0 ? '#065f46' : '#92400e' ?>;font-weight:700">
          <?= $availDigital > 0
            ? ('⚡ ส่งข้อมูล (ไอดี-รหัสผ่าน / โค้ด) อัตโนมัติทันทีหลังยืนยันชำระเงิน · พร้อมส่ง ' . number_format($availDigital) . ' ชุด')
            : '⏳ สต็อกส่งอัตโนมัติหมดชั่วคราว — แอดมินจะจัดส่งให้ตามลำดับหลังยืนยันชำระเงิน' ?>
        </p>
      <?php endif; ?>
      <?php
        $tplMetaDisp = !empty($p['template_meta_json']) ? json_decode((string) $p['template_meta_json'], true) : null;
        if (is_array($tplMetaDisp) && $tplMetaDisp):
      ?>
        <div style="display:flex;flex-wrap:wrap;gap:6px;margin:6px 0 12px">
          <?php foreach ($tplMetaDisp as $tm): if (empty($tm['value'])) continue; ?>
            <span style="display:inline-flex;align-items:center;gap:5px;padding:5px 10px;border-radius:999px;background:#f1f5f9;border:1px solid #cbd5e1;font-size:12px;color:#0f172a">
              <strong style="color:#475569"><?= e((string) ($tm['label'] ?? '')) ?>:</strong> <?= e((string) $tm['value']) ?>
            </span>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <form method="post" action="<?= BASE_URL ?>/order.php" enctype="multipart/form-data" class="product-form" id="buyForm">
        <?= csrf_field() ?>
        <input type="hidden" name="scope" value="direct">
        <?php
        if (empty($_SESSION['checkout_token'])) {
            $_SESSION['checkout_token'] = bin2hex(random_bytes(16));
        }
        ?>
        <input type="hidden" name="checkout_token" value="<?= e((string) $_SESSION['checkout_token']) ?>">
        <input type="hidden" name="product_id" value="<?= (int) $p['id'] ?>">
        <input type="hidden" name="pricing_type" value="<?= e($p['pricing_type']) ?>">
        <input type="hidden" name="base_price" value="<?= e((string) $effPrice) ?>">

        <?php if ($p['pricing_type'] === 'packages' && $options['packages']): ?>
          <div class="option-block">
            <h4>เลือกแพ็กเกจ <span class="req">*</span></h4>
            <?php
              $pkgList = $options['packages'];
              $firstPkgId = (int) $pkgList[0]['id'];
              usort($pkgList, fn($a, $b) => (int) !empty($b['image']) <=> (int) !empty($a['image']));
            ?>
            <div class="option-grid">
              <?php foreach ($pkgList as $pkg):
                $isPkgSel = $couponSel && $couponSel['type'] === 'package' && (int) $couponSel['id'] === (int) $pkg['id'];
              ?>
                <label class="option-card<?= !empty($pkg['image']) ? ' has-img' : '' ?>">
                  <input type="radio" name="package_id" value="<?= (int) $pkg['id'] ?>" data-price="<?= e((string) $pkg['price']) ?>"<?= !empty($pkg['image']) ? ' data-image="' . e(media_url($pkg['image'])) . '"' : '' ?> <?= ($isPkgSel || (!$couponSel && (int) $pkg['id'] === $firstPkgId)) ? 'checked' : '' ?> required>
                  <span class="option-body">
                    <?php if (!empty($pkg['image'])): ?>
                      <img class="option-thumb" src="<?= e(media_url($pkg['image'])) ?>" alt="<?= e($pkg['label']) ?>" loading="lazy" style="object-fit:<?= ($pkg['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover' ?>;object-position:<?= e($pkg['image_position'] ?? 'center') ?>">
                    <?php endif; ?>
                    <span class="option-info"><span class="option-name"><?= e($pkg['label']) ?></span><em><?= money($pkg['price']) ?></em></span>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php elseif ($p['pricing_type'] === 'variant' && $options['variants']): ?>
          <div class="option-block">
            <h4>เลือกตัวเลือก <span class="req">*</span></h4>
            <?php
              $vrList = $options['variants'];
              $firstVrId = (int) $vrList[0]['id'];
              usort($vrList, fn($a, $b) => (int) !empty($b['image']) <=> (int) !empty($a['image']));
            ?>
            <div class="option-grid">
              <?php foreach ($vrList as $vr):
                $isVrSel = $couponSel && $couponSel['type'] === 'variant' && (int) $couponSel['id'] === (int) $vr['id'];
              ?>
                <label class="option-card<?= !empty($vr['image']) ? ' has-img' : '' ?>">
                  <input type="radio" name="variant_id" value="<?= (int) $vr['id'] ?>" data-price="<?= e((string) $vr['price']) ?>"<?= !empty($vr['image']) ? ' data-image="' . e(media_url($vr['image'])) . '"' : '' ?> <?= ($isVrSel || (!$couponSel && (int) $vr['id'] === $firstVrId)) ? 'checked' : '' ?> required>
                  <span class="option-body">
                    <?php if (!empty($vr['image'])): ?>
                      <img class="option-thumb" src="<?= e(media_url($vr['image'])) ?>" alt="<?= e($vr['name']) ?>" loading="lazy" style="object-fit:<?= ($vr['image_fit'] ?? 'cover') === 'contain' ? 'contain' : 'cover' ?>;object-position:<?= e($vr['image_position'] ?? 'center') ?>">
                    <?php endif; ?>
                    <span class="option-info"><span class="option-name"><?= e($vr['name']) ?></span><em><?= money($vr['price']) ?></em></span>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endif; ?>

        <div class="option-block">
          <h4>จำนวนที่ต้องการ <span class="req">*</span></h4>
          <div class="qty-row">
            <input type="number" name="qty" id="qtyInput" value="<?= (int) $previewQty ?>" min="1" max="9999" step="1" required>
            <span class="muted small">ราคาต่อชิ้น <span id="unitPriceText"><?= money($minPrice) ?></span></span>
          </div>
        </div>

        <?php if (!empty($p['code_enabled'])):
            $codeCfg = product_code_config($p);
        ?>
          <div class="option-block code-block<?= $confirmedCode ? ' is-confirmed' : '' ?>">
            <h4><?= e($codeCfg['label']) ?><?= $confirmedCode ? '' : ' <span class="small muted" style="font-weight:600">(ไม่บังคับ)</span>' ?></h4>
            <?php if ($confirmedCode): ?>
              <div class="code-value"><code><?= e((string) $confirmedCode['code']) ?></code></div>
              <p class="code-ok">คุณได้ทำการกรอกโค้ดเรียบร้อยแล้ว</p>
              <?php if ($directCoupon && $couponPreview): ?>
                <p class="code-coupon" style="margin:4px 0 0;font-weight:700;color:#0f9d58">ใช้คูปอง <strong><?= e($directCoupon['code']) ?></strong> — ลด <?= money($couponPreview['discount']) ?>
                  (ยอดชำระ <?= money($liveInitial) ?>)</p>
              <?php elseif ($directCoupon): ?>
                <p class="small" style="color:#b45309;margin:4px 0 0">คูปอง <?= e($directCoupon['code']) ?>: <?= e($couponNote) ?></p>
              <?php endif; ?>
              <p class="small muted" style="margin:4px 0 0">โค้ดถูกล็อกไว้กับคำสั่งซื้อนี้แล้ว</p>
              <button type="submit" class="btn btn-outline btn-sm" style="margin-top:8px"
                      formaction="<?= BASE_URL ?>/code_confirm.php" name="code_clear" value="1"
                      formnovalidate data-skip-validate>ยกเลิกโค้ด</button>
            <?php else: ?>
              <?php if ($codeCfg['help'] !== ''): ?><p class="small muted" style="margin:0 0 8px"><?= e($codeCfg['help']) ?></p><?php endif; ?>
              <div class="code-form">
                <input type="text" name="order_code" maxlength="255" autocomplete="off" placeholder="<?= e($codeCfg['placeholder'] !== '' ? $codeCfg['placeholder'] : 'กรอก' . $codeCfg['label']) ?>">
                <button class="btn btn-primary btn-sm" type="submit" formaction="<?= BASE_URL ?>/code_confirm.php" formnovalidate>ยืนยันโค้ด</button>
              </div>
              <p class="small muted" style="margin:6px 0 0">ไม่บังคับ: มีโค้ดก็กรอกแล้วกดยืนยันเพื่อรับส่วนลด — ไม่มีโค้ดสามารถกดสั่งซื้อได้เลย</p>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php if ($fields): ?>
          <div class="option-block">
            <h4>ข้อมูลสำหรับให้บริการ</h4>
            <style>
              .gs-dyn-group { border: 1px solid #dbeafe; border-radius: 14px; padding: 12px 14px; margin-bottom: 12px; background: #f8fbff; }
              .gs-dyn-group-title { font-size: .86rem; font-weight: 800; color: #1e3a8a; margin-bottom: 10px; padding-bottom: 6px; border-bottom: 1px solid #e2e8f0; }
              .gs-dyn-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px 12px; }
              .gs-dyn-field.is-full { grid-column: 1 / -1; }
              .gs-dyn-field.is-half { grid-column: span 1; }
              .gs-dyn-field[hidden] { display: none !important; }
              .f-choice-wrap { display: flex; flex-wrap: wrap; gap: 10px; margin-top: 4px; }
              @media (max-width: 640px) { .gs-dyn-grid { grid-template-columns: 1fr; } .gs-dyn-field.is-half { grid-column: 1 / -1; } }
            </style>
            <?= render_product_dynamic_fields($fields) ?>
            <script>
            (function(){
              var form = document.getElementById('buyForm');
              if (!form) return;
              function getPkgLabel() {
                var r = form.querySelector('input[name="package_id"]:checked, input[name="variant_id"]:checked');
                if (!r) return '';
                var card = r.closest('.option-card');
                var nm = card ? card.querySelector('.option-name') : null;
                return nm ? nm.textContent.trim() : '';
              }
              function getDynVal(key) {
                if (key === '__package') return getPkgLabel();
                var els = form.querySelectorAll('[data-dyn-input="' + key.replace(/"/g, '') + '"]');
                if (!els.length) return '';
                if (els[0].type === 'radio') {
                  for (var i = 0; i < els.length; i++) if (els[i].checked) return els[i].value;
                  return '';
                }
                if (els[0].type === 'checkbox') {
                  var arr = [];
                  for (var j = 0; j < els.length; j++) if (els[j].checked) arr.push(els[j].value);
                  return arr.join(', ');
                }
                return (els[0].value || '').trim();
              }
              function applyConditions() {
                form.querySelectorAll('.gs-dyn-field[data-cond]').forEach(function(wrap) {
                  var c;
                  try { c = JSON.parse(wrap.getAttribute('data-cond') || 'null'); } catch (e) { return; }
                  if (!c || !c.enabled || !c.source) return;
                  var a = String(getDynVal(c.source)).trim().toLowerCase();
                  var e = String(c.value || '').trim().toLowerCase();
                  var m = false;
                  if (c.operator === 'equals') m = a === e;
                  else if (c.operator === 'not_equals') m = a !== e;
                  else if (c.operator === 'contains') m = e !== '' && a.indexOf(e) !== -1;
                  else if (c.operator === 'not_empty') m = a !== '';
                  else if (c.operator === 'empty') m = a === '';
                  var baseReq = wrap.getAttribute('data-base-req') === '1';
                  var vis = true, req = baseReq;
                  if (c.action === 'hide') { vis = !m; req = !m && baseReq; }
                  else if (c.action === 'require') { vis = true; req = baseReq || m; }
                  else { vis = m; req = m && baseReq; }
                  wrap.hidden = !vis;
                  wrap.querySelectorAll('input,select,textarea').forEach(function(inp) {
                    inp.disabled = !vis;
                    if (req && vis) inp.setAttribute('data-required', '');
                    else inp.removeAttribute('data-required');
                  });
                });
                /* อัปเดตช่องคำนวณราคาอัตโนมัติ (ถ้ามี) */
                var baseP = parseFloat((form.querySelector('input[name="base_price"]') || {}).value || '0') || 0;
                var selR = form.querySelector('input[name="package_id"]:checked, input[name="variant_id"]:checked');
                if (selR && selR.getAttribute('data-price')) baseP = parseFloat(selR.getAttribute('data-price')) || baseP;
                var qtyEl = form.querySelector('[data-field-type="quantity"] input, input[name="qty"]');
                var qty = qtyEl ? (parseFloat(qtyEl.value) || 1) : 1;
                form.querySelectorAll('[data-price-calc="1"]').forEach(function(box) {
                  var addon = parseFloat(box.getAttribute('data-addon') || '0') || 0;
                  var out = box.querySelector('.gs-calc-val');
                  if (out) out.textContent = '฿' + Math.max(0, (baseP + addon) * Math.max(1, qty)).toLocaleString('th-TH');
                });
              }
              form.addEventListener('change', applyConditions);
              form.addEventListener('input', applyConditions);
              applyConditions();
            })();
            </script>
          </div>
        <?php endif; ?>

        <?php
          $loggedCust = customer_user();
          $pfFirst = ''; $pfLast = ''; $pfEmail = ''; $pfPhone = '';
          if ($loggedCust) {
              require_once __DIR__ . '/includes/member_otp.php';
              $sp = member_split_name($loggedCust);
              $pfFirst = $sp['first_name'];
              $pfLast  = $sp['last_name'];
              $pfEmail = (string) ($loggedCust['email'] ?? '');
              $pfPhone = (string) ($loggedCust['phone'] ?? '');
          }
        ?>
        <div class="option-block">
          <h4>ข้อมูลผู้สั่งซื้อ<?= $loggedCust ? ' <span class="small muted" style="font-weight:600">(ดึงจากโปรไฟล์สมาชิกอัตโนมัติ)</span>' : '' ?></h4>
          <div class="field-grid">
            <label class="f-label">ชื่อ <span class="req">*</span>
              <input type="text" name="customer_first_name" required maxlength="75" value="<?= e($pfFirst) ?>" placeholder="กรอกชื่อจริง หรือชื่อเล่น">
            </label>
            <label class="f-label">นามสกุล <span class="req">*</span>
              <input type="text" name="customer_last_name" required maxlength="75" value="<?= e($pfLast) ?>" placeholder="กรอกนามสกุล">
            </label>
            <label class="f-label">อีเมล<?= in_array($prodDelivMode, ['auto_inventory', 'hybrid'], true) ? ' <span class="req">*</span>' : '' ?>
              <input type="email" name="customer_email" <?= in_array($prodDelivMode, ['auto_inventory', 'hybrid'], true) ? 'required' : '' ?> maxlength="150" value="<?= e($pfEmail) ?>" placeholder="you@email.com (ใช้รับข้อมูลสินค้า/ใบเสร็จ)">
            </label>
            <label class="f-label">เบอร์โทรศัพท์ <span class="req">*</span>
              <input type="text" name="customer_phone" required maxlength="30" inputmode="tel" value="<?= e($pfPhone) ?>" placeholder="08x-xxx-xxxx (ใช้ติดตามคำสั่งซื้อ)">
            </label>
            <label class="f-label span-2">หมายเหตุถึงร้าน (ถ้ามี)
              <textarea name="customer_note" rows="2" maxlength="500" placeholder="เช่น เวลาที่สะดวกให้ดำเนินการ"></textarea>
            </label>
          </div>
        </div>

        <div class="order-summary">
          <h4>สรุปคำสั่งซื้อ</h4>
          <div class="summary-row"><span>ราคาต่อชิ้น</span><strong id="summaryUnit"><?= money($minPrice) ?></strong></div>
          <div class="summary-row"><span>จำนวน</span><strong id="summaryQty"><?= (int) $previewQty ?></strong></div>
          <div class="summary-coupon" id="liveCouponRow"<?= ($directCoupon && $couponPreview) ? '' : ' style="display:none"' ?>>
            <span>โค้ดส่วนลด<?= $directCoupon ? ' (' . e((string) $directCoupon['code']) . ')' : '' ?></span>
            <strong id="liveCouponAmount">-<?= money($couponPreview['discount'] ?? 0) ?></strong>
          </div>
          <div class="summary-row is-total"><span>ยอดชำระ</span><strong id="liveTotal"><?= money($liveInitial) ?></strong></div>
          <div class="buy-actions">
            <button class="btn btn-purple btn-lg btn-block" type="submit" <?= $hasStock ? '' : 'disabled' ?>>
              <?= $hasStock ? 'สั่งซื้อ & ชำระเงิน' : 'สินค้าหมด' ?>
            </button>
            <button class="btn btn-outline btn-lg btn-block" type="submit" formaction="<?= BASE_URL ?>/cart_add.php" formnovalidate data-add-cart <?= $hasStock ? '' : 'disabled' ?>>
              เพิ่มลงตะกร้า
            </button>
          </div>
          <p class="summary-note">ระบบจะคำนวณราคาฝั่งเซิร์ฟเวอร์อีกครั้งก่อนสร้างคำสั่งซื้อ</p>
        </div>
      </form>

      <div class="pay-steps">
        <div class="pay-step"><b>1</b><span>กรอกข้อมูลและกดสั่งซื้อ</span></div>
        <div class="pay-step"><b>2</b><span>สแกน QR / โอนตามบัญชีที่ร้านกำหนด</span></div>
        <div class="pay-step"><b>3</b><span>แนบสลิป รอแอดมินตรวจสอบและดำเนินการ</span></div>
      </div>
    </div>
  </div>

  <?php if ($sections): ?>
    <div class="product-info">
      <?php foreach ($sections as $sec): ?>
        <?= render_product_section($sec) ?>
      <?php endforeach; ?>
    </div>
  <?php elseif (!empty($p['description'])): ?>
    <div class="product-info">
      <div class="sec-card" style="margin-top:18px">
        <h2>รายละเอียด</h2>
        <div class="muted" style="white-space:pre-line"><?= e($p['description']) ?></div>
      </div>
    </div>
  <?php endif; ?>

  <?php if ($detailImgs): ?>
    <div class="product-info">
      <div class="sec-card detail-gallery" style="margin-top:16px">
        <h2>ภาพประกอบ / ขั้นตอนการใช้งาน</h2>
        <?php foreach ($detailImgs as $d): ?>
          <figure class="detail-figure">
            <img src="<?= e(media_url($d['path'])) ?>" alt="<?= e($d['caption'] ?: $p['name']) ?>" loading="lazy">
            <?php if (!empty($d['caption'])): ?><figcaption><?= e($d['caption']) ?></figcaption><?php endif; ?>
          </figure>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <section class="section" id="reviews">
    <div class="wrap">
      <div class="section-head">
        <div>
          <h2><span class="h-ico">⭐</span> รีวิวจากลูกค้าจริง</h2>
          <p><?= $revSummary['count'] > 0
              ? 'คะแนนเฉลี่ย ' . number_format($revSummary['avg'], 1) . '/5 จาก ' . $revSummary['count'] . ' รีวิว (เฉพาะออเดอร์ที่ชำระเงินแล้ว)'
              : 'ยังไม่มีรีวิว — ลูกค้าที่ชำระเงินแล้วสามารถเขียนรีวิวได้ด้านล่าง' ?></p>
        </div>
      </div>
      <?php if ($revSummary['count'] > 0): ?>
        <div class="rev-avg">
          <span class="rev-stars"><?= e(review_stars($revSummary['avg'])) ?></span>
          <strong><?= number_format($revSummary['avg'], 1) ?></strong>
          <span class="muted small">/5 · <?= $revSummary['count'] ?> รีวิว</span>
        </div>
      <?php endif; ?>
      <div class="rev-list">
        <?php foreach ($revList as $rv): ?>
          <div class="rev-item">
            <div class="rev-head">
              <span class="rev-stars"><?= e(review_stars((float) $rv['rating'])) ?></span>
              <strong><?= e(mask_customer_name((string) $rv['customer_name'])) ?></strong>
              <span class="chip">ซื้อจริง</span>
              <span class="muted small"><?= e(date('d/m/Y', strtotime((string) $rv['created_at']))) ?></span>
            </div>
            <p><?= nl2br(e((string) $rv['content'])) ?></p>
            <?php if (!empty($rv['image'])): ?>
              <a href="<?= e(media_url((string) $rv['image'])) ?>" target="_blank" rel="noopener">
                <img class="rev-img" src="<?= e(media_url((string) $rv['image'])) ?>" alt="รีวิวคำสั่งซื้อ <?= e((string) $rv['order_no']) ?>" loading="lazy">
              </a>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
        <?php if (!$revList): ?>
          <div class="empty-box"><p>ยังไม่มีรีวิวที่เผยแพร่สำหรับสินค้านี้</p></div>
        <?php endif; ?>
      </div>
      <div class="panel rev-form">
        <h3 style="font-size:1.05rem;color:var(--navy)">เขียนรีวิวของคุณ</h3>
        <p class="muted small" style="margin:4px 0 12px">เฉพาะลูกค้าที่สั่งซื้อและชำระเงินสินค้านี้แล้ว — รีวิวจะเผยแพร่หลังแอดมินตรวจสอบ</p>
        <form method="post" action="<?= BASE_URL ?>/review_add.php" enctype="multipart/form-data" class="rev-form-grid">
          <?= csrf_field() ?>
          <input type="hidden" name="slug" value="<?= e((string) $p['slug']) ?>">
          <label class="f-label">เลขที่คำสั่งซื้อ<input type="text" name="order_no" required placeholder="ORD-YYYYMMDD-XXXX"></label>
          <label class="f-label">เบอร์โทรที่ใช้สั่งซื้อ<input type="text" name="phone" required inputmode="tel" placeholder="08x-xxx-xxxx"></label>
          <label class="f-label">ชื่อที่แสดง<input type="text" name="customer_name" required maxlength="60" placeholder="แสดงแบบย่อ เช่น ช***"></label>
          <label class="f-label">คะแนน
            <select name="rating" required>
              <?php for ($s = 5; $s >= 1; $s--): ?>
                <option value="<?= $s ?>"><?= str_repeat('★', $s) ?> (<?= $s ?> ดาว)</option>
              <?php endfor; ?>
            </select>
          </label>
          <label class="f-label" style="grid-column:1/-1">รีวิว<textarea name="content" rows="3" required maxlength="2000" placeholder="บอกเล่าประสบการณ์การใช้งาน..."></textarea></label>
          <label class="f-label">รูปภาพ (ไม่บังคับ)<input type="file" name="image" accept="image/*"></label>
          <div style="align-self:end"><button class="btn btn-primary" type="submit">ส่งรีวิว</button></div>
        </form>
      </div>
    </div>
  </section>

  <?php if ($related): ?>
    <section class="section">
      <div class="section-head">
        <div><h2><span class="h-ico">🎮</span> บริการใกล้เคียง</h2><p>สินค้าในหมวดเดียวกันที่คุณอาจสนใจ</p></div>
      </div>
      <div class="product-grid">
        <?php $cardRank = 0; foreach ($related as $rp): $cardCat = (string) ($rp['category_name'] ?? ''); $p = $rp; include __DIR__ . '/includes/product_card.php'; endforeach; ?>
      </div>
    </section>
  <?php endif; ?>
</div>

<script>
(function () {
  var form = document.getElementById('buyForm');
  if (!form) return;
  var totalEl = document.getElementById('liveTotal');
  var unitEl = document.getElementById('unitPriceText');
  var sumUnit = document.getElementById('summaryUnit');
  var sumQty = document.getElementById('summaryQty');
  var couponRow = document.getElementById('liveCouponRow');
  var couponEl = document.getElementById('liveCouponAmount');
  var coupon = <?= json_encode($couponJs, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?>;
  var base = parseFloat(form.querySelector('input[name=base_price]').value || '0');
  var qtyEl = document.getElementById('qtyInput');
  var itemId = <?= json_encode((string) $p['id']) ?>;
  var itemName = <?= json_encode((string) $p['name'], JSON_UNESCAPED_UNICODE) ?>;
  function fmt(n) {
    n = Math.round((n + Number.EPSILON) * 100) / 100;
    var dec = Math.abs(n - Math.round(n)) < 0.005 ? 0 : 2;
    return '฿' + n.toLocaleString('th-TH', { minimumFractionDigits: dec, maximumFractionDigits: dec });
  }
  function currentUnit() {
    var checked = form.querySelector('input[name=package_id]:checked, input[name=variant_id]:checked');
    return checked ? parseFloat(checked.getAttribute('data-price') || '0') : base;
  }
  function couponDiscount(subtotal) {
    if (!coupon || !coupon.applies) return 0;
    if (coupon.min > 0 && subtotal < coupon.min) return 0;
    var d = coupon.type === 'percent' ? subtotal * coupon.value / 100 : coupon.value;
    if (coupon.max) d = Math.min(d, coupon.max);
    return Math.max(0, Math.min(d, subtotal));
  }
  function recalc() {
    var unit = currentUnit();
    var qty = Math.max(1, parseInt((qtyEl && qtyEl.value) || '1', 10) || 1);
    var subtotal = unit * qty;
    var cut = couponDiscount(subtotal);
    if (unitEl) unitEl.textContent = fmt(unit);
    if (sumUnit) sumUnit.textContent = fmt(unit);
    if (sumQty) sumQty.textContent = String(qty);
    if (totalEl) totalEl.textContent = fmt(Math.max(0, subtotal - cut));
    if (couponEl) {
      couponEl.textContent = cut > 0 ? '-' + fmt(cut) : '';
      if (couponRow) couponRow.style.display = cut > 0 ? '' : 'none';
    }
  }
  var mainImg = document.getElementById('mainImage');
  var defaultMain = mainImg ? mainImg.src : '';
  function syncOptionImage() {
    if (!mainImg) return;
    var checked = form.querySelector('input[name=package_id]:checked, input[name=variant_id]:checked');
    var img = checked ? checked.getAttribute('data-image') : '';
    mainImg.src = img || defaultMain;
    document.querySelectorAll('.gallery-thumbs img').forEach(function (x) {
      x.classList.toggle('is-active', !!img && x.getAttribute('data-main') === img);
    });
  }
  form.querySelectorAll('input[name=package_id], input[name=variant_id], #qtyInput').forEach(function (el) {
    el.addEventListener('change', function () { recalc(); });
    el.addEventListener('input', recalc);
  });
  form.querySelectorAll('input[name=package_id], input[name=variant_id]').forEach(function (el) {
    el.addEventListener('change', syncOptionImage);
  });
  document.querySelectorAll('.gallery-thumbs img').forEach(function (t) {
    t.addEventListener('click', function () { defaultMain = t.getAttribute('data-main'); });
  });
  recalc();

  document.querySelectorAll('.gallery-thumbs img').forEach(function (t) {
    t.addEventListener('click', function () {
      document.getElementById('mainImage').src = t.getAttribute('data-main');
      document.querySelectorAll('.gallery-thumbs img').forEach(function (x) { x.classList.remove('is-active'); });
      t.classList.add('is-active');
    });
  });

  form.addEventListener('submit', function (ev) {
    if (ev.submitter && (ev.submitter.hasAttribute('data-add-cart') || ev.submitter.hasAttribute('data-skip-validate'))) { return; }
    var missing = null;
    form.querySelectorAll('[data-required]').forEach(function (el) {
      if (el.type === 'radio') {
        if (!form.querySelectorAll('input[name="' + el.name + '"]:checked').length) { missing = el; }
      } else if (el.type === 'checkbox') {
        if (!form.querySelectorAll('input[name="' + el.name + '"]:checked').length) { missing = el; }
      } else if (!String(el.value).trim()) {
        missing = el;
      }
    });
    if (missing) {
      ev.preventDefault();
      missing.focus();
      alert('กรุณากรอกข้อมูลให้ครบถ้วน');
    } else if (typeof gtag === 'function') {
      var value = parseFloat(String(totalEl ? totalEl.textContent : '0').replace(/[^\d.]/g, '')) || 0;
      gtag('event', 'begin_checkout', {
        currency: 'THB',
        value: value,
        items: [{ item_id: itemId, item_name: itemName }]
      });
    }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
