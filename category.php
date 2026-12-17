<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$st = db()->prepare('SELECT * FROM categories WHERE slug = ? AND is_active = 1 AND deleted_at IS NULL');
$st->execute([$slug]);
$cat = $st->fetch();

if (!$cat) {
    http_response_code(404);
    $pageTitle = 'ไม่พบหมวดหมู่';
    $metaTitle = 'ไม่พบหมวดหมู่ - ' . site_name();
    $robots = 'noindex,follow';
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap"><div class="empty-box" style="margin:40px 0"><h2>ไม่พบหมวดหมู่นี้</h2><p>หมวดหมู่อาจถูกปิดการเผยแพร่หรือถูกลบ</p><a class="btn btn-primary" href="' . BASE_URL . '/index.php">กลับหน้าแรก</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$cats = active_categories();
$byParent = category_tree($cats);
$children = $byParent[(int) $cat['id']] ?? [];
$crumb = category_breadcrumb($cats, (int) $cat['id']);

$ids = [(int) $cat['id']];
foreach ($children as $ch) {
    $ids[] = (int) $ch['id'];
}
$place = implode(',', array_fill(0, count($ids), '?'));

$q = trim((string) ($_GET['q'] ?? ''));
$minPrice = isset($_GET['min']) && $_GET['min'] !== '' ? max(0.0, (float) $_GET['min']) : null;
$maxPrice = isset($_GET['max']) && $_GET['max'] !== '' ? max(0.0, (float) $_GET['max']) : null;
if ($minPrice !== null && $maxPrice !== null && $minPrice > $maxPrice) {
    [$minPrice, $maxPrice] = [$maxPrice, $minPrice];
}
$sort = (string) ($_GET['sort'] ?? '');
if (!in_array($sort, ['price_asc', 'price_desc', 'newest', 'popular'], true)) {
    $sort = '';
}

$sql = "SELECT p.*, c.name AS category_name FROM products p LEFT JOIN categories c ON c.id = p.category_id
        WHERE p.status = 'published' AND p.deleted_at IS NULL AND p.category_id IN ($place)";
$args = $ids;
if ($q !== '') {
    $sql .= ' AND (p.name LIKE ? OR p.short_desc LIKE ?)';
    $args[] = '%' . $q . '%';
    $args[] = '%' . $q . '%';
}
$sql .= ' ORDER BY p.is_featured DESC, p.sort_order ASC, p.id DESC';
$pst = db()->prepare($sql);
$pst->execute($args);
$products = $pst->fetchAll();

$priceMap = product_min_prices($products);
if ($minPrice !== null || $maxPrice !== null) {
    $products = array_values(array_filter($products, function ($p) use ($priceMap, $minPrice, $maxPrice) {
        $price = $priceMap[(int) $p['id']] ?? 0.0;
        if ($minPrice !== null && $price < $minPrice) {
            return false;
        }
        if ($maxPrice !== null && $price > $maxPrice) {
            return false;
        }
        return true;
    }));
}
if ($sort === 'price_asc') {
    usort($products, fn ($a, $b) => ($priceMap[(int) $a['id']] ?? 0) <=> ($priceMap[(int) $b['id']] ?? 0));
} elseif ($sort === 'price_desc') {
    usort($products, fn ($a, $b) => ($priceMap[(int) $b['id']] ?? 0) <=> ($priceMap[(int) $a['id']] ?? 0));
} elseif ($sort === 'newest') {
    usort($products, fn ($a, $b) => strcmp((string) ($b['published_at'] ?? ''), (string) ($a['published_at'] ?? '')) ?: ((int) $b['id'] <=> (int) $a['id']));
} elseif ($sort === 'popular') {
    $soldMap = [];
    $pids = array_map(fn ($p) => (int) $p['id'], $products);
    if ($pids) {
        $placeSold = implode(',', array_fill(0, count($pids), '?'));
        $sst = db()->prepare("SELECT oi.product_id, SUM(oi.qty) AS qty FROM order_items oi
                              JOIN orders o ON o.id = oi.order_id
                              WHERE o.status <> 'cancelled' AND oi.product_id IN ($placeSold)
                              GROUP BY oi.product_id");
        $sst->execute($pids);
        foreach ($sst as $srow) {
            $soldMap[(int) $srow['product_id']] = (int) $srow['qty'];
        }
    }
    usort($products, fn ($a, $b) => ($soldMap[(int) $b['id']] ?? 0) <=> ($soldMap[(int) $a['id']] ?? 0)
        ?: ((int) $a['sort_order'] <=> (int) $b['sort_order']) ?: ((int) $b['id'] <=> (int) $a['id']));
}
$products = array_slice($products, 0, 60);
$hasFilter = $q !== '' || $minPrice !== null || $maxPrice !== null || $sort !== '';

$pageTitle = $cat['name'] . ' - ' . site_name();
$metaTitle = $cat['seo_title'] ?: ($cat['name'] . ' - ' . site_name());
$baseDesc = trim((string) ($cat['seo_description'] ?: $cat['description']));
if ($baseDesc === '') {
    $baseDesc = 'บริการ' . $cat['name'];
}
$metaDesc = mb_strlen($baseDesc) < 80
    ? $baseDesc . ' — ' . site_name() . ' ราคาคุ้ม ตรวจสลิปไว บริการ 24 ชั่วโมง'
    : $baseDesc;
$canonical = BASE_URL . '/category.php?slug=' . rawurlencode((string) $cat['slug']);
$robots = $q !== '' ? 'noindex,follow' : 'index,follow';
$ogImage = !empty($cat['banner']) ? media_url($cat['banner']) : null;

$listItems = [];
foreach (array_slice($products, 0, 20) as $i => $lp) {
    $listItems[] = [
        '@type'    => 'ListItem',
        'position' => $i + 1,
        'url'      => BASE_URL . '/product.php?slug=' . rawurlencode((string) $lp['slug']),
        'name'     => $lp['name'],
    ];
}
$jsonLd = [
    '@context' => 'https://schema.org',
    '@type'    => 'CollectionPage',
    'name'     => $cat['name'],
    'url'      => $canonical,
    'description' => (string) $metaDesc,
    'mainEntity'  => ['@type' => 'ItemList', 'itemListElement' => $listItems],
];

require __DIR__ . '/includes/header.php';
?>
<div class="wrap">
  <div class="breadcrumb">
    <a href="<?= BASE_URL ?>/index.php">หน้าแรก</a>
    <?php foreach ($crumb as $i => $bc): ?>
      <span>/</span>
      <?php if ($i === count($crumb) - 1): ?>
        <strong><?= e($bc['name']) ?></strong>
      <?php else: ?>
        <a href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($bc['slug'])) ?>"><?= e($bc['name']) ?></a>
      <?php endif; ?>
    <?php endforeach; ?>
  </div>

  <div class="cat-hero" <?= !empty($cat['banner']) ? 'style="background-image:linear-gradient(120deg,rgba(18,26,76,.92),rgba(76,29,149,.75)),url(' . e(media_url($cat['banner'])) . ');background-size:cover;background-position:center"' : '' ?>>
    <h1><?= e($cat['icon'] ?? '') ?> <?= e($cat['name']) ?></h1>
    <?php if (!empty($cat['description'])): ?><p><?= e($cat['description']) ?></p><?php endif; ?>
    <?php if ($children): ?>
      <div class="chips">
        <?php foreach ($children as $ch): ?>
          <a href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($ch['slug'])) ?>"><?= e($ch['name']) ?></a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <div class="filter-bar">
    <span class="count"><?= count($products) ?> รายการ<?= $hasFilter ? ' (กรองแล้ว)' : 'ในหมวดนี้' ?></span>
    <form class="filter-form" method="get" action="category.php">
      <input type="hidden" name="slug" value="<?= e($cat['slug']) ?>">
      <input class="filter-q" type="search" name="q" value="<?= e($q) ?>" placeholder="ค้นหาในหมวดนี้...">
      <span class="price-range">
        <span class="price-range-label">ราคาเริ่มต้น</span>
        <input type="number" name="min" min="0" step="0.01" inputmode="decimal" value="<?= $minPrice !== null ? e(number_format($minPrice, 2, '.', '')) : '' ?>" placeholder="ต่ำสุด">
        <span class="price-dash">–</span>
        <input type="number" name="max" min="0" step="0.01" inputmode="decimal" value="<?= $maxPrice !== null ? e(number_format($maxPrice, 2, '.', '')) : '' ?>" placeholder="สูงสุด">
      </span>
      <select name="sort" aria-label="เรียงลำดับ">
        <option value="">เรียงตามแนะนำ</option>
        <option value="popular" <?= $sort === 'popular' ? 'selected' : '' ?>>ขายดี</option>
        <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>ราคา: ต่ำ → สูง</option>
        <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>ราคา: สูง → ต่ำ</option>
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>ใหม่ล่าสุด</option>
      </select>
      <button class="btn btn-primary btn-sm" type="submit">กรอง</button>
      <?php if ($hasFilter): ?>
        <a class="btn btn-sm" href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($cat['slug'])) ?>">ล้างตัวกรอง</a>
      <?php endif; ?>
    </form>
  </div>

  <?php if (!$products): ?>
    <div class="empty-box" style="margin-bottom:40px">
      <?php if ($hasFilter): ?>
        <p>ไม่พบสินค้าที่ตรงกับตัวกรองนี้</p>
        <a class="btn btn-primary" href="<?= BASE_URL ?>/category.php?slug=<?= e(urlencode($cat['slug'])) ?>">ล้างตัวกรอง</a>
      <?php else: ?>
        <p>ยังไม่มีสินค้าในหมวดนี้</p>
        <a class="btn btn-primary" href="<?= BASE_URL ?>/index.php">เลือกหมวดอื่น</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="product-grid" style="padding-bottom:40px">
      <?php foreach ($products as $p): $cardCat = ''; include __DIR__ . '/includes/product_card.php'; endforeach; ?>
    </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
