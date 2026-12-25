<?php
/** Placeholder home page (uz at /, ru at /ru/). @var string $lang @var array $T @var array $config */
declare(strict_types=1);

$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$asset = fn(string $f): string => '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../../assets/' . $f);
$site = rtrim($config['site_url'], '/');
$self = $site . ($lang === 'ru' ? '/ru/' : '/');
$fmt = fn(int $n): string => number_format($n, 0, '', "\u{202F}");

// First demo product, already sorted: this is what visitors without JS (and crawlers) see.
[$demoName, $demoPrices] = $config['demo'][0];
$rows = [];
foreach ($demoPrices as $i => $p) $rows[] = ['i' => $i, 'p' => $p];
usort($rows, fn($a, $b) => $a['p'] <=> $b['p']);
$demoSave = max($demoPrices) - min($demoPrices);

$ld = [
    '@context' => 'https://schema.org',
    '@graph' => [
        ['@type' => 'Organization', '@id' => $site . '/#org', 'name' => 'Arzonbek', 'url' => $site . '/', 'logo' => $site . '/assets/icon-p-512.png'],
        ['@type' => 'WebSite', '@id' => $site . '/#site', 'name' => 'Arzonbek', 'url' => $site . '/', 'inLanguage' => ['uz', 'ru'], 'publisher' => ['@id' => $site . '/#org']],
        ['@type' => 'WebPage', '@id' => $self . '#page', 'url' => $self, 'name' => $T['title'], 'description' => $T['desc'], 'inLanguage' => $lang, 'isPartOf' => ['@id' => $site . '/#site']],
    ],
];
$js = ['demo' => $config['demo'], 'T' => ['store' => $T['store'], 'checking' => $T['checking'], 'instock' => $T['instock'], 'best' => $T['best'], 'sum' => $T['sum']]];
?><!DOCTYPE html>
<html lang="<?= $lang ?>"<?= $lang === 'uz' ? ' translate="no"' : '' ?>>
<head>
<meta charset="utf-8">
<?= $lang === 'uz' ? '<meta name="google" content="notranslate">' . "\n" : '' ?><meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= $e($T['title']) ?></title>
<meta name="description" content="<?= $e($T['desc']) ?>">
<link rel="canonical" href="<?= $self ?>">
<link rel="alternate" hreflang="uz" href="<?= $site ?>/">
<link rel="alternate" hreflang="ru" href="<?= $site ?>/ru/">
<link rel="alternate" hreflang="x-default" href="<?= $site ?>/">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Arzonbek">
<meta property="og:locale" content="<?= $lang === 'ru' ? 'ru_RU' : 'uz_UZ' ?>">
<meta property="og:title" content="<?= $e($T['title']) ?>">
<meta property="og:description" content="<?= $e($T['desc']) ?>">
<meta property="og:url" content="<?= $self ?>">
<meta property="og:image" content="<?= $site ?>/assets/og-p-<?= $lang ?>.jpg">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="<?= $e($T['og_alt']) ?>">
<meta name="twitter:card" content="summary_large_image">
<meta name="theme-color" content="#5b4cf0">
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="icon" type="image/png" sizes="32x32" href="/assets/icon-p-32.png">
<link rel="apple-touch-icon" href="/assets/icon-p-180.png">
<link rel="manifest" href="/site.webmanifest">
<link rel="preload" href="/assets/fonts/golos-text-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= $asset('soon/style.css') ?>">
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?></script>
</head>
<body>
<header class="top">
  <div class="wrap top__in">
    <a class="logo" href="<?= $lang === 'ru' ? '/ru/' : '/' ?>" aria-label="Arzonbek"><?= ab_mark('logo__mark') ?><span>arzon<b>bek</b></span></a>
    <nav class="lang" aria-label="Til / Язык">
      <a href="/" hreflang="uz"<?= $lang === 'uz' ? ' aria-current="page"' : '' ?>>O‘zb</a>
      <a href="/ru/" hreflang="ru"<?= $lang === 'ru' ? ' aria-current="page"' : '' ?>>Рус</a>
    </nav>
  </div>
</header>

<main>
  <section class="hero wrap">
    <div class="hero__text">
      <p class="chip"><span class="chip__dot" aria-hidden="true"></span><?= $e($T['chip']) ?></p>
      <h1><?= $T['h1'] ?></h1>
      <p class="lead"><?= $e($T['lead']) ?></p>
      <div class="search" role="search">
        <label class="sr" for="q"><?= $e($T['search_l']) ?></label>
        <svg class="search__ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>
        <input id="q" type="text" value="<?= $e($demoName) ?>" readonly tabindex="-1" aria-readonly="true">
        <span class="search__btn"><?= $e($T['search_b']) ?></span>
      </div>
      <p class="cats__t"><?= $e($T['cats_t']) ?>:</p>
      <ul class="cats">
        <?php foreach ($T['cats'] as $c): ?><li><?= $e($c) ?></li><?php endforeach ?>
      </ul>
    </div>

    <div class="hero__stage">
      <?= ab_mascot('ab-mascot', 'Arzonbek') ?>
      <div class="demo" id="demo" aria-live="polite">
        <div class="demo__head">
          <span class="demo__pulse" aria-hidden="true"></span>
          <span class="demo__title"><?= $e($T['demo_t']) ?></span>
        </div>
        <p class="demo__product" id="demo-product"><?= $e($demoName) ?></p>
        <ol class="demo__list" id="demo-list">
          <?php foreach ($rows as $k => $r): ?>
          <li class="row<?= $k === 0 ? ' is-best' : '' ?>" data-i="<?= $r['i'] ?>">
            <span class="row__av row__av--<?= $r['i'] ?>" aria-hidden="true"><?= chr(65 + $r['i']) ?></span>
            <span class="row__name"><?= $e($T['store']) ?> <?= chr(65 + $r['i']) ?><small><?= $k === 0 ? $e($T['best']) : $e($T['instock']) ?></small></span>
            <span class="row__price"><?= $fmt($r['p']) ?> <small><?= $e($T['sum']) ?></small></span>
          </li>
          <?php endforeach ?>
        </ol>
        <div class="demo__save">
          <span><?= $e($T['save']) ?></span>
          <b><span id="demo-save"><?= $fmt($demoSave) ?></span> <?= $e($T['sum']) ?></b>
        </div>
        <p class="demo__note"><?= $e($T['demo_n']) ?></p>
      </div>
    </div>
  </section>

  <section class="how wrap" aria-labelledby="how-t">
    <h2 id="how-t"><?= $e($T['how_t']) ?></h2>
    <ol class="steps">
      <?php foreach ($T['steps'] as $n => [$h, $p]): ?>
      <li class="step"><span class="step__n"><?= $n + 1 ?></span><div><h3><?= $e($h) ?></h3><p><?= $e($p) ?></p></div></li>
      <?php endforeach ?>
    </ol>
  </section>
</main>

<footer class="foot">
  <div class="wrap foot__in">
    <span class="foot__logo"><?= ab_mark('foot__mark') ?><span>arzon<b>bek</b></span></span>
    <p><?= $e($T['foot']) ?></p>
    <p class="foot__c">© <?= date('Y') ?> arzonbek.uz</p>
  </div>
</footer>
<script>window.AB = <?= json_encode($js, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?>;</script>
<script src="<?= $asset('soon/app.js') ?>" defer></script>
</body>
</html>
