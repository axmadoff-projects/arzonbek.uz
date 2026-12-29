<?php
/**
 * Database: MySQL on the server (settings in storage/db.php, never committed), SQLite when that file is absent
 * (local work, tests). JSON files stay the source the cron writes first; the database is filled from them,
 * so the site keeps working on JSON if the database is down.
 */
declare(strict_types=1);

final class Db
{
    private static ?PDO $pdo = null;
    private static bool $tried = false;
    /** Short reason when the connection failed (no host names, users or passwords). */
    public static string $error = '';

    /** Use a given connection (tests). */
    public static function use(?PDO $pdo): void
    {
        self::$pdo = $pdo;
        self::$tried = true;
        if ($pdo) self::migrate($pdo);
    }

    public static function get(array $config): ?PDO
    {
        if (self::$tried) return self::$pdo;
        self::$tried = true;
        try {
            $file = $config['storage'] . '/db.php';
            if (is_file($file)) {
                $s = self::settings($file);
                $dsn = $s['dsn'] ?? sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $s['host'] ?? 'localhost', (int) ($s['port'] ?? 3306), $s['name'] ?? '');
                $pdo = new PDO($dsn, $s['user'] ?? null, $s['pass'] ?? null, [PDO::ATTR_TIMEOUT => 3]);
            } else {
                $pdo = new PDO('sqlite:' . $config['storage'] . '/arzonbek.sqlite');
            }
            $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
            self::migrate($pdo);
            self::$pdo = $pdo;
        } catch (Throwable $e) {
            self::$error = $e instanceof PDOException ? 'PDO ' . $e->getCode() : get_class($e);
            self::$pdo = null;
        }
        return self::$pdo;
    }

    public static function driver(): string { return self::$pdo ? (string) self::$pdo->getAttribute(PDO::ATTR_DRIVER_NAME) : ''; }

    /**
     * Reads the settings file without knowing its exact shape: it may return an array, set variables or define
     * constants. Only the names matter here; values go straight to PDO.
     */
    private static function settings(string $file): array
    {
        [$ret, $vars] = (static function (string $__f): array { $__r = require $__f; $__v = get_defined_vars(); unset($__v['__f'], $__v['__r']); return [$__r, $__v]; })($file);
        $src = is_array($ret) ? $ret : $vars;
        foreach (get_defined_constants(true)['user'] ?? [] as $k => $v) if (stripos($k, 'DB') !== false) $src[$k] = $v;
        // A nested array (e.g. ['db' => [...]] or ['mysql' => [...]]) counts too.
        foreach ($src as $v) if (is_array($v)) $src += $v;
        $out = [];
        $names = [
            'dsn' => ['dsn'],
            'host' => ['host', 'hostname', 'server'],
            'port' => ['port'],
            'name' => ['name', 'dbname', 'database', 'db', 'base', 'schema'],
            'user' => ['user', 'username', 'login', 'usr'],
            'pass' => ['pass', 'password', 'passwd', 'pwd', 'secret'],
        ];
        foreach ($src as $k => $v) {
            if (!is_scalar($v)) continue;
            $n = strtolower(preg_replace('~^(db|mysql|database)_?~i', '', (string) $k));
            foreach ($names as $want => $alts) if (!isset($out[$want]) && in_array($n === '' ? strtolower((string) $k) : $n, $alts, true)) $out[$want] = (string) $v;
        }
        return $out;
    }

    private static function migrate(PDO $pdo): void
    {
        $my = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql';
        $tail = $my ? ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci' : '';
        $text = $my ? 'MEDIUMTEXT' : 'TEXT';
        $id = $my ? 'INT AUTO_INCREMENT PRIMARY KEY' : 'INTEGER PRIMARY KEY AUTOINCREMENT';
        $pdo->exec("CREATE TABLE IF NOT EXISTS products (
            kind VARCHAR(16) NOT NULL, pkey VARCHAR(100) NOT NULL, name VARCHAR(200) NOT NULL, brand VARCHAR(60) NOT NULL, image VARCHAR(500) NOT NULL DEFAULT '',
            size INT NOT NULL DEFAULT 0, low BIGINT NOT NULL DEFAULT 0, stores INT NOT NULL DEFAULT 0, avail INT NOT NULL DEFAULT 0,
            month BIGINT NOT NULL DEFAULT 0, first INT NOT NULL DEFAULT 0, search VARCHAR(400) NOT NULL, data $text NOT NULL,
            updated INT NOT NULL DEFAULT 0, PRIMARY KEY (kind, pkey))$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS price_daily (
            kind VARCHAR(16) NOT NULL, pkey VARCHAR(100) NOT NULL, day CHAR(10) NOT NULL, low BIGINT NOT NULL,
            PRIMARY KEY (kind, pkey, day))$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS events (
            id $id, day CHAR(10) NOT NULL, ts INT NOT NULL, type VARCHAR(8) NOT NULL, kind VARCHAR(16) NOT NULL DEFAULT '',
            pkey VARCHAR(100) NOT NULL DEFAULT '', store VARCHAR(32) NOT NULL DEFAULT '', q VARCHAR(80) NOT NULL DEFAULT '',
            lang CHAR(2) NOT NULL DEFAULT 'uz', dev CHAR(1) NOT NULL DEFAULT 'd', adm INT NOT NULL DEFAULT 0, vh CHAR(16) NOT NULL DEFAULT '')$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS runs (
            id $id, ts INT NOT NULL, kind VARCHAR(16) NOT NULL, store VARCHAR(32) NOT NULL, ok INT NOT NULL,
            pages INT NOT NULL DEFAULT 0, items INT NOT NULL DEFAULT 0, models INT NOT NULL DEFAULT 0, sec INT NOT NULL DEFAULT 0)$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS ai_log (
            id $id, day CHAR(10) NOT NULL, ts INT NOT NULL, vh CHAR(16) NOT NULL DEFAULT '', lang CHAR(2) NOT NULL DEFAULT 'uz', adm INT NOT NULL DEFAULT 0,
            q VARCHAR(500) NOT NULL DEFAULT '', answer $text NOT NULL, cards VARCHAR(500) NOT NULL DEFAULT '', tools VARCHAR(300) NOT NULL DEFAULT '',
            tin INT NOT NULL DEFAULT 0, tout INT NOT NULL DEFAULT 0, cost INT NOT NULL DEFAULT 0, ok INT NOT NULL DEFAULT 1, ms INT NOT NULL DEFAULT 0)$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS tg_users (chat BIGINT PRIMARY KEY, lang CHAR(2) NOT NULL, wait VARCHAR(100) NOT NULL DEFAULT '', ts INT NOT NULL)$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS tg_subs (chat BIGINT NOT NULL, pkey VARCHAR(100) NOT NULL, base BIGINT NOT NULL, target BIGINT NOT NULL DEFAULT 0, ts INT NOT NULL, PRIMARY KEY (chat, pkey))$tail");
        $pdo->exec("CREATE TABLE IF NOT EXISTS tg_events (id $id, day CHAR(10) NOT NULL, ts INT NOT NULL, type VARCHAR(10) NOT NULL, chat BIGINT NOT NULL DEFAULT 0, pkey VARCHAR(100) NOT NULL DEFAULT '', q VARCHAR(80) NOT NULL DEFAULT '')$tail");
        foreach (['ai_day' => 'ai_log (day, vh)', 'products_low' => 'products (kind, low)', 'products_brand' => 'products (kind, brand)', 'events_day' => 'events (day, type)', 'runs_ts' => 'runs (ts)'] as $ix => $on) {
            try { $pdo->exec(($my ? 'CREATE INDEX ' : 'CREATE INDEX IF NOT EXISTS ') . "$ix ON $on"); } catch (PDOException) { /* already there (MySQL has no IF NOT EXISTS here) */ }
        }
    }

    /** Lowest available price of a product, or the lowest of all when nothing is in stock. */
    public static function low(array $p): int { return (int) (Catalog::best($p)[1]['price'] ?? 0); }

    /** Replaces one kind's products with the catalog from JSON, and adds its price history. */
    public static function syncKind(PDO $pdo, string $kind, array $cat, array $hist = []): int
    {
        $now = time();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('DELETE FROM products WHERE kind = ?')->execute([$kind]);
            $ins = $pdo->prepare('INSERT INTO products (kind, pkey, name, brand, image, size, low, stores, avail, month, first, search, data, updated) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
            foreach ($cat['products'] ?? [] as $k => $p) {
                if (!$p['offers']) continue;
                $months = array_filter(array_column($p['offers'], 'month'));
                $ins->execute([$kind, (string) $k, mb_substr($p['name'], 0, 200), mb_substr($p['brand'], 0, 60), mb_substr((string) ($p['image'] ?? ''), 0, 500), (int) ($p['rom'] ?? 0), self::low($p),
                    count($p['offers']), count(array_filter($p['offers'], fn($o) => !empty($o['avail']))), $months ? (int) min($months) : 0,
                    (int) ($p['first'] ?? 0), mb_substr(Search::index($p + ['kind' => $kind], (string) $k), 0, 400), json_encode($p, JSON_UNESCAPED_UNICODE), $now]);
            }
            $put = $pdo->prepare('REPLACE INTO price_daily (kind, pkey, day, low) VALUES (?,?,?,?)');
            $wipe = $pdo->prepare('DELETE FROM price_daily WHERE kind = ? AND pkey = ? AND low < CAST(? AS DECIMAL)');
            foreach ($hist as $k => $days) {
                if (!is_array($days) || !$days) continue;
                // Older rows under a third of the latest price are misreads (an instalment, a typo), as in the JSON history.
                $wipe->execute([$kind, (string) $k, intdiv((int) end($days), 3)]);
                foreach ($days as $day => $v) if ((int) $v > 0) $put->execute([$kind, (string) $k, (string) $day, (int) $v]);
            }
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
        return (int) $pdo->query('SELECT COUNT(*) FROM products WHERE kind = ' . $pdo->quote($kind))->fetchColumn();
    }

    /** One visitor event: a product view, an outbound click or a search that found nothing. Never breaks the page. */
    public static function event(array $config, string $type, array $f, array $server, bool $admin = false): void
    {
        $ua = (string) ($server['HTTP_USER_AGENT'] ?? '');
        if ($ua === '' || preg_match('~bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|lighthouse~i', $ua)) return;
        try {
            $pdo = self::get($config);
            if (!$pdo) return;
            $day = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tashkent')))->format('Y-m-d');
            $vh = self::visitor($config, $server, $day);
            $pdo->prepare('INSERT INTO events (day, ts, type, kind, pkey, store, q, lang, dev, adm, vh) VALUES (?,?,?,?,?,?,?,?,?,?,?)')
                ->execute([$day, time(), $type, $f['kind'] ?? '', mb_substr($f['key'] ?? '', 0, 100), $f['store'] ?? '', mb_substr($f['q'] ?? '', 0, 80),
                    $f['lang'] ?? 'uz', preg_match('~Mobi|Android|iPhone~', $ua) ? 'm' : 'd', $admin ? 1 : 0, $vh]);
        } catch (Throwable) {
        }
    }

    /** A daily visitor hash: counts unique visitors per day, cannot be traced back to an IP. */
    public static function visitor(array $config, array $server, string $day): string
    {
        return substr(hash('sha256', $day . '|' . ($server['REMOTE_ADDR'] ?? '') . '|' . ($server['HTTP_USER_AGENT'] ?? '') . '|' . ($config['site_url'] ?? '')), 0, 16);
    }

    /** One store update, for the admin's update log. */
    public static function run(array $config, string $kind, string $store, array $st): void
    {
        try {
            $pdo = self::get($config);
            $pdo?->prepare('INSERT INTO runs (ts, kind, store, ok, pages, items, models, sec) VALUES (?,?,?,?,?,?,?,?)')
                ->execute([time(), $kind, $store, empty($st['err']) ? 1 : 0, $st['pages'] ?? 0, $st['items'] ?? 0, $st['models'] ?? 0, $st['sec'] ?? 0]);
        } catch (Throwable) {
        }
    }
}
