<?php
/** @var App\Lang $L @var string $content @var string $title @var string $description */
use App\Url;
$alternates ??= [];
$robots ??= 'index,follow';
$other = $L->code === 'ru' ? 'uz' : 'ru';
?><!DOCTYPE html>
<html lang="<?= e($L->t('html_lang')) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?></title>
<meta name="description" content="<?= e($description) ?>">
<meta name="robots" content="<?= e($robots) ?>">
<?php if (!empty($canonical)): ?><link rel="canonical" href="<?= e($config['base_url'] . $canonical) ?>">
<?php endif; foreach ($alternates as $hl => $href): ?><link rel="alternate" hreflang="<?= e($hl) ?>" href="<?= e($config['base_url'] . $href) ?>">
<?php endforeach; ?>
<meta property="og:site_name" content="Arzonbek">
<meta property="og:type" content="website">
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<?php if (!empty($canonical)): ?><meta property="og:url" content="<?= e($config['base_url'] . $canonical) ?>">
<?php endif; ?>
<meta name="theme-color" content="#1e56a0">
<link rel="icon" href="/assets/img/favicon.svg" type="image/svg+xml">
<link rel="preload" href="/assets/fonts/onest-latin.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="/assets/css/app.css?v=<?= e((string) @filemtime(ROOT . '/assets/css/app.css')) ?>">
<?php foreach ((array) ($jsonld ?? []) as $ld): if ($ld): ?><script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?></script>
<?php endif; endforeach; ?>
</head>
<body>
<a class="skip" href="#main"><?= $L->code === 'ru' ? 'К содержанию' : 'Asosiy qismga' ?></a>
<header class="hdr">
  <div class="wrap hdr-in">
    <a class="logo" href="<?= e($L->url('/')) ?>" aria-label="Arzonbek">
      <?php require ROOT . '/app/templates/_mark.php'; ?>
      <span class="logo-word">Arzonbek</span>
    </a>
    <form class="hdr-search" action="<?= e(App\Url::search($L->code)) ?>" method="get" role="search">
      <input type="search" name="q" value="<?= e($q ?? '') ?>" placeholder="<?= e($L->t('search_ph')) ?>" aria-label="<?= e($L->t('search_ph')) ?>" autocomplete="off">
      <button type="submit"><?= e($L->t('search_btn')) ?></button>
    </form>
    <nav class="hdr-nav">
      <?php foreach (($cats ?? []) as $c): ?><a href="<?= e(Url::category($L->code, $c)) ?>"><?= e($c[$L->code === 'ru' ? 'name_ru' : 'name_uz']) ?></a><?php endforeach; ?>
      <a href="<?= e(Url::cheap($L->code)) ?>"><?= e($L->t('nav_cheap')) ?></a>
      <a class="lang" href="<?= e($alternates[$other] ?? App\Lang::urlFor($other)) ?>" hreflang="<?= $other ?>" lang="<?= $other ?>"><?= e($L->t('other_lang')) ?></a>
    </nav>
  </div>
</header>
<?php if (!empty($crumbs)): ?>
<nav class="wrap crumbs" aria-label="breadcrumbs"><a href="<?= e($L->url('/')) ?>"><?= e($L->t('crumb_home')) ?></a><?php foreach ($crumbs as [$label, $href]): ?> <span aria-hidden="true">/</span> <?php if ($href): ?><a href="<?= e($href) ?>"><?= e($label) ?></a><?php else: ?><span aria-current="page"><?= e($label) ?></span><?php endif; endforeach; ?></nav>
<?php endif; ?>
<?php $topAd = isset($repo) ? $repo->ad('top', $L->code) : ''; if ($topAd !== ''): ?><div class="wrap ad"><?= $topAd ?></div><?php endif; ?>
<main id="main" class="wrap"><?= $content ?></main>
<footer class="ftr">
  <div class="wrap ftr-in">
    <div>
      <a class="logo logo-ftr" href="<?= e($L->url('/')) ?>"><?php require ROOT . '/app/templates/_mark.php'; ?><span class="logo-word">Arzonbek</span></a>
      <p><?= e($L->t('foot_about')) ?></p>
      <p><?= e($L->t('foot_note')) ?></p>
    </div>
    <div>
      <p class="ftr-h"><?= e($L->t('foot_stores')) ?></p>
      <ul><?php foreach (($stores ?? []) as $s): ?><li><?= e($s['name']) ?></li><?php endforeach; ?></ul>
    </div>
    <div>
      <p class="ftr-h">Telegram</p>
      <p><a href="<?= e(Url::bot()) ?>" rel="noopener">@arzonbek_bot</a>: <?= e($L->t('nav_bot')) ?></p>
      <p><a href="<?= e(Url::about($L->code)) ?>"><?= e($L->t('about_h1')) ?></a></p>
      <p>© <?= date('Y') ?> arzonbek.uz</p>
    </div>
  </div>
</footer>
</body>
</html>
