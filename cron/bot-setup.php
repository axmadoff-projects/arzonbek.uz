<?php
// php8.3 cron/bot-setup.php: connects @arzonbek_bot to the site. Run once on the server after putting the token
// from @BotFather into storage/bot.php:  <?php return ['token' => '123:ABC'];
// The script adds a webhook secret to that file, registers the webhook and the command list.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
$config = require ROOT . '/app/config.php';
$file = $config['storage'] . '/bot.php';
$c = is_file($file) ? require $file : null;
if (!is_array($c) || empty($c['token'])) {
    fwrite(STDERR, "Put the bot token into storage/bot.php first: <?php return ['token' => '...'];\n");
    exit(1);
}
if (empty($c['secret'])) {
    $c['secret'] = bin2hex(random_bytes(24));
    file_put_contents($file, '<?php return ' . var_export($c, true) . ";\n", LOCK_EX);
    chmod($file, 0600);
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        chown($file, fileowner($config['storage']));
        chgrp($file, filegroup($config['storage']));
    }
}
$tg = new App\Telegram((string) $c['token']);
$show = static fn (string $what, array $r) => print($what . ': ' . (($r['ok'] ?? false) ? 'ok' : 'FAILED ' . ($r['description'] ?? '')) . "\n");
$show('webhook', $tg->call('setWebhook', [
    'url' => $config['base_url'] . '/bot/webhook/', 'secret_token' => $c['secret'],
    'allowed_updates' => ['message', 'callback_query'], 'drop_pending_updates' => true,
]));
$show('commands uz', $tg->call('setMyCommands', ['commands' => [
    ['command' => 'start', 'description' => 'Boshlash'], ['command' => 'list', 'description' => 'Kuzatayotgan modellarim'], ['command' => 'lang', 'description' => 'Til / Язык'],
]]));
$show('commands ru', $tg->call('setMyCommands', ['language_code' => 'ru', 'commands' => [
    ['command' => 'start', 'description' => 'Начать'], ['command' => 'list', 'description' => 'Мои отслеживаемые модели'], ['command' => 'lang', 'description' => 'Язык / Til'],
]]));
$show('description', $tg->call('setMyDescription', ['description' => "Arzonbek: smartfon narxlarini do‘konlarda solishtiradi va narx tushsa xabar beradi.\nArzonbek сравнивает цены на смартфоны и сообщает, когда цена падает. arzonbek.uz"]));
$info = $tg->call('getWebhookInfo');
echo 'webhook url: ' . ($info['result']['url'] ?? '?') . ', pending: ' . ($info['result']['pending_update_count'] ?? '?') . "\n";
