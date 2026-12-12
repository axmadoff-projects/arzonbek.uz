<?php
// php cron/fetch.php [--store=texnomart]: collects prices from the enabled stores. Run by cron every 6 hours.
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__ . '/../app/bootstrap.php';
$config = require ROOT . '/app/config.php';

$lock = fopen($config['storage'] . '/fetch.lock', 'c');
if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
    echo date('c') . " another run is in progress\n";
    exit(0);
}

$only = null;
foreach ($argv as $a) {
    if (str_starts_with($a, '--store=')) {
        $only = substr($a, 8);
    }
}

$db = App\Db::get($config['storage']);
$adapters = ['texnomart' => new App\Stores\Texnomart(), 'mediapark' => new App\Stores\Mediapark(), 'asaxiy' => new App\Stores\Asaxiy()];
$catalog = new App\Catalog($db);
$fetcher = new App\Fetcher($config);
$fetcher->pruneCache();
$log = static function (string $m): void { echo date('H:i:s') . ' ' . $m . "\n"; };

$stores = $db->query('SELECT id, slug FROM stores WHERE enabled = 1 ORDER BY sort')->fetchAll();
foreach ($stores as $s) {
    if (($only !== null && $s['slug'] !== $only) || !isset($adapters[$s['slug']])) {
        continue;
    }
    $started = date('Y-m-d H:i:s');
    $db->prepare('INSERT INTO fetch_runs (store_id, started_at) VALUES (?, ?)')->execute([$s['id'], $started]);
    $runId = (int) $db->lastInsertId();
    $before = $fetcher->requests;
    try {
        $offers = $adapters[$s['slug']]->collect($fetcher, $log);
        if (count($offers) < 5) {
            throw new RuntimeException('only ' . count($offers) . ' offers found: the page layout may have changed');
        }
        $r = $catalog->import((int) $s['id'], $offers, $started);
        $msg = sprintf('offers %d, new %d, queue %d, rejected %d', $r['seen'], $r['new'], $r['pending'], $r['rejected']);
        $db->prepare('UPDATE fetch_runs SET finished_at = NOW(), ok = 1, requests = ?, offers_seen = ?, offers_new = ?, message = ? WHERE id = ?')
            ->execute([$fetcher->requests - $before, $r['seen'], $r['new'], $msg, $runId]);
        $db->prepare("UPDATE stores SET last_run_at = NOW(), last_ok_at = NOW(), last_error = NULL,
            offers_count = (SELECT COUNT(*) FROM offers WHERE store_id = ? AND in_stock = 1) WHERE id = ?")->execute([$s['id'], $s['id']]);
        $log($s['slug'] . ': ' . $msg);
    } catch (Throwable $e) {
        $db->prepare('UPDATE fetch_runs SET finished_at = NOW(), ok = 0, requests = ?, message = ? WHERE id = ?')
            ->execute([$fetcher->requests - $before, mb_substr($e->getMessage(), 0, 1000), $runId]);
        $db->prepare('UPDATE stores SET last_run_at = NOW(), last_error = ? WHERE id = ?')->execute([mb_substr($e->getMessage(), 0, 1000), $s['id']]);
        $log($s['slug'] . ' FAILED: ' . $e->getMessage());
    }
}
$catalog->refresh();
$log('done, ' . $fetcher->requests . ' requests');

// Price-drop messages to bot subscribers.
$bot = (new App\App($config, $db))->botConfig();
if ($bot !== null) {
    $sent = (new App\Bot($db, new App\Telegram($bot['token']), $config))->notifyDrops();
    $log("bot: $sent price-drop messages");
}
