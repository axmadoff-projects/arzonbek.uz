<?php
// php tests/run.php: unit tests without network. With TEST_DB_NAME set (CI), also runs the migrations on MySQL.
declare(strict_types=1);
require __DIR__ . '/../app/bootstrap.php';

use App\App;
use App\Router;

$fail = 0;
function check(bool $ok, string $msg): void { global $fail; echo ($ok ? 'ok   ' : 'FAIL ') . $msg . "\n"; if (!$ok) { $fail++; } }

$config = require ROOT . '/app/config.php';
$config['storage'] = sys_get_temp_dir() . '/arzonbek-test-' . getmypid();

// Router::parse
$p = Router::parse('/ru/smartfony/?x=1');
check($p['lang'] === 'ru' && $p['path'] === '/smartfony/' && $p['redirect'] === null, 'ru prefix stripped');
check(Router::parse('/smartfonlar')['redirect'] === '/smartfonlar/', 'missing slash redirects');
check(Router::parse('/ru/smartfony?a=b')['redirect'] === '/ru/smartfony/?a=b', 'redirect keeps lang and query');
check(Router::parse('/ru')['redirect'] === '/ru/', '/ru redirects to /ru/');
check(Router::parse('/robots.txt')['redirect'] === null, 'files have no slash');
check(Router::parse('//a//b/')['path'] === '/a/b/', 'double slashes collapsed');

// Pages
$app = new App($config);
$r = $app->handle('GET', '/');
check($r->status === 200 && str_contains($r->body, 'Arzonbek') && str_contains($r->body, 'lang="uz"'), 'uz home renders');
$r = $app->handle('GET', '/ru/');
check($r->status === 200 && str_contains($r->body, 'lang="ru"') && str_contains($r->body, 'hreflang="uz"'), 'ru home renders with hreflang');
check($app->handle('GET', '/nope/')->status === 404, 'unknown page is 404');
check($app->handle('GET', '/ru/robots.txt')->status === 404, 'robots only at root');
check(str_contains($app->handle('GET', '/robots.txt')->body, 'Disallow: /admin/'), 'robots.txt');
check(json_decode($app->handle('GET', '/health/')->body, true)['db'] === 'missing', 'health without db');
check($app->handle('GET', '/x')->status === 301, 'slash redirect response');

// Migrations split
$parts = \App\Migrator::split("-- c\nCREATE TABLE a (x INT);\nINSERT INTO a VALUES (1);\n");
check(count($parts) === 2, 'migration split');

// Migrations on a real MySQL (CI)
if (getenv('TEST_DB_NAME')) {
    $pdo = \App\Db::connect(['host' => getenv('TEST_DB_HOST') ?: '127.0.0.1', 'name' => getenv('TEST_DB_NAME'), 'user' => getenv('TEST_DB_USER') ?: 'root', 'pass' => getenv('TEST_DB_PASS') ?: 'root']);
    $m = new \App\Migrator($pdo, ROOT . '/migrations');
    check(count($m->run()) > 0, 'migrations applied on MySQL');
    check($m->run() === [], 'migrations are idempotent');
    check((int) $pdo->query('SELECT COUNT(*) FROM stores')->fetchColumn() === 3, 'stores seeded');
}

echo $fail ? "\n$fail failed\n" : "\nall passed\n";
exit($fail ? 1 : 0);
