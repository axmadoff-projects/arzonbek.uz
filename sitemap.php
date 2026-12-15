<?php
/** Sitemap: uz and ru pages with hreflang, one entry per phone model. Served at /sitemap.xml by index.php. */
declare(strict_types=1);

require_once __DIR__ . '/app/Store.php';
$config = require __DIR__ . '/app/config.php';
$site = rtrim($config['site_url'], '/');
$cat = (new Store($config['storage']))->load('phones') ?? ['products' => []];
$upd = date('c', (int) ($cat['updated'] ?? filemtime(__DIR__ . '/app/views.php')));
$static = date('c', filemtime(__DIR__ . '/app/views.php'));
$pages = [['', $upd], ['telefonlar/', $upd], ['dokonlar/', $upd], ['dokonlarga/', $static], ['haqida/', $static], ['maxfiylik/', $static]];
if (!empty($closed)) $pages = [['', $static]]; // closed site: only the placeholder
else foreach (array_keys($cat['products'] ?? []) as $k) if (preg_match('~^[a-z0-9-]{1,90}$~', (string) $k)) $pages[] = ['telefon/' . $k . '/', $upd];

if (!headers_sent()) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: no-cache');
}
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";
echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">', "\n";
foreach (['/', '/ru/'] as $pre) {
    foreach ($pages as [$path, $mod]) {
        echo '  <url><loc>', $site . $pre . $path, '</loc><lastmod>', $mod, '</lastmod>',
            '<xhtml:link rel="alternate" hreflang="uz" href="', $site, '/', $path, '"/>',
            '<xhtml:link rel="alternate" hreflang="ru" href="', $site, '/ru/', $path, '"/>',
            '<xhtml:link rel="alternate" hreflang="x-default" href="', $site, '/', $path, '"/></url>', "\n";
    }
}
echo "</urlset>\n";
