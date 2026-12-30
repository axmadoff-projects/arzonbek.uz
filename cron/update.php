<?php
/**
 * Reads prices of every catalog kind (phones, TVs) from the stores in app/config.php and updates storage/<kind file>.json + its history.
 * A full run reads all stores at once (one --child process per store, each keeping its own pause between pages), then does
 * thumbnails, history and the database. Cron (installed by deploy): every hour. Usage: php8.3 cron/update.php [--kind=phones|tv] [--store=texnomart] [--limit=N] [--no-thumbs]
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }

require __DIR__ . '/../app/Http.php';
require __DIR__ . '/../app/Store.php';
require __DIR__ . '/../app/Shop.php';
require __DIR__ . '/../app/Catalog.php';
require __DIR__ . '/../app/Search.php';
require __DIR__ . '/../app/Db.php';
require __DIR__ . '/../app/Specs.php';
require __DIR__ . '/../app/IndexNow.php';
$config = require __DIR__ . '/../app/config.php';
date_default_timezone_set('Asia/Tashkent');

$opt = getopt('', ['store::', 'kind::', 'limit::', 'no-thumbs', 'no-specs', 'child']);
$child = isset($opt['child']) && isset($opt['store']); // started by a full run, which holds the update lock
$dir = $config['storage'];
@mkdir($dir, 0775, true);
$log = $dir . '/cron.log';
if (is_file($log) && filesize($log) > 1048576) {
    $tail = (string) file_get_contents($log, false, null, filesize($log) - 204800);
    @file_put_contents($log, substr($tail, (int) strpos($tail, "\n") + 1), LOCK_EX);
}
if (!$child) {
    $lock = fopen($dir . '/update.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) { echo date('c') . " another update is running\n"; exit(0); }
}
$merge = $child ? fopen($dir . '/merge.lock', 'c') : null; // children share the catalog files
$started = time();
$procs = [];
if (!isset($opt['kind']) && !isset($opt['store']) && function_exists('proc_open')) {
    foreach (array_keys($config['stores']) as $id) {
        $args = [PHP_BINARY, __FILE__, '--child', "--store=$id"];
        if (isset($opt['limit'])) $args[] = '--limit=' . (int) $opt['limit'];
        if ($p = proc_open($args, [1 => STDOUT, 2 => STDERR], $pipes)) $procs[$id] = $p;
    }
    foreach ($procs as $id => $p) if ($code = proc_close($p)) echo date('c') . " $id: reader stopped with code $code\n";
}

$store = new Store($dir);
$seen = [];
foreach ($config['kinds'] as $kind => $kc) {
if (isset($opt['kind']) && $opt['kind'] !== $kind) continue;
// Stores that sell this kind: phones use the store's own fields, other kinds a sub-array ('tv' => [...]).
$sources = [];
foreach ($config['stores'] as $id => $s0) {
    if ($kind === 'phones') $sources[$id] = $s0;
    elseif (isset($s0[$kind])) $sources[$id] = $s0[$kind] + array_intersect_key($s0, ['site' => 1, 'pause_ms' => 1, 'pages_file' => 1]);
}
// A store removed from the config leaves the catalog at once.
$load = fn() => [
    Catalog::rekey(Catalog::prune($store->load($kc['file']) ?? ['products' => []], array_keys($sources)), $kind),
    array_intersect_key($store->load($kc['status']) ?? [], $sources),
];
if (!$child) [$cat, $status] = $load();

foreach ($procs ? array_diff_key($sources, $procs) : $sources as $id => $s) { // the children have read their stores
    if (isset($opt['store']) && $opt['store'] !== $id) continue;
    $grouped = null;
    $t0 = microtime(true);
    $now = time();
    try {
        $items = []; $pages = 0; $fails = 0;
        $asOf = $now; // when the prices were true
        $limit = isset($opt['limit']) ? (int) $opt['limit'] : PHP_INT_MAX;
        if (isset($s['feed']) || isset($s['feed_file'])) {
            // The store's own feed. The token (if any) lives in storage/feeds.json: {"asaxiy": "..."}.
            if (isset($s['feed'])) {
                $tokens = json_decode((string) @file_get_contents($dir . '/feeds.json'), true) ?: [];
                $json = Http::get($s['feed'], $config, null, !empty($tokens[$id]) ? ['Authorization: Bearer ' . $tokens[$id], 'Accept: application/json'] : ['Accept: application/json']);
            } else {
                $json = (string) file_get_contents(__DIR__ . '/../' . $s['feed_file']);
            }
            // A file says when it was made: its prices must not look freshly checked on every run.
            if ($made = strtotime((string) (json_decode($json, true)['generated_at'] ?? ''))) $asOf = min($now, $made);
            foreach (Shop::parseFeed($json, $s['site']) as $it) if (!preg_match($s['name_skip'], $it['name'])) $items[] = $it;
            $pages = 1;
        } elseif (isset($s['list'])) {
            // Paged listing(s): read pages until one comes back empty.
            // Pages already read elsewhere (the PC): {"generated_at": ..., "pages": {address: offers}}.
            $file = null;
            if (isset($s['pages_file'])) {
                $file = json_decode((string) @file_get_contents(__DIR__ . '/../' . $s['pages_file']), true);
                if (!is_array($file['pages'] ?? null)) throw new RuntimeException('no pages file');
                if ($made = strtotime((string) ($file['generated_at'] ?? ''))) $asOf = min($now, $made);
            }
            foreach ((array) $s['list'] as $li => $list) {
            if ($li) usleep($s['pause_ms'] * 1000);
            $lastSig = null; $fails = 0; $cached = false;
            for ($n = 1; $n <= min($s['max_pages'], $limit); $n++) {
                if ($n > 1 && !$cached) usleep($s['pause_ms'] * 1000);
                $cached = false;
                try {
                    $url = $list . ($n > 1 ? sprintf($s['page'], $n) : '');
                    // Sections that share a listing read it once.
                    if ($file) { $seen[$url] = $file['pages'][$url] ?? []; $cached = true; }
                    elseif (!isset($seen[$url])) $seen[$url] = Shop::{$s['parser']}(Http::get($url, $config), $s['site']);
                    else $cached = true;
                    $found = $seen[$url];
                    // Some stores answer a page past the end with the last page again.
                    $sig = md5(implode('|', array_column($found, 'url')));
                    if ($sig === $lastSig) break;
                    $lastSig = $sig;
                    $pages++;
                } catch (Throwable $e) {
                    if (str_contains($e->getMessage(), 'HTTP 404')) break; // past the last page
                    $fails++;
                    echo date('c') . " $id: page $n: " . mb_substr($e->getMessage(), 0, 160) . "\n";
                    if ($fails >= 5) break;
                    continue;
                }
                if (!$found) break;
                foreach ($found as $it) if (preg_match($s['name_match'], $it['name']) && !preg_match($s['name_skip'], $it['name'])) $items[] = $it;
            }
            }
            if (!$pages) throw new RuntimeException('store does not answer');
        } else {
            // Category list: from the store's sitemap, refreshed once a day.
            $cname = $kind === 'phones' ? "cats_$id" : "cats_{$kind}_$id";
            $cats = $store->load($cname);
            if (!$cats || ($cats['at'] ?? 0) < $now - 86400) {
                $sm = Shop::parseSitemap(Http::get($s['sitemap'], $config));
                $urls = array_values(array_filter($sm['urls'], fn($u) => preg_match($s['cat_match'], $u) && !preg_match($s['cat_skip'], $u)));
                if (!$urls) throw new RuntimeException('no phone categories in sitemap');
                $cats = ['at' => $now, 'urls' => array_slice(array_values(array_unique($urls)), 0, $s['max_pages'])];
                $store->save($cats, $cname);
            }
            foreach (array_slice($cats['urls'], 0, $limit) as $i => $u) {
                if ($i) usleep($s['pause_ms'] * 1000);
                try {
                    foreach (Shop::parseItemList(Http::get($u, $config)) as $it) {
                        if (!preg_match($s['item_skip'], $it['category'])) $items[] = $it;
                    }
                    $pages++;
                } catch (Throwable $e) {
                    $fails++;
                    echo date('c') . " $id: $u: " . mb_substr($e->getMessage(), 0, 160) . "\n";
                    if ($fails >= 5 && $pages === 0) throw new RuntimeException('store does not answer');
                }
            }
        }
        $grouped = Catalog::group($items, $asOf, $kind);
        if (!$grouped) throw new RuntimeException("no $kind found on $pages pages");
        $st = ['ok' => $asOf, 'err' => null, 'pages' => $pages, 'fails' => $fails, 'items' => count($items), 'models' => count($grouped), 'sec' => (int) (microtime(true) - $t0)];
        echo date('c') . " $kind $id: $pages pages, " . count($items) . ' items, ' . count($grouped) . " models\n";
    } catch (Throwable $e) {
        $grouped = null;
        $st = ['ok' => null, 'err' => $now, 'pages' => 0, 'fails' => 0, 'items' => 0, 'models' => 0, 'sec' => (int) (microtime(true) - $t0)];
        echo date('c') . " $kind $id FAILED: " . mb_substr($e->getMessage(), 0, 200) . "\n";
    }
    if ($child) { flock($merge, LOCK_EX); [$cat, $status] = $load(); }
    if ($grouped) $cat = Catalog::merge($cat, $id, $grouped, $now);
    else $st['ok'] = $status[$id]['ok'] ?? null;
    $status[$id] = $st;
    if ($child) {
        if ($cat['products']) $store->save($cat, $kc['file']);
        $store->save($status, $kc['status']);
        flock($merge, LOCK_UN);
    }
    Db::run($config, $kind, $id, $st);
}
if ($child) continue;

// Local thumbnails: faster pages and no load on the store's image server for every visitor. A few per run.
$media = __DIR__ . '/../media/p';
@mkdir($media, 0775, true);
$done = 0;
foreach ($cat['products'] as $k => &$p) {
    if (isset($opt['no-thumbs']) || $done >= 150 || !$p['image'] || !preg_match('~^[a-z0-9-]{1,90}$~', $k)) continue;
    $file = "$media/$k.webp";
    if (is_file($file) && ($p['thumb_src'] ?? '') === $p['image']) continue;
    try {
        usleep(500000);
        $bin = Http::get($p['image'], $config);
        if (strlen($bin) > 8 * 1048576) throw new RuntimeException('image too big');
        if (!Shop::thumb($bin, $file, 480)) throw new RuntimeException('not an image');
        $p['thumb_src'] = $p['image'];
        $done++;
    } catch (Throwable $e) {
        echo date('c') . " thumb $k: " . mb_substr($e->getMessage(), 0, 120) . "\n";
    }
}
unset($p);

if ($cat['products']) {
    $store->save($cat, $kc['file']);
    $hist = Catalog::addHistory($store->load($kc['hist']) ?? [], $cat, date('Y-m-d'));
    $store->save($hist, $kc['hist']);
    // The database gets the same catalog; the site falls back to JSON while it is unavailable.
    try {
        $pdo = Db::get($config);
        if ($pdo) echo date('c') . " $kind: database " . Db::syncKind($pdo, $kind, Catalog::overrides($cat, $store->load('overrides') ?? []), array_map(fn($h) => array_slice($h, -3, null, true), $hist)) . " models\n";
        else echo date('c') . " $kind: database unavailable (" . Db::$error . ")\n";
    } catch (Throwable $e) {
        echo date('c') . " $kind: database sync failed: " . get_class($e) . "\n";
    }
}
$store->save($status, $kc['status']);
}

// How long the last full run took: decides how often cron may start one.
if (!isset($opt['kind']) && !isset($opt['store'])) {
    $store->save(['at' => time(), 'sec' => time() - $started, 'readers' => count($procs)], 'run');
    echo date('c') . ' prices read in ' . (time() - $started) . ' s by ' . max(1, count($procs)) . " readers\n";
}

// Key specs of models that have none yet (store product pages), a batch per run; only on full runs.
if (!isset($opt['kind']) && !isset($opt['store']) && !isset($opt['no-specs'])) {
    echo date('c') . ' specs: ' . Specs::refresh($config, $store, 250) . " models read\n";
}

// Once a day, after a full run on an open site, tell the search engines that prices changed.
if (!isset($opt['kind']) && !isset($opt['store']) && !empty($store->load('site')['open']) && ($store->load('indexnow')['day'] ?? '') !== date('Y-m-d')) {
    $code = IndexNow::submit($config);
    echo date('c') . " indexnow: HTTP $code\n";
    if ($code === 200 || $code === 202) $store->save(['day' => date('Y-m-d')], 'indexnow');
}

// After a full run: price-drop messages to Telegram subscribers.
if (!isset($opt['kind']) && !isset($opt['store'])) {
    require_once __DIR__ . '/../app/Search.php';
    require_once __DIR__ . '/../app/Web.php';
    require_once __DIR__ . '/../app/Bot.php';
    $bot = Bot::settings($dir);
    if ($bot['enabled'] && ($pdo = Db::get($config))) {
        W::boot($config, 'uz');
        echo date('c') . ' bot alerts: ' . (new Bot($pdo, fn(string $m, array $p) => Bot::api($bot['token'], $m, $p), Bot::ui($dir)))->alerts() . " sent\n";
    }
}
