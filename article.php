<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$slug = trim((string) ($_GET['slug'] ?? ''));
$st = $pdo->prepare("SELECT a.*, nc.name AS cat_name, nc.slug AS cat_slug FROM news_articles a
                     LEFT JOIN news_categories nc ON nc.id = a.category_id
                     WHERE a.slug = ? AND a.status = 'published' AND a.deleted_at IS NULL
                       AND (a.published_at IS NULL OR a.published_at <= NOW())");
$st->execute([$slug]);
$article = $st->fetch();

if (!$article) {
    http_response_code(404);
    $pageTitle = 'ไม่พบบทความ';
    $metaTitle = 'ไม่พบบทความ - ' . site_name();
    $robots = 'noindex,follow';
    require __DIR__ . '/includes/header.php';
    echo '<div class="wrap"><div class="empty-box" style="margin:40px 0"><h2>ไม่พบบทความนี้</h2><p>บทความอาจถูกปิดการเผยแพร่หรือถูกลบ</p><a class="btn btn-primary" href="' . BASE_URL . '/news.php">ดูบทความทั้งหมด</a></div></div>';
    require __DIR__ . '/includes/footer.php';
    exit;
}

$pdo->prepare('UPDATE news_articles SET views = views + 1 WHERE id = ?')->execute([(int) $article['id']]);
$article['views'] = (int) $article['views'] + 1;

$publishedAt = $article['published_at'] ?: $article['created_at'];
$catId = (int) ($article['category_id'] ?? 0);

$relatedSt = $pdo->prepare("SELECT a.*, nc.name AS cat_name FROM news_articles a
                            LEFT JOIN news_categories nc ON nc.id = a.category_id
                            WHERE a.status = 'published' AND a.id <> ?
                              AND (a.published_at IS NULL OR a.published_at <= NOW())
                            " . ($catId ? 'AND a.category_id = ?' : '') . "
                            ORDER BY a.published_at DESC, a.id DESC LIMIT 3");
$relatedSt->execute($catId ? [(int) $article['id'], $catId] : [(int) $article['id']]);
$related = $relatedSt->fetchAll();

$catList = news_categories_active();
$popular = $pdo->query("SELECT a.* FROM news_articles a
                        WHERE a.status = 'published' AND (a.published_at IS NULL OR a.published_at <= NOW())
                        ORDER BY a.views DESC, a.published_at DESC LIMIT 5")->fetchAll();

$prevSt = $pdo->prepare("SELECT slug, title FROM news_articles
                         WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW())
                           AND (COALESCE(published_at, created_at) < ? OR (COALESCE(published_at, created_at) = ? AND id < ?))
                         ORDER BY COALESCE(published_at, created_at) DESC, id DESC LIMIT 1");
$prevSt->execute([$publishedAt, $publishedAt, (int) $article['id']]);
$prev = $prevSt->fetch() ?: null;
$nextSt = $pdo->prepare("SELECT slug, title FROM news_articles
                         WHERE status = 'published' AND (published_at IS NULL OR published_at <= NOW())
                           AND (COALESCE(published_at, created_at) > ? OR (COALESCE(published_at, created_at) = ? AND id > ?))
                         ORDER BY COALESCE(published_at, created_at) ASC, id ASC LIMIT 1");
$nextSt->execute([$publishedAt, $publishedAt, (int) $article['id']]);
$next = $nextSt->fetch() ?: null;

$articleUrl = BASE_URL . '/article.php?slug=' . rawurlencode((string) $article['slug']);
$pageTitle = $article['title'];
$metaTitle = $article['title'] . ' - ' . site_name();
$metaDesc = trim((string) ($article['excerpt'] ?? '')) !== '' ? (string) $article['excerpt'] : short_text((string) $article['content'], 156);
$canonical = $articleUrl;
$ogType = 'article';
$ogImage = !empty($article['cover']) ? media_url((string) $article['cover']) : BASE_URL . '/assets/placeholder.svg';

$jsonLd = [
    '@context' => 'https://schema.org',
    '@graph' => [
        [
            '@type' => 'Article',
            'headline' => $article['title'],
            'description' => $metaDesc,
            'image' => [$ogImage],
            'datePublished' => date('c', strtotime((string) $publishedAt)),
            'dateModified' => date('c', strtotime((string) ($article['updated_at'] ?: $publishedAt))),
            'author' => ['@type' => 'Organization', 'name' => site_name()],
            'publisher' => ['@type' => 'Organization', 'name' => site_name()],
            'mainEntityOfPage' => $articleUrl,
            'inLanguage' => 'th-TH',
        ],
        [
            '@type' => 'BreadcrumbList',
            'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'หน้าแรก', 'item' => BASE_URL . '/'],
                ['@type' => 'ListItem', 'position' => 2, 'name' => 'ข่าวสาร', 'item' => BASE_URL . '/news.php'],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $article['title'], 'item' => $articleUrl],
            ],
        ],
    ],
];

require __DIR__ . '/includes/header.php';
?>
<div class="wrap">
  <div class="breadcrumb">
    <a href="<?= BASE_URL ?>/index.php">หน้าแรก</a><span>/</span>
    <a href="<?= BASE_URL ?>/news.php">ข่าวสาร</a><span>/</span>
    <strong><?= e(short_text((string) $article['title'], 60)) ?></strong>
  </div>

  <article class="article-wrap">
    <header class="article-head">
      <?php if (!empty($article['cat_name'])): ?>
        <a class="news-chip is-active" href="<?= BASE_URL ?>/news.php?cat=<?= e(urlencode((string) $article['cat_slug'])) ?>"><?= e($article['cat_name']) ?></a>
      <?php endif; ?>
      <h1><?= e($article['title']) ?></h1>
      <?php if (!empty($article['excerpt'])): ?><p class="article-excerpt"><?= e($article['excerpt']) ?></p><?php endif; ?>
      <div class="article-meta">
        <span>📅 <?= e(thai_date((string) $publishedAt)) ?></span>
        <span>👁 <?= e(view_count((int) $article['views'])) ?> ครั้ง</span>
        <span>✍️ <?= e(site_name()) ?></span>
      </div>
    </header>

    <div class="article-layout">
      <div class="article-main">
        <?php if (!empty($article['cover'])): ?>
          <figure class="article-cover">
            <img src="<?= e(media_url((string) $article['cover'])) ?>" alt="<?= e($article['title']) ?>">
          </figure>
        <?php endif; ?>

        <div class="article-content">
          <?php if (trim((string) $article['content']) !== ''): ?>
            <?= $article['content'] ?>
          <?php else: ?>
            <p class="muted">ยังไม่มีเนื้อหาบทความ</p>
          <?php endif; ?>
        </div>

        <div class="article-actions">
          <button class="btn btn-outline btn-sm" type="button" data-copy-link data-url="<?= e($articleUrl) ?>">🔗 คัดลอกลิงก์บทความ</button>
          <a class="btn btn-outline btn-sm" href="<?= BASE_URL ?>/news.php">← กลับหน้าข่าวสาร</a>
        </div>

        <?php if ($prev || $next): ?>
          <nav class="article-nav">
            <?php if ($prev): ?>
              <a class="article-nav-item" href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $prev['slug'])) ?>">
                <small>← บทความก่อนหน้า</small>
                <strong><?= e(short_text((string) $prev['title'], 60)) ?></strong>
              </a>
            <?php endif; ?>
            <?php if ($next): ?>
              <a class="article-nav-item<?= $prev ? ' is-next' : '' ?>" href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $next['slug'])) ?>">
                <small>บทความถัดไป →</small>
                <strong><?= e(short_text((string) $next['title'], 60)) ?></strong>
              </a>
            <?php endif; ?>
          </nav>
        <?php endif; ?>
      </div>

      <aside class="news-side">
        <div class="side-card">
          <h3>หมวดหมู่ข่าว</h3>
          <div class="side-cats">
            <?php foreach ($catList as $c): ?>
              <a class="<?= $catId === (int) $c['id'] ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/news.php?cat=<?= e(urlencode((string) $c['slug'])) ?>">
                <span><?= e($c['name']) ?></span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="side-card">
          <h3>บทความยอดนิยม</h3>
          <div class="side-articles">
            <?php foreach ($popular as $p): ?>
              <a href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $p['slug'])) ?>">
                <?php if (!empty($p['cover'])): ?>
                  <img src="<?= e(media_url($p['cover'])) ?>" alt="" loading="lazy">
                <?php else: ?>
                  <span class="side-ph">📰</span>
                <?php endif; ?>
                <span>
                  <strong><?= e(short_text((string) $p['title'], 62)) ?></strong>
                  <small>👁 <?= e(view_count((int) $p['views'])) ?> · <?= e(thai_date((string) $p['published_at'])) ?></small>
                </span>
              </a>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="side-card side-promo">
          <span class="side-promo-kicker">พร้อมเติมเกมแล้วหรือยัง?</span>
          <h3>เลือกแพ็กเกจสุดคุ้มได้เลย</h3>
          <p>บริการรวดเร็ว ตรวจสลิปไว ดูแลทุกคำสั่งซื้อ</p>
          <a class="btn btn-purple btn-block" href="<?= BASE_URL ?>/index.php#categories">เลือกซื้อเลย</a>
        </div>
      </aside>
    </div>

    <?php if ($related): ?>
      <section class="article-related">
        <div class="news-list-head"><h2>บทความที่เกี่ยวข้อง</h2><a class="section-link" href="<?= BASE_URL ?>/news.php">ดูทั้งหมด →</a></div>
        <div class="news-grid">
          <?php foreach ($related as $r): ?>
            <a class="news-card" href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $r['slug'])) ?>">
              <div class="news-cover">
                <?php if (!empty($r['cover'])): ?>
                  <img src="<?= e(media_url($r['cover'])) ?>" alt="<?= e($r['title']) ?>" loading="lazy">
                <?php else: ?>
                  <div class="news-ph">📰</div>
                <?php endif; ?>
                <?php if (!empty($r['cat_name'])): ?><span class="news-cat"><?= e($r['cat_name']) ?></span><?php endif; ?>
              </div>
              <div class="news-body">
                <h3><?= e($r['title']) ?></h3>
                <div class="news-meta">
                  <span>📅 <?= e(thai_date((string) $r['published_at'])) ?></span>
                  <span>👁 <?= e(view_count((int) $r['views'])) ?></span>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  </article>
</div>

<script>
(function () {
  var b = document.querySelector('[data-copy-link]');
  if (!b) return;
  b.addEventListener('click', function () {
    var url = b.getAttribute('data-url') || location.href;
    var done = function () {
      var old = b.textContent;
      b.textContent = '✓ คัดลอกลิงก์แล้ว';
      if (window.FX) { FX.toast('คัดลอกลิงก์แล้ว'); }
      setTimeout(function () { b.textContent = old; }, 1600);
    };
    var fail = function () {
      if (window.FX) { FX.toast('คัดลอกไม่สำเร็จ'); }
    };
    var legacyCopy = function () {
      var t = document.createElement('textarea');
      t.value = url;
      t.setAttribute('readonly', '');
      t.style.position = 'fixed';
      t.style.opacity = '0';
      document.body.appendChild(t);
      t.select();
      var ok = false;
      try { ok = document.execCommand('copy'); } catch (e) {}
      t.remove();
      return ok;
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(url).then(done, function () { if (legacyCopy()) { done(); } else { fail(); } });
    } else if (legacyCopy()) {
      done();
    } else {
      fail();
    }
  });
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
