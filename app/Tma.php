<?php
/** Data for the Telegram Mini App (/tg/). Needs W::boot(). */
declare(strict_types=1);

final class Tma
{
    private const PER_PAGE = 20;
    private const BANDS = ['' => [0, PHP_INT_MAX], 'a' => [0, 5000000], 'b' => [5000000, 10000000], 'c' => [10000000, PHP_INT_MAX]];

    /**
     * Who opened the app: Telegram signs initData with a key made from the bot token.
     * @return int Telegram user id, 0 when the signature is wrong or older than a day
     */
    public static function userId(string $initData, string $token, int $now): int
    {
        parse_str($initData, $d);
        $hash = (string) ($d['hash'] ?? '');
        unset($d['hash']);
        if ($token === '' || $hash === '' || array_filter($d, fn($v) => !is_string($v))) return 0;
        ksort($d);
        $check = implode("\n", array_map(fn($k, $v) => "$k=$v", array_keys($d), $d));
        if (!hash_equals(hash_hmac('sha256', $check, hash_hmac('sha256', $token, 'WebAppData', true)), $hash)) return 0;
        if ($now - (int) ($d['auth_date'] ?? 0) > 86400) return 0;
        return (int) (json_decode($d['user'] ?? '', true)['id'] ?? 0);
    }

    /** One row of any list. */
    public static function item(array $p): array
    {
        [$lo, $hi, $diff] = W::spread($p);
        return ['key' => $p['key'], 'name' => trim($p['name'] . ' ' . W::size($p)), 'image' => W::src($p), 'ph' => W::ph($p), 'price' => $lo ?: W::low($p), 'max' => $hi, 'diff' => $diff, 'stores' => count($p['offers'])];
    }

    /** Biggest difference between stores first, all sections. A store more than twice as dear is a mismatch, not a deal. */
    public static function deals(string $band = '', int $n = 40): array
    {
        [$from, $to] = self::BANDS[$band] ?? self::BANDS[''];
        $out = [];
        foreach (W::$cats as $c) foreach ($c['products'] as $p) {
            [$lo, , $d] = W::spread($p);
            if ($d > 0 && $d < $lo && $lo >= $from && $lo < $to && W::best($p)[1]['avail']) $out[] = [$d, $p];
        }
        usort($out, fn($a, $b) => $b[0] <=> $a[0]);
        return array_map(fn($x) => self::item($x[1]), array_slice($out, 0, $n));
    }

    public static function sections(): array
    {
        $out = [];
        foreach (W::sections() as $kind => $s) $out[] = ['kind' => $kind, 'name' => $s['name'], 'n' => $s['count'] ?? count(W::$cats[$kind]['products'])];
        return $out;
    }

    public static function listing(string $kind, string $brand, int $page): array
    {
        $all = W::$cats[$kind]['products'] ?? [];
        $brands = [];
        foreach ($all as $p) $brands[$p['brand']] = ($brands[$p['brand']] ?? 0) + 1;
        arsort($brands);
        $list = array_filter($all, fn($p) => $brand === '' || $p['brand'] === $brand);
        uasort($list, fn($a, $b) => [!W::best($a)[1]['avail'], count($a['offers']) < 2, -W::spread($a)[2], W::low($a)] <=> [!W::best($b)[1]['avail'], count($b['offers']) < 2, -W::spread($b)[2], W::low($b)]);
        $page = max(0, $page);
        return ['brands' => array_map('strval', array_keys(array_slice($brands, 0, 20, true))), 'more' => ($page + 1) * self::PER_PAGE < count($list),
            'items' => array_values(array_map([self::class, 'item'], array_slice($list, $page * self::PER_PAGE, self::PER_PAGE)))];
    }

    public static function search(?PDO $pdo, string $q): array
    {
        $out = [];
        foreach (Search::find($pdo, W::$cats, mb_substr($q, 0, 80), 20) as $r) if ($p = W::product($r['key'])) $out[] = self::item($p);
        return $out;
    }

    public static function product(string $key): ?array
    {
        if (!($p = W::product($key))) return null;
        $p['key'] = $key;
        $offers = [];
        foreach (Catalog::offers($p) as $sid => $o) {
            $offers[] = ['store' => W::store($sid)['name'], 'logo' => is_file(dirname(__DIR__) . "/assets/logos/stores/$sid.png") ? W::asset("logos/stores/$sid.png") : '', 'price' => $o['price'], 'avail' => $o['avail'], 'seen' => W::ago((int) $o['seen']),
                'url' => rtrim(W::$config['site_url'], '/') . (W::$lang === 'ru' ? '/ru' : '') . W::go($sid, $key) . '?src=tg'];
        }
        return self::item($p) + ['offers' => $offers, 'specs' => W::specs($p), 'kind' => $p['kind']];
    }
}
