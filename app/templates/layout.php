<?php
/** @var App\Lang $L @var string $content @var string $title @var string $description @var array<string,string> $alternates @var ?string $canonical */
$alternates ??= [];
$robots ??= 'index,follow';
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
<meta property="og:title" content="<?= e($title) ?>">
<meta property="og:description" content="<?= e($description) ?>">
<link rel="stylesheet" href="/assets/css/app.css?v=<?= e((string) @filemtime(ROOT . '/assets/css/app.css')) ?>">
</head>
<body>
<header class="hdr">
  <div class="wrap hdr-in">
    <a class="logo" href="<?= e($L->url('/')) ?>"><span class="logo-mark" aria-hidden="true">A</span>Arzonbek</a>
    <?php if (!empty($alternates)): $other = $L->code === 'ru' ? 'uz' : 'ru'; ?>
    <a class="lang" href="<?= e($alternates[$other] ?? App\Lang::urlFor($other)) ?>" hreflang="<?= $other ?>"><?= e($L->t('other_lang')) ?></a>
    <?php endif; ?>
  </div>
</header>
<main class="wrap"><?= $content ?></main>
<footer class="ftr"><div class="wrap"><p><?= e($L->t('foot_note')) ?></p><p>© <?= date('Y') ?> arzonbek.uz</p></div></footer>
</body>
</html>
