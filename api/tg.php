<?php
/** Telegram webhook. Only Telegram knows the secret header set together with the webhook (admin, page "Бот"). */
declare(strict_types=1);

date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Shop', 'Catalog', 'Search', 'Db', 'Web', 'Bot', 'Support'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';

$set = Bot::settings($config['storage']);
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $set['secret'] === '' || !hash_equals($set['secret'], (string) ($_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? ''))) {
    http_response_code(403);
    exit;
}
$up = json_decode((string) file_get_contents('php://input', false, null, 0, 100000), true);
// Always 200 from here: a failed update must not be sent again and again.
try {
    // Groups are the operators' side of the site chat; the price bot itself talks only in private.
    if (is_array($up) && in_array(($up['message'] ?? $up['message_reaction'] ?? [])['chat']['type'] ?? '', ['group', 'supergroup'], true)) {
        (new Support($config['storage'], fn(string $m, array $p) => Bot::api($set['token'], $m, $p)))->handle($up);
    } elseif ($set['enabled'] && is_array($up) && ($pdo = Db::get($config))) {
        W::boot($config, 'uz');
        (new Bot($pdo, fn(string $m, array $p) => Bot::api($set['token'], $m, $p), Bot::ui($config['storage'])))->handle($up);
    }
} catch (Throwable $e) {
    error_log('tg bot: ' . get_class($e) . ' ' . basename($e->getFile()) . ':' . $e->getLine());
}
echo 'ok';
