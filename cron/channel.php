<?php
/** Every 5 minutes: sends the channel posts that are due (admin page "Бот" → "Канал"). */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Shop', 'Catalog', 'Specs', 'Web', 'Bot', 'Channel'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';
$set = Channel::settings($config['storage']);
$bot = Bot::settings($config['storage']);
if (!$set['enabled'] || $bot['token'] === '') exit;
if (!($lock = Channel::lock($config['storage']))) exit;
$store = new Store($config['storage']);
W::boot($config, $set['lang']);
$state = $store->load('tgchannel_state') ?? [];
$done = Channel::run($set, $state, $bot['enabled'] && $bot['username'] !== '' ? 'https://t.me/' . $bot['username'] : '', fn(string $m, array $p) => Bot::api($bot['token'], $m, $p), new DateTimeImmutable('now'));
$store->save($state, 'tgchannel_state');
if ($done) echo date('c') . ' channel: ' . implode('; ', $done) . "\n";
