<?php
/** Numbers for the admin: visitor events and update runs from the database. Every method returns empty data when there is no database. */
declare(strict_types=1);

final class Stats
{
    /** @param bool $withAdmin count the admin's own visits too (useful while the site is closed) */
    public function __construct(private ?PDO $pdo, private bool $withAdmin = false)
    {
    }

    private function adm(): string { return $this->withAdmin ? '' : ' AND adm = 0'; }

    private function rows(string $sql, array $args = []): array
    {
        if (!$this->pdo) return [];
        try {
            $st = $this->pdo->prepare($sql);
            $st->execute($args);
            return $st->fetchAll(PDO::FETCH_ASSOC);
        } catch (Throwable) {
            return [];
        }
    }

    public static function day(int $ago = 0): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Asia/Tashkent')))->modify("-$ago days")->format('Y-m-d');
    }

    /** Per day for the last $days days: [day => [view, go, uv]] (uv = unique visitors with any event), oldest first, gaps filled with 0. */
    public function daily(int $days = 30): array
    {
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) $out[self::day($i)] = ['view' => 0, 'go' => 0, 'uv' => 0];
        $from = self::day($days - 1);
        foreach ($this->rows("SELECT day, type, COUNT(*) n FROM events WHERE day >= ?" . $this->adm() . " AND type IN ('view','go') GROUP BY day, type", [$from]) as $r) {
            if (isset($out[$r['day']])) $out[$r['day']][$r['type']] = (int) $r['n'];
        }
        foreach ($this->rows("SELECT day, COUNT(DISTINCT vh) n FROM events WHERE day >= ?" . $this->adm() . " GROUP BY day", [$from]) as $r) {
            if (isset($out[$r['day']])) $out[$r['day']]['uv'] = (int) $r['n'];
        }
        return $out;
    }

    /** Totals of a type between two days (inclusive). */
    public function total(string $type, string $from, string $to): int
    {
        return (int) ($this->rows("SELECT COUNT(*) n FROM events WHERE type = ? AND day >= ? AND day <= ?" . $this->adm(), [$type, $from, $to])[0]['n'] ?? 0);
    }

    public function visitors(string $from, string $to): int
    {
        return (int) ($this->rows("SELECT COUNT(DISTINCT vh) n FROM events WHERE day >= ? AND day <= ?" . $this->adm(), [$from, $to])[0]['n'] ?? 0);
    }

    /** Count of events grouped by a column over the last $days days: value => n, biggest first. */
    public function by(string $col, string $type, int $days = 7, int $limit = 10): array
    {
        if (!in_array($col, ['pkey', 'store', 'kind', 'lang', 'dev'], true)) return [];
        $out = [];
        foreach ($this->rows("SELECT $col v, COUNT(*) n FROM events WHERE type = ? AND day >= ?" . $this->adm() . " GROUP BY $col ORDER BY n DESC LIMIT " . (int) $limit, [$type, self::day($days - 1)]) as $r) $out[(string) $r['v']] = (int) $r['n'];
        return $out;
    }

    /** Searches that found nothing, by distinct visitors. */
    public function misses(int $days = 30, int $limit = 30): array
    {
        $out = [];
        foreach ($this->rows("SELECT q, COUNT(DISTINCT vh) n, MAX(ts) t FROM events WHERE type = 'miss' AND day >= ?" . $this->adm() . " GROUP BY q ORDER BY n DESC, t DESC LIMIT " . (int) $limit, [self::day($days - 1)]) as $r) $out[] = $r;
        return $out;
    }

    /** Latest update runs. */
    public function runs(int $limit = 150, string $store = ''): array
    {
        return $store === '' ? $this->rows('SELECT * FROM runs ORDER BY id DESC LIMIT ' . (int) $limit)
            : $this->rows('SELECT * FROM runs WHERE store = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$store]);
    }

    /** Lowest price per day of one model. */
    public function prices(string $kind, string $key, int $days = 90): array
    {
        $out = [];
        foreach ($this->rows('SELECT day, low FROM price_daily WHERE kind = ? AND pkey = ? AND day >= ? ORDER BY day', [$kind, $key, self::day($days - 1)]) as $r) $out[$r['day']] = (int) $r['low'];
        return $out;
    }

    /** Update runs per store over the last $days days: store => [runs, fails, sec (average), items (average), last (ts of last good run)]. */
    public function runStats(int $days = 7): array
    {
        $out = [];
        $from = time() - $days * 86400;
        foreach ($this->rows('SELECT store, COUNT(*) runs, SUM(CASE WHEN ok = 0 THEN 1 ELSE 0 END) fails, AVG(sec) sec, AVG(CASE WHEN ok = 1 THEN items END) items, MAX(CASE WHEN ok = 1 THEN ts END) last FROM runs WHERE ts >= ? GROUP BY store', [$from]) as $r) {
            $out[$r['store']] = ['runs' => (int) $r['runs'], 'fails' => (int) $r['fails'], 'sec' => (float) $r['sec'], 'items' => (float) $r['items'], 'last' => (int) $r['last']];
        }
        return $out;
    }

    /** Assistant per day: [day => [n (questions), ok, cost (micro-dollars), users]], oldest first, gaps filled. */
    public function aiDaily(int $days = 30): array
    {
        $out = [];
        for ($i = $days - 1; $i >= 0; $i--) $out[self::day($i)] = ['n' => 0, 'ok' => 0, 'cost' => 0, 'users' => 0];
        foreach ($this->rows('SELECT day, COUNT(*) n, SUM(ok) ok, SUM(cost) cost, COUNT(DISTINCT vh) users FROM ai_log WHERE day >= ?' . $this->adm() . ' GROUP BY day', [self::day($days - 1)]) as $r) {
            if (isset($out[$r['day']])) $out[$r['day']] = ['n' => (int) $r['n'], 'ok' => (int) $r['ok'], 'cost' => (int) $r['cost'], 'users' => (int) $r['users']];
        }
        return $out;
    }

    /** Spend in micro-dollars from a day on, admin's own questions included (they cost money too). */
    public function aiCost(string $from): int
    {
        return (int) ($this->rows('SELECT COALESCE(SUM(cost),0) c FROM ai_log WHERE day >= ?', [$from])[0]['c'] ?? 0);
    }

    /** Latest questions; $filter: '' all, 'nocards' answered without a model card, 'errors' failed. */
    public function aiRecent(int $limit = 60, string $filter = ''): array
    {
        $w = ['' => '', 'nocards' => " AND ok = 1 AND cards = ''", 'errors' => ' AND ok = 0'][$filter] ?? '';
        return $this->rows('SELECT * FROM ai_log WHERE 1 = 1' . $w . ' ORDER BY id DESC LIMIT ' . (int) $limit);
    }

    /** Models the assistant recommended most: key => times. */
    public function aiCards(int $days = 30, int $limit = 10): array
    {
        $n = [];
        foreach ($this->rows("SELECT cards FROM ai_log WHERE day >= ? AND cards <> ''" . $this->adm(), [self::day($days - 1)]) as $r) foreach (explode(',', $r['cards']) as $k) $n[$k] = ($n[$k] ?? 0) + 1;
        arsort($n);
        return array_slice($n, 0, $limit, true);
    }
}
