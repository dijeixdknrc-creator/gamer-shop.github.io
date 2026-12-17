<?php
declare(strict_types=1);
require_once __DIR__ . '/includes/functions.php';

header('Content-Type: text/plain; charset=utf-8');
$lines = [
    'User-agent: *',
    'Allow: /',
    'Disallow: /admin/',
    'Disallow: /uploads/orders/',
    'Disallow: /thanks.php',
    'Disallow: /track.php',
    'Disallow: /order.php',
    '',
    'Sitemap: ' . BASE_URL . '/sitemap.xml',
];
echo implode("\n", $lines) . "\n";
