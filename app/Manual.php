<?php
/**
 * Prices entered by hand in /admin/ for stores whose sites block robots (storage/manual.json).
 * They show next to the automatic offers until they are older than MAX_AGE.
 */
declare(strict_types=1);

final class Manual
{
    public const MAX_AGE = 7 * 86400;

    /** Checks an entry from the admin form. @return array|string the clean entry or an error message */
    public static function clean(array $in, array $config, array $products, int $now): array|string
    {
        $store = (string) ($in['store'] ?? '');
        $key = (string) ($in['key'] ?? '');
        $m = $config['manual'][$store] ?? null;
        if (!$m) return 'Выберите магазин.';
        if (!isset($products[$key])) return 'Выберите телефон из списка.';
        $price = (int) preg_replace('~\D~', '', (string) ($in['price'] ?? ''));
        if ($price < 300000 || $price > 100000000) return 'Цена должна быть в сумах, от 300 000 до 100 000 000.';
        $url = trim((string) ($in['url'] ?? ''));
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        if (!preg_match('~^https://~i', $url) || ($host !== $m['host'] && !str_ends_with($host, '.' . $m['host'])) || strlen($url) > 500) {
            return 'Ссылка должна вести на страницу товара на ' . $m['host'] . ' (https://…).';
        }
        return ['store' => $store, 'key' => $key, 'price' => $price, 'url' => $url, 'avail' => !empty($in['avail']), 'at' => $now];
    }

    /** Adds fresh manual entries to the catalog as offers. */
    public static function apply(array $cat, array $entries, int $now): array
    {
        foreach ($entries as $e) {
            if (!isset($cat['products'][$e['key']]) || $now - (int) $e['at'] > self::MAX_AGE) continue;
            $cat['products'][$e['key']]['offers'][$e['store']] = ['price' => (int) $e['price'], 'url' => $e['url'], 'title' => '', 'avail' => (bool) $e['avail'], 'seen' => (int) $e['at'], 'colors' => 1, 'manual' => true];
        }
        return $cat;
    }

    /** Entry id: one price per store and phone. */
    public static function id(string $store, string $key): string { return $store . '|' . $key; }
}
