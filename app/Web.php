<?php
/** Helpers shared by the public pages: language, URLs, formatting, catalog access. */
declare(strict_types=1);

// Pages and the admin both boot W, and boot() cleans names with Shop.
require_once __DIR__ . '/Shop.php';

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

final class W
{
    public static string $lang = 'uz';
    public static array $config = [];
    public static array $cat = ['products' => []];
    public static array $hist = [];
    public static array $status = [];
    /** Current catalog kind (phones, tv) and every kind's catalog, history and store status. */
    public static string $kind = 'phones';
    public static array $cats = [];
    public static array $hists = [];
    public static array $statuses = [];
    public static string $today = '';
    /** The assistant chat is on (enabled in the admin and a key is saved). */
    public static bool $ai = false;
    /** Who answers the assistant's questions, for the privacy page. */
    public static string $aiCo = 'Anthropic (Claude)';
    /** Admin corrections (storage/overrides.json) and section settings (storage/sections.json). */
    public static array $overrides = [];
    public static array $sectionCfg = [];
    /** True when the site is closed and the admin looks at it (shows a small badge). */
    public static bool $preview = false;

    public static function boot(array $config, string $lang): void
    {
        self::$config = $config;
        self::$lang = $lang;
        $store = new Store($config['storage']);
        self::$overrides = $store->load('overrides') ?? [];
        self::$sectionCfg = $store->load('sections') ?? [];
        foreach ($config['kinds'] as $kind => $kc) {
            $ids = array_keys(array_filter($config['stores'], fn($s) => $kind === 'phones' || isset($s[$kind])));
            $cat = Catalog::overrides(Catalog::prune($store->load($kc['file']) ?? ['products' => []], $ids), self::$overrides);
            $cat['products'] ??= [];
            foreach ($cat['products'] as $k => &$p) { $p['key'] = $k; $p['kind'] = $kind; $p['name'] = Shop::cleanName((string) $p['name']); }
            unset($p);
            self::$cats[$kind] = $cat;
            self::$hists[$kind] = $store->load($kc['hist']) ?? [];
            self::$statuses[$kind] = $store->load($kc['status']) ?? [];
        }
        self::$moved = self::unite(self::$cats);
        self::useKind('phones');
        self::$today = (new DateTimeImmutable('now', new DateTimeZone('Asia/Tashkent')))->format('Y-m-d');
    }

    /** key => the section a model listed in several sections was united into. */
    public static array $moved = [];

    /**
     * Stores file the same model in different sections (a steam station as an iron and as a steamer), which splits
     * its prices. One entry stays, in the section with most stores (a tie: the first section), with every offer.
     * Prices 1.5 times apart or more may be different goods under one code (a blender and a fridge): left alone.
     *
     * @param array<string, array> $cats
     * @return array<string, string>
     */
    public static function unite(array &$cats): array
    {
        $at = [];
        foreach ($cats as $kind => $c) foreach ($c['products'] as $k => $_) $at[$k][] = $kind;
        $moved = [];
        foreach ($at as $k => $kinds) {
            if (count($kinds) < 2) continue;
            $low = array_map(fn($kind) => (int) (Catalog::best($cats[$kind]['products'][$k])[1]['price'] ?? 0), $kinds);
            if (min($low) <= 0 || max($low) >= min($low) * 1.5) continue;
            $home = $kinds[0];
            foreach ($kinds as $kind) if (count($cats[$kind]['products'][$k]['offers']) > count($cats[$home]['products'][$k]['offers'])) $home = $kind;
            $p = $cats[$home]['products'][$k];
            foreach ($kinds as $kind) {
                if ($kind === $home) continue;
                foreach ($cats[$kind]['products'][$k]['offers'] as $s => $o) {
                    $cur = $p['offers'][$s] ?? null;
                    if (!$cur || ($o['avail'] && !$cur['avail']) || ($o['avail'] === $cur['avail'] && $o['price'] < $cur['price'])) $p['offers'][$s] = $o;
                }
                if (empty($p['image'])) $p['image'] = $cats[$kind]['products'][$k]['image'] ?? null;
                unset($cats[$kind]['products'][$k]);
            }
            $cats[$home]['products'][$k] = $p;
            $moved[$k] = $home;
        }
        return $moved;
    }

    public static function useKind(string $kind): void
    {
        self::$kind = isset(self::$cats[$kind]) ? $kind : 'phones';
        self::$cat = self::$cats[self::$kind] ?? ['products' => []];
        self::$hist = self::$hists[self::$kind] ?? [];
        self::$status = self::$statuses['phones'] ?? [];
    }
    /** True when a section's models differ by screen size (TVs), not by memory. */
    public static function isTv(?string $kind = null): bool { return (self::$config['kinds'][$kind ?? self::$kind]['dim'] ?? 'mem') === 'inch'; }
    /** Text by what tells variants apart: memory (uz, ru) or screen size (uz, ru). */
    public static function k(string $uz, string $ru, string $tvUz, string $tvRu): string { return self::isTv() ? self::t($tvUz, $tvRu) : self::t($uz, $ru); }
    /** Section name: plural ("Planshetlar") or, with $one, one item lower case ("planshet"). */
    public static function kindName(?string $kind = null, bool $one = false): string
    {
        $kc = self::$config['kinds'][$kind ?? self::$kind];
        return $one ? self::t($kc['one_uz'], $kc['one_ru']) : self::t($kc['uz'], $kc['ru']);
    }
    public static function list(?string $kind = null): string { return self::url(self::$config['kinds'][$kind ?? self::$kind]['list']); }
    /** URL of a product page, by the product's own kind. */
    public static function item(string $key): string
    {
        $kind = self::product($key)['kind'] ?? self::$kind;
        return self::url(self::$config['kinds'][$kind]['item'] . $key . '/');
    }
    /** Size label: memory for phones, screen size for TVs. */
    /** What tells a section's variants apart: mem (GB), inch (screen), btu (AC power, thousands), kg (washer load), none. */
    public static function dim(?string $kind = null): string { return self::$config['kinds'][$kind ?? self::$kind]['dim'] ?? 'mem'; }
    /** Label of that dimension for filters and variant chips ('' when the section has none). */
    public static function dimLabel(?string $kind = null): string
    {
        return match (self::dim($kind)) {
            'mem' => self::t('Xotira', 'Память'), 'inch' => self::t('Diagonal', 'Диагональ'), 'btu' => self::t('Quvvat', 'Мощность'), 'kg' => self::t('Yuklama', 'Загрузка'), default => '',
        };
    }
    public static function size(array $p): string
    {
        $r = (int) ($p['rom'] ?? 0);
        return match (self::dim($p['kind'] ?? 'phones')) {
            'inch' => $r . '″', 'btu' => $r ? number_format($r * 1000, 0, '', ' ') . ' BTU' : '', 'kg' => $r ? str_replace('.', ',', (string) ($r / 10)) . ' ' . self::t('kg', 'кг') : '', 'none' => '', default => self::ram(($p['brand'] ?? 'Apple') === 'Apple' ? null : ($p['ram'] ?? null), $r),
        };
    }
    public static function spec(array $p): string { return self::dim($p['kind'] ?? 'phones') === 'mem' ? self::ram($p['ram'] ?? null, (int) $p['rom']) : self::size($p); }

    /** Link to the Telegram bot, '' until the admin connects and enables it. */
    public static function botUrl(): string
    {
        require_once __DIR__ . '/Bot.php';
        $s = Bot::settings(self::$config['storage'] ?? '');
        return $s['enabled'] && $s['username'] !== '' ? 'https://t.me/' . $s['username'] : '';
    }
    public static function t(string $uz, string $ru): string { return self::$lang === 'ru' ? $ru : $uz; }
    public static function url(string $sub = ''): string { return (self::$lang === 'ru' ? '/ru/' : '/') . $sub; }
    public static function abs(string $sub = '', ?string $lang = null): string
    {
        return rtrim(self::$config['site_url'], '/') . (($lang ?? self::$lang) === 'ru' ? '/ru/' : '/') . $sub;
    }
    public static function asset(string $f): string { return '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../assets/' . $f); }
    public static function num(int $n): string { return number_format($n, 0, "", "\u{00A0}"); }
    public static function price(int $n): string { return self::num($n) . "\u{00A0}" . self::t('so‘m', 'сум'); }
    public static function from(int $n): string { return self::t(self::price($n) . 'dan', 'от ' . self::price($n)); }
    public static function mln(int $n): string
    {
        $v = $n / 1e6;
        return str_replace('.', ',', rtrim(rtrim(number_format($v, $v < 10 ? 2 : 1, '.', ''), '0'), '.')) . self::t(' mln', ' млн');
    }
    public static function inStores(int $n): string
    {
        if ($n === 1) return self::t('hozircha bitta do‘konda', 'пока в одном магазине');
        return self::t("$n ta do‘konda", 'в ' . $n . ($n % 10 === 1 && $n % 100 !== 11 ? ' магазине' : ' магазинах'));
    }
    public static function mem(int $gb): string { return $gb >= 1024 ? ($gb / 1024) . ' TB' : $gb . ' GB'; }
    public static function ram(?int $ram, int $rom): string { return ($ram ? $ram . '/' : '') . self::mem($rom); }

    /** "5 daqiqa oldin" / "2 soat oldin" / date. */
    public static function ago(int $ts): string
    {
        $d = max(0, time() - $ts);
        if ($d < 3600) { $m = max(1, intdiv($d, 60)); return self::t("$m daqiqa oldin", "$m мин назад"); }
        if ($d < 86400) { $h = intdiv($d, 3600); return self::t("$h soat oldin", "$h ч назад"); }
        return self::date($ts);
    }
    public static function date(int $ts): string
    {
        $m = (int) date('n', $ts);
        $uz = ['yanvar', 'fevral', 'mart', 'aprel', 'may', 'iyun', 'iyul', 'avgust', 'sentabr', 'oktabr', 'noyabr', 'dekabr'];
        $ru = ['января', 'февраля', 'марта', 'апреля', 'мая', 'июня', 'июля', 'августа', 'сентября', 'октября', 'ноября', 'декабря'];
        return date('j', $ts) . self::t('-' . $uz[$m - 1], ' ' . $ru[$m - 1]) . ', ' . date('H:i', $ts);
    }
    public static function day(int $ts): string
    {
        return preg_replace('~, \d\d:\d\d$~', '', self::date($ts));
    }
    public static function plural(int $n, string $one, string $few, string $many): string
    {
        $n10 = $n % 10; $n100 = $n % 100;
        return $n10 === 1 && $n100 !== 11 ? $one : ($n10 >= 2 && $n10 <= 4 && ($n100 < 10 || $n100 >= 20) ? $few : $many);
    }

    public static function store(string $id): array { return self::$config['stores'][$id] ?? ['name' => $id, 'color' => '#5f6c85', 'site' => '']; }
    public static function av(string $id): string
    {
        $s = self::store($id);
        foreach (['png', 'svg'] as $x) if (is_file(__DIR__ . "/../assets/logos/stores/$id.$x")) return '<span class="av av--logo" aria-hidden="true"><img src="' . self::asset("logos/stores/$id.$x") . '" alt="" width="32" height="32"></span>';
        return '<span class="av" style="background:' . e($s['color']) . '" aria-hidden="true">' . e(mb_substr($s['name'], 0, 1)) . '</span>';
    }

    /** Brand mark (inline SVG from assets/logos/brands, so black marks follow the theme) or '' when we have none. */
    public static function brandLogo(string $brand): string
    {
        static $memo = [];
        $f = __DIR__ . '/../assets/logos/brands/' . preg_replace('~[^a-z0-9]~', '', strtolower($brand)) . '.svg';
        return $memo[$f] ??= is_file($f) ? (string) preg_replace(['~<title>.*?</title>~', '~ role="img"~'], ['', ' aria-hidden="true"'], (string) file_get_contents($f)) : '';
    }
    /** Outbound link: through /go/ so only catalog URLs are ever opened. */
    public static function go(string $store, string $key): string { return '/go/' . rawurlencode($store) . '/' . rawurlencode($key) . '/'; }

    public static function product(string $key): ?array
    {
        if (isset(self::$cat['products'][$key])) return self::$cat['products'][$key];
        foreach (self::$cats as $c) if (isset($c['products'][$key])) return $c['products'][$key];
        return null;
    }
    /**
     * Two sections can hold the same model code (a steam station listed as an iron and as a steamer), so a page and
     * a store link are looked up by section, not by the first section that has the key.
     */
    public static function inKind(string $key, string $kind): bool
    {
        self::useKind($kind);
        if (isset(self::$cat['products'][$key])) return true;
        self::useKind('phones');
        return false;
    }
    public static function offer(string $store, string $key): ?array
    {
        foreach (self::$cats as $c) if (isset($c['products'][$key]['offers'][$store])) return $c['products'][$key]['offers'][$store];
        return null;
    }
    public static function best(array $p): array { return Catalog::best($p) ?? ['', ['price' => 0, 'avail' => false, 'seen' => 0, 'url' => '']]; }
    public static function low(array $p): int { return self::best($p)[1]['price']; }
    public static function storeCount(): int
    {
        $s = [];
        foreach (self::$cats as $c) foreach ($c['products'] as $p) foreach ($p['offers'] as $id => $_) $s[$id] = true;
        return count($s);
    }
    /** Models in all sections. */
    /** Stores that have at least one offer in any section. */
    public static function liveStores(): int
    {
        $ids = [];
        foreach (self::$cats as $c) foreach ($c['products'] as $p) $ids += $p['offers'];
        return count($ids);
    }
    public static function total(): int { return array_sum(array_map(fn($c) => count($c['products']), self::$cats)); }
    public static function updated(): int { return (int) (self::$cat['updated'] ?? 0); }
    /** Change of the lowest price over $days: [old, now, diff] or null. */
    public static function change(string $key, int $days = 7): ?array { return Catalog::change(self::$hist, $key, self::$today, $days); }

    /** Products sorted: in stock first, then by a rough "newness" (model number), then price. */
    public static function sorted(?callable $filter = null): array
    {
        $list = array_filter(self::$cat['products'], $filter ?? fn() => true);
        uasort($list, fn($a, $b) => [!self::best($a)[1]['avail'], self::low($a)] <=> [!self::best($b)[1]['avail'], self::low($b)]);
        return $list;
    }

    /** Editor's choice for the home page: the newest flagship-ish model of each big brand that is in stock. */
    public static function picks(int $n = 8): array
    {
        $out = [];
        foreach (['Apple', 'Samsung', 'Redmi', 'Xiaomi', 'Honor', 'Huawei', 'Oppo', 'Vivo', 'Tecno', 'Infinix', 'Realme', 'Poco'] as $brand) {
            $best = null; $score = -1;
            foreach (self::$cat['products'] as $k => $p) {
                if ($p['brand'] !== $brand || !self::best($p)[1]['avail']) continue;
                preg_match('~\d+~', $p['model'], $m);
                $s = (int) ($m[0] ?? 0) * 10 - ($p['rom'] > 256 ? 5 : 0) + (preg_match('~ultra|max|pro~i', $p['model']) ? 0 : 3);
                if ($s > $score) { $score = $s; $best = $k; }
            }
            if ($best) $out[] = $best;
            if (count($out) >= $n) break;
        }
        return $out;
    }

    /** Other memory versions of the same model. @return array<string,array> key => product */
    public static function siblings(array $p): array
    {
        $out = [];
        foreach (self::$cat['products'] as $k => $q) if ($q['brand'] === $p['brand'] && $q['model'] === $p['model']) $out[$k] = $q;
        uasort($out, fn($a, $b) => [$a['rom'], $a['ram'] ?? 0] <=> [$b['rom'], $b['ram'] ?? 0]);
        return $out;
    }

    /** Instalments are not shown on the site (user, 12-21). */
    public static function month(array $p): ?array { return null; }
    public static function perMonth(int $n): string { return self::t('oyiga ' . self::price($n) . 'dan', 'от ' . self::price($n) . '/мес'); }

    /** Series of a model: brand + the letters before the model number ("Galaxy A57" -> "galaxy a"). */
    public static function series(array $p): array
    {
        preg_match('~^(.*?)(\d+)(.*)$~u', (string) $p['model'], $m);
        return [mb_strtolower($p['brand'] . '|' . trim($m[1] ?? $p['model'])), (int) ($m[2] ?? 0), mb_strtolower(trim($m[3] ?? ''))];
    }
    /** Other models of the same series: the cheapest memory of each, by model number. */
    public static function seriesModels(array $p): array
    {
        [$ser] = self::series($p);
        $out = [];
        foreach (self::$cat['products'] as $k => $q) {
            if ($q['model'] === $p['model'] || self::series($q)[0] !== $ser || !self::best($q)[1]['avail']) continue;
            $mk = mb_strtolower((string) preg_replace('~\s+~u', '', $q['model'])); // "A 27" and "A27" are one model
            if ($mk === mb_strtolower((string) preg_replace('~\s+~u', '', $p['model']))) continue;
            if (!isset($out[$mk]) || self::low($q) < self::low($out[$mk])) $out[$mk] = $q;
        }
        uasort($out, fn($a, $b) => [self::series($a)[1], self::low($a)] <=> [self::series($b)[1], self::low($b)]);
        return $out;
    }
    /** The previous model of the series ("Galaxy A57" -> "Galaxy A56", "Honor 600 Pro" -> "Honor 500 Pro"), same memory when there is one. */
    public static function previous(array $p): ?array
    {
        [$ser, $num, $suf] = self::series($p);
        $pick = null; $pn = 0;
        foreach (self::$cat['products'] as $q) {
            [$s2, $n2, $f2] = self::series($q);
            if ($s2 !== $ser || $f2 !== $suf || $n2 >= $num || $n2 < 1 || !self::best($q)[1]['avail']) continue;
            $better = $pick === null || $n2 > $pn || ($n2 === $pn && (($q['rom'] === $p['rom'] && $pick['rom'] !== $p['rom']) || ($q['rom'] === $pick['rom'] && self::low($q) < self::low($pick))));
            if ($better) { $pick = $q; $pn = $n2; }
        }
        return $pick;
    }

    /** In-stock offers cheapest first; all offers when none is in stock. */
    public static function live(array $p): array
    {
        $o = Catalog::offers($p);
        $in = array_filter($o, fn($x) => $x['avail']);
        return $in ?: $o;
    }

    /** Price spread between stores: [lowest, highest, difference]; difference 0 with one store. */
    public static function spread(array $p): array
    {
        $prices = array_column(self::live($p), 'price');
        if (!$prices) return [0, 0, 0];
        return [min($prices), max($prices), max($prices) - min($prices)];
    }

    /**
     * Phones for the home showcase: sold in 2+ stores, one per model, popular brands first, the biggest
     * difference between stores inside each brand. Falls back to editor's picks while only one store is connected.
     */
    public static function showcase(int $n = 6): array
    {
        $by = [];
        foreach (self::$cat['products'] as $k => $p) {
            if (count(array_filter($p['offers'], fn($o) => $o['avail'])) < 2) continue;
            [$lo, , $d] = self::spread($p);
            if ($lo < 1000000) continue;
            $by[$p['brand']][$k] = $d / $lo;
        }
        $out = [];
        foreach (['Apple', 'Samsung', 'Redmi', 'Xiaomi', 'Honor', 'Poco', 'Tecno', 'Vivo', 'Huawei', 'Infinix', 'Realme', 'Oppo'] as $b) {
            if (empty($by[$b])) continue;
            arsort($by[$b]);
            $models = [];
            foreach ($by[$b] as $k => $_) {
                $m = self::$cat['products'][$k]['model'];
                if (isset($models[$m])) continue;
                $models[$m] = true;
                $out[] = $k;
                if (count($models) >= ($b === 'Apple' || $b === 'Samsung' ? 2 : 1)) break;
            }
            if (count($out) >= $n) break;
        }
        return array_slice($out ?: self::picks($n), 0, $n);
    }

    /**
     * Sections that have products, with what the menu and the home page show about them.
     * @return array<string, array{name:string,url:string,ph:string,count:int,shared:int,from:int,stores:int,brands:array<string,int>}>
     */
    public static function sections(): array
    {
        static $memo = [];
        if (isset($memo[self::$lang])) return $memo[self::$lang];
        $out = [];
        foreach (self::$config['kinds'] as $kind => $kc) {
            $prods = self::$cats[$kind]['products'] ?? [];
            if (!$prods || !empty(self::$sectionCfg[$kind]['hidden'])) continue;
            $brands = array_count_values(array_column($prods, 'brand'));
            arsort($brands);
            $stores = []; $shared = 0; $from = 0;
            foreach ($prods as $p) {
                foreach ($p['offers'] as $sid => $_) $stores[$sid] = true;
                if (count($p['offers']) > 1) $shared++;
                $b = Catalog::best($p);
                if ($b && $b[1]['avail'] && ($from === 0 || $b[1]['price'] < $from)) $from = $b[1]['price'];
            }
            $out[$kind] = ['name' => self::kindName($kind), 'url' => self::url($kc['list']), 'ph' => self::asset($kc['ph']), 'group' => $kc['group'],
                'count' => count($prods), 'shared' => $shared, 'from' => $from, 'stores' => count($stores), 'brands' => $brands];
        }
        $pos = array_flip(array_keys(self::$config['kinds'])); // without an admin order: the order of the config
        uksort($out, fn($a, $b) => [(int) (self::$sectionCfg[$a]['order'] ?? 50), $pos[$a]] <=> [(int) (self::$sectionCfg[$b]['order'] ?? 50), $pos[$b]]);
        return $memo[self::$lang] = $out;
    }

    /** Groups with at least one live section: group id => [name, [kind, ...]]. */
    public static function groups(): array
    {
        $out = [];
        foreach (self::sections() as $kind => $s) {
            $g = $s['group'];
            $out[$g] ??= [self::t(self::$config['groups'][$g]['uz'], self::$config['groups'][$g]['ru']), []];
            $out[$g][1][] = $kind;
        }
        return $out;
    }

    /** All products of every section with their own kind set, for cross-section blocks. */
    public static function everything(): array
    {
        $all = [];
        foreach (self::$cats as $c) foreach ($c['products'] as $k => $p) $all[$k] = $p;
        return $all;
    }

    /** Models with the most store visits over the last days (database), key => clicks. Empty when there is no data yet. */
    public static function popular(int $n = 8, int $days = 7): array
    {
        $pdo = Db::get(self::$config);
        if (!$pdo) return [];
        try {
            $since = (new DateTimeImmutable(self::$today ?: 'now'))->modify("-$days days")->format('Y-m-d');
            $st = $pdo->prepare("SELECT pkey, COUNT(DISTINCT vh) n FROM events WHERE type = 'go' AND adm = 0 AND day > ? GROUP BY pkey ORDER BY n DESC LIMIT " . (int) ($n * 2));
            $st->execute([$since]);
            $out = [];
            foreach ($st->fetchAll(PDO::FETCH_KEY_PAIR) as $k => $c) if (self::product((string) $k)) $out[(string) $k] = (int) $c;
            return array_slice($out, 0, $n, true);
        } catch (Throwable) {
            return [];
        }
    }

    /** Price bands of the current section for the filter. */
    public static function bands(): array
    {
        if ($b = self::$config['kinds'][self::$kind]['bands'] ?? null) return $b;
        return self::isTv() ? [[0, 3000000], [3000000, 6000000], [6000000, 10000000], [10000000, 20000000], [20000000, 0]]
            : [[0, 2000000], [2000000, 4000000], [4000000, 8000000], [8000000, 15000000], [15000000, 0]];
    }
    public static function bandLabel(int $a, int $b): string
    {
        return $b === 0 ? self::t(self::mln($a) . ' dan qimmat', 'дороже ' . self::mln($a)) : ($a === 0 ? self::t(self::mln($b) . ' gacha', 'до ' . self::mln($b)) : self::mln($a) . ' – ' . self::mln($b));
    }
    public static function slug(string $s): string { return trim((string) preg_replace('~[^a-z0-9]+~', '-', strtolower($s)), '-'); }
    /** Brand by its URL slug in the current section, or null. */
    public static function brandBySlug(string $slug): ?string
    {
        foreach (self::$cat['products'] as $p) if (self::slug($p['brand']) === $slug) return $p['brand'];
        return null;
    }
    /** Brands that get their own page in the current section: 5+ models. brand => count */
    public static function brandPages(): array
    {
        $c = array_count_values(array_column(self::$cat['products'], 'brand'));
        arsort($c);
        return array_filter($c, fn($n) => $n >= 5);
    }

    /** Link to a brand inside a section: its own page with 5+ models, otherwise the filtered list. */
    public static function brandUrl(string $kind, string $brand): string
    {
        $n = count(array_filter(self::$cats[$kind]['products'] ?? [], fn($p) => $p['brand'] === $brand));
        $list = self::url(self::$config['kinds'][$kind]['list']);
        return $n >= 5 ? $list . self::slug($brand) . '/' : $list . '?brand=' . rawurlencode($brand);
    }

    /** Catalog filters from the query string, cleaned. */
    public static function filterFromQuery(array $q): array
    {
        $str = fn($k, $re) => is_string($q[$k] ?? null) && preg_match($re, $q[$k]) ? $q[$k] : '';
        return ['brand' => mb_substr($str('brand', '~^[\p{L}\p{N} .&+-]{1,40}$~u'), 0, 40), 'price' => $str('price', '~^\d{1,9}-\d{1,9}$~'), 'rom' => $str('rom', '~^\d{1,5}$~'),
            'all' => ($q['all'] ?? '') === '1' ? '1' : '', 'mo' => '',
            'q' => trim($str('q', '~^[\p{L}\p{N} .+/_"″-]{1,60}$~u')), 'store' => isset(self::$config['stores'][$str('store', '~^[a-z]{2,20}$~')]) ? $q['store'] : '', 'two' => ($q['two'] ?? '') === '1' ? '1' : '', 'sort' => in_array($q['sort'] ?? '', ['price', '-price', 'new', 'gap'], true) ? $q['sort'] : 'best',
            'page' => max(1, min(500, (int) ($q['page'] ?? 1)))];
    }

    /** Products of the current section that pass the filters, except the one named in $skip (for facet counts). */
    public static function matching(array $f, string $skip = ''): array
    {
        [$lo, $hi] = $f['price'] !== '' ? array_map('intval', explode('-', $f['price'])) : [0, 0];
        $words = preg_split('~\s+~u', mb_strtolower($f['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
        $out = [];
        foreach (self::$cat['products'] as $k => $p) {
            $b = self::best($p);
            if (($f['two'] ?? '') === '1' && count(self::live($p)) < 2) continue;
            if ($skip !== 'store' && ($f['store'] ?? '') !== '' && !isset($p['offers'][$f['store']])) continue;
            if ($words) {
                $hay = mb_strtolower($p['name'] . ' ' . self::size($p));
                foreach ($words as $w) if (!str_contains($hay, $w)) continue 2;
            }
            if ($skip !== 'brand' && $f['brand'] !== '' && $p['brand'] !== $f['brand']) continue;
            if ($skip !== 'rom' && $f['rom'] !== '' && (string) $p['rom'] !== $f['rom']) continue;
            if ($skip !== 'price' && $f['price'] !== '' && ($b[1]['price'] < $lo || ($hi && $b[1]['price'] >= $hi))) continue;
            if ($f['all'] !== '1' && !$b[1]['avail']) continue;
            if ($f['mo'] === '1' && !self::month($p)) continue;
            $out[$k] = $p;
        }
        return $out;
    }

    /** Filtered and sorted list. */
    public static function filtered(array $f): array
    {
        $list = self::matching($f);
        $key = match ($f['sort']) {
            // Default: models sold in 2+ stores first (there is something to compare), biggest saving first; then the rest by price.
            'best' => fn($p) => [!self::best($p)[1]['avail'], count(self::live($p)) < 2, -self::spread($p)[2], self::low($p)],
            '-price' => fn($p) => [-self::low($p)],
            'new' => fn($p) => [-(int) ($p['first'] ?? 0), self::low($p)],
            'gap' => fn($p) => [-self::spread($p)[2], self::low($p)],
            default => fn($p) => [!self::best($p)[1]['avail'], self::low($p)],
        };
        uasort($list, fn($a, $b) => $key($a) <=> $key($b));
        return $list;
    }

    /** URL of the current section list with filters (only non-default values). A brand with its own page gets that page. */
    public static function listUrl(array $f, array $change = []): string
    {
        $f = array_merge($f, $change);
        $own = ($f['brand'] ?? '') !== '' && isset(self::brandPages()[$f['brand']]);
        $base = self::list() . ($own ? self::slug($f['brand']) . '/' : '');
        $q = [];
        foreach (['brand', 'q', 'price', 'rom', 'store', 'two', 'all', 'mo', 'sort', 'page'] as $k) {
            $v = (string) ($f[$k] ?? '');
            if ($v === '' || ($k === 'sort' && $v === 'best') || ($k === 'page' && $v === '1') || ($k === 'brand' && $own)) continue;
            $q[$k] = $v;
        }
        return $base . ($q ? '?' . http_build_query($q) : '');
    }

    /** Key specs of a model: [[label, value], ...]; empty until the cron has read its store page. */
    public static function specs(array $p): array
    {
        static $mem = [];
        $kind = $p['kind'] ?? self::$kind;
        $mem[$kind] ??= (new Store(self::$config['storage']))->load('specs_' . $kind) ?? [];
        $e = $mem[$kind][$p['key'] ?? ''] ?? null;
        return $e ? Specs::rows($kind, $e, self::$lang) : [];
    }

    /** Biggest differences between stores (absolute): key => difference. */
    public static function gaps(int $n = 12): array
    {
        $out = [];
        foreach (self::$cat['products'] as $k => $p) {
            [$lo, , $d] = self::spread($p);
            if ($d > 0 && $d < $lo) $out[$k] = $d;
        }
        arsort($out);
        return array_slice($out, 0, $n, true);
    }

    /** Image URL of a product: our thumbnail, the store's photo, or the placeholder. */
    public static function src(array $p): string
    {
        $local = __DIR__ . '/../media/p/' . ($p['key'] ?? '') . '.webp';
        if (isset($p['key']) && is_file($local) && ($p['thumb_src'] ?? '') === ($p['image'] ?? '')) return '/media/p/' . $p['key'] . '.webp?v=' . filemtime($local);
        return ($p['image'] ?? null) ?: self::ph($p);
    }
    /** Our own picture for a product without a photo: one per section, in the site's style. */
    public static function ph(array $p): string { return self::asset(self::$config['kinds'][$p['kind'] ?? 'phones']['ph'] ?? 'img/phone.svg'); }
    public static function img(array $p, int $w, int $h, string $cls = ''): string
    {
        $src = $p['image'] ?? null;
        $local = __DIR__ . '/../media/p/' . ($p['key'] ?? '') . '.webp';
        if (isset($p['key']) && is_file($local) && ($p['thumb_src'] ?? '') === ($p['image'] ?? '')) $src = '/media/p/' . $p['key'] . '.webp?v=' . filemtime($local);
        $alt = e($p['name'] . ' ' . self::size($p));
        if (!$src) return '<img' . ($cls ? " class=\"$cls\"" : '') . ' src="' . self::ph($p) . '" width="' . $w . '" height="' . $h . '" alt="' . $alt . '">';
        // data-ph: our own picture when the store's photo fails to load (site.js).
        return '<img' . ($cls ? " class=\"$cls\"" : '') . ' src="' . e($src) . '" data-ph="' . self::ph($p) . '" width="' . $w . '" height="' . $h . '" alt="' . $alt . '" loading="lazy" decoding="async" referrerpolicy="no-referrer">';
    }
}
