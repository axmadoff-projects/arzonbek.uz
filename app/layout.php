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
        ['@type' => 'Organization', '@id' => $site . '/#org', 'name' => 'Arzonbek', 'url' => $site . '/', 'logo' => $site . '/assets/icon-p-512.png'],
        ['@type' => 'WebSite', '@id' => $site . '/#site', 'name' => 'Arzonbek', 'url' => $site . '/', 'inLanguage' => ['uz', 'ru'], 'publisher' => ['@id' => $site . '/#org']],
        ['@type' => 'WebPage', '@id' => $self . '#page', 'url' => $self, 'name' => $title, 'description' => $desc, 'inLanguage' => W::$lang, 'isPartOf' => ['@id' => $site . '/#site']],
    ], $ld);
    $nModels = W::total(); $nStores = W::liveStores(); // the same numbers on every page
    ob_start(); ?><!DOCTYPE html>
<html lang="<?= W::$lang ?>"<?= W::$lang === 'uz' ? ' translate="no"' : '' ?>>
<head>
<meta charset="utf-8">
<?= W::$lang === 'uz' ? '<meta name="google" content="notranslate">' . "\n" : '' ?><meta name="viewport" content="width=device-width, initial-scale=1">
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
<meta property="og:image" content="<?= $site ?>/assets/og-p-<?= W::$lang ?>.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#5b4cf0">
<?php foreach (W::$config['verify'] ?? [] as $name => $code) if ($code !== ''): ?>
<meta name="<?= e($name) ?>" content="<?= e($code) ?>">
<?php endif ?>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/icon-p-32.png">
<link rel="apple-touch-icon" href="/assets/icon-p-180.png">
<link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/assets/fonts/golos-text-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= W::asset('site.css') ?>">
<script>try{if(localStorage.getItem('theme')==='dark')document.documentElement.dataset.theme='dark';if(sessionStorage.getItem('view')==='rows')document.documentElement.classList.add('v-rows')}catch(e){}</script>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $graph], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
</head>
<body class="pg-<?= e($page) ?>">
<a class="skip" href="#main"><?= e(W::t('Asosiy qismga o‘tish', 'К содержимому')) ?></a>
<div class="hdr">
<header class="nav">
  <a class="logo" href="<?= W::url() ?>" aria-label="Arzonbek"><img src="<?= W::asset('img/mark.svg') ?>" width="44" height="44" alt=""><span>arzon<b>bek</b></span></a>
  <button type="button" class="katbtn" data-kat aria-controls="katalog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/></svg><span><?= e(W::t('Katalog', 'Каталог')) ?></span></button>
  <?= v_search('q') ?>
  <div class="nav__act">
    <button type="button" class="iconbtn" data-fly-open="cmp" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Solishtirish', 'Сравнение')) ?>" data-empty="<?= e(W::t('Kartochkadagi «Solishtirish» tugmasini bosing. Bir bo‘limdan 2–4 ta model tanlang.', 'Нажмите «Сравнить» на карточке. Выберите 2–4 модели из одного раздела.')) ?>" data-one="<?= e(W::t('Yana bitta model qo‘shing: kamida 2 ta kerak.', 'Добавьте ещё один: нужно минимум 2.')) ?>" data-go="<?= e(W::t('Solishtirish', 'Сравнить')) ?> →" data-tip="<?= e(W::t('Solishtirish', 'Сравнение') . "\n" . W::t('Tanlangan modellarni yonma-yon qo‘yib ko‘rish', 'Выбранные модели рядом друг с другом')) ?>" aria-label="<?= e(W::t('Solishtirish', 'Сравнение')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M8 20h8M5 7h14M12 4l-1 3M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><b class="cnt" data-count="cmp" hidden>0</b></button>
    <button type="button" class="iconbtn iconbtn--list" data-fly-open="fav" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Saqlanganlar', 'Избранное')) ?>" data-empty="<?= e(W::t('Yoqqan modelni ♡ tugmasi bilan saqlang, u shu yerda turadi.', 'Сохраняйте модели кнопкой ♡, они будут здесь.')) ?>" data-tip="<?= e(W::t('Saqlanganlar', 'Избранное') . "\n" . W::t('♡ bosib saqlagan modellaringiz', 'Модели, отмеченные ♡')) ?>" aria-label="<?= e(W::t('Saqlanganlar', 'Избранное')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg><b class="cnt" data-count="fav" hidden>0</b></button>
    <button type="button" class="iconbtn iconbtn--list" data-fly-open="seen" aria-controls="flypanel" aria-expanded="false" data-title="<?= e(W::t('Yaqinda ko‘rilgan', 'Недавно смотрели')) ?>" data-empty="<?= e(W::t('Hali hech narsa ko‘rmadingiz.', 'Вы ещё ничего не смотрели.')) ?>" data-tip="<?= e(W::t('Yaqinda ko‘rilgan', 'Недавно смотрели') . "\n" . W::t('Oxirgi ochgan modellaringiz', 'Последние открытые модели')) ?>" aria-label="<?= e(W::t('Yaqinda ko‘rilgan', 'Недавно смотрели')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 7v5l3 2 M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></button>
    <button type="button" class="iconbtn theme" data-theme-toggle aria-pressed="false" data-tip="<?= e(W::t('Tungi rejim', 'Тёмная тема') . "\n" . W::t('Yorug‘ va qorong‘i ko‘rinish', 'Светлый или тёмный вид')) ?>" aria-label="<?= e(W::t('Tungi rejim', 'Тёмная тема')) ?>"><svg class="theme__moon" viewBox="0 0 24 24" aria-hidden="true"><path d="M20 14.5A8 8 0 0 1 9.5 4a8 8 0 1 0 10.5 10.5z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg><svg class="theme__sun" viewBox="0 0 24 24" aria-hidden="true"><circle cx="12" cy="12" r="4" fill="none" stroke="currentColor" stroke-width="2"/><path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg></button>
    <div class="lang"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zb</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Рус</a></div>
    <button type="button" class="burger" aria-controls="menu" aria-expanded="false" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>"><i></i><i></i><i></i></button>
  </div>
</header>
<nav class="subnav" id="menu" aria-label="<?= e(W::t('Menyu', 'Меню')) ?>">
  <div class="subnav__in"><?php foreach (W::groups() as $g => [$gname, $kinds]): $on = in_array($page, ['category', 'product'], true) && in_array(W::$kind, $kinds, true); ?><div class="gnav"><button type="button" class="gnav__a"<?= $on ? ' aria-current="true"' : '' ?>><img src="<?= W::sections()[$kinds[0]]['ph'] ?>" alt="" width="24" height="22"><?= e($gname) ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg></button><div class="gnav__dd"><?php foreach ($kinds as $kind): $sc = W::sections()[$kind]; ?><a class="gnav__s" href="<?= $sc['url'] ?>"<?= $on && W::$kind === $kind ? ' aria-current="page"' : '' ?>><img src="<?= $sc['ph'] ?>" alt="" width="44" height="38" loading="lazy"><span><b><?= e($sc['name']) ?></b><small><?= e(W::t($sc['count'] . ' ta model', $sc['count'] . ' ' . W::plural($sc['count'], 'модель', 'модели', 'моделей'))) ?><?= $sc['from'] ? '<i class="gnav__p"> · ' . e(W::from($sc['from'])) . '</i>' : '' ?></small></span></a><?php endforeach ?></div></div><?php endforeach ?>
  <div class="lang lang--m"><a href="/<?= e($sub) ?>" hreflang="uz"<?= W::$lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zbekcha</a><a href="/ru/<?= e($sub) ?>" hreflang="ru"<?= W::$lang === 'ru' ? ' aria-current="true"' : '' ?>>Русский</a></div>
  <span class="live" title="<?= e(W::t('Narxlar har soatda yangilanadi', 'Цены обновляются каждый час')) ?>"><i aria-hidden="true"></i><?= e(W::t($nModels . ' model · ' . $nStores . ' do‘kon', $nModels . ' ' . W::plural($nModels, 'модель', 'модели', 'моделей') . ' · ' . $nStores . ' ' . W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></span></div>
</nav>
<div class="kat" id="katalog" hidden role="dialog" aria-label="<?= e(W::t('Katalog', 'Каталог')) ?>">
  <div class="kat__in">
    <div class="kat__top"><b><?= e(W::t('Katalog', 'Каталог')) ?></b><button type="button" class="kat__x" data-kat-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>">×</button></div>
    <div class="kat__gs" role="tablist" aria-orientation="vertical"><?php $gi = 0; foreach (W::groups() as $g => [$gname, $kinds]): ?><button type="button" class="kat__g" role="tab" data-g="<?= e($g) ?>" aria-selected="<?= $gi++ ? 'false' : 'true' ?>"><?= e($gname) ?><small><?= array_sum(array_map(fn($k) => W::sections()[$k]['count'], $kinds)) ?></small></button><?php endforeach ?></div>
    <div class="kat__panes"><?php $gi = 0; foreach (W::groups() as $g => [$gname, $kinds]): ?><div class="kat__pane" data-g="<?= e($g) ?>"<?= $gi++ ? ' hidden' : '' ?>><p class="kat__h"><?= e($gname) ?></p><div class="secs secs--menu"><?php foreach ($kinds as $kind): $sc = W::sections()[$kind]; ?><div class="sec"><a class="sec__a" href="<?= $sc['url'] ?>"><span class="sec__img"><img src="<?= $sc['ph'] ?>" alt="" width="96" height="80" loading="lazy"></span><span class="sec__t"><b><?= e($sc['name']) ?></b><small><?= e(W::t($sc['count'] . ' ta model · ' . $sc['stores'] . ' ta do‘kon', $sc['count'] . ' ' . W::plural($sc['count'], 'модель', 'модели', 'моделей') . ' · ' . $sc['stores'] . ' ' . W::plural($sc['stores'], 'магазин', 'магазина', 'магазинов'))) ?></small><?php if ($sc['from']): ?><em><?= e(W::from($sc['from'])) ?></em><?php endif ?></span></a><span class="sec__b"><?php foreach (array_slice(array_keys($sc['brands']), 0, 8) as $b): ?><a href="<?= e(W::brandUrl($kind, (string) $b)) ?>"><?= e((string) $b) ?></a><?php endforeach ?></span></div><?php endforeach ?></div></div><?php endforeach ?></div>
  </div>
</div>
</div>
<main id="main"><?= $body ?></main>
<footer class="foot">
  <div class="foot__cta reveal">
    <div class="foot__mascot" aria-hidden="true"><img src="<?= W::asset('img/arzonbek.svg') ?>" width="120" height="155" alt="" loading="lazy"></div>
    <div class="foot__ctatext"><h2><?= e(W::t('Arzonroq topilsa, Arzonbek ko‘rsatadi.', 'Найдётся дешевле — Arzonbek покажет.')) ?></h2><p><?= e(W::t('Har soatda do‘konlarni qayta tekshiraman. Modelni tanlang, qolganini menga qo‘ying.', 'Каждый час заново проверяю магазины. Выберите модель, остальное за мной.')) ?></p></div>
    <div class="foot__stats">
      <div><b data-count="<?= $nModels ?>"><?= $nModels ?></b><small><?= e(W::t('model', W::plural($nModels, 'модель', 'модели', 'моделей'))) ?></small></div>
      <div><b data-count="<?= $nStores ?>"><?= $nStores ?></b><small><?= e(W::t('do‘kon', W::plural($nStores, 'магазин', 'магазина', 'магазинов'))) ?></small></div>
      <div><b>24</b><small><?= e(W::t('tekshiruv kuniga', 'проверки в день')) ?></small></div>
    </div>
    <a class="pill pill--blue foot__go" href="<?= W::url() ?>#bolimlar"><?= e(W::t('Bo‘limlarni ko‘rish', 'Смотреть разделы')) ?> →</a>
  </div>
  <div class="foot__grid">
    <div class="foot__brand"><a class="logo" href="<?= W::url() ?>"><img src="<?= W::asset('img/mark.svg') ?>" width="40" height="40" alt=""><span>arzon<b>bek</b></span></a>
    <p><?= e(W::t('Texnika narxlarini do‘konlar bo‘yicha solishtiramiz. Xarid do‘kon saytida bo‘ladi.', 'Сравниваем цены на технику по магазинам. Покупка — на сайте магазина.')) ?></p>
    <div class="soc"><?php foreach ([
        'telegram' => [W::t('Telegram kanal', 'Telegram-канал'), '', 'M17.6 6.6 4.9 11.5c-.9.4-.9.9-.2 1.1l3.3 1 1.2 3.8c.2.4.3.6.7.6.3 0 .5-.1.7-.3l1.8-1.7 3.6 2.7c.7.4 1.2.2 1.3-.6l2.3-11c.2-1-.4-1.4-1-1.1z'],
        'bot' => [W::t('Telegram bot', 'Telegram-бот'), W::t('narx tushsa xabar', 'сообщит о скидке'), 'M5 9a7 7 0 0 1 14 0v5a3 3 0 0 1-3 3H8a3 3 0 0 1-3-3z M9 12h.01M15 12h.01M12 2v3'],
        'instagram' => ['Instagram', '', 'M8 4.5h8A3.5 3.5 0 0 1 19.5 8v8a3.5 3.5 0 0 1-3.5 3.5H8A3.5 3.5 0 0 1 4.5 16V8A3.5 3.5 0 0 1 8 4.5z M12 8.6a3.4 3.4 0 1 1 0 6.8 3.4 3.4 0 0 1 0-6.8z M16.4 7.4h.01'],
    ] as $id => [$name, $what, $d]): $url = ($id === 'bot' ? W::botUrl() : '') ?: (W::$config['social'][$id] ?? ''); $tag = $url !== '' ? 'a href="' . e($url) . '" target="_blank" rel="noopener"' : 'span'; ?><?php $label = $name . ' · ' . ($url === '' ? W::t('tez kunda', 'скоро') : ($what ?: '@' . basename(rtrim($url, '/')))); ?><<?= $tag ?> class="soc__a soc__a--<?= $id ?><?= $url === '' ? ' is-soon' : '' ?>" title="<?= e($label) ?>" aria-label="<?= e($label) ?>"<?= $url === '' ? ' role="img"' : '' ?>><?php if ($id === 'bot'): ?><img src="<?= W::asset('img/mark.svg') ?>" width="28" height="28" alt=""><?php else: ?><svg viewBox="0 0 24 24" aria-hidden="true"><path d="<?= $d ?>"/></svg><?php endif ?></<?= $url !== '' ? 'a' : 'span' ?>><?php endforeach ?></div></div>
    <?php $nAll = count(W::sections()); $all = array_slice(W::sections(), 0, 16); foreach (array_chunk($all, 8) as $ci => $chunk): ?><div class="foot__col"><p class="foot__h"><?= $ci ? '&nbsp;' : e(W::t('Bo‘limlar', 'Разделы')) ?></p><?php foreach ($chunk as $sc): ?><a href="<?= $sc['url'] ?>"><?= e($sc['name']) ?></a><?php endforeach ?><?php if ($ci && $nAll > 16): ?><a class="foot__all" href="<?= W::url() ?>#bolimlar"><?= e(W::t("Barcha bo‘limlar ($nAll)", "Все разделы ($nAll)")) ?></a><?php endif ?></div><?php endforeach ?>
    <div class="foot__col"><p class="foot__h"><?= e(W::t('Sayt', 'Сайт')) ?></p><a href="<?= W::url('solishtirish/') ?>"><?= e(W::t('Solishtirish', 'Сравнение')) ?></a><a href="<?= W::url('dokonlar/') ?>"><?= e(W::t('Do‘konlar', 'Магазины')) ?></a><a href="<?= W::url('dokonlarga/') ?>"><?= e(W::t('Do‘konlarga', 'Магазинам')) ?></a><a href="<?= W::url('haqida/') ?>"><?= e(W::t('Biz haqimizda', 'Об Arzonbek')) ?></a><a href="<?= W::url('maxfiylik/') ?>"><?= e(W::t('Maxfiylik', 'Конфиденциальность')) ?></a><a href="mailto:info@arzonbek.uz">info@arzonbek.uz</a></div>
    <div class="foot__col"><p class="foot__h"><?= e(W::t('Do‘konlar', 'Магазины')) ?></p><?php foreach (W::$config['stores'] as $sid => $st): $ok = (bool) array_filter(W::$statuses, fn($x) => !empty($x[$sid]['ok'])); ?><a href="<?= W::url('dokonlar/') ?>#<?= e($sid) ?>" class="foot__store"><i class="<?= $ok ? 'is-ok' : '' ?>" aria-hidden="true"></i><?= e($st['name']) ?></a><?php endforeach ?></div>
  </div>
  <div class="foot__bot"><span>© <?= date('Y') ?> Arzonbek. <?= e(W::t('Barcha huquqlar himoyalangan.', 'Все права защищены.')) ?> <a href="<?= W::url('haqida/') ?>#huquq"><?= e(W::t('Savdo belgilari egalariga tegishli', 'Товарные знаки принадлежат владельцам')) ?></a></span><span><?= e(W::t('Narxlar har soatda yangilanadi. Do‘kon saytidagi narx asosiy hisoblanadi.', 'Цены обновляются каждый час. Основной считается цена на сайте магазина.')) ?></span></div>
</footer>
<?php /* The flying Arzonbek: with an operator group connected it is a plain chat with a person; otherwise the AI or the model search answers. */ require_once __DIR__ . '/Support.php'; $chat = Support::on(W::$config['storage']); $ai = W::$ai && !$chat; ?>
<button type="button" class="askfab" data-ask-open aria-controls="ask" aria-expanded="false" aria-label="<?= e($chat ? W::t('Arzonbek bilan yozishish', 'Написать Arzonbek') : W::t('Arzonbek yordamchisi: nima qidiryapsiz?', 'Помощник Arzonbek: что вы ищете?')) ?>"><span class="askfab__hi" data-ask-hi hidden><?= e(W::t('Salom! Sizga qanday yordam beray?', 'Привет! Чем вам помочь?')) ?></span><img src="<?= W::asset('img/arzonbek.svg') ?>" width="72" height="93" alt=""></button>
<section class="ask" id="ask" role="dialog" aria-modal="false" aria-labelledby="ask-t" hidden
  data-api="<?= W::url('api/ask') ?>" data-ai="<?= $ai ? 1 : 0 ?>"<?php if ($chat): ?> data-chat="/api/chat.php" data-err-slow="<?= e(W::t('Juda ko‘p xabar yuborildi. Birozdan keyin yana yozing.', 'Отправлено слишком много сообщений. Напишите чуть позже.')) ?>" data-sent="<?= e(W::t('Yuborildi', 'Отправлено')) ?>" data-op="<?= e(W::t('Arzonbek · Yordamchi', 'Arzonbek · Помощник')) ?>" data-answered="<?= e(W::t('Arzonbek javob berdi', 'Arzonbek ответил')) ?>" data-read="<?= e(W::t('O‘qildi', 'Прочитано')) ?>" data-typing="<?= e(W::t('Arzonbek yozyapti', 'Arzonbek печатает')) ?>"<?php endif ?> data-search="<?= W::url('api/search') ?>"
  data-found="<?= e(W::t('Mana topganlarim. Narxlarni solishtirish uchun modelni bosing:', 'Вот что нашёл. Нажмите на модель, чтобы сравнить цены:')) ?>"
  data-none="<?= e(W::t('Bunday modelni topmadim. Nomini qisqaroq yozib ko‘ring, masalan «iPhone 17» yoki «Artel konditsioner».', 'Такой модели не нашёл. Напишите короче, например «iPhone 17» или «кондиционер Artel».')) ?>"
  data-err-fail="<?= e(W::t('Hozir javob bera olmadim. Birozdan keyin yana urinib ko‘ring.', 'Сейчас не получилось ответить. Попробуйте чуть позже.')) ?>"
  data-err-busy="<?= e(W::t('Hozir savollar juda ko‘p. Bir daqiqadan keyin yozing.', 'Сейчас много вопросов. Напишите через минуту.')) ?>"
  data-err-limit="<?= e(W::t('Bugungi savollar limiti tugadi. Ertaga yana yozing, qidiruv esa doim ishlaydi.', 'Лимит вопросов на сегодня закончился. Пишите завтра, а поиск работает всегда.')) ?>"
  data-err-budget="<?= e(W::t('Arzonbek bugun dam olyapti. Ertaga qaytadi, qidiruv esa doim ishlaydi.', 'Arzonbek сегодня отдыхает. Вернётся завтра, а поиск работает всегда.')) ?>"
  data-err-off="<?= e(W::t('Yordamchi hozir o‘chirilgan.', 'Помощник сейчас выключен.')) ?>"
  data-err-refusal="<?= e(W::t('Bu savolga javob bera olmayman. Texnika va narxlar haqida so‘rang.', 'На этот вопрос не отвечу. Спросите про технику и цены.')) ?>"
  data-stores="<?= e(W::t('{n} ta do‘kon', '{n} магазин|{n} магазина|{n} магазинов')) ?>" data-buy="<?= e(W::t('Do‘konga', 'В магазин')) ?>" data-in="<?= e(W::t('da', ' — в ')) ?>" data-sum="<?= e(W::t('so‘m', 'сум')) ?>">
  <header class="ask__h"><img src="<?= W::asset('img/mark.svg') ?>" width="40" height="40" alt=""><div><b id="ask-t">Arzonbek</b><small><?= e($chat ? W::t('Savolingizni yozing, javob beramiz', 'Напишите вопрос, мы ответим') : W::t('Narxlarni do‘konlardan solishtirib beraman', 'Сравниваю цены по магазинам')) ?></small></div><button type="button" class="ask__x" data-ask-new title="<?= e(W::t('Yangi suhbat', 'Новый разговор')) ?>" aria-label="<?= e(W::t('Yangi suhbat', 'Новый разговор')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 12a8 8 0 1 0 2.3-5.7M4 4v4h4"/></svg></button><button type="button" class="ask__x" data-ask-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 6l12 12M18 6L6 18"/></svg></button></header>
  <div class="ask__log" data-ask-log aria-live="polite">
    <div class="ask__m ask__m--a"><?= e($chat ? W::t('Salom! Men Arzonbek. Sizga qanday yordam beray?', 'Привет! Я Arzonbek. Чем вам помочь?') : ($ai ? W::t('Salom! Men Arzonbek. Qanday texnika qidiryapsiz: telefon, televizor, konditsioner yoki boshqasi? Byudjet va nima muhimligini yozing: eng arzon do‘konni topib beraman.', 'Привет! Я Arzonbek. Какую технику ищете: телефон, телевизор, кондиционер или что-то ещё? Напишите бюджет и что важно: найду, где дешевле всего.')
        : W::t('Salom! Men Arzonbek. Sizga qanday yordam beray? Qaysi texnikani qidiryapsiz? Model yoki brend nomini yozing, narxlarni ko‘rsataman.', 'Привет! Я Arzonbek. Чем вам помочь? Что вы ищете? Напишите модель или бренд, покажу цены.'))) ?></div>
<?php if (!$chat): ?>
    <div class="ask__chips" data-ask-chips>
<?php foreach ($ai ? [[W::t('3 mln gacha telefon', 'Телефон до 3 млн'), W::t('3 mln gacha eng yaxshi telefon qaysi?', 'Какой лучший телефон до 3 млн?')], [W::t('iPhone 17 qayerda arzon?', 'Где дешевле iPhone 17?'), W::t('iPhone 17 qayerda arzon?', 'Где дешевле iPhone 17?')], [W::t('55″ televizor 6 mln gacha', 'Телевизор 55″ до 6 млн'), W::t('55 dyuymli televizor, 6 mln gacha', 'Телевизор 55 дюймов до 6 млн')]]
        : [['iPhone 17', 'iPhone 17'], ['Samsung Galaxy', 'Samsung Galaxy'], [W::t('Televizor Samsung', 'Телевизор Samsung'), W::t('Televizor Samsung', 'Телевизор Samsung')], [W::t('Konditsioner', 'Кондиционер'), W::t('Konditsioner', 'Кондиционер')]] as [$label, $ask]): ?>
      <button type="button" data-ask-q="<?= e($ask) ?>"><?= e($label) ?></button>
<?php endforeach ?>
    </div>
<?php endif ?>
  </div>
<?php if ($chat): ?>
  <label class="ask__name" data-ask-namebox hidden><span class="sr"><?= e(W::t('Ismingiz', 'Ваше имя')) ?></span><input type="text" data-ask-name maxlength="40" autocomplete="given-name" placeholder="<?= e(W::t('Ismingiz (majburiy emas)', 'Как к вам обращаться (не обязательно)')) ?>"></label>
<?php endif ?>
  <form class="ask__f" data-ask-form><label class="sr" for="ask-q"><?= e(W::t('Savolingiz', 'Ваш вопрос')) ?></label><textarea id="ask-q" name="q" rows="1" maxlength="400" placeholder="<?= e(W::t('Savolingizni yozing…', 'Напишите вопрос…')) ?>" required></textarea><button type="submit" aria-label="<?= e(W::t('Yuborish', 'Отправить')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6"/></svg></button></form>
  <p class="ask__note"><?= e($chat ? W::t('Javob shu chatda chiqadi. Shaxsiy ma’lumot yozmang.', 'Ответ появится в этом чате. Не пишите личные данные.') : ($ai ? W::t('Arzonbek sun’iy intellekt, xato qilishi mumkin. Narxni do‘konda tekshiring.', 'Arzonbek — ИИ и может ошибаться. Цену проверяйте в магазине.') : W::t('Narxni xariddan oldin do‘konda tekshiring.', 'Перед покупкой проверьте цену в магазине.'))) ?></p>
</section>
<div class="fly" data-fly>
  <div class="fly__panel" id="flypanel" role="dialog" aria-modal="false" hidden data-remove="<?= e(W::t('Olib tashlash', 'Убрать')) ?>">
    <div class="fly__h"><b data-fly-title></b><button type="button" class="fly__clear" data-fly-clear><?= e(W::t('Tozalash', 'Очистить')) ?></button><button type="button" class="fly__close" data-fly-close aria-label="<?= e(W::t('Yopish', 'Закрыть')) ?>">×</button></div>
    <ul class="fly__list" data-fly-list></ul>
    <p class="fly__empty muted" data-fly-empty></p>
    <a class="pill pill--blue pill--wide" data-fly-go href="<?= W::url('solishtirish/') ?>"></a>
  </div>
</div>
<button type="button" class="totop" hidden aria-label="<?= e(W::t('Yuqoriga', 'Наверх')) ?>" title="<?= e(W::t('Sahifa boshiga qaytish', 'Вернуться в начало страницы')) ?>"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 19V5M6 11l6-6 6 6"/></svg></button>
<nav class="tabbar" aria-label="<?= e(W::t('Pastki menyu', 'Нижнее меню')) ?>">
  <a href="<?= W::url() ?>"<?= $page === 'home' ? ' aria-current="page"' : '' ?>><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11l8-7 8 7v8a1 1 0 0 1-1 1h-4v-6H9v6H5a1 1 0 0 1-1-1z"/></svg><span><?= e(W::t('Bosh sahifa', 'Главная')) ?></span></a>
  <button type="button" data-kat aria-controls="katalog" aria-expanded="false"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="4" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="4" width="6.5" height="6.5" rx="1.8"/><rect x="4" y="13.5" width="6.5" height="6.5" rx="1.8"/><rect x="13.5" y="13.5" width="6.5" height="6.5" rx="1.8"/></svg><span><?= e(W::t('Katalog', 'Каталог')) ?></span></button>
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
