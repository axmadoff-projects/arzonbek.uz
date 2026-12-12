<?php
declare(strict_types=1);

namespace App\Stores;

use App\Fetcher;
use DOMDocument;
use DOMXPath;
use Throwable;

/**
 * asaxiy.uz: the smartphone category lists 24 cards per page (/page=N); each card carries
 * data-actual-price (the cash price) and the product link. The page's ItemList gives the total count.
 */
final class Asaxiy extends Store
{
    private const URL = 'https://asaxiy.uz/ru/product/telefony-i-gadzhety/telefony/smartfony';
    private const MAX_PAGES = 30;

    public function slug(): string
    {
        return 'asaxiy';
    }

    public function collect(Fetcher $f, callable $log): array
    {
        $offers = [];
        $total = null;
        for ($page = 1; $page <= self::MAX_PAGES; $page++) {
            try {
                $html = $f->get(self::URL . ($page > 1 ? '/page=' . $page : ''));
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
                break;
            }
        }
        $log('asaxiy: ' . count($offers) . " offers (category says $total)");
        return array_values($offers);
    }

    /** @return array{total:?int, offers:list<array<string,mixed>>} */
    public static function parseCategory(string $html): array
    {
        $total = null;
        foreach (self::nodes(self::jsonLd($html), 'ItemList') as $list) {
            $total = isset($list['numberOfItems']) ? (int) $list['numberOfItems'] : $total;
        }
        $doc = new DOMDocument();
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();
        $xp = new DOMXPath($doc);
        $offers = [];
        foreach ($xp->query('//div[contains(concat(" ", normalize-space(@class), " "), " product__item ")]') ?: [] as $card) {
            /** @var \DOMElement $card */
            $link = $xp->query('.//a[contains(@href, "/product/")]', $card)?->item(0);
            if (!$link instanceof \DOMElement) {
                continue;
            }
            $href = $link->getAttribute('href');
            $img = $xp->query('.//img[@alt]', $link)?->item(0);
            $title = $img instanceof \DOMElement ? trim($img->getAttribute('alt')) : trim($link->textContent);
            $idNode = $xp->query('.//*[@data-product-id]', $card)?->item(0);
            $id = $idNode instanceof \DOMElement ? $idNode->getAttribute('data-product-id') : substr(sha1($href), 0, 16);
            $text = mb_strtolower($card->textContent);
            $offers[] = [
                'external_id' => $id,
                'url'         => str_starts_with($href, 'http') ? $href : 'https://asaxiy.uz' . $href,
                'title'       => $title,
                'brand'       => null,
                'price'       => self::price($card->getAttribute('data-actual-price')),
                'in_stock'    => !str_contains($text, 'нет в наличии') && !str_contains($text, 'mavjud emas'),
                'image'       => $img instanceof \DOMElement ? ($img->getAttribute('src') ?: null) : null,
            ];
        }
        return ['total' => $total, 'offers' => $offers];
    }
}
