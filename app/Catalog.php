<?php
/**
 * Phone catalog built from store offers: storage/phones.json + daily price history storage/history.json.
 * merge() is pure (tested); cron/update.php feeds it with what the store adapters found.
 */
declare(strict_types=1);

final class Catalog
{
    /** Offers not seen for this long are dropped (the store removed the product or the page). */
    public const OFFER_TTL = 3 * 86400;
    /** Diskont offers read before this stored the monthly instalment as the price (29-12-2026). */
    private const DISKONT_FIXED = 1798524000;

    /**
     * Groups one store's parsed items by phone model and keeps the cheapest colour per model.
     * @param list<array{name:string, price:int, url:string, avail:bool, image:?string}> $items
     * @return array<string, array> key => ['model' => phoneKey(), 'offer' => [...]]
     */
    public static function group(array $items, int $now, string $kind = 'phones'): array
    {
        $out = []; $seen = [];
        foreach ($items as $it) {
            $k = self::key($it['name'], $kind);
            if ($k === null || $it['price'] < (in_array($kind, ['phones', 'tv', 'tablets', 'laptops', 'ac', 'washer', 'fridge', 'vacuum', 'dishwasher', 'microwave', 'stove', 'hob', 'oven'], true) ? 300000 : 50000) || $it['price'] > ($kind === 'tv' ? 400000000 : 100000000)) continue; // a price in UZS, not a typo
            $offer = ['price' => $it['price'], 'url' => $it['url'], 'title' => $it['name'], 'avail' => $it['avail'], 'seen' => $now, 'colors' => 1, 'image' => $it['image'] ?? null];
            if (!empty($it['month']) && $it['month'] < $it['price']) $offer['month'] = (int) $it['month'];
            $prev = $out[$k['key']] ?? null;
            // Colours = distinct titles (a marketplace lists the same colour from many sellers).
            $seen[$k['key']][mb_strtolower(preg_replace('~\s+~u', ' ', $it['name']))] = true;
            if ($prev) {
                $colors = count($seen[$k['key']]);
                // In-stock beats out-of-stock, then the lower price.
                $better = ($offer['avail'] && !$prev['offer']['avail']) || ($offer['avail'] === $prev['offer']['avail'] && $offer['price'] < $prev['offer']['price']);
                if ($better) $out[$k['key']]['offer'] = $offer;
                $out[$k['key']]['offer']['colors'] = $colors;
                if (!$out[$k['key']]['offer']['image']) $out[$k['key']]['offer']['image'] = $offer['image'] ?? $prev['offer']['image'];
                if ($k['ram'] && !$out[$k['key']]['model']['ram']) $out[$k['key']]['model']['ram'] = $k['ram'];
            } else {
                $out[$k['key']] = ['model' => $k, 'offer' => $offer];
            }
        }
        return $out;
    }

    public static function key(string $title, string $kind): ?array
    {
        return match ($kind) { 'tv' => Shop::tvKey($title), 'tablets' => Shop::tabletKey($title), 'phones' => Shop::phoneKey($title), 'audio', 'speaker', 'watch' => Shop::audioKey($title, $kind), 'laptops' => Shop::laptopKey($title), default => Shop::codeKey($title, $kind) };
    }

    /** After a change of the matching rules: moves stored offers to the model their title belongs to now. */
    public static function rekey(array $cat, string $kind): array
    {
        foreach ($cat['products'] ?? [] as $key => $p) {
            foreach ($p['offers'] as $s => $o) {
                $k = self::key((string) ($o['title'] ?? ''), $kind);
                if (!$k) continue;
                if ($k['key'] === $key) {
                    // A new phone key can equal an old one that named the model differently ("15 Pro 8" 256 = "15 Pro" 8/256).
                    if (in_array($kind, ['phones', 'tablets'], true) && strcasecmp($p['model'], $k['model'] . ' ' . $k['ram']) === 0) foreach (['name', 'model', 'ram'] as $f) $cat['products'][$key][$f] = $k[$f];
                    continue;
                }
                unset($cat['products'][$key]['offers'][$s]);
                $cat['products'][$k['key']] ??= ['name' => $k['name'], 'brand' => $k['brand'], 'model' => $k['model'], 'rom' => $k['rom'], 'ram' => $k['ram'], 'image' => null, 'first' => $p['first'] ?? 0, 'offers' => []];
                $cur = $cat['products'][$k['key']]['offers'][$s] ?? null;
                if (!$cur || $o['price'] < $cur['price']) $cat['products'][$k['key']]['offers'][$s] = $o;
            }
        }
        foreach ($cat['products'] ?? [] as $key => $p) {
            if ($p['offers']) $cat['products'][$key]['image'] = self::image($p); else unset($cat['products'][$key]);
        }
        return $cat;
    }

    /** Puts one store's fresh offers into the catalog, drops stale offers and empty products. */
    /** Drops offers of stores that are no longer in the config, and products left without offers. */
    public static function prune(array $cat, array $storeIds): array
    {
        foreach ($cat['products'] ?? [] as $key => $p) {
            $p['offers'] = array_intersect_key($p['offers'], array_flip($storeIds));
            if ($p['offers']) { $p['image'] = self::image($p); $cat['products'][$key] = $p; } else unset($cat['products'][$key]);
        }
        return $cat;
    }

    public static function merge(array $cat, string $store, array $grouped, int $now): array
    {
        $cat['products'] ??= [];
        foreach ($grouped as $key => $g) {
            $p = $cat['products'][$key] ?? ['name' => $g['model']['name'], 'brand' => $g['model']['brand'], 'model' => $g['model']['model'],
                'rom' => $g['model']['rom'], 'ram' => $g['model']['ram'], 'image' => null, 'first' => $now, 'offers' => []];
            if (!$p['ram'] && $g['model']['ram']) $p['ram'] = $g['model']['ram'];
            $p['offers'][$store] = $g['offer'];
            $cat['products'][$key] = $p;
        }
        foreach ($cat['products'] as $key => &$p) {
            foreach ($p['offers'] as $s => $o) if ($now - (int) $o['seen'] > self::OFFER_TTL || ($s === 'diskont' && (int) $o['seen'] < self::DISKONT_FIXED && $now >= self::DISKONT_FIXED)) unset($p['offers'][$s]);
            if (!$p['offers']) unset($cat['products'][$key]); else $p['image'] = self::image($p);
        }
        unset($p);
        ksort($cat['products']);
        $cat['updated'] = $now;
        return $cat;
    }

    /**
     * Admin corrections applied when the catalog is read: merge one model into another (offers move, the cheaper
     * offer wins per store) and hide models. Kept apart from the crawled data, so undoing is instant.
     * @param array{merge?:array<string,string>,hide?:array<string,bool>} $ov
     */
    public static function overrides(array $cat, array $ov): array
    {
        foreach ($ov['merge'] ?? [] as $from => $to) {
            if ($from === $to || !isset($cat['products'][$from], $cat['products'][$to])) continue;
            foreach ($cat['products'][$from]['offers'] as $s => $o) {
                $cur = $cat['products'][$to]['offers'][$s] ?? null;
                if (!$cur || ($o['avail'] && !$cur['avail']) || ($o['avail'] === $cur['avail'] && $o['price'] < $cur['price'])) $cat['products'][$to]['offers'][$s] = $o;
            }
            if (empty($cat['products'][$to]['image'])) $cat['products'][$to]['image'] = $cat['products'][$from]['image'] ?? null;
            unset($cat['products'][$from]);
        }
        foreach ($ov['hide'] ?? [] as $k => $on) if ($on) unset($cat['products'][$k]);
        return self::withoutOverpriced($cat);
    }

    /**
     * Some Uzum sellers put a round placeholder price, several times the real one, instead of "sold out".
     * Such an offer is not shown when other stores sell the model.
     */
    private static function withoutOverpriced(array $cat): array
    {
        foreach ($cat['products'] ?? [] as $key => $p) {
            if (!isset($p['offers']['uzum'])) continue;
            $others = array_column(array_filter(array_diff_key($p['offers'], ['uzum' => 1]), fn($o) => $o['avail']), 'price');
            if (!$others) continue;
            sort($others);
            if ($p['offers']['uzum']['price'] >= 2.5 * $others[intdiv(count($others), 2)]) unset($cat['products'][$key]['offers']['uzum']);
        }
        return $cat;
    }

    /** Cheapest in-stock offer (or cheapest at all if none in stock). @return array{0:string,1:array}|null store id, offer */
    public static function best(array $p): ?array
    {
        $best = null;
        foreach ($p['offers'] as $s => $o) {
            if ($best === null || ($o['avail'] && !$best[1]['avail']) || ($o['avail'] === $best[1]['avail'] && $o['price'] < $best[1]['price'])) $best = [$s, $o];
        }
        return $best;
    }

    /** Photo of the store with the best price; the next cheapest store's photo if it has none, else the old one. */
    public static function image(array $p): ?string
    {
        $offers = self::offers($p);
        // Uzum sellers often upload advertising collages: their photo is used only when no other store has one.
        foreach ($offers as $s => $o) if ($s !== 'uzum' && !empty($o['image'])) return $o['image'];
        foreach ($offers as $o) if (!empty($o['image'])) return $o['image'];
        return $p['image'] ?? null;
    }

    /** Offers cheapest first, in-stock first. */
    public static function offers(array $p): array
    {
        $o = $p['offers'];
        uasort($o, fn($a, $b) => [!$a['avail'], $a['price']] <=> [!$b['avail'], $b['price']]);
        return $o;
    }

    /** Adds today's lowest price of every product; keeps $days days. */
    public static function addHistory(array $hist, array $cat, string $date, int $days = 400): array
    {
        foreach ($cat['products'] ?? [] as $key => $p) {
            $b = self::best($p);
            if (!$b) continue;
            $prev = $hist[$key][$date] ?? null;
            $hist[$key][$date] = $prev === null ? $b[1]['price'] : min($prev, $b[1]['price']);
            // A past price under a third of today's cheapest is a misread (an instalment, a typo), not a sale.
            $hist[$key] = array_filter($hist[$key], fn($v) => $v * 3 >= $b[1]['price']);
        }
        $cut = date('Y-m-d', strtotime($date . ' -' . $days . ' days'));
        foreach ($hist as $key => &$h) {
            $h = array_filter($h, fn($d) => $d >= $cut, ARRAY_FILTER_USE_KEY);
            ksort($h);
            if (!$h) unset($hist[$key]);
        }
        unset($h);
        return $hist;
    }

    /** Price change over $days: [old, now, diff] from history (diff < 0 = cheaper), or null without data. */
    public static function change(array $hist, string $key, string $today, int $days): ?array
    {
        $h = $hist[$key] ?? [];
        if (count($h) < 2 || !isset($h[$today])) return null;
        $from = date('Y-m-d', strtotime($today . " -$days days"));
        $old = null;
        foreach ($h as $d => $v) { if ($d >= $from && $d < $today) { $old = $v; break; } }
        return $old === null ? null : [$old, $h[$today], $h[$today] - $old];
    }
}
