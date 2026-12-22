<?php
/** Sends the broadcast written by the admin page "Бот" (storage/tg_broadcast.json). Started by that page. */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
date_default_timezone_set('Asia/Tashkent');
foreach (['Store', 'Shop', 'Catalog', 'Search', 'Db', 'Web', 'Bot', 'Channel'] as $f) require_once __DIR__ . "/../app/$f.php";
$config = require __DIR__ . '/../app/config.php';
$store = new Store($config['storage']);
$set = Bot::settings($config['storage']);
// One sender at a time: a second start must not send everything twice.
$lock = fopen($config['storage'] . '/bot-send.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) exit;
$msg = $store->load('tg_broadcast');
if (!$set['enabled'] || ($msg['state'] ?? '') !== 'run' || !($pdo = Db::get($config))) exit;
W::boot($config, 'uz');
(new Bot($pdo, fn(string $m, array $p) => Bot::api($set['token'], $m, $p), Bot::ui($config['storage'])))->broadcast($msg, function (array $m) use ($store) { $store->save($m, 'tg_broadcast'); }, $set['username'] !== '' ? 'https://t.me/' . $set['username'] : '');
