<?php
// Local preview only: php -S 127.0.0.1:8080 tests/dev-router.php (nginx does this on the server).
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file(__DIR__ . '/..' . $path) && str_starts_with($path, '/assets/')) {
    return false;
}
require __DIR__ . '/../index.php';
