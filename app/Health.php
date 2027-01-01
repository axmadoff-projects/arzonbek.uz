<?php
declare(strict_types=1);

/** The hourly self-check of the site: prices that look broken, sections that shrank, stores that went quiet, pages that do not open. */
final class Health
{
    /** Mediapark's nightly read on the owner's computer takes six hours, so a shorter limit would cry every night. */
    private const QUIET = 10 * 3600;

    /**
     * @param array<string, array> $cats kind => catalog (as shown on the site)
     * @param array<string, int> $before kind => models at the previous check
     * @return array{problems: list<array{type:string,text:string,key:string}>, counts: array<string,int>}
     */
    public static function data(array $cats, array $stores, array $before, int $now): array
    {
        $bad = []; $counts = []; $seen = [];
        foreach ($cats as $kind => $cat) {
            $counts[$kind] = count($cat['products'] ?? []);
            if (($before[$kind] ?? 0) >= 10 && $counts[$kind] < $before[$kind] * 0.7) $bad[] = ['type' => 'section', 'key' => (string) $kind, 'text' => "Раздел $kind: моделей было {$before[$kind]}, стало {$counts[$kind]}"];
            foreach ($cat['products'] ?? [] as $key => $p) {
                $prices = [];
                foreach ($p['offers'] as $s => $o) {
                    $seen[$s] = max($seen[$s] ?? 0, (int) $o['seen']);
                    if ($o['avail']) $prices[$s] = (int) $o['price'];
                }
                if (count($prices) < 2) continue;
                foreach ($prices as $s => $price) {
                    $others = array_values(array_diff_key($prices, [$s => 1]));
                    sort($others);
                    $mid = $others[intdiv(count($others), 2)];
                    // Either side can be the wrong one, so both stores are named.
                    if ($price * 3 >= $mid) continue;
                    $o = (string) array_search($mid, $prices, true);
                    $bad[] = ['type' => 'price', 'key' => (string) $key, 'text' => trim(($p['name'] ?? $key)) . ': ' . ($stores[$s]['name'] ?? $s) . " $price сум, а " . ($stores[$o]['name'] ?? $o) . " $mid сум"];
                }
            }
        }
        foreach ($seen as $s => $t) if (isset($stores[$s]) && $now - $t > self::QUIET) $bad[] = ['type' => 'store', 'key' => (string) $s, 'text' => ($stores[$s]['name'] ?? $s) . ': цены не приходят ' . intdiv($now - $t, 3600) . ' ч'];
        return ['problems' => $bad, 'counts' => $counts];
    }

    /**
     * @param list<string> $paths
     * @param callable(string): array{0:int,1:string} $get path => [HTTP code, body]
     */
    public static function pages(array $paths, callable $get): array
    {
        $bad = [];
        foreach ($paths as $path) {
            [$code, $body] = $get($path);
            $why = $code !== 200 ? "ответ $code" : (preg_match('~(Fatal error|Warning:|Uncaught )~', $body) ? 'на странице ошибка PHP' : (strlen($body) < 200 ? 'пустая страница' : ''));
            if ($why !== '') $bad[] = ['type' => 'page', 'key' => $path, 'text' => "Страница $path: $why"];
        }
        return $bad;
    }
}
