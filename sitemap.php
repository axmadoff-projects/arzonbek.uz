<?php
/**
 * Sitemaps: /sitemap.xml is an index of /sitemap-pages.xml (site pages, sections, brand pages) and one file per section
 * (/sitemap-phones.xml, /sitemap-tv.xml…) with uz and ru addresses and hreflang. Thin product pages (one store, no photo)
 * are left out: they are noindex until they get a second store or a photo.
 */
declare(strict_types=1);

require_once __DIR__ . '/app/Store.php';
$config = require __DIR__ . '/app/config.php';
$site = rtrim($config['site_url'], '/');
$store = new Store($config['storage']);
$cats = [];
require_once __DIR__ . '/app/Catalog.php';
$ov = $store->load('overrides') ?? [];
foreach ($config['kinds'] as $kind => $kc) {
    $ids = array_keys(array_filter($config['stores'], fn($s) => $kind === 'phones' || isset($s[$kind])));
    $cats[$kind] = Catalog::overrides(Catalog::prune($store->load($kc['file']) ?? ['products' => []], $ids), $ov);
}
// The same united view as the site: an address that redirects does not belong in the sitemap.
require_once __DIR__ . '/app/Web.php';
W::unite($cats);
$upd = date('c', (int) ($cats['phones']['updated'] ?? filemtime(__DIR__ . '/app/views.php')));
$static = date('c', filemtime(__DIR__ . '/app/views.php'));
$part ??= '';
$slug = fn(string $s): string => trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower($s)), '-');

if (!headers_sent()) {
    header('Content-Type: application/xml; charset=utf-8');
    header('Cache-Control: no-cache');
}
echo '<?xml version="1.0" encoding="UTF-8"?>', "\n";

if ($part === '' && empty($closed)) {
    echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">', "\n";
    echo '  <sitemap><loc>', $site, '/sitemap-pages.xml</loc><lastmod>', $upd, '</lastmod></sitemap>', "\n";
    foreach ($config['kinds'] as $kind => $kc) {
        if (empty($cats[$kind]['products'])) continue;
        echo '  <sitemap><loc>', $site, '/sitemap-', $kind, '.xml</loc><lastmod>', date('c', (int) ($cats[$kind]['updated'] ?? time())), '</lastmod></sitemap>', "\n";
    }
    echo "</sitemapindex>\n";
    return;
}

$pages = [];
if (!empty($closed)) {
    $pages = [['', $static]]; // closed site: only the placeholder
} elseif ($part === 'pages') {
    $pages = [['', $upd], ['dokonlar/', $upd], ['dokonlarga/', $static], ['haqida/', $static], ['maxfiylik/', $static]];
    foreach ($config['kinds'] as $kind => $kc) {
        if (empty($cats[$kind]['products'])) continue;
        $mod = date('c', (int) ($cats[$kind]['updated'] ?? time()));
        $pages[] = [$kc['list'], $mod];
        foreach (array_count_values(array_column($cats[$kind]['products'], 'brand')) as $b => $n) if ($n >= 5) $pages[] = [$kc['list'] . $slug((string) $b) . '/', $mod];
    }
} elseif (isset($config['kinds'][$part])) {
    $kc = $config['kinds'][$part];
    $mod = date('c', (int) ($cats[$part]['updated'] ?? time()));
    foreach ($cats[$part]['products'] ?? [] as $k => $p) {
        if (!preg_match('~^[a-z0-9-]{1,90}$~', (string) $k) || (count($p['offers']) < 2 && empty($p['image']))) continue;
        $pages[] = [$kc['item'] . $k . '/', $mod];
    }
}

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
