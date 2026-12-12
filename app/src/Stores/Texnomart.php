<?php
declare(strict_types=1);

namespace App\Stores;

use App\Fetcher;
use Throwable;

/**
 * texnomart.uz: category pages are rendered on the server with a schema.org ItemList (20 items with prices).
 * robots.txt forbids paginated URLs (*page*), so we walk the smartphone brand and series categories instead.
 */
final class Texnomart extends Store
{
    private const BASE = 'https://texnomart.uz';
    private const START = '/ru/katalog/smartfony/';
    private const MAX_PAGES = 220;

    public function slug(): string
    {
        return 'texnomart';
    }

    public function collect(Fetcher $f, callable $log): array
    {
        $queue = [self::START];
        $seen = [self::START => true];
        $offers = [];
        $pages = 0;
        while ($queue && $pages < self::MAX_PAGES) {
            $path = array_shift($queue);
            $pages++;
            try {
                $html = $f->get(self::BASE . $path);
            } catch (Throwable $e) {
                $log("skip $path: " . $e->getMessage());
                continue;
            }
            $page = self::parseCategory($html);
            if (!$page['phones']) {
                continue; // not under "Смартфоны": do not follow its links
            }
            foreach ($page['offers'] as $o) {
                $offers[$o['external_id']] = $o;
            }
            foreach ($page['links'] as $link) {
                if (!isset($seen[$link])) {
                    $seen[$link] = true;
                    $queue[] = $link;
                }
            }
        }
        $log("texnomart: $pages category pages, " . count($offers) . ' offers');
        return array_values($offers);
    }

    /** @return array{phones:bool, offers:list<array<string,mixed>>, links:list<string>} */
    public static function parseCategory(string $html): array
    {
        $blocks = self::jsonLd($html);
        $phones = false;
        foreach (self::nodes($blocks, 'BreadcrumbList') as $bc) {
            foreach ($bc['itemListElement'] ?? [] as $el) {
                if (trim((string) ($el['name'] ?? '')) === 'Смартфоны') {
                    $phones = true;
                }
            }
        }
        $offers = [];
        foreach (self::nodes($blocks, 'ItemList') as $list) {
            foreach ($list['itemListElement'] ?? [] as $el) {
                $item = $el['item'] ?? null;
                if (is_array($item) && ($o = self::fromProduct($item))) {
                    $offers[] = $o;
                }
            }
        }
        preg_match_all('~href="(/ru/katalog/[a-z0-9%-]+/)"~i', $html, $m);
        return ['phones' => $phones, 'offers' => $offers, 'links' => array_values(array_unique($m[1]))];
    }
}
