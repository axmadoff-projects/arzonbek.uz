<?php
/** JSON for the Mini App. Reading the catalog is public; subscriptions need Telegram's signed initData. */
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Shop', 'Catalog', 'Search', 'Specs', 'Db', 'Web', 'Bot', 'Tma'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$out = function (array $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};
$set = Bot::settings($config['storage']);
// Closed site: nothing to show until the admin opens it.
if (empty((new Store($config['storage']))->load('site')['open'])) $out(['error' => 'closed'], 403);
$lang = ($_GET['lang'] ?? '') === 'ru' ? 'ru' : 'uz';
W::boot($config, $lang);
$str = fn(string $k): string => is_string($_GET[$k] ?? null) ? $_GET[$k] : '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 20000), true);
    $uid = $set['enabled'] && is_array($in) ? Tma::userId((string) ($in['initData'] ?? ''), $set['token'], time()) : 0;
    $pdo = Db::get($config);
    if (!$uid || !$pdo) $out(['error' => 'auth'], 401);
    $bot = new Bot($pdo, fn(string $m, array $p) => Bot::api($set['token'], $m, $p), Bot::ui($config['storage']));
    $key = (string) ($in['key'] ?? '');
    $act = (string) ($in['act'] ?? '');
    if ($act === 'watch') {
        $why = $bot->watch($uid, $key, (int) ($in['target'] ?? 0), $lang);
        if ($why !== '') $out(['error' => $why], 422);
    } elseif ($act === 'unwatch') $bot->unwatch($uid, $key);
    elseif ($act === 'open') $bot->log('app', $uid);
    $out(['subs' => $bot->watched($uid)]);
}

match ($str('a')) {
    'deals' => $out(['items' => Tma::deals($str('band'))]),
    'sections' => $out(['items' => Tma::sections()]),
    'list' => $out(Tma::listing($str('kind'), $str('brand'), (int) $str('page'))),
    'search' => $out(['items' => Tma::search(Db::get($config), $str('q'))]),
    'product' => ($p = Tma::product($str('key'))) ? $out($p) : $out(['error' => 'gone'], 404),
    default => $out(['error' => 'bad'], 400),
};
