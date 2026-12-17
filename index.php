<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$q = trim((string) ($_GET['q'] ?? ''));
$isSearch = $q !== '';

$heroList = $isSearch ? [] : active_banners('hero');
$hero = $heroList[0] ?? null;
$middle = active_banners('middle')[0] ?? null;

$allCats = active_categories();
$catById = [];
foreach ($allCats as $c) {
    $catById[(int) $c['id']] = $c;
}

$productCount = (int) $pdo->query("SELECT COUNT(*) FROM products WHERE status = 'published' AND deleted_at IS NULL")->fetchColumn();
$categoryCount = count($allCats);

$searchResults = [];
$featured = [];
$newest = [];
$bestSellers = [];
$flash = [];
$flashEnd = null;
$catCounts = [];
$newsPreview = [];

if ($isSearch) {
    $sSort = (string) ($_GET['sort'] ?? '');
    if (!in_array($sSort, ['popular', 'price_asc', 'price_desc', 'newest'], true)) {
        $sSort = '';
    }
    $sMin = isset($_GET['min']) && $_GET['min'] !== '' ? max(0.0, (float) $_GET['min']) : null;
    $sMax = isset($_GET['max']) && $_GET['max'] !== '' ? max(0.0, (float) $_GET['max']) : null;
    if ($sMin !== null && $sMax !== null && $sMin > $sMax) {
        [$sMin, $sMax] = [$sMax, $sMin];
    }
    $sCat = (int) ($_GET['cat'] ?? 0);
    $sCatIds = [];
    if ($sCat > 0) {
        $sCatIds = [$sCat];
        foreach ($allCats as $c) {
            if ((int) $c['parent_id'] === $sCat) {
                $sCatIds[] = (int) $c['id'];
            }
        }
    }
    $sql = "SELECT p.*, c.name AS category_name, COALESCE(sold.qty, 0) AS sold_qty
            FROM products p
            LEFT JOIN categories c ON c.id = p.category_id
            LEFT JOIN (SELECT oi.product_id, SUM(oi.qty) AS qty FROM order_items oi
                       JOIN orders o ON o.id = oi.order_id
                       WHERE o.status <> 'cancelled' GROUP BY oi.product_id) sold ON sold.product_id = p.id
            WHERE p.status = 'published' AND (p.name LIKE ? OR p.short_desc LIKE ? OR p.description LIKE ? OR p.code LIKE ?)";
    $like = '%' . $q . '%';
    $sArgs = [$like, $like, $like, $like];
    if ($sCatIds) {
        $sql .= ' AND p.category_id IN (' . implode(',', array_fill(0, count($sCatIds), '?')) . ')';
        $sArgs = array_merge($sArgs, $sCatIds);
    }
    $st = $pdo->prepare($sql);
    $st->execute($sArgs);
    $searchResults = $st->fetchAll();
    $searchPriceMap = product_min_prices($searchResults);
    if ($sMin !== null || $sMax !== null) {
        $searchResults = array_values(array_filter($searchResults, function ($p) use ($searchPriceMap, $sMin, $sMax) {
            $price = $searchPriceMap[(int) $p['id']] ?? 0.0;
            if ($sMin !== null && $price < $sMin) {
                return false;
            }
            if ($sMax !== null && $price > $sMax) {
                return false;
            }
            return true;
        }));
    }
    if ($sSort === 'popular') {
        usort($searchResults, fn ($a, $b) => ((int) $b['sold_qty']) <=> ((int) $a['sold_qty'])
            ?: ((int) $a['sort_order'] <=> (int) $b['sort_order']) ?: ((int) $b['id'] <=> (int) $a['id']));
    } elseif ($sSort === 'price_asc') {
        usort($searchResults, fn ($a, $b) => ($searchPriceMap[(int) $a['id']] ?? 0) <=> ($searchPriceMap[(int) $b['id']] ?? 0));
    } elseif ($sSort === 'price_desc') {
        usort($searchResults, fn ($a, $b) => ($searchPriceMap[(int) $b['id']] ?? 0) <=> ($searchPriceMap[(int) $a['id']] ?? 0));
    } elseif ($sSort === 'newest') {
        usort($searchResults, fn ($a, $b) => strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? '')) ?: ((int) $b['id'] <=> (int) $a['id']));
    }
    $searchResults = array_slice($searchResults, 0, 60);
    $searchHasFilter = $sSort !== '' || $sMin !== null || $sMax !== null || $sCat > 0;
} else {
    $featured = $pdo->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
                             WHERE p.status = 'published' AND p.is_featured = 1 ORDER BY p.sort_order, p.id DESC LIMIT 8")->fetchAll();
    $newest = $pdo->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
                           WHERE p.status = 'published' ORDER BY p.published_at DESC, p.id DESC LIMIT 8")->fetchAll();
    $bestSellers = $pdo->query("SELECT p.*, c.name AS category_name, SUM(oi.qty) AS sold_qty
                                FROM order_items oi
                                JOIN orders o ON o.id = oi.order_id
                                JOIN products p ON p.id = oi.product_id
                                LEFT JOIN categories c ON c.id = p.category_id
                                WHERE p.status = 'published' AND o.status <> 'cancelled'
                                GROUP BY p.id
                                HAVING sold_qty > 0
                                ORDER BY sold_qty DESC, p.sort_order, p.id DESC LIMIT 8")->fetchAll();

    $flash = $pdo->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
                          WHERE p.status = 'published' AND p.pricing_type = 'fixed'
                            AND p.promo_price IS NOT NULL AND p.promo_price > 0
                            AND (p.promo_start IS NULL OR p.promo_start <= NOW())
                            AND (p.promo_end IS NULL OR p.promo_end >= NOW())
                          ORDER BY (p.promo_price / NULLIF(p.unit_price, 0)) ASC, p.sort_order, p.id DESC LIMIT 4")->fetchAll();
    foreach ($flash as $fp) {
        if (!empty($fp['promo_end'])) {
            $ts = strtotime((string) $fp['promo_end']);
            if ($ts !== false && ($flashEnd === null || $ts < $flashEnd)) {
                $flashEnd = $ts;
            }
        }
    }

    foreach ($pdo->query("SELECT category_id, COUNT(*) AS c FROM products WHERE status = 'published' GROUP BY category_id") as $row) {
        $catCounts[(int) $row['category_id']] = (int) $row['c'];
    }
    try {
        $newsPreview = $pdo->query("SELECT a.*, nc.name AS cat_name FROM news_articles a
                                    LEFT JOIN news_categories nc ON nc.id = a.category_id
                                    WHERE a.status = 'published' AND (a.published_at IS NULL OR a.published_at <= NOW())
                                    ORDER BY a.is_featured DESC, a.published_at DESC, a.id DESC LIMIT 3")->fetchAll();
    } catch (Throwable) {
        $newsPreview = [];
    }

    $recentDone = $pdo->query("SELECT o.order_no, o.customer_name, o.created_at,
                                (SELECT GROUP_CONCAT(oi.product_name ORDER BY oi.id SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items
                               FROM orders o
                               WHERE o.status = 'completed'
                               ORDER BY o.id DESC LIMIT 6")->fetchAll();
}

$pay = payment_settings_row();
$bestSellersFallback = false;
if (!$bestSellers && !$isSearch) {
    $bestSellersFallback = true;
    $bestSellers = $pdo->query("SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
                                WHERE p.status = 'published' AND p.is_featured = 0
                                ORDER BY p.published_at DESC, p.id DESC LIMIT 4")->fetchAll();
}
$roots = array_values(array_filter($allCats, fn ($c) => (int) $c['parent_id'] === 0));
$childrenOf = category_tree($allCats);
$rootCount = static function (array $r) use ($catCounts, $childrenOf): int {
    $n = $catCounts[(int) $r['id']] ?? 0;
    foreach ($childrenOf[(int) $r['id']] ?? [] as $ch) {
        $n += $catCounts[(int) $ch['id']] ?? 0;
    }
    return $n;
};

$pageTitle = $isSearch ? 'ค้นหา: ' . $q : site_name() . ' — ' . setting('tagline');
$metaTitle = $isSearch ? 'ค้นหา "' . $q . '" - ' . site_name() : setting('meta_title', site_name());
$metaDesc = setting('meta_description', setting('site_description'));
$canonical = BASE_URL . '/';
$robots = $isSearch ? 'noindex,follow' : 'index,follow';
$ogImage = ($hero && !empty($hero['image'])) ? media_url($hero['image']) : BASE_URL . '/assets/placeholder.svg';

require __DIR__ . '/includes/header.php';
?>
<?php if (!$isSearch): ?>
<?php
/* เนื้อหา 1 สไลด์ ใช้ร่วมกันทั้งเคสแบนเนอร์เดียว (คงหน้าตาเดิม) และสไลเดอร์ */
$renderHeroBody = function (?array $b) use ($productCount, $categoryCount): void {
    ?>
    <?php
    $isTenantView = defined('TENANT_MODE') && TENANT_MODE;
    $customHeroTitle = trim(setting('hero_title', ''));
    $defaultHeroTitle = $customHeroTitle !== ''
        ? $customHeroTitle
        : ($isTenantView ? ('ยินดีต้อนรับสู่ ' . site_name()) : 'เติมเกม & บริการโซเชียล ครบ จบในที่เดียว');
    $defaultHeroDesc = $isTenantView
        ? setting('site_description', 'ร้านค้าออนไลน์พร้อมระบบสั่งซื้อ ตรวจสอบสลิป และแชทดูแลลูกค้าอัตโนมัติ')
        : setting('site_description', 'บริการเติมเกมและบริการดิจิทัล ราคาดี ตรวจสอบสลิปไว ให้บริการตลอด 24 ชั่วโมง');
    ?>
    <div class="hero-copy">
      <span class="hero-kicker"><?= e(setting('tagline')) ?></span>
      <h1><?= e($b['title'] ?? $defaultHeroTitle) ?></h1>
      <p><?= e($b['subtitle'] ?? $defaultHeroDesc) ?></p>
      <div class="hero-actions">
        <a class="btn btn-purple btn-lg" href="#categories">เลือกซื้อเลย →</a>
        <a class="btn btn-outline btn-lg" href="<?= BASE_URL ?>/track.php">ติดตามคำสั่งซื้อ</a>
      </div>
      <div class="hero-stats">
        <div class="hero-stat"><strong><?= $productCount ?>+</strong><span>สินค้าพร้อมขาย</span></div>
        <div class="hero-stat"><strong><?= $categoryCount ?></strong><span>หมวดหมู่สินค้า</span></div>
        <div class="hero-stat"><strong>24/7</strong><span>ระบบสั่งซื้ออัตโนมัติ</span></div>
      </div>
    </div>
    <div class="hero-art">
      <?php if ($b && !empty($b['image'])): ?>
        <?php if (!empty($b['link'])): ?><a href="<?= e($b['link']) ?>"><?php endif; ?>
        <div class="hero-art-card"><img src="<?= e(media_url($b['image'])) ?>" alt="<?= e($b['title']) ?>"></div>
        <?php if (!empty($b['link'])): ?></a><?php endif; ?>
        <div class="hero-float"><span class="dot"></span> ตรวจสลิปไว · <span>บริการด้วยใจ</span></div>
      <?php else: ?>
        <div class="hero-deco">
          <div class="hero-deco-grid">
            <?php if ($isTenantView): ?>
              <span>🛍️</span><span>✨</span><span>🧾</span><span>💬</span>
            <?php else: ?>
              <span>🎮</span><span>💎</span><span>📱</span><span>🎨</span>
            <?php endif; ?>
          </div>
          <strong><?= $isTenantView ? e(site_name()) : 'บริการครบ จบในที่เดียว' ?></strong>
          <span class="muted-light"><?= $isTenantView ? e(setting('tagline', 'ร้านค้าออนไลน์ของคุณ')) : 'เติมเกม · โซเชียล · ดีไซน์' ?></span>
        </div>
        <div class="hero-float"><span class="dot"></span> ตรวจสลิปไว · <span>บริการด้วยใจ</span></div>
      <?php endif; ?>
    </div>
    <?php
};
?>
<?php
require_once __DIR__ . '/includes/bg_studio.php';
$bgStudioHeroCfg = bg_studio_active_config($pdo, 'home_hero');
?>
<?php if (count($heroList) > 1): ?>
<section class="hero" id="gsHeroSection">
  <div class="wrap hero-slicer" id="heroSlider" data-hero-slider data-interval="6000">
    <div class="hero-viewport">
      <div class="hero-track">
        <?php foreach ($heroList as $i => $hb): ?>
        <div class="hero-slide hero-pane<?= $i === 0 ? ' is-active' : '' ?>" data-hero-slide="<?= $i ?>"<?= $i === 0 ? '' : ' aria-hidden="true"' ?>>
          <?php $renderHeroBody($hb); ?>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <button class="hero-nav is-prev" type="button" data-hero-prev aria-label="แบนเนอร์ก่อนหน้า">‹</button>
    <button class="hero-nav is-next" type="button" data-hero-next aria-label="แบนเนอร์ถัดไป">›</button>
    <div class="hero-dots" data-hero-dots>
      <?php foreach ($heroList as $i => $hb): ?>
      <button type="button" class="<?= $i === 0 ? 'is-active' : '' ?>" data-hero-dot="<?= $i ?>" aria-label="แบนเนอร์ <?= $i + 1 ?>"></button>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<script src="<?= BASE_URL ?>/assets/hero-slider.js?v=1" defer></script>
<?php else: ?>
<section class="hero" id="gsHeroSection">
  <div class="wrap hero-slide">
    <?php $renderHeroBody($hero); ?>
  </div>
</section>
<?php endif; ?>
<?php if ($bgStudioHeroCfg !== null): ?>
<script src="<?= BASE_URL ?>/assets/bg-studio-engine.js?v=27"></script>
<script>
(function(){
  var host = document.getElementById('gsHeroSection');
  if (host && window.GSBgStudio) {
    window.__gsHeroBgStudio = window.GSBgStudio.mount(
      host,
      <?= json_encode($bgStudioHeroCfg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
      { baseUrl: <?= json_encode(BASE_URL, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?> }
    );
  }
})();
</script>
<?php endif; ?>

<div class="wrap">
  <div class="trust-strip">
    <div class="trust-item">
      <div class="trust-ico">⚡</div>
      <div><strong>รวดเร็ว</strong><span>ราคาและฟอร์มคำนวณอัตโนมัติ</span></div>
    </div>
    <div class="trust-item">
      <div class="trust-ico">🔒</div>
      <div><strong>ปลอดภัย</strong><span>โอนเข้าบัญชีร้านค้าโดยตรง</span></div>
    </div>
    <div class="trust-item">
      <div class="trust-ico">🧾</div>
      <div><strong>ตรวจสลิปไว</strong><span>แอดมินยืนยันทุกคำสั่งซื้อ</span></div>
    </div>
    <div class="trust-item">
      <div class="trust-ico">🎧</div>
      <div><strong>ดูแลตลอด</strong><span>ติดตามสถานะได้ทุกขั้นตอน</span></div>
    </div>
  </div>
</div>

<section class="section" id="categories">
  <div class="wrap">
    <div class="section-head">
      <div>
        <h2><span class="h-ico">🎮</span> หมวดหมู่แนะนำ</h2>
        <p>เลือกหมวดหมู่ที่ต้องการ — ข้อมูลทั้งหมดจัดการจากหลังร้าน</p>
      </div>
      <a class="section-link" href="<?= BASE_URL ?>/index.php#newest">ดูสินค้าทั้งหมด →</a>
    </div>
    <div class="cat-grid">
      <?php foreach ($roots as $r): $cnt = $rootCount($r); ?>
        <a class="cat-card" href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($r['slug'])) ?>">
          <div class="cat-media">
            <?php if (!empty($r['image'])): ?>
              <img src="<?= e(media_url($r['image'])) ?>" alt="<?= e($r['name']) ?>" loading="lazy">
            <?php else: ?>
              <span><?= e($r['icon'] ?: '🎮') ?></span>
            <?php endif; ?>
          </div>
          <div class="cat-body">
            <h3><?= e($r['name']) ?></h3>
            <p><?= $cnt > 0 ? $cnt . ' บริการ' : 'ยังไม่มีสินค้า' ?><?= trim((string) ($r['description'] ?? '')) !== '' ? ' · ' . e(short_text((string) $r['description'], 56)) : '' ?></p>
            <div class="cat-children">
              <?php foreach (array_slice($childrenOf[(int) $r['id']] ?? [], 0, 4) as $ch): ?>
                <span class="chip"><?= e($ch['name']) ?></span>
              <?php endforeach; ?>
              <?php if (count($childrenOf[(int) $r['id']] ?? []) > 4): ?><span class="chip">+<?= count($childrenOf[(int) $r['id']]) - 4 ?></span><?php endif; ?>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
      <?php if (!defined('TENANT_MODE') || !TENANT_MODE): ?>
      <a class="cat-card" href="<?= BASE_URL ?>/rental.php" style="border-color:rgba(37,99,235,.45);box-shadow:0 8px 24px rgba(37,99,235,.14)">
        <div class="cat-media" style="background:linear-gradient(135deg,#0f172a,#1d4ed8 60%,#0284c7);color:#fff">
          <span>🌐</span>
        </div>
        <div class="cat-body">
          <h3>เช่าเว็บไซต์</h3>
          <p>เปิดร้านเติมเกมของคุณเอง แยกหน้าร้าน-หลังร้าน และลิงก์เฉพาะร้านครบ 12 ระบบ</p>
          <div class="cat-children">
            <span class="chip">หน้าร้าน + หลังร้าน</span>
            <span class="chip">URL แยกร้าน</span>
            <span class="chip">พร้อมใช้งาน</span>
          </div>
        </div>
      </a>
      <?php endif; ?>
      <?php if (!$roots): ?>
        <div class="empty-box">ยังไม่มีหมวดหมู่ — เพิ่มได้ที่หลังร้าน &gt; หมวดหมู่</div>
      <?php endif; ?>
    </div>
  </div>
</section>

<?php if ($flash): ?>
<section class="flash-band" id="flash">
  <div class="wrap">
    <div class="flash-head">
      <div class="flash-title">
        <span class="flash-badge">⚡ FLASH SALE</span>
        <div>
          <h2>ลดพิเศษเฉพาะช่วงนี้</h2>
          <p>ราคาพิเศษแบบจำกัดเวลา — รีบเลือกก่อนหมดโปร</p>
        </div>
      </div>
      <?php if ($flashEnd !== null): ?>
        <div class="countdown" data-countdown="<?= (int) $flashEnd ?>">
          <div class="cd-cell"><b data-cd="h">00</b><span>ชม.</span></div>
          <div class="cd-cell"><b data-cd="m">00</b><span>นาที</span></div>
          <div class="cd-cell"><b data-cd="s">00</b><span>วินาที</span></div>
        </div>
      <?php endif; ?>
    </div>
    <div class="product-grid">
      <?php $cardRank = 0; foreach ($flash as $p): $cardCat = (string) ($p['category_name'] ?? ''); include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($featured): ?>
<section class="section">
  <div class="wrap">
    <div class="section-head">
      <div><h2><span class="h-ico">⭐</span> บริการแนะนำ</h2><p>คัดเลือกจากสินค้าที่ตั้งเป็น "แนะนำ" ในหลังร้าน</p></div>
      <a class="section-link" href="#newest">ดูทั้งหมด →</a>
    </div>
    <div class="product-grid">
      <?php $cardRank = 0; foreach ($featured as $p): $cardCat = (string) ($p['category_name'] ?? ''); include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($middle && !empty($middle['image'])): ?>
<section class="section tight">
  <div class="wrap">
    <a class="mid-banner" href="<?= e($middle['link'] ?: BASE_URL . '/index.php') ?>">
      <img src="<?= e(media_url($middle['image'])) ?>" alt="<?= e($middle['title']) ?>">
    </a>
  </div>
</section>
<?php endif; ?>

<?php if ($bestSellers): ?>
<section class="section soft" id="bestsellers">
  <div class="wrap">
    <div class="section-head">
      <div><h2><span class="h-ico">🔥</span> <?= $bestSellersFallback ? 'บริการยอดนิยม' : 'บริการขายดี' ?></h2><p><?= $bestSellersFallback ? 'คัดสรรบริการที่ได้รับความสนใจจากลูกค้า — อันดับจริงจะแสดงเมื่อมียอดสั่งซื้อ' : 'จัดอันดับจากยอดสั่งซื้อจริง (ไม่นับออเดอร์ที่ยกเลิก)' ?></p></div>
      <a class="section-link" href="#newest">ดูทั้งหมด →</a>
    </div>
    <div class="product-grid">
      <?php foreach ($bestSellers as $i => $p): $cardRank = $bestSellersFallback ? 0 : $i + 1; $cardCat = (string) ($p['category_name'] ?? ''); include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section" id="newest">
  <div class="wrap">
    <div class="section-head">
      <div><h2><span class="h-ico">🆕</span> บริการล่าสุด</h2><p>อัปเดตอัตโนมัติเมื่อเจ้าของร้านเผยแพร่สินค้าใหม่</p></div>
    </div>
    <?php if (!$newest): ?>
      <div class="empty-box">ยังไม่มีสินค้าที่เผยแพร่ — เพิ่มได้ที่หลังร้าน &gt; สินค้า/บริการ</div>
    <?php else: ?>
      <div class="product-grid">
        <?php $cardRank = 0; foreach ($newest as $p): $cardCat = (string) ($p['category_name'] ?? ''); include __DIR__ . '/includes/product_card.php'; endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>

<?php if (!$customer): ?>
<section class="section tight">
  <div class="wrap">
    <div class="member-promo">
      <div><strong>กลับมาซื้อครั้งหน้าได้ง่ายขึ้น</strong><p>สมัครสมาชิกเพื่อเชื่อมออเดอร์ ดูสถานะ และรับแจ้งเตือนในบัญชี — สมัครหรือไม่สมัครก็เลือกซื้อได้เหมือนเดิม</p></div>
      <div class="member-promo-actions"><a class="btn btn-primary" href="<?= BASE_URL ?>/register.php">สมัครสมาชิก</a><a class="btn btn-outline" href="<?= BASE_URL ?>/login.php">เข้าสู่ระบบ</a><a class="member-guest-link" href="#categories">ซื้อแบบ Guest</a></div>
    </div>
  </div>
</section>
<?php endif; ?>

<?php if ($newsPreview): ?>
<section class="section soft" id="news">
  <div class="wrap">
    <div class="section-head">
      <div><h2><span class="h-ico">📰</span> ข่าวสารและโปรโมชั่น</h2><p>บทความ วิธีใช้งาน และประกาศล่าสุดจากร้าน</p></div>
      <a class="section-link" href="<?= BASE_URL ?>/news.php">ดูบทความทั้งหมด →</a>
    </div>
    <div class="news-grid">
      <?php foreach ($newsPreview as $a): ?>
        <a class="news-card" href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $a['slug'])) ?>">
          <div class="news-cover">
            <?php if (!empty($a['cover'])): ?>
              <img src="<?= e(media_url($a['cover'])) ?>" alt="<?= e($a['title']) ?>" loading="lazy">
            <?php else: ?>
              <div class="news-ph">📰</div>
            <?php endif; ?>
            <?php if (!empty($a['cat_name'])): ?><span class="news-cat"><?= e($a['cat_name']) ?></span><?php endif; ?>
          </div>
          <div class="news-body">
            <h3><?= e($a['title']) ?></h3>
            <?php if (!empty($a['excerpt'])): ?><p><?= e(short_text((string) $a['excerpt'], 100)) ?></p><?php endif; ?>
            <div class="news-meta">
              <span>📅 <?= e(thai_date((string) ($a['published_at'] ?: $a['created_at']))) ?></span>
              <span>👁 <?= e(view_count((int) $a['views'])) ?></span>
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="wrap">
    <div class="pay-panel">
      <div>
        <h2>ชำระเงินง่าย ปลอดภัยทุกออเดอร์</h2>
        <p class="muted">โอนเงินผ่านบัญชีร้านค้า หรือสแกน QR แล้วแนบสลิป — แอดมินตรวจสอบและดำเนินการให้อย่างรวดเร็ว</p>
        <div class="pay-methods">
          <?php if ($pay): ?>
            <span class="pay-method"><span class="pm-ico">🏦</span> <?= e($pay['bank_name']) ?></span>
          <?php endif; ?>
          <span class="pay-method"><span class="pm-ico">📱</span> พร้อมเพย์ / QR</span>
          <span class="pay-method"><span class="pm-ico">🧾</span> แนบสลิปยืนยัน</span>
          <span class="pay-method"><span class="pm-ico">🔎</span> แอดมินตรวจสอบ</span>
        </div>
        <ul class="pay-features">
          <?php if ($pay && $pay['account_no'] !== ''): ?>
            <li>เลขบัญชี <?= e($pay['account_no']) ?> · <?= e($pay['account_name']) ?></li>
          <?php endif; ?>
          <li>บันทึกคำสั่งซื้ออัตโนมัติ พร้อมเลขติดตามสถานะ</li>
          <li>ติดตามคำสั่งซื้อได้ทุกขั้นตอนด้วยเลขคำสั่งซื้อ</li>
          <li>สอบถามได้ที่ <?= e(setting('contact_phone')) ?><?= setting('contact_line') ? ' · LINE ' . e(setting('contact_line')) : '' ?></li>
        </ul>
      </div>
      <div class="pay-qr">
        <?php if ($pay && !empty($pay['qr_image'])): ?>
          <img src="<?= e(media_url($pay['qr_image'])) ?>" alt="QR ชำระเงิน">
        <?php else: ?>
          <div class="qr-placeholder">📷</div>
        <?php endif; ?>
        <strong>สแกนเพื่อชำระเงิน</strong>
        <?php if ($pay): ?>
          <span class="small muted"><?= e($pay['bank_name']) ?> · <?= e($pay['account_no']) ?></span>
        <?php endif; ?>
      </div>
    </div>
  </div>
</section>

<?php if (!empty($recentDone)): ?>
<section class="section tight" id="recent-orders">
  <div class="wrap">
    <div class="section-head">
      <h2>✅ ออเดอร์ที่เสร็จสิ้นล่าสุด</h2>
      <span class="muted small">ข้อมูลจริงจากระบบ · ซ่อนชื่อลูกค้าบางส่วน</span>
    </div>
    <div class="done-grid">
      <?php foreach ($recentDone as $rd): ?>
      <div class="done-card">
        <div class="done-top">
          <strong><?= e(mask_customer_name((string) $rd['customer_name'])) ?></strong>
          <span class="chip chip-ok">เสร็จสิ้น</span>
        </div>
        <p class="done-items"><?= e(short_text((string) ($rd['items'] ?? ''), 60)) ?></p>
        <span class="small muted"><?= e(date('d/m/Y H:i', strtotime((string) $rd['created_at']))) ?></span>
      </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section soft" id="support">
  <div class="wrap">
    <div class="section-head">
      <h2>🎧 ศูนย์ช่วยเหลือลูกค้า</h2>
      <a class="section-link" href="<?= BASE_URL ?>/support.php">ดูทั้งหมด →</a>
    </div>
    <div class="sup-grid">
      <a class="sup-card" href="<?= BASE_URL ?>/track.php">
        <span class="sup-ico">🔎</span>
        <strong>ติดตามคำสั่งซื้อ</strong>
        <span class="small muted">เช็กสถานะออเดอร์และสลิปได้ด้วยเลขคำสั่งซื้อ</span>
      </a>
      <a class="sup-card" href="<?= BASE_URL ?>/page.php?slug=how-to">
        <span class="sup-ico">📘</span>
        <strong>วิธีใช้งาน</strong>
        <span class="small muted">ขั้นตอนสั่งสินค้า ชำระเงิน และแนบสลิป</span>
      </a>
      <a class="sup-card" href="<?= BASE_URL ?>/account.php">
        <span class="sup-ico">👤</span>
        <strong>บัญชีของฉัน</strong>
        <span class="small muted">ดูประวัติออเดอร์และคูปองของคุณ</span>
      </a>
      <a class="sup-card" href="<?= setting('contact_line') ? 'https://line.me/ti/p/~' . str_replace('@', '', setting('contact_line')) : BASE_URL . '/support.php' ?>">
        <span class="sup-ico">💬</span>
        <strong>แชทหาแอดมิน</strong>
        <span class="small muted">LINE <?= e(setting('contact_line', '-')) ?> · โทร <?= e(setting('contact_phone', '-')) ?></span>
      </a>
    </div>
  </div>
</section>

<script>
(function () {
  document.querySelectorAll('[data-countdown]').forEach(function (el) {
    var end = parseInt(el.getAttribute('data-countdown'), 10);
    if (!end) { return; }
    var hEl = el.querySelector('[data-cd="h"]');
    var mEl = el.querySelector('[data-cd="m"]');
    var sEl = el.querySelector('[data-cd="s"]');
    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function tick() {
      var left = end - Math.floor(Date.now() / 1000);
      if (left < 0) { left = 0; }
      if (hEl) { hEl.textContent = pad(Math.floor(left / 3600)); }
      if (mEl) { mEl.textContent = pad(Math.floor(left % 3600 / 60)); }
      if (sEl) { sEl.textContent = pad(left % 60); }
    }
    tick();
    setInterval(tick, 1000);
  });
})();
</script>

<?php else: ?>
<section class="search-head">
  <div class="wrap">
    <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a><span>/</span><strong>ค้นหา</strong></div>
    <h1>ค้นหาบริการ</h1>
    <form class="search-form-lg" method="get" action="index.php">
      <input type="search" name="q" value="<?= e($q) ?>" placeholder="พิมพ์ชื่อเกม บริการ หรือรหัสสินค้า..." autofocus>
      <button class="btn btn-primary" type="submit">ค้นหา</button>
    </form>
    <div class="filter-bar" style="margin-top:16px">
      <span class="count">พบ <?= count($searchResults) ?> รายการสำหรับ “<?= e($q) ?>”<?= $searchHasFilter ? ' (กรองแล้ว)' : '' ?></span>
      <form class="filter-form" method="get" action="index.php">
        <input type="hidden" name="q" value="<?= e($q) ?>">
        <select name="cat" aria-label="หมวดหมู่">
          <option value="">ทุกหมวดหมู่</option>
          <?php foreach ($roots as $r): ?>
            <option value="<?= (int) $r['id'] ?>" <?= (int) ($_GET['cat'] ?? 0) === (int) $r['id'] ? 'selected' : '' ?>><?= e($r['name']) ?></option>
            <?php foreach ($childrenOf[(int) $r['id']] ?? [] as $ch): ?>
              <option value="<?= (int) $ch['id'] ?>" <?= (int) ($_GET['cat'] ?? 0) === (int) $ch['id'] ? 'selected' : '' ?>>&nbsp;&nbsp;— <?= e($ch['name']) ?></option>
            <?php endforeach; ?>
          <?php endforeach; ?>
        </select>
        <span class="price-range">
          <span class="price-range-label">ราคาเริ่มต้น</span>
          <input type="number" name="min" min="0" step="0.01" inputmode="decimal" value="<?= $sMin !== null ? e(number_format($sMin, 2, '.', '')) : '' ?>" placeholder="ต่ำสุด">
          <span class="price-dash">–</span>
          <input type="number" name="max" min="0" step="0.01" inputmode="decimal" value="<?= $sMax !== null ? e(number_format($sMax, 2, '.', '')) : '' ?>" placeholder="สูงสุด">
        </span>
        <select name="sort" aria-label="เรียงลำดับ">
          <option value="">เรียงตามแนะนำ</option>
          <option value="popular" <?= $sSort === 'popular' ? 'selected' : '' ?>>ขายดี</option>
          <option value="price_asc" <?= $sSort === 'price_asc' ? 'selected' : '' ?>>ราคา: ต่ำ → สูง</option>
          <option value="price_desc" <?= $sSort === 'price_desc' ? 'selected' : '' ?>>ราคา: สูง → ต่ำ</option>
          <option value="newest" <?= $sSort === 'newest' ? 'selected' : '' ?>>ใหม่ล่าสุด</option>
        </select>
        <button class="btn btn-primary btn-sm" type="submit">กรอง</button>
        <?php if ($searchHasFilter): ?>
          <a class="btn btn-sm" href="<?= BASE_URL ?>/index.php?q=<?= e(urlencode($q)) ?>">ล้างตัวกรอง</a>
        <?php endif; ?>
      </form>
    </div>
  </div>
</section>
<section class="section tight">
  <div class="wrap">
    <?php if (!$searchResults): ?>
      <div class="empty-box">
        <h3>ไม่พบสินค้าที่ตรงกับคำค้นนี้</h3>
        <p class="muted">ลองใช้คำอื่น หรือเลือกดูสินค้าตามหมวดหมู่</p>
        <a class="btn btn-primary" href="<?= BASE_URL ?>/index.php">กลับหน้าแรก</a>
      </div>
    <?php else: ?>
      <div class="product-grid">
        <?php $cardRank = 0; foreach ($searchResults as $p): $cardCat = (string) ($p['category_name'] ?? ''); include __DIR__ . '/includes/product_card.php'; endforeach; ?>
      </div>
    <?php endif; ?>
  </div>
</section>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
