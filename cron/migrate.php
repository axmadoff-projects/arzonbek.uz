<?php
// php cron/migrate.php: applies new migrations. Run by the deploy.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
$config = require ROOT . '/app/config.php';

if (!App\Db::available($config['storage'])) {
    fwrite(STDERR, "storage/db.php not found: skipping migrations\n");
    exit(0);
}
$applied = (new App\Migrator(App\Db::get($config['storage']), ROOT . '/migrations'))->run();
echo $applied ? 'applied: ' . implode(', ', $applied) . "\n" : "schema is up to date\n";
