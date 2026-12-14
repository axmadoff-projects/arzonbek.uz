<?php
// php tests/run.php: page smoke tests, no network.
declare(strict_types=1);
require __DIR__ . '/../app/mascot.php';

$fail = 0;
function check(bool $ok, string $msg): void { global $fail; echo ($ok ? "ok   " : "FAIL ") . $msg . "\n"; if (!$ok) $fail++; }
function render(string $file, array $vars): string { extract($vars); ob_start(); require $file; return (string) ob_get_clean(); }

$config = require __DIR__ . '/../app/config.php';
$i18n = require __DIR__ . '/../app/i18n.php';

check(array_keys($i18n['uz']) === array_keys($i18n['ru']), 'i18n: uz and ru have the same keys');
foreach (['uz', 'ru'] as $lang) {
    $T = $i18n[$lang];
    check(mb_strlen($T['title']) <= 60, "$lang: title <= 60 chars");
    check(mb_strlen($T['desc']) >= 70 && mb_strlen($T['desc']) <= 170, "$lang: description length");
    $html = render(__DIR__ . '/../app/page.php', compact('lang', 'T', 'config'));
    check(str_contains($html, '<html lang="' . $lang . '">'), "$lang: html lang");
    $self = 'https://arzonbek.uz' . ($lang === 'ru' ? '/ru/' : '/');
    check(str_contains($html, '<link rel="canonical" href="' . $self . '">'), "$lang: canonical");
    check(substr_count($html, 'rel="alternate" hreflang=') === 3, "$lang: hreflang uz/ru/x-default");
    preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $html, $m);
    $ld = json_decode($m[1] ?? '', true);
    check(is_array($ld) && count($ld['@graph']) === 3, "$lang: JSON-LD graph parses");
    check(substr_count($html, '<li class="row') === 5 && substr_count($html, 'is-best') === 1, "$lang: demo shows 5 stores, one best");
    check(str_contains($html, '11' . "\u{202F}" . '990' . "\u{202F}" . '000'), "$lang: cheapest price shown");
    check(str_contains($html, $T['demo_n']), "$lang: sample note shown");
    check(substr_count($html, '<h1>') === 1, "$lang: one h1");
    $nf = render(__DIR__ . '/../app/404.php', compact('lang', 'T'));
    check(str_contains($nf, 'noindex') && str_contains($nf, $T['nf_h']), "$lang: 404 page");
}
foreach (['og-uz.jpg', 'og-ru.jpg'] as $f) {
    $s = @getimagesize(__DIR__ . '/../assets/' . $f);
    check($s && $s[0] === 1200 && $s[1] === 630, "$f is 1200x630");
}
ob_start(); @require __DIR__ . '/../sitemap.php'; $xml = (string) ob_get_clean();
$sx = simplexml_load_string($xml);
check($sx !== false && count($sx->url) === 2, 'sitemap: 2 URLs');
check(json_decode((string) file_get_contents(__DIR__ . '/../site.webmanifest')) !== null, 'webmanifest is JSON');

// Design preview: renders, stays out of search, never names real stores.
require_once __DIR__ . '/../app/preview/parts.php';
$D = require __DIR__ . '/../app/preview/data.php';
foreach (['uz', 'ru'] as $lang) {
    foreach ([['home', null, ''], ['category', null, 'telefonlar/'], ['compare', null, 'solishtirish/'], ['product', 'iphone-16', 'p/iphone-16/']] as [$page, $slug, $sub]) {
        ob_start(); $ok = pv_page($D, $lang, $page, $slug, $sub); $html = (string) ob_get_clean();
        check($ok && str_contains($html, '<meta name="robots" content="noindex, nofollow">'), "preview $lang $page: renders, noindex");
        check(!preg_match('/Texnomart|Olcha|Uzum|Mediapark|Asaxiy|Elmakon|Alifshop/u', $html), "preview $lang $page: no real store names");
    }
}

echo $fail ? "\n$fail FAILED\n" : "\nall ok\n";
exit($fail ? 1 : 0);
