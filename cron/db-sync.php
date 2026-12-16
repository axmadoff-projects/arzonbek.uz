<?php
/**
 * Fills the database from the JSON catalogs (all kinds, full price history). Run by deploy; safe to repeat.
 * Usage: php8.3 cron/db-sync.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Search.php';
require __DIR__ . '/../app/Db.php';
$config = require __DIR__ . '/../app/config.php';

$pdo = Db::get($config);
if (!$pdo) { echo 'database unavailable: ' . Db::$error . "\n"; exit(1); }
$store = new Store($config['storage']);
foreach ($config['kinds'] as $kind => $kc) {
    $cat = $store->load($kc['file']);
    if (!$cat) { echo "$kind: no catalog yet\n"; continue; }
    $cat = Catalog::overrides($cat, $store->load('overrides') ?? []);
    echo "$kind: " . Db::syncKind($pdo, $kind, $cat, $store->load($kc['hist']) ?? []) . ' models (' . Db::driver() . ")\n";
}
