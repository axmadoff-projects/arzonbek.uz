<?php
/** Page shell: head (SEO), header, search, footer. */
declare(strict_types=1);

/**
 * @param string $sub path after the language prefix ('' for home), used for canonical and hreflang
 * @param array $ld extra JSON-LD nodes
 */
function v_page(string $page, string $title, string $desc, string $sub, string $body, array $ld = [], bool $index = true): string
{
    $site = rtrim(W::$config['site_url'], '/');
    $self = W::abs($sub);
    $uz = W::abs($sub, 'uz'); $ru = W::abs($sub, 'ru');
    $graph = array_merge([
        ['@type' => 'Organization', '@id' => $site . '/#org', 'name' => 'Arzonbek', 'url' => $site . '/', 'logo' => $site . '/assets/icon-512.png'],
        ['@type' => 'WebSite', '@id' => $site . '/#site', 'name' => 'Arzonbek', 'url' => $site . '/', 'inLanguage' => ['uz', 'ru'], 'publisher' => ['@id' => $site . '/#org']],
        ['@type' => 'WebPage', '@id' => $self . '#page', 'url' => $self, 'name' => $title, 'description' => $desc, 'inLanguage' => W::$lang, 'isPartOf' => ['@id' => $site . '/#site']],
    ], $ld);
    $search = [];
    foreach (W::$cat['products'] as $k => $p) $search[] = ['n' => $p['name'] . ' ' . W::mem($p['rom']), 'u' => W::url("telefon/$k/"), 'p' => W::price(W::low($p))];
    usort($search, fn($a, $b) => strnatcasecmp($a['n'], $b['n']));
    $nav = [['telefonlar/', W::t('Telefonlar', 'Телефоны'), 'category'], ['solishtirish/', W::t('Solishtirish', 'Сравнение'), 'compare'], ['dokonlar/', W::t('Do‘konlar', 'Магазины'), 'stores'], ['haqida/', W::t('Arzonbek haqida', 'Об Arzonbek'), 'about']];
    $navHtml = '';
    foreach ($nav as [$u, $l, $pg]) $navHtml .= '<a href="' . W::url($u) . '"' . ($page === $pg ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    ob_start(); ?><!DOCTYPE html>
<html lang="<?= W::$lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($desc) ?>">
<?php if ($index): ?>
<link rel="canonical" href="<?= e($self) ?>">
<link rel="alternate" hreflang="uz" href="<?= e($uz) ?>">
<link rel="alternate" hreflang="ru" href="<?= e($ru) ?>">
<link rel="alternate" hreflang="x-default" href="<?= e($uz) ?>">
<?php else: ?>
<meta name="robots" content="noindex, follow">
<?php endif ?>
<meta property="og:type" content="website">
<meta property="og:site_name" content="Arzonbek">
<meta property="og:locale" content="<?= W::$lang === 'ru' ? 'ru_RU' : 'uz_UZ' ?>">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($desc) ?>">
<meta property="og:url" content="<?= e($self) ?>">
<meta property="og:image" content="<?= $site ?>/assets/og-<?= W::$lang ?>.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#1652f0">
<?php foreach (W::$config['verify'] ?? [] as $name => $code) if ($code !== ''): ?>
<meta name="<?= e($name) ?>" content="<?= e($code) ?>">
<?php endif ?>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/icon-32.png">
<link rel="apple-touch-icon" href="/assets/icon-180.png">
<link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/assets/fonts/manrope-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= W::asset('site.css') ?>">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="pg-<?= e($page) ?>">
<a class="skip" href="#main"><?= e(W::t('Asosiy qismga o‘tish', 'К содержимому')) ?></a>
<header class="nav">
  <a class="logo" href="<?= W::url() ?>" aria-label="Arzonbek"><img src="<?= W::asset('img/mark.svg') ?>" width="44" height="44" alt=""><span>arzon<b>bek</b></span></a>
  <nav id="menu" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>"><?= $navHtml ?></nav>
  <div class="lang"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zb</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Рус</a></div>
  <button type="button" class="burger" aria-controls="menu" aria-expanded="false" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>"><i></i><i></i></button>
</header>
<form class="search" role="search" autocomplete="off" action="<?= W::url('telefonlar/') ?>">
  <label class="sr" for="q"><?= e(W::t('Telefon qidirish', 'Поиск телефона')) ?></label>
  <svg class="search__ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
  <input id="q" type="search" placeholder="<?= e(W::t('Qaysi telefon kerak? Masalan: iPhone 17', 'Какой телефон нужен? Например: iPhone 17')) ?>" aria-autocomplete="list" aria-controls="suggest">
  <button class="pill pill--blue"><?= e(W::t('Qidirish', 'Найти')) ?></button>
  <div class="suggest" id="suggest" role="listbox" hidden data-empty="<?= e(W::t('Hech narsa topilmadi', 'Ничего не нашлось')) ?>"></div>
</form>
<main id="main"><?= $body ?></main>
<footer class="foot">
  <div class="foot__brand"><a class="logo" href="<?= W::url() ?>"><img src="<?= W::asset('img/mark.svg') ?>" width="36" height="36" alt=""><span>arzon<b>bek</b></span></a>
  <p><?= e(W::t('Arzonbek narxlarni solishtiradi. Saytda hech narsa sotilmaydi: xarid do‘kon saytida bo‘ladi.', 'Arzonbek сравнивает цены. На сайте ничего не продаётся: покупка оформляется на сайте магазина.')) ?></p></div>
  <nav class="foot__nav" aria-label="<?= e(W::t('Sayt bo‘limlari', 'Разделы сайта')) ?>"><a href="<?= W::url('telefonlar/') ?>"><?= e(W::t('Telefonlar', 'Телефоны')) ?></a><a href="<?= W::url('dokonlar/') ?>"><?= e(W::t('Do‘konlar', 'Магазины')) ?></a><a href="<?= W::url('haqida/') ?>"><?= e(W::t('Biz haqimizda', 'О нас')) ?></a><a href="<?= W::url('maxfiylik/') ?>"><?= e(W::t('Maxfiylik', 'Конфиденциальность')) ?></a></nav>
  <p class="foot__c">© <?= date('Y') ?> arzonbek.uz</p>
</footer>
<script type="application/json" id="catalog"><?= json_encode($search, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<script src="<?= W::asset('site.js') ?>" defer></script>
</body>
</html>
<?php
    return (string) ob_get_clean();
}
