<?php
// Local dev only: php -S 127.0.0.1:8099 router.php (not deployed).
if (PHP_SAPI !== 'cli-server') { http_response_code(404); exit; }
$path = (string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (preg_match('~^/(app|storage|tests)/~', $path)) { http_response_code(403); exit; }
if ($path !== '/' && is_file(__DIR__ . $path) && !str_ends_with($path, '.php')) return false;
if ($path === '/tg/') { require __DIR__ . '/tg/index.php'; return true; }
if (str_starts_with($path, '/api/') && is_file(__DIR__ . $path)) { require __DIR__ . $path; return true; }
if ($path === '/admin/') { require __DIR__ . '/admin/index.php'; return true; }
require __DIR__ . '/index.php';
