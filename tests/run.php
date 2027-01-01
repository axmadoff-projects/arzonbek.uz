<?php
// php tests/run.php: parser, catalog and page smoke tests, no network.
declare(strict_types=1);
require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Shop.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Specs.php';
require __DIR__ . '/../app/Web.php';
require __DIR__ . '/../app/views.php';
require __DIR__ . '/../app/layout.php';
require __DIR__ . '/../app/Inbox.php';
require __DIR__ . '/../app/Search.php';
require __DIR__ . '/../app/Db.php';
require __DIR__ . '/../app/Insights.php';
require __DIR__ . '/../app/Assistant.php';

$fail = 0;
function check(bool $ok, string $msg): void { global $fail; echo ($ok ? "ok   " : "FAIL ") . $msg . "\n"; if (!$ok) $fail++; }

// Model keys: the same phone from different titles gets one key; accessories are dropped.
$k = fn(string $t) => Shop::phoneKey($t)['key'] ?? null;
check($k('Smartfon Samsung Galaxy S25 12/256GB Navy') === 'samsung-galaxy-s25-12-256', 'key: Samsung with RAM/ROM');
check($k('Смартфон Apple iPhone 16 128GB Black') === $k('Apple iPhone 16 128 GB Pink'), 'key: colour and prefix ignored');
check($k('Xiaomi Redmi Note 14 Pro 8/256 ГБ') === 'redmi-note-14-pro-8-256', 'key: Redmi sub-brand, Cyrillic ГБ');
check($k('Xiaomi Redmi Note 14 Pro+ 5G 8/256GB') === 'redmi-note-14-pro-plus-8-256', 'key: Pro+ is not Pro');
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
$rad = Shop::parseRadius(file_get_contents(__DIR__ . '/fixtures/radius-cards.html'), 'https://radius.uz');
check(count($rad) === 3 && $rad[0]['price'] === 1599000 && str_starts_with($rad[0]['url'], 'https://radius.uz/ru/product/'), 'radius cards: 3 offers, full price (not instalment), url');
$feed = json_encode(['items' => [
    ['id' => '1', 'name' => 'Смартфон Samsung Galaxy A57 8/256 ГБ, Gray', 'price' => 6269000, 'available' => true, 'url_ru' => 'https://asaxiy.uz/ru/product/a57', 'image' => 'https://assets.asaxiy.uz/x.webp', 'installment' => [['months' => 12, 'monthly' => 721000], ['months' => 6, 'monthly' => 1100000]]],
    ['id' => '2', 'name' => 'Смартфон Apple iPhone 16, Black', 'storage_gb' => 128, 'price' => 11189000, 'available' => false, 'url_ru' => 'https://asaxiy.uz/ru/product/i16'],
    ['id' => '3', 'name' => 'Evil', 'price' => 1, 'url_ru' => 'https://evil.example/x'],
    ['id' => '4', 'name' => 'No price', 'url_ru' => 'https://asaxiy.uz/ru/product/np'],
]]);
$tk = fn($t) => Shop::tvKey($t)['key'] ?? null;
check($tk('Телевизор Samsung UE55DU7100UXUZ') === 'samsung-ue55du7100' && $tk('Телевизор Samsung UE55DU7100UXUZ Smart') === 'samsung-ue55du7100', 'tv key: Samsung regional suffix dropped');
check($tk('Телевизор Artel 50PUCH010 Smart TV 50", Чёрный') === $tk('Телевизор Artel A50PUCH010 Черный') && $tk('Телевизор KÖNNEN 43KN100FHS') === $tk('Телевизор Konnen 43KN100FHS 43", Чёрный'), 'tv key: Artel prefix and Können spelling');
check(Shop::tvKey('Телевизор LG OLED55B4RLA Smart')['rom'] === 55 && $tk('Телевизор 85 TV webOS') === null && $tk('Кронштейн для телевизора Samsung 55') === null && $tk('Телевизор Sonor 43SNR/100SV') === 'sonor-43snr100sv', 'tv key: size from code, no code = skip, accessories skipped');
$tb = fn($t) => Shop::tabletKey($t)['key'] ?? null;
check($tb('Планшет Samsung Galaxy Tab A9+ 8/128GB Wi-Fi Graphite') === 'samsung-galaxy-tab-a9-plus-8-128' && $tb('Планшет Samsung TAB A9+ 8+128 WiFi') === 'samsung-galaxy-tab-a9-plus-8-128'
    && $tb('Samsung Galaxy Tab A9+ 8/128GB LTE') === 'samsung-galaxy-tab-a9-plus-lte-8-128', 'tablet key: one model across spellings, LTE is its own model');
check($tb('Apple iPad 11 (A16) 128GB Wi-Fi Blue') === 'apple-ipad-a16-128' && $tb('iPad A16, 128 ГБ Wi-Fi 2025, Синий') === 'apple-ipad-a16-128' && $tb('Apple iPad Air 11 (M3) Wi-Fi 128 GB') === 'apple-ipad-air-11-m3-128', 'tablet key: iPads with chips');
check($tb('Чехол для планшета Samsung Tab A9 128GB') === null && $tb('Детский планшет Blackview Tab 20 Kids 4/64GB') === null && $tb('Смартфон Samsung Galaxy A56 8/256GB') === null && Shop::phoneKey('Планшет Xiaomi Pad 7 8/256GB') === null, 'tablet key: no cases, kids toys or phones; phones skip tablets');
$ck = fn($t) => Shop::codeKey($t, 'ac')['key'] ?? null;
check($ck('Кондиционер Premier PRM-12SHSPA-INV (W)') === 'premier-12shspa' && $ck('Кондиционер Premier-12SHSPA-INV/GL') === 'premier-12shspa' && $ck('Кондиционер PRM-12SHSPA-INV-WS Sahara') === 'premier-12shspa'
    && $ck('Кондиционер Premier PRM-12/SHSPA-INV') === 'premier-12shspa', 'ac key: Premier spellings and colours are one model');
check($ck('Кондиционер Loretto ASW-H12A4/QIC1DI') !== $ck('Кондиционер Loretto ASW-H12A4/QIK1DI') && $ck('Кондиционер AUX ASW-H12A4/QDR') === $ck('Кондиционер AUX-H12A4/QDR')
    && Shop::codeKey('Кондиционер Samsung AR09TXHQASIXUA', 'ac')['rom'] === 9 && $ck('Пульт для кондиционера Samsung AR09') === null, 'ac key: series suffix kept, BTU from code, accessories skipped');
$ak = fn($t) => Shop::audioKey($t)['key'] ?? null;
check($ak('Наушники Apple AirPods Pro 3, белый') === 'apple-airpods-pro-3' && $ak('Беспроводные наушники Xiaomi Redmi Buds 6 Play White') === $ak('Наушники True Wireless Xiaomi Redmi Buds 6 Play, черный')
    && $ak('Наушники Samsung Galaxy Buds3 FE, графит') === 'samsung-galaxy-buds-3-fe' && $ak('Portativ kolonka JBL Go 5, Qora') === null && $ak('Чехол для наушников Apple AirPods 4') === null, 'audio key: colours and type words dropped, speakers and cases skipped');
$wk = fn($t) => Shop::audioKey($t, 'watch')['key'] ?? null;
check($wk('Смарт-часы Apple Watch Series 10 GPS 42, черный') === $wk('Смарт-часы Apple Watch 10 42mm (S/M) GPS Jet Black') && $wk('Смарт часы Honor Choice Watch 2 Pro Black') === 'honor-choice-watch-2-pro'
    && $wk('Ремешок для Apple Watch 45mm') === null && Shop::audioKey('Портативная колонка JBL Flip 6, черный', 'speaker')['key'] === 'jbl-flip-6', 'watch/speaker key: Series, GPS, colours and case size normalised');
$hk = fn($t, $k) => Shop::codeKey($t, $k)['key'] ?? null;
check($hk('Пылесос Samsung VC18M21A0SB/EV', 'vacuum') === 'samsung-vc18m21a0sb' && $hk('Микроволновая печь Samsung MS23K3614AW/BW', 'microwave') === 'samsung-ms23k3614aw' && $hk('Газовая плита Artel Apetito 01-G', 'stove') === 'artel-apetito01g'
    && $hk('Газовая плита Artel Apetito 01-G', 'vacuum') === null, 'appliance key: code; stoves fall back to model words');
check($hk('Утюг Artel ART-SI-281, чёрный / металлик', 'iron') === 'artel-artsi281' && $hk('Электрочайник Artel ART-KE-5802W, белый', 'kettle') === 'artel-artke5802w' && $hk('Варочная панель Ferre BH-31 BR (F)', 'hob') === $hk('Варочная панель Ferre BH-31 B (F)', 'hob'), 'iron, kettle, hob keys');
$lk = fn($t) => Shop::laptopKey($t)['key'] ?? null;
check($lk('Ноутбук Lenovo IdeaPad Slim 3 15AMN8 82XQ01SJRK R5-40/8/512GB Arctic Grey') === 'lenovo-82xq01sjrk' && $lk('Ноутбук Lenovo IdeaPad 3 82XQ01SJRK') === 'lenovo-82xq01sjrk'
    && $lk('Ноутбук HP D9QL6EA') === $lk('Ноутбук HP Laptop Clamshell 24C1 D9QL6EA C5-120U/16/512GB'), 'laptop key: same part number = one model');
check($lk('Ноутбук ASUS Vivobook 15 X1504VAP, 16/512 ГБ, синий') === $lk('Noutbuk ASUS Vivobook 15 X1504VAP Intel Core 7 150U 16GB DDR5 512GB 15.6"') && $lk('Рюкзак для ноутбука HP 15') === null
    && $lk('Noutbuk Apple MacBook Air 13" M5 16/512GB') === $lk('Ноутбук Apple MacBook Air / M5 / 16/512 ГБ / SSD / 13", Starlight'), 'laptop key: code + RAM/SSD without a part number; MacBooks; bags skipped');
check(Shop::tvKey('Телевизор Samsung UE65DU7100UXUZ')['model'] === Shop::tvKey('Телевизор Samsung UE55DU7100UXUZ')['model'], 'tv key: one series for all sizes');

// Search: spellings in Cyrillic and Latin find the same words; database and JSON give the same order.
check(Search::norm('Смартфон Айфон 17 Про 256ГБ') === 'telefon iphone 17 pro 256 gb' && Search::norm('ksiomi redmi') === 'xiaomi redmi' && Search::norm('самсунг галакси с25') === 'samsung galaxy s 25', 'search: norm and aliases');
$sc = ['phones' => ['products' => [
    'apple-iphone-17-256' => ['name' => 'Apple iPhone 17', 'brand' => 'Apple', 'model' => 'iPhone 17', 'rom' => 256, 'ram' => 8, 'image' => '', 'first' => 1, 'offers' => ['a' => ['price' => 12000000, 'avail' => true, 'url' => 'https://a/1'], 'b' => ['price' => 11500000, 'avail' => true, 'url' => 'https://b/1']]],
    'apple-iphone-17-pro-max-256' => ['name' => 'Apple iPhone 17 Pro Max', 'brand' => 'Apple', 'model' => 'iPhone 17 Pro Max', 'rom' => 256, 'ram' => 12, 'image' => '', 'first' => 1, 'offers' => ['a' => ['price' => 20000000, 'avail' => true, 'url' => 'https://a/2']]],
]], 'tv' => ['products' => [
    'samsung-ue55du7100' => ['name' => 'Samsung UE55DU7100', 'brand' => 'Samsung', 'model' => 'UEDU7100', 'rom' => 55, 'ram' => null, 'image' => 'https://x/tv.jpg', 'first' => 1, 'offers' => ['a' => ['price' => 7000000, 'avail' => true, 'url' => 'https://a/3', 'month' => 600000]]],
]]];
$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
Db::use($pdo);
check(Db::syncKind($pdo, 'phones', $sc['phones'], ['apple-iphone-17-256' => ['2026-12-15' => 11600000, '2026-12-16' => 11500000]]) === 2 && Db::syncKind($pdo, 'tv', $sc['tv']) === 1, 'db: sync per kind');
check(Db::syncKind($pdo, 'phones', $sc['phones']) === 2 && (int) $pdo->query('SELECT COUNT(*) FROM price_daily')->fetchColumn() === 2, 'db: re-sync replaces products, keeps history');
Db::syncKind($pdo, 'phones', $sc['phones'], ['apple-iphone-17-256' => ['2026-12-16' => 11500000]]);
$pdo->exec("INSERT INTO price_daily VALUES ('phones', 'apple-iphone-17-256', '2026-12-01', 800000)");
Db::syncKind($pdo, 'phones', $sc['phones'], ['apple-iphone-17-256' => ['2026-12-16' => 11500000]]);
check((int) $pdo->query('SELECT COUNT(*) FROM price_daily')->fetchColumn() === 2, 'db: a misread old price is removed');
check((int) $pdo->query("SELECT low FROM products WHERE pkey = 'apple-iphone-17-256'")->fetchColumn() === 11500000 && (int) $pdo->query("SELECT month FROM products WHERE pkey = 'samsung-ue55du7100'")->fetchColumn() === 600000, 'db: lowest price and instalment');
$fd = Search::find($pdo, [], 'айфон 17'); $fj = Search::find(null, $sc, 'айфон 17');
check(count($fd) === 2 && $fd[0]['key'] === 'apple-iphone-17-256' && array_column($fd, 'key') === array_column($fj, 'key'), 'search: whole-word match first, db = json');
check(array_column(Search::find($pdo, [], 'телевизор самсунг 55'), 'key') === ['samsung-ue55du7100'] && Search::find($pdo, [], 'xyzzy') === [] && Search::find($pdo, [], '  ') === [], 'search: section words, no match, empty');
Db::event(['site_url' => 'https://arzonbek.uz'], 'go', ['kind' => 'tv', 'key' => 'samsung-ue55du7100', 'store' => 'a'], ['HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone)', 'REMOTE_ADDR' => '1.2.3.4']);
Db::event(['site_url' => 'https://arzonbek.uz'], 'go', ['key' => 'x'], ['HTTP_USER_AGENT' => 'Googlebot/2.1', 'REMOTE_ADDR' => '1.2.3.4']);
$ev = $pdo->query('SELECT * FROM events')->fetchAll();
check(count($ev) === 1 && $ev[0]['dev'] === 'm' && strlen($ev[0]['vh']) === 16 && !str_contains(json_encode($ev), '1.2.3.4'), 'db: events skip bots, no IP stored');
Db::use(null);
$pr = Catalog::prune(['products' => ['a' => ['offers' => ['x' => 1, 'gone' => 2]], 'b' => ['offers' => ['gone' => 3]]]], ['x']);
check(array_keys($pr['products']) === ['a'] && array_keys($pr['products']['a']['offers']) === ['x'], 'prune: removed store offers and empty products dropped');
$fd = Shop::parseFeed($feed, 'https://asaxiy.uz');
check(count($fd) === 2 && $fd[0]['month'] === 721000 && $fd[0]['avail'] && !$fd[1]['avail'], 'feed: own links only, lowest monthly, availability');
check($k($fd[1]['name']) === 'apple-iphone-16-128' && $fd[1]['image'] === null, 'feed: memory added from storage_gb');
$os = Shop::parseOpenshop(file_get_contents(__DIR__ . '/fixtures/openshop-cards.html'), 'https://openshop.uz');
check(count($os) === 3 && $os[0]['price'] > 1000000 && str_starts_with($os[0]['url'], 'https://openshop.uz/shop/product/'), 'openshop cards: 3 offers, price, url');
check($cards[0]['month'] === 156750 && $idea[0]['month'] === 236000 && $rad[0]['month'] === 180000 && $os[0]['month'] === 167095, 'instalment per month read from cards (Alif, Idea, Radius, OpenShop)');
check(Catalog::group([['name' => 'Honor X9d 8/256GB', 'price' => 4000000, 'url' => 'u', 'avail' => true, 'month' => 400000]], 1)['honor-x9d-8-256']['offer']['month'] === 400000, 'group: instalment kept in the offer');
check(!isset(Catalog::group([['name' => 'Honor X9d 8/256GB', 'price' => 4000000, 'url' => 'u', 'avail' => true, 'month' => 5000000]], 1)['honor-x9d-8-256']['offer']['month']), 'group: instalment above the price ignored');
check(Shop::phoneKey('Смартфон Samsung Galaxy S26 Ultra SM-S948BZKBSOZ 12/256 ГБ, черный')['key'] === 'samsung-galaxy-s26-ultra-12-256', 'key: part number dropped');
check(Shop::phoneKey('Xiaomi 18 Pro Max, Galaxy Blue, 12/512 GB')['key'] === 'xiaomi-18-pro-max-12-512', 'key: colour between commas dropped');
check(Shop::phoneKey('Смартфон POCO С95 Pro 8/256GB Black (Черный)')['key'] === 'poco-c95-pro-8-256', 'key: Cyrillic С in a model code');
check(Shop::phoneKey('Смартфон Samsung Galaxy A08 4/128GB Green')['key'] === 'samsung-galaxy-a08-4-128', 'key: Idea title');
check(Shop::phoneKey('Смартфон Apple iPhone 17 256 ГБ (nanoSim+eSim), Lavender')['key'] === 'apple-iphone-17-256', 'key: Alif iPhone title');
check(Shop::phoneKey('Смартфон Samsung Galaxy A57 5G 8/256 ГБ, Navy')['key'] === 'samsung-galaxy-a57-8-256', 'key: Alif Samsung title');
$sm = Shop::parseSitemap('<sitemapindex><sitemap><loc>https://a.uz/1.xml</loc></sitemap></sitemapindex>');
check($sm['sitemaps'] === ['https://a.uz/1.xml'] && $sm['urls'] === [], 'sitemap index');
check(Shop::number('12 990 000 so‘m') === 12990000, 'number');
$ld = '<script type="application/ld+json">{"@context":"https://schema.org","@type":"Product","name":"Honor X9c 8/256GB","brand":{"@type":"Brand","name":"Honor"},"offers":{"@type":"Offer","price":"3690000","priceCurrency":"UZS","availability":"https://schema.org/OutOfStock"}}</script>';
$pr = Shop::parseProduct($ld);
check($pr && $pr['price'] === 3690000 && !$pr['avail'] && $pr['brand'] === 'Honor', 'product JSON-LD');

check(Shop::phoneKey('Xiaomi Redmi 17 8/256GB')['key'] !== Shop::phoneKey('Xiaomi Redmi 17 4/256GB')['key']
    && Shop::phoneKey('Apple iPhone 18 Pro 12/256GB')['key'] === Shop::phoneKey('Apple iPhone 18 Pro 256GB')['key'], 'key: Android RAM versions apart, iPhone RAM ignored');
check(Shop::tabletKey('Планшет Samsung SM-X526B Galaxy Tab S10 FE 12/256 ГБ')['key'] === 'samsung-galaxy-tab-s10-fe-lte-12-256', 'tablet key: cellular Samsung code');
check(Shop::codeKey('Вертикальный пылесос Dreame R10S Aqua', 'vacuum')['key'] !== Shop::codeKey('Пылесос Dreame R10S Lite', 'vacuum')['key'], 'vacuum key: line variants apart');
check(Shop::laptopKey('Ноутбук Lenovo LOQ 15IRX10, RTX 5050, 16/512 ГБ')['key'] !== Shop::laptopKey('Ноутбук Lenovo LOQ 15IRX10 / 16 GB / SSD 512 GB / RTX 5060')['key'], 'laptop key: graphics card apart');
$rk = Catalog::rekey(['products' => ['redmi-17-256' => ['offers' => ['a' => ['title' => 'Xiaomi Redmi 17 8/256GB', 'price' => 3, 'avail' => true], 'b' => ['title' => 'Xiaomi Redmi 17 4/256GB', 'price' => 2, 'avail' => true]]]]], 'phones');
check(array_keys($rk['products']) === ['redmi-17-8-256', 'redmi-17-4-256'], 'rekey: stored offers move to the new model');

// The admin loads its own list of files: booting the catalog with only those must work.
preg_match_all("~^require __DIR__ \. '/\.\./(app/\w+\.php)';~m", file_get_contents(__DIR__ . '/../admin/index.php'), $am);
$boot = implode('', array_map(fn($f) => 'require ' . var_export(__DIR__ . '/../' . $f, true) . ';', $am[1])) . 'W::boot(require ' . var_export(__DIR__ . '/../app/config.php', true) . ', "ru"); echo "booted";';
check(count($am[1]) > 5 && shell_exec(escapeshellarg(PHP_BINARY) . ' -r ' . escapeshellarg($boot) . ' 2>&1') === 'booted', 'admin: its file list is enough to boot the catalog');

require __DIR__ . '/../app/IndexNow.php';
$in = json_decode(IndexNow::body(require __DIR__ . '/../app/config.php'), true);
check(is_file(__DIR__ . '/../' . IndexNow::KEY . '.txt') && trim(file_get_contents(__DIR__ . '/../' . IndexNow::KEY . '.txt')) === IndexNow::KEY && in_array('https://arzonbek.uz/ru/telefonlar/', $in['urlList'], true) && $in['host'] === 'arzonbek.uz', 'indexnow: key file and urls');

// Catalog: grouping colours, merging stores, stale offers, history.
$now = 1797000000;
$g = Catalog::group([
    ['name' => 'Honor 600 Pro 12/512GB Orange', 'price' => 10990000, 'url' => 'https://s/1', 'avail' => true, 'image' => null],
    ['name' => 'Honor 600 Pro 12/512GB White', 'price' => 10919000, 'url' => 'https://s/2', 'avail' => true, 'image' => 'https://s/i.jpg'],
    ['name' => 'Honor 600 Pro 12/512GB Black', 'price' => 9000000, 'url' => 'https://s/3', 'avail' => false, 'image' => null],
    ['name' => 'Кабель USB-C 1m', 'price' => 90000, 'url' => 'https://s/4', 'avail' => true, 'image' => null],
], $now);
check(count($g) === 1 && $g['honor-600-pro-12-512']['offer']['price'] === 10919000 && $g['honor-600-pro-12-512']['offer']['colors'] === 3, 'group: cheapest in-stock colour, colours counted');
$cat = Catalog::merge(['products' => []], 'a', $g, $now);
$cat = Catalog::merge($cat, 'b', Catalog::group([['name' => 'Honor 600 Pro 12/512GB', 'price' => 10500000, 'url' => 'https://b/1', 'avail' => true, 'image' => null]], $now), $now);
check(count($cat['products']['honor-600-pro-12-512']['offers']) === 2 && Catalog::best($cat['products']['honor-600-pro-12-512'])[0] === 'b', 'merge: two stores, best is the cheaper');
$sp = Specs::parse('<div class="list__name f-14"><span class="mr-1.5"> Оперативная память (RAM) </span></div> <div class="list__value x">8 ГБ</div><div class="list__name"><span> Процессор </span></div><div class="list__value">A19</div>');
check($sp === ['Оперативная память (RAM)' => '8 ГБ', 'Процессор' => 'A19'], 'specs: parse name/value pairs');
$row = Specs::rows('phones', ['s' => Specs::pick('phones', $sp)], 'uz');
check($row === [['Protsessor', 'A19'], ['Operativ xotira', '8 GB']], 'specs: key rows in map order, uz units');
$pg = '<script type="application/ld+json">{"additionalProperty":[{"name":"Диагональ экрана ","value":"16.2\\""}]}</script><dl><dt><span>Оперативная память (RAM), Гб</span></dt><dd>24</dd></dl>'
    . '<div class="product_typeDetail__a"><h5>Емкость накопителя</h5><span></span></div><div class="product_infoDetail__b">1 ТБ</div>';
check(Specs::rows('laptops', ['s' => Specs::pick('laptops', Specs::parse($pg))], 'ru') === [['Экран', '16.2"'], ['Оперативная память', '24 ГБ'], ['SSD', '1 ТБ']], 'specs: Alif, Idea and Radius pages, other label names, units');
check(Catalog::image(['image' => 'old', 'offers' => ['a' => ['price' => 9, 'avail' => true, 'image' => 'A'], 'b' => ['price' => 5, 'avail' => true, 'image' => 'B'], 'c' => ['price' => 1, 'avail' => false, 'image' => 'C']]]) === 'B' && Catalog::image(['image' => 'old', 'offers' => ['a' => ['price' => 9, 'avail' => true]]]) === 'old', 'image: cheapest in-stock store photo, old one as fallback');
check($cat['products']['honor-600-pro-12-512']['image'] === 'https://s/i.jpg', 'merge: image kept');
$later = Catalog::merge($cat, 'b', [], $now + Catalog::OFFER_TTL + 10);
check(!$later['products'], 'merge: stale offers and empty products dropped');
$h = Catalog::addHistory([], $cat, '2026-12-01');
$cat2 = $cat; $cat2['products']['honor-600-pro-12-512']['offers']['b']['price'] = 10000000;
$h = Catalog::addHistory($h, $cat2, '2026-12-08');
check($h['honor-600-pro-12-512'] === ['2026-12-01' => 10500000, '2026-12-08' => 10000000], 'history: lowest price per day');
check(Catalog::change($h, 'honor-600-pro-12-512', '2026-12-08', 7) === [10500000, 10000000, -500000], 'history: weekly change');

// Pages render from a catalog; outbound links go through /go/; JSON-LD parses.
$config = require __DIR__ . '/../app/config.php';
$config['storage'] = sys_get_temp_dir() . '/arzonbek-test-' . getmypid();
$st = new Store($config['storage']);
$cat['products']['honor-600-pro-12-512']['offers'] = ['texnomart' => $cat['products']['honor-600-pro-12-512']['offers']['b']];
$cat['products']['honor-600-pro-12-512']['offers']['texnomart']['seen'] = time();
$cat['products']['honor-600-pro-12-512']['offers']['texnomart']['month'] = 990000;
foreach (['honor-500-pro-512' => ['Honor 500 Pro', '500 Pro', 9000000], 'honor-400-256' => ['Honor 400', '400', 5000000]] as $kk => [$nm, $md, $pr]) {
    $cat['products'][$kk] = ['name' => $nm, 'brand' => 'Honor', 'model' => $md, 'rom' => (int) substr($kk, -3), 'ram' => 12, 'image' => null, 'first' => 1,
        'offers' => ['texnomart' => ['price' => $pr, 'url' => 'https://texnomart.uz/p/' . $kk, 'title' => $nm, 'avail' => true, 'seen' => time(), 'colors' => 1]]];
}
$st->save($cat, 'phones');
$st->save($h, 'history');
foreach (['uz', 'ru'] as $lang) {
    W::boot($config, $lang);
    $pages = ['home' => ['', v_home()], 'category' => ['telefonlar/', v_category()], 'product' => ['telefon/honor-600-pro-12-512/', v_product('honor-600-pro-12-512')],
        'compare' => ['solishtirish/', v_compare(['honor-600-pro-12-512'])], 'stores' => ['dokonlar/', v_stores()], 'about' => ['haqida/', v_info('about')], 'privacy' => ['maxfiylik/', v_info('privacy')], 'partners' => ['dokonlarga/', v_partners()]];
    foreach ($pages as $name => [$sub, $body]) {
        $html = v_page($name, 'T', 'D', $sub, $body, [], $name !== 'compare');
        preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
        check(is_array(json_decode($m[1] ?? '', true)) && substr_count($html, '<h1') === 1, "$lang $name: renders, one h1, JSON-LD parses");
        if ($name !== 'compare') check(str_contains($html, '<link rel="canonical" href="https://arzonbek.uz' . ($lang === 'ru' ? '/ru/' : '/') . $sub . '">') && substr_count($html, 'hreflang=') >= 3, "$lang $name: canonical + hreflang");
    }
    $pp = v_product('honor-600-pro-12-512');
    check(str_contains($pp, 'href="/go/texnomart/honor-600-pro-12-512/"') && !str_contains($pp, 'https://b/1'), "$lang product: store link via /go/");
    check(str_contains($pp, '10' . "\u{00A0}" . '500' . "\u{00A0}" . '000'), "$lang product: price formatted");
    check(str_contains($pp, 'class="series"') && str_contains($pp, 'class="specs2"') && !str_contains($pp, 'best__mo'), "$lang product: series, specs, no instalment");
    check((W::previous(W::product('honor-600-pro-12-512'))['model'] ?? '') === '500 Pro' && count(v_product_faq('honor-600-pro-12-512')) === 3, "$lang product: previous model and data FAQ");
    check(str_contains($pp, 'action="' . W::url('xato/') . '"') , "$lang product: error report form");
    check(str_contains(v_partners('bad', ['shop' => '<b>']), '&lt;b&gt;'), "$lang partners: old input escaped");
    $fq = W::filterFromQuery(['sort' => 'evil', 'page' => '-3', 'brand' => '<x>', 'price' => '1-2', 'all' => 'yes']);
    check($fq['sort'] === 'best' && $fq['page'] === 1 && $fq['brand'] === '' && $fq['price'] === '1-2' && $fq['all'] === '', "$lang filters: query cleaned");
    $fb = array_key_first(array_count_values(array_column(W::$cat['products'], 'brand')));
    $fl = W::filtered(['brand' => $fb] + W::filterFromQuery(['all' => '1']));
    check($fl && count(array_filter($fl, fn($p) => $p['brand'] !== $fb)) === 0 && str_contains(W::listUrl(W::filterFromQuery([]), ['price' => '0-2000000', 'page' => 2]), '?price=0-2000000&page=2'), "$lang filters: brand filter and URL");
    check(str_contains(v_category(W::filterFromQuery(['sort' => '-price'])), 'id="filters"') && str_contains(v_category(W::filterFromQuery(['brand' => 'Nope'])), 'class="empty"'), "$lang filters: form and empty state");
}
// Inbox: clean fields, daily limit per IP.
check(Inbox::clean("a\x00b\n  c", 10) === 'a b c' && Inbox::clean(['x'], 5) === '' && Inbox::clean("x\ny", 9, true) === "x\ny", 'inbox: clean');
$ib = new Inbox($st, 1765800000);
$okAll = true;
for ($i = 0; $i < Inbox::LIMITS['leads']; $i++) $okAll = $okAll && $ib->add('leads', ['shop' => "S$i"], '1.2.3.4');
check($okAll && !$ib->add('leads', ['shop' => 'X'], '1.2.3.4') && $ib->add('leads', ['shop' => 'Y'], '5.6.7.8'), 'inbox: limit per IP per day');
check(count($st->load('leads')) === 6 && $st->load('leads')[0]['shop'] === 'Y' && !str_contains((string) json_encode($st->load('inbox_rate')), '1.2.3.4'), 'inbox: newest first, IP not stored');
check(Inbox::sameSite(['HTTP_HOST' => 'arzonbek.uz', 'HTTP_ORIGIN' => 'https://arzonbek.uz']) && Inbox::sameSite(['HTTP_HOST' => 'localhost:8099', 'HTTP_REFERER' => 'http://localhost:8099/x']) && !Inbox::sameSite(['HTTP_HOST' => 'arzonbek.uz', 'HTTP_ORIGIN' => 'https://evil.uz']) && !Inbox::sameSite(['HTTP_HOST' => 'arzonbek.uz']), 'inbox: same-site check');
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
foreach (['og-p-uz.jpg', 'og-p-ru.jpg'] as $f) {
    $s = @getimagesize(__DIR__ . '/../assets/' . $f);
    check($s && $s[0] === 1200 && $s[1] === 630, "$f is 1200x630");
}
ob_start(); require __DIR__ . '/../sitemap.php'; $xml = (string) ob_get_clean();
check(simplexml_load_string($xml) !== false, 'sitemap is XML');
check(json_decode((string) file_get_contents(__DIR__ . '/../site.webmanifest')) !== null, 'webmanifest is JSON');


// Insights for the admin
$now = 1800000000;
$ip = ['a' => ['brand' => 'X', 'image' => 'i', 'first' => $now, 'offers' => ['s1' => ['price' => 100, 'avail' => true, 'seen' => $now], 's2' => ['price' => 150, 'avail' => true, 'seen' => $now, 'month' => 20]]],
    'b' => ['brand' => 'Y', 'first' => 0, 'offers' => ['s2' => ['price' => 300, 'avail' => false, 'seen' => 0]]]];
$si = Insights::section($ip, ['a' => ['2027-01-08' => 90, '2027-01-01' => 100]], $now, '2027-01-08', '2027-01-01');
check($si['n'] === 2 && $si['multi'] === 1 && round($si['spread']) == 50 && $si['saving'] === 50 && $si['thin'] === 1 && $si['down'] === 1 && $si['pPhoto'] == 50, 'insights section');
$st = Insights::stores(['phones' => $ip], ['s1', 's2'], $now);
check($st['s1']['wins'] === 1 && $st['s2']['wins'] === 0 && $st['s2']['only'] === 1 && round($st['s2']['overMed']) == 50 && $st['_overlap']['s1']['s2'] === 1, 'insights stores');
check(Insights::median([3, 1, 2]) == 2 && Insights::median([1, 2, 3, 4]) == 2.5, 'median');

// Assistant (no network): settings, limits, history, tools, cards. Own catalog in its own folder.
$config['storage'] = sys_get_temp_dir() . '/arzonbek-ai-test-' . getmypid();
$aiCat = ['products' => []];
foreach (['honor-600-pro-12-512' => ['Honor 600 Pro', 512, [['texnomart', 11000000, 990000], ['idea', 10500000, null]]], 'honor-400-256' => ['Honor 400', 256, [['texnomart', 5000000, null]]],
    'honor-500-pro-512' => ['Honor 500 Pro', 512, [['texnomart', 9000000, null]]]] as $kk => [$nm, $rom, $offs]) {
    $o = [];
    foreach ($offs as [$sid, $pr, $mo]) $o[$sid] = ['price' => $pr, 'url' => "https://$sid.uz/p/$kk", 'title' => $nm, 'avail' => true, 'seen' => time(), 'colors' => 1] + ($mo ? ['month' => $mo] : []);
    $aiCat['products'][$kk] = ['name' => $nm, 'brand' => 'Honor', 'model' => substr($nm, 6), 'rom' => $rom, 'ram' => 12, 'image' => null, 'first' => 1, 'offers' => $o];
}
(new Store($config['storage']))->save($aiCat, 'phones');
W::boot($config, 'ru');
$ast = new Store($config['storage']);
check(Assistant::settings($ast)['enabled'] === false && !Assistant::ready($ast, $config['storage']), 'assistant off by default');
check(Assistant::cost(1000, 1000) === 600, 'assistant cost in micro-dollars');
$set = ['enabled' => true, 'daily_usd' => 1.0, 'per_visitor' => 2];
check(Assistant::blocked($set, ['spent' => 0, 'mine' => 0]) === null && Assistant::blocked($set, ['spent' => 1000000, 'mine' => 0]) === 'budget' && Assistant::blocked($set, ['spent' => 0, 'mine' => 2]) === 'limit', 'assistant limits');
$hh = Assistant::history([['r' => 'a', 't' => 'hi'], ['r' => 'u', 't' => 'q1'], ['r' => 'a', 't' => 'a1'], ['r' => 'x', 't' => 'bad'], ['r' => 'u', 't' => 'q2']]);
check(count($hh) === 2 && $hh[0] === ['role' => 'user', 'content' => 'q1'] && $hh[1]['role'] === 'assistant', 'assistant history: alternating, starts with user, ends before the new question');
$tj = json_encode(Assistant::tools($config));
check(str_contains($tj, 'find_models') && str_contains($tj, 'inputSchema') && !str_contains(Assistant::system($config), '{KINDS}'), 'assistant tools and prompt');
$fm = json_decode(Assistant::run('find_models', ['section' => 'phones', 'max_price' => 9500000, 'sort' => 'cheapest'], $config), true);
check(($fm['models'][0]['key'] ?? '') === 'honor-400-256' && !in_array('honor-600-pro-12-512', array_column($fm['models'], 'key'), true) || ($fm['models'][0]['price'] ?? 0) <= 9500000, 'assistant find_models: budget filter, cheapest first');
$fq = json_decode(Assistant::run('find_models', ['query' => 'honor 400'], $config), true);
check(($fq['models'][0]['key'] ?? '') === 'honor-400-256', 'assistant find_models: text query');
$md = json_decode(Assistant::run('model_details', ['key' => 'honor-600-pro-12-512'], $config), true);
$pp = array_column($md['offers'] ?? [], 'price'); $ps = $pp; sort($ps);
check(count($pp) >= 1 && $pp === $ps && $md['price'] === $pp[0] && ($md['month_from'] === null || $md['month_from'] > 0), 'assistant model_details: offers cheapest first, instalment');
check(isset(json_decode(Assistant::run('model_details', ['key' => 'nope'], $config), true)['error']), 'assistant model_details: unknown key is an error, not a crash');
$rr = Assistant::render("Mana:\n[[honor-400-256]]\n[[fake-key]]\n\n\n\nOk");
check($rr['cards'] === ['honor-400-256'] && !str_contains($rr['text'], '[[') && !str_contains($rr['text'], "\n\n\n"), 'assistant render: known keys become cards');
$cd = Assistant::card('honor-400-256', $config);
check($cd['p'] === W::low(W::product('honor-400-256')) && str_starts_with($cd['g'], '/go/') && str_contains($cd['u'], 'honor-400-256'), 'assistant card');
W::$ai = true;
$html = v_page('home', 'T', 'D', '', v_home(), [], true);
check(str_contains($html, 'id="ask"') && str_contains($html, 'data-ask-open') && str_contains($html, '/ru/api/ask'), 'assistant chat renders when on');
W::$ai = false;
$html = v_page('home', 'T', 'D', '', v_home(), [], true);
check(str_contains($html, 'id="ask"') && str_contains($html, 'data-ai="0"') && str_contains($html, '/ru/api/search'), 'without the AI key the helper searches the catalog');
// Free providers (OpenAI-compatible): settings, tools, and the tool loop against a fake HTTP server.
$ast->save(['enabled' => true, 'provider' => 'gemini', 'models' => []], 'assistant');
$gs = Assistant::settings($ast);
check($gs['provider'] === 'gemini' && Assistant::model($gs) === '' && !Assistant::ready($ast, $config['storage']), 'assistant free provider: not ready without key and model');
file_put_contents(Assistant::keyFile($config['storage'], 'gemini'), json_encode(['key' => 'test-key-not-real-0123456789abcdef']));
$ast->save(['enabled' => true, 'provider' => 'gemini', 'models' => ['gemini' => 'gemini-test-flash']], 'assistant');
check(Assistant::ready($ast, $config['storage']) && !Assistant::hasKey($config['storage'], 'claude'), 'assistant free provider: ready with its own key and model');
$ast->save(['enabled' => true, 'provider' => 'nope'], 'assistant');
check(Assistant::settings($ast)['provider'] === 'claude', 'assistant: unknown provider falls back to claude');
$ot = json_encode(Assistant::openTools($config));
check(str_contains($ot, '"type":"function"') && str_contains($ot, '"parameters"') && !str_contains($ot, 'additionalProperties') && !str_contains($ot, 'minItems'), 'assistant open tools: OpenAI form, no rejected keywords');
if (is_file(__DIR__ . '/../app/vendor/autoload.php')) {
    require_once __DIR__ . '/../app/AskOpen.php';
    require_once __DIR__ . '/../app/vendor/autoload.php';
    $sent = [];
    $mock = new GuzzleHttp\Handler\MockHandler([
        new GuzzleHttp\Psr7\Response(200, [], json_encode(['choices' => [['finish_reason' => 'tool_calls', 'message' => ['role' => 'assistant', 'content' => null,
            'tool_calls' => [['id' => 'c1', 'type' => 'function', 'function' => ['name' => 'find_models', 'arguments' => '{"query":"honor 400"}']]]]]], 'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 10]])),
        new GuzzleHttp\Psr7\Response(200, [], json_encode(['choices' => [['finish_reason' => 'stop', 'message' => ['role' => 'assistant', 'content' => "Mana:\n[[honor-400-256]]"]]], 'usage' => ['prompt_tokens' => 200, 'completion_tokens' => 20]])),
        new GuzzleHttp\Psr7\Response(429, [], '{"error":"quota"}'),
    ]);
    $hs = GuzzleHttp\HandlerStack::create($mock);
    $hs->push(GuzzleHttp\Middleware::history($sent));
    $fake = new GuzzleHttp\Client(['handler' => $hs]);
    $oa = AskOpen::answer($config, null, [['role' => 'user', 'content' => 'honor 400 qancha?']], 'gemini', 'gemini-test-flash', $fake);
    $b2 = json_decode((string) ($sent[1]['request'] ?? null)?->getBody(), true);
    check($oa['ok'] && str_contains($oa['answer'], '[[honor-400-256]]') && $oa['tools'] === ['find_models'] && $oa['tin'] === 300 && $oa['cost'] === 0, 'assistant open: tool loop answers');
    check(($b2['messages'][0]['role'] ?? '') === 'system' && ($b2['messages'][3]['role'] ?? '') === 'tool' && str_contains((string) ($b2['messages'][3]['content'] ?? ''), 'honor-400-256')
        && str_contains((string) $sent[0]['request']->getUri(), 'generativelanguage.googleapis.com/v1beta/openai/chat/completions') && $sent[0]['request']->getHeaderLine('Authorization') !== '', 'assistant open: request shape');
    $ob = AskOpen::answer($config, null, [['role' => 'user', 'content' => 'x']], 'gemini', 'gemini-test-flash', $fake);
    check(!$ob['ok'] && $ob['error'] === 'busy', 'assistant open: 429 means busy');
}
foreach (['Realme Note 80 черный, 4 GB' => 'Realme Note 80, 4 GB', 'Xiaomi Pocket Speaker 2 белая' => 'Xiaomi Pocket Speaker 2', 'Remax RM-100H коричневый' => 'Remax RM-100H', 'LG Серия 5 серый' => 'LG Серия 5', 'Samsung Galaxy A16' => 'Samsung Galaxy A16'] as $in => $want) check(Shop::cleanName($in) === $want, "cleanName $in -> " . Shop::cleanName($in));
@unlink(Assistant::keyFile($config['storage'], 'gemini'));
// Telegram bot: search, card, subscribe, own price, drop alert. No network: calls are recorded.
require_once __DIR__ . '/../app/Bot.php';
Db::use(new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]));
$bpdo = Db::get([]);
$offer = fn($price) => ['price' => $price, 'avail' => true, 'url' => 'https://a.uz/1', 'title' => 't', 'seen' => time()];
W::$cats = ['phones' => ['products' => ['honor-600-12-256' => ['key' => 'honor-600-12-256', 'kind' => 'phones', 'name' => 'Honor 600', 'brand' => 'Honor', 'model' => '600', 'rom' => 256, 'ram' => 12, 'image' => 'https://a.uz/i.jpg', 'offers' => ['idea' => $offer(5000000)]]]]];
W::useKind('phones');
Db::syncKind($bpdo, 'phones', W::$cats['phones']);
$out = [];
$bot = new Bot($bpdo, function (string $m, array $p) use (&$out) { $out[] = [$m, $p]; return ['ok' => $m !== 'sendPhoto']; });
$say = fn(string $t) => $bot->handle(['message' => ['chat' => ['id' => 7, 'type' => 'private'], 'from' => ['language_code' => 'ru'], 'text' => $t]]);
$tap = fn(string $d) => $bot->handle(['callback_query' => ['id' => '1', 'data' => $d, 'from' => [], 'message' => ['chat' => ['id' => 7, 'type' => 'private']]]]);
$id = Bot::id('honor-600-12-256');
$last = function () use (&$out) { return json_encode(end($out)[1], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); };
$say('honor 600');
check(str_contains($last(), "p:$id") && str_contains($last(), 'Нашёл'), 'bot: search answers in the Telegram language');
$say("/start p_$id");
check(end($out)[0] === 'sendMessage' && str_contains($last(), '/ru/go/idea/honor-600-12-256/') && str_contains($last(), "s:$id"), 'bot: deep link shows the card, text when the photo fails');
$tap("t:$id"); $say('9 000 000');
check((int) $bpdo->query('SELECT COUNT(*) FROM tg_subs')->fetchColumn() === 0, 'bot: a target above the price is refused');
$say('4 500 000');
check((int) $bpdo->query('SELECT target FROM tg_subs')->fetchColumn() === 4500000 && $bot->alerts() === 0, 'bot: own price saved, no alert yet');
W::$cats['phones']['products']['honor-600-12-256']['offers']['idea'] = $offer(4400000); W::useKind('phones');
check($bot->alerts() === 1 && str_contains($last(), 'подешевел') && $bot->alerts() === 0, 'bot: one alert per drop');
$bpdo->exec('UPDATE tg_subs SET base = 475150, target = 0');
check($bot->alerts() === 0 && (int) $bpdo->query('SELECT base FROM tg_subs')->fetchColumn() === 4400000, 'bot: a misread saved price is reset silently');
$tap("u:$id");
check((int) $bpdo->query('SELECT COUNT(*) FROM tg_subs')->fetchColumn() === 0, 'bot: unsubscribe');
$n = count($out); $bot->handle(['message' => ['chat' => ['id' => -1, 'type' => 'group'], 'text' => 'x']]);
check(count($out) === $n, 'bot: silent in groups');

// Mini App: Telegram signature, deals, subscriptions, pasted store link, first /start.
require_once __DIR__ . '/../app/Tma.php';
$sign = function (array $d, string $token) { ksort($d); $d['hash'] = hash_hmac('sha256', implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($d), $d)), hash_hmac('sha256', $token, 'WebAppData', true)); return http_build_query($d); };
$init = $sign(['auth_date' => '1000', 'query_id' => 'q', 'user' => '{"id":42}'], '1:tok');
check(Tma::userId($init, '1:tok', 2000) === 42, 'app: signed initData accepted');
check(Tma::userId($init, '1:other', 2000) === 0 && Tma::userId($init . 'x', '1:tok', 2000) === 0 && Tma::userId($init, '1:tok', 1000 + 90000) === 0 && Tma::userId('', '1:tok', 0) === 0, 'app: wrong, changed or old initData refused');
W::$cats['phones']['products']['honor-600-12-256']['offers'] = ['idea' => $offer(5000000), 'alifshop' => $offer(4500000)]; W::useKind('phones');
$d = Tma::deals();
check(count($d) === 1 && $d[0]['diff'] === 500000 && Tma::deals('c') === [], 'app: deals by price band');
check($bot->watch(42, 'honor-600-12-256', 9000000) === 'target' && $bot->watch(42, 'nope') === 'gone' && $bot->watch(42, 'honor-600-12-256', 4000000) === '', 'app: watch checks its input');
check($bot->watched(42)[0]['target'] === 4000000 && $bot->watched(42)[0]['progress'] === 0, 'app: watched list');
$bot->unwatch(42, 'honor-600-12-256');
check($bot->watched(42) === [], 'app: unwatch');
$say('https://a.uz/1?utm=x');
check(str_contains($last(), "s:$id"), 'bot: a pasted store link opens the model');
$bot->handle(['message' => ['chat' => ['id' => 99, 'type' => 'private'], 'from' => [], 'text' => '/start']]);
check(str_contains($last(), 'lang:ru') && str_contains($last(), 'lang:uz'), 'bot: a new person picks the language first');
$n = count($out); $bot->handle(['message' => ['chat' => ['id' => 99, 'type' => 'private'], 'from' => [], 'text' => '/start']]);
check($out[$n][0] === 'sendPhoto' && str_contains(json_encode($out[$n][1]), 'web_app'), 'bot: the menu opens the app');

// Bot designs from the admin page, statistics, broadcast.
$mk = function (array $ui) use ($bpdo, &$out) { return new Bot($bpdo, function (string $m, array $p) use (&$out) { $out[] = [$m, $p]; return ['ok' => true]; }, $ui); };
$start = ['message' => ['chat' => ['id' => 99, 'type' => 'private'], 'from' => [], 'text' => '/start']];
$mk(['design' => 'classic', 'welcome_uz' => 'Salom {stores} <b>'])->handle($start);
check(isset(end($out)[1]['reply_markup']['keyboard']) && str_contains(end($out)[1]['text'], '&lt;b&gt;'), 'bot: classic design has a keyboard, own text is escaped');
$mk(['design' => 'classic'])->handle(['message' => ['chat' => ['id' => 99, 'type' => 'private'], 'from' => [], 'text' => '🔥 Eng foydali']]);
check(str_contains($last(), "p:$id"), 'bot: keyboard button shows the deals');
$mk(['design' => 'list', 'buttons' => ['catalog', 'my'], 'colors' => false])->handle($start);
$kbd = end($out)[1]['reply_markup']['inline_keyboard'];
check(count($kbd) === 3 && count($kbd[0]) === 1 && !str_contains($last(), 'web_app') && !str_contains($last(), 'style'), 'bot: chosen buttons, one per row, no colours');
check((int) $bpdo->query("SELECT COUNT(*) FROM tg_events WHERE type IN ('start','search','card','watch','alert','deals')")->fetchColumn() >= 6, 'bot: events are counted');
$saved = null; $mk([])->broadcast(['uz' => 'a<', 'ru' => '', 'button' => 'deals', 'sent' => 0, 'failed' => 0, 'state' => 'run'], function (array $m) use (&$saved) { $saved = $m; });
check($saved['state'] === 'done' && $saved['sent'] === (int) $bpdo->query('SELECT COUNT(*) FROM tg_users')->fetchColumn() && end($out)[1]['text'] === 'a&lt;', 'bot: broadcast reaches everybody once');

// Catalog navigation: one screen that is rewritten, always with a way back.
$press = function (string $data, array $msg = []) use ($mk) { $mk([])->handle(['callback_query' => ['id' => '1', 'data' => $data, 'from' => [], 'message' => $msg + ['message_id' => 5, 'chat' => ['id' => 99, 'type' => 'private']]]]); };
$g = W::sections()['phones']['group'];
foreach (['cat' => 'g:' . $g, "g:$g" => 'k:phones', 'k:phones' => 'b:phones:', 'b:phones::0' => 'm:'] as $data => $next) {
    $out = []; $press($data);
    check(array_column($out, 0) === ['answerCallbackQuery', 'editMessageText'] && str_contains(json_encode($out[1][1]), $next) && str_contains(json_encode($out[1][1]), '"menu"'), "bot: $data rewrites the screen");
}
$out = []; $press('cat', ['photo' => [['file_id' => 'x']]]);
check(array_column($out, 0) === ['answerCallbackQuery', 'sendMessage', 'deleteMessage'], 'bot: a picture screen is replaced, not piled up');
$out = []; $press('deals');
check(!in_array('editMessageText', array_column($out, 0), true) && !in_array('deleteMessage', array_column($out, 0), true), 'bot: a broadcast button does not eat the message');

// Channel autoposts: what is picked, when it is sent, what a drop is.
require_once __DIR__ . '/../app/Channel.php';
// Post photos: the whole product on white and big enough, or no post.
$pic = function (int $size, int $bg, array $box) {
    $im = imagecreatetruecolor($size, $size);
    imagefill($im, 0, 0, $bg);
    imagefilledrectangle($im, $box[0], $box[1], $box[2], $box[3], 0x333333);
    ob_start(); imagepng($im); return (string) ob_get_clean();
};
$cut = Photo::clean($pic(600, 0xffffff, [200, 50, 400, 550]));
check($cut !== null && getimagesizefromstring($cut)[1] >= 500 && getimagesizefromstring($cut)[0] < 260, 'photo: a product on white is cut out');
check(Photo::clean($pic(600, 0x2255aa, [200, 50, 400, 550])) === null && Photo::clean($pic(300, 0xffffff, [50, 20, 250, 280])) === null
    && Photo::clean($pic(600, 0xffffff, [250, 250, 350, 350])) === null && Photo::clean($pic(600, 0xffffff, [0, 0, 599, 400])) === null && Photo::clean('junk') === null, 'photo: coloured backdrop, small, tiny product and cut-off pictures are refused');
$shot = tempnam(sys_get_temp_dir(), 'shot'); file_put_contents($shot, $cut);
Photo::$source = fn(array $p) => ['file' => $shot, 'url' => $p['image']];
$o = fn(int $price, bool $avail = true) => ['price' => $price, 'avail' => $avail, 'seen' => time(), 'url' => 'https://a.uz/x'];
$ph = fn(string $model, int $a, int $b) => ['kind' => 'phones', 'name' => $model, 'brand' => str_ends_with($model, 'Three') ? 'Vivo' : 'Honor', 'model' => $model, 'rom' => 256, 'ram' => 8, 'image' => 'https://a.uz/i.jpg', 'offers' => ['idea' => $o($a), 'alifshop' => $o($b)]];
$keep = W::$cats;
W::$cats = ['phones' => ['products' => ['one' => $ph('Honor One', 4000000, 4600000), 'two' => $ph('Honor Two', 4200000, 4400000), 'wrong' => $ph('Honor Wrong', 1000000, 9000000)]]];
$sent = [];
$fake = function (string $m, array $p) use (&$sent) { $sent[] = [$m, $p]; return ['ok' => true]; };
$set = ['chat' => '@c', 'enabled' => true, 'slots' => [['10:00', 'gap'], ['14:00', 'duel']], 'drops' => true];
$at = fn(string $t) => new DateTimeImmutable("2026-12-22 $t", new DateTimeZone('Asia/Tashkent'));
$state = [];
$done = Channel::run($set, $state, 'https://t.me/b', $fake, $at('10:03'));
check($done === ['gap: ok'] && $sent[0][0] === 'sendPhoto' && str_contains($sent[0][1]['caption'], 'Honor One') && !str_contains($sent[0][1]['caption'], 'Wrong'), 'channel: the biggest believable gap goes out on time');
check(str_contains(json_encode($sent[0][1]), 'start=p_') && !str_contains(json_encode($sent[0][1]), 'web_app'), 'channel: url buttons only');
check(Channel::run($set, $state, '', $fake, $at('10:08')) === [] && Channel::run($set, $state, '', $fake, $at('16:00')) === [], 'channel: once, and a long missed slot is skipped');
W::$cats['phones']['products']['three'] = $ph('Honor Three', 4300000, 4500000);
$sent = [];
Channel::run($set, $state, '', $fake, $at('14:01'));
check(array_column($sent, 0) === ['sendPhoto', 'sendPoll'] && $sent[0][1]['photo'] instanceof CURLFile && count($sent[1][1]['options']) === 2 && !str_contains($sent[0][1]['caption'], 'Honor One'), 'channel: duel of two fresh models in one picture with a poll');
W::$cats['phones']['products']['three']['offers']['idea']['price'] = 3900000;
$sent = [];
$done = Channel::run($set, $state, '', $fake, $at('15:00'));
check($done === [] && $sent === [], 'channel: a model posted lately is not repeated as a drop');
unset($state['used']['three']);
W::$cats['phones']['products']['three']['offers']['idea']['price'] = 3600000;
$done = Channel::run($set, $state, '', $fake, $at('15:05'));
check($done === ['drop: ok'] && str_contains($sent[0][1]['caption'], 'arzonladi') && Channel::run($set, $state, '', $fake, $at('15:10')) === [], 'channel: a real drop in the same store, once a day');
$g = Channel::compose('gap', [], '');
check(str_contains($g['text'], 'Honor Three 8/256 GB') && str_contains($g['text'], 'Bitta telefon. Farqi ') && str_contains($g['text'], '🔴 <s>') && str_contains($g['text'], 'Alif Shop'), 'channel: the headline says the saving, both prices follow');
$qz = Channel::compose('quiz', [], '');
$sent = [];
Channel::publish($qz, '@c', $fake, 'card');
check(array_column($sent, 0) === ['sendPhoto', 'sendPoll'] && $sent[1][1]['type'] === 'quiz' && $qz['poll']['options'][$qz['poll']['correct']] === W::store('idea')['name'] && $qz['rows'] === [] && !str_contains($qz['text'], 'Idea'), 'channel: the quiz hides the answer and marks the cheaper store');
$wk = Channel::compose('week', [], '');
check($wk && str_contains($wk['text'], 'Hafta yakuni') && $wk['keys'] === [], 'channel: the week summary');
check(Channel::run(['slots' => [['18:00', 'week']], 'drops' => false] + $set, $state, '', $fake, $at('18:01')) === [], 'channel: the week summary waits for Sunday');
$sent = [];
check(Channel::publish($g, '@c', function (string $m, array $p) use (&$sent) { $sent[] = $m; return ['ok' => false, 'description' => 'no']; }, 'card') === 'no' && !in_array('sendMessage', $sent, true), 'channel: a picture post never goes out as bare words');
$src = Photo::$source;
Photo::$source = fn() => null;
check(Channel::compose('gap', [], '') === null && Channel::compose('top', [], '') === null && Channel::compose('product', [], '', 'one') === null, 'channel: without a good photo there is no post');
Photo::$source = $src;
W::$cats['phones']['products']['three-512'] = ['rom' => 512] + W::$cats['phones']['products']['three'];
check(!str_contains(Channel::compose('gap', ['used' => ['three' => time()]], '')['text'], 'Honor Three'), 'channel: another memory size of a posted model waits too');
unset(W::$cats['phones']['products']['three-512']);
$st = [];
$err = Channel::post('gap', $set, $st, '', fn() => ['ok' => false, 'description' => 'no rights']);
check($err === 'no rights' && empty($st['used']) && $st['log'][0]['error'] === 'no rights', 'channel: a refused post is logged, not remembered');
// A post about one model, picked by the admin: picture, every store's price, own words, a button to the shop.
W::$lang = 'uz';
$pp = Channel::compose('product', [], 'https://t.me/b', 'one', 0, 'Zo‘r <narx>');
check($pp && str_contains($pp['text'], W::price(4600000)) && str_contains($pp['text'], '&lt;narx&gt;') && str_contains($pp['rows'][0][0]['url'], '/go/idea/one/?src=tg') && $pp['photos'] === ['https://a.uz/i.jpg'], 'post: cheapest store first, others below, own text escaped, shop button');
$sent = [];
(new Bot($bpdo, $fake))->broadcast(['product' => 'one', 'note' => '', 'uz' => 'x', 'ru' => '', 'button' => '', 'sent' => 0, 'failed' => 0, 'state' => 'run'], function (array $m) use (&$saved) { $saved = $m; });
check($saved['sent'] > 0 && $saved['failed'] === 0 && array_unique(array_column($sent, 0)) === ['sendPhoto'], 'post: reaches bot users with the picture');
$sent = [];
$ok = function (string $m, array $p) use (&$sent) { $sent[] = [$m, $p]; return ['ok' => true, 'result' => ['message_id' => 7]]; };
Channel::publish(['text' => 'x', 'rows' => [], 'photos' => []], '@c', $ok);
Channel::publish(['text' => 'x', 'rows' => [], 'photos' => []], '42', $ok);
check(str_contains($sent[0][1]['text'], 'obuna') && $sent[1][1]['text'] === 'x', 'channel posts are signed, private ones are not');
// Post pictures and samples.
require_once __DIR__ . '/../app/Card.php';
W::$lang = 'uz';
$gp = Channel::compose('gap', [], '');
foreach (array_keys(W::$config['stores']) as $sid) check(is_file(__DIR__ . "/../assets/logos/stores/$sid.png"), "store logo: $sid");
check(Card::logo(W::$config['stores']['uzum']['name']) !== '' && Card::logo('nobody') === '', 'card: store logo by name');
foreach (['card', 'light'] as $th) check(($j = Card::render($gp['card'], $th)) !== null && getimagesizefromstring($j)[0] === 1080, "card: $th gap picture is drawn");
check(Card::render(['label' => 'TOP-5', 'items' => array_fill(0, 5, $gp['card']['items'][0])], 'card') !== null && Card::render(Channel::compose('duel', [], '')['card'], 'light') !== null, 'card: list and duel layouts');
foreach (['four', 'five'] as $k) W::$cats['phones']['products'][$k] = $ph('Honor ' . ucfirst($k), 4100000, 4300000);
$sent = []; $n = 0;
$num = function (string $m, array $p) use (&$sent, &$n) { $sent[] = [$m, $p]; return ['ok' => true, 'result' => ['message_id' => ++$n]]; };
$dset = ['chat' => '@c', 'posts' => ['gap' => [true, '10:00', '', 'card'], 'duel' => [true, '', '', 'text'], 'top' => [true, '', '', 'photo'], 'quiz' => [false, '', '', 'card'], 'week' => [false, '', '', 'card']]];
$st = [];
check(Channel::demo($dset, $st, '', $num, false, 0) === '' && array_column($sent, 0) === ['sendPhoto', 'sendMessage', 'sendPoll', 'sendPhoto', 'sendPhoto', 'sendPoll', 'sendPhoto'] && $sent[0][1]['photo'] instanceof CURLFile && count($st['demo']) === 7 && isset($st['used']['three'], $st['used']['one']), 'demo: one sample per type in its style, the models shown are not posted again soon');
Channel::clearDemo($dset, $st, $num);
check(end($sent)[0] === 'deleteMessage' && empty($st['demo']), 'demo: samples are removed');
$tmp = sys_get_temp_dir() . '/abch' . getmypid(); @mkdir($tmp);
file_put_contents("$tmp/tgchannel.json", json_encode(['slots' => [['09:00', 'gap'], ['21:00', 'gap']]]));
check(Channel::settings($tmp)['slots'] === [['09:00', 'gap', 'card'], ['21:00', 'gap', 'card']], 'channel settings: times saved before are kept');
unlink("$tmp/tgchannel.json"); rmdir($tmp); unlink($shot);
check(count(Channel::settings($tmp)['slots']) === 3, 'channel settings: three posts a day by default');
W::$cats = $keep;

// Site chat: a visitor's message opens a topic, the operator's words in it come back.
require_once __DIR__ . '/../app/Support.php';
$cd = sys_get_temp_dir() . '/ab-chat-' . getmypid(); @mkdir($cd);
$calls = [];
$n = 0;
$tg = function (string $m, array $p) use (&$calls, &$n) { $calls[] = [$m, $p]; return ['ok' => true, 'result' => $m === 'createForumTopic' ? ['message_thread_id' => 9] : ["message_id" => 100 + ++$n]]; };
$sp = new Support($cd, $tg, 1000000);
$tok = str_repeat('a', 32);
check($sp->say($tok, 'Salom', '/', 'uz', false, '1.1.1.1') === 'off', 'chat: no group, nothing sent');
Support::save($cd, ['bind_code' => 'ABCD1234'] + Support::settings($cd));
$grp = ['id' => -100, 'type' => 'supergroup', 'title' => 'Ops', 'is_forum' => true];
$sp->handle(['message' => ['chat' => $grp, 'from' => ['id' => 1], 'text' => '/bind WRONG000']]);
$unbound = !Support::on($cd);
$sp->handle(['message' => ['chat' => $grp, 'from' => ['id' => 1], 'text' => '/bind abcd1234']]);
check($unbound && Support::on($cd) && Support::settings($cd)['forum'], 'chat: the group is bound only by the right code');
$calls = [];
check($sp->say($tok, '<b>Salom', '/', 'uz', false, '1.1.1.1') === 'ok' && array_column($calls, 0) === ['createForumTopic', 'sendMessage'] && $calls[1][1]['message_thread_id'] === 9 && str_contains($calls[1][1]['text'], '&lt;b&gt;Salom'), 'chat: first message opens a room, text is escaped');
$calls = [];
$sp->say($tok, 'yana', '/', 'uz', false, '1.1.1.1');
check(array_column($calls, 0) === ['sendMessage'], 'chat: the same visitor stays in one room');
$msg = ['chat' => $grp, 'is_topic_message' => true, 'message_thread_id' => 9, 'text' => 'Javob'];
$sp->handle(['message' => $msg + ['from' => ['id' => 2, 'is_bot' => true]]]);
$sp->handle(['message' => $msg + ['from' => ['id' => 1]]]);
$sp->handle(['message' => ['chat' => ['id' => -5] + $grp, 'from' => ['id' => 1]] + $msg]);
$a = $sp->answers($tok, 0);
check($a['n'] === 3 && $a['msgs'] === ['Javob'] && $a['unread'] === 0 && $sp->answers($tok, 3)['msgs'] === [] && $sp->answers(str_repeat('b', 32), 0)['msgs'] === [], 'chat: only the operator of the bound group reaches that visitor');
$calls = [];
$sp->say($tok, 'savol', '/', 'uz', false, '1.1.1.1');
$mid = 100 + $n;
$before = $sp->answers($tok, 4);
$react = fn(array $emoji, int $chat = -100) => $sp->handle(['message_reaction' => ['chat' => ['id' => $chat] + $grp, 'message_id' => $mid, 'new_reaction' => array_map(fn($e) => ['type' => 'emoji', 'emoji' => $e], $emoji)]]);
$react(['👀'], -5);
$other = $sp->answers($tok, 4)['unread'];
$react(["\u{270D}"]);
$writing = $sp->answers($tok, 4);
check($before['unread'] === 1 && !$before['typing'] && $other === 1 && $writing['unread'] === 0 && $writing['typing'], 'chat: a reaction marks read, the writing hand shows typing');
$calls = [];
$sp->say($tok, 'ism', '/', 'uz', false, '1.1.1.1', "Sher<zod>\n");
check($calls[0][0] === 'editForumTopic' && str_ends_with($calls[0][1]['name'], '· Sher<zod>') && str_contains($calls[1][1]['text'], 'Имя: Sher&lt;zod&gt;'), 'chat: the name titles the room');
for ($i = 0; $i < Support::PER_MINUTE - 4; $i++) $last = $sp->say($tok, "n$i", '/', 'uz', false, '1.1.1.1');
check($last === 'ok' && $sp->say($tok, 'more', '/', 'uz', false, '1.1.1.1') === 'slow', 'chat: a flood of messages waits');
$new = []; for ($i = 1; $i <= Support::ROOMS_PER_HOUR; $i++) $new[] = $sp->say(md5((string) $i), 'x', '/', 'uz', false, '1.1.1.1');
check(end($new) === 'slow', 'chat: new conversations per address are limited');
$api = fn(string $m, array $p) => ['ok' => true, 'result' => match ($m) { 'getMe' => ['id' => 5, 'username' => 'b'], 'getWebhookInfo' => ['url' => 'https://arzonbek.uz/api/tg.php', 'allowed_updates' => ['message_reaction']], 'getChat' => ['title' => 'Ops', 'is_forum' => true], default => ['status' => 'administrator', 'can_manage_topics' => false] }];
$d = (new Support($cd, $api, 1000000))->diagnose('https://arzonbek.uz');
check(array_column($d, 0) === [true, true, true, true, true, true, false], 'chat check: names the missing right');
$calls = [];
check((new Support($cd, $tg, 1000000))->deleteTopics() === '' && array_unique(array_column($calls, 0)) === ['deleteForumTopic'], 'chat: the topics are deleted on request');
Support::clear($cd);
check(Support::on($cd) && !glob("$cd/chat/*.json"), 'chat clear: conversations go, the group stays');
Support::reset($cd);
check(!Support::on($cd) && !glob("$cd/chat/*.json"), 'chat reset: group and conversations are forgotten');
Support::save($cd, ['chat_id' => -100, 'forum' => true] + Support::settings($cd));
$sp = new Support($cd, $tg, 2000000);
$last = '';
for ($i = 0; $i <= Support::PER_IP_MINUTE; $i++) $last = $sp->say(md5('r' . intdiv($i, 10)), 'x', '/', 'uz', false, '9.9.9.9');
check($last === 'slow' && $sp->say(md5('other'), 'x', '/', 'uz', false, '8.8.8.8') === 'ok', 'chat: one address cannot flood through many rooms');
Support::reset($cd);
@unlink("$cd/chat/index.json"); @rmdir("$cd/chat"); rmdir($cd);

// Full price run: one reader per store at the same time, both end up in one catalog (copy of the code, local feeds).
$up = sys_get_temp_dir() . '/ab-up-' . getmypid();
exec('mkdir -p ' . escapeshellarg("$up/storage") . ' && cp -r ' . escapeshellarg(__DIR__ . '/../app') . ' ' . escapeshellarg(__DIR__ . '/../cron') . ' ' . escapeshellarg($up));
$st = [];
foreach (['one' => 100, 'two' => 200] as $sid => $price) {
    $st[$sid] = ['name' => $sid, 'site' => "https://$sid.test", 'feed_file' => "$sid.json", 'name_skip' => '~^$~', 'pause_ms' => 0];
    file_put_contents("$up/$sid.json", json_encode(['generated_at' => date('c', $made = time() - 7200), 'items' => [['name' => 'Samsung Galaxy S25 12/256GB', 'price' => $price * 100000, 'url' => "https://$sid.test/p"]]]));
}
file_put_contents("$up/app/config.php", '<?php return ' . var_export(['storage' => "$up/storage", 'stores' => $st, 'kinds' => ['phones' => ['file' => 'phones', 'hist' => 'history', 'status' => 'status']]], true) . ';');
$out = (string) shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg("$up/cron/update.php") . ' --no-thumbs --no-specs 2>&1');
$pc = json_decode((string) @file_get_contents("$up/storage/phones.json"), true);
$run = json_decode((string) @file_get_contents("$up/storage/run.json"), true);
check(count($pc['products']['samsung-galaxy-s25-12-256']['offers'] ?? []) === 2 && ($run['readers'] ?? 0) === 2 && is_file("$up/storage/history.json"), 'update: two stores read in parallel into one catalog' . (str_contains($out, 'rror') ? " ($out)" : ''));
check(abs(($pc['products']['samsung-galaxy-s25-12-256']['offers']['one']['seen'] ?? 0) - $made) < 5, 'update: a price file keeps the time it was made');
exec('rm -rf ' . escapeshellarg($up));

// Uzbek pages ask the browser not to offer a translation; the Russian ones stay translatable.
W::boot($config, 'uz'); $hu = v_page('home', 't', 'd', '', '');
W::boot($config, 'ru'); $hr = v_page('home', 't', 'd', '', '');
check(str_contains($hu, '<html lang="uz" translate="no">') && str_contains($hu, 'content="notranslate"') && !str_contains($hr, 'notranslate'), 'uz pages: no translation prompt');

$dk = Shop::parseIdea('<a href="/product/738-televizor-x"> Телевизор Samsung UE55U8001F</a><p>6 708 000 сум</p><span>475 150 сум в месяц</span>', 'https://diskont.uz');
check($dk[0]['price'] === 6708000 && $dk[0]['month'] === 475150, 'a monthly instalment is never the price');

$h = Catalog::addHistory(['x' => ['2026-12-27' => 475150, '2026-12-28' => 6500000]], ['products' => ['x' => ['offers' => ['idea' => ['price' => 6708000, 'avail' => true, 'seen' => 0]]]]], '2026-12-29');
check($h['x'] === ['2026-12-28' => 6500000, '2026-12-29' => 6708000], 'misread prices leave the history');

foreach ($config['kinds'] as $k => $kc) check(is_file(__DIR__ . '/../assets/' . $kc['ph']), "section drawing exists: $k");

// The home slider shows another product of the section every day.
W::boot($config, 'uz');
$o = fn(int $price) => ['price' => $price, 'url' => 'https://x/1', 'image' => 'https://x/i.jpg', 'title' => 't', 'avail' => true, 'seen' => time(), 'colors' => 1];
foreach (['a1' => 'Apple', 'a2' => 'Samsung', 'a3' => 'Honor'] as $kk => $br) W::$cats['phones']['products'][$kk] = ['kind' => 'phones', 'name' => "$br X", 'brand' => $br, 'model' => 'X', 'rom' => 128, 'ram' => 8, 'image' => 'https://x/i.jpg', 'first' => 1, 'offers' => ['texnomart' => $o(2000000), 'idea' => $o(2200000)]];
W::useKind('phones');
$pick = fn(int $d) => array_search('phones', v_home_picks($d), true);
check($pick(0) !== false && $pick(0) !== $pick(1) && $pick(0) === $pick(0), 'home slider: the pick changes with the day');

require __DIR__ . '/../app/Health.php';
$hp = fn(array $prices, int $seen) => ['name' => 'N', 'offers' => array_map(fn($x) => ['price' => $x, 'avail' => true, 'seen' => $seen], $prices)];
$hs = ['a' => ['name' => 'A'], 'b' => ['name' => 'B'], 'c' => ['name' => 'C']];
$r = Health::data(['tv' => ['products' => ['k' => $hp(['a' => 500000, 'b' => 6000000, 'c' => 6500000], 100000)]]], $hs, ['tv' => 40], 100000);
check(array_column($r['problems'], 'type') === ['section', 'price'] && $r['counts'] === ['tv' => 1], 'check: a shrunk section and an instalment-like price are reported');
$ov = fn(array $offers) => array_keys(Catalog::overrides(['products' => ['k' => $hp($offers, 1)]], [])['products']['k']['offers']);
check($ov(['a' => 1699000, 'uzum' => 10000000]) === ['a'] && $ov(['a' => 5000000, 'uzum' => 9000000]) === ['a', 'uzum'] && $ov(['uzum' => 10000000]) === ['uzum'], 'uzum: a placeholder price several times higher is not shown');
$r = Health::data(['tv' => ['products' => ['k' => $hp(['a' => 5000000, 'b' => 6000000], 100000)]]], $hs, [], 100000 + 11 * 3600);
check(array_column($r['problems'], 'type') === ['store', 'store'], 'check: quiet stores are reported, a normal price gap is not');
$r = Health::pages(['/ok', '/500', '/err'], fn($p) => [$p === '/500' ? 500 : 200, $p === '/err' ? '<b>Fatal error</b>' : str_repeat('x', 300)]);
check(array_column($r, 'key') === ['/500', '/err'], 'check: broken pages are reported');

// The home page takes ten sections a day, phones always; a section page says a few sentences of its own.
$ks = array_keys(W::sections());
check(count(v_day_kinds(1, 1)) >= 1 && v_day_kinds(1)[0] === $ks[0] && count(v_day_kinds(1)) === min(10, count($ks)), 'home: a day takes at most ten sections, phones first');
$in = v_intro('Telefonlar', W::$cats['phones']['products']);
check(str_starts_with($in, 'Telefonlar: ') && str_contains($in, 'Eng arzoni ') && str_contains($in, 'eng katta farq'), 'section intro: models, lowest price and the widest gap');

$mc = Shop::parseShopify(file_get_contents(__DIR__ . '/fixtures/shopify-products.json'), 'https://mcbro.uz');
check(array_column($mc, 'name') === ['iPhone 17 Pro 256GB', 'Смартфон Samsung Galaxy Z Flip 8 12/256GB'] && $mc[0]['price'] === 17000000
    && $mc[0]['url'] === 'https://mcbro.uz/products/iphone-17-pro?variant=2', 'shopify: in stock, memory in the name, eSIM-only skipped');

$keep = W::$cats;
$one = fn(string $s) => ['products' => ['braun-x1' => ['kind' => $s, 'offers' => [$s => ['url' => "https://$s.uz/x"]]]]];
W::$cats = ['iron' => $one('iron'), 'steamer' => $one('steamer')] + $keep;
check(W::inKind('braun-x1', 'steamer') && W::product('braun-x1')['kind'] === 'steamer' && !W::inKind('braun-x1', 'phones')
    && W::offer('steamer', 'braun-x1')['url'] === 'https://steamer.uz/x', 'one model code in two sections: each section page and store link works');
W::$cats = $keep;
W::useKind('phones');

$o = fn(int $p) => ['price' => $p, 'avail' => true];
$two = ['iron' => ['products' => ['braun-x1' => ['offers' => ['a' => $o(100), 'b' => $o(120)], 'image' => null], 'artel-f1' => ['offers' => ['a' => $o(100)]]]],
    'steamer' => ['products' => ['braun-x1' => ['offers' => ['b' => $o(110), 'c' => $o(105)], 'image' => 'i.jpg'], 'artel-f1' => ['offers' => ['b' => $o(900)]]]]];
$mv = W::unite($two);
check($mv === ['braun-x1' => 'iron'] && !isset($two['steamer']['products']['braun-x1']) && array_column($two['iron']['products']['braun-x1']['offers'], 'price') === [100, 110, 105]
    && $two['iron']['products']['braun-x1']['image'] === 'i.jpg' && isset($two['steamer']['products']['artel-f1']), 'one model in two sections is united; very different prices stay apart');

require __DIR__ . '/../tools/radius/urls.php';
$rc = require __DIR__ . '/../app/config.php';
check(json_decode((string) file_get_contents(__DIR__ . '/../tools/radius/urls.json'), true) === radius_urls($rc), 'radius: the PC reads every page the config lists (else: php tools/radius/urls.php)');

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
