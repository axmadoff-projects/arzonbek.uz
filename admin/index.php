<?php
/**
 * Arzonbek admin: /admin/
 * Sign-in (password set on the server: php8.3 cron/admin-password.php), store status, open/close the site.
 * While the site is closed, everybody sees the placeholder and a signed-in admin sees the real site.
 */
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent');
require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Auth.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Search.php';
require __DIR__ . '/../app/Db.php';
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
            header('Location: /admin/?ok=' . $act, true, 303); exit;
        }
    } else {
        $err = 'Сессия устарела, войдите снова.';
    }
}
if (($_GET['ok'] ?? '') === 'open') $msg = 'Сайт открыт для всех.';
if (($_GET['ok'] ?? '') === 'close') $msg = 'Сайт закрыт: посетители видят заглушку.';

$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$css = '/assets/site.css?v=' . filemtime(__DIR__ . '/../assets/site.css');
$in = $auth->loggedIn();
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Админка · Arzonbek</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="stylesheet" href="<?= $css ?>">
<style>
.adm{width:min(880px,100% - 32px);margin:40px auto}
.adm__head{display:flex;align-items:center;justify-content:space-between;gap:12px;margin-bottom:24px}
.adm__box{border:1px solid var(--line);border-radius:24px;padding:24px;margin-top:16px}
.adm__box h2{font-size:18px;margin-bottom:12px}
.adm form{display:flex;flex-wrap:wrap;gap:10px;align-items:center}
.adm input[type=password]{flex:1;min-width:220px;min-height:48px;border:1px solid #cfd6e4;border-radius:14px;padding:0 16px;font-size:16px}
.adm__msg{padding:12px 16px;border-radius:14px;background:var(--green-s);color:var(--green-d);font-weight:700;margin-bottom:12px}
.adm__err{background:#fdecec;color:#a11}
.adm__state{display:inline-flex;align-items:center;gap:8px;font-weight:800;font-size:18px}
.adm__state i{width:12px;height:12px;border-radius:50%;background:#d97706}
.adm__state.is-open i{background:var(--green)}
.adm table{width:100%;border-collapse:collapse;font-size:14px}
.adm td,.adm th{text-align:left;padding:10px 8px;border-top:1px solid var(--line)}
.adm th{color:var(--sub);font-weight:700;font-size:12px}
.pill--red{border-color:#e5b4b4;color:#a11}
</style>
</head>
<body>
<main class="adm">
  <div class="adm__head"><a class="logo" href="/"><img src="/assets/img/mark.svg" width="40" height="40" alt=""><span>arzon<b>bek</b></span></a><?php if ($in): ?><form method="post"><input type="hidden" name="csrf" value="<?= $e($auth->csrf()) ?>"><button class="pill pill--sm" name="act" value="logout">Выйти</button></form><?php endif ?></div>
<?php if ($msg): ?><p class="adm__msg"><?= $e($msg) ?></p><?php endif ?>
<?php if ($err): ?><p class="adm__msg adm__err"><?= $e($err) ?></p><?php endif ?>
<?php if (!$in): ?>
  <div class="adm__box">
    <h1 class="two">Вход в админку</h1>
<?php if (!$auth->hasPassword()): ?>
    <p>Пароль ещё не задан. На сервере, в папке сайта, выполните: <code>php8.3 cron/admin-password.php</code></p>
<?php else: ?>
    <form method="post"><input type="hidden" name="act" value="login"><label class="sr" for="pw">Пароль</label><input id="pw" type="password" name="password" autocomplete="current-password" required autofocus><button class="pill pill--blue">Войти</button></form>
<?php endif ?>
  </div>
<?php else:
    $site = $store->load('site') ?? [];
    $open = !empty($site['open']);
?>
  <div class="adm__box">
    <h2>Доступ к сайту</h2>
    <p class="adm__state<?= $open ? ' is-open' : '' ?>"><i></i><?= $open ? 'Открыт для всех' : 'Закрыт: посетители видят заглушку' ?></p>
    <p class="muted" style="margin:6px 0 14px">Пока вы вошли, вы видите настоящий сайт в этом браузере, даже когда он закрыт.</p>
    <form method="post"><input type="hidden" name="csrf" value="<?= $e($auth->csrf()) ?>">
      <a class="pill pill--blue" href="/">Открыть сайт</a>
      <?php if ($open): ?><button class="pill pill--red" name="act" value="close">Закрыть заглушкой</button><?php else: ?><button class="pill" name="act" value="open">Открыть для всех</button><?php endif ?>
    </form>
  </div>
<?php
    $pdo = Db::get($config);
    $dbs = null;
    if ($pdo) {
        $day = date('Y-m-d');
        $dbs = ['products' => (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn()];
        foreach (['view', 'go', 'miss'] as $t) {
            $st = $pdo->prepare('SELECT COUNT(*) FROM events WHERE day = ? AND type = ? AND adm = 0');
            $st->execute([$day, $t]);
            $dbs[$t] = (int) $st->fetchColumn();
        }
    }
?>
  <div class="adm__box">
    <h2>База данных</h2>
<?php if ($dbs): ?>
    <p class="adm__state is-open"><i></i><?= $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? 'MySQL подключена' : 'SQLite (локальная)' ?></p>
    <p class="muted" style="margin-top:6px">Товаров в базе: <b><?= $dbs['products'] ?></b>. Сегодня от посетителей: просмотров товаров <b><?= $dbs['view'] ?></b>, переходов в магазины <b><?= $dbs['go'] ?></b>, поисков без результата <b><?= $dbs['miss'] ?></b>. Подробная аналитика появится в новой админке.</p>
<?php else: ?>
    <p class="adm__state"><i></i>Нет подключения (<?= $e(Db::$error) ?>). Сайт работает на JSON-файлах.</p>
<?php endif ?>
  </div>
<?php foreach ($config['kinds'] as $kind => $kc):
    $cat = $store->load($kc['file']) ?? ['products' => []];
    $status = $store->load($kc['status']) ?? [];
    $both = count(array_filter($cat['products'] ?? [], fn($p) => count($p['offers']) > 1));
?>
  <div class="adm__box">
    <h2><?= $kind === 'tv' ? 'Телевизоры' : 'Телефоны' ?>: магазины</h2>
    <p class="muted" style="margin-bottom:10px">Моделей в каталоге: <b><?= count($cat['products'] ?? []) ?></b>, в 2 и более магазинах: <b><?= $both ?></b>. Обновление каждые 3 часа.</p>
    <table><tr><th>Магазин</th><th>Моделей</th><th>Обновлено</th><th>Страниц</th><th>Ошибка</th></tr>
<?php foreach ($config['stores'] as $id => $s): if ($kind !== 'phones' && !isset($s[$kind])) continue; $st = $status[$id] ?? []; $n = count(array_filter($cat['products'] ?? [], fn($p) => isset($p['offers'][$id]))); ?>
      <tr><td><b><?= $e($s['name']) ?></b></td><td><?= $n ?></td><td><?= !empty($st['ok']) ? date('d.m H:i', (int) $st['ok']) : '—' ?></td><td><?= (int) ($st['pages'] ?? 0) ?></td><td><?= !empty($st['err']) && ($st['err'] > ($st['ok'] ?? 0)) ? date('d.m H:i', (int) $st['err']) : '—' ?></td></tr>
<?php endforeach ?>
    </table>
  </div>
<?php endforeach ?>
<?php
    $leads = $store->load('leads') ?? [];
    $reports = $store->load('reports') ?? [];
    $tvKeys = ($store->load('tv') ?? [])['products'] ?? [];
    $kinds = ['price' => 'Цена другая', 'model' => 'Другая модель/память', 'stock' => 'Нет в наличии', 'other' => 'Другое'];
?>
  <div class="adm__box">
    <h2>Заявки магазинов (<?= count($leads) ?>)</h2>
<?php if (!$leads): ?><p class="muted">Пока нет. Форма: <a href="/dokonlarga/">/dokonlarga/</a></p><?php else: ?>
    <table><tr><th>Когда</th><th>Магазин</th><th>Сайт</th><th>Контакт</th><th>Комментарий</th></tr>
<?php foreach (array_slice($leads, 0, 50) as $l): ?>
      <tr><td><?= date('d.m H:i', (int) $l['at']) ?></td><td><b><?= $e($l['shop'] ?? '') ?></b></td><td><?= $e($l['site'] ?? '') ?></td><td><?= $e(($l['contact'] ?? '') . (!empty($l['name']) ? ', ' . $l['name'] : '')) ?></td><td><?= nl2br($e($l['text'] ?? '')) ?></td></tr>
<?php endforeach ?>
    </table>
<?php endif ?>
  </div>
  <div class="adm__box">
    <h2>Сообщения об ошибках (<?= count($reports) ?>)</h2>
<?php if (!$reports): ?><p class="muted">Пока нет.</p><?php else: ?>
    <table><tr><th>Когда</th><th>Модель</th><th>Магазин</th><th>Что не так</th><th>Цена у нас</th><th>Комментарий</th></tr>
<?php foreach (array_slice($reports, 0, 100) as $r): ?>
      <tr><td><?= date('d.m H:i', (int) $r['at']) ?></td><td><a href="/ru/<?= isset($tvKeys[$r['key']]) ? 'televizor' : 'telefon' ?>/<?= $e($r['key']) ?>/"><?= $e($r['key']) ?></a></td><td><?= $e($config['stores'][$r['store']]['name'] ?? $r['store']) ?></td><td><?= $e($kinds[$r['kind']] ?? $r['kind']) ?></td><td><?= number_format((int) $r['price'], 0, '', ' ') ?></td><td><?= $e($r['note'] ?? '') ?></td></tr>
<?php endforeach ?>
    </table>
<?php endif ?>
  </div>
<?php endif ?>
</main>
</body>
</html>
