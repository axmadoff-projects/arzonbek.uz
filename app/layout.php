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
    foreach (W::$cat['products'] as $k => $p) $search[] = ['k' => $k, 'n' => $p['name'] . ' ' . W::mem($p['rom']), 'b' => $p['brand'], 'u' => W::url("telefon/$k/"), 'p' => W::price(W::low($p)), 'i' => W::src($p), 's' => count($p['offers'])];
    usort($search, fn($a, $b) => strnatcasecmp($a['n'], $b['n']));
    $nav = [['telefonlar/', W::t('Telefonlar', 'Телефоны'), 'category'], ['solishtirish/', W::t('Solishtirish', 'Сравнение'), 'compare'], ['dokonlar/', W::t('Do‘konlar', 'Магазины'), 'stores'], ['dokonlarga/', W::t('Do‘konlarga', 'Магазинам'), 'partners'], ['haqida/', W::t('Biz haqimizda', 'Об Arzonbek'), 'about']];
    $nModels = count(W::$cat['products']); $nStores = W::storeCount();
    $brands = array_count_values(array_column(W::$cat['products'], 'brand'));
    arsort($brands);
    $topBrands = array_slice(array_keys($brands), 0, 6);
    $navHtml = '';
    foreach ($nav as [$u, $l, $pg]) $navHtml .= '<a href="' . W::url($u) . '"' . ($page === $pg ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
    ob_start(); ?><!DOCTYPE html>
<html lang="<?= W::$lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<script>document.documentElement.classList.add('js')</script>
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
<div class="hdr">
<header class="nav">
  <a class="logo" href="<?= W::url() ?>" aria-label="Arzonbek"><img src="<?= W::asset('img/mark.svg') ?>" width="44" height="44" alt=""><span>arzon<b>bek</b></span></a>
  <form class="search" role="search" autocomplete="off" action="<?= W::url('telefonlar/') ?>">
    <label class="sr" for="q"><?= e(W::t('Telefon qidirish', 'Поиск телефона')) ?></label>
    <svg class="search__ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
    <input id="q" type="search" placeholder="<?= e(W::t('Qidiruv: iPhone 17, Galaxy A57…', 'Поиск: iPhone 17, Galaxy A57…')) ?>" aria-autocomplete="list" aria-controls="suggest">
    <kbd class="search__kbd" aria-hidden="true">/</kbd>
    <button class="search__go" aria-label="<?= e(W::t('Qidirish', 'Найти')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <div class="suggest" id="suggest" role="listbox" hidden data-empty="<?= e(W::t('Hech narsa topilmadi. Boshqacha yozib ko‘ring.', 'Ничего не нашлось. Попробуйте иначе.')) ?>" data-stores="<?= e(W::t('{n} ta do‘kon', 'магазинов: {n}')) ?>" data-all="<?= e(W::t('Barcha natijalar', 'Все результаты')) ?>"></div>
  </form>
  <div class="nav__act">
    <a class="iconbtn" href="<?= W::url('solishtirish/') ?>" data-cmp-open aria-label="<?= e(W::t('Solishtirish', 'Сравнение')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16M17 4v16M3 9h8M13 15h8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><b class="cnt" data-cmp-count hidden>0</b></a>
    <div class="lang"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zb</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Рус</a></div>
    <button type="button" class="burger" aria-controls="menu" aria-expanded="false" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>"><i></i><i></i><i></i></button>
  </div>
</header>
<nav class="subnav" id="menu" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>">
  <div class="subnav__in"><?= $navHtml ?><span class="subnav__sep" aria-hidden="true"></span><?php foreach (array_slice($topBrands, 0, 5) as $b): ?><a class="subnav__b" href="<?= W::url('telefonlar/') ?>#brand=<?= rawurlencode($b) ?>"><?= e($b) ?></a><?php endforeach ?>
  <div class="lang lang--m"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zbekcha</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Русский</a></div>
  <span class="live" title="<?= e(W::t('Narxlar har 3 soatda yangilanadi', 'Цены обновляются каждые 3 часа')) ?>"><i aria-hidden="true"></i><?= e(W::t($nModels . ' model · ' . $nStores . ' do‘kon', $nModels . ' ' . W::plural($nModels, 'модель', 'модели', 'моделей') . ' · ' . $nStores . ' ' . W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></span></div>
</nav>
</div>
<main id="main"><?= $body ?></main>
<footer class="foot">
  <div class="foot__cta reveal">
    <div class="foot__mascot" aria-hidden="true"><img src="<?= W::asset('img/arzonbek.svg') ?>" width="120" height="155" alt="" loading="lazy"></div>
    <div class="foot__ctatext"><h2><?= e(W::t('Arzonroq topilsa, Arzonbek ko‘rsatadi.', 'Найдётся дешевле — Arzonbek покажет.')) ?></h2><p><?= e(W::t('Har 3 soatda do‘konlarni qayta tekshiraman. Telefonni tanlang, qolganini menga qo‘ying.', 'Каждые 3 часа заново проверяю магазины. Выберите телефон, остальное за мной.')) ?></p></div>
    <div class="foot__stats">
      <div><b data-count="<?= $nModels ?>"><?= $nModels ?></b><small><?= e(W::t('model', W::plural($nModels, 'модель', 'модели', 'моделей'))) ?></small></div>
      <div><b data-count="<?= $nStores ?>"><?= $nStores ?></b><small><?= e(W::t('do‘kon', W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></small></div>
      <div><b>8</b><small><?= e(W::t('tekshiruv kuniga', 'проверок в день')) ?></small></div>
    </div>
    <a class="pill pill--blue foot__go" href="<?= W::url('telefonlar/') ?>"><?= e(W::t('Telefonlarni ko‘rish', 'Смотреть телефоны')) ?> →</a>
  </div>
  <div class="foot__grid">
    <div class="foot__brand"><a class="logo" href="<?= W::url() ?>"><img src="<?= W::asset('img/mark.svg') ?>" width="40" height="40" alt=""><span>arzon<b>bek</b></span></a>
    <p><?= e(W::t('Arzonbek O‘zbekiston internet-do‘konlaridagi telefon narxlarini solishtiradi. Saytda hech narsa sotilmaydi: xarid do‘kon saytida bo‘ladi.', 'Arzonbek сравнивает цены на телефоны в интернет-магазинах Узбекистана. На сайте ничего не продаётся: покупка оформляется на сайте магазина.')) ?></p>
    <a class="foot__mail" href="mailto:hello@arzonbek.uz">hello@arzonbek.uz</a></div>
    <div class="foot__col"><h2><?= e(W::t('Telefonlar', 'Телефоны')) ?></h2><?php foreach ($topBrands as $b): ?><a href="<?= W::url('telefonlar/') ?>#brand=<?= rawurlencode($b) ?>"><?= e($b) ?></a><?php endforeach ?></div>
    <div class="foot__col"><h2><?= e(W::t('Sayt', 'Сайт')) ?></h2><a href="<?= W::url('telefonlar/') ?>"><?= e(W::t('Barcha telefonlar', 'Все телефоны')) ?></a><a href="<?= W::url('solishtirish/') ?>"><?= e(W::t('Solishtirish', 'Сравнение')) ?></a><a href="<?= W::url('dokonlar/') ?>"><?= e(W::t('Do‘konlar', 'Магазины')) ?></a><a href="<?= W::url('dokonlarga/') ?>"><?= e(W::t('Do‘konlarga', 'Магазинам')) ?></a><a href="<?= W::url('haqida/') ?>"><?= e(W::t('Biz haqimizda', 'Об Arzonbek')) ?></a><a href="<?= W::url('maxfiylik/') ?>"><?= e(W::t('Maxfiylik', 'Конфиденциальность')) ?></a></div>
    <div class="foot__col foot__col--stores"><h2><?= e(W::t('Do‘konlar', 'Магазины')) ?></h2><div class="foot__storegrid"><?php foreach (W::$config['stores'] as $sid => $st): $ok = W::$status[$sid]['ok'] ?? null; ?><a href="<?= W::url('dokonlar/') ?>#<?= e($sid) ?>" class="foot__store"><?= W::av($sid) ?><span><?= e($st['name']) ?><small class="<?= $ok ? 'is-ok' : '' ?>"><?= e($ok ? W::ago((int) $ok) : W::t('ulanmoqda', 'подключается')) ?></small></span></a><?php endforeach ?></div></div>
  </div>
  <div class="foot__bot"><span>© <?= date('Y') ?> arzonbek.uz</span><span><?= e(W::t('Narxlar har 3 soatda yangilanadi. Do‘kon saytidagi narx asosiy hisoblanadi.', 'Цены обновляются каждые 3 часа. Основной считается цена на сайте магазина.')) ?></span><span class="foot__made"><?= e(W::t('Toshkentda yaratildi', 'Сделано в Ташкенте')) ?></span></div>
</footer>
<div class="cmpfab" data-cmp-fab hidden>
  <button type="button" class="cmpfab__btn" data-cmp-toggle aria-expanded="false" aria-controls="cmpbox"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M7 4v16M17 4v16M3 9h8M13 15h8" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><span><?= e(W::t('Solishtirish', 'Сравнение')) ?></span><b data-cmp-count>0</b></button>
  <div class="cmpbox" id="cmpbox" hidden>
    <div class="cmpbox__h"><b><?= e(W::t('Solishtirish ro‘yxati', 'Список сравнения')) ?></b><button type="button" class="cmpbox__clear" data-cmp-clear><?= e(W::t('Tozalash', 'Очистить')) ?></button></div>
    <ul class="cmpbox__list" data-cmp-list data-remove="<?= e(W::t('Olib tashlash', 'Убрать')) ?>"></ul>
    <p class="cmpbox__hint muted" data-cmp-hint data-one="<?= e(W::t('Yana bitta telefon qo‘shing: kamida 2 ta kerak.', 'Добавьте ещё один телефон: нужно минимум 2.')) ?>" data-full="<?= e(W::t('Ko‘pi bilan 4 ta telefon.', 'Не больше 4 телефонов.')) ?>"></p>
    <a class="pill pill--blue pill--wide" data-cmp-go href="<?= W::url('solishtirish/') ?>"><?= e(W::t('Solishtirish', 'Сравнить')) ?> →</a>
  </div>
</div>
<div class="toast" role="status" aria-live="polite" hidden data-added="<?= e(W::t('Solishtirishga qo‘shildi', 'Добавлено в сравнение')) ?>" data-removed="<?= e(W::t('Solishtirishdan olindi', 'Убрано из сравнения')) ?>" data-full="<?= e(W::t('Ko‘pi bilan 4 ta telefonni solishtirish mumkin', 'Сравнить можно не больше 4 телефонов')) ?>"></div>
<script type="application/json" id="catalog"><?= json_encode($search, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
<?php if (W::$preview): ?><a class="adminbar" href="/admin/"><?= e(W::t('Sayt yopiq · faqat siz ko‘ryapsiz', 'Сайт закрыт · видите только вы')) ?></a><?php endif ?>
<a class="up" href="#main" aria-label="<?= e(W::t('Yuqoriga', 'Наверх')) ?>">↑</a>
<script src="<?= W::asset('site.js') ?>" defer></script>
</body>
</html>
<?php
    return (string) ob_get_clean();
}
