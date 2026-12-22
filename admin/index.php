<?php
/**
 * Arzonbek admin: /admin/?p=dashboard|sections|stores|products|analytics|runs|inbox|bot|settings
 * Sign-in (password set on the server: php8.3 cron/admin-password.php). Numbers come from our own database only.
 * While the site is closed, everybody sees the placeholder and a signed-in admin sees the real site.
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent');
require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Auth.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Search.php';
require __DIR__ . '/../app/Db.php';
require __DIR__ . '/../app/Stats.php';
require __DIR__ . '/../app/Insights.php';
require __DIR__ . '/../app/Assistant.php';
require __DIR__ . '/../app/Web.php';
require __DIR__ . '/../app/Bot.php';
require __DIR__ . '/ui.php';
$config = require __DIR__ . '/../app/config.php';

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header("Content-Security-Policy: frame-ancestors 'none'; base-uri 'self'; object-src 'none'; form-action 'self'");
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

$store = new Store($config['storage']);
$auth = new Auth($config['storage']);
$auth->start();
$msg = null; $err = null;
$page = preg_match('~^[a-z]{3,12}$~', (string) ($_GET['p'] ?? '')) ? $_GET['p'] : 'dashboard';
$back = fn(string $p, string $ok, array $q = []) => '/admin/?' . http_build_query(['p' => $p] + $q + ['ok' => $ok]);

/** Admin actions journal (who did what is always the admin; we keep what and when). */
$log = function (string $what) use ($store): void {
    $l = $store->load('admin_log') ?? [];
    array_unshift($l, ['at' => time(), 'what' => mb_substr($what, 0, 300)]);
    $store->save(array_slice($l, 0, 500), 'admin_log');
};

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'login') {
        $r = $auth->login((string) ($_POST['password'] ?? ''), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($r === true) { header('Location: /admin/', true, 303); exit; }
        $err = $r;
    } elseif ($auth->loggedIn() && $auth->checkCsrf($_POST['csrf'] ?? null)) {
        if ($act === 'logout') { $auth->logout(); header('Location: /admin/', true, 303); exit; }
        if ($act === 'open' || $act === 'close') {
            $site = $store->load('site') ?? [];
            $site['open'] = $act === 'open';
            $site['changed'] = time();
            $store->save($site, 'site');
            $log($act === 'open' ? 'Сайт открыт для всех' : 'Сайт закрыт заглушкой');
            header('Location: ' . $back('settings', $act), true, 303); exit;
        }
        if ($act === 'sections') {
            $cfg = [];
            foreach ($config['kinds'] as $kind => $_) $cfg[$kind] = ['hidden' => !empty($_POST['hidden'][$kind]), 'order' => max(0, min(99, (int) ($_POST['order'][$kind] ?? 50)))];
            $store->save($cfg, 'sections');
            $log('Настройки разделов: ' . json_encode($cfg, JSON_UNESCAPED_UNICODE));
            header('Location: ' . $back('sections', 'saved'), true, 303); exit;
        }
        $key = preg_match('~^[a-z0-9-]{1,90}$~', (string) ($_POST['key'] ?? '')) ? $_POST['key'] : '';
        if ($key !== '' && in_array($act, ['hide', 'unhide', 'merge', 'unmerge'], true)) {
            $ov = $store->load('overrides') ?? ['merge' => [], 'hide' => []];
            $ov += ['merge' => [], 'hide' => []];
            if ($act === 'hide') { $ov['hide'][$key] = true; $log("Скрыт товар $key"); }
            if ($act === 'unhide') { unset($ov['hide'][$key]); $log("Показан товар $key"); }
            if ($act === 'unmerge') { unset($ov['merge'][$key]); $log("Расклеен товар $key"); }
            if ($act === 'merge') {
                $to = preg_match('~^[a-z0-9-]{1,90}$~', (string) ($_POST['to'] ?? '')) ? $_POST['to'] : '';
                W::boot($config, 'ru');
                $a = W::product($key); $b = $to !== '' ? W::product($to) : null;
                if (!$a || !$b || $to === $key || $a['kind'] !== $b['kind'] || isset($ov['merge'][$to])) {
                    header('Location: ' . $back('products', 'merge-bad', ['k' => $key]), true, 303); exit;
                }
                $ov['merge'][$key] = $to;
                foreach ($ov['merge'] as $f => $t) if ($t === $key) $ov['merge'][$f] = $to; // keep chains one step long
                $log("Склеен $key → $to");
                $store->save($ov, 'overrides');
                header('Location: ' . $back('products', 'merged', ['k' => $to]), true, 303); exit;
            }
            $store->save($ov, 'overrides');
            header('Location: ' . $back('products', $act, ['k' => $key]), true, 303); exit;
        }
        if ($act === 'ai') {
            $cur = Assistant::settings($store);
            $prov = isset(Assistant::PROVIDERS[$_POST['provider'] ?? '']) ? $_POST['provider'] : $cur['provider'];
            $new = ['enabled' => !empty($_POST['enabled']), 'daily_usd' => max(0, min(100, round((float) str_replace(',', '.', (string) ($_POST['daily_usd'] ?? '1')), 2))), 'per_visitor' => max(1, min(500, (int) ($_POST['per_visitor'] ?? 20))),
                'provider' => $prov, 'models' => $cur['models']];
            $store->save($new, 'assistant');
            $log('Помощник: ' . ($new['enabled'] ? 'включён' : 'выключен') . ', ' . Assistant::PROVIDERS[$prov]['name'] . ", лимит \${$new['daily_usd']}/день, {$new['per_visitor']} вопросов на посетителя");
            header('Location: ' . $back('assistant', 'saved'), true, 303); exit;
        }
        $aiProv = isset(Assistant::PROVIDERS[$_POST['prov'] ?? '']) ? (string) $_POST['prov'] : 'claude';
        if ($act === 'ai-key') {
            $k = trim((string) ($_POST['api_key'] ?? ''));
            $file = Assistant::keyFile($config['storage'], $aiProv);
            if ($k === '' || !preg_match(Assistant::PROVIDERS[$aiProv]['key'], $k)) { header('Location: ' . $back('assistant', 'key-bad'), true, 303); exit; }
            file_put_contents($file, json_encode(['key' => $k, 'at' => time()]), LOCK_EX);
            @chmod($file, 0600);
            $log('Помощник: сохранён API-ключ ' . Assistant::PROVIDERS[$aiProv]['name']);
            header('Location: ' . $back('assistant', $aiProv === 'claude' ? 'key-saved' : 'key-saved-free'), true, 303); exit;
        }
        if ($act === 'ai-key-del') {
            @unlink(Assistant::keyFile($config['storage'], $aiProv));
            $log('Помощник: удалён API-ключ ' . Assistant::PROVIDERS[$aiProv]['name']);
            header('Location: ' . $back('assistant', 'key-deleted'), true, 303); exit;
        }
        if ($act === 'ai-check') {
            $cur = Assistant::settings($store);
            if ($aiProv === 'claude') {
                require_once __DIR__ . '/../app/AskClaude.php';
                $why = AskClaude::check($config['storage']);
            } else {
                require_once __DIR__ . '/../app/AskOpen.php';
                $why = AskOpen::check($config, $aiProv, (string) ($cur['models'][$aiProv] ?? ''));
            }
            header('Location: ' . $back('assistant', $why === '' ? 'key-ok' : 'key-fail', $why === '' ? [] : ['why' => $why]), true, 303); exit;
        }
        if ($act === 'ai-models' && $aiProv !== 'claude') {
            require_once __DIR__ . '/../app/AskOpen.php';
            $r = AskOpen::models($config['storage'], $aiProv);
            if ($r['error'] !== '') { header('Location: ' . $back('assistant', 'key-fail', ['why' => $r['error']]), true, 303); exit; }
            $lists = $store->load('ai_models') ?? [];
            $lists[$aiProv] = ['list' => $r['models'], 'at' => time()];
            $store->save($lists, 'ai_models');
            header('Location: ' . $back('assistant', 'models'), true, 303); exit;
        }
        if ($act === 'ai-model' && $aiProv !== 'claude') {
            $m = trim((string) ($_POST['model'] ?? ''));
            if (!preg_match('~^[A-Za-z0-9._:/\-]{2,120}$~', $m)) { header('Location: ' . $back('assistant', 'model-bad'), true, 303); exit; }
            $cur = Assistant::settings($store);
            $cur['models'][$aiProv] = $m;
            $store->save($cur, 'assistant');
            $log('Помощник: модель ' . Assistant::PROVIDERS[$aiProv]['name'] . ' → ' . $m);
            header('Location: ' . $back('assistant', 'model-saved'), true, 303); exit;
        }
        if ($act === 'bot-token') {
            $t = trim((string) ($_POST['token'] ?? ''));
            if (!preg_match('~^\d{5,15}:[A-Za-z0-9_-]{30,60}$~', $t)) { header('Location: ' . $back('bot', 'bot-bad'), true, 303); exit; }
            $me = Bot::api($t, 'getMe');
            $secret = bin2hex(random_bytes(24));
            $r = !empty($me['ok']) ? Bot::setup($t, $config['site_url'], $secret) : $me;
            if (empty($r['ok'])) { header('Location: ' . $back('bot', 'bot-fail', ['why' => (string) ($r['description'] ?? '')]), true, 303); exit; }
            $file = $config['storage'] . '/tgbot.json';
            file_put_contents($file, json_encode(['token' => $t, 'username' => (string) ($me['result']['username'] ?? ''), 'secret' => $secret, 'enabled' => true]), LOCK_EX);
            @chmod($file, 0600);
            $log('Бот подключён: @' . ($me['result']['username'] ?? ''));
            header('Location: ' . $back('bot', 'bot-saved'), true, 303); exit;
        }
        if ($act === 'bot-setup') {
            $set = Bot::settings($config['storage']);
            $r = $set['token'] !== '' ? Bot::setup($set['token'], $config['site_url'], $set['secret']) : [];
            if (empty($r['ok'])) { header('Location: ' . $back('bot', 'bot-fail', ['why' => (string) ($r['description'] ?? '')]), true, 303); exit; }
            $log('Оформление бота обновлено в Telegram');
            header('Location: ' . $back('bot', 'saved'), true, 303); exit;
        }
        if ($act === 'bot-on' || $act === 'bot-off' || $act === 'bot-del') {
            $file = $config['storage'] . '/tgbot.json';
            $set = Bot::settings($config['storage']);
            if ($set['token'] !== '') {
                if ($act === 'bot-del') { Bot::api($set['token'], 'deleteWebhook'); @unlink($file); }
                else { $set['enabled'] = $act === 'bot-on'; file_put_contents($file, json_encode($set), LOCK_EX); }
                $log(['bot-on' => 'Бот включён', 'bot-off' => 'Бот выключен', 'bot-del' => 'Токен бота удалён'][$act]);
            }
            header('Location: ' . $back('bot', 'saved'), true, 303); exit;
        }
        if ($act === 'inbox') {
            $id = preg_match('~^[a-f0-9]{12}$~', (string) ($_POST['id'] ?? '')) ? $_POST['id'] : '';
            $st = in_array($_POST['state'] ?? '', ['new', 'work', 'done'], true) ? $_POST['state'] : 'new';
            if ($id !== '') { $s = $store->load('inbox_state') ?? []; $s[$id] = $st; $store->save($s, 'inbox_state'); }
            header('Location: ' . $back('inbox', 'saved'), true, 303); exit;
        }
        if ($act === 'run') {
            $sid = (string) ($_POST['store'] ?? ''); $kind = (string) ($_POST['kind'] ?? '');
            if (isset($config['stores'][$sid], $config['kinds'][$kind]) && function_exists('exec')) {
                $php = PHP_BINARY && !str_contains(PHP_BINARY, 'fpm') ? PHP_BINARY : (is_executable('/usr/bin/php8.3') ? '/usr/bin/php8.3' : 'php');
                @exec(escapeshellarg($php) . ' ' . escapeshellarg(__DIR__ . '/../cron/update.php') . ' --kind=' . escapeshellarg($kind) . ' --store=' . escapeshellarg($sid)
                    . ' >> ' . escapeshellarg($config['storage'] . '/cron.log') . ' 2>&1 &');
                $log("Запущено обновление: $sid / $kind");
                header('Location: ' . $back('runs', 'started'), true, 303); exit;
            }
            header('Location: ' . $back('runs', 'run-bad'), true, 303); exit;
        }
    } else {
        $err = 'Сессия устарела, войдите снова.';
    }
}
$okText = ['open' => 'Сайт открыт для всех.', 'close' => 'Сайт закрыт: посетители видят заглушку.', 'saved' => 'Сохранено.', 'hide' => 'Товар скрыт с сайта.', 'unhide' => 'Товар снова на сайте.',
    'merged' => 'Модели склеены. Старый адрес ведёт на эту модель.', 'unmerge' => 'Склейка снята.', 'merge-bad' => 'Не получилось: нужна существующая модель того же раздела.',
    'started' => 'Обновление запущено в фоне, через пару минут оно появится в журнале.', 'run-bad' => 'Сервер не разрешает запуск из админки. Команда: php8.3 cron/update.php --kind=… --store=…',
    'key-saved' => 'Ключ сохранён. Нажмите «Проверить ключ».', 'key-saved-free' => 'Ключ сохранён. Теперь нажмите «Загрузить список моделей» и выберите модель.', 'key-bad' => 'Это не похоже на ключ этого провайдера. Скопируйте его целиком, без пробелов.',
    'models' => 'Список моделей обновлён. Выберите модель и нажмите «Сохранить модель».', 'model-saved' => 'Модель сохранена. Нажмите «Проверить», чтобы убедиться, что она отвечает.', 'model-bad' => 'Неверное имя модели.', 'key-deleted' => 'Ключ удалён, помощник не отвечает.',
    'bot-saved' => 'Бот подключён и включён. Напишите ему /start.', 'bot-bad' => 'Это не похоже на токен бота. Скопируйте его из @BotFather целиком.', 'bot-fail' => 'Telegram не принял: ',
    'key-ok' => 'Работает: модель ответила.', 'key-fail' => 'Ключ не работает: '];
if (($_GET['ok'] ?? '') === 'key-fail') $okText['key-fail'] .= mb_substr((string) ($_GET['why'] ?? ''), 0, 160);
if (isset($okText[$_GET['ok'] ?? ''])) $msg = $okText[$_GET['ok']];
if (($_GET['ok'] ?? '') === 'bot-fail') $msg .= mb_substr((string) ($_GET['why'] ?? ''), 0, 160);
if (in_array($_GET['ok'] ?? '', ['merge-bad', 'run-bad', 'key-bad', 'key-fail', 'model-bad', 'bot-bad', 'bot-fail'], true)) { $err = $msg; $msg = null; }

$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$v = fn(string $f): string => '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../assets/' . $f);
$in = $auth->loggedIn();
$nav = ['dashboard' => 'Дашборд', 'analytics' => 'Аналитика', 'sections' => 'Разделы', 'stores' => 'Магазины', 'products' => 'Товары', 'runs' => 'Обновления', 'inbox' => 'Входящие', 'bot' => 'Бот', 'assistant' => 'Помощник', 'settings' => 'Настройки'];
$icons = [
    'dashboard' => '<rect x="4" y="4" width="7" height="9" rx="2"/><rect x="13" y="4" width="7" height="5" rx="2"/><rect x="13" y="11" width="7" height="9" rx="2"/><rect x="4" y="15" width="7" height="5" rx="2"/>',
    'analytics' => '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
    'sections' => '<path d="M4 6h16M4 12h16M4 18h10"/>',
    'stores' => '<path d="M4 9l1.5-5h13L20 9M4 9h16v11H4zM9 20v-6h6v6"/>',
    'products' => '<rect x="7" y="2.5" width="10" height="19" rx="2.5"/><path d="M11 18.5h2"/>',
    'runs' => '<path d="M20 12a8 8 0 1 1-2.3-5.7M20 4v5h-5"/>',
    'inbox' => '<path d="M4 13l2.5-8h11L20 13v6H4zM4 13h5l1 2h4l1-2h5"/>',
    'assistant' => '<path d="M5 18l-1.5 3.5L8 20a9 9 0 1 0-3-2z"/><path d="M8.5 11h.01M12 11h.01M15.5 11h.01"/>',
    'bot' => '<path d="M4 12l16-7-3 15-5-4-3 3v-5l8-6-10 5z"/>',
    'settings' => '<circle cx="12" cy="12" r="3"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3M4.9 4.9l2.1 2.1M17 17l2.1 2.1M4.9 19.1L7 17M17 7l2.1-2.1"/>',
];
if (!isset($nav[$page])) $page = 'dashboard';

$body = '';
if ($in) {
    W::boot($config, 'ru');
    $site = $store->load('site') ?? [];
    $open = !empty($site['open']);
    $pdo = Db::get($config);
    // While the site is closed only the admin visits it, so the admin's own visits are counted too.
    $stats = new Stats($pdo, !$open);
    $leads = $store->load('leads') ?? [];
    $reports = $store->load('reports') ?? [];
    $istate = $store->load('inbox_state') ?? [];
    $iid = fn(array $r) => substr(md5(($r['at'] ?? '') . json_encode($r)), 0, 12);
    $newIn = count(array_filter(array_merge($leads, $reports), fn($r) => ($istate[$iid($r)] ?? 'new') === 'new'));
    $all = W::everything();
    $name = fn(string $k) => isset($all[$k]) ? $all[$k]['name'] . ' ' . W::size($all[$k]) : $k;
    $plink = fn(string $k) => '/admin/?p=products&k=' . rawurlencode($k);
    $storeName = fn(string $s) => $config['stores'][$s]['name'] ?? $s;
    $note = $open ? '' : '<p class="note">Сайт закрыт, поэтому в цифрах учтены и ваши собственные визиты. После открытия будут считаться только посетители.</p>';
    if (!$pdo) $note .= '<p class="note note--bad">База данных недоступна (' . $e(Db::$error) . '). Каталог работает на JSON, а аналитика не пишется.</p>';

    if ($page === 'dashboard') {
        $t0 = Stats::day(0); $w0 = Stats::day(6); $w1a = Stats::day(13); $w1b = Stats::day(7);
        $go7 = $stats->total('go', $w0, $t0); $go7p = $stats->total('go', $w1a, $w1b);
        $vw7 = $stats->total('view', $w0, $t0); $vw7p = $stats->total('view', $w1a, $w1b);
        $uv7 = $stats->visitors($w0, $t0); $uv7p = $stats->visitors($w1a, $w1b);
        $models = count($all); $shared = count(array_filter($all, fn($p) => count($p['offers']) > 1));
        $body .= '<div class="tiles">'
            . a_tile('Моделей в каталоге', a_n($models), null, a_n($shared) . ' в 2+ магазинах (' . ($models ? round($shared / $models * 100) : 0) . '%)')
            . a_tile('Переходы в магазины, 7 дней', a_n($go7), a_delta($go7, $go7p), 'сегодня: ' . a_n($stats->total('go', $t0, $t0)))
            . a_tile('Просмотры товаров, 7 дней', a_n($vw7), a_delta($vw7, $vw7p))
            . a_tile('Посетители, 7 дней', a_n($uv7), a_delta($uv7, $uv7p), 'уникальные за каждый день')
            . a_tile('Конверсия в переход', $vw7 ? round($go7 / $vw7 * 100, 1) . '%' : '—', null, 'переходы / просмотры товаров')
            . a_tile('Входящие без ответа', a_n($newIn), null, count($leads) . ' заявок, ' . count($reports) . ' жалоб')
            . '</div>' . $note;
        $daily = $stats->daily(30);
        $body .= '<div class="cols"><section class="card card--wide"><h2>Просмотры и переходы по дням <small>30 дней</small></h2>'
            . a_legend(['Просмотры товаров' => 'var(--c1)', 'Переходы в магазины' => 'var(--c2)'])
            . '<div class="scrollx">' . a_lines(['Просмотры' => ['var(--c1)', array_combine(array_keys($daily), array_column($daily, 'view'))], 'Переходы' => ['var(--c2)', array_combine(array_keys($daily), array_column($daily, 'go'))]]) . '</div>'
            . a_table(['День', 'Просмотры', 'Переходы', 'Посетители'], array_map(fn($d, $r) => [a_day($d), $r['view'], $r['go'], $r['uv']], array_keys($daily), $daily), 'Таблица по дням') . '</section></div>';
        $top = $stats->by('pkey', 'go', 7, 10);
        $tl = []; $links = [];
        foreach ($top as $k => $n) { $tl[$name($k)] = $n; $links[$name($k)] = $plink($k); }
        $bySec = [];
        foreach ($stats->by('kind', 'go', 7, 50) as $k => $n) $bySec[isset($config['kinds'][$k]) ? W::kindName($k) : ($k ?: '—')] = $n;
        $bySt = [];
        foreach ($stats->by('store', 'go', 7, 20) as $k => $n) $bySt[$storeName($k)] = $n;
        $body .= '<div class="cols cols--3"><section class="card"><h2>Топ моделей по переходам <small>7 дней</small></h2>' . a_hbars($tl, $links) . '</section>'
            . '<section class="card"><h2>Разделы по переходам <small>7 дней</small></h2>' . a_hbars($bySec) . '</section>'
            . '<section class="card"><h2>Магазины по переходам <small>7 дней</small></h2>' . a_hbars($bySt) . '</section></div>';
        // Update health in one line per section.
        $body .= '<section class="card"><h2>Обновление цен</h2><div class="health">';
        foreach ($config['kinds'] as $kind => $kc) {
            $sts = W::$statuses[$kind] ?? [];
            $good = 0; $bad = [];
            foreach ($sts as $sid => $st) { if (!empty($st['ok']) && time() - (int) $st['ok'] < 26 * 3600 && !(($st['err'] ?? 0) > ($st['ok'] ?? 0))) $good++; else $bad[] = $storeName($sid); }
            $body .= '<div><b>' . $e(W::kindName($kind)) . '</b> ' . a_status($bad ? 'warn' : 'good', $good . ' из ' . count($sts) . ' источников в порядке') . ($bad ? ' <span class="muted">проблемы: ' . $e(implode(', ', $bad)) . '</span>' : '') . '</div>';
        }
        $body .= '</div><p><a href="/admin/?p=stores">Подробно по магазинам →</a></p></section>';
    }

    if ($page === 'analytics') {
        $daily = $stats->daily(30);
        $body .= $note . '<div class="cols"><section class="card card--wide"><h2>Посетители по дням <small>30 дней, уникальные за день</small></h2>'
            . '<div class="scrollx">' . a_columns(array_combine(array_keys($daily), array_column($daily, 'uv')), 'Посетители') . '</div>'
            . a_table(['День', 'Посетители', 'Просмотры', 'Переходы'], array_map(fn($d, $r) => [a_day($d), $r['uv'], $r['view'], $r['go']], array_keys($daily), $daily), 'Таблица по дням') . '</section></div>';
        $lang = []; foreach ($stats->by('lang', 'go', 30) as $k => $n) $lang[$k === 'ru' ? 'Русский' : 'O‘zbekcha'] = $n;
        $dev = []; foreach ($stats->by('dev', 'go', 30) as $k => $n) $dev[$k === 'm' ? 'Телефон' : 'Компьютер'] = $n;
        $bySt = []; foreach ($stats->by('store', 'go', 30, 20) as $k => $n) $bySt[$storeName($k)] = $n;
        $body .= '<div class="cols cols--3"><section class="card"><h2>Переходы по магазинам <small>30 дней</small></h2>' . a_hbars($bySt) . '</section>'
            . '<section class="card"><h2>Язык <small>переходы, 30 дней</small></h2>' . a_hbars($lang) . '</section>'
            . '<section class="card"><h2>Устройство <small>переходы, 30 дней</small></h2>' . a_hbars($dev) . '</section></div>';
        // Funnel per section: views -> clicks.
        $vw = $stats->by('kind', 'view', 30, 50); $go = $stats->by('kind', 'go', 30, 50);
        $body .= '<section class="card"><h2>Воронка по разделам <small>30 дней</small></h2><div class="tbl"><table><tr><th>Раздел</th><th class="r">Просмотры товаров</th><th class="r">Переходы в магазин</th><th class="r">Конверсия</th></tr>';
        foreach ($config['kinds'] as $kind => $kc) {
            $a = $vw[$kind] ?? 0; $b = $go[$kind] ?? 0;
            $body .= '<tr><td>' . $e(W::kindName($kind)) . '</td><td class="r">' . a_n($a) . '</td><td class="r">' . a_n($b) . '</td><td class="r">' . ($a ? round($b / $a * 100, 1) . '%' : '—') . '</td></tr>';
        }
        $body .= '</table></div></section>';
        $miss = $stats->misses(30);
        $body .= '<section class="card"><h2>Искали и не нашли <small>30 дней</small></h2><p class="muted">Подсказка, какие разделы и модели добавлять дальше.</p>';
        if (!$miss) $body .= '<p class="empty">Пока нет: все запросы что-то находили.</p>';
        else { $body .= '<div class="tbl"><table><tr><th>Запрос</th><th class="r">Человек</th><th>Последний раз</th></tr>'; foreach ($miss as $m) $body .= '<tr><td>' . $e($m['q']) . '</td><td class="r">' . (int) $m['n'] . '</td><td>' . date('d.m H:i', (int) $m['t']) . '</td></tr>'; $body .= '</table></div>'; }
        $body .= '</section>';
    }

    if ($page === 'sections') {
        $cfg = $store->load('sections') ?? [];
        $go = $stats->by('kind', 'go', 7, 50);
        $views = $stats->by('kind', 'view', 7, 50);
        $pc = fn(float $v) => round($v) . '%';
        $mln = fn(float $v) => $v >= 1e6 ? str_replace('.', ',', (string) round($v / 1e6, 1)) . ' млн' : a_n($v);
        $ov = W::$overrides;
        $today = Stats::day(0); $weekAgo = Stats::day(7);
        $facts = [];
        foreach ($config['kinds'] as $kind => $kc) $facts[$kind] = Insights::section(W::$cats[$kind]['products'] ?? [], W::$hists[$kind] ?? [], time(), $today, $weekAgo);

        $body .= '<section class="card"><h2>Разделы</h2><p class="muted">Скрытый раздел пропадает из меню, главной и подвала. Его страницы продолжают открываться по прямой ссылке. Чем меньше число «Порядок», тем выше раздел.</p>'
            . '<form method="post"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="act" value="sections"><div class="tbl"><table><tr><th>Раздел</th><th class="r">Моделей</th><th class="r">Новых, 7 дн.</th><th class="r">В 2+ магазинах</th><th class="r">С фото</th><th class="r">В наличии</th><th class="r">Рассрочка</th><th class="r">Медиана цены</th><th class="r">Разброс цен</th><th class="r">Просмотры, 7 дн.</th><th class="r">Переходы, 7 дн.</th><th class="r">Конверсия</th><th>Порядок</th><th>Скрыть</th></tr>';
        foreach ($config['kinds'] as $kind => $kc) {
            $f = $facts[$kind]; $vw = $views[$kind] ?? 0; $g = $go[$kind] ?? 0;
            $body .= '<tr><td><a href="#sec-' . $e($kind) . '">' . $e(W::kindName($kind)) . '</a></td><td class="r">' . a_n($f['n']) . '</td><td class="r">' . a_n($f['new7']) . '</td><td class="r">' . a_n($f['multi']) . ' <small class="muted">' . $pc($f['pMulti']) . '</small></td><td class="r">' . $pc($f['pPhoto']) . '</td><td class="r">' . $pc($f['pAvail']) . '</td><td class="r">' . $pc($f['pMonth']) . '</td><td class="r">' . $mln($f['med']) . '</td><td class="r">' . $pc($f['spread']) . '</td><td class="r">' . a_n($vw) . '</td><td class="r">' . a_n($g) . '</td><td class="r">' . ($vw ? $pc($g / $vw * 100) : '—') . '</td>'
                . '<td><input class="num" type="number" min="0" max="99" name="order[' . $e($kind) . ']" value="' . (int) ($cfg[$kind]['order'] ?? 50) . '" aria-label="Порядок: ' . $e(W::kindName($kind)) . '"></td>'
                . '<td><label class="chk"><input type="checkbox" name="hidden[' . $e($kind) . ']" value="1"' . (!empty($cfg[$kind]['hidden']) ? ' checked' : '') . '> скрыт</label></td></tr>';
        }
        $body .= '</table></div><p><button class="btn btn--blue">Сохранить</button></p></form></section>';

        foreach ($config['kinds'] as $kind => $kc) {
            $f = $facts[$kind];
            W::useKind($kind);
            $wk = $f['changes'] ? ($f['week'] > 0 ? '+' : '') . str_replace('.', ',', (string) round($f['week'], 1)) . '%' : '—';
            $body .= '<section class="card" id="sec-' . $e($kind) . '"><h2>' . $e(W::kindName($kind)) . ' <small>паспорт раздела</small> <a class="h2link" href="' . W::url($kc['list']) . '" target="_blank" rel="noopener">открыть на сайте ↗</a></h2><div class="minis">'
                . a_tile('Моделей', a_n($f['n']), null, 'новых за 7 дней: ' . a_n($f['new7']))
                . a_tile('Предложений', a_n($f['offers']), null, str_replace('.', ',', (string) round($f['perModel'], 1)) . ' магазина на модель')
                . a_tile('В 2+ магазинах', $pc($f['pMulti']), null, '3+ магазина: ' . $pc($f['pMulti3']))
                . a_tile('С фото', $pc($f['pPhoto']), null, 'без фото: ' . a_n($f['n'] - $f['photo']))
                . a_tile('В наличии', $pc($f['pAvail']), null, 'хотя бы в одном магазине')
                . a_tile('С рассрочкой', $pc($f['pMonth']), null, 'есть цена в месяц')
                . a_tile('Свежие цены', $pc($f['pFresh']), null, 'проверены за 26 часов')
                . a_tile('Цены', $mln($f['min']) . ' – ' . $mln($f['max']), null, 'медиана ' . $mln($f['med']))
                . a_tile('Разброс между магазинами', $pc($f['spread']), null, 'медиана, максимум ' . $pc($f['spreadMax']))
                . a_tile('Экономия на выборе', $mln($f['saving']), null, 'сумма «дорогой − дешёвый» по всем моделям')
                . a_tile('Цены за неделю', $wk, null, 'вниз: ' . a_n($f['down']) . ', вверх: ' . a_n($f['up']) . ' моделей')
                . a_tile('Слабые страницы', a_n($f['thin']), null, '1 магазин и нет фото: скрыты от поиска')
                . '</div><div class="cols cols--3 cols--flat">'
                . '<div><h3>Цены по диапазонам</h3>' . a_hbars(Insights::bands($f['lows'], W::bands(), fn($a, $b) => W::bandLabel($a, $b))) . '</div>'
                . '<div><h3>Бренды <small class="muted">' . a_n(count($f['brands'])) . ' всего</small></h3>' . a_hbars(array_slice($f['brands'], 0, 8, true)) . '</div>'
                . '<div><h3>Магазины в разделе</h3>' . a_hbars(array_combine(array_map($storeName, array_keys($f['stores'])), array_values($f['stores']))) . '</div></div>';
            if ($f['top']) {
                $body .= '<h3>Самый большой разброс цен</h3><div class="tbl"><table><tr><th>Модель</th><th class="r">Дешевле всего</th><th class="r">Дороже всего</th><th class="r">Разница</th></tr>';
                foreach ($f['top'] as $k => $sp) {
                    $pr = array_map(fn($o) => (int) $o['price'], W::$cats[$kind]['products'][$k]['offers']);
                    $body .= '<tr><td><a href="' . $plink($k) . '">' . $e($name($k)) . '</a></td><td class="r">' . a_n(min($pr)) . '</td><td class="r">' . a_n(max($pr)) . '</td><td class="r"><b>' . $pc($sp) . '</b></td></tr>';
                }
                $body .= '</table></div><p class="muted small">Очень большая разница часто значит, что магазины продают разные версии, а мы склеили их в одну модель. Такую модель стоит проверить на странице «Товары».</p>';
            }
            $body .= '</section>';
        }
        W::useKind('phones');
    }

    if ($page === 'stores') {
        $go30 = $stats->by('store', 'go', 30, 50); $sum = array_sum($go30) ?: 1;
        $go7 = $stats->by('store', 'go', 7, 50);
        $rs = $stats->runStats(7);
        $cats = []; foreach ($config['kinds'] as $kind => $kc) $cats[$kind] = W::$cats[$kind]['products'] ?? [];
        $ins = Insights::stores($cats, array_keys($config['stores']), time());
        $overlap = $ins['_overlap']; unset($ins['_overlap']);
        $total = array_sum(array_map('count', $cats)) ?: 1;
        $pc = fn(float $v) => round($v) . '%';
        $sn = fn(string $s) => $config['stores'][$s]['name'] ?? $s;

        $wins = []; $cover = []; $over = [];
        foreach ($ins as $sid => $x) { if (!$x['n']) continue; $wins[$sn($sid)] = (int) round($x['pWins']); $cover[$sn($sid)] = $x['n']; if ($x['shared']) $over[$sn($sid)] = (int) round($x['overMed']); }
        arsort($wins); arsort($cover); asort($over);
        $body .= '<div class="cols cols--3"><section class="card"><h2>Где дешевле всех <small>% общих моделей</small></h2>' . a_hbars($wins, [], '%') . '<p class="muted small">Из моделей, которые есть ещё хотя бы в одном магазине: в скольких этот магазин самый дешёвый.</p></section>'
            . '<section class="card"><h2>Переплата к лучшей цене <small>медиана</small></h2>' . a_hbars($over, [], '%') . '<p class="muted small">На сколько процентов цена магазина обычно выше самой низкой. Меньше значит лучше.</p></section>'
            . '<section class="card"><h2>Охват каталога <small>моделей</small></h2>' . a_hbars($cover) . '<p class="muted small">Всего моделей на сайте: ' . a_n($total) . '.</p></section></div>';

        $body .= '<section class="card"><h2>Сводка по магазинам</h2><div class="tbl"><table><tr><th>Магазин</th><th class="r">Моделей</th><th class="r">Доля каталога</th><th class="r">Только у него</th><th class="r">Дешевле всех</th><th class="r">Переплата</th><th class="r">В наличии</th><th class="r">Рассрочка</th><th class="r">Свежие цены</th><th class="r">Прогонов, 7 дн.</th><th class="r">Ошибок</th><th class="r">Время прогона</th><th class="r">Переходы 7 / 30 дн.</th><th class="r">Доля переходов</th></tr>';
        foreach ($ins as $sid => $x) {
            $r = $rs[$sid] ?? null;
            $body .= '<tr><td><b>' . $e($sn($sid)) . '</b></td><td class="r">' . a_n($x['n']) . '</td><td class="r">' . $pc($x['n'] / $total * 100) . '</td><td class="r">' . a_n($x['only']) . '</td><td class="r">' . a_n($x['wins']) . ' <small class="muted">' . $pc($x['pWins']) . '</small></td><td class="r">' . ($x['shared'] ? '+' . $pc($x['overMed']) : '—') . '</td><td class="r">' . $pc($x['pAvail']) . '</td><td class="r">' . $pc($x['pMonth']) . '</td><td class="r">' . ($x['stale'] ? a_status($x['pFresh'] >= 90 ? 'good' : 'warn', $pc($x['pFresh'])) : a_status('good', '100%')) . '</td>'
                . '<td class="r">' . ($r ? a_n($r['runs']) : '—') . '</td><td class="r">' . ($r ? ($r['fails'] ? '<span class="bad">' . a_n($r['fails']) . '</span>' : '0') : '—') . '</td><td class="r">' . ($r ? a_n($r['sec']) . ' с' : '—') . '</td><td class="r">' . a_n($go7[$sid] ?? 0) . ' / ' . a_n($go30[$sid] ?? 0) . '</td><td class="r">' . $pc(($go30[$sid] ?? 0) / $sum * 100) . '</td></tr>';
        }
        $body .= '</table></div><p class="muted small">«Свежие цены»: доля предложений, которые магазин подтвердил за последние 26 часов. Прогоны и ошибки берутся из журнала обновлений, он пишется с 16.12.</p></section>';

        $body .= '<section class="card"><h2>Магазины × разделы</h2><p class="muted">Зелёный: данные свежие (до 26 часов). Жёлтый: давно не обновлялись. Красный: последний прогон с ошибкой или данных не было. Цифра: моделей в разделе.</p><div class="tbl"><table class="matrix"><tr><th>Магазин</th>';
        foreach ($config['kinds'] as $kind => $kc) $body .= '<th>' . $e(W::kindName($kind)) . '</th>';
        $body .= '</tr>';
        foreach ($config['stores'] as $sid => $s) {
            $body .= '<tr><td><b>' . $e($s['name']) . '</b><br><a class="muted" href="' . $e($s['site']) . '" rel="noopener" target="_blank">' . $e(preg_replace('~^https?://~', '', $s['site'])) . '</a></td>';
            foreach ($config['kinds'] as $kind => $kc) {
                if ($kind !== 'phones' && !isset($s[$kind])) { $body .= '<td class="muted">не продаёт / не подключено</td>'; continue; }
                $st = W::$statuses[$kind][$sid] ?? [];
                $ok = (int) ($st['ok'] ?? 0); $er = (int) ($st['err'] ?? 0);
                $n = (int) ($ins[$sid]['kinds'][$kind] ?? 0);
                $state = !$ok || $er > $ok ? 'bad' : (time() - $ok > 26 * 3600 ? 'warn' : 'good');
                $txt = ['good' => 'в порядке', 'warn' => 'устарело', 'bad' => $ok ? 'ошибка' : 'нет данных'][$state];
                $body .= '<td>' . a_status($state, $txt) . '<div class="cell"><b>' . a_n($n) . '</b> моделей · ' . ($ok ? date('d.m H:i', $ok) : '—') . ($er > $ok ? '<br><span class="bad">ошибка ' . date('d.m H:i', $er) . '</span>' : '') . ' · ' . (int) ($st['pages'] ?? 0) . ' стр. · ' . (int) ($st['sec'] ?? 0) . ' с</div></td>';
            }
            $body .= '</tr>';
        }
        $body .= '</table></div></section>';

        $ids = array_keys($config['stores']);
        $mx = 1; foreach ($overlap as $row) $mx = max($mx, ...array_values($row));
        $body .= '<section class="card"><h2>Пересечение ассортимента <small>общих моделей</small></h2><p class="muted">Сколько одинаковых моделей у двух магазинов. Чем темнее клетка, тем больше пересечение и тем полезнее сравнение.</p><div class="tbl"><table class="heat"><tr><th></th>';
        foreach ($ids as $t) $body .= '<th class="r">' . $e($sn($t)) . '</th>';
        $body .= '</tr>';
        foreach ($ids as $s) {
            $body .= '<tr><th>' . $e($sn($s)) . '</th>';
            foreach ($ids as $t) {
                if ($s === $t) { $body .= '<td class="r muted">—</td>'; continue; }
                $cnt = (int) ($overlap[$s][$t] ?? 0); $a = $cnt ? 0.08 + 0.72 * $cnt / $mx : 0;
                $body .= '<td class="r" style="background:rgba(22,82,240,' . round($a, 2) . ');color:' . ($a > 0.45 ? '#fff' : 'inherit') . '" data-tip="' . $e($sn($s) . ' и ' . $sn($t) . ': ' . $cnt . ' общих моделей') . '">' . ($cnt ?: '') . '</td>';
            }
            $body .= '</tr>';
        }
        $body .= '</table></div></section>';
    }

    if ($page === 'products') {
        $q = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 80) : '';
        $k = preg_match('~^[a-z0-9-]{1,90}$~', (string) ($_GET['k'] ?? '')) ? $_GET['k'] : '';
        $ov = ($store->load('overrides') ?? []) + ['merge' => [], 'hide' => []];
        $body .= '<section class="card"><h2>Поиск товара</h2><form class="row" method="get"><input type="hidden" name="p" value="products"><label class="sr" for="aq">Название или ключ</label><input id="aq" class="inp" type="search" name="q" value="' . $e($q) . '" placeholder="Например: galaxy a56, ue55du7100" autofocus><button class="btn btn--blue">Найти</button></form>';
        if ($q !== '') {
            $found = Search::find($pdo, W::$cats, $q, 30);
            if (!$found) $body .= '<p class="empty">Ничего не нашлось.</p>';
            else { $body .= '<div class="tbl"><table><tr><th>Модель</th><th>Раздел</th><th class="r">Мин. цена</th><th class="r">Магазинов</th><th>Ключ</th></tr>'; foreach ($found as $r) $body .= '<tr><td><a href="' . $plink($r['key']) . '">' . $e($name($r['key'])) . '</a></td><td>' . $e(W::kindName($r['kind'])) . '</td><td class="r">' . a_n($r['low']) . '</td><td class="r">' . $r['stores'] . '</td><td><code>' . $e($r['key']) . '</code></td></tr>'; $body .= '</table></div>'; }
        }
        $body .= '</section>';
        if ($k !== '') {
            $p = $all[$k] ?? null;
            $csrf = '<input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="key" value="' . $e($k) . '">';
            if (!$p) {
                $body .= '<section class="card"><h2>' . $e($k) . '</h2>';
                if (!empty($ov['hide'][$k])) $body .= '<p>Товар скрыт с сайта.</p><form method="post">' . $csrf . '<button class="btn" name="act" value="unhide">Показать снова</button></form>';
                elseif (isset($ov['merge'][$k])) $body .= '<p>Склеен с <a href="' . $plink($ov['merge'][$k]) . '">' . $e($ov['merge'][$k]) . '</a>.</p><form method="post">' . $csrf . '<button class="btn" name="act" value="unmerge">Расклеить</button></form>';
                else $body .= '<p class="empty">Такой модели сейчас нет в каталоге.</p>';
                $body .= '</section>';
            } else {
                $body .= '<section class="card"><div class="phead"><img src="' . $e(W::src($p) ?: W::ph($p)) . '" alt="" width="96" height="96" onerror="this.onerror=null;this.src=\'' . $e(W::ph($p)) . '\'"><div><h2>' . $e($name($k)) . '</h2><p class="muted">' . $e(W::kindName($p['kind'])) . ' · <code>' . $e($k) . '</code> · на сайте с ' . date('d.m.Y', (int) ($p['first'] ?? 0)) . ' · <a href="' . W::url($config['kinds'][$p['kind']]['item'] . $k . '/') . '" target="_blank" rel="noopener">открыть на сайте ↗</a></p></div></div>'
                    . '<div class="tbl"><table><tr><th>Магазин</th><th class="r">Цена</th><th class="r">Рассрочка/мес</th><th>Наличие</th><th>Проверено</th><th>Название в магазине</th></tr>';
                foreach (Catalog::offers($p) as $sid => $o) $body .= '<tr><td><a href="' . $e($o['url']) . '" target="_blank" rel="noopener">' . $e($storeName($sid)) . '</a></td><td class="r">' . a_n($o['price']) . '</td><td class="r">' . (!empty($o['month']) ? a_n((int) $o['month']) : '—') . '</td><td>' . ($o['avail'] ? a_status('good', 'есть') : a_status('warn', 'нет')) . '</td><td>' . date('d.m H:i', (int) $o['seen']) . '</td><td>' . $e((string) ($o['title'] ?? '')) . '</td></tr>';
                $body .= '</table></div>';
                $hist = $stats->prices($p['kind'], $k) ?: (W::$hists[$p['kind']][$k] ?? []);
                $body .= '<h3>Минимальная цена по дням</h3>' . a_spark($hist);
                $merged = array_keys(array_filter($ov['merge'], fn($t) => $t === $k));
                if ($merged) { $body .= '<h3>Склеено с этой моделью</h3><ul class="plain">'; foreach ($merged as $f) $body .= '<li><code>' . $e($f) . '</code> <form class="inline" method="post"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="key" value="' . $e($f) . '"><button class="btn btn--sm" name="act" value="unmerge">Расклеить</button></form></li>'; $body .= '</ul>'; }
                $body .= '<div class="acts"><form method="post" class="row">' . $csrf . '<label for="mto">Склеить с моделью (ключ):</label><input id="mto" class="inp" name="to" placeholder="например samsung-ue55du7100" pattern="[a-z0-9-]{1,90}" required><button class="btn" name="act" value="merge">Склеить</button></form>'
                    . '<form method="post">' . $csrf . '<button class="btn btn--red" name="act" value="hide">Скрыть с сайта</button></form></div>'
                    . '<p class="muted">Склейка: предложения этой модели переходят к выбранной, её адрес ведёт туда же. Всё снимается одной кнопкой, данные магазинов не меняются.</p></section>';
            }
        }
        if ($ov['merge'] || $ov['hide']) {
            $body .= '<section class="card"><h2>Ручные правки</h2><div class="tbl"><table><tr><th>Что</th><th>Модель</th><th></th></tr>';
            foreach ($ov['merge'] as $f => $t) $body .= '<tr><td>Склейка</td><td><code>' . $e($f) . '</code> → <a href="' . $plink($t) . '">' . $e($t) . '</a></td><td><form method="post"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="key" value="' . $e($f) . '"><button class="btn btn--sm" name="act" value="unmerge">Расклеить</button></form></td></tr>';
            foreach ($ov['hide'] as $f => $_) $body .= '<tr><td>Скрыт</td><td><code>' . $e($f) . '</code></td><td><form method="post"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="key" value="' . $e($f) . '"><button class="btn btn--sm" name="act" value="unhide">Показать</button></form></td></tr>';
            $body .= '</table></div></section>';
        }
    }

    if ($page === 'runs') {
        $sf = isset($config['stores'][$_GET['s'] ?? '']) ? $_GET['s'] : '';
        $runs = $stats->runs(150, $sf);
        $body .= '<section class="card"><h2>Запустить обновление сейчас</h2><form method="post" class="row"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="act" value="run">'
            . '<label for="rs">Магазин</label><select id="rs" name="store" class="inp">';
        foreach ($config['stores'] as $sid => $s) $body .= '<option value="' . $e($sid) . '">' . $e($s['name']) . '</option>';
        $body .= '</select><label for="rk">Раздел</label><select id="rk" name="kind" class="inp">';
        foreach ($config['kinds'] as $kind => $kc) $body .= '<option value="' . $e($kind) . '">' . $e(W::kindName($kind)) . '</option>';
        $body .= '</select><button class="btn btn--blue">Обновить</button></form><p class="muted">Обычное обновление идёт само каждые 3 часа.</p></section>';
        $body .= '<section class="card"><h2>Журнал обновлений</h2><form class="row" method="get"><input type="hidden" name="p" value="runs"><label for="fs">Магазин</label><select id="fs" class="inp" name="s" onchange="this.form.submit()"><option value="">Все</option>';
        foreach ($config['stores'] as $sid => $s) $body .= '<option value="' . $e($sid) . '"' . ($sf === $sid ? ' selected' : '') . '>' . $e($s['name']) . '</option>';
        $body .= '</select><noscript><button class="btn">Показать</button></noscript></form>';
        if (!$runs) $body .= '<p class="empty">Журнал начнёт заполняться со следующего обновления цен.</p>';
        else { $body .= '<div class="tbl"><table><tr><th>Время</th><th>Раздел</th><th>Магазин</th><th>Итог</th><th class="r">Страниц</th><th class="r">Товаров</th><th class="r">Моделей</th><th class="r">Секунд</th></tr>';
            foreach ($runs as $r) $body .= '<tr><td>' . date('d.m H:i', (int) $r['ts']) . '</td><td>' . $e(isset($config['kinds'][$r['kind']]) ? W::kindName($r['kind']) : $r['kind']) . '</td><td>' . $e($storeName($r['store'])) . '</td><td>' . ((int) $r['ok'] ? a_status('good', 'успешно') : a_status('bad', 'ошибка')) . '</td><td class="r">' . (int) $r['pages'] . '</td><td class="r">' . a_n((int) $r['items']) . '</td><td class="r">' . a_n((int) $r['models']) . '</td><td class="r">' . (int) $r['sec'] . '</td></tr>';
            $body .= '</table></div>'; }
        $body .= '</section>';
    }

    if ($page === 'inbox') {
        $kinds = ['price' => 'Цена другая', 'model' => 'Другая модель/память', 'stock' => 'Нет в наличии', 'other' => 'Другое'];
        $states = ['new' => 'Новая', 'work' => 'В работе', 'done' => 'Закрыта'];
        $sel = function (array $r) use ($iid, $istate, $states, $e, $auth): string {
            $id = $iid($r); $cur = $istate[$id] ?? 'new';
            $h = '<form method="post" class="inline"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="act" value="inbox"><input type="hidden" name="id" value="' . $id . '"><select class="inp inp--sm st-' . $cur . '" name="state" onchange="this.form.submit()" aria-label="Статус">';
            foreach ($states as $k => $l) $h .= '<option value="' . $k . '"' . ($k === $cur ? ' selected' : '') . '>' . $l . '</option>';
            return $h . '</select><noscript><button class="btn btn--sm">OK</button></noscript></form>';
        };
        $body .= '<section class="card"><h2>Заявки магазинов <small>' . count($leads) . '</small></h2>';
        if (!$leads) $body .= '<p class="empty">Пока нет. Форма: <a href="/dokonlarga/">/dokonlarga/</a></p>';
        else { $body .= '<div class="tbl"><table><tr><th>Статус</th><th>Когда</th><th>Магазин</th><th>Сайт</th><th>Контакт</th><th>Комментарий</th></tr>';
            foreach (array_slice($leads, 0, 100) as $l) $body .= '<tr><td>' . $sel($l) . '</td><td>' . date('d.m H:i', (int) $l['at']) . '</td><td><b>' . $e($l['shop'] ?? '') . '</b></td><td>' . $e($l['site'] ?? '') . '</td><td>' . $e(($l['contact'] ?? '') . (!empty($l['name']) ? ', ' . $l['name'] : '')) . '</td><td>' . nl2br($e($l['text'] ?? '')) . '</td></tr>';
            $body .= '</table></div>'; }
        $body .= '</section><section class="card"><h2>Сообщения об ошибках в ценах <small>' . count($reports) . '</small></h2>';
        if (!$reports) $body .= '<p class="empty">Пока нет.</p>';
        else { $body .= '<div class="tbl"><table><tr><th>Статус</th><th>Когда</th><th>Модель</th><th>Магазин</th><th>Что не так</th><th class="r">Цена у нас</th><th>Комментарий</th></tr>';
            foreach (array_slice($reports, 0, 150) as $r) $body .= '<tr><td>' . $sel($r) . '</td><td>' . date('d.m H:i', (int) $r['at']) . '</td><td><a href="' . $plink($r['key']) . '">' . $e($name($r['key'])) . '</a></td><td>' . $e($storeName($r['store'])) . '</td><td>' . $e($kinds[$r['kind']] ?? $r['kind']) . '</td><td class="r">' . a_n((int) $r['price']) . '</td><td>' . $e($r['note'] ?? '') . '</td></tr>';
            $body .= '</table></div>'; }
        $body .= '</section>';
    }

    if ($page === 'assistant') {
        $set = Assistant::settings($store);
        $prov = $set['provider']; $pv = Assistant::PROVIDERS[$prov]; $free = $prov !== 'claude';
        $hasKey = Assistant::hasKey($config['storage'], $prov); $usable = Assistant::usable($set, $config['storage']); $mdl = Assistant::model($set);
        $ad = $stats->aiDaily(30);
        $usd = fn(int $micro) => '$' . number_format($micro / 1e6, $micro < 1e5 ? 3 : 2, ',', ' ');
        $today = $ad[Stats::day(0)] ?? ['n' => 0, 'ok' => 0, 'cost' => 0, 'users' => 0];
        $n30 = array_sum(array_column($ad, 'n')); $ok30 = array_sum(array_column($ad, 'ok'));
        $costToday = $stats->aiCost(Stats::day(0)); $cost30 = $stats->aiCost(Stats::day(29));
        $state = !$usable ? a_status('warn', $hasKey ? 'нет модели' : 'нет ключа') : ($set['enabled'] ? a_status('good', 'включён') : a_status('warn', 'выключен'));
        $csrf = '<input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="prov" value="' . $e($prov) . '">';
        $body .= $note . '<div class="tiles">'
            . a_tile('Состояние', $set['enabled'] && $usable ? 'Включён' : 'Не отвечает', null, !$hasKey ? 'нужен API-ключ' : ($usable ? 'ключ сохранён' : 'выберите модель'))
            . a_tile('Вопросов сегодня', a_n($today['n']), null, 'людей: ' . a_n($today['users']))
            . a_tile('Расход сегодня', $free ? '$0' : $usd($costToday), null, $free ? 'бесплатный тариф' : 'лимит ' . $usd((int) ($set['daily_usd'] * 1e6)) . ' в день')
            . a_tile('Расход за 30 дней', $usd($cost30), null, $n30 ? 'в среднем ' . $usd((int) round($cost30 / max(1, $n30))) . ' за вопрос' : 'пока нет вопросов')
            . a_tile('Вопросов за 30 дней', a_n($n30), null, 'с ответом: ' . ($n30 ? round($ok30 / $n30 * 100) : 0) . '%')
            . a_tile('Модель', $pv['name'], null, $free ? ($mdl !== '' ? $mdl : 'модель не выбрана') : '$0,10 / $0,50 за 1 млн токенов')
            . '</div>';
        $radios = '';
        foreach (Assistant::PROVIDERS as $pid => $pp) {
            $radios .= '<label class="chk"><input type="radio" name="provider" value="' . $e($pid) . '"' . ($pid === $prov ? ' checked' : '') . '> <b>' . $e($pp['name']) . '</b>&nbsp;<span class="muted">' . $e($pp['note'])
                . (Assistant::hasKey($config['storage'], $pid) ? ' · ключ есть' : '') . '</span></label>';
        }
        $body .= '<div class="cols cols--2"><section class="card"><h2>Настройки ' . $state . '</h2>'
            . '<form method="post" class="form"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><input type="hidden" name="act" value="ai">'
            . '<label class="chk"><input type="checkbox" name="enabled" value="1"' . ($set['enabled'] ? ' checked' : '') . '> Показывать помощника на сайте</label>'
            . '<fieldset class="form"><legend>Кто отвечает</legend>' . $radios . '</fieldset>'
            . '<p class="muted small">Бесплатные тарифы: лимит запросов в минуту и в день (при наплыве посетителей чат ответит «занят»), вопросы могут идти на обучение моделей провайдера (это написано на странице приватности), на узбекском отвечают слабее Claude.</p>'
            . '<label>Дневной лимит расходов, $<input class="num" type="number" name="daily_usd" min="0" max="100" step="0.1" value="' . $e((string) $set['daily_usd']) . '"></label>'
            . '<label>Вопросов от одного посетителя в день<input class="num" type="number" name="per_visitor" min="1" max="500" value="' . (int) $set['per_visitor'] . '"></label>'
            . '<p class="muted small">Лимит расходов действует только для Claude. Пока сайт закрыт, помощника видите только вы.</p>'
            . '<p><button class="btn btn--blue">Сохранить</button></p></form></section>'
            . '<section class="card"><h2>API-ключ ' . $e($pv['name']) . '</h2>'
            . '<p>' . ($hasKey ? a_status('good', 'ключ сохранён на сервере') : a_status('warn', 'ключа нет')) . '</p>'
            . '<p class="muted small">Ключ создаётся на ' . $e($pv['site']) . ($free ? '' : ', там же пополняется баланс') . '. Ключ хранится в storage на сервере и обратно не показывается. Чтобы настроить другого провайдера, выберите его слева и нажмите «Сохранить».</p>'
            . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="ai-key">'
            . '<label>' . ($hasKey ? 'Заменить ключ' : 'Ключ') . '<input type="password" name="api_key" autocomplete="off" spellcheck="false"></label>'
            . '<p><button class="btn btn--blue">Сохранить ключ</button></p></form>';
        if ($free && $hasKey) {
            $list = ($store->load('ai_models') ?? [])[$prov] ?? ['list' => [], 'at' => 0];
            $opts = $list['list'];
            if ($mdl !== '' && !in_array($mdl, $opts, true)) array_unshift($opts, $mdl);
            $body .= '<h3>Модель</h3>'
                . '<form method="post" class="row">' . $csrf . '<input type="hidden" name="act" value="ai-models"><button class="btn">Загрузить список моделей</button>'
                . ($list['at'] ? '<span class="muted small">обновлён ' . date('d.m H:i', (int) $list['at']) . ', моделей: ' . count($list['list']) . '</span>' : '') . '</form>';
            if ($opts) {
                $body .= '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="ai-model"><label>Модель<select name="model">';
                foreach ($opts as $o) $body .= '<option' . ($o === $mdl ? ' selected' : '') . '>' . $e($o) . '</option>';
                $body .= '</select></label><p class="muted small">Берите быструю модель с поддержкой инструментов (function calling): у Gemini это варианты Flash, у Groq крупные Llama/Qwen, у OpenRouter модели с «:free».</p><p><button class="btn btn--blue">Сохранить модель</button></p></form>';
            }
        }
        $body .= ($hasKey ? '<div class="row"><form method="post">' . $csrf . '<input type="hidden" name="act" value="ai-check"><button class="btn">Проверить' . ($free ? ' модель' : ' ключ') . '</button></form>'
                . '<form method="post">' . $csrf . '<input type="hidden" name="act" value="ai-key-del"><button class="btn btn--red">Удалить ключ</button></form></div>' : '')
            . '</section></div>';
        $body .= '<div class="cols"><section class="card card--wide"><h2>Вопросы по дням <small>30 дней</small></h2>'
            . '<div class="scrollx">' . a_columns(array_combine(array_keys($ad), array_column($ad, 'n')), 'Вопросы') . '</div>'
            . a_table(['День', 'Вопросов', 'С ответом', 'Людей', 'Расход'], array_map(fn($d, $r) => [a_day($d), $r['n'], $r['ok'], $r['users'], $usd($r['cost'])], array_keys($ad), $ad), 'Таблица по дням') . '</section></div>';
        $top = $stats->aiCards(30);
        $tl = []; $links = [];
        foreach ($top as $k => $n) { $tl[$name($k)] = $n; $links[$name($k)] = $plink($k); }
        $body .= '<section class="card"><h2>Что советует чаще всего <small>30 дней</small></h2>' . a_hbars($tl, $links) . '</section>';
        $flt = in_array($_GET['f'] ?? '', ['nocards', 'errors'], true) ? $_GET['f'] : '';
        $body .= '<section class="card"><h2>Последние вопросы</h2><div class="row small"><a href="/admin/?p=assistant"' . ($flt === '' ? ' aria-current="page"' : '') . '>Все</a> · <a href="/admin/?p=assistant&amp;f=nocards"' . ($flt === 'nocards' ? ' aria-current="page"' : '') . '>Без модели в ответе</a> · <a href="/admin/?p=assistant&amp;f=errors"' . ($flt === 'errors' ? ' aria-current="page"' : '') . '>Ошибки</a></div>';
        $rows = $stats->aiRecent(60, $flt);
        $aiErr = ['auth' => 'ошибка: ключ не принят', 'nokey' => 'ошибка: нет ключа', 'network' => 'ошибка: нет связи с провайдером', 'busy' => 'ошибка: лимит запросов провайдера', 'refusal' => 'отказ модели (тема не по делу)', 'empty' => 'пустой ответ', 'rounds' => 'не уложился в 4 шага поиска', 'fail' => 'ошибка сервера'];
        if (!$rows) $body .= '<p class="empty">Пока вопросов нет.</p>';
        else {
            $body .= '<div class="tbl"><table><tr><th>Когда</th><th>Вопрос</th><th>Ответ</th><th>Карточки</th><th class="r">Токены</th><th class="r">Цена</th><th class="r">Время</th></tr>';
            foreach ($rows as $r) {
                $cards = array_filter(explode(',', (string) $r['cards']));
                $body .= '<tr><td>' . date('d.m H:i', (int) $r['ts']) . ($r['adm'] ? ' <small class="muted">вы</small>' : '') . '</td><td>' . $e($r['q']) . '</td><td class="ans">' . ($r['ok'] ? $e(mb_strimwidth(preg_replace('~\[\[[^\]]+\]\]~', '', (string) $r['answer']), 0, 220, '…')) : '<span class="bad">' . $e($aiErr[substr((string) $r['answer'], 6)] ?? (string) $r['answer']) . '</span>') . '</td>'
                    . '<td>' . implode('<br>', array_map(fn($k) => '<a href="' . $plink($k) . '">' . $e($name($k)) . '</a>', $cards)) . '</td><td class="r">' . a_n((int) $r['tin'] + (int) $r['tout']) . '</td><td class="r">' . $usd((int) $r['cost']) . '</td><td class="r">' . round((int) $r['ms'] / 1000, 1) . ' с</td></tr>';
            }
            $body .= '</table></div>';
        }
        $body .= '<p class="muted small">Вопросы хранятся без IP-адреса, как и вся статистика.</p></section>';
    }

    if ($page === 'bot') {
        $set = Bot::settings($config['storage']);
        $has = $set['token'] !== '';
        $csrf = '<input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '">';
        $n = fn(string $sql) => $pdo ? (int) $pdo->query($sql)->fetchColumn() : 0;
        $body .= $note . '<div class="tiles">'
            . a_tile('Состояние', $has ? ($set['enabled'] ? 'Включён' : 'Выключен') : 'Не подключён', null, $has ? '@' . $set['username'] : 'нужен токен')
            . a_tile('Пользователей', a_n($n('SELECT COUNT(*) FROM tg_users')), null, 'за 7 дней: +' . a_n($n('SELECT COUNT(*) FROM tg_users WHERE ts > ' . (time() - 7 * 86400))))
            . a_tile('Подписок на цену', a_n($n('SELECT COUNT(*) FROM tg_subs')), null, 'людей: ' . a_n($n('SELECT COUNT(DISTINCT chat) FROM tg_subs')))
            . '</div><div class="cols cols--2"><section class="card"><h2>Подключение</h2>'
            . '<p class="muted small">1. В Telegram откройте @BotFather, отправьте /newbot и придумайте имя. 2. Скопируйте токен и вставьте сюда. Токен хранится на сервере и обратно не показывается.</p>'
            . '<form method="post" class="form">' . $csrf . '<input type="hidden" name="act" value="bot-token"><label>' . ($has ? 'Заменить токен' : 'Токен бота') . '<input type="password" name="token" autocomplete="off" spellcheck="false" required></label><p><button class="btn btn--blue">Подключить</button></p></form>'
            . ($has ? '<form method="post" class="row">' . $csrf . '<a class="btn" href="https://t.me/' . $e($set['username']) . '" target="_blank" rel="noopener">Открыть бота ↗</a>'
                . ($set['enabled'] ? '<button class="btn" name="act" value="bot-off">Выключить</button>' : '<button class="btn btn--blue" name="act" value="bot-on">Включить</button>')
                . '<button class="btn" name="act" value="bot-setup">Обновить оформление</button><button class="btn btn--red" name="act" value="bot-del">Удалить токен</button></form>'
                . '<h3>Осталось сделать в @BotFather</h3><p class="muted small">1. /mybots → ваш бот → Bot Settings → Configure Mini App → Enable, адрес <code>' . $e(rtrim($config['site_url'], '/')) . '/tg/</code>. Появится кнопка «Открыть приложение» в профиле.<br>2. Edit Bot → Edit Description Picture: загрузите <a href="/assets/tg-banner.png" download>эту картинку</a>.<br>3. Edit Bot → Edit Botpic: <a href="/assets/icon-p-512.png" download>аватар</a>.</p>' : '')
            . '</section><section class="card"><h2>За чем следят чаще всего</h2>';
        $top = []; $links = [];
        foreach ($pdo ? $pdo->query('SELECT pkey, COUNT(*) AS n FROM tg_subs GROUP BY pkey ORDER BY n DESC LIMIT 15')->fetchAll(PDO::FETCH_ASSOC) : [] as $r) { $top[$name($r['pkey'])] = (int) $r['n']; $links[$name($r['pkey'])] = $plink($r['pkey']); }
        $body .= a_hbars($top, $links) . '</section></div>';
    }

    if ($page === 'settings') {
        $body .= '<section class="card"><h2>Доступ к сайту</h2><p class="state' . ($open ? ' is-open' : '') . '"><i></i>' . ($open ? 'Открыт для всех' : 'Закрыт: посетители видят заглушку') . '</p>'
            . '<p class="muted">Пока вы вошли, вы видите настоящий сайт в этом браузере, даже когда он закрыт.</p>'
            . '<form method="post" class="row"><input type="hidden" name="csrf" value="' . $e($auth->csrf()) . '"><a class="btn" href="/" target="_blank" rel="noopener">Открыть сайт ↗</a>'
            . ($open ? '<button class="btn btn--red" name="act" value="close">Закрыть заглушкой</button>' : '<button class="btn btn--blue" name="act" value="open">Открыть для всех</button>') . '</form></section>';
        $body .= '<section class="card"><h2>База данных</h2>' . ($pdo ? '<p>' . a_status('good', Db::driver() === 'mysql' ? 'MySQL подключена' : 'SQLite (локальная)') . '</p><p class="muted">Товаров в базе: ' . a_n((int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()) . ', событий всего: ' . a_n((int) $pdo->query('SELECT COUNT(*) FROM events')->fetchColumn()) . '.</p>' : '<p>' . a_status('bad', 'Нет подключения (' . Db::$error . ')') . '</p>') . '</section>';
        $alog = $store->load('admin_log') ?? [];
        $body .= '<section class="card"><h2>Журнал действий в админке</h2>' . ($alog ? '<div class="tbl"><table><tr><th>Когда</th><th>Что</th></tr>' . implode('', array_map(fn($r) => '<tr><td>' . date('d.m H:i', (int) $r['at']) . '</td><td>' . $e($r['what']) . '</td></tr>', array_slice($alog, 0, 50))) . '</table></div>' : '<p class="empty">Пока пусто.</p>') . '</section>';
    }
}
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= $in ? $e($nav[$page]) . ' · ' : '' ?>Админка · Arzonbek</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="stylesheet" href="<?= $v('admin.css') ?>">
</head>
<body>
<?php if (!$in): ?>
<main class="login">
  <a class="brand" href="/"><img src="/assets/img/mark.svg" width="40" height="40" alt=""><span>arzon<b>bek</b></span></a>
  <section class="card">
    <h1>Вход в админку</h1>
<?php if ($err): ?><p class="msg msg--bad"><?= $e($err) ?></p><?php endif ?>
<?php if (!$auth->hasPassword()): ?>
    <p>Пароль ещё не задан. На сервере, в папке сайта, выполните: <code>php8.3 cron/admin-password.php</code></p>
<?php else: ?>
    <form method="post" class="row"><input type="hidden" name="act" value="login"><label class="sr" for="pw">Пароль</label><input id="pw" class="inp" type="password" name="password" autocomplete="current-password" required autofocus placeholder="Пароль"><button class="btn btn--blue">Войти</button></form>
<?php endif ?>
  </section>
</main>
<?php else: ?>
<div class="shell">
  <aside class="side">
    <a class="brand" href="/admin/"><img src="/assets/img/mark.svg" width="36" height="36" alt=""><span>arzon<b>bek</b></span></a>
    <nav aria-label="Разделы админки">
<?php foreach ($nav as $k => $l): ?>
      <a href="/admin/?p=<?= $k ?>"<?= $k === $page ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><?= $icons[$k] ?></svg><span><?= $e($l) ?></span><?php if ($k === 'inbox' && $newIn): ?><b class="badge"><?= $newIn ?></b><?php endif ?></a>
<?php endforeach ?>
    </nav>
    <div class="side__foot">
      <p class="state<?= $open ? ' is-open' : '' ?>"><i></i><?= $open ? 'Сайт открыт' : 'Сайт закрыт' ?></p>
      <form method="post"><input type="hidden" name="csrf" value="<?= $e($auth->csrf()) ?>"><button class="btn btn--sm btn--ghost" name="act" value="logout">Выйти</button></form>
    </div>
  </aside>
  <main class="main">
    <header class="top"><h1><?= $e($nav[$page]) ?></h1><span class="muted"><?= date('d.m.Y H:i') ?> · Ташкент</span></header>
<?php if ($msg): ?><p class="msg"><?= $e($msg) ?></p><?php endif ?>
<?php if ($err): ?><p class="msg msg--bad"><?= $e($err) ?></p><?php endif ?>
    <?= $body ?>
  </main>
</div>
<div class="tip" role="tooltip" hidden></div>
<script src="<?= $v('admin.js') ?>" defer></script>
<?php endif ?>
</body>
</html>
