<?php
/** Hourly, after the price update: looks over the site, keeps the result for the admin, tells the operators' group about new problems. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Shop', 'Catalog', 'Specs', 'Web', 'Bot', 'Support', 'Health'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';
$dir = $config['storage'];
$store = new Store($dir);
W::boot($config, 'uz');
$before = $store->load('check') ?? [];
$res = Health::data(W::$cats, $config['stores'], $before['counts'] ?? [], time());

$site = rtrim($config['site_url'] ?? 'https://arzonbek.uz', '/');
$paths = ['/', '/ru/', '/dokonlar/', '/sitemap.xml', '/api/search?q=iphone'];
foreach (W::sections() as $kind => $s) {
    $paths[] = $s['url'];
    W::useKind($kind);
    // One product page per section, a different one each hour.
    if ($keys = array_keys(W::$cat['products'])) $paths[] = W::item((string) $keys[intdiv(time(), 3600) % count($keys)]);
}
// A closed site shows the placeholder to everyone, so there is nothing to look at.
if (!empty($store->load('site')['open'])) $res['problems'] = array_merge($res['problems'], Health::pages($paths, function (string $path) use ($site): array {
    $ch = curl_init($site . $path);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20, CURLOPT_USERAGENT => 'ArzonbekCheck (+https://arzonbek.uz)']);
    $body = (string) curl_exec($ch);
    return [(int) curl_getinfo($ch, CURLINFO_HTTP_CODE), $body];
}));

$id = fn(array $p) => $p['type'] . ':' . $p['key'];
$new = array_filter($res['problems'], fn($p) => !in_array($id($p), array_map($id, $before['problems'] ?? []), true));
$store->save(['at' => time(), 'pages' => count($paths)] + $res, 'check');
echo date('c') . ' check: ' . count($res['problems']) . ' problems, ' . count($new) . " new\n";

$bot = Bot::settings($dir);
$chat = Support::settings($dir)['chat_id'];
if ($new && $bot['token'] !== '' && $chat) {
    // Full addresses: Telegram turns a bare "/section..." into a bot command.
    $text = "⚠️ Проверка сайта: новые проблемы\n\n" . implode("\n", array_map(fn($p) => '• ' . str_replace('Страница /', "Страница $site/", $p['text']), array_slice(array_values($new), 0, 15)))
        . (count($new) > 15 ? "\n… ещё " . (count($new) - 15) : '') . "\n\nВсе: $site/admin/";
    Bot::api($bot['token'], 'sendMessage', ['chat_id' => $chat, 'text' => $text, 'link_preview_options' => ['is_disabled' => true]]);
}
