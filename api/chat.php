<?php
/** The helper's line to the operator: POST sends a visitor's message to Telegram, GET brings the answers. */
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Inbox', 'Bot', 'Support'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');
$out = function (array $d, int $code = 200): never {
    http_response_code($code);
    echo json_encode($d, JSON_UNESCAPED_UNICODE);
    exit;
};
$bot = Bot::settings($config['storage']);
$token = $bot['token'];
$sup = new Support($config['storage'], fn(string $m, array $p) => Bot::api($token, $m, $p));

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $in = json_decode((string) file_get_contents('php://input', false, null, 0, 8192), true);
    if (!Inbox::sameSite($_SERVER) || !is_array($in) || !Support::validToken($in['t'] ?? null) || !is_string($in['x'] ?? null)) $out(['error' => 'bad'], 400);
    if ($token === '' || empty((new Store($config['storage']))->load('site')['open'])) $out(['error' => 'off'], 400);
    $page = is_string($in['p'] ?? null) && preg_match('~^/[a-z0-9/_-]{0,120}$~', $in['p']) ? $in['p'] : '/';
    $sup->hook($config['site_url'], $bot['secret']);
    $r = $sup->say($in['t'], $in['x'], $page, (string) ($in['l'] ?? ''), !empty($in['m']), (string) ($_SERVER['REMOTE_ADDR'] ?? ''), is_string($in['n'] ?? null) ? $in['n'] : '');
    $r === 'ok' ? $out(['ok' => true]) : $out(['error' => $r], $r === 'slow' ? 429 : 400);
}

if (!Support::validToken($_GET['t'] ?? null)) $out(['error' => 'bad'], 400);
$out($sup->answers($_GET['t'], (int) ($_GET['after'] ?? 0)));
