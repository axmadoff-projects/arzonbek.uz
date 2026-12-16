<?php
/** Catalog facts for the admin, computed from the JSON catalogs: per section and per store. Pure functions, no I/O. */
declare(strict_types=1);

final class Insights
{
    public static function median(array $v): float
    {
        if (!$v) return 0;
        sort($v);
        $n = count($v);
        return $n % 2 ? (float) $v[intdiv($n, 2)] : ($v[$n / 2 - 1] + $v[$n / 2]) / 2;
    }

    private static function pct(int|float $a, int|float $b): float { return $b > 0 ? $a / $b * 100 : 0; }

    /**
     * Facts about one section's products.
     * @param array $products key => product; @param array $hist key => day => lowest price; $today/$weekAgo as Y-m-d
     */
    public static function section(array $products, array $hist, int $now, string $today, string $weekAgo): array
    {
        $n = count($products);
        $r = ['n' => $n, 'multi' => 0, 'multi3' => 0, 'offers' => 0, 'photo' => 0, 'avail' => 0, 'month' => 0, 'fresh' => 0, 'new7' => 0, 'thin' => 0,
            'lows' => [], 'spreads' => [], 'saving' => 0, 'top' => [], 'brands' => [], 'down' => 0, 'up' => 0, 'changes' => [], 'stores' => []];
        foreach ($products as $k => $p) {
            $offers = $p['offers'] ?? [];
            $c = count($offers);
            $r['offers'] += $c;
            if ($c > 1) $r['multi']++;
            if ($c > 2) $r['multi3']++;
            if (!empty($p['image'])) $r['photo']++;
            if ($c === 1 && empty($p['image'])) $r['thin']++;
            if (($p['first'] ?? 0) >= $now - 7 * 86400) $r['new7']++;
            $r['brands'][$p['brand'] ?? '—'] = ($r['brands'][$p['brand'] ?? '—'] ?? 0) + 1;
            $avail = []; $hasMonth = false; $fresh = false;
            foreach ($offers as $s => $o) {
                $r['stores'][$s] = ($r['stores'][$s] ?? 0) + 1;
                if (!empty($o['avail'])) $avail[] = (int) $o['price'];
                if (!empty($o['month'])) $hasMonth = true;
                if (($o['seen'] ?? 0) >= $now - 26 * 3600) $fresh = true;
            }
            if ($avail) $r['avail']++;
            if ($hasMonth) $r['month']++;
            if ($fresh) $r['fresh']++;
            $prices = $avail ?: array_map(fn($o) => (int) $o['price'], $offers);
            if ($prices) $r['lows'][] = min($prices);
            if (count($prices) > 1 && min($prices) > 0) {
                $sp = (max($prices) - min($prices)) / min($prices) * 100;
                $r['spreads'][] = $sp;
                $r['saving'] += max($prices) - min($prices);
                $r['top'][$k] = $sp;
            }
            $h = $hist[$k] ?? [];
            if (isset($h[$today], $h[$weekAgo]) && $h[$weekAgo] > 0) {
                $ch = ($h[$today] - $h[$weekAgo]) / $h[$weekAgo] * 100;
                $r['changes'][] = $ch;
                if ($ch <= -1) $r['down']++;
                elseif ($ch >= 1) $r['up']++;
            }
        }
        arsort($r['brands']);
        arsort($r['top']);
        arsort($r['stores']);
        $r['top'] = array_slice($r['top'], 0, 5, true);
        $r['pMulti'] = self::pct($r['multi'], $n);
        $r['pMulti3'] = self::pct($r['multi3'], $n);
        $r['pPhoto'] = self::pct($r['photo'], $n);
        $r['pAvail'] = self::pct($r['avail'], $n);
        $r['pMonth'] = self::pct($r['month'], $n);
        $r['pFresh'] = self::pct($r['fresh'], $n);
        $r['perModel'] = $n ? $r['offers'] / $n : 0;
        $r['min'] = $r['lows'] ? min($r['lows']) : 0;
        $r['max'] = $r['lows'] ? max($r['lows']) : 0;
        $r['med'] = self::median($r['lows']);
        $r['spread'] = self::median($r['spreads']);
        $r['spreadMax'] = $r['spreads'] ? max($r['spreads']) : 0;
        $r['week'] = self::median($r['changes']);
        return $r;
    }

    /** Products per price band: label => count. $bands = [[from, to (0 = no limit)], ...]. */
    public static function bands(array $lows, array $bands, callable $label): array
    {
        $out = [];
        foreach ($bands as [$a, $b]) $out[$label($a, $b)] = count(array_filter($lows, fn($v) => $v >= $a && ($b === 0 || $v < $b)));
        return $out;
    }

    /**
     * Facts per store across all sections.
     * @param array $cats kind => products; returns store => facts, plus '_overlap' => [a][b] => common models.
     */
    public static function stores(array $cats, array $storeIds, int $now): array
    {
        $r = [];
        foreach ($storeIds as $s) $r[$s] = ['n' => 0, 'kinds' => [], 'only' => 0, 'shared' => 0, 'wins' => 0, 'over' => [], 'avail' => 0, 'month' => 0, 'fresh' => 0, 'stale' => 0, 'colors' => 0];
        $overlap = [];
        foreach ($cats as $kind => $products) {
            foreach ($products as $p) {
                $offers = array_intersect_key($p['offers'] ?? [], $r);
                if (!$offers) continue;
                $avail = array_filter($offers, fn($o) => !empty($o['avail']));
                $pool = $avail ?: $offers;
                $min = min(array_map(fn($o) => (int) $o['price'], $pool));
                $ids = array_keys($offers);
                foreach ($offers as $s => $o) {
                    $x = &$r[$s];
                    $x['n']++;
                    $x['kinds'][$kind] = ($x['kinds'][$kind] ?? 0) + 1;
                    if (!empty($o['avail'])) $x['avail']++;
                    if (!empty($o['month'])) $x['month']++;
                    if (($o['seen'] ?? 0) >= $now - 26 * 3600) $x['fresh']++; else $x['stale']++;
                    if (count($offers) === 1) { $x['only']++; unset($x); continue; }
                    $x['shared']++;
                    if (isset($pool[$s]) && (int) $o['price'] === $min) $x['wins']++;
                    if ($min > 0) $x['over'][] = ((int) $o['price'] - $min) / $min * 100;
                    unset($x);
                    foreach ($ids as $t) if ($t !== $s) $overlap[$s][$t] = ($overlap[$s][$t] ?? 0) + 1;
                }
            }
        }
        foreach ($r as &$x) {
            $x['pWins'] = self::pct($x['wins'], $x['shared']);
            $x['pAvail'] = self::pct($x['avail'], $x['n']);
            $x['pMonth'] = self::pct($x['month'], $x['n']);
            $x['pFresh'] = self::pct($x['fresh'], $x['n']);
            $x['overMed'] = self::median($x['over']);
            unset($x['over']);
        }
        unset($x);
        $r['_overlap'] = $overlap;
        return $r;
    }
}
