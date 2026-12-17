<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/functions.php';

header('Content-Type: application/xml; charset=utf-8');

$urls = [
    [BASE_URL . '/', null, '1.0'],
    [BASE_URL . '/news.php', null, '0.6'],
];

$cats = db()->query('SELECT slug, updated_at FROM categories WHERE is_active = 1 AND deleted_at IS NULL ORDER BY sort_order, id')->fetchAll();
foreach ($cats as $c) {
    if ($c['slug'] !== '') {
        $urls[] = [BASE_URL . '/category.php?slug=' . rawurlencode((string) $c['slug']), $c['updated_at'] ?? null, '0.7'];
    }
}

$prods = db()->query("SELECT slug, updated_at FROM products WHERE status = 'published' AND deleted_at IS NULL ORDER BY id")->fetchAll();
foreach ($prods as $p) {
    $urls[] = [BASE_URL . '/product.php?slug=' . rawurlencode((string) $p['slug']), $p['updated_at'] ?? null, '0.8'];
}

$pages = db()->query("SELECT slug, updated_at FROM website_pages WHERE status = 'published' AND deleted_at IS NULL ORDER BY sort_order, id")->fetchAll();
foreach ($pages as $p) {
    $urls[] = [BASE_URL . '/page.php?slug=' . rawurlencode((string) $p['slug']), $p['updated_at'] ?? null, '0.5'];
}

$articles = db()->query("SELECT slug, updated_at FROM news_articles
                        WHERE status = 'published' AND deleted_at IS NULL
                          AND (published_at IS NULL OR published_at <= NOW())
                        ORDER BY published_at DESC, id DESC")->fetchAll();
foreach ($articles as $a) {
    if ($a['slug'] !== '') {
        $urls[] = [BASE_URL . '/article.php?slug=' . rawurlencode((string) $a['slug']), $a['updated_at'] ?? null, '0.6'];
    }
}

echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
foreach ($urls as [$loc, $mod, $prio]) {
    echo "  <url>\n";
    echo '    <loc>' . htmlspecialchars($loc, ENT_XML1 | ENT_QUOTES, 'UTF-8') . "</loc>\n";
    if (!empty($mod)) {
        $ts = strtotime((string) $mod);
        if ($ts) {
            echo '    <lastmod>' . date('Y-m-d', $ts) . "</lastmod>\n";
        }
    }
    echo '    <priority>' . $prio . "</priority>\n";
    echo "  </url>\n";
}
echo '</urlset>' . "\n";
