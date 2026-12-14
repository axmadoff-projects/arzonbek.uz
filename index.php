<?php
/** Front controller: security headers, routing, honest 404. nginx sends unknown paths here. */
declare(strict_types=1);

require_once __DIR__ . '/app/mascot.php';
$config = require __DIR__ . '/app/config.php';
$i18n   = require __DIR__ . '/app/i18n.php';

header('Strict-Transport-Security: max-age=31536000');
header("Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none'; form-action 'self'");
header('X-Frame-Options: SAMEORIGIN');
header('Permissions-Policy: geolocation=(), camera=(), microphone=(), payment=(), usb=()');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$reqPath = (string) parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);

if ($reqPath === '/sitemap.xml') {
    require __DIR__ . '/sitemap.php';
    exit;
}
if ($reqPath === '/index.php') {
    header('Location: /', true, 301);
    exit;
}
if ($reqPath === '/ru' || $reqPath === '/ru/index.php') {
    header('Location: /ru/', true, 301);
    exit;
}
// Design preview (demo data, noindex). The public home page stays as it is until the design is approved.
if (preg_match('~^(/ru)?/preview(/.*)?$~', $reqPath, $m)) {
    if (!isset($m[2])) {
        header('Location: ' . $reqPath . '/', true, 301);
        exit;
    }
    $lang = $m[1] === '/ru' ? 'ru' : 'uz';
    $sub = substr($m[2], 1);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-cache');
    header('X-Robots-Tag: noindex, nofollow');
    if (require __DIR__ . '/app/preview/index.php') exit;
    // Unknown preview path: fall through to the 404 below.
}
$pages = ['/' => 'uz', '/ru/' => 'ru'];
if (!isset($pages[$reqPath])) {
    http_response_code(404);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Robots-Tag: noindex');
    $lang = str_starts_with($reqPath, '/ru/') ? 'ru' : 'uz';
    $T = $i18n[$lang];
    require __DIR__ . '/app/404.php';
    exit;
}
$lang = $pages[$reqPath];
$T = $i18n[$lang];
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-cache');
require __DIR__ . '/app/page.php';
