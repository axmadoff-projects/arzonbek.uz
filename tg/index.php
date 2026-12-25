<?php
/** Shell of the Telegram Mini App; everything inside is drawn by assets/tg.js from api/tma.php. */
declare(strict_types=1);

foreach (['Bot'] as $f) require __DIR__ . "/../app/$f.php";
$ui = Bot::ui((require __DIR__ . '/../app/config.php')['storage']);
$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

header("Content-Security-Policy: frame-ancestors 'self' https://web.telegram.org https://*.telegram.org; base-uri 'self'; object-src 'none'");
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-cache');
$v = fn(string $f): string => '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../assets/' . $f);
?><!DOCTYPE html>
<html lang="uz" translate="no">
<head>
<meta charset="utf-8">
<meta name="google" content="notranslate">
<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
<meta name="robots" content="noindex">
<title>Arzonbek</title>
<link rel="stylesheet" href="<?= $v('tg.css') ?>">
<script src="https://telegram.org/js/telegram-web-app.js"></script>
</head>
<body data-tab="<?= $e($ui['tab']) ?>" data-title-uz="<?= $e($ui['title_uz']) ?>" data-title-ru="<?= $e($ui['title_ru']) ?>"<?= $ui['color'] !== 'indigo' ? ' style="--hero:' . Bot::COLORS[$ui['color']][1] . '"' : '' ?>>
<main id="view" aria-live="polite"></main>
<nav id="tabs"></nav>
<script src="<?= $v('tg.js') ?>" defer></script>
</body>
</html>
