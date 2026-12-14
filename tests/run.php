<?php
// php tests/run.php: parser, catalog and page smoke tests, no network.
declare(strict_types=1);
require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Shop.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Manual.php';
require __DIR__ . '/../app/Web.php';
require __DIR__ . '/../app/views.php';
require __DIR__ . '/../app/layout.php';

$fail = 0;
function check(bool $ok, string $msg): void { global $fail; echo ($ok ? "ok   " : "FAIL ") . $msg . "\n"; if (!$ok) $fail++; }

// Model keys: the same phone from different titles gets one key; accessories are dropped.
$k = fn(string $t) => Shop::phoneKey($t)['key'] ?? null;
check($k('Smartfon Samsung Galaxy S25 12/256GB Navy') === 'samsung-galaxy-s25-256', 'key: Samsung with RAM/ROM');
check($k('Смартфон Apple iPhone 16 128GB Black') === $k('Apple iPhone 16 128 GB Pink'), 'key: colour and prefix ignored');
check($k('Xiaomi Redmi Note 14 Pro 8/256 ГБ') === 'redmi-note-14-pro-256', 'key: Redmi sub-brand, Cyrillic ГБ');
check($k('Xiaomi Redmi Note 14 Pro+ 5G 8/256GB') === 'redmi-note-14-pro-plus-256', 'key: Pro+ is not Pro');
check($k('Samsung Galaxy A56 5G 8/256Gb') === $k('Samsung Galaxy A56 8/256GB'), 'key: 5G suffix ignored');
check($k('Apple iPhone 16 Pro Max 1TB') === 'apple-iphone-16-pro-max-1024', 'key: 1 TB');
check($k('Чехол для iPhone 16 128GB') === null && $k('Samsung Galaxy S25') === null, 'key: accessory and no memory -> null');
check(Shop::phoneKey('Honor X7a plus 6/128Gb')['name'] === 'Honor X7a Plus', 'name: store spelling kept');

// Category page with a schema.org ItemList.
$items = Shop::parseItemList(file_get_contents(__DIR__ . '/fixtures/itemlist.html'));
check(count($items) === 7 && $items[0]['price'] === 2857000 && $items[0]['avail'], 'itemlist: 7 products, price, stock');
check(str_starts_with($items[0]['url'], 'https://texnomart.uz/') && str_starts_with((string) $items[0]['image'], 'https://'), 'itemlist: url and image');
check(Shop::parseItemList('<html></html>') === [], 'itemlist: empty page');
$cards = Shop::parseCards(file_get_contents(__DIR__ . '/fixtures/alif-cards.html'), 'https://alifshop.uz');
check(count($cards) === 3 && $cards[0]['price'] > 1000000 && str_starts_with($cards[0]['url'], 'https://alifshop.uz/ru/moderated-offer/'), 'alif cards: 3 offers, full price, url');
check(str_starts_with($cards[0]['name'], 'Смартфон') && Shop::phoneKey($cards[0]['name']) !== null, 'alif cards: title gives a phone key');
$idea = Shop::parseIdea(file_get_contents(__DIR__ . '/fixtures/idea-cards.html'), 'https://idea.uz');
check(count($idea) === 3 && $idea[0]['price'] > 500000 && str_starts_with($idea[0]['url'], 'https://idea.uz/product/'), 'idea cards: 3 offers, full price (not instalment), url');
check(str_starts_with((string) $idea[0]['image'], 'https://api.idea.uz/'), 'idea cards: image');
check(Shop::phoneKey('Смартфон Samsung Galaxy A08 4/128GB Green')['key'] === 'samsung-galaxy-a08-128', 'key: Idea title');
check(Shop::phoneKey('Смартфон Apple iPhone 17 256 ГБ (nanoSim+eSim), Lavender')['key'] === 'apple-iphone-17-256', 'key: Alif iPhone title');
check(Shop::phoneKey('Смартфон Samsung Galaxy A57 5G 8/256 ГБ, Navy')['key'] === 'samsung-galaxy-a57-256', 'key: Alif Samsung title');
$sm = Shop::parseSitemap('<sitemapindex><sitemap><loc>https://a.uz/1.xml</loc></sitemap></sitemapindex>');
check($sm['sitemaps'] === ['https://a.uz/1.xml'] && $sm['urls'] === [], 'sitemap index');
check(Shop::number('12 990 000 so‘m') === 12990000, 'number');
$ld = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Honor X9c 8/256GB","brand":{"@type":"Brand","name":"Honor"},"offers":{"@type":"Offer","price":"3690000","priceCurrency":"UZS","availability":"https://schema.org/OutOfStock"}}</script>';
$pr = Shop::parseProduct($ld);
check($pr && $pr['price'] === 3690000 && !$pr['avail'] && $pr['brand'] === 'Honor', 'product JSON-LD');

// Catalog: grouping colours, merging stores, stale offers, history.
$now = 1797000000;
$g = Catalog::group([
    ['name' => 'Honor 600 Pro 12/512GB Orange', 'price' => 10990000, 'url' => 'https://s/1', 'avail' => true, 'image' => null],
    ['name' => 'Honor 600 Pro 12/512GB White', 'price' => 10919000, 'url' => 'https://s/2', 'avail' => true, 'image' => 'https://s/i.jpg'],
    ['name' => 'Honor 600 Pro 12/512GB Black', 'price' => 9000000, 'url' => 'https://s/3', 'avail' => false, 'image' => null],
    ['name' => 'Кабель USB-C 1m', 'price' => 90000, 'url' => 'https://s/4', 'avail' => true, 'image' => null],
], $now);
check(count($g) === 1 && $g['honor-600-pro-512']['offer']['price'] === 10919000 && $g['honor-600-pro-512']['offer']['colors'] === 3, 'group: cheapest in-stock colour, colours counted');
$cat = Catalog::merge(['products' => []], 'a', $g, $now);
$cat = Catalog::merge($cat, 'b', Catalog::group([['name' => 'Honor 600 Pro 12/512GB', 'price' => 10500000, 'url' => 'https://b/1', 'avail' => true, 'image' => null]], $now), $now);
check(count($cat['products']['honor-600-pro-512']['offers']) === 2 && Catalog::best($cat['products']['honor-600-pro-512'])[0] === 'b', 'merge: two stores, best is the cheaper');
check($cat['products']['honor-600-pro-512']['image'] === 'https://s/i.jpg', 'merge: image kept');
$later = Catalog::merge($cat, 'b', [], $now + Catalog::OFFER_TTL + 10);
check(!$later['products'], 'merge: stale offers and empty products dropped');
$h = Catalog::addHistory([], $cat, '2026-12-01');
$cat2 = $cat; $cat2['products']['honor-600-pro-512']['offers']['b']['price'] = 10000000;
$h = Catalog::addHistory($h, $cat2, '2026-12-08');
check($h['honor-600-pro-512'] === ['2026-12-01' => 10500000, '2026-12-08' => 10000000], 'history: lowest price per day');
check(Catalog::change($h, 'honor-600-pro-512', '2026-12-08', 7) === [10500000, 10000000, -500000], 'history: weekly change');

// Manual prices: checked input, applied as offers, old ones ignored.
$mcfg = ['manual' => ['mediapark' => ['name' => 'Mediapark', 'host' => 'mediapark.uz']]];
$mp = ['honor-600-pro-512' => []];
check(is_string(Manual::clean(['store' => 'mediapark', 'key' => 'honor-600-pro-512', 'price' => '9 900 000', 'url' => 'https://evil.uz/x'], $mcfg, $mp, $now)), 'manual: link must be on the store host');
$me = Manual::clean(['store' => 'mediapark', 'key' => 'honor-600-pro-512', 'price' => '9 900 000', 'url' => 'https://mediapark.uz/products/view/1', 'avail' => '1'], $mcfg, $mp, $now);
check(is_array($me) && $me['price'] === 9900000, 'manual: price parsed');
$mc = Manual::apply($cat, [$me], $now);
check(($mc['products']['honor-600-pro-512']['offers']['mediapark']['price'] ?? 0) === 9900000 && Catalog::best($mc['products']['honor-600-pro-512'])[0] === 'mediapark', 'manual: applied and can be the best');
check(!isset(Manual::apply($cat, [$me], $now + Manual::MAX_AGE + 1)['products']['honor-600-pro-512']['offers']['mediapark']), 'manual: old price ignored');

// Pages render from a catalog; outbound links go through /go/; JSON-LD parses.
$config = require __DIR__ . '/../app/config.php';
$config['storage'] = sys_get_temp_dir() . '/arzonbek-test-' . getmypid();
$st = new Store($config['storage']);
$cat['products']['honor-600-pro-512']['offers'] = ['texnomart' => $cat['products']['honor-600-pro-512']['offers']['b']];
$cat['products']['honor-600-pro-512']['offers']['texnomart']['seen'] = time();
$st->save($cat, 'phones');
$st->save($h, 'history');
foreach (['uz', 'ru'] as $lang) {
    W::boot($config, $lang);
    $pages = ['home' => ['', v_home()], 'category' => ['telefonlar/', v_category()], 'product' => ['telefon/honor-600-pro-512/', v_product('honor-600-pro-512')],
        'compare' => ['solishtirish/', v_compare(['honor-600-pro-512'])], 'stores' => ['dokonlar/', v_stores()], 'about' => ['haqida/', v_info('about')], 'privacy' => ['maxfiylik/', v_info('privacy')]];
    foreach ($pages as $name => [$sub, $body]) {
        $html = v_page($name, 'T', 'D', $sub, $body, [], $name !== 'compare');
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        check(is_array(json_decode($m[1] ?? '', true)) && substr_count($html, '<h1') === 1, "$lang $name: renders, one h1, JSON-LD parses");
        if ($name !== 'compare') check(str_contains($html, '<link rel="canonical" href="https://arzonbek.uz' . ($lang === 'ru' ? '/ru/' : '/') . $sub . '">') && substr_count($html, 'hreflang=') >= 3, "$lang $name: canonical + hreflang");
    }
    $pp = v_product('honor-600-pro-512');
    check(str_contains($pp, 'href="/go/texnomart/honor-600-pro-512/"') && !str_contains($pp, 'https://b/1'), "$lang product: store link via /go/");
    check(str_contains($pp, '10' . "\u{00A0}" . '500' . "\u{00A0}" . '000'), "$lang product: price formatted");
}
array_map('unlink', glob($config['storage'] . '/*.json'));
@rmdir($config['storage']);

// 404, sitemap, og images.
$i18n = require __DIR__ . '/../app/i18n.php';
check(array_keys($i18n['uz']) === array_keys($i18n['ru']), 'i18n: same keys');
foreach (['uz', 'ru'] as $lang) {
    $T = $i18n[$lang];
    ob_start(); require __DIR__ . '/../app/404.php'; $nf = (string) ob_get_clean();
    check(str_contains($nf, 'noindex') && str_contains($nf, $T['nf_h']), "$lang: 404 page");
}
foreach (['og-uz.jpg', 'og-ru.jpg'] as $f) {
    $s = @getimagesize(__DIR__ . '/../assets/' . $f);
    check($s && $s[0] === 1200 && $s[1] === 630, "$f is 1200x630");
}
ob_start(); require __DIR__ . '/../sitemap.php'; $xml = (string) ob_get_clean();
check(simplexml_load_string($xml) !== false, 'sitemap is XML');
check(json_decode((string) file_get_contents(__DIR__ . '/../site.webmanifest')) !== null, 'webmanifest is JSON');

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
