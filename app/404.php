<?php
/** Honest 404: Arzonbek searched everywhere. @var string $lang @var array $T */
declare(strict_types=1);
$e404 = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$a404 = fn(string $f): string => '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../assets/' . $f);
$home = $lang === 'ru' ? '/ru/' : '/';
?><!DOCTYPE html>
<html lang="<?= $lang ?>"<?= $lang === 'uz' ? ' translate="no"' : '' ?>>
<head>
<meta charset="utf-8">
<?= $lang === 'uz' ? '<meta name="google" content="notranslate">' . "\n" : '' ?><meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $e404($T['nf_t']) ?> | Arzonbek</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="stylesheet" href="<?= $a404('site.css') ?>">
</head>
<body class="nf">
<main class="nf__box">
  <img class="nf__m" src="<?= $a404('img/arzonbek.svg') ?>" width="170" height="220" alt="Arzonbek">
  <p class="nf__code">404</p>
  <h1><?= $e404($T['nf_h']) ?></h1>
  <p class="nf__p"><?= $e404($T['nf_p']) ?></p>
  <p class="nf__links"><a class="pill pill--blue" href="<?= $home ?>"><?= $e404($T['nf_b']) ?></a> <a class="pill" href="<?= $home ?>telefonlar/"><?= $lang === 'ru' ? 'Все телефоны' : 'Barcha telefonlar' ?></a></p>
</main>
</body>
</html>
