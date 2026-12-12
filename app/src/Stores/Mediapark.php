<?php
declare(strict_types=1);

namespace App\Stores;

use App\Fetcher;
use Throwable;

/** mediapark.uz: the smartphone category has a schema.org ItemList with prices; ?page=N is allowed by robots.txt. */
final class Mediapark extends Store
{
    private const URL = 'https://mediapark.uz/products/category/telefony-17/smartfony-40';
    private const MAX_PAGES = 30;

    public function slug(): string
    {
        return 'mediapark';
    }

    public function collect(Fetcher $f, callable $log): array
    {
        $offers = [];
        $total = null;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            try {
                $html = $f->get(self::URL . ($page > 1 ? '?page=' . $page : ''));
            } catch (Throwable $e) {
                $log("page $page: " . $e->getMessage());
                if ($page === 1) {
                    throw $e;
                }
                break;
            }
            $res = self::parseCategory($html);
            $total ??= $res['total'];
            $before = count($offers);
            foreach ($res['offers'] as $o) {
                $offers[$o['external_id']] = $o;
            }
            if (count($offers) === $before || ($total !== null && count($offers) >= $total)) {
                break; // no new items: past the last page
            }
        }
        $log('mediapark: ' . count($offers) . " offers (category says $total)");
        return array_values($offers);
    }

    /** @return array{total:?int, offers:list<array<string,mixed>>} */
    public static function parseCategory(string $html): array
    {
        $offers = [];
        $total = null;
        foreach (self::nodes(self::jsonLd($html), 'ItemList') as $list) {
            $total = isset($list['numberOfItems']) ? (int) $list['numberOfItems'] : $total;
            foreach ($list['itemListElement'] ?? [] as $el) {
                $item = $el['item'] ?? null;
                if (is_array($item) && ($o = self::fromProduct($item))) {
                    $offers[] = $o;
                }
            }
        }
        return ['total' => $total, 'offers' => $offers];
    }
}
