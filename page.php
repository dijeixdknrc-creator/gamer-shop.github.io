<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

$slug = trim((string) ($_GET['slug'] ?? ''));
$st = db()->prepare("SELECT * FROM website_pages WHERE slug = ? AND status = 'published' AND deleted_at IS NULL");
$st->execute([$slug]);
$page = $st->fetch();

if (!$page) {
    http_response_code(404);
    $pageTitle = 'ไม่พบหน้านี้ - ' . site_name();
    $robots = 'noindex,follow';
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap"><div class="empty-box" style="margin:40px 0"><h2>ไม่พบหน้านี้</h2><p>หน้าอาจถูกปิดการเผยแพร่หรือถูกลบ</p><a class="btn btn-primary" href="' . BASE_URL . '/index.php">กลับหน้าแรก</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pageTitle = (string) ($page['meta_title'] ?: $page['title']) . ' - ' . site_name();
$metaTitle = (string) ($page['meta_title'] ?: $page['title']) . ' - ' . site_name();
$metaDesc = (string) ($page['meta_description'] ?: short_text((string) $page['content'], 156));
$canonical = BASE_URL . '/page.php?slug=' . rawurlencode((string) $page['slug']);
$ogImage = !empty($page['image']) ? media_url($page['image']) : null;
$ogType = 'article';
$robots = 'index,follow';
$jsonLd = [
    '@context'    => 'https://schema.org',
    '@type'       => 'WebPage',
    'name'        => $page['title'],
    'url'         => $canonical,
    'description' => $metaDesc,
    'inLanguage'  => 'th-TH',
    'isPartOf'    => ['@id' => BASE_URL . '/#website'],
];

require __DIR__ . '/includes/header.php';
?>
<section class="page-hero">
  <div class="wrap">
    <h1><?= e($page['title']) ?></h1>
    <p><?= e(setting('tagline', 'ข้อมูลและนโยบายของร้าน')) ?></p>
  </div>
</section>
<div class="wrap">
  <div class="breadcrumb"><a href="<?= BASE_URL ?>/index.php">หน้าแรก</a> <span>/</span> <span><?= e($page['title']) ?></span></div>
  <div class="page-content">
    <?php if (!empty($page['image'])): ?>
      <img src="<?= e(media_url($page['image'])) ?>" alt="<?= e($page['title']) ?>">
    <?php endif; ?>
    <?= (string) $page['content'] ?>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
