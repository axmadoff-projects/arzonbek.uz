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
require __DIR__ . '/../app/Manual.php';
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
$msg = null; $err = null; $keep = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = (string) ($_POST['act'] ?? '');
    if ($act === 'login') {
        $r = $auth->login((string) ($_POST['password'] ?? ''), (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ($r === true) { header('Location: /admin/', true, 303); exit; }
        $err = $r;
    } elseif ($auth->loggedIn() && $auth->checkCsrf($_POST['csrf'] ?? null)) {
        if ($act === 'logout') { $auth->logout(); header('Location: /admin/', true, 303); exit; }
        if ($act === 'price') {
            $cat = $store->load('phones') ?? ['products' => []];
            $r = Manual::clean($_POST, $config, $cat['products'], time());
            if (is_string($r)) { $err = $r; $keep = $_POST; }
            else {
                $all = $store->load('manual') ?? [];
                $all[Manual::id($r['store'], $r['key'])] = $r;
                $store->save($all, 'manual');
                header('Location: /admin/?ok=price&s=' . rawurlencode($r['store']) . '#prices', true, 303); exit;
            }
        }
        if ($act === 'unprice') {
            $all = $store->load('manual') ?? [];
            unset($all[(string) ($_POST['id'] ?? '')]);
            $store->save($all, 'manual');
            header('Location: /admin/?ok=unprice#prices', true, 303); exit;
        }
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
if (($_GET['ok'] ?? '') === 'price') $msg = 'Цена сохранена и уже видна на сайте.';
if (($_GET['ok'] ?? '') === 'unprice') $msg = 'Цена удалена.';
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
.adm__price{display:grid!important;grid-template-columns:1fr 2fr;gap:12px!important;align-items:end!important}
.adm__price label:not(.cmp){display:flex;flex-direction:column;gap:6px;font-weight:700;font-size:13px;color:var(--sub)}
.adm__price input:not([type=checkbox]),.adm__price select{min-height:46px;border:1px solid #cfd6e4;border-radius:12px;padding:0 12px;font-size:15px;color:var(--ink);background:#fff}
@media (max-width:640px){.adm__price{grid-template-columns:1fr}}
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
    $cat = $store->load('phones') ?? ['products' => []];
    $status = $store->load('status') ?? [];
    $both = count(array_filter($cat['products'], fn($p) => count($p['offers']) > 1));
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
  <div class="adm__box" id="prices">
    <h2>Ручные цены</h2>
    <p class="muted" style="margin-bottom:12px">Для магазинов, которые закрыты от роботов. Откройте товар на сайте магазина, вставьте ссылку и цену. Цена показывается на сайте 7 дней с пометкой даты проверки, потом её нужно обновить.</p>
<?php $manual = $store->load('manual') ?? []; $names = []; foreach ($cat['products'] as $k => $p) $names[$k] = $p['name'] . ' ' . ($p['rom'] >= 1024 ? ($p['rom'] / 1024) . ' TB' : $p['rom'] . ' GB'); asort($names, SORT_NATURAL | SORT_FLAG_CASE); $selStore = (string) ($keep['store'] ?? ($_GET['s'] ?? '')); ?>
    <form method="post" class="adm__price"><input type="hidden" name="csrf" value="<?= $e($auth->csrf()) ?>"><input type="hidden" name="act" value="price">
      <label>Магазин<select name="store" required><option value="">—</option><?php foreach ($config['manual'] as $id => $m): ?><option value="<?= $e($id) ?>"<?= $selStore === $id ? ' selected' : '' ?>><?= $e($m['name']) ?></option><?php endforeach ?></select></label>
      <label class="wide">Телефон<input name="key_name" list="phones" required placeholder="Начните вводить: iPhone 17 256" value="<?= $e(isset($keep['key']) ? ($names[$keep['key']] ?? '') : '') ?>" autocomplete="off"><input type="hidden" name="key" value="<?= $e((string) ($keep['key'] ?? '')) ?>"></label>
      <datalist id="phones"><?php foreach ($names as $k => $n): ?><option value="<?= $e($n) ?>" data-k="<?= $e($k) ?>"></option><?php endforeach ?></datalist>
      <label>Цена, сум<input name="price" inputmode="numeric" required placeholder="12 990 000" value="<?= $e((string) ($keep['price'] ?? '')) ?>"></label>
      <label class="wide">Ссылка на товар<input name="url" type="url" required placeholder="https://mediapark.uz/products/view/…" value="<?= $e((string) ($keep['url'] ?? '')) ?>"></label>
      <label class="cmp"><input type="checkbox" name="avail" value="1" checked> В наличии</label>
      <button class="pill pill--blue">Сохранить цену</button>
    </form>
<?php if ($manual): uasort($manual, fn($a, $b) => $b['at'] <=> $a['at']); ?>
    <table style="margin-top:16px"><tr><th>Магазин</th><th>Телефон</th><th>Цена</th><th>Внесена</th><th></th></tr>
<?php foreach ($manual as $id => $m): $old = time() - $m['at'] > Manual::MAX_AGE; ?>
      <tr<?= $old ? ' style="opacity:.5"' : '' ?>><td><?= $e($config['manual'][$m['store']]['name'] ?? $m['store']) ?></td><td><a href="<?= $e($m['url']) ?>" target="_blank" rel="noopener"><?= $e($names[$m['key']] ?? $m['key']) ?></a><?= $m['avail'] ? '' : ' <small class="muted">нет в наличии</small>' ?></td><td><?= number_format((int) $m['price'], 0, '', ' ') ?></td><td><?= date('d.m H:i', (int) $m['at']) ?><?= $old ? ' <small>устарела</small>' : '' ?></td>
        <td><form method="post"><input type="hidden" name="csrf" value="<?= $e($auth->csrf()) ?>"><input type="hidden" name="id" value="<?= $e($id) ?>"><button class="pill pill--sm" name="act" value="unprice">Удалить</button></form></td></tr>
<?php endforeach ?>
    </table>
<?php endif ?>
  </div>
  <div class="adm__box">
    <h2>Магазины</h2>
    <p class="muted" style="margin-bottom:10px">Моделей в каталоге: <b><?= count($cat['products']) ?></b>, в 2 и более магазинах: <b><?= $both ?></b>. Обновление каждые 3 часа.</p>
    <table><tr><th>Магазин</th><th>Моделей</th><th>Обновлено</th><th>Страниц</th><th>Ошибка</th></tr>
<?php foreach ($config['stores'] as $id => $s): $st = $status[$id] ?? []; $n = count(array_filter($cat['products'], fn($p) => isset($p['offers'][$id]))); ?>
      <tr><td><b><?= $e($s['name']) ?></b></td><td><?= $n ?></td><td><?= !empty($st['ok']) ? date('d.m H:i', (int) $st['ok']) : '—' ?></td><td><?= (int) ($st['pages'] ?? 0) ?></td><td><?= !empty($st['err']) && ($st['err'] > ($st['ok'] ?? 0)) ? date('d.m H:i', (int) $st['err']) : '—' ?></td></tr>
<?php endforeach ?>
    </table>
  </div>
<?php endif ?>
</main>
<script>
// Phone picker: the visible field shows the name, the hidden one gets the catalog key.
(() => {
  const f = document.querySelector('[name=key_name]');
  if (!f) return;
  const map = new Map([...document.querySelectorAll('#phones option')].map((o) => [o.value, o.dataset.k]));
  const hid = document.querySelector('[name=key]');
  const sync = () => { hid.value = map.get(f.value) || ''; f.setCustomValidity(hid.value ? '' : 'Выберите телефон из списка'); };
  f.addEventListener('input', sync);
  sync();
})();
</script>
</body>
</html>
