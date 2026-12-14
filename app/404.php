<?php
/** Honest 404: Arzonbek searched everywhere. @var string $lang @var array $T */
declare(strict_types=1);
$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
$asset = fn(string $f): string => '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../assets/' . $f);
$home = $lang === 'ru' ? '/ru/' : '/';
?><!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title><?= $e($T['nf_t']) ?> | Arzonbek</title>
<link rel="icon" type="image/svg+xml" href="/favicon.svg">
<link rel="stylesheet" href="<?= $asset('style.css') ?>">
</head>
<body class="nf">
<main class="nf__box">
  <?= ab_mascot('ab-mascot nf__m', 'Arzonbek') ?>
  <p class="nf__code">404</p>
  <h1><?= $e($T['nf_h']) ?></h1>
  <p class="nf__p"><?= $e($T['nf_p']) ?></p>
  <a class="nf__btn" href="<?= $home ?>"><?= $e($T['nf_b']) ?></a>
</main>
</body>
</html>
