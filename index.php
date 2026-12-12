<?php
declare(strict_types=1);

require __DIR__ . '/app/bootstrap.php';
$config = require __DIR__ . '/app/config.php';

header('Strict-Transport-Security: max-age=31536000');
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

(new App\App($config))
    ->handle($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/', $_SERVER, $_POST, ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' ? (string) file_get_contents('php://input', false, null, 0, 1 << 20) : '')
    ->send();
