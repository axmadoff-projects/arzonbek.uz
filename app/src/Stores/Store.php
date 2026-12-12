<?php
declare(strict_types=1);

namespace App\Stores;

use App\Fetcher;

/**
 * One shop. collect() walks the smartphone listings politely and returns offers:
 * list<array{external_id:string, url:string, title:string, brand:?string, price:?int, in_stock:bool, image:?string}>
 */
abstract class Store
{
    abstract public function slug(): string;

    /** @return list<array<string,mixed>> */
    abstract public function collect(Fetcher $f, callable $log): array;

    /** All JSON-LD blocks of a page, decoded. @return list<mixed> */
    public static function jsonLd(string $html): array
    {
        preg_match_all('~<script[^>]*application/ld\+json[^>]*>(.*?)</script>~is', $html, $m);
        $out = [];
        foreach ($m[1] as $raw) {
            $j = json_decode(html_entity_decode(trim($raw), ENT_QUOTES | ENT_HTML5, 'UTF-8'), true);
            if ($j === null) {
                $j = json_decode(trim($raw), true);
            }
            if ($j !== null) {
                $out[] = $j;
            }
        }
        return $out;
    }

    /** Every node of a given @type, searching lists and @graph. @return list<array<string,mixed>> */
    public static function nodes(array $blocks, string $type): array
    {
        $found = [];
        $walk = static function ($n) use (&$walk, &$found, $type): void {
            if (!is_array($n)) {
                return;
            }
            if (($n['@type'] ?? null) === $type) {
                $found[] = $n;
            }
            foreach (['@graph'] as $k) {
                if (isset($n[$k])) {
                    $walk($n[$k]);
                }
            }
            if (array_is_list($n)) {
                foreach ($n as $x) {
                    $walk($x);
                }
            }
        };
        $walk($blocks);
        return $found;
    }

    public static function price(mixed $v): ?int
    {
        if ($v === null || $v === '') {
            return null;
        }
        $n = (int) round((float) preg_replace('~[^\d.]~', '', (string) $v));
        return $n > 0 ? $n : null;
    }

    public static function inStock(mixed $availability): bool
    {
        return !is_string($availability) || !preg_match('~(OutOfStock|SoldOut|Discontinued)~i', $availability);
    }

    /** @param array<string,mixed> $item a schema.org Product */
    protected static function fromProduct(array $item, string $idPrefix = ''): ?array
    {
        $offer = $item['offers'] ?? [];
        if (is_array($offer) && array_is_list($offer)) {
            $offer = $offer[0] ?? [];
        }
        $url = (string) ($item['url'] ?? ($offer['url'] ?? ''));
        $sku = (string) ($item['sku'] ?? '');
        $name = trim((string) ($item['name'] ?? ''));
        if ($url === '' || $name === '' || ($offer['priceCurrency'] ?? 'UZS') !== 'UZS') {
            return null;
        }
        $brand = $item['brand'] ?? null;
        $image = $item['image'] ?? null;
        return [
            'external_id' => $idPrefix . ($sku !== '' ? $sku : substr(sha1($url), 0, 16)),
            'url'         => $url,
            'title'       => $name,
            'brand'       => is_array($brand) ? ($brand['name'] ?? null) : (is_string($brand) ? $brand : null),
            'price'       => self::price($offer['price'] ?? null),
            'in_stock'    => self::inStock($offer['availability'] ?? null),
            'image'       => is_array($image) ? ($image[0] ?? null) : $image,
        ];
    }
}
