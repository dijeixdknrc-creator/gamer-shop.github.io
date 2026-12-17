<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

$pdo = db();
$cats = news_categories_active();
$catById = [];
foreach ($cats as $c) {
    $catById[(int) $c['id']] = $c;
}

$q = trim((string) ($_GET['q'] ?? ''));
$catSlug = trim((string) ($_GET['cat'] ?? ''));
$activeCat = null;
foreach ($cats as $c) {
    if ($catSlug !== '' && $c['slug'] === $catSlug) {
        $activeCat = $c;
        break;
    }
}
$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 9;

$where = ["a.status = 'published'", '(a.published_at IS NULL OR a.published_at <= NOW())'];
$params = [];
if ($q !== '') {
    $where[] = '(a.title LIKE ? OR a.excerpt LIKE ? OR a.content LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like);
}
if ($activeCat) {
    $where[] = 'a.category_id = ?';
    $params[] = (int) $activeCat['id'];
}
$whereSql = implode(' AND ', $where);

$countSt = $pdo->prepare("SELECT COUNT(*) FROM news_articles a WHERE a.deleted_at IS NULL AND {$whereSql}");
$countSt->execute($params);
$total = (int) $countSt->fetchColumn();
$pages = max(1, (int) ceil($total / $perPage));
$page = min($page, $pages);
$offset = ($page - 1) * $perPage;

$listSt = $pdo->prepare("SELECT a.*, nc.name AS cat_name, nc.slug AS cat_slug FROM news_articles a
                         LEFT JOIN news_categories nc ON nc.id = a.category_id
                         WHERE a.deleted_at IS NULL AND {$whereSql}
                         ORDER BY a.is_featured DESC, a.published_at DESC, a.id DESC
                         LIMIT {$perPage} OFFSET {$offset}");
$listSt->execute($params);
$articles = $listSt->fetchAll();

$featured = [];
if ($q === '' && !$activeCat) {
    $featured = $pdo->query("SELECT a.*, nc.name AS cat_name FROM news_articles a
                             LEFT JOIN news_categories nc ON nc.id = a.category_id
                             WHERE a.status = 'published' AND a.deleted_at IS NULL AND a.is_featured = 1
                               AND (a.published_at IS NULL OR a.published_at <= NOW())
                             ORDER BY a.published_at DESC, a.id DESC LIMIT 3")->fetchAll();
}
$popular = $pdo->query("SELECT a.*, nc.name AS cat_name FROM news_articles a
                        LEFT JOIN news_categories nc ON nc.id = a.category_id
                        WHERE a.status = 'published' AND a.deleted_at IS NULL AND (a.published_at IS NULL OR a.published_at <= NOW())
                        ORDER BY a.views DESC, a.published_at DESC LIMIT 5")->fetchAll();
$catCounts = [];
foreach ($pdo->query("SELECT category_id, COUNT(*) AS c FROM news_articles
                      WHERE status = 'published' AND deleted_at IS NULL AND (published_at IS NULL OR published_at <= NOW())
                      GROUP BY category_id") as $r) {
    $catCounts[(int) $r['category_id']] = (int) $r['c'];
}

$pageTitle = 'ข่าวสารและบทความ';
$metaTitle = 'ข่าวสาร โปรโมชั่น และวิธีใช้งาน - ' . site_name();
$metaDesc = 'รวมข่าวสาร โปรโมชั่น และบทความวิธีใช้งานจาก ' . site_name() . ' อัปเดตสม่ำเสมอ';
$canonical = BASE_URL . '/news.php' . ($activeCat ? '?cat=' . rawurlencode((string) $activeCat['slug']) : '');
$robots = ($q !== '' || $page > 1) ? 'noindex,follow' : 'index,follow';
$ogImage = BASE_URL . '/assets/placeholder.svg';

require __DIR__ . '/includes/header.php';
?>
<section class="news-hero">
  <div class="wrap">
    <div class="breadcrumb news-crumb">
      <a href="<?= BASE_URL ?>/index.php">หน้าแรก</a><span>/</span><strong>ข่าวสาร</strong>
    </div>
    <div class="news-hero-grid">
      <div>
        <span class="hero-kicker">News &amp; Promotions</span>
        <h1>ข่าวสารและบทความ</h1>
        <p>โปรโมชั่นล่าสุด วิธีใช้งาน และประกาศจากร้าน — อัปเดตให้คุณไม่พลาดทุกดีล</p>
      </div>
      <form class="news-search" method="get" action="<?= BASE_URL ?>/news.php" role="search">
        <?php if ($activeCat): ?><input type="hidden" name="cat" value="<?= e((string) $activeCat['slug']) ?>"><?php endif; ?>
        <input type="search" name="q" value="<?= e($q) ?>" placeholder="ค้นหาบทความ เช่น โปรโมชั่น, วิธีสั่งซื้อ" aria-label="ค้นหาบทความ">
        <button class="btn btn-primary" type="submit">ค้นหา</button>
      </form>
    </div>
    <div class="news-chips">
      <a class="news-chip <?= $activeCat ? '' : 'is-active' ?>" href="<?= BASE_URL ?>/news.php">ทั้งหมด</a>
      <?php foreach ($cats as $c): ?>
        <a class="news-chip <?= $activeCat && (int) $activeCat['id'] === (int) $c['id'] ? 'is-active' : '' ?>"
           href="<?= BASE_URL ?>/news.php?cat=<?= e(urlencode((string) $c['slug'])) ?>">
          <?= e($c['name']) ?><?= !empty($catCounts[(int) $c['id']]) ? ' <small>' . (int) $catCounts[(int) $c['id']] . '</small>' : '' ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="section news-section">
  <div class="wrap news-layout">
    <div class="news-main">
      <?php if ($featured): ?>
        <div class="news-featured-head">
          <h2>บทความแนะนำ</h2>
          <span class="muted small">คัดสรรโดยทีมงานร้าน</span>
        </div>
        <div class="news-featured<?= count($featured) === 1 ? ' is-single' : '' ?>">
          <?php foreach ($featured as $i => $f): ?>
            <a class="news-feature <?= $i === 0 && count($featured) > 1 ? 'is-large' : '' ?>" href="<?= BASE_URL ?>/article.php?slug=<?= e(urlencode((string) $f['slug'])) ?>">
              <div class="news-feature-cover">
                <?php if (!empty($f['cover'])): ?>
                  <img src="<?= e(media_url($f['cover'])) ?>" alt="<?= e($f['title']) ?>" loading="lazy">
                <?php else: ?>
                  <div class="news-ph">📰</div>
                <?php endif; ?>
                <?php if (!empty($f['cat_name'])): ?><span class="news-cat"><?= e($f['cat_name']) ?></span><?php endif; ?>
              </div>
              <div class="news-feature-body">
                <h3><?= e($f['title']) ?></h3>
                <?php if (!empty($f['excerpt'])): ?><p><?= e(short_text((string) $f['excerpt'], 120)) ?></p><?php endif; ?>
                <div class="news-meta">
                  <span>📅 <?= e(thai_date((string) $f['published_at'])) ?></span>
                  <span>👁 <?= e(view_count((int) $f['views'])) ?></span>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>

      <div class="news-list-head">
        <h2><?= $q !== '' ? 'ผลการค้นหา' : ($activeCat ? e((string) $activeCat['name']) : 'บทความล่าสุด') ?></h2>
        <span class="muted small"><?= number_format($total) ?> บทความ</span>
      </div>

      <?php if ($q !== ''): ?>
        <p class="news-result-note">ผลการค้นหาสำหรับ “<strong><?= e($q) ?></strong>” — <a href="<?= BASE_URL ?>/news.php">ล้างคำค้น</a></p>
      <?php endif; ?>

      <?php if (!$articles): ?>
        <div class="empty-box">
          <h3>ไม่พบบทความ</h3>
          <p class="muted">ลองใช้คำค้นอื่น หรือเลือกหมวดหมู่อื่น</p>
          <a class="btn btn-primary" href="<?= BASE_URL ?>/news.php">ดูบทความทั้งหมด</a>
        </div>
      <?php else: ?>
        <div class="news-grid">
          <?php foreach ($articles as $a): ?>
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
                <?php if (!empty($a['excerpt'])): ?><p><?= e(short_text((string) $a['excerpt'], 110)) ?></p><?php endif; ?>
                <div class="news-meta">
                  <span>📅 <?= e(thai_date((string) $a['published_at'])) ?></span>
                  <span>👁 <?= e(view_count((int) $a['views'])) ?></span>
                </div>
              </div>
            </a>
          <?php endforeach; ?>
        </div>

        <?php if ($pages > 1): ?>
          <nav class="pagination" aria-label="แบ่งหน้า">
            <?php
            $baseQ = [];
            if ($q !== '') { $baseQ['q'] = $q; }
            if ($activeCat) { $baseQ['cat'] = (string) $activeCat['slug']; }
            $mk = static function (int $p) use ($baseQ): string {
                $baseQ['page'] = (string) $p;
                return BASE_URL . '/news.php?' . http_build_query($baseQ);
            };
            ?>
            <?php if ($page > 1): ?><a class="page-link" href="<?= e($mk($page - 1)) ?>">← ก่อนหน้า</a><?php endif; ?>
            <?php for ($i = 1; $i <= $pages; $i++): ?>
              <a class="page-link <?= $i === $page ? 'is-active' : '' ?>" href="<?= e($mk($i)) ?>"><?= $i ?></a>
            <?php endfor; ?>
            <?php if ($page < $pages): ?><a class="page-link" href="<?= e($mk($page + 1)) ?>">ถัดไป →</a><?php endif; ?>
          </nav>
        <?php endif; ?>
      <?php endif; ?>
    </div>

    <aside class="news-side">
      <div class="side-card">
        <h3>หมวดหมู่ข่าว</h3>
        <div class="side-cats">
          <?php foreach ($cats as $c): ?>
            <a class="<?= $activeCat && (int) $activeCat['id'] === (int) $c['id'] ? 'is-active' : '' ?>" href="<?= BASE_URL ?>/news.php?cat=<?= e(urlencode((string) $c['slug'])) ?>">
              <span><?= e($c['name']) ?></span><em><?= (int) ($catCounts[(int) $c['id']] ?? 0) ?></em>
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
          <?php if (!$popular): ?><p class="small muted">ยังไม่มีบทความ</p><?php endif; ?>
        </div>
      </div>

      <div class="side-card side-promo">
        <span class="side-promo-kicker">เติมเกมครบ จบในที่เดียว</span>
        <h3>พร้อมเลือกแพ็กเกจที่ใช่หรือยัง?</h3>
        <p>รวมเกมยอดนิยมและบริการโซเชียล ตรวจสลิปไว ดูแลทุกออเดอร์</p>
        <a class="btn btn-purple btn-block" href="<?= BASE_URL ?>/index.php#categories">เลือกซื้อเลย</a>
      </div>
    </aside>
  </div>
</section>
<?php require __DIR__ . '/includes/footer.php'; ?>
