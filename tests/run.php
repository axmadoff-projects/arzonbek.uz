<?php
// php tests/run.php: unit tests without network. With TEST_DB_NAME set (CI), also runs the migrations on MySQL.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

use App\App;
use App\Router;

$fail = 0;
function check(bool $ok, string $msg): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; if (!$ok) { $fail++; } }

$config = require ROOT . '/app/config.php';
$config['storage'] = sys_get_temp_dir() . '/arzonbek-test-' . getmypid();

// Router::parse
$p = Router::parse('/ru/smartfony/?x=1');
check($p['lang'] === 'ru' && $p['path'] === '/smartfony/' && $p['redirect'] === null, 'ru prefix stripped');
check(Router::parse('/smartfonlar')['redirect'] === '/smartfonlar/', 'missing slash redirects');
check(Router::parse('/ru/smartfony?a=b')['redirect'] === '/ru/smartfony/?a=b', 'redirect keeps lang and query');
check(Router::parse('/ru')['redirect'] === '/ru/', '/ru redirects to /ru/');
check(Router::parse('/robots.txt')['redirect'] === null, 'files have no slash');
check(Router::parse('//a//b/')['path'] === '/a/b/', 'double slashes collapsed');

// Closed site: everyone but the signed-in owner sees the placeholder
@mkdir($config['storage'], 0700, true);
$app = new App($config);
$r = $app->handle('GET', '/smartfonlar/');
check($r->status === 503 && ($r->headers['X-Robots-Tag'] ?? '') === 'noindex, nofollow', 'closed site: placeholder with 503 + noindex');
check(str_contains($r->body, 'texnik ishlar') && !str_contains($r->body, '<header'), 'closed site: bare maintenance page');
check(str_contains($app->handle('GET', '/robots.txt')->body, "Disallow: /\n"), 'closed site: robots disallows all');
file_put_contents($config['storage'] . '/admin.json', json_encode(['hash' => password_hash('x', PASSWORD_DEFAULT)]));
$owner = new \App\Auth($config['storage']);
$tok = $owner->previewToken(time());
check($app->handle('GET', '/nope/', ['HTTP_COOKIE' => 'a=1; ab_preview=' . $tok])->status === 404, 'closed site: owner cookie opens the site');
check($app->handle('GET', '/nope/', ['HTTP_COOKIE' => 'ab_preview=1.' . str_repeat('0', 64)])->status === 503, 'closed site: forged cookie refused');
check(!$owner->previewValid($owner->previewToken(time() - 9 * 3600), time()), 'closed site: expired cookie refused');
unlink($config['storage'] . '/admin.json');
touch($config['storage'] . '/public.flag');

// Pages
$app = new App($config);
$r = $app->handle('GET', '/');
check($r->status === 200 && str_contains($r->body, 'Arzonbek') && str_contains($r->body, 'lang="uz"'), 'uz home renders');
$r = $app->handle('GET', '/ru/');
check($r->status === 200 && str_contains($r->body, 'lang="ru"') && str_contains($r->body, 'hreflang="uz"'), 'ru home renders with hreflang');
check($app->handle('GET', '/nope/')->status === 404, 'unknown page is 404');
check($app->handle('GET', '/ru/robots.txt')->status === 404, 'robots only at root');
check(str_contains($app->handle('GET', '/robots.txt')->body, 'Disallow: /admin/'), 'robots.txt');
check(json_decode($app->handle('GET', '/health/')->body, true)['db'] === 'missing', 'health without db');
check($app->handle('GET', '/x')->status === 301, 'slash redirect response');

check(\App\Admin::cleanHtml('<p onclick="x">Hi <a href="javascript:1">x</a> <a class="c" href="/ru/">ok</a></p><script>bad()</script>') === '<p>Hi <a>x</a> <a href="/ru/">ok</a></p>bad()', 'SEO html cleaned');

// Migrations split
$parts = \App\Migrator::split("-- c\nCREATE TABLE a (x INT);\nINSERT INTO a VALUES (1);\n");
check(count($parts) === 2, 'migration split');


// Title parser
$t = \App\Title::parse('Apple iPhone 17 8/256GB Черный');
$t2 = \App\Title::parse('Смартфон Apple iPhone 17 256 ГБ, Black');
check($t['key'] === $t2['key'] && $t['name'] === 'Apple iPhone 17 256GB' && $t['color'] === 'black', 'iPhone: same key across stores, RAM ignored');
$s = \App\Title::parse('Samsung Galaxy A36 5G 8/128GB Черный');
check($s['slug'] === 'samsung-galaxy-a36-5g-8-128gb' && $s['ram'] === 8 && $s['storage'] === 128, 'Samsung slug, RAM and storage');
check($s['near'] === \App\Title::parse('Смартфон Samsung Galaxy A36 128 GB Black')['near'], 'near key ignores 5G and RAM');
check(\App\Title::parse('Смартфон Galaxy S26 12/256 GB Cobalt Violet', 'Samsung')['brand'] === 'Samsung', 'brand from Galaxy');
check(\App\Title::parse('Apple iPhone 17 Pro Max 1TB Cosmic Orange')['storage'] === 1024, '1TB');
check(\App\Title::parse('Смартфон Tecno Spark 40 Pro 8/256 ГБ, Ink Black')['family'] === 'Spark 40 Pro', 'colour words after memory dropped');
check(\App\Title::parse('Xiaomi Redmi Note 14 Pro+ 5G 8/256GB Синий')['name'] === 'Xiaomi Redmi Note 14 Pro Plus 5G 8/256GB', 'plus sign');
check(\App\Title::parse('Смартфон Apple iPhone 18 Pro 256GB (eSIM + eSIM) Burgundy')['sim'] === 'esim' && \App\Title::parse('Смартфон Apple iPhone 16 128GB (1 SIM + 1 eSIm) Black')['sim'] === 'sim+esim', 'SIM variant');
check(\App\Title::parse('Смартфон Apple iPhone 16 128GB White (Sim + Esim)')['name'] === 'Apple iPhone 16 128GB', 'SIM note cut from the name');
check(isset(\App\Title::parse('Чехол Mercedes для Iphone 16 pro')['reject']), 'accessory rejected');
check(isset(\App\Title::parse('Смартфон Samsung Galaxy A55 (б/у) 8/128')['reject']), 'used phone rejected');

// robots.txt
$r = new \App\Robots("User-agent: *\nDisallow: *page*\nDisallow: /product/\nAllow: /product/ok\nDisallow: /*?sort=\n\nUser-agent: Yandex\nDisallow: /");
check($r->allowed('https://x.uz/ru/katalog/smartfony/'), 'robots: category allowed');
check(!$r->allowed('https://x.uz/ru/katalog/smartfony/?page=2'), 'robots: *page* blocked anywhere');
check(!$r->allowed('https://x.uz/product/1') && $r->allowed('https://x.uz/product/ok/1'), 'robots: longest rule wins');
check(!$r->allowed('https://x.uz/a?sort=1'), 'robots: query rule');
check((new \App\Robots("User-agent: ArzonbekBot\nDisallow: /\n\nUser-agent: *\nAllow: /"))->allowed('https://x.uz/a') === false, 'robots: own group wins');
check((new \App\Robots(''))->allowed('https://x.uz/a'), 'robots: empty allows');

// Store parsers
$tx = \App\Stores\Texnomart::parseCategory(file_get_contents(__DIR__ . '/fixtures/texnomart-category.html'));
check($tx['phones'] && count($tx['offers']) === 3, 'texnomart: phones page with 3 offers');
check($tx['offers'][0] == ['external_id' => '359559', 'url' => 'https://texnomart.uz/ru/product/detail/359559', 'title' => 'Samsung Galaxy A57 8/256GB Темно-синий', 'brand' => null, 'price' => 6499000, 'in_stock' => true, 'image' => 'https://mini-io-api.texnomart.uz/catalog/product/3595/359559/a.webp'], 'texnomart: offer fields');
check($tx['offers'][2]['in_stock'] === false, 'texnomart: out of stock');
check($tx['links'] === ['/ru/katalog/galaxy-series-a/', '/ru/katalog/holodilniki/', '/ru/katalog/galaxy-a57/'], 'texnomart: category links, deduplicated');
check(\App\Stores\Texnomart::parseCategory(file_get_contents(__DIR__ . '/fixtures/texnomart-other.html'))['phones'] === false, 'texnomart: non-phone page detected');
$mp = \App\Stores\Mediapark::parseCategory(file_get_contents(__DIR__ . '/fixtures/mediapark-category.html'));
check($mp['total'] === 271 && count($mp['offers']) === 2 && $mp['offers'][0]['brand'] === 'Apple' && $mp['offers'][0]['price'] === 20799000, 'mediapark: ItemList in @graph');
$ax = \App\Stores\Asaxiy::parseCategory(file_get_contents(__DIR__ . '/fixtures/asaxiy-category.html'));
check($ax['total'] === 269 && count($ax['offers']) === 2, 'asaxiy: cards and total');
check($ax['offers'][0]['external_id'] === '98192' && $ax['offers'][0]['price'] === 7879000 && $ax['offers'][0]['url'] === 'https://asaxiy.uz/ru/product/smartfon-google-pixel-10a-8-128-gb-obsidian' && $ax['offers'][0]['in_stock'], 'asaxiy: cash price, id, url');
check($ax['offers'][1]['in_stock'] === false && $ax['offers'][1]['title'] === 'Смартфон Apple iPhone 17 256 ГБ, Черный', 'asaxiy: out of stock card');

// Migrations on a real MySQL (CI)
if (getenv('TEST_DB_NAME')) {
    $pdo = \App\Db::connect(['host' => getenv('TEST_DB_HOST') ?: '127.0.0.1', 'name' => getenv('TEST_DB_NAME'), 'user' => getenv('TEST_DB_USER') ?: 'root', 'pass' => getenv('TEST_DB_PASS') ?: 'root']);
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach ($pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN) as $tbl) {
        $pdo->exec("DROP TABLE `$tbl`");
    }
    $pdo->exec('SET FOREIGN_KEY_CHECKS = 1');
    $m = new \App\Migrator($pdo, ROOT . '/migrations');
    check(count($m->run()) > 0, 'migrations applied on MySQL');
    check($m->run() === [], 'migrations are idempotent');
    check((int) $pdo->query('SELECT COUNT(*) FROM stores')->fetchColumn() === 3, 'stores seeded');

    // Catalog: import from two stores, matching and the queue
    $cat = new \App\Catalog($pdo);
    $r1 = $cat->import(1, $tx['offers'], '2026-12-12 10:00:00');
    check($r1['seen'] === 3 && $r1['new'] === 3 && $r1['pending'] === 0, 'import: first store creates models');
    $r2 = $cat->import(2, $mp['offers'], '2026-12-12 10:05:00');
    check($r2['pending'] === 1, 'import: "Galaxy A36" without 5G goes to the queue');
    $r3 = $cat->import(3, $ax['offers'], '2026-12-12 10:10:00');
    $iphone = (int) $pdo->query("SELECT id FROM models WHERE slug = 'apple-iphone-17-256gb'")->fetchColumn();
    check($iphone > 0 && (int) $pdo->query("SELECT COUNT(*) FROM offers WHERE model_id = $iphone")->fetchColumn() === 2, 'import: iPhone 17 256GB linked across stores');
    $cat->refresh('2026-12-12');
    $m = $pdo->query("SELECT min_price, offers_count, stores_count FROM models WHERE slug = 'samsung-galaxy-a36-5g-8-128gb'")->fetch();
    check((int) $m['min_price'] === 5505000 && (int) $m['stores_count'] === 1, 'refresh: min price from linked offers only');
    $pending = $pdo->query("SELECT id, suggested_model_id FROM offers WHERE match_status = 'pending'")->fetch();
    $cat->decide((int) $pending['id'], (int) $pending['suggested_model_id']);
    $cat->refresh('2026-12-12');
    $m = $pdo->query("SELECT min_price, stores_count FROM models WHERE slug = 'samsung-galaxy-a36-5g-8-128gb'")->fetch();
    check((int) $m['min_price'] === 5390000 && (int) $m['stores_count'] === 2, 'admin decision links the offer; cheaper store wins');
    $cat->import(2, $mp['offers'], '2026-12-12 16:00:00');
    check($pdo->query("SELECT match_status FROM offers WHERE id = " . (int) $pending['id'])->fetchColumn() === 'manual', 'parser keeps admin decisions');
    check((int) $pdo->query('SELECT COUNT(*) FROM model_price_daily')->fetchColumn() > 0, 'price chart point saved');
    $cat->import(1, [$tx['offers'][0]], '2026-12-12 18:00:00');
    check((int) $pdo->query("SELECT in_stock FROM offers WHERE store_id = 1 AND external_id = '358322'")->fetchColumn() === 0, 'vanished listings become out of stock');

    // Pages on real data
    $app = new App($config, $pdo);
    $home = $app->handle('GET', '/');
    check($home->status === 200 && str_contains($home->body, 'Samsung Galaxy A36 5G 8/128GB'), 'home lists models');
    $mp = $app->handle('GET', '/ru/smartfony/samsung-galaxy-a36-5g-8-128gb/');
    check($mp->status === 200 && str_contains($mp->body, 'Mediapark') && str_contains($mp->body, '"@type":"AggregateOffer"') && str_contains($mp->body, 'index,follow'), 'model page: offers and Product JSON-LD');
    check($app->handle('GET', '/smartfony/samsung-galaxy-a36-5g-8-128gb/')->status === 404, 'model page: category slug must match the language');
    check($app->handle('GET', '/smartfonlar/')->status === 200 && str_contains($app->handle('GET', '/smartfonlar/?brand=apple')->body, 'noindex,follow'), 'category; filtered view is noindex');
    check($app->handle('GET', '/brend/samsung/')->status === 200 && $app->handle('GET', '/brend/nokia/')->status === 404, 'brand page only with live models');
    check($app->handle('GET', '/arzon/')->status === 200 && $app->handle('GET', '/ru/deshevle/')->status === 200, 'cheap page in both languages');
    check(str_contains($app->handle('GET', '/qidiruv/?q=galaxy')->body, 'Galaxy'), 'search');
    $sm = $app->handle('GET', '/sitemap.xml');
    check(str_contains($sm->body, '/ru/smartfony/samsung-galaxy-a36-5g-8-128gb/') && str_contains($sm->body, 'hreflang="uz"'), 'sitemap with alternates');
    $offerId = (int) $pdo->query('SELECT id FROM offers WHERE in_stock = 1 AND model_id IS NOT NULL LIMIT 1')->fetchColumn();
    $go = $app->handle('GET', "/go/$offerId/", ['REMOTE_ADDR' => '1.2.3.4', 'HTTP_USER_AGENT' => 'Mozilla/5.0']);
    check($go->status === 302 && str_starts_with($go->headers['Location'], 'https://') && (int) $pdo->query('SELECT COUNT(*) FROM clicks')->fetchColumn() === 1, 'go: redirect and click counted');
    $app->handle('GET', '/', ['REMOTE_ADDR' => '1.2.3.4', 'HTTP_USER_AGENT' => 'Mozilla/5.0']);
    $app->handle('GET', '/', ['REMOTE_ADDR' => '1.2.3.4', 'HTTP_USER_AGENT' => 'Googlebot']);
    check((int) $pdo->query("SELECT value FROM stats_daily WHERE metric = 'views'")->fetchColumn() === 1, 'views counted, bots skipped');


    // Bot with a fake Telegram
    $tg = new class('x') extends \App\Telegram {
        public array $sent = [];
        public function call(string $method, array $params = []): array { $this->sent[] = [$method, $params]; return ['ok' => true, 'result' => []]; }
    };
    $bot = new \App\Bot($pdo, $tg, $config);
    $a36 = (int) $pdo->query("SELECT id FROM models WHERE slug = 'samsung-galaxy-a36-5g-8-128gb'")->fetchColumn();
    $bot->handle(['message' => ['chat' => ['id' => 77, 'type' => 'private'], 'from' => ['language_code' => 'ru', 'first_name' => 'T'], 'text' => "/start m$a36"]]);
    check((int) $pdo->query('SELECT COUNT(*) FROM subscriptions WHERE chat_id = 77')->fetchColumn() === 1 && str_contains($tg->sent[0][1]['text'], 'Слежу'), 'bot: /start m<id> subscribes, Russian by language_code');
    $bot->handle(['message' => ['chat' => ['id' => 77, 'type' => 'private'], 'from' => [], 'text' => 'galaxy a36']]);
    check(str_contains(end($tg->sent)[1]['text'], 'Galaxy A36') && end($tg->sent)[1]['reply_markup']['inline_keyboard'][0][0]['callback_data'] === "sub:$a36", 'bot: text search with follow buttons');
    check($bot->notifyDrops() === 0, 'bot: no message without a drop');
    $pdo->exec("UPDATE models SET min_price = min_price - 300000 WHERE id = $a36");
    $tg->sent = [];
    check($bot->notifyDrops() === 1 && str_contains($tg->sent[0][1]['text'], 'Цена снизилась'), 'bot: price drop message');
    check($bot->notifyDrops() === 0, 'bot: the same drop is not sent twice');
    $bot->handle(['callback_query' => ['id' => 'c1', 'from' => ['id' => 77], 'message' => ['chat' => ['id' => 77]], 'data' => "unsub:$a36"]]);
    check((int) $pdo->query('SELECT COUNT(*) FROM subscriptions WHERE chat_id = 77')->fetchColumn() === 0, 'bot: unsubscribe button');

    $adm = $app->handle('GET', '/admin/');
    check($adm->status === 302 && $adm->headers['Location'] === '/admin/login/', 'admin requires login');
    check($app->handle('GET', '/admin/login/')->status === 200, 'admin login page');
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
