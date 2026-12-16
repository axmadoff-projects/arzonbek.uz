<?php
/** Front controller: security headers, routing, honest 404. nginx sends unknown paths here. */
declare(strict_types=1);

require_once __DIR__ . '/app/Store.php';
require_once __DIR__ . '/app/Shop.php';
require_once __DIR__ . '/app/Catalog.php';
require_once __DIR__ . '/app/Search.php';
require_once __DIR__ . '/app/Db.php';
require_once __DIR__ . '/app/Web.php';
require_once __DIR__ . '/app/views.php';
require_once __DIR__ . '/app/layout.php';
require_once __DIR__ . '/app/Auth.php';
require_once __DIR__ . '/app/Inbox.php';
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
if ($reqPath === '/index.php') { header('Location: /', true, 301); exit; }
if ($reqPath === '/ru' || $reqPath === '/ru/index.php') { header('Location: /ru/', true, 301); exit; }
// The design preview is now the real site.
if (preg_match('~^(/ru)?/preview(/.*)?$~', $reqPath, $m)) { header('Location: ' . ($m[1] ?? '') . '/', true, 301); exit; }

$lang = str_starts_with($reqPath, '/ru/') ? 'ru' : 'uz';
$sub = $lang === 'ru' ? substr($reqPath, 4) : substr($reqPath, 1);
W::boot($config, $lang);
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

// Outbound link to a store: only URLs from our catalog (no open redirect).
if (preg_match('~^go/([a-z0-9-]{1,32})/([a-z0-9-]{1,90})/$~', $sub, $m)) {
    $o = W::product($m[2])['offers'][$m[1]] ?? null;
    header('X-Robots-Tag: noindex, nofollow');
    header('Cache-Control: no-store');
    if ($o && preg_match('~^https://~', $o['url'])) {
        $url = $o['url'];
        // Uzbek visitors land on the store's Uzbek page when the store has one.
        if ($lang === 'uz') $url = preg_replace('~^(https://(?:texnomart|alifshop|radius)\.uz)/ru/~', '$1/', $url);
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
if ($sub === '') $page = 'home';
elseif ($sub === 'telefonlar/') $page = 'category';
elseif ($sub === 'televizorlar/') { $page = 'category'; W::useKind('tv'); }
elseif ($sub === 'solishtirish/') $page = 'compare';
elseif ($sub === 'dokonlar/') $page = 'stores';
elseif ($sub === 'haqida/') $page = 'about';
elseif ($sub === 'maxfiylik/') $page = 'privacy';
elseif ($sub === 'dokonlarga/') $page = 'partners';
elseif (preg_match('~^(telefon|televizor)/([a-z0-9-]{1,90})/$~', $sub, $m) && ($pp = W::product($m[2])) && $pp['kind'] === ($m[1] === 'televizor' ? 'tv' : 'phones')) { $page = 'product'; $key = $m[2]; W::useKind($pp['kind']); }
elseif (preg_match('~^(telefonlar|televizorlar|solishtirish|dokonlar|dokonlarga|haqida|maxfiylik|telefon/[a-z0-9-]{1,90}|televizor/[a-z0-9-]{1,90})$~', $sub) && !str_starts_with($sub, 'go/')) {
    header('Location: ' . $reqPath . '/', true, 301); exit; // canonical URLs end with a slash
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
$count = count(W::$cat['products']);
switch ($page) {
    case 'home':
        $ld = [['@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], v_faq_items())]];
        echo v_page('home', W::t('Telefon narxlarini solishtirish | Arzonbek', 'Сравнение цен на телефоны | Arzonbek'),
            W::t("Arzonbek $count ta telefon modelining do‘konlardagi narxini solishtiradi va eng arzonini ko‘rsatadi. Narx tarixi, mavjudlik, do‘konga havola.", "Arzonbek сравнивает цены на $count моделей телефонов в магазинах и показывает самую низкую. История цены, наличие, ссылка на магазин."),
            '', v_home(), $ld);
        break;
    case 'category':
        $lp = W::$config['kinds'][W::$kind]['list'];
        echo v_page('category', W::k('Telefonlar narxi: eng arzonini toping | Arzonbek', 'Цены на телефоны: найдите дешевле | Arzonbek', 'Televizorlar narxi: eng arzonini toping | Arzonbek', 'Цены на телевизоры: найдите дешевле | Arzonbek'),
            W::k("$count ta telefon modeli: Samsung, iPhone, Redmi, Honor va boshqalar. Brend, narx va xotira bo‘yicha filtr, eng arzon narx va do‘konga havola.", "$count моделей телефонов: Samsung, iPhone, Redmi, Honor и другие. Фильтр по бренду, цене и памяти, самая низкая цена и ссылка на магазин.",
                "$count ta televizor modeli: Samsung, LG, Artel, Premier, TCL va boshqalar. Brend, narx va diagonal bo‘yicha filtr, eng arzon narx va do‘konga havola.", "$count моделей телевизоров: Samsung, LG, Artel, Premier, TCL и другие. Фильтр по бренду, цене и диагонали, самая низкая цена и ссылка на магазин."),
            $lp, v_category(), [['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => W::t('Bosh sahifa', 'Главная'), 'item' => W::abs()],
                ['@type' => 'ListItem', 'position' => 2, 'name' => W::k('Telefonlar', 'Телефоны', 'Televizorlar', 'Телевизоры'), 'item' => W::abs($lp)]]]]);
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
                ['@type' => 'ListItem', 'position' => 1, 'name' => W::k('Telefonlar', 'Телефоны', 'Televizorlar', 'Телевизоры'), 'item' => W::abs($lp)],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $p['name'] . ' ' . $mem, 'item' => W::abs($ip)]]],
        ];
        $title = $p['name'] . ' ' . $mem . W::t(' narxi', ' цена');
        $title = mb_strlen($title . ' | Arzonbek') <= 60 ? $title . ' | Arzonbek' : $title;
        echo v_page('product', $title,
            W::t("{$p['name']} $mem: eng arzon narx " . W::price($low) . ', ' . W::inStores(count($offers)) . '. Narx tarixi va do‘konga havola, Arzonbek.', "{$p['name']} $mem: самая низкая цена " . W::price($low) . ', ' . W::inStores(count($offers)) . '. История цены и ссылка на магазин, Arzonbek.'),
            $ip, v_product($key), $ld);
        break;
    case 'compare':
        $keys = is_string($_GET['p'] ?? null) ? array_slice(array_filter(explode(',', $_GET['p']), fn($k) => (bool) preg_match('~^[a-z0-9-]{1,90}$~', $k)), 0, 4) : [];
        echo v_page('compare', W::t('Telefonlarni solishtirish | Arzonbek', 'Сравнение телефонов | Arzonbek'), W::t('2–3 ta telefonni narx va xotira bo‘yicha yonma-yon solishtiring.', 'Сравните 2–3 телефона по цене и памяти.'), 'solishtirish/', v_compare($keys), [], false);
        break;
    case 'stores':
        echo v_page('stores', W::t('Do‘konlar va narxlar manbasi | Arzonbek', 'Магазины и источники цен | Arzonbek'), W::t('Arzonbek qaysi do‘konlardan narx oladi, qanchalik tez yangilaydi va qanday ishlaydi.', 'Из каких магазинов Arzonbek берёт цены, как часто обновляет и как работает.'), 'dokonlar/', v_stores());
        break;
    case 'about':
        echo v_page('about', W::t('Arzonbek haqida: narx solishtiruvchi | Arzonbek', 'Об Arzonbek: сервис сравнения цен'), W::t('Arzonbek — do‘ppi kiygan AI yordamchi: O‘zbekiston do‘konlarida telefon narxlarini solishtiradi.', 'Arzonbek — ИИ-помощник в тюбетейке: сравнивает цены на телефоны в магазинах Узбекистана.'), 'haqida/', v_info('about'));
        break;
    case 'partners':
        if ($leadState === 'bad' || $leadState === 'limit') http_response_code(422);
        echo v_page('partners', W::t('Do‘konlarga: Arzonbekka ulanish | Arzonbek', 'Магазинам: подключение к Arzonbek'), W::t('Narxlaringizni Arzonbekda bepul ko‘rsating: fid yoki API orqali ulanish, so‘rov formasi.', 'Покажите свои цены на Arzonbek бесплатно: подключение по фиду или API, форма заявки.'), 'dokonlarga/', v_partners($leadState, $leadOld));
        break;
    case 'privacy':
        echo v_page('privacy', W::t('Maxfiylik siyosati | Arzonbek', 'Политика конфиденциальности | Arzonbek'), W::t('Arzonbek qanday ma’lumotlarni saqlaydi: ro‘yxatdan o‘tish va cookie yo‘q.', 'Какие данные хранит Arzonbek: без регистрации и cookie.'), 'maxfiylik/', v_info('privacy'));
        break;
}
