<?php
declare(strict_types=1);

namespace App;

use App\Http\Response;

/** Public pages built from the database. */
final class Pages
{
    private const PER_PAGE = 36;

    /** @param array<string,mixed> $config @param array<string,string> $query */
    public function __construct(private Repo $repo, private Lang $L, private View $view, private array $config, private array $query)
    {
    }

    private function page(string $template, array $vars, int $status = 200): Response
    {
        $vars += ['stores' => $this->repo->stores(), 'repo' => $this->repo, 'cats' => $this->repo->categories()];
        return new Response($status, $this->view->render($template, $vars));
    }

    public function home(): Response
    {
        $L = $this->L;
        $tot = $this->repo->totals();
        $seo = $this->repo->seo('home', $L->code);
        return $this->page('home', [
            'title'       => $seo['title'] ?? $L->t('home_title'),
            'description' => $seo['description'] ?? $L->t('home_desc'),
            'canonical'   => $L->url('/'),
            'alternates'  => Url::alternates(static fn ($l) => Lang::urlFor($l, '/')),
            'totals'      => $tot,
            'savings'     => $this->repo->biggestSavings(6),
            'drops'       => $this->repo->priceDrops(7, 5),
            'popular'     => $this->repo->models([], 10),
            'brands'      => $this->repo->brands(),
            'seo'         => $seo,
            'jsonld'      => [
                '@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'Arzonbek', 'url' => $this->config['base_url'] . $L->url('/'),
                'potentialAction' => ['@type' => 'SearchAction', 'target' => $this->config['base_url'] . Url::search($L->code) . '?q={q}', 'query-input' => 'required name=q'],
            ],
        ]);
    }

    public function category(string $slug): ?Response
    {
        $cat = $this->repo->categoryBySlug($this->L->code, $slug);
        if (!$cat) {
            return null;
        }
        return $this->listing($cat, null);
    }

    public function brand(string $slug): ?Response
    {
        $brand = $this->repo->brandBySlug($slug);
        $cat = $this->repo->categoryBySlug('uz', 'smartfonlar');
        if (!$brand || !$cat) {
            return null;
        }
        return $this->listing($cat, $brand);
    }

    /** Category or brand listing with filters. Filtered and paged views are noindex; the canonical is the clean URL. */
    private function listing(array $cat, ?array $brand): ?Response
    {
        $L = $this->L;
        $f = ['category' => (int) $cat['id']];
        if ($brand) {
            $f['brand'] = (int) $brand['id'];
        } elseif (($b = $this->query['brand'] ?? '') !== '' && ($br = $this->repo->brandBySlug($b))) {
            $f['brand'] = (int) $br['id'];
        }
        if (ctype_digit($this->query['mem'] ?? '')) {
            $f['storage'] = (int) $this->query['mem'];
        }
        $sort = in_array($this->query['sort'] ?? '', ['cheap', 'expensive'], true) ? $this->query['sort'] : '';
        $f['sort'] = $sort;
        $pageNo = max(1, (int) ($this->query['p'] ?? 1));
        $total = $this->repo->countModels($f);
        if ($brand && $total === 0) {
            return null; // a brand without live models has no page
        }
        $pages = max(1, (int) ceil($total / self::PER_PAGE));
        if ($pageNo > $pages) {
            return null;
        }
        $models = $this->repo->models($f, self::PER_PAGE, ($pageNo - 1) * self::PER_PAGE);
        $minPrice = $models ? min(array_filter(array_column($models, 'min_price')) ?: [0]) : 0;
        $stores = count($this->repo->stores());
        $name = $cat[$L->code === 'ru' ? 'name_ru' : 'name_uz'];
        $filtered = isset($this->query['brand']) || isset($this->query['mem']) || $sort !== '' || $pageNo > 1;
        if ($brand) {
            $key = 'brand:' . $brand['slug'];
            $path = static fn ($l) => Url::brand($l, $brand['slug']);
            $vars = ['brand' => $brand['name'], 'n' => $L->count('models', $total), 'min' => $L->price($minPrice ?: null)];
            $title = $L->t('brand_title', $vars);
            $desc = $L->t('brand_desc', $vars);
            $h1 = $L->t('brand_h1', $vars);
        } else {
            $key = 'category:' . $cat['id'];
            $path = static fn ($l) => Url::category($l, $cat);
            $vars = ['name' => $name, 'name_l' => mb_strtolower($name), 'n' => $L->count('models', $total), 'stores' => $L->count('stores', $stores), 'min' => $L->price($minPrice ?: null)];
            $title = $L->t('cat_title', $vars);
            $desc = $L->t('cat_desc', $vars);
            $h1 = $L->t('cat_h1', $vars);
        }
        $seo = $this->repo->seo($key, $L->code);
        return $this->page('listing', [
            'title'       => $seo['title'] ?? $title,
            'description' => $seo['description'] ?? $desc,
            'h1'          => $seo['h1'] ?? $h1,
            'seo'         => $seo,
            'canonical'   => $path($L->code),
            'robots'      => $filtered ? 'noindex,follow' : 'index,follow',
            'alternates'  => Url::alternates($path),
            'cat'         => $cat,
            'brandRow'    => $brand,
            'models'      => $models,
            'total'       => $total,
            'pageNo'      => $pageNo,
            'pages'       => $pages,
            'filters'     => $f,
            'query'       => $this->query,
            'brands'      => $brand ? [] : $this->repo->brands((int) $cat['id']),
            'storages'    => $this->repo->storages($f),
            'basePath'    => $path($L->code),
            'crumbs'      => $brand ? [[$name, Url::category($L->code, $cat)], [$brand['name'], null]] : [[$name, null]],
        ]);
    }

    public function model(string $catSlug, string $slug): ?Response
    {
        $L = $this->L;
        $cat = $this->repo->categoryBySlug($L->code, $catSlug);
        $m = $this->repo->modelBySlug($slug);
        if (!$cat || !$m || (int) $m['category_id'] !== (int) $cat['id']) {
            return null;
        }
        $m += ['slug_uz' => $cat['slug_uz'], 'slug_ru' => $cat['slug_ru']];
        $offers = $this->repo->offers((int) $m['id']);
        $live = array_values(array_filter($offers, static fn ($o) => (int) $o['in_stock'] === 1));
        $best = $live[0] ?? null;
        $chart = $this->repo->chart((int) $m['id'], 90);
        $storeCount = count(array_unique(array_column($live, 'store_slug')));
        $vars = ['name' => $m['name'], 'min' => $L->price($best ? (int) $best['price'] : null), 'store' => $best['store'] ?? '',
            'n' => $L->count('stores', $storeCount), 'k' => $storeCount];
        $path = static fn ($l) => Url::model($l, $m);
        $seo = $this->repo->seo('model:' . $m['id'], $L->code);
        $catName = $cat[$L->code === 'ru' ? 'name_ru' : 'name_uz'];
        $jsonld = [[
            '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $m['name'],
            'brand' => ['@type' => 'Brand', 'name' => $m['brand']], 'image' => $m['image_url'] ?: null, 'url' => $this->config['base_url'] . $path($L->code),
        ] + ($best ? ['offers' => [
            '@type' => 'AggregateOffer', 'priceCurrency' => 'UZS', 'lowPrice' => (int) $best['price'],
            'highPrice' => (int) max(array_column($live, 'price')), 'offerCount' => count($live),
        ]] : []), [
            '@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => $L->t('crumb_home'), 'item' => $this->config['base_url'] . $L->url('/')],
                ['@type' => 'ListItem', 'position' => 2, 'name' => $catName, 'item' => $this->config['base_url'] . Url::category($L->code, $cat)],
                ['@type' => 'ListItem', 'position' => 3, 'name' => $m['brand'], 'item' => $this->config['base_url'] . Url::brand($L->code, $m['brand_slug'])],
                ['@type' => 'ListItem', 'position' => 4, 'name' => $m['name']],
            ],
        ]];
        return $this->page('model', [
            'title'       => $seo['title'] ?? $L->t($best ? 'model_title' : 'model_title_na', $vars),
            'description' => $seo['description'] ?? $L->t('model_desc', $vars),
            'h1'          => $seo['h1'] ?? $L->t('model_h1', $vars),
            'seo'         => $seo,
            'canonical'   => $path($L->code),
            // A model nobody sells is kept (bookmarks, subscriptions) but not indexed: no thin pages in search.
            'robots'      => $best ? 'index,follow' : 'noindex,follow',
            'alternates'  => Url::alternates($path),
            'm'           => $m,
            'offers'      => $offers,
            'best'        => $best,
            'live'        => $live,
            'chart'       => $chart,
            'siblings'    => $this->repo->siblings($m),
            'facts'       => $this->facts($live, $chart),
            'cat'         => $cat,
            'jsonld'      => $jsonld,
            'ad'          => $this->repo->ad('model', $L->code),
            'crumbs'      => [[$catName, Url::category($L->code, $cat)], [$m['brand'], Url::brand($L->code, $m['brand_slug'])], [$m['name'], null]],
        ]);
    }

    /** Short, data-driven sentences that make a model page useful on its own. @return list<string> */
    private function facts(array $live, array $chart): array
    {
        $L = $this->L;
        $out = [];
        if (count($live) >= 2) {
            $min = (int) $live[0]['price'];
            $max = (int) max(array_column($live, 'price'));
            if ($max > $min) {
                $out[] = $L->t('fact_range', ['min' => $L->price($min), 'max' => $L->price($max), 'diff' => $L->price($max - $min)]);
            }
        } elseif (count($live) === 1) {
            $out[] = $L->t('fact_one', ['store' => $live[0]['store'], 'min' => $L->price((int) $live[0]['price'])]);
        }
        if (count($chart) >= 2) {
            $first = $chart[0];
            $last = $chart[count($chart) - 1];
            $days = max(1, (int) round((strtotime($last['day']) - strtotime($first['day'])) / 86400));
            $diff = $last['min_price'] - $first['min_price'];
            $out[] = $diff < 0 ? $L->t('fact_change_dn', ['days' => $L->count('days', $days), 'sum' => $L->price(-$diff)])
                : ($diff > 0 ? $L->t('fact_change_up', ['days' => $L->count('days', $days), 'sum' => $L->price($diff)])
                : $L->t('fact_stable', ['days' => $L->count('days', $days)]));
            $low = $chart[array_search(min(array_column($chart, 'min_price')), array_column($chart, 'min_price'), true)];
            $out[] = $L->t('fact_low', ['sum' => $L->price($low['min_price']), 'date' => date('d.m.Y', strtotime($low['day']))]);
        }
        return $out;
    }

    public function cheap(): Response
    {
        $L = $this->L;
        $path = static fn ($l) => Url::cheap($l);
        $seo = $this->repo->seo('cheap', $L->code);
        return $this->page('cheap', [
            'title'       => $seo['title'] ?? $L->t('cheap_title'),
            'description' => $seo['description'] ?? $L->t('cheap_desc'),
            'h1'          => $seo['h1'] ?? $L->t('cheap_h1'),
            'seo'         => $seo,
            'canonical'   => $path($L->code),
            'alternates'  => Url::alternates($path),
            'drops'       => $this->repo->priceDrops(7, 24),
            'savings'     => $this->repo->biggestSavings(12),
            'budget'      => $this->repo->models(['sort' => 'cheap'], 12),
            'crumbs'      => [[$L->t('cheap_h1'), null]],
        ]);
    }

    public function search(): Response
    {
        $L = $this->L;
        $q = mb_substr(trim((string) ($this->query['q'] ?? '')), 0, 60);
        $models = $q !== '' ? $this->repo->models(['q' => $q], 48) : [];
        return $this->page('search', [
            'title'       => $L->t('search_title', ['q' => $q]),
            'description' => $L->t('home_desc'),
            'h1'          => $L->t('search_h1', ['q' => $q]),
            'robots'      => 'noindex,follow',
            'alternates'  => Url::alternates(static fn ($l) => Url::search($l, $q)),
            'q'           => $q,
            'models'      => $models,
            'crumbs'      => [[$L->t('search_btn'), null]],
        ]);
    }

    public function about(): Response
    {
        $L = $this->L;
        $path = static fn ($l) => Url::about($l);
        $seo = $this->repo->seo('about', $L->code);
        return $this->page('about', [
            'title'       => $seo['title'] ?? $L->t('about_title'),
            'description' => $seo['description'] ?? $L->t('about_desc'),
            'h1'          => $seo['h1'] ?? $L->t('about_h1'),
            'seo'         => $seo,
            'canonical'   => $path($L->code),
            'alternates'  => Url::alternates($path),
            'totals'      => $this->repo->totals(),
            'crumbs'      => [[$L->t('about_h1'), null]],
        ]);
    }

    public function sitemap(): Response
    {
        $base = $this->config['base_url'];
        $urls = [];
        $add = static function (callable $path, string $prio, ?string $mod = null) use (&$urls, $base): void {
            foreach (['uz', 'ru'] as $l) {
                $urls[] = ['loc' => $base . $path($l), 'alt' => ['uz' => $base . $path('uz'), 'ru' => $base . $path('ru')], 'prio' => $prio, 'mod' => $mod];
            }
        };
        $add(static fn ($l) => Lang::urlFor($l, '/'), '1.0');
        $add(static fn ($l) => Url::cheap($l), '0.8');
        $add(static fn ($l) => Url::about($l), '0.3');
        foreach ($this->repo->categories() as $c) {
            $add(static fn ($l) => Url::category($l, $c), '0.9');
        }
        foreach ($this->repo->brands() as $b) {
            $add(static fn ($l) => Url::brand($l, $b['slug']), '0.7');
        }
        foreach ($this->repo->sitemapModels() as $m) {
            $add(static fn ($l) => Url::model($l, $m), '0.6', substr((string) $m['updated_at'], 0, 10));
        }
        $x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        foreach ($urls as $u) {
            $x .= '<url><loc>' . e($u['loc']) . '</loc>';
            foreach ($u['alt'] as $hl => $href) {
                $x .= '<xhtml:link rel="alternate" hreflang="' . $hl . '" href="' . e($href) . '"/>';
            }
            $x .= ($u['mod'] ? '<lastmod>' . $u['mod'] . '</lastmod>' : '') . '<priority>' . $u['prio'] . '</priority></url>' . "\n";
        }
        return Response::text($x . '</urlset>' . "\n", 'application/xml');
    }
}
