<?php
/** Front controller: security headers, routing, honest 404. nginx sends unknown paths here. */
declare(strict_types=1);

require_once __DIR__ . '/app/Store.php';
require_once __DIR__ . '/app/Shop.php';
require_once __DIR__ . '/app/Catalog.php';
require_once __DIR__ . '/app/Search.php';
require_once __DIR__ . '/app/Specs.php';
require_once __DIR__ . '/app/Db.php';
require_once __DIR__ . '/app/Web.php';
require_once __DIR__ . '/app/views.php';
require_once __DIR__ . '/app/layout.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Inbox.php';
require_once __DIR__ . '/app/Assistant.php';
$config = require __DIR__ . '/app/config.php';
$i18n   = require __DIR__ . '/app/i18n.php';

header('Strict-Transport-Security: max-age=31536000');
header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=(), usb=()');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$reqPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

// Closed mode: until the admin opens the site, visitors get the placeholder; a signed-in admin sees everything.
$admin = false;
if (isset($_COOKIE[Auth::COOKIE])) {
    $auth = new Auth($config['storage']);
    $auth->start();
    $admin = $auth->loggedIn();
}
$siteOpen = !empty((new Store($config['storage']))->load('site')['open']);
if (!$siteOpen && !$admin) {
    if ($reqPath === '/sitemap.xml') { $closed = true; require __DIR__ . '/sitemap.php'; exit; }
    if ($reqPath === '/index.php') { header('Location: /', true, 301); exit; }
    if ($reqPath === '/ru' || $reqPath === '/ru/index.php') { header('Location: /ru/', true, 301); exit; }
    $lang = str_starts_with($reqPath, '/ru/') ? 'ru' : 'uz';
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    if ($reqPath === '/' || $reqPath === '/ru/') {
        require_once __DIR__ . '/app/soon/mascot.php';
        $T = (require __DIR__ . '/app/soon/i18n.php')[$lang];
        $config['demo'] = [
            ['iPhone 16 128 GB', [12890000, 12450000, 13190000, 11990000, 12690000]],
            ['Samsung Galaxy S25 256 GB', [11290000, 10790000, 11590000, 10990000, 11890000]],
            ['Xiaomi Redmi Note 14 8/256 GB', [3190000, 2890000, 2990000, 3290000, 2790000]],
        ];
        require __DIR__ . '/app/soon/page.php';
        exit;
    }
    http_response_code(404);
    header('X-Robots-Tag: noindex');
    $T = $i18n[$lang];
    require __DIR__ . '/app/404.php';
    exit;
}
if ($admin) {
    header('Cache-Control: private, no-store');
    if (!$siteOpen) header('X-Robots-Tag: noindex');
}

if ($reqPath === '/sitemap.xml') { require __DIR__ . '/sitemap.php'; exit; }
if (preg_match('~^/sitemap-([a-z]{2,20})\.xml$~', $reqPath, $sm) && ($sm[1] === 'pages' || isset($config['kinds'][$sm[1]]))) { $part = $sm[1]; require __DIR__ . '/sitemap.php'; exit; }
if ($reqPath === '/index.php') { header('Location: /', true, 301); exit; }
if ($reqPath === '/ru' || $reqPath === '/ru/index.php') { header('Location: /ru/', true, 301); exit; }
// The design preview is now the real site.
if (preg_match('~^(/ru)?/preview(/.*)?$~', $reqPath, $m)) { header('Location: ' . ($m[1] ?? '') . '/', true, 301); exit; }

$lang = str_starts_with($reqPath, '/ru/') ? 'ru' : 'uz';
$sub = $lang === 'ru' ? substr($reqPath, 4) : substr($reqPath, 1);
W::boot($config, $lang);
$aiSet = Assistant::settings(new Store($config['storage']));
W::$ai = $aiSet['enabled'] && Assistant::usable($aiSet, $config['storage']);
W::$aiCo = Assistant::PROVIDERS[$aiSet['provider']]['co'];
W::$preview = $admin && !$siteOpen;

// Header search: up to 8 models as JSON. From the database; from the JSON catalogs while it is unavailable.
if ($sub === 'api/search') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: ' . ($admin ? 'private, no-store' : 'public, max-age=300'));
    $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
    $items = [];
    foreach (Search::find(Db::get($config), W::$cats, $q) as $r) {
        $p = ['key' => $r['key'], 'kind' => $r['kind'], 'image' => $r['image'], 'rom' => $r['size'], 'name' => $r['name']];
        $items[] = ['n' => $r['name'] . ' ' . W::size($p), 'u' => W::url($config['kinds'][$r['kind']]['item'] . $r['key'] . '/'), 'p' => W::price($r['low']), 'i' => W::src($p), 'h' => W::ph($p), 's' => $r['stores']];
    }
    if (!$items && mb_strlen($q) >= 3 && !empty($_GET['f'])) Db::event($config, 'miss', ['q' => mb_strtolower($q), 'lang' => $lang], $_SERVER, $admin);
    echo json_encode(['q' => $q, 'items' => $items], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// The Arzonbek assistant: POST {q, h: [{r: u|a, t}]} -> {text, cards} or {error}.
if ($sub === 'api/ask') {
    header('Content-Type: application/json; charset=utf-8');
    header('X-Robots-Tag: noindex');
    header('Cache-Control: private, no-store');
    $reply = function (array $r, int $code = 200) { http_response_code($code); echo json_encode($r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); exit; };
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !Inbox::sameSite($_SERVER)) $reply(['error' => 'bad'], 400);
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 40000), true);
    $q = is_array($in) && is_string($in['q'] ?? null) ? trim(mb_substr($in['q'], 0, Assistant::MAX_Q)) : '';
    if ($q === '') $reply(['error' => 'empty'], 400);
    $store = new Store($config['storage']);
    $set = Assistant::settings($store);
    if (!Assistant::usable($set, $config['storage'])) $set['enabled'] = false;
    $pdo = Db::get($config);
    $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tashkent')))->format('Y-m-d');
    if (!$pdo) $set['enabled'] = false; // without the database nothing counts the spending
    // The limit is by address alone: a script could change its browser name on every request.
    $vh = Db::visitor($config, ['HTTP_USER_AGENT' => ''] + $_SERVER, $day);
    if ($why = Assistant::blocked($set, Assistant::usage($pdo, $day, $vh))) $reply(['error' => $why]);
    $t0 = microtime(true);
    $msgs = Assistant::history($in['h'] ?? []);
    $msgs[] = ['role' => 'user', 'content' => $q];
    if ($set['provider'] === 'claude') {
        require_once __DIR__ . '/app/AskClaude.php';
        $a = AskClaude::answer($config, $pdo, $msgs);
    } else {
        require_once __DIR__ . '/app/AskOpen.php';
        $a = AskOpen::answer($config, $pdo, $msgs, $set['provider'], Assistant::model($set));
    }
    $r = $a['ok'] ? Assistant::render($a['answer']) : ['text' => '', 'cards' => []];
    Assistant::log($pdo, ['day' => $day, 'vh' => $vh, 'lang' => $lang, 'adm' => $admin, 'q' => $q, 'answer' => $a['ok'] ? $a['answer'] : 'ERROR ' . $a['error'],
        'cards' => $r['cards'], 'tools' => $a['tools'], 'tin' => $a['tin'], 'tout' => $a['tout'], 'cost' => $a['cost'], 'ok' => $a['ok'], 'ms' => (int) ((microtime(true) - $t0) * 1000)]);
    if (!$a['ok']) $reply(['error' => in_array($a['error'], ['refusal', 'busy'], true) ? $a['error'] : 'fail']);
    $reply(['text' => $r['text'], 'cards' => array_values(array_filter(array_map(fn($k) => Assistant::card($k, $config), $r['cards'])))]);
}

// Outbound link to a store: only URLs from our catalog (no open redirect).
if (preg_match('~^go/([a-z0-9-]{1,32})/([a-z0-9-]{1,90})/$~', $sub, $m)) {
    $o = W::product($m[2])['offers'][$m[1]] ?? null;
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    if ($o && preg_match('~^https://~', $o['url'])) {
        $url = $o['url'];
        // Uzbek visitors land on the store's Uzbek page when the store has one.
        if ($lang === 'uz') $url = preg_replace('~^(https://(?:texnomart|alifshop|radius)\.uz)/ru/~', '$1/', $url);
        if (($_GET['src'] ?? '') === 'tg' && ($pdo = Db::get($config))) {
            require_once __DIR__ . '/app/Bot.php';
            (new Bot($pdo, fn() => []))->log('go', 0, $m[2]);
        }
        Db::event($config, 'go', ['kind' => W::product($m[2])['kind'] ?? '', 'key' => $m[2], 'store' => $m[1], 'lang' => $lang], $_SERVER, $admin);
        header('Location: ' . $url, true, 302);
        exit;
    }
    http_response_code(404);
}

// Price error report from a model page (form without JS): back to the page with a note.
if ($sub === 'xato/' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $k = Inbox::clean($_POST['key'] ?? '', 90);
    $p = preg_match('~^[a-z0-9-]{1,90}$~', $k) ? W::product($k) : null;
    if (!$p) { header('Location: ' . W::list(), true, 303); exit; }
    $state = 'ok';
    $sid = Inbox::clean($_POST['store'] ?? '', 32);
    $kind = Inbox::clean($_POST['kind'] ?? '', 10);
    if (Inbox::sameSite($_SERVER) && ($_POST['website'] ?? '') === '' && isset($p['offers'][$sid]) && in_array($kind, ['price', 'model', 'stock', 'other'], true)) {
        $ok = (new Inbox(new Store($config['storage'])))->add('reports', ['key' => $k, 'store' => $sid, 'kind' => $kind,
            'note' => Inbox::clean($_POST['note'] ?? '', 300), 'price' => (int) $p['offers'][$sid]['price'], 'lang' => $lang], (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if (!$ok) $state = 'limit';
    }
    header('Location: ' . W::item($k) . '?xato=' . $state . '#narxlar', true, 303);
    exit;
}
$leadState = null; $leadOld = [];
if ($sub === 'dokonlarga/' && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $leadOld = ['shop' => Inbox::clean($_POST['shop'] ?? '', 100), 'site' => Inbox::clean($_POST['site'] ?? '', 200), 'contact' => Inbox::clean($_POST['contact'] ?? '', 100),
        'name' => Inbox::clean($_POST['name'] ?? '', 100), 'text' => Inbox::clean($_POST['text'] ?? '', 1000, true)];
    if (($_POST['website'] ?? '') !== '' || !Inbox::sameSite($_SERVER)) { header('Location: ' . W::url('dokonlarga/') . '?ok=1', true, 303); exit; }
    if ($leadOld['shop'] === '' || mb_strlen(preg_replace('~\D~', '', $leadOld['contact'])) < 7 && !preg_match('~@?[a-z0-9_]{5,}~i', $leadOld['contact'])) {
        $leadState = 'bad';
    } elseif ((new Inbox(new Store($config['storage'])))->add('leads', $leadOld + ['lang' => $lang], (string) ($_SERVER['REMOTE_ADDR'] ?? ''))) {
        header('Location: ' . W::url('dokonlarga/') . '?ok=1', true, 303); exit;
    } else {
        $leadState = 'limit';
    }
}
if ($sub === 'dokonlarga/' && isset($_GET['ok'])) $leadState = 'ok';

$page = null; $key = null;
// Section and product paths from the config: telefonlar/ + telefon/<key>/, televizorlar/ + televizor/<key>/, ...
$itemKind = []; $lists = [];
foreach ($config['kinds'] as $kind => $kc) { $itemKind[rtrim($kc['item'], '/')] = $kind; $lists[] = rtrim($kc['list'], '/'); }
$itemRe = implode('|', array_map('preg_quote', array_keys($itemKind))); $listRe = implode('|', array_map('preg_quote', $lists));
if ($sub === '') $page = 'home';
$brandPage = null;
foreach ($config['kinds'] as $kind => $kc) {
    if ($sub === $kc['list']) { $page = 'category'; W::useKind($kind); break; }
    // Brand page inside a section (/televizorlar/samsung/): only brands with 5+ models; smaller ones live as a filter.
    if (str_starts_with($sub, $kc['list']) && preg_match('~^([a-z0-9-]{1,40})/$~', substr($sub, strlen($kc['list'])), $bm)) {
        W::useKind($kind);
        $bn = W::brandBySlug($bm[1]);
        if ($bn !== null && isset(W::brandPages()[$bn])) { $page = 'category'; $brandPage = $bn; }
        elseif ($bn !== null) { header('Location: ' . W::brandUrl($kind, $bn), true, 301); exit; }
        break;
    }
}
if ($page === 'category' && $brandPage === null && is_string($_GET['brand'] ?? null) && isset(W::brandPages()[$_GET['brand']])) {
    // ?brand=Samsung for a brand with its own page: one address per page.
    $f0 = W::filterFromQuery($_GET);
    header('Location: ' . W::listUrl($f0), true, 301); exit;
}
if ($page === null) {
if ($sub === 'solishtirish/') $page = 'compare';
elseif ($sub === 'dokonlar/') $page = 'stores';
elseif ($sub === 'haqida/') $page = 'about';
elseif ($sub === 'maxfiylik/') $page = 'privacy';
elseif ($sub === 'dokonlarga/') $page = 'partners';
elseif (preg_match('~^(' . $itemRe . ')/([a-z0-9-]{1,90})/$~', $sub, $m) && ($pp = W::product($m[2])) && $pp['kind'] === $itemKind[$m[1]]) { $page = 'product'; $key = $m[2]; W::useKind($pp['kind']); }
elseif (preg_match('~^(' . $listRe . '|solishtirish|dokonlar|dokonlarga|haqida|maxfiylik|(?:' . $itemRe . ')/[a-z0-9-]{1,90})$~', $sub) && !str_starts_with($sub, 'go/')) {
    header('Location: ' . $reqPath . '/', true, 301); exit; // canonical URLs end with a slash
}
}

// A model merged in the admin: its old address leads to the model it joined.
if ($page === null && preg_match('~^(' . $itemRe . ')/([a-z0-9-]{1,90})/$~', $sub, $m) && ($to = W::$overrides['merge'][$m[2]] ?? null) && W::product($to)) {
    header('Location: ' . W::item($to), true, 301); exit;
}
if ($page === null) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $T = $i18n[$lang];
    require __DIR__ . '/app/404.php';
    exit;
}

header('Content-Type: text/html; charset=utf-8');
if (!$admin) header('Cache-Control: no-cache');
$count = W::total();
switch ($page) {
    case 'home':
        $ld = [['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], v_faq_items())]];
        echo v_page('home', W::t('Texnika narxlarini solishtirish | Arzonbek', 'Сравнение цен на технику | Arzonbek'),
            W::t("Arzonbek $count ta texnika modelining do‘konlardagi narxini solishtiradi va eng arzonini ko‘rsatadi. Narx tarixi, mavjudlik, do‘konga havola.", "Arzonbek сравнивает цены на $count моделей техники в магазинах и показывает самую низкую. История цены, наличие, ссылка на магазин."),
            '', v_home(), $ld);
        break;
    case 'category':
        $f = W::filterFromQuery($_GET);
        if ($brandPage !== null) $f['brand'] = $brandPage;
        $lp = W::$config['kinds'][W::$kind]['list'] . ($brandPage !== null ? W::slug($brandPage) . '/' : '');
        // "Show more": the next page of cards only.
        if (isset($_GET['part'])) {
            $list = W::filtered($f);
            $left = max(0, count($list) - $f['page'] * 24);
            header('Content-Type: application/json; charset=utf-8');
            header('X-Robots-Tag: noindex');
            echo json_encode(['html' => v_cards($list, $f['page']), 'left' => $left, 'next' => $left ? W::listUrl($f, ['page' => $f['page'] + 1]) : null], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            exit;
        }
        // Any filter, sort or page 2+ is noindex; the clean section and brand pages are the indexable ones.
        $filtered = $f['q'] !== '' || $f['store'] !== '' || $f['two'] !== '' || $f['price'] !== '' || $f['rom'] !== '' || $f['all'] !== '' || $f['mo'] !== '' || $f['sort'] !== 'best' || $f['page'] > 1 || ($brandPage === null && $f['brand'] !== '');
        $sec = W::kindName(W::$kind); $secL = mb_strtolower($sec);
        $count = count(W::filtered(['page' => 1] + $f));
        if (!W::$cat['products']) $filtered = true; // a section whose first prices are still being collected stays out of the index
        if ($brandPage !== null) {
            $title = W::t("$brandPage " . (W::$config['kinds'][W::$kind]['uz_of'] ?? $secL) . ' narxi | Arzonbek', "$sec $brandPage: цены в магазинах | Arzonbek");
            $desc = W::t("$count ta $brandPage modeli: do‘konlardagi narxlar, eng arzon narx va do‘konga havola.", "$count " . W::plural($count, 'модель', 'модели', 'моделей') . " $brandPage: цены в магазинах, самая низкая цена и ссылка на магазин.");
        } else {
            $title = W::t("$sec narxi: eng arzonini toping | Arzonbek", "Цены: $secL, найдите дешевле | Arzonbek");
            $top = implode(', ', array_slice(array_keys(W::brandPages()), 0, 4));
            $desc = W::t("$count ta model: $top va boshqalar. Brend, narx bo‘yicha filtr, eng arzon narx va do‘konga havola.", "$count " . W::plural($count, 'модель', 'модели', 'моделей') . ": $top и другие. Фильтр по бренду и цене, самая низкая цена и ссылка на магазин.");
        }
        $crumbs = [['@type' => 'ListItem', 'position' => 1, 'name' => W::t('Bosh sahifa', 'Главная'), 'item' => W::abs()],
            ['@type' => 'ListItem', 'position' => 2, 'name' => $sec, 'item' => W::abs(W::$config['kinds'][W::$kind]['list'])]];
        if ($brandPage !== null) $crumbs[] = ['@type' => 'ListItem', 'position' => 3, 'name' => $brandPage, 'item' => W::abs($lp)];
        echo v_page('category', $title, $desc, $lp, v_category($f, $brandPage !== null), [['@type' => 'BreadcrumbList', 'itemListElement' => $crumbs]], !$filtered);
        break;
    case 'product':
        $p = W::product($key);
        Db::event($config, 'view', ['kind' => $p['kind'], 'key' => $key, 'lang' => $lang], $_SERVER, $admin);
        $offers = Catalog::offers($p);
        $low = W::low($p); $high = max(array_column($offers, 'price'));
        $mem = W::size($p);
        $ip = W::$config['kinds'][W::$kind]['item'] . $key . '/';
        $lp = W::$config['kinds'][W::$kind]['list'];
        $ld = [
            ['@type' => 'Product', 'name' => $p['name'] . ' ' . $mem, 'brand' => ['@type' => 'Brand', 'name' => $p['brand']], 'image' => $p['image'] ?: null, 'url' => W::abs($ip),
                'offers' => ['@type' => 'AggregateOffer', 'priceCurrency' => 'UZS', 'lowPrice' => $low, 'highPrice' => $high, 'offerCount' => count($offers),
                    'offers' => array_values(array_map(fn($s, $o) => ['@type' => 'Offer', 'price' => $o['price'], 'priceCurrency' => 'UZS', 'url' => $o['url'],
                        'availability' => 'https://schema.org/' . ($o['avail'] ? 'InStock' : 'OutOfStock'), 'seller' => ['@type' => 'Organization', 'name' => W::store($s)['name']]], array_keys($offers), $offers))]],
            ['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], v_product_faq($key))],
            ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => W::kindName(), 'item' => W::abs($lp)],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $p['name'] . ' ' . $mem, 'item' => W::abs($ip)]]],
        ];
        $title = $p['name'] . ' ' . $mem . W::t(' narxi', ' цена');
        $title = mb_strlen($title . ' | Arzonbek') <= 60 ? $title . ' | Arzonbek' : $title;
        echo v_page('product', $title,
            W::t("{$p['name']} $mem: eng arzon narx " . W::price($low) . ', ' . W::inStores(count($offers)) . '. Narx tarixi va do‘konga havola, Arzonbek.', "{$p['name']} $mem: самая низкая цена " . W::price($low) . ', ' . W::inStores(count($offers)) . '. История цены и ссылка на магазин, Arzonbek.'),
            $ip, v_product($key), $ld, count($p['offers']) > 1 || !empty($p['image']));
        break;
    case 'compare':
        $keys = is_string($_GET['p'] ?? null) ? array_slice(array_filter(explode(',', $_GET['p']), fn($k) => (bool) preg_match('~^[a-z0-9-]{1,90}$~', $k)), 0, 4) : [];
        echo v_page('compare', W::t('Modellarni solishtirish | Arzonbek', 'Сравнение моделей | Arzonbek'), W::t('2–4 ta modelni narx va xususiyatlari bo‘yicha yonma-yon solishtiring.', 'Сравните 2–4 модели по цене и характеристикам.'), 'solishtirish/', v_compare($keys), [], false);
        break;
    case 'stores':
        echo v_page('stores', W::t('Do‘konlar va narxlar manbasi | Arzonbek', 'Магазины и источники цен | Arzonbek'), W::t('Arzonbek qaysi do‘konlardan narx oladi, qanchalik tez yangilaydi va qanday ishlaydi.', 'Из каких магазинов Arzonbek берёт цены, как часто обновляет и как работает.'), 'dokonlar/', v_stores());
        break;
    case 'about':
        echo v_page('about', W::t('Arzonbek haqida: narx solishtiruvchi | Arzonbek', 'Об Arzonbek: сервис сравнения цен'), W::t('Arzonbek — do‘ppi kiygan AI yordamchi: O‘zbekiston do‘konlarida texnika narxlarini solishtiradi.', 'Arzonbek — ИИ-помощник в тюбетейке: сравнивает цены на технику в магазинах Узбекистана.'), 'haqida/', v_info('about'));
        break;
    case 'partners':
        if ($leadState === 'bad' || $leadState === 'limit') http_response_code(422);
        echo v_page('partners', W::t('Do‘konlarga: Arzonbekka ulanish | Arzonbek', 'Магазинам: подключение к Arzonbek'), W::t('Narxlaringizni Arzonbekda bepul ko‘rsating: fid yoki API orqali ulanish, so‘rov formasi.', 'Покажите свои цены на Arzonbek бесплатно: подключение по фиду или API, форма заявки.'), 'dokonlarga/', v_partners($leadState, $leadOld));
        break;
    case 'privacy':
        echo v_page('privacy', W::t('Maxfiylik siyosati | Arzonbek', 'Политика конфиденциальности | Arzonbek'), W::t('Arzonbek qanday ma’lumotlarni saqlaydi: ro‘yxatdan o‘tish va cookie yo‘q.', 'Какие данные хранит Arzonbek: без регистрации и cookie.'), 'maxfiylik/', v_info('privacy'));
        break;
}
