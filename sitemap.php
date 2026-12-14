<?php
/** Sitemap: uz and ru home pages with hreflang. Served at /sitemap.xml by index.php. */
declare(strict_types=1);

$config = require __DIR__ . '/app/config.php';
$site = rtrim($config['site_url'], '/');
$mod = date('c', max(filemtime(__DIR__ . '/app/page.php'), filemtime(__DIR__ . '/app/i18n.php')));

header('Content-Type: application/xml; charset=utf-8');
header('Cache-Control: no-cache');
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">', "\n";
foreach (['/', '/ru/'] as $p) {
    echo '  <url><loc>', $site . $p, '</loc><lastmod>', $mod, '</lastmod>',
        '<xhtml:link rel="alternate" hreflang="uz" href="', $site, '/"/>',
        '<xhtml:link rel="alternate" hreflang="ru" href="', $site, '/ru/"/>',
        '<xhtml:link rel="alternate" hreflang="x-default" href="', $site, '/"/></url>', "\n";
}
echo "</urlset>\n";
