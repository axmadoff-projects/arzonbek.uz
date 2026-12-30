<?php
/**
 * Reading store pages: sitemaps, schema.org Product (JSON-LD) and phone model keys.
 * Pure functions, no network: cron/update.php fetches, this parses. Covered by tests/run.php.
 */
declare(strict_types=1);

final class Shop
{
    /** Known phone brands: lower-case name => display name. Order matters for "redmi"/"poco" (sub-brands of Xiaomi). */
    public const BRANDS = [
        'apple' => 'Apple', 'iphone' => 'Apple', 'samsung' => 'Samsung', 'redmi' => 'Redmi', 'poco' => 'Poco', 'xiaomi' => 'Xiaomi',
        'honor' => 'Honor', 'huawei' => 'Huawei', 'vivo' => 'Vivo', 'oppo' => 'Oppo', 'realme' => 'Realme', 'tecno' => 'Tecno',
        'infinix' => 'Infinix', 'itel' => 'Itel', 'nokia' => 'Nokia', 'motorola' => 'Motorola', 'oneplus' => 'OnePlus', 'google' => 'Google',
        'nothing' => 'Nothing', 'zte' => 'ZTE', 'nubia' => 'Nubia', 'meizu' => 'Meizu', 'blackview' => 'Blackview', 'doogee' => 'Doogee',
        'ipad' => 'Apple', 'lenovo' => 'Lenovo', 'teclast' => 'Teclast', 'novey' => 'Novey', 'oukitel' => 'Oukitel', 'alldocube' => 'Alldocube', 'chuwi' => 'Chuwi',
    ];

    /** <loc> entries of a sitemap or a sitemap index. @return array{urls: string[], sitemaps: string[]} */
    public static function parseSitemap(string $xml): array
    {
        $out = ['urls' => [], 'sitemaps' => []];
        $isIndex = stripos($xml, '<sitemapindex') !== false;
        if (preg_match_all('~<loc>\s*(?:<!\[CDATA\[)?\s*(https?://[^<\]\s]+)~i', $xml, $m)) {
            foreach ($m[1] as $u) $out[$isIndex ? 'sitemaps' : 'urls'][] = html_entity_decode(trim($u), ENT_QUOTES | ENT_XML1);
        }
        return $out;
    }

    /**
     * The schema.org Product of a page (JSON-LD), or null.
     * @return array{name:string, brand:?string, price:int, currency:string, avail:bool, image:?string, url:?string, sku:?string}|null
     */
    public static function parseProduct(string $html): ?array
    {
        if (!preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $m)) return null;
        foreach ($m[1] as $json) {
            $data = json_decode(html_entity_decode(trim($json), ENT_QUOTES | ENT_HTML5), true);
            if (!is_array($data)) $data = json_decode(trim($json), true);
            if (!is_array($data)) continue;
            foreach (self::nodes($data) as $n) {
                $type = (array) ($n['@type'] ?? []);
                if (!in_array('Product', $type, true)) continue;
                $offer = $n['offers'] ?? null;
                if (is_array($offer) && array_is_list($offer)) $offer = $offer[0] ?? null;
                if (!is_array($offer)) continue;
                $price = $offer['price'] ?? $offer['lowPrice'] ?? null;
                $price = is_numeric($price) ? (int) round((float) $price) : self::number((string) $price);
                $cur = strtoupper((string) ($offer['priceCurrency'] ?? 'UZS'));
                if ($price <= 0 || !in_array($cur, ['UZS', 'SUM', 'SO‘M', "SO'M"], true)) continue;
                $brand = $n['brand'] ?? null;
                if (is_array($brand)) $brand = $brand['name'] ?? null;
                $img = $n['image'] ?? null;
                if (is_array($img)) $img = is_string($img[0] ?? null) ? $img[0] : ($img['url'] ?? ($img[0]['url'] ?? null));
                $av = (string) ($offer['availability'] ?? 'InStock');
                return [
                    'name' => trim(html_entity_decode((string) ($n['name'] ?? ''), ENT_QUOTES | ENT_HTML5)),
                    'brand' => is_string($brand) && $brand !== '' ? trim($brand) : null,
                    'price' => $price,
                    'currency' => 'UZS',
                    'avail' => !preg_match('~OutOfStock|SoldOut|Discontinued~i', $av),
                    'image' => is_string($img) && preg_match('~^https?://~', $img) ? $img : null,
                    'url' => is_string($offer['url'] ?? $n['url'] ?? null) ? ($offer['url'] ?? $n['url']) : null,
                    'sku' => isset($n['sku']) ? (string) $n['sku'] : null,
                ];
            }
        }
        return null;
    }

    /**
     * Products of a category page: schema.org ItemList with Product items (JSON-LD).
     * @return list<array{name:string, category:string, sku:string, url:string, price:int, avail:bool, image:?string}>
     */
    public static function parseItemList(string $html): array
    {
        $out = [];
        if (!preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $m)) return [];
        foreach ($m[1] as $json) {
            $data = json_decode(trim($json), true);
            if (!is_array($data)) continue;
            foreach (self::nodes($data) as $n) {
                if (!in_array('ItemList', (array) ($n['@type'] ?? []), true) || !is_array($n['itemListElement'] ?? null)) continue;
                foreach ($n['itemListElement'] as $el) {
                    $it = is_array($el['item'] ?? null) ? $el['item'] : $el;
                    if (strcasecmp((string) ($it['@type'] ?? ''), 'Product') !== 0) continue;
                    $of = $it['offers'] ?? [];
                    if (is_array($of) && array_is_list($of)) $of = $of[0] ?? [];
                    $price = $of['price'] ?? null;
                    $price = is_numeric($price) ? (int) round((float) $price) : self::number((string) $price);
                    $url = (string) ($it['url'] ?? $of['url'] ?? '');
                    if ($price <= 0 || !preg_match('~^https://~', $url) || strtoupper((string) ($of['priceCurrency'] ?? 'UZS')) !== 'UZS') continue;
                    $img = $it['image'] ?? null;
                    if (is_array($img)) $img = $img[0] ?? null;
                    $out[] = [
                        'name' => trim(preg_replace('~\s+~u', ' ', html_entity_decode((string) ($it['name'] ?? ''), ENT_QUOTES | ENT_HTML5))),
                        'category' => (string) ($it['category'] ?? ''),
                        'sku' => (string) ($it['sku'] ?? ''),
                        'url' => $url,
                        'price' => $price,
                        'avail' => !preg_match('~OutOfStock|SoldOut|Discontinued~i', (string) ($of['availability'] ?? '')),
                        'image' => is_string($img) && preg_match('~^https://~', $img) ? $img : null,
                    ];
                }
            }
        }
        return $out;
    }

    /**
     * Product cards of an Alif Shop listing page (server-rendered Nuxt HTML, no ItemList there).
     * Price is the full price (not the monthly instalment), title is the full product name.
     * @return list<array{name:string, category:string, sku:string, url:string, price:int, avail:bool, image:?string}>
     */
    public static function parseCards(string $html, string $base): array
    {
        $out = [];
        if (!preg_match_all('~<a href="(/(?:ru/)?moderated-offer/[a-z0-9-]{3,200})"(.*?)</figure>~s', $html, $m, PREG_SET_ORDER)) return [];
        $seen = [];
        foreach ($m as [, $href, $b]) {
            if (isset($seen[$href])) continue;
            $seen[$href] = true;
            if (!preg_match('~line-clamp-2[^>]*>([^<]{5,300})<~', $b, $t)) continue;
            if (!preg_match('~text-light-basic-500 whitespace-nowrap">\s*([\d\s\x{00A0}]{5,})~u', $b, $p)) continue;
            $img = preg_match('~<img[^>]+src="(https://[^"]+)"~', $b, $i) ? html_entity_decode($i[1]) : null;
            $month = preg_match('~>\s*([\d][\d\s\x{00A0}]{2,}?)\s*сум/мес~u', $b, $mo) ? self::number($mo[1]) : 0;
            $out[] = [
                'name' => trim(preg_replace('~\s+~u', ' ', html_entity_decode($t[1], ENT_QUOTES | ENT_HTML5))),
                'category' => '',
                'sku' => (string) (preg_match('~-(\d{6,})$~', $href, $id) ? $id[1] : ''),
                'url' => rtrim($base, '/') . $href,
                'price' => self::number($p[1]),
                'avail' => true, // the listing shows only offers that can be ordered
                'image' => $img,
                'month' => $month,
            ];
        }
        return $out;
    }

    /**
     * Product cards of an Idea.uz listing page (Next.js HTML). The card has the title link, the instalment line
     * ("482 000 сум х 6 мес.") and the full price ("2 449 000 сум"); a crossed-out old price can also be there,
     * so the lowest full price is the current one.
     * @return list<array{name:string, category:string, sku:string, url:string, price:int, avail:bool, image:?string}>
     */
    public static function parseIdea(string $html, string $base): array
    {
        $out = [];
        // Same card layout on Idea, Diskont and Katta Chegirma: title link, then the prices.
        if (!preg_match_all('~<a[^>]+href="(/(?:ru/|uz/)?product/(?:(\d+)-)?[a-z0-9-]{3,200}/?)"[^>]*>\s*([^<]{5,300}?)\s*</a>~u', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return [];
        foreach ($m as $i => $mm) {
            $from = $mm[0][1] + strlen($mm[0][0]);
            $to = isset($m[$i + 1]) ? $m[$i + 1][0][1] : min(strlen($html), $from + 6000);
            $card = substr($html, $from, max(0, min($to, $from + 6000) - $from));
            $card = (string) preg_replace('~<!--.*?-->~s', '', $card);
            $prices = []; $months = [];
            if (preg_match_all('~>\s*(?:от\s*)?([\d][\d\s\x{00A0}]{4,}?)\s*(?:<[^>]+>\s*)*[cс]ум\s*(х|x|/\s*мес|в\s*мес)?~u', $card, $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) if (empty($p[2])) $prices[] = self::number($p[1]); else $months[] = self::number($p[1]);
            }
            $prices = array_filter($prices, fn($v) => $v > 0);
            if (!$prices) continue;
            // Image: the product photo sits before the title link, inside the same card.
            // Look back to the previous card's title (photos can sit far above the title, e.g. 7 KB on Katta Chegirma).
            $prevEnd = $i > 0 ? $m[$i - 1][0][1] + strlen($m[$i - 1][0][0]) : 0;
            $start = max($prevEnd, $mm[0][1] - 12000);
            $before = substr($html, $start, $mm[0][1] - $start);
            $img = null;
            if (preg_match_all('~url=(https%3A%2F%2Fapi\.[a-z]+\.uz%2F[^&"]+)~', $before, $im)) $img = rawurldecode(end($im[1]));
            // Site's own image proxy with a relative path (Katta Chegirma): keep the proxy URL, the raw path redirects.
            elseif (preg_match_all('~src="(/api/img\?url=%2F[^"]+)"~', $before, $im)) $img = rtrim($base, '/') . html_entity_decode(end($im[1]), ENT_QUOTES | ENT_HTML5);
            $out[] = [
                'name' => trim(preg_replace('~\s+~u', ' ', html_entity_decode($mm[3][0], ENT_QUOTES | ENT_HTML5))),
                'category' => '',
                'sku' => (string) ($mm[2][0] ?? ''),
                'url' => rtrim($base, '/') . $mm[1][0],
                'price' => min($prices),
                'avail' => !preg_match('~Нет в наличии|Mavjud emas|Sotuvda yo~u', $card),
                'image' => $img,
                'month' => $months ? min($months) : 0,
            ];
        }
        return $out;
    }

    /**
     * Product cards of a Radius.uz listing page (Next.js HTML): photo, stock line, title link, then the
     * instalment ("180 000 сум/мес") and the full price ("1 599 000 сум", sometimes with an old price too).
     * @return list<array{name:string, category:string, sku:string, url:string, price:int, avail:bool, image:?string}>
     */
    public static function parseRadius(string $html, string $base): array
    {
        $out = [];
        if (!preg_match_all('~<a[^>]+href="(/(?:ru/)?product/(\d+)-[a-z0-9-]{3,200})"[^>]*><p[^>]*>([^<]{5,300})</p></a>~u', $html, $m, PREG_SET_ORDER | PREG_OFFSET_CAPTURE)) return [];
        foreach ($m as $i => $mm) {
            $from = $mm[0][1] + strlen($mm[0][0]);
            $to = min(isset($m[$i + 1]) ? $m[$i + 1][0][1] : strlen($html), $from + 5000);
            $card = (string) preg_replace('~<!--.*?-->~s', '', substr($html, $from, max(0, $to - $from)));
            $prices = []; $months = [];
            if (preg_match_all('~>\s*([\d][\d\s\x{00A0}]{4,})\s*(?:</span>\s*<span[^>]*>\s*)?[cс]ум(/мес)?~u', $card, $pm, PREG_SET_ORDER)) {
                foreach ($pm as $p) if (empty($p[2])) $prices[] = self::number($p[1]); else $months[] = self::number($p[1]);
            }
            $prices = array_filter($prices, fn($v) => $v > 0);
            if (!$prices) continue;
            $before = substr($html, max(0, $mm[0][1] - 5000), min(5000, $mm[0][1]));
            $img = preg_match_all('~url=(https%3A%2F%2Fnew\.api\.radius\.uz%2F[^&"]+)~', $before, $im) ? rawurldecode(end($im[1])) : null;
            $tail = substr($before, -1500);
            $out[] = [
                'name' => trim(preg_replace('~\s+~u', ' ', html_entity_decode($mm[3][0], ENT_QUOTES | ENT_HTML5))),
                'category' => '',
                'sku' => $mm[2][0],
                'url' => rtrim($base, '/') . $mm[1][0],
                'price' => min($prices),
                'avail' => !preg_match('~Нет в наличии|Mavjud emas|Под заказ~u', $tail),
                'image' => $img,
                'month' => $months ? min($months) : 0,
            ];
        }
        return $out;
    }

    /**
     * Listing page with schema.org ItemList (JSON-LD). Like parseItemList, plus lists whose products carry no URL
     * (iSpace): the URL is found in the page's other ItemList of links by the product name.
     */
    public static function parseLd(string $html, string $base): array
    {
        $out = self::parseItemList($html);
        if (!preg_match_all('~<script[^>]+type=["\']application/ld\+json["\'][^>]*>(.*?)</script>~is', $html, $m)) return $out;
        $links = []; $bare = [];
        foreach ($m[1] as $json) {
            $data = json_decode(trim($json), true);
            if (!is_array($data)) continue;
            foreach (self::nodes($data) as $n) {
                if (!in_array('ItemList', (array) ($n['@type'] ?? []), true) || !is_array($n['itemListElement'] ?? null)) continue;
                foreach ($n['itemListElement'] as $el) {
                    if (is_string($el['url'] ?? null) && !isset($el['item'])) { $links[] = $el['url']; continue; }
                    $it = $el['item'] ?? null;
                    if (is_array($it) && empty($it['url']) && strcasecmp((string) ($it['@type'] ?? ''), 'Product') === 0) $bare[] = $it;
                }
            }
        }
        foreach ($bare as $it) {
            $of = $it['offers'] ?? [];
            if (is_array($of) && array_is_list($of)) $of = $of[0] ?? [];
            $price = is_numeric($of['price'] ?? null) ? (int) round((float) $of['price']) : 0;
            $name = trim((string) ($it['name'] ?? ''));
            if ($price <= 0 || $name === '') continue;
            $slug = trim(preg_replace('~[^a-z0-9]+~', '-', strtolower(strtr($name, ['ГБ' => 'gb', 'ТБ' => 'tb', 'гб' => 'gb']))), '-');
            $url = null;
            foreach ($links as $l) if (str_contains((string) parse_url($l, PHP_URL_PATH), $slug)) { $url = $l; break; }
            if (!$url || !str_starts_with($url, rtrim($base, '/') . '/')) continue;
            $out[] = ['name' => $name, 'category' => '', 'sku' => '', 'url' => $url, 'price' => $price,
                'avail' => !preg_match('~OutOfStock|SoldOut|Discontinued~i', (string) ($of['availability'] ?? '')), 'image' => null];
        }
        return $out;
    }

    /** Product cards of an OpenShop listing page: link, <h3> title, price in so'm, then the monthly "Oyiga" line. */
    public static function parseOpenshop(string $html, string $base): array
    {
        $out = [];
        if (!preg_match_all('~<a href="(/shop/product/(\d+)-[a-z0-9-]{3,200})(?:\?[^"]*)?"(.*?)</a>~s', $html, $m, PREG_SET_ORDER)) return [];
        foreach ($m as [, $href, $id, $card]) {
            if (!preg_match('~<h3[^>]*>([^<]{5,300})</h3>~u', $card, $t)) continue;
            $card = (string) preg_replace('~<!--.*?-->~s', '', $card);
            $parts = preg_split('~Oyiga|В месяц|в месяц~u', $card, 2);
            $main = $parts[0];
            $month = isset($parts[1]) && preg_match('~>\s*([\d][\d\s\x{00A0}]{2,}?)\s*<~u', $parts[1], $mo) ? self::number($mo[1]) : 0;
            $prices = [];
            if (preg_match_all('~>\s*([\d][\d\s\x{00A0}]{4,}?)\s*(?:so&#x27;m|so\'m|сум)~u', $main, $pm)) foreach ($pm[1] as $p) $prices[] = self::number($p);
            $prices = array_filter($prices, fn($v) => $v > 0);
            if (!$prices) continue;
            $img = preg_match('~<img[^>]+alt="' . preg_quote(trim($t[1]), '~') . '"[^>]+src="(https://asset\.openshop\.uz/[^"]+)"~u', $card, $im) ? $im[1] : null;
            $out[] = [
                'name' => trim(preg_replace('~\s+~u', ' ', html_entity_decode($t[1], ENT_QUOTES | ENT_HTML5))),
                'category' => '', 'sku' => $id, 'url' => rtrim($base, '/') . $href, 'price' => min($prices),
                'avail' => !preg_match('~Sotuvda yo|Mavjud emas|Нет в наличии~u', $card), 'image' => $img, 'month' => $month,
            ];
        }
        return $out;
    }

    /**
     * Shopify product list (/products.json), prices in so'm. One offer per in-stock variant, with its memory and
     * watch size in the name. eSIM-only versions are left out when a SIM-card version of the product exists
     * (they are cheaper and other stores do not sell them).
     */
    public static function parseShopify(string $json, string $base): array
    {
        $out = [];
        foreach (json_decode($json, true)['products'] ?? throw new RuntimeException('shopify: no products') as $p) {
            $variants = array_filter($p['variants'] ?? [], fn($v) => !empty($v['available']));
            $sim = array_filter($variants, fn($v) => !preg_match('~(^|/ )eSIM($| /)~i', $v['title']));
            foreach ($sim ?: $variants as $v) {
                $gb = []; $extra = '';
                foreach (explode(' / ', $v['title']) as $part) {
                    if (preg_match('~^(\d+)\s*(GB|TB)$~i', trim($part), $m)) $gb[] = (int) $m[1] * (strtoupper($m[2]) === 'TB' ? 1024 : 1);
                    elseif (preg_match('~^(\d{2})\s*MM$~i', trim($part), $m)) $extra .= " {$m[1]}mm";
                    elseif (stripos($part, 'cellular') !== false) $extra .= ' Cellular';
                }
                sort($gb);
                if ($gb) $extra = ' ' . (count($gb) > 1 ? $gb[0] . '/' : '') . end($gb) . 'GB' . $extra;
                $out[] = [
                    'name' => trim($p['title'] . $extra), 'category' => '', 'sku' => (string) $v['id'],
                    'url' => rtrim($base, '/') . '/products/' . rawurlencode($p['handle']) . '?variant=' . (int) $v['id'],
                    'price' => (int) (float) $v['price'], 'avail' => true,
                    'image' => $v['featured_image']['src'] ?? $p['images'][0]['src'] ?? null,
                ];
            }
        }
        return $out;
    }

    /**
     * A store's own JSON feed (format from our spec: shop, generated_at, items[]).
     * Keeps only items whose links point to the store's own site ($base).
     */
    public static function parseFeed(string $json, string $base): array
    {
        $d = json_decode($json, true);
        if (!is_array($d) || !isset($d['items']) || !is_array($d['items'])) throw new RuntimeException('feed: no items');
        $host = (string) parse_url($base, PHP_URL_HOST);
        $own = fn($u) => is_string($u) && preg_match('~^https://(?:www\.)?' . preg_quote($host, '~') . '/~', $u);
        $out = [];
        foreach ($d['items'] as $it) {
            if (!is_array($it) || !is_string($it['name'] ?? null) || !is_numeric($it['price'] ?? null)) continue;
            $url = $it['url_ru'] ?? $it['url'] ?? null;
            if (!$own($url)) continue;
            $name = trim(preg_replace('~\s+~u', ' ', $it['name']));
            // Memory from the feed fields when the name does not say it.
            if (!preg_match('~\d\s*(gb|гб|tb|тб)~iu', $name) && !empty($it['storage_gb'])) {
                // Before the colour ("iPhone 16, Black"), where the memory usually stands.
                $mem = ' ' . (!empty($it['ram_gb']) ? (int) $it['ram_gb'] . '/' : '') . (int) $it['storage_gb'] . 'GB';
                $name = str_contains($name, ',') ? (string) preg_replace('~,~u', $mem . ',', $name, 1) : $name . $mem;
            }
            $month = 0;
            foreach ((array) ($it['installment'] ?? []) as $plan) {
                $m = (int) ($plan['monthly'] ?? 0);
                if ($m > 0 && (!$month || $m < $month)) $month = $m;
            }
            $img = $it['image'] ?? null;
            $out[] = [
                'name' => mb_substr($name, 0, 300), 'category' => '', 'sku' => (string) ($it['id'] ?? ''), 'url' => $url,
                'price' => (int) $it['price'], 'avail' => ($it['available'] ?? true) === true,
                'image' => is_string($img) && str_starts_with($img, 'https://') ? $img : null, 'month' => $month,
            ];
        }
        return $out;
    }

    /** All objects of a JSON-LD document (top level, lists, @graph). */
    private static function nodes(array $d): array
    {
        if (array_is_list($d)) return array_merge(...array_map(fn($x) => is_array($x) ? self::nodes($x) : [], $d ?: [[]]));
        $out = [$d];
        if (isset($d['@graph']) && is_array($d['@graph'])) $out = array_merge($out, self::nodes($d['@graph']));
        return $out;
    }

    /** Resizes an image (any GD format) to fit $max px on a white background and saves WebP. */
    public static function thumb(string $bin, string $file, int $max): bool
    {
        // Size first: a tiny file can unpack into gigabytes.
        $dim = @getimagesizefromstring($bin);
        if (!$dim || $dim[0] > 6000 || $dim[1] > 6000) return false;
        $src = @imagecreatefromstring($bin);
        if (!$src) return false;
        $w = imagesx($src); $h = imagesy($src);
        $k = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $k)); $nh = max(1, (int) round($h * $k));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        $tmp = $file . '.' . getmypid() . '.tmp';
        $ok = imagewebp($dst, $tmp, 82) && rename($tmp, $file);
        if (!$ok) @unlink($tmp);
        return $ok;
    }

    /** "12 990 000 so‘m" -> 12990000. */
    public static function number(string $s): int
    {
        $d = preg_replace('~[^\d]~', '', $s);
        return $d === '' ? 0 : (int) $d;
    }

    /**
     * Phone model from a store title: same phone in different stores gets the same key.
     * "Smartfon Samsung Galaxy S25 12/256GB Navy" -> key samsung-galaxy-s25-256, model "Galaxy S25", rom 256, ram 12.
     * @return array{key:string, brand:string, model:string, name:string, rom:int, ram:?int}|null  null when it is not a phone we can identify.
     */
    /**
     * Tablet model from a store title, same shape as phoneKey ("Планшет Samsung Galaxy Tab A11 8/128GB Wi-Fi" -> Galaxy Tab A11 128 GB).
     * Cellular versions are their own model (they cost more); a chip in brackets stays part of the name (iPad Air 11 (M3)).
     */
    public static function tabletKey(string $title, ?string $brandHint = null): ?array
    {
        $t = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        if (preg_match('~(chexol|g‘ilof|gʻilof|g\'ilof|чехол|стекло|plyonka|пленк|klaviatura|клавиатур|stilus|стилус|pencil|zaryad|заряд|кабель|держател|подставк|детск|bolalar|kids)~u', $t)) return null;
        if (!preg_match('~(planshet|планшет|ipad|\btab\b|\bpad\b|tab\s?[a-z]?\d|pad\s?\d|matepad|mediapad)~u', $t)) return null;
        $cell = (bool) preg_match('~(cellular|\blte\b|\b4g\b|\b5g\b|sim\b|\bsm-[xtp]\d{2}[56])~u', $t); // Samsung codes ending in 5/6 (SM-X526B) are cellular
        $t = (string) preg_replace('~\((m\d|a\d{2})\)~u', ' $1 ', $t);
        $t = (string) preg_replace(['~\b(\d{1,2})\s*\+\s*(\d{2,4})\b~u', '~\bsamsung\s+tab\b~u', '~\bipad\s+(?:11|10\.9)\s+a16\b~u', '~\ba[23]\d{3}\b~u', '~\b\d{1,2}(?:[.,]\d)?\s*(?:inch|дюйм\S*|"|″|\'\')~u', '~\bwi-?fii?\b~u'], ['$1/$2', 'samsung galaxy tab', 'ipad a16', ' ', ' ', ' '], $t);
        $t = (string) preg_replace('~^\s*(planshet|планшет|планшетный компьютер)\s+~u', '', $t);
        $t = (string) preg_replace('~\b(wi-?fi|cellular|wifi\s?\+\s?cellular)\b~u', ' ', $t);
        $k = self::phoneKey($t, $brandHint, true, (string) preg_replace('~[()]~', ' ', $title));
        if ($k === null) return null;
        if ($cell) {
            $k['model'] .= ' LTE'; $k['name'] .= ' LTE';
            $k['key'] = (string) preg_replace($k['ram'] && $k['brand'] !== 'Apple' ? '~-(\d+-\d+)$~' : '~-(\d+)$~', '-lte-$1', $k['key']);
        }
        return $k;
    }

    public static function phoneKey(string $title, ?string $brandHint = null, bool $tablet = false, ?string $spelling = null): ?array
    {
        $t = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        $t = strtr($t, ['гб' => 'gb', 'тб' => 'tb', 'гбайт' => 'gb', '”' => '"', '″' => '"']);
        // Cyrillic look-alike letters inside model codes ("POCO С95" typed with a Cyrillic С).
        $t = (string) preg_replace_callback('~[a-zа-я]*\d[a-zа-я\d]*~u', fn($w) => strtr($w[0], ['а' => 'a', 'с' => 'c', 'е' => 'e', 'о' => 'o', 'р' => 'p', 'х' => 'x', 'к' => 'k', 'м' => 'm', 'т' => 't', 'в' => 'b', 'н' => 'h']), $t);
        $t = preg_replace(['~\+(?=\s|$)~u', '~\+~u'], [' plus', ' '], $t); // "Pro+" is its own model: Pro Plus
        $t = preg_replace('~\([^)]*\)|\[[^\]]*\]~u', ' ', $t);
        // Accessories and other things that only mention a phone.
        if (preg_match($tablet ? '~(наушник|quloqchin|soat|часы|ноутбук|noutbuk|watch|buds|airpods)~u' : '~(chexol|g‘ilof|gʻilof|g\'ilof|чехол|стекло|plyonka|пленк|zaryad|заряд|кабель|kabel|наушник|quloqchin|soat|часы|planshet|планшет|ноутбук|noutbuk|watch|buds|tab\s|pad\s|airpods)~u', $t)) return null;
        $t = preg_replace('~^(smartfon|smartfoni|смартфон|mobil telefon|мобильный телефон|telefon|телефон)\s+~u', '', trim($t));

        $rom = null; $ram = null;
        if (preg_match('~(\d{1,2})\s*(?:gb)?\s*/\s*(\d{2,4}|1)\s*(gb|tb)?~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $ram = (int) $m[1][0]; $rom = (int) $m[2][0] * (($m[3][0] ?? '') === 'tb' || $m[2][0] === '1' ? 1024 : 1);
            $cut = $m[0][1];
        } elseif (preg_match('~(\d{2,4}|1|2)\s*(gb|tb)~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $rom = (int) $m[1][0] * ($m[2][0] === 'tb' ? 1024 : 1);
            $cut = $m[0][1];
        } else {
            return null; // without storage we cannot tell variants apart
        }
        if ($rom < 16 || $rom > 2048 || ($ram !== null && ($ram < 1 || $ram > 24))) return null;

        $name = substr($t, 0, $cut);
        // "Xiaomi 18 Pro, Galaxy Blue, 12/512 GB": the model is the part before the first comma.
        if (str_contains($name, ',')) $name = substr($name, 0, (int) strpos($name, ','));
        $name = trim(preg_replace('~\s+~u', ' ', $name));
        $name = preg_replace('~\b(dual sim|dualsim|2 sim|nfc|lte|4g|5g|global|eac|ru|uz|version|versiya)\b~u', ' ', $name);
        // Manufacturer part numbers ("GAS-L09", "SM-S948BZKBSOZ", "2609FRA74G") are not part of the model name.
        $name = preg_replace(['~(^|\s)(?=\S*\d)(?=\S*[a-z])[a-z0-9]+(?:-[a-z0-9]+)+(?=\s|$)~u', '~(^|\s)(?=\S*\d)(?=\S*[a-z])[a-z0-9]{8,}(?=\s|$)~u'], ' ', $name);
        $name = trim(preg_replace('~[\s,/-]+$~u', '', preg_replace('~\s+~u', ' ', $name)));

        $brand = null;
        foreach (array_keys(self::BRANDS) as $b) {
            if (preg_match('~(^|\s)' . preg_quote($b, '~') . '(\s|$)~u', $name)) { $brand = self::BRANDS[$b]; break; }
        }
        if ($brand === null && $brandHint !== null) $brand = self::BRANDS[mb_strtolower(trim($brandHint))] ?? null;
        if ($brand === null) return null;

        // Model: drop brand words, keep the rest ("Redmi Note 14 Pro", "Galaxy S25", "iPhone 16 Pro Max").
        $model = preg_replace('~(^|\s)(apple|samsung|xiaomi)(?=\s|$)~u', ' ', $name);
        if ($brand !== 'Redmi' && $brand !== 'Poco') $model = preg_replace('~(^|\s)' . preg_quote(mb_strtolower($brand), '~') . '(?=\s|$)~u', ' ', $model);
        $model = trim(preg_replace('~\s+~u', ' ', $model));
        if ($model === '' || !preg_match('~[a-z0-9]~u', $model)) return null;
        if (!preg_match('~\d~u', $model) && mb_strlen($model) < 3) return null;
        $model = self::prettyModel($model, $spelling ?? $title);

        $full = str_starts_with(strtolower($model), strtolower($brand)) ? $model : $brand . ' ' . $model;
        // Android memory versions differ in price (6/128 is not 4/128), so RAM is part of the model; Apple sells one RAM per model and most stores omit it.
        $slug = trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($full . ' ' . ($ram && $brand !== 'Apple' ? $ram . ' ' : '') . $rom)), '-');
        if (strlen($slug) > 80) return null;
        return ['key' => $slug, 'brand' => $brand, 'model' => $model, 'name' => $full, 'rom' => $rom, 'ram' => $ram];
    }

    /** TV brands: lower-case spelling in store titles => our spelling. */
    public const TV_BRANDS = ['samsung' => 'Samsung', 'lg' => 'LG', 'sony' => 'Sony', 'tcl' => 'TCL', 'hisense' => 'Hisense', 'xiaomi' => 'Xiaomi', 'mi' => 'Xiaomi',
        'artel' => 'Artel', 'premier' => 'Premier', 'shivaki' => 'Shivaki', 'avalon' => 'Avalon', 'bq' => 'BQ', 'ferre' => 'Ferre', 'ssmart' => 'Ssmart', 'sonor' => 'Sonor',
        'konnen' => 'Konnen', 'loretto' => 'Loretto', 'ziffler' => 'Ziffler', 'haier' => 'Haier', 'philips' => 'Philips', 'skyworth' => 'Skyworth', 'gazer' => 'Gazer',
        'avangard' => 'Avangard', 'toshiba' => 'Toshiba', 'panasonic' => 'Panasonic', 'sharp' => 'Sharp', 'hofmann' => 'Hofmann', 'moonx' => 'MoonX', 'yasin' => 'Yasin',
        'roison' => 'Roison', 'immer' => 'Immer', 'vesta' => 'Vesta', 'akai' => 'Akai', 'thomson' => 'Thomson', 'kivi' => 'KIVI', 'hyundai' => 'Hyundai', 'polar' => 'Polar',
        'huawei' => 'Huawei', 'realme' => 'Realme', 'volto' => 'Volto', 'matin' => 'Matin', 'guarante' => 'Guarante', 'berg' => 'Berg', 'vityaz' => 'Vityaz', 'blackton' => 'Blackton'];

    /**
     * TV model from a store title: brand + the manufacturer's model code, which already holds the screen size.
     * "Телевизор Samsung UE55DU7100UXUZ" -> key samsung-ue55du7100, model "UEDU7100" (the series, for other sizes), rom 55 (inches).
     * Titles without a model code ("Телевизор 85 TV webOS") are skipped: we cannot match them across stores.
     */
    public static function tvKey(string $title): ?array
    {
        $t = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        if (preg_match('~кронштейн|пульт|приставк|антенн|тюнер|подставк|креплени|кабел|чехол|пленк|plyonka|kronshteyn|pult|antenna~u', $t)) return null;
        $t = strtr($t, ['ö' => 'o', 'ü' => 'u', '”' => '"', '″' => '"', '«' => ' ', '»' => ' ']);
        $t = (string) preg_replace('~\([^)]*\)~u', ' ', $t);
        $t = (string) preg_replace('~^\s*(телевизор|televizor|smart tv|тв)\s+~u', '', $t);
        $brand = null; $after = '';
        foreach (preg_split('~[\s,]+~u', $t) as $i => $w) {
            if ($brand === null) { if (isset(self::TV_BRANDS[$w])) $brand = self::TV_BRANDS[$w]; continue; }
            $after .= ' ' . $w;
        }
        if ($brand === null) return null;
        // The first token with both letters and digits is the model code ("43snr/100sv" -> 43snr100sv).
        $code = null;
        foreach (preg_split('~\s+~u', trim($after)) as $w) {
            $c = (string) preg_replace('~[^a-z0-9]~', '', str_replace('/', '', $w));
            if (strlen($c) < 5 || !preg_match('~\d~', $c) || !preg_match('~[a-z]~', $c)) continue;
            if (preg_match('~^\d+(smart|led|tv|uhd|hd|qled|oled|k|dyuym)$~', $c)) continue;
            $code = $c; break;
        }
        if ($code === null) return null;
        if ($brand === 'Artel' && preg_match('~^\d{2}[a-z]~', $code)) $code = 'a' . $code; // "50PUCH010" = "A50PUCH010"
        if ($brand === 'Samsung') $code = (string) preg_replace('~ux[a-z]{2}$~', '', $code); // regional suffix: UE55DU7100UXUZ = UE55DU7100
        $size = null;
        if (preg_match('~^[a-z]{0,4}(\d{2,3})(?=[a-z])~', $code, $m) && (int) $m[1] >= 19 && (int) $m[1] <= 115) $size = (int) $m[1];
        elseif (preg_match('~(\d{2,3})\s*("|дюйм|dyuym|inch)~u', $t, $m) && (int) $m[1] >= 19 && (int) $m[1] <= 115) $size = (int) $m[1];
        if ($size === null) return null;
        $series = strtoupper((string) preg_replace('~^([a-z]{0,4})' . $size . '~', '$1', $code, 1));
        $name = $brand . ' ' . strtoupper($code);
        return ['key' => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($brand . ' ' . $code)), '-'), 'brand' => $brand, 'model' => $series, 'name' => $name, 'rom' => $size, 'ram' => null];
    }

    /** Appliance brands (ACs, washers, fridges) on top of the TV list. */
    public const HOME_BRANDS = ['aux' => 'AUX', 'arg' => 'ARG', 'arctic' => 'Arctic', 'ava' => 'AVA', 'beko' => 'Beko', 'sitronic' => 'Sitronic', 'midea' => 'Midea', 'gree' => 'Gree',
        'goodwell' => 'Goodwell', 'bosch' => 'Bosch', 'indesit' => 'Indesit', 'ariston' => 'Ariston', 'hotpoint' => 'Hotpoint', 'electrolux' => 'Electrolux', 'candy' => 'Candy',
        'atlant' => 'Atlant', 'vestel' => 'Vestel', 'whirlpool' => 'Whirlpool', 'zanussi' => 'Zanussi', 'gorenje' => 'Gorenje', 'liebherr' => 'Liebherr', 'welkin' => 'Welkin',
        'huamei' => 'Huamei', 'biryusa' => 'Biryusa', 'бирюса' => 'Biryusa', 'атлант' => 'Atlant', 'hoffmann' => 'Hofmann', 'cooper&hunter' => 'Cooper&Hunter', 'royal' => 'Royal Clima',
        'ballu' => 'Ballu', 'dauscher' => 'Dauscher', 'grand' => 'Grand', 'kraft' => 'Kraft', 'hyundai' => 'Hyundai', 'daewoo' => 'Daewoo', 'mabe' => 'Mabe', 'evvo' => 'Evvo', 'aufit' => 'Aufit', 'tcl' => 'TCL', 'centek' => 'Centek', 'almacom' => 'Almacom', 'kleo' => 'Kleo', 'vita' => 'Vita', 'vitech' => 'Vitech', 'hansa' => 'Hansa', 'volna' => 'Volna', 'toshiba' => 'Toshiba',
        // vacuums, kitchen
        'tefal' => 'Tefal', 'rowenta' => 'Rowenta', 'karcher' => 'Karcher', 'dyson' => 'Dyson', 'dreame' => 'Dreame', 'roborock' => 'Roborock', 'polaris' => 'Polaris', 'vitek' => 'Vitek', 'thomas' => 'Thomas', 'kitfort' => 'Kitfort', 'deerma' => 'Deerma', 'sencor' => 'Sencor', 'moulinex' => 'Moulinex', 'braun' => 'Braun',
        'gefest' => 'Gefest', 'thermex' => 'Thermex', 'garanterm' => 'Garanterm', 'edisson' => 'Edisson', 'termex' => 'Thermex', 'zass' => 'Zass', 'neos' => 'Neos', 'smeg' => 'Smeg', 'siemens' => 'Siemens', 'miele' => 'Miele', 'weissgauff' => 'Weissgauff', 'maunfeld' => 'Maunfeld', 'korting' => 'Korting', 'kuppersberg' => 'Kuppersberg',
        'aoc' => 'AOC', 'asus' => 'ASUS', 'acer' => 'Acer', 'dell' => 'Dell', 'hp' => 'HP', 'msi' => 'MSI', 'benq' => 'BenQ', 'viewsonic' => 'ViewSonic', 'lenovo' => 'Lenovo', 'gigabyte' => 'Gigabyte', 'philips' => 'Philips', 'panasonic' => 'Panasonic', 'scarlett' => 'Scarlett', 'redmond' => 'Redmond', 'ardesto' => 'Ardesto', 'remington' => 'Remington', 'babyliss' => 'BaByliss', 'kenwood' => 'Kenwood', 'delonghi' => 'DeLonghi', 'de\'longhi' => 'DeLonghi', 'timberk' => 'Timberk', 'xiaomi' => 'Xiaomi', 'mi' => 'Xiaomi', 'galanz' => 'Galanz', 'ferre' => 'Ferre', 'zigmund' => 'Zigmund', 'ufesa' => 'Ufesa', 'starwind' => 'Starwind', 'energy' => 'Energy', 'maxwell' => 'Maxwell', 'first' => 'First', 'beurer' => 'Beurer', 'rozia' => 'Rozia', 'kelli' => 'Kelli', 'sokany' => 'Sokany', 'dsp' => 'DSP', 'enchen' => 'Enchen', 'xiaomi-mijia' => 'Xiaomi', 'russell' => 'Russell Hobbs', 'bork' => 'Bork', 'endever' => 'Endever', 'ariete' => 'Ariete', 'iiyama' => 'Iiyama', 'redmi' => 'Xiaomi',
        // computer goods, tools, car, sewing
        'logitech' => 'Logitech', 'tp-link' => 'TP-Link', 'mercusys' => 'Mercusys', 'tenda' => 'Tenda', 'keenetic' => 'Keenetic', 'd-link' => 'D-Link', 'canon' => 'Canon', 'epson' => 'Epson', 'pantum' => 'Pantum', 'xerox' => 'Xerox', 'brother' => 'Brother', 'redragon' => 'Redragon', 'a4tech' => 'A4Tech', 'bloody' => 'Bloody', 'defender' => 'Defender', 'genius' => 'Genius', 'rapoo' => 'Rapoo', 'keychron' => 'Keychron', 'trust' => 'Trust', 'baseus' => 'Baseus', 'hoco' => 'Hoco', 'borofone' => 'Borofone', 'remax' => 'Remax', 'anker' => 'Anker', 'ugreen' => 'Ugreen', 'blackview' => 'Blackview', 'hikvision' => 'Hikvision', 'dahua' => 'Dahua', '70mai' => '70mai', 'azdome' => 'Azdome', 'neoline' => 'Neoline', 'janome' => 'Janome', 'saeco' => 'Saeco', 'krups' => 'Krups', 'nutribullet' => 'Nutribullet', 'makita' => 'Makita', 'dewalt' => 'DeWalt', 'crown' => 'Crown', 'ingco' => 'Ingco', 'total' => 'Total', 'p.i.t' => 'P.I.T', 'p.i.t.' => 'P.I.T', 'epa' => 'EPA', 'deko' => 'Deko', 'alteco' => 'Alteco', 'stanley' => 'Stanley', 'navien' => 'Navien', 'viessmann' => 'Viessmann', 'zermo' => 'Zermo', 'jbl' => 'JBL', 'huawei' => 'Huawei'];

    /**
     * Appliance model by brand + model code, like TVs ("Кондиционер Premier PRM-12SHSPA-INV (W)" -> premier-12shspa-inv).
     * $kind: ac (size = BTU in thousands from the code), washer (size = load in kg), others (fridge, vacuum, monitor...) no size.
     */
    public static function codeKey(string $title, string $kind): ?array
    {
        $t = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        if (preg_match('~(картридж|пульт|кронштейн|фильтр(?!ом)|шланг|подставк|чехол|полк|уплотнител|средство|таблетк|ремкомплект|монтаж|установк|xizmat|o‘rnatish)~u', $t)) return null;
        $t = strtr($t, ['”' => '"', '″' => '"', '«' => ' ', '»' => ' ', 'ö' => 'o', 'ü' => 'u', '\\' => '/']);
        $kg = preg_match('~(\d{1,2}(?:[.,]\d)?)\s*(кг|kg)~u', $t, $km) ? (float) str_replace(',', '.', $km[1]) : 0.0;
        $t = (string) preg_replace('~\([^)]*\)~u', ' ', $t);
        $brands = self::HOME_BRANDS + self::TV_BRANDS;
        $words = preg_split('~[\s,]+~u', trim($t)) ?: [];
        $brand = null; $rest = [];
        foreach ($words as $w) {
            if ($brand === null) {
                if (isset($brands[$w])) { $brand = $brands[$w]; continue; }
                if (preg_match('~^prm[a-z]{0,2}-\d~', $w)) { $brand = 'Premier'; $rest[] = $w; continue; } // code without the brand: "PRM-12SRSPA-INV
                // Brand glued to the code: "Premier-12ELSPA-INV", "AUX-H12A4/QDR".
                if (preg_match('~^([a-z]+)-(.+)$~', $w, $m) && isset($brands[$m[1]])) { $brand = $brands[$m[1]]; $rest[] = $m[2]; }
                continue;
            }
            $rest[] = $w;
        }
        if ($brand === null) return null;
        $code = null; $orig = null;
        foreach ($rest as $w) {
            // After a slash: a colour ("/W", "/SL", "/2G") is dropped; a longer series suffix ("ASW-H12A4/QIC1DI") is part of the model.
            $parts = explode('/', $w, 2);
            $tail = $parts[1] ?? '';
            if ($tail !== '' && strlen((string) preg_replace('~[^a-z0-9]~', '', $parts[0])) < 6) $w2 = $parts[0] . $tail; // "PRM-12/MGSPA-INV"
            elseif ($tail !== '' && (strlen($tail) <= 2 || preg_match('~^\d[a-z]$~', $tail))) $w2 = $parts[0];
            else $w2 = $tail !== '' ? $parts[0] . '/' . $tail : $parts[0];
            $w2 = (string) preg_replace('~-(w|b|g|s|i|ws|wg|gl|sl|ds|gr|bk|si|di|bl|bg|dg|ix)$~', '', $w2);
            $c = (string) preg_replace('~[^a-z0-9]~', '', $w2);
            if (strlen($c) < 4 || !preg_match('~\d~', $c) || !preg_match('~[a-z]~', $c)) continue;
            if (preg_match('~^(r32|r410a?|r290|\d+(btu|kg|кг|l|л|w|вт|m2|м2|кв|sm|см|k|db)|a\+*|inverter|wifi|\d{4,5})$~u', $c)) continue;
            $code = $c; $orig = $w2; break;
        }
        if ($code === null && $kind === 'stove') {
            // Stoves often have no code: "Gefest 3200-08", "Artel Apetito 01-G". Latin words + numbers after the brand.
            $ws = array_slice(array_values(array_filter($rest, fn($w) => preg_match('~^[a-z0-9][a-z0-9-]*$~', $w) && !preg_match('~^(\d+(l|л|w|вт|kw|квт)|inox|white|black|silver)$~', $w))), 0, 5);
            if ($ws && preg_match('~\d~', implode('', $ws))) { $orig = implode(' ', $ws); $code = (string) preg_replace('~[^a-z0-9]~', '', $orig); }
        }
        if ($code === null) return null;
        if ($brand === 'Premier') $code = (string) preg_replace('~^prm~', '', $code);
        $code = (string) preg_replace(['~^asw(?=h\d)~', '~inv$~'], '', $code); // "ASW-H12A4" = "AUX-H12A4"; "-INV" is not always written
        if ($brand === 'Samsung') $code = (string) preg_replace('~(xua|nev|ner|xer|xuz|lp|klv)$~', '', $code);
        $size = 0;
        if ($kind === 'ac') {
            if (preg_match('~(?<!\d)(07|09|12|18|24|30|36|48)(?!\d)~', $code, $m)) $size = (int) $m[1];
            elseif (preg_match('~(\d{1,2})\s*000\s*btu~u', $t, $m)) $size = (int) $m[1];
        } elseif ($kind === 'washer' && $kg >= 3 && $kg <= 25) {
            $size = (int) round($kg * 10); // tenths of a kg: 6,5 kg = 65
        }
        if ($kind === 'washer' && !$size && preg_match('~^(?:ww|lw|prm)?(\d{2})(?!\d{3})~', $code, $m) && (int) $m[1] >= 50 && (int) $m[1] <= 99 && in_array($brand, ['Samsung', 'Loretto', 'Premier', 'Artel'], true)) $size = (int) $m[1];
        $model = strtoupper(trim((string) preg_replace('~[^a-z0-9 -]~i', '', (string) $orig), ' -'));
        // Short vacuum codes are a product line, not a model: "R10S Lite" and "R10S Aqua" are different machines.
        if ($kind === 'vacuum' && strlen($code) <= 5 && preg_match('~\b(lite|aqua|pro|plus|max|ultra|combo|master)\b~u', $t, $v)) { $code .= ' ' . $v[1]; $model .= ' ' . ucfirst($v[1]); }
        return ['key' => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($brand . ' ' . $code)), '-'), 'brand' => $brand, 'model' => $model, 'name' => $brand . ' ' . $model, 'rom' => $size, 'ram' => null];
    }

    /** Headphone brands: lower-case spelling => our spelling. */
    public const AUDIO_BRANDS = ['apple' => 'Apple', 'airpods' => 'Apple', 'samsung' => 'Samsung', 'xiaomi' => 'Xiaomi', 'mi' => 'Xiaomi', 'redmi' => 'Redmi', 'honor' => 'Honor', 'huawei' => 'Huawei',
        'jbl' => 'JBL', 'sony' => 'Sony', 'marshall' => 'Marshall', 'lg' => 'LG', 'anker' => 'Anker', 'soundcore' => 'Anker', 'oppo' => 'Oppo', 'realme' => 'Realme', 'vivo' => 'Vivo',
        'nothing' => 'Nothing', 'cmf' => 'CMF', 'beats' => 'Beats', 'bose' => 'Bose', 'sennheiser' => 'Sennheiser', 'jabra' => 'Jabra', 'haylou' => 'Haylou', 'qcy' => 'QCY',
        'edifier' => 'Edifier', 'baseus' => 'Baseus', 'hoco' => 'Hoco', 'borofone' => 'Borofone', 'remax' => 'Remax', 'awei' => 'Awei', 'canyon' => 'Canyon', 'xo' => 'XO',
        'defender' => 'Defender', 'logitech' => 'Logitech', 'hyperx' => 'HyperX', 'razer' => 'Razer', 'steelseries' => 'SteelSeries', 'tecno' => 'Tecno', 'infinix' => 'Infinix',
        'oneplus' => 'OnePlus', 'philips' => 'Philips', 'panasonic' => 'Panasonic', 'audio-technica' => 'Audio-Technica', 'skullcandy' => 'Skullcandy', 'yandex' => 'Yandex', 'belkin' => 'Belkin',
        'amazfit' => 'Amazfit', 'garmin' => 'Garmin', 'mibro' => 'Mibro', 'kieslect' => 'Kieslect', 'imilab' => 'IMILAB', 'zeblaze' => 'Zeblaze', 'harman/kardon' => 'Harman Kardon', 'harman' => 'Harman Kardon', 'tronsmart' => 'Tronsmart', 'sven' => 'Sven', 'artel' => 'Artel', 'blackview' => 'Blackview', 'colmi' => 'Colmi'];

    /**
     * Headphones: brand + model words, without the type, colour and case words
     * ("Наушники True Wireless Xiaomi Redmi Buds 8, черный" -> Redmi Buds 8).
     */
    public static function audioKey(string $title, string $kind = 'audio'): ?array
    {
        $t = mb_strtolower(html_entity_decode($title, ENT_QUOTES | ENT_HTML5));
        $skip = ['audio' => 'колонк|kolonka|sabvufer|саундбар|soundbar|микрофон|часы|soat', 'speaker' => 'наушник|quloqchin|автомобил|avtomobil|сабвуфер|микрофон|часы|soat', 'watch' => 'ремеш|браслет для|зарядн|защитн|стекл|пленк|наушник|колонк|детск|bolalar'][$kind];
        if (preg_match('~(чехол|кейс для|амбушюр|кабель|переходник|адаптер|подставк|g‘ilof|g\'ilof|chexol|' . $skip . ')~u', $t)) return null;
        $t = (string) preg_replace('~(\d{2})\s*(mm|мм)\b~u', '$1mm', $t); // watch case size: "46 мм" = "46mm"
        if ($kind === 'watch') { // "Apple Watch Series 10 GPS 46mm Jet Black Aluminium Case with Sport Band" = "Apple Watch 10 46mm"
            $t = (string) preg_replace(['~\s(aluminium|aluminum|titanium|case|with|sport band|milanese|single tour|\+).*$~u', '~\b(series|gps|cellular|lte|smart watch|s/m|m/l|jet|space|gray|grey|starlight|midnight|natural|slate|rose|bronze|dark|черно-\S+|тёмн\S*|темн\S*)\b~u', '~\b(4[0-9])(?!\d|mm)\b~u'], [' ', ' ', '$1mm'], $t);
        }
        $t = (string) preg_replace('~\([^)]*\)|\[[^\]]*\]~u', ' ', $t);
        $t = (string) preg_replace('~,.*$~u', '', $t); // "…, белый": the rest after a comma is colour or extras
        $t = (string) preg_replace('~(наушники|наушник|гарнитура|вставные|накладные|полноразмерные|беспроводные|проводные|игровые|спортивные|вакуумные|bluetooth|true wireless|\btws\b(?!-)|simsiz|sport|o‘yin|o\'yin|quloqchinlari|quloqchini|quloqchin|headphones?|earphones?|headset|с алисой ai|с алисой|умная колонка|портативная колонка|портативная акустика|беспроводная колонка|колонка|акустика|kolonkasi|kolonka|смарт-часы|смарт часы|умные часы|часы|aqlli soat|smart soat|soati|soat|smart watch(?= )|фитнес-браслет)~u', ' ', $t);
        $t = (string) preg_replace('~\b(white|black|blue|red|green|pink|gray|grey|silver|gold|purple|beige|graphite|midnight|starlight|белый|белые|черный|чёрный|черные|чёрные|синий|голубой|голубые|красный|зеленый|розовый|серый|серебристый|золотистый|золотистые|фиолетовый|бежевый|qora|oq|kulrang|ko‘k|pushti|цвет)\b~u', ' ', $t);
        $words = array_values(array_filter(preg_split('~[\s.]+~u', trim($t)) ?: [], fn($w) => $w !== '' && $w !== '-'));
        $brand = null; $model = [];
        foreach ($words as $w) {
            if ($brand === null) { if (isset(self::AUDIO_BRANDS[$w])) { $brand = self::AUDIO_BRANDS[$w]; if ($w === 'airpods') $model[] = $w; } continue; }
            if ($w !== 'airpods' && isset(self::AUDIO_BRANDS[$w]) && self::AUDIO_BRANDS[$w] === $brand && !$model) continue; // "Xiaomi Mi", "Anker Soundcore"
            $model[] = $w;
            if (count($model) >= 5) break;
        }
        if ($brand === null || !$model) return null;
        if ($model[0] === 'redmi') { $brand = 'Redmi'; array_shift($model); }
        if (!$model) return null;
        $m = implode(' ', $model);
        if (!preg_match('~[a-z0-9]~', $m)) return null;
        $m = (string) preg_replace(['~\bbuds(\d)~', '~\bplus\b~'], ['buds $1', '+'], $m);
        $pretty = implode(' ', array_map(fn($w) => preg_match('~\d~', $w) && preg_match('~[a-z]~', $w) ? strtoupper($w) : (in_array($w, ['airpods'], true) ? 'AirPods' : (mb_strlen($w) <= 3 && !preg_match('~\d~', $w) && !in_array($w, ['pro', 'max', 'go', 'air', 'fit', 'neo', 'one', 'mix', 'lite'], true) ? strtoupper($w) : ucfirst($w))), explode(' ', $m)));
        return ['key' => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($brand . ' ' . str_replace('+', ' plus', $m))), '-'), 'brand' => $brand, 'model' => $pretty, 'name' => $brand . ' ' . $pretty, 'rom' => 0, 'ram' => null];
    }

    /** Laptop brands: lower-case spelling in store titles => our spelling. */
    public const LAPTOP_BRANDS = ['lenovo' => 'Lenovo', 'asus' => 'ASUS', 'hp' => 'HP', 'acer' => 'Acer', 'dell' => 'Dell', 'apple' => 'Apple', 'macbook' => 'Apple', 'msi' => 'MSI',
        'huawei' => 'Huawei', 'honor' => 'Honor', 'xiaomi' => 'Xiaomi', 'redmibook' => 'Xiaomi', 'gigabyte' => 'Gigabyte', 'samsung' => 'Samsung', 'microsoft' => 'Microsoft',
        'chuwi' => 'Chuwi', 'infinix' => 'Infinix', 'tecno' => 'Tecno', 'thunderobot' => 'Thunderobot', 'machenike' => 'Machenike', 'razer' => 'Razer', 'zett' => 'ZETT'];

    /**
     * Laptop model. Stores name laptops very differently, so the best match is the manufacturer's part number
     * (Lenovo 82XQ01SJRK, HP D9QL6EA, ASUS 90NB1541-M00KN0, Acer NX.JJLAA.001, Apple MHFG4RU/A): brand + part number.
     * Without one: brand + model code + RAM/SSD ("ASUS X1504VAP 16/512"). rom = SSD in GB when known.
     */
    public static function laptopKey(string $title): ?array
    {
        $orig = html_entity_decode($title, ENT_QUOTES | ENT_HTML5);
        $t = mb_strtolower($orig);
        if (preg_match('~(сумк|рюкзак|чехол|sumka|ryukzak|подставк|кулер|охлажд|клавиатур|мышь|адаптер|зарядн|блок питания|монитор|док-станц|ноутбук-трансформер для детей)~u', $t)) return null;
        $t = strtr($t, ['гб' => 'gb', 'тб' => 'tb', '″' => '"', '”' => '"', '™' => '', '®' => '']);
        $words = preg_split('~[\s,/()|]+~u', trim($t)) ?: [];
        $brand = null; $bi = -1;
        foreach ($words as $i => $w) if (isset(self::LAPTOP_BRANDS[$w])) { $brand = self::LAPTOP_BRANDS[$w]; $bi = $i; break; }
        if ($brand === null) return null;
        $ram = null; $ssd = null;
        if (preg_match('~\b(\d{1,2})\s*(?:gb)?\s*/\s*(?:ssd\s*)?(\d{3,4}|[12])\s*(gb|tb)?~u', $t, $m) && (int) $m[1] <= 64) {
            $ram = (int) $m[1]; $ssd = (int) $m[2] * (($m[3] ?? '') === 'tb' || (int) $m[2] <= 2 ? 1024 : 1);
        } elseif (preg_match_all('~\b(\d{1,4})\s*(gb|tb)\b~u', $t, $mm, PREG_SET_ORDER)) {
            foreach ($mm as $m) {
                $v = (int) $m[1] * ($m[2] === 'tb' ? 1024 : 1);
                if ($ram === null && $v >= 4 && $v <= 64) $ram = $v;
                elseif ($v >= 128 && $v <= 8192) { $ssd = $v; break; }
            }
        }
        // Manufacturer part number.
        $pn = null;
        $pats = ['Lenovo' => '~\b(8[0-9a-z]{9})\b~', 'HP' => '~\b([0-9a-z]{4,6}(?:ea|et|ua|at|em|ar|ur))\b~', 'ASUS' => '~\b(90nb[0-9a-z]{4}-m[0-9a-z]{5})\b~',
            'Acer' => '~\b((?:nx|nh)\.[0-9a-z]{5}\.[0-9a-z]{3})\b~', 'Apple' => '~\b((?:m[a-z0-9]{4}[a-z]{2}/a)|z[0-9a-z]{3}000[0-9a-z]{2,3})\b~'];
        if (isset($pats[$brand]) && preg_match($pats[$brand], $t, $m) && preg_match('~\d~', $m[1]) && preg_match('~[a-z]~', $m[1])) $pn = $m[1];
        if ($pn !== null) {
            $code = (string) preg_replace('~[^a-z0-9]~', '', $pn);
            $model = strtoupper($pn);
        } else {
            if ($ssd === null) return null;
            // MacBooks without a part number: line + screen + chip + memory ("MacBook Air 15 M5 24/1TB").
            if ($brand === 'Apple' && preg_match('~macbook\s+(air|pro|neo)?\s*(\d{2})?(?:[.,]\d)?"?.*?\b(m\d(?:\s+(?:pro|max))?|a18\s+pro)\b~u', $t, $am)) {
                if (!$am[2] && preg_match('~\b(13|14|15|16)(?:[.,]\d)?\s*"~', $t, $sm)) $am[2] = $sm[1];
                $code = 'macbook-' . ($am[1] ?: 'x') . '-' . ($am[2] ?: '0') . '-' . str_replace(' ', '', $am[3]) . '-' . ($ram ?? 0) . '-' . $ssd;
                $nm = 'MacBook ' . ucfirst($am[1] ?: '') . ($am[2] ? ' ' . $am[2] : '') . ' ' . strtoupper(str_replace(' pro', ' Pro', $am[3])) . ' ' . ($ram ? $ram . '/' : '') . ($ssd >= 1024 ? ($ssd / 1024) . 'TB' : $ssd . 'GB');
                $nm = (string) preg_replace('~\s+~', ' ', str_replace(' PRO', ' Pro', $nm));
                return ['key' => 'apple-' . $code, 'brand' => 'Apple', 'model' => $nm, 'name' => 'Apple ' . $nm, 'rom' => 0, 'ram' => $ram];
            }
            $skip = '~^(\d+-\d+|i[3579]|r[3579]|ryzen|ultra|core|n\d{2,3}$|c[3579]|u[3579]|m[1-5]|a1[5-9]|rtx|gtx|rx\d|mx\d|ddr|lpddr|\d+(gb|tb|hz|k|mah|wh|w)$|wuxga|fhd|qhd|uhd|oled|ips|w1[01]|win|x86|gen\d|\d+th|\d+(core|cpu|gpu)|\d{4}$|20\d\d|\d{3,4}[a-z]{1,2}$)~';
            $code = null;
            foreach (array_slice($words, $bi + 1) as $w) {
                $c = (string) preg_replace('~[^a-z0-9-]~', '', $w);
                $flat = str_replace('-', '', $c);
                if (strlen($flat) < 5 || !preg_match('~\d~', $flat) || !preg_match('~[a-z]~', $flat) || preg_match($skip, $c)) continue;
                $code = $flat; $model = strtoupper($c); break;
            }
            if ($code === null) return null;
            $code .= '-' . ($ram ?? 0) . '-' . $ssd;
            // A bare chassis code (LOQ 15IRX10, ROG G614FR) is sold with different graphics cards; a full SKU (15-FB3093DX) is one machine.
            if (preg_match('~^(\d{2}[a-z]{3,4}\d{1,2}h?|[a-z]{1,2}\d{3}[a-z]{1,3})-~', $code) && preg_match('~\brtx\s?(\d{4})~', $t, $g)) $code .= '-rtx' . $g[1];
            $model .= ' ' . ($ram ? $ram . '/' : '') . ($ssd >= 1024 ? ($ssd / 1024) . 'TB' : $ssd . 'GB');
        }
        // Series words right after the brand ("IdeaPad Slim 3", "Vivobook 15", "MacBook Air 13").
        $ow = preg_split('~[\s,/()|]+~u', trim($orig)) ?: [];
        $series = [];
        foreach (array_slice($ow, $bi + 1, 4) as $w) {
            if (preg_match('~\d.*[a-z]|[a-z].*\d~i', $w) && !preg_match('~^(i[3579]|m[1-5]|g\d+)$~i', $w) || preg_match('~^(ноутбук|laptop|noutbuk)$~iu', $w) || mb_strlen($w) > 14) break;
            $series[] = $w;
        }
        $name = trim($brand . ' ' . implode(' ', $series)) . ' ' . $model;
        return ['key' => trim(preg_replace('~[^a-z0-9]+~', '-', strtolower($brand . ' ' . $code)), '-'), 'brand' => $brand, 'model' => trim(implode(' ', $series) . ' ' . $model), 'name' => $name, 'rom' => 0, 'ram' => $ram];
    }

    private static function prettyModel(string $m, string $title = ''): string
    {
        // Keep the store's own spelling when it has capitals (X7a, 12SE, OnePlus); otherwise apply our rules.
        $orig = [];
        foreach (preg_split('~\s+~u', $title) as $tok) $orig[mb_strtolower($tok)] = $tok;
        $words = explode(' ', $m);
        foreach ($words as &$w) {
            $o = $orig[$w] ?? null;
            if ($o !== null && $w !== 'iphone' && preg_match('~\d~', $o) && preg_match('~[a-z]~i', $o)) { $w = $o; continue; }
            $w = match (true) {
                $w === 'iphone' => 'iPhone',
                $w === 'ipad' => 'iPad',
                in_array($w, ['tab', 'pad', 'matepad', 'air', 'se', 'fe', 'x'], true) => $w === 'matepad' ? 'MatePad' : ($w === 'se' || $w === 'fe' || $w === 'x' ? strtoupper($w) : ucfirst($w)),
                in_array($w, ['pro', 'max', 'plus', 'ultra', 'lite', 'mini', 'neo', 'edge', 'note', 'galaxy', 'redmi', 'poco', 'magic', 'nova', 'camon', 'spark', 'pova', 'phantom', 'hot', 'smart', 'zero', 'reno', 'find'], true) => ucfirst($w),
                (bool) preg_match('~^[a-z]{1,3}\d~', $w) => strtoupper($w), // a56, s25, x9c, y36 -> A56, S25, X9C
                (bool) preg_match('~^\d+[a-z]{1,2}$~', $w) => strtoupper($w), // 14c -> 14C
                (bool) preg_match('~^[a-z]+$~', $w) && strlen($w) > 2 => ucfirst($w),
                default => strtoupper($w),
            };
        }
        return implode(' ', $words);
    }

    /** Store titles keep Russian colour words ("Xiaomi Pocket Speaker 2 белая"): the model name shows without them in both languages. */
    public static function cleanName(string $n): string
    {
        $n = (string) preg_replace('~,?\s*(?<![\p{L}-])(?:(?:темно|тёмно|светло)-)?(?:черн|чёрн|бел|син|голуб|красн|зел[её]н|розов|сер|серебрист|золотист|фиолетов|бежев|коричнев|оранжев|ж[её]лт|графитов|бирюзов|мятн)(?:ый|ий|ая|ое|ые|ой|ого)(?![\p{L}-])~iu', '', $n);
        $n = (string) preg_replace('~(\d)мB~u', '$1MB', $n);
        return trim((string) preg_replace(['~\s{2,}~u', '~\s+,~u', '~,(\s*,)+~u', '~[\s,]+$~u'], [' ', ',', ',', ''], $n));
    }
}
