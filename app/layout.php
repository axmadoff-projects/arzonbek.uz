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
    $nav = [['telefonlar/', W::t('Telefonlar', 'Телефоны'), 'category:phones'], ['televizorlar/', W::t('Televizorlar', 'Телевизоры'), 'category:tv'], ['solishtirish/', W::t('Solishtirish', 'Сравнение'), 'compare'], ['dokonlar/', W::t('Do‘konlar', 'Магазины'), 'stores'], ['dokonlarga/', W::t('Do‘konlarga', 'Магазинам'), 'partners'], ['haqida/', W::t('Biz haqimizda', 'Об Arzonbek'), 'about']];
    $nModels = count(W::$cat['products']); $nStores = W::storeCount();
    if (in_array($page, ['home', 'stores', 'about', 'partners', 'privacy'], true)) { // site-wide pages count every section
        $nModels = array_sum(array_column(W::sections(), 'count'));
        $ids = [];
        foreach (W::$cats as $c) foreach ($c['products'] as $p) foreach ($p['offers'] as $sid => $_) $ids[$sid] = true;
        $nStores = count($ids);
    }
    $brands = array_count_values(array_column(W::$cat['products'], 'brand'));
    arsort($brands);
    $topBrands = array_slice(array_keys($brands), 0, 6);
    $cur = in_array($page, ['category', 'product'], true) ? 'category:' . W::$kind : $page;
    $navHtml = '';
    foreach ($nav as [$u, $l, $pg]) $navHtml .= '<a href="' . W::url($u) . '"' . ($cur === $pg ? ' aria-current="page"' : '') . '>' . e($l) . '</a>';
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
<script>try{if(localStorage.getItem('theme')==='dark')document.documentElement.dataset.theme='dark'}catch(e){}</script>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="pg-<?= e($page) ?>">
<a class="skip" href="#main"><?= e(W::t('Asosiy qismga o‘tish', 'К содержимому')) ?></a>
<aside class="side" aria-label="Katalog"><b class="side__t">Katalog</b><?php foreach (W::groups() as $g => [$gname, $kinds]): ?><div class="side__g"><span class="side__h"><?= e($gname) ?></span><?php foreach ($kinds as $kind): $sc = W::sections()[$kind]; $on = in_array($page, ['category', 'product'], true) && W::$kind === $kind; ?><a class="side__s" href="<?= $sc['url'] ?>"<?= $on ? ' aria-current="true"' : '' ?>><img src="<?= $sc['ph'] ?>" alt="" width="28" height="24" loading="lazy"><span><?= e($sc['name']) ?></span><small><?= $sc['count'] ?></small></a><?php if ($on): ?><span class="side__b"><?php foreach (array_slice(array_keys($sc['brands']), 0, 8) as $b): ?><a href="<?= e(W::brandUrl($kind, (string) $b)) ?>"><?= e((string) $b) ?></a><?php endforeach ?></span><?php endif; endforeach ?></div><?php endforeach ?></aside>
<div class="hdr">
<header class="nav">
  <a class="logo" href="<?= W::url() ?>" aria-label="Arzonbek"><img src="<?= W::asset('img/mark.svg') ?>" width="44" height="44" alt=""><span>arzon<b>bek</b></span></a>
  <button type="button" class="katbtn" data-kat aria-controls="katalog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/></svg><span>Katalog</span></button>
  <?= v_search('q') ?>
  <div class="nav__act">
    <a class="iconbtn" href="<?= W::url('solishtirish/') ?>" data-cmp-open aria-label="<?= e(W::t('Solishtirish', 'Сравнение')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M8 20h8M5 7h14M12 4l-1 3M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg><b class="cnt" data-count="cmp" hidden>0</b></a>
    <button type="button" class="iconbtn theme" data-theme-toggle aria-pressed="false" aria-label="<?= e(W::t('Tungi rejim', 'Тёмная тема')) ?>" title="<?= e(W::t('Tungi rejim', 'Тёмная тема')) ?>"><svg class="theme__moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><svg class="theme__sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
    <div class="lang"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zb</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Рус</a></div>
    <button type="button" class="burger" aria-controls="menu" aria-expanded="false" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>"><i></i><i></i><i></i></button>
  </div>
</header>
<nav class="subnav" id="menu" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>">
  <div class="subnav__in"><?= $navHtml ?><span class="subnav__sep" aria-hidden="true"></span><?php foreach (array_slice($topBrands, 0, 5) as $b): ?><a class="subnav__b" href="<?= e(W::brandUrl(W::$kind, (string) $b)) ?>"><?= e($b) ?></a><?php endforeach ?>
  <div class="lang lang--m"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zbekcha</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Русский</a></div>
  <span class="live" title="<?= e(W::t('Narxlar har 3 soatda yangilanadi', 'Цены обновляются каждые 3 часа')) ?>"><i aria-hidden="true"></i><?= e(W::t($nModels . ' model · ' . $nStores . ' do‘kon', $nModels . ' ' . W::plural($nModels, 'модель', 'модели', 'моделей') . ' · ' . $nStores . ' ' . W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></span></div>
</nav>
<div class="kat" id="katalog" hidden role="dialog" aria-label="Katalog">
  <div class="kat__in">
    <div class="kat__top"><b>Katalog</b><button type="button" class="kat__x" data-kat-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>">×</button></div>
    <div class="kat__gs" role="tablist" aria-orientation="vertical"><?php $gi = 0; foreach (W::groups() as $g => [$gname, $kinds]): ?><button type="button" class="kat__g" role="tab" data-g="<?= e($g) ?>" aria-selected="<?= $gi++ ? 'false' : 'true' ?>"><?= e($gname) ?><small><?= array_sum(array_map(fn($k) => W::sections()[$k]['count'], $kinds)) ?></small></button><?php endforeach ?></div>
    <div class="kat__panes"><?php $gi = 0; foreach (W::groups() as $g => [$gname, $kinds]): ?><div class="kat__pane" data-g="<?= e($g) ?>"<?= $gi++ ? ' hidden' : '' ?>><h2><?= e($gname) ?></h2><div class="secs secs--menu"><?php foreach ($kinds as $kind): $sc = W::sections()[$kind]; ?><div class="sec"><a class="sec__a" href="<?= $sc['url'] ?>"><span class="sec__img"><img src="<?= $sc['ph'] ?>" alt="" width="96" height="80" loading="lazy"></span><span class="sec__t"><b><?= e($sc['name']) ?></b><small><?= e(W::t($sc['count'] . ' ta model · ' . $sc['stores'] . ' ta do‘kon', $sc['count'] . ' ' . W::plural($sc['count'], 'модель', 'модели', 'моделей') . ' · ' . $sc['stores'] . ' ' . W::plural($sc['stores'], 'магазин', 'магазина', 'магазинов'))) ?></small><?php if ($sc['from']): ?><em><?= e(W::from($sc['from'])) ?></em><?php endif ?></span></a><span class="sec__b"><?php foreach (array_slice(array_keys($sc['brands']), 0, 8) as $b): ?><a href="<?= e(W::brandUrl($kind, (string) $b)) ?>"><?= e((string) $b) ?></a><?php endforeach ?></span></div><?php endforeach ?></div></div><?php endforeach ?></div>
  </div>
</div>
</div>
<main id="main"><?= $body ?></main>
<footer class="foot">
  <div class="foot__cta reveal">
    <div class="foot__mascot" aria-hidden="true"><img src="<?= W::asset('img/arzonbek.svg') ?>" width="120" height="155" alt="" loading="lazy"></div>
    <div class="foot__ctatext"><h2><?= e(W::t('Arzonroq topilsa, Arzonbek ko‘rsatadi.', 'Найдётся дешевле — Arzonbek покажет.')) ?></h2><p><?= e(W::t('Har 3 soatda do‘konlarni qayta tekshiraman. Modelni tanlang, qolganini menga qo‘ying.', 'Каждые 3 часа заново проверяю магазины. Выберите модель, остальное за мной.')) ?></p></div>
    <div class="foot__stats">
      <div><b data-count="<?= $nModels ?>"><?= $nModels ?></b><small><?= e(W::t('model', W::plural($nModels, 'модель', 'модели', 'моделей'))) ?></small></div>
      <div><b data-count="<?= $nStores ?>"><?= $nStores ?></b><small><?= e(W::t('do‘kon', W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></small></div>
      <div><b>8</b><small><?= e(W::t('tekshiruv kuniga', 'проверок в день')) ?></small></div>
    </div>
    <a class="pill pill--blue foot__go" href="<?= W::url() ?>#bolimlar"><?= e(W::t('Bo‘limlarni ko‘rish', 'Смотреть разделы')) ?> →</a>
  </div>
  <div class="foot__grid">
    <div class="foot__brand"><a class="logo" href="<?= W::url() ?>"><img src="<?= W::asset('img/mark.svg') ?>" width="40" height="40" alt=""><span>arzon<b>bek</b></span></a>
    <p><?= e(W::t('Arzonbek O‘zbekiston internet-do‘konlaridagi texnika narxlarini solishtiradi. Saytda hech narsa sotilmaydi: xarid do‘kon saytida bo‘ladi.', 'Arzonbek сравнивает цены на технику в интернет-магазинах Узбекистана. На сайте ничего не продаётся: покупка оформляется на сайте магазина.')) ?></p>
    <a class="foot__mail" href="mailto:hello@arzonbek.uz">hello@arzonbek.uz</a></div>
    <div class="foot__col"><h2><?= e(W::t('Bo‘limlar', 'Разделы')) ?></h2><?php foreach (W::groups() as $g => [$gname, $kinds]): foreach ($kinds as $kind): $sc = W::sections()[$kind]; ?><a href="<?= $sc['url'] ?>"><?= e($sc['name']) ?> <small class="muted"><?= $sc['count'] ?></small></a><?php endforeach; endforeach ?><?php foreach (array_slice($topBrands, 0, 4) as $b): ?><a href="<?= e(W::brandUrl(W::$kind, (string) $b)) ?>"><?= e(W::kindName(W::$kind) . ': ' . $b) ?></a><?php endforeach ?></div>
    <div class="foot__col"><h2><?= e(W::t('Sayt', 'Сайт')) ?></h2><a href="<?= W::url() ?>#bolimlar"><?= e(W::t('Barcha bo‘limlar', 'Все разделы')) ?></a><a href="<?= W::url('solishtirish/') ?>"><?= e(W::t('Solishtirish', 'Сравнение')) ?></a><a href="<?= W::url('dokonlar/') ?>"><?= e(W::t('Do‘konlar', 'Магазины')) ?></a><a href="<?= W::url('dokonlarga/') ?>"><?= e(W::t('Do‘konlarga', 'Магазинам')) ?></a><a href="<?= W::url('haqida/') ?>"><?= e(W::t('Biz haqimizda', 'Об Arzonbek')) ?></a><a href="<?= W::url('maxfiylik/') ?>"><?= e(W::t('Maxfiylik', 'Конфиденциальность')) ?></a></div>
    <div class="foot__col foot__col--stores"><h2><?= e(W::t('Do‘konlar', 'Магазины')) ?></h2><div class="foot__storegrid"><?php foreach (W::$config['stores'] as $sid => $st): $ok = W::$status[$sid]['ok'] ?? null; ?><a href="<?= W::url('dokonlar/') ?>#<?= e($sid) ?>" class="foot__store"><?= W::av($sid) ?><span><?= e($st['name']) ?><small class="<?= $ok ? 'is-ok' : '' ?>"><?= e($ok ? W::ago((int) $ok) : W::t('ulanmoqda', 'подключается')) ?></small></span></a><?php endforeach ?></div></div>
  </div>
  <div class="foot__bot"><span>© <?= date('Y') ?> arzonbek.uz</span><span><?= e(W::t('Narxlar har 3 soatda yangilanadi. Do‘kon saytidagi narx asosiy hisoblanadi.', 'Цены обновляются каждые 3 часа. Основной считается цена на сайте магазина.')) ?></span><span class="foot__made"><?= e(W::t('Toshkentda yaratildi', 'Сделано в Ташкенте')) ?></span></div>
</footer>
<?php if (W::$ai): ?>
<button type="button" class="askfab" data-ask-open aria-controls="ask" aria-expanded="false"><img src="<?= W::asset('img/mark.svg') ?>" width="34" height="34" alt=""><span><?= e(W::t('Arzonbekdan so‘rang', 'Спросить Arzonbek')) ?></span></button>
<section class="ask" id="ask" role="dialog" aria-modal="false" aria-labelledby="ask-t" hidden
  data-api="<?= W::url('api/ask') ?>"
  data-err-fail="<?= e(W::t('Hozir javob bera olmadim. Birozdan keyin yana urinib ko‘ring.', 'Сейчас не получилось ответить. Попробуйте чуть позже.')) ?>"
  data-err-busy="<?= e(W::t('Hozir savollar juda ko‘p. Bir daqiqadan keyin yozing.', 'Сейчас много вопросов. Напишите через минуту.')) ?>"
  data-err-limit="<?= e(W::t('Bugungi savollar limiti tugadi. Ertaga yana yozing, qidiruv esa doim ishlaydi.', 'Лимит вопросов на сегодня закончился. Пишите завтра, а поиск работает всегда.')) ?>"
  data-err-budget="<?= e(W::t('Arzonbek bugun dam olyapti. Ertaga qaytadi, qidiruv esa doim ishlaydi.', 'Arzonbek сегодня отдыхает. Вернётся завтра, а поиск работает всегда.')) ?>"
  data-err-off="<?= e(W::t('Yordamchi hozir o‘chirilgan.', 'Помощник сейчас выключен.')) ?>"
  data-err-refusal="<?= e(W::t('Bu savolga javob bera olmayman. Texnika va narxlar haqida so‘rang.', 'На этот вопрос не отвечу. Спросите про технику и цены.')) ?>"
  data-stores="<?= e(W::t('{n} ta do‘kon', 'магазинов: {n}')) ?>" data-buy="<?= e(W::t('Do‘konga', 'В магазин')) ?>" data-in="<?= e(W::t('da', ' — в ')) ?>" data-sum="<?= e(W::t('so‘m', 'сум')) ?>">
  <header class="ask__h"><img src="<?= W::asset('img/mark.svg') ?>" width="40" height="40" alt=""><div><b id="ask-t">Arzonbek</b><small><?= e(W::t('Narxlarni do‘konlardan solishtirib beraman', 'Сравниваю цены по магазинам')) ?></small></div><button type="button" class="ask__x" data-ask-new title="<?= e(W::t('Yangi suhbat', 'Новый разговор')) ?>" aria-label="<?= e(W::t('Yangi suhbat', 'Новый разговор')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.3-5.7M4 4v4h4"/></svg></button><button type="button" class="ask__x" data-ask-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></header>
  <div class="ask__log" data-ask-log aria-live="polite">
    <div class="ask__m ask__m--a"><?= e(W::t('Salom! Men Arzonbek. Qanday texnika qidiryapsiz: telefon, televizor, konditsioner yoki boshqasi? Byudjet va nima muhimligini yozing: eng arzon do‘konni topib beraman.', 'Привет! Я Arzonbek. Какую технику ищете: телефон, телевизор, кондиционер или что-то ещё? Напишите бюджет и что важно: найду, где дешевле всего.')) ?></div>
    <div class="ask__chips" data-ask-chips>
      <button type="button" data-ask-q="<?= e(W::t('3 mln gacha eng yaxshi telefon qaysi?', 'Какой лучший телефон до 3 млн?')) ?>"><?= e(W::t('3 mln gacha telefon', 'Телефон до 3 млн')) ?></button>
      <button type="button" data-ask-q="<?= e(W::t('iPhone 16 qayerda arzon?', 'Где дешевле iPhone 16?')) ?>"><?= e(W::t('iPhone 16 qayerda arzon?', 'Где дешевле iPhone 16?')) ?></button>
      <button type="button" data-ask-q="<?= e(W::t('55 dyuymli televizor, 6 mln gacha', 'Телевизор 55 дюймов до 6 млн')) ?>"><?= e(W::t('55″ televizor 6 mln gacha', 'Телевизор 55″ до 6 млн')) ?></button>
    </div>
  </div>
  <form class="ask__f" data-ask-form><label class="sr" for="ask-q"><?= e(W::t('Savolingiz', 'Ваш вопрос')) ?></label><textarea id="ask-q" name="q" rows="1" maxlength="400" placeholder="<?= e(W::t('Savolingizni yozing…', 'Напишите вопрос…')) ?>" required></textarea><button type="submit" aria-label="<?= e(W::t('Yuborish', 'Отправить')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg></button></form>
  <p class="ask__note"><?= e(W::t('Arzonbek sun’iy intellekt, xato qilishi mumkin. Narxni do‘konda tekshiring.', 'Arzonbek — ИИ и может ошибаться. Цену проверяйте в магазине.')) ?></p>
</section>
<?php endif; ?>
<div class="fly" data-fly>
  <div class="fly__panel" id="flypanel" role="dialog" aria-modal="false" hidden data-remove="<?= e(W::t('Olib tashlash', 'Убрать')) ?>">
    <div class="fly__h"><b data-fly-title></b><button type="button" class="fly__clear" data-fly-clear><?= e(W::t('Tozalash', 'Очистить')) ?></button><button type="button" class="fly__close" data-fly-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>">×</button></div>
    <ul class="fly__list" data-fly-list></ul>
    <p class="fly__empty muted" data-fly-empty></p>
    <a class="pill pill--blue pill--wide" data-fly-go href="<?= W::url('solishtirish/') ?>"></a>
  </div>
  <div class="fly__bar">
    <button type="button" class="fly__b" data-fly-open="cmp" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Solishtirish', 'Сравнение')) ?>" data-empty="<?= e(W::t('Kartochkadagi «Solishtirish» tugmasini bosing. Bir bo‘limdan 2–4 ta model tanlang.', 'Нажмите «Сравнить» на карточке. Выберите 2–4 модели из одного раздела.')) ?>" data-one="<?= e(W::t('Yana bitta model qo‘shing: kamida 2 ta kerak.', 'Добавьте ещё один: нужно минимум 2.')) ?>" data-go="<?= e(W::t('Solishtirish', 'Сравнить')) ?> →"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M8 20h8M5 7h14M12 4l-1 3M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><b class="fly__n" data-count="cmp" hidden>0</b><span class="fly__tip"><?= e(W::t('Solishtirish', 'Сравнение')) ?></span></button>
    <button type="button" class="fly__b" data-fly-open="fav" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Saqlanganlar', 'Избранное')) ?>" data-empty="<?= e(W::t('Yoqqan modelni ♡ tugmasi bilan saqlang, u shu yerda turadi.', 'Сохраняйте модели кнопкой ♡, они будут здесь.')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><b class="fly__n" data-count="fav" hidden>0</b><span class="fly__tip"><?= e(W::t('Saqlanganlar', 'Избранное')) ?></span></button>
    <button type="button" class="fly__b" data-fly-open="seen" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Yaqinda ko‘rilgan', 'Недавно смотрели')) ?>" data-empty="<?= e(W::t('Hali hech narsa ko‘rmadingiz.', 'Вы ещё ничего не смотрели.')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 7v5l3 2 M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="fly__tip"><?= e(W::t('Yaqinda ko‘rilgan', 'Недавно смотрели')) ?></span></button>
    <a class="fly__b fly__up" href="#main" aria-label="<?= e(W::t('Yuqoriga', 'Наверх')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><span class="fly__tip"><?= e(W::t('Yuqoriga', 'Наверх')) ?></span></a>
  </div>
</div>
<nav class="tabbar" aria-label="<?= e(W::t('Pastki menyu', 'Нижнее меню')) ?>">
  <a href="<?= W::url() ?>"<?= $page === 'home' ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z"/></svg><span><?= e(W::t('Bosh sahifa', 'Главная')) ?></span></a>
  <button type="button" data-kat aria-controls="katalog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/></svg><span>Katalog</span></button>
  <button type="button" data-tab-search><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="M16.5 16.5L21 21"/></svg><span><?= e(W::t('Qidiruv', 'Поиск')) ?></span></button>
  <button type="button" data-fly-open="fav" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Saqlanganlar', 'Избранное')) ?>" data-empty="<?= e(W::t('Yoqqan modelni ♡ tugmasi bilan saqlang, u shu yerda turadi.', 'Сохраняйте модели кнопкой ♡, они будут здесь.')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z"/></svg><b class="tabbar__n" data-count="fav" hidden>0</b><span><?= e(W::t('Saqlangan', 'Избранное')) ?></span></button>
  <button type="button" data-fly-open="cmp" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Solishtirish', 'Сравнение')) ?>" data-empty="<?= e(W::t('Kartochkadagi «Solishtirish» tugmasini bosing. Bir bo‘limdan 2–4 ta model tanlang.', 'Нажмите «Сравнить» на карточке. Выберите 2–4 модели из одного раздела.')) ?>" data-one="<?= e(W::t('Yana bitta model qo‘shing: kamida 2 ta kerak.', 'Добавьте ещё одну: нужно минимум 2.')) ?>" data-go="<?= e(W::t('Solishtirish', 'Сравнить')) ?> →"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M8 20h8M5 7h14M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z"/></svg><b class="tabbar__n" data-count="cmp" hidden>0</b><span><?= e(W::t('Solishtirish', 'Сравнение')) ?></span></button>
</nav>
<div class="toast" role="status" aria-live="polite" hidden data-added="<?= e(W::t('Solishtirishga qo‘shildi', 'Добавлено в сравнение')) ?>" data-removed="<?= e(W::t('Solishtirishdan olindi', 'Убрано из сравнения')) ?>" data-full="<?= e(W::t('Ko‘pi bilan 4 ta modelni solishtirish mumkin', 'Сравнить можно не больше 4 моделей')) ?>" data-fav-added="<?= e(W::t('Saqlanganlarga qo‘shildi', 'Добавлено в избранное')) ?>" data-fav-removed="<?= e(W::t('Saqlanganlardan olindi', 'Убрано из избранного')) ?>"></div>
<?php if (W::$preview): ?><a class="adminbar" href="/admin/"><?= e(W::t('Sayt yopiq · faqat siz ko‘ryapsiz', 'Сайт закрыт · видите только вы')) ?></a><?php endif ?>
<script src="<?= W::asset('site.js') ?>" defer></script>
</body>
</html>
<?php
    return (string) ob_get_clean();
}
