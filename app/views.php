<?php
/** Public pages built from storage/phones.json. Markup and classes follow the approved showroom design. */
declare(strict_types=1);

require_once __DIR__ . '/Support.php';

function v_two(string $a, string $b, string $tag = 'h2', string $id = ''): string
{
    return "<$tag class=\"two\"" . ($id ? " id=\"$id\"" : '') . '>' . e($a) . ' <span>' . e($b) . "</span></$tag>";
}

function v_mascot(int $w = 201, int $h = 260, string $cls = ''): string
{
    return '<img' . ($cls ? " class=\"$cls\"" : '') . ' src="' . W::asset('img/arzonbek.svg') . '" width="' . $w . '" height="' . $h . '" alt="Arzonbek">';
}

/** Product card. $badge: true = price drop badge when history has one. */
function v_card(string $key, array $p, bool $compare = false): string
{
    [$sid, $o] = W::best($p);
    $href = W::item($key);
    $badge = (!$o['avail'] ? '<span class="badge badge--grey">' . e(W::t('Sotuvda yo‘q', 'Нет в наличии')) . '</span>' : (W::spec($p) === '' ? '' : '<span class="badge badge--plain">' . e(W::spec($p)) . '</span>'));
    $n = count($p['offers']);
    $d = W::spread($p)[2];
    $mo = W::month($p);
    return '<article class="card" data-brand="' . e($p['brand']) . '" data-price="' . $o['price'] . '" data-rom="' . $p['rom'] . '" data-avail="' . ($o['avail'] ? 1 : 0) . '" data-month="' . ($mo ? 1 : 0) . '" data-new="' . (int) ($p['first'] ?? 0) . '">'
        . '<div class="card__top">' . $badge . '<span class="card__acts">' . v_favbtn($key, $p) . v_cmpbtn($key, $p) . '</span></div>'
        . '<a href="' . $href . '" class="card__img" tabindex="-1" aria-hidden="true">' . W::img($p, 240, 240) . '</a>'
        . '<h3><a href="' . $href . '">' . e($p['name']) . ' <span>' . e(W::size($p)) . '</span></a></h3>'
        . '<p class="card__price"><b>' . ($n > 1 ? W::from($o['price']) : W::price($o['price'])) . '</b>' . ($mo ? '<small class="card__mo">' . e(W::perMonth($mo[0])) . '</small>' : '') . '</p>'
        . v_dots($p)
        . ($compare ? v_stores_mini($p) : '')
        . '<p class="muted">' . W::inStores($n) . ($d > 0 ? ' · <span class="gap">' . e(W::t(W::mln($d) . ' farq', 'разница ' . W::mln($d))) . '</span>' : '<span class="card__ago"> · ' . W::ago((int) $o['seen']) . '</span>') . '</p>'
        . '<a class="pill pill--blue" href="' . $href . '">' . e(W::t('Narxlarni ko‘rish', 'Смотреть цены')) . '</a></article>';
}

/** The three cheapest stores of a model with their prices, and how much the cheapest saves. */
function v_stores_mini(array $p): string
{
    $offers = W::live($p);
    uasort($offers, fn($a, $b) => $a['price'] <=> $b['price']);
    $low = reset($offers)['price'];
    $h = '<ul class="cp">';
    foreach (array_slice($offers, 0, 3, true) as $sid => $o) {
        $d = $o['price'] - $low;
        $h .= '<li' . ($d === 0 ? ' class="is-low"' : '') . '>' . W::av($sid) . '<span>' . e(W::store($sid)['name']) . '</span>' . ($d > 0 ? '<em>+' . e(W::mln($d)) . '</em>' : '') . '<b>' . e(W::price($o['price'])) . '</b></li>';
    }
    $n = count($offers);
    $h .= '<li class="cp__more">' . e($n > 3 ? W::t('yana ' . ($n - 3) . ' ta do‘konda', 'ещё в ' . ($n - 3) . ' маг.') : ($n === 1 ? W::t('hozircha bitta do‘konda', 'пока в одном магазине') : '')) . '</li></ul>';
    $gap = W::spread($p)[2];
    return $h . ($gap > 0 ? '<span class="save">' . e(W::t(W::mln($gap) . ' gacha tejang', 'выгода до ' . W::mln($gap))) . '</span>' : '');
}

/** Small coloured dots of the stores that sell the phone, cheapest first. One store: shown only in the section list. */
function v_dots(array $p): string
{
    $h = '<p class="dots' . (count($p['offers']) < 2 ? ' dots--one' : '') . '">';
    foreach (Catalog::offers($p) as $s => $o) $h .= '<span style="--c:' . e(W::store($s)['color']) . '"><i></i>' . e(W::store($s)['name']) . ' <b>' . e(W::mln($o['price'])) . '</b></span>';
    return $h . '</p>';
}

/** Lowest-price history chart (SVG), or null when there are fewer than 2 days. */
function v_chart(string $key, int $W = 640): ?string
{
    $h = W::$hist[$key] ?? [];
    if (count($h) < 5) return null; // a line needs a few days to mean something
    $h = array_slice($h, -90, null, true);
    $dates = array_keys($h); $vals = array_values($h); $n = count($vals);
    $lo = min($vals); $hi = max($vals);
    if ($hi === $lo) { $lo = (int) ($lo * 0.97); $hi = (int) ($hi * 1.03); }
    $pad = ($hi - $lo) * 0.12; $lo -= $pad; $hi += $pad;
    $H = 240; $L = 84; $R = 14; $T = 10; $B = 28;
    $x = fn(int $i) => round($L + ($n === 1 ? 0 : $i * ($W - $L - $R) / ($n - 1)), 1);
    $y = fn(float $v) => round($T + ($hi - $v) * ($H - $T - $B) / ($hi - $lo), 1);
    $s = '';
    for ($g = 0; $g <= 3; $g++) {
        $v = $lo + ($hi - $lo) * $g / 3;
        $s .= '<path class="grid" d="M' . $L . ' ' . $y($v) . 'H' . ($W - $R) . '"/><text x="' . ($L - 8) . '" y="' . ($y($v) + 4) . '" text-anchor="end">' . e(W::mln((int) $v)) . '</text>';
    }
    foreach (array_unique([0, intdiv($n - 1, 2), $n - 1]) as $i) {
        $a = $i === 0 ? 'start' : ($i === $n - 1 ? 'end' : 'middle');
        $s .= '<text x="' . $x($i) . '" y="' . ($H - 6) . '" text-anchor="' . $a . '">' . e(date('d.m', strtotime($dates[$i]))) . '</text>';
    }
    $pts = [];
    foreach ($vals as $i => $v) $pts[] = $x($i) . ' ' . $y($v);
    $s .= '<path class="min" pathLength="1" d="M' . implode(' L', $pts) . '"/><circle cx="' . $x($n - 1) . '" cy="' . $y($vals[$n - 1]) . '" r="6"/>';
    return '<svg class="chart' . ($W > 640 ? ' chart--wide' : '') . '" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e(W::t('Eng arzon narx tarixi', 'История минимальной цены')) . '">' . $s . '</svg>';
}

/** Store price bars: one bar per store, the cheapest is green. Width is relative to the highest price. */
function v_bars(array $p, string $key, int $limit = 0): string
{
    $offers = W::live($p);
    $rest = $limit && count($offers) > $limit ? count($offers) - $limit : 0;
    if ($rest) $offers = array_slice($offers, 0, $limit, true);
    $hi = max(array_column($offers, 'price')) ?: 1;
    $lo = min(array_column($offers, 'price'));
    $h = '<ul class="bars">';
    foreach ($offers as $s => $o) {
        $w = max(18, round($o['price'] / $hi * 100));
        $h .= '<li' . ($o['price'] === $lo && count($offers) > 1 ? ' class="is-best"' : '') . '><span class="bars__n">' . W::av($s) . e(W::store($s)['name']) . '</span>'
            . '<span class="bars__t"><i style="--w:' . $w . '%"></i></span><b>' . e(W::mln($o['price'])) . '</b></li>';
    }
    if ($rest) $h .= '<li class="bars__rest">' . e(W::t("va yana $rest ta do‘kon qimmatroq", 'и ещё ' . $rest . ' ' . W::plural($rest, 'магазин', 'магазина', 'магазинов') . ' дороже')) . '</li>';
    return $h . '</ul>';
}

/** Home showcase: tabs of phones, each with photo, store prices and a price chart. */
function v_showcase(?array $items = null): string
{
    $home = $items !== null; // home: one pick per section, [kind => key]
    $items ??= array_fill_keys(W::showcase(6), W::$kind); // key => kind
    if (!$items) return '';
    $was = W::$kind;
    $tabs = ''; $panels = ''; $i = -1;
    foreach ($items as $k => $kind) {
        $i++;
        $k = (string) $k;
        W::useKind($kind);
        $p = W::product($k);
        $offers = W::live($p);
        [$lo, $hi, $d] = W::spread($p);
        $href = W::item($k);
        $id = 'sc-' . $i;
        $tabs .= '<button type="button" role="tab" id="t-' . $id . '" aria-controls="' . $id . '" aria-selected="' . ($i ? 'false' : 'true') . '"' . ($i ? ' tabindex="-1"' : '') . '>' . ($home ? e(W::kindName($kind)) : e($p['model']) . ' <small>' . e(W::size($p)) . '</small>') . '</button>';
        $rows = ''; $j = 0; $more = count($offers) - 4;
        foreach ($offers as $s => $o) {
            if ($j === 4) $rows .= '<details class="rows__more"><summary>' . e(W::t("Yana $more ta do‘kon", 'Ещё ' . $more . ' ' . W::plural($more, 'магазин', 'магазина', 'магазинов'))) . '</summary><div class="rows">';
            $rows .= '<a class="orow' . ($j === 0 && count($offers) > 1 ? ' is-best' : '') . '" href="' . W::go($s, $k) . '" rel="nofollow noopener" target="_blank">' . W::av($s)
                // marketplaces count every seller listing as a colour: "102 colours" misleads, so large counts are hidden
                . '<span class="orow__n"><b>' . e(W::store($s)['name']) . '</b><small>' . e(W::ago((int) $o['seen'])) . '</small></span>'
                . '<span class="orow__p"><b>' . W::price($o['price']) . '</b>' . ($j === 0 && $d > 0 ? '<small>' . e(W::t('eng arzoni', 'дешевле всех')) . '</small>' : ($d > 0 ? '<small>+' . e(W::mln($o['price'] - $lo)) . '</small>' : '')) . '</span><i aria-hidden="true">↗</i></a>';
            $j++;
        }
        if ($j > 4) $rows .= '</div></details>';
        $chart = v_chart($k);
        $sibs = W::siblings($p);
        $mem = '';
        if (count($sibs) > 1) {
            $mx = max(array_map(fn($q) => W::low($q), $sibs)) ?: 1;
            $mem = '<h3 class="panel__h">' . e(W::t('Xotira bo‘yicha narx', 'Цена по объёму памяти')) . '</h3><ul class="bars bars--mem">';
            foreach ($sibs as $sk => $q) {
                $mem .= '<li' . ($sk === $k ? ' class="is-cur"' : '') . '><a class="bars__n" href="' . W::item($sk) . '">' . e(W::spec($q)) . '</a><span class="bars__t"><i style="--w:' . max(18, round(W::low($q) / $mx * 100)) . '%"></i></span><b>' . e(W::mln(W::low($q))) . '</b></li>';
            }
            $mem .= '</ul>';
        }
        $panels .= '<div class="top__panel" role="tabpanel" id="' . $id . '" aria-labelledby="t-' . $id . '"' . ($i ? ' hidden' : '') . '>'
            . '<a class="top__prod" href="' . $href . '">' . W::img($p, 260, 260) . '<span class="top__text"><b class="top__name">' . e($p['name']) . '</b><span class="muted">' . e(W::spec($p)) . ' · ' . W::inStores(count($offers)) . '</span>'
            . '<b class="top__from">' . W::from($lo) . '</b></span></a>'
            . '<div class="panel"><h2>' . e(W::t('Do‘konlardagi narxlar', 'Цены в магазинах')) . '</h2><div class="rows">' . $rows . '</div>'
            . ($d > 0 ? '<p class="save">' . e(W::t('Arzonbek bilan ' . W::price($d) . ' tejaysiz', 'С Arzonbek экономия ' . W::price($d))) . '</p>' : '')
            . '<a class="pill pill--blue" href="' . $href . '">' . e(W::t('Batafsil ko‘rish', 'Подробнее')) . '</a></div>'
            . '<div class="panel"><h2>' . e(W::t('Narx grafigi', 'График цен')) . '</h2>'
            . ($chart ? '<div class="legend"><span>' . e(W::t('Eng arzon narx', 'Минимальная цена')) . '</span></div>' . $chart : v_bars($p, $k, 5)
                . '<div class="stats"><div><small>' . e(W::t('Eng arzon', 'Минимум')) . '</small><b>' . e(W::mln($lo)) . '</b></div><div><small>' . e(W::t('Farq', 'Разница')) . '</small><b>' . ($d > 0 ? e(W::mln($d)) . ' · ' . round($d / $hi * 100) . '%' : '—') . '</b></div></div>')
            . $mem . '</div></div>';
    }
    W::useKind($was);
    return '<div class="top__head"><div class="tabs" role="tablist" aria-label="' . e($home ? W::t('Bo‘limlar bo‘yicha tanlov', 'Выбор по разделам') : W::t('Mashhur telefonlar', 'Популярные телефоны')) . '">' . $tabs . '</div></div>' . $panels;
}

/** The sections the home page works with today: phones and nine more that change daily, so the page stays light. @return string[] */
function v_day_kinds(?int $day = null, int $n = 10): array
{
    $day ??= intdiv(time() + 5 * 3600, 86400); // days in Tashkent
    $kinds = array_keys(W::sections());
    if (count($kinds) <= $n) return $kinds;
    $rest = array_slice($kinds, 1);
    $from = $day * ($n - 1) % count($rest);
    return array_merge([$kinds[0]], array_slice(array_merge($rest, $rest), $from, $n - 1));
}

/** @param array<string, array> $models the models of one section or brand page */
function v_intro(string $title, array $models): string
{
    $low = 0; $shared = 0; $stores = []; $gap = 0; $who = null;
    foreach ($models as $p) {
        $live = W::live($p);
        if (!$live) continue;
        $stores += $live;
        [$lo, , $d] = W::spread($p);
        if ($low === 0 || $lo < $low) $low = $lo;
        if (count($live) < 2) continue;
        $shared++;
        // A wider gap than a third is more often a store's mistake than a bargain.
        if ($d > $gap && $d <= $lo * 0.35) { $gap = $d; $who = $p; }
    }
    $n = count($models); $s = count($stores);
    if (!$low || $s < 2) return ''; // one store: nothing is compared
    $text = W::t("$title: $n ta model, $s ta do‘kon narxi solishtiriladi. Eng arzoni " . W::price($low) . '.',
        "$title: $n " . W::plural($n, 'модель', 'модели', 'моделей') . ", цены из $s " . W::plural($s, 'магазина', 'магазинов', 'магазинов') . '. Самая низкая цена ' . W::price($low) . '.');
    if ($who) {
        $name = trim($who['name'] . ' ' . W::size($who));
        $text .= ' ' . W::t("$shared ta model ikki va undan ko‘p do‘konda bor. Hozir eng katta farq: $name, " . W::mln($gap) . ' so‘m.',
            "В двух и более магазинах есть $shared " . W::plural($shared, 'модель', 'модели', 'моделей') . ". Сейчас самая большая разница: $name, " . W::mln($gap) . ' сум.');
    }
    return $text;
}

/** Home picks: one product per section, a different one every day out of its ten best-sold ones. [key => kind] */
function v_home_picks(?int $day = null): array
{
    $day ??= intdiv(time() + 5 * 3600, 86400); // days in Tashkent
    $was = W::$kind;
    $out = [];
    $skip = W::$config['home_photo_skip'] ?? [];
    // The photo shown is the cheapest offer's; stores in home_photo_skip often upload text-filled infographics, not product shots.
    $clean = function (array $p) use ($skip): bool {
        foreach (Catalog::offers($p) as $s => $o) if (!empty($o['image'])) return !in_array($s, $skip, true);
        return false;
    };
    foreach (v_day_kinds($day) as $kind) {
        W::useKind($kind);
        $good = [];
        $pool = $kind === 'phones' ? W::showcase(30) : array_keys(W::$cat['products']);
        foreach ($pool as $i => $k) {
            $p = W::$cat['products'][$k] ?? null;
            if (!$p || !$clean($p) || empty($p['image'])) continue;
            $n = count(array_filter($p['offers'], fn($o) => $o['avail']));
            if ($n < 2) continue;
            [$lo, , $d] = W::spread($p);
            // A gap over half the price is more likely a store's mistake than a bargain: such a model goes last.
            $good[$k] = $kind === 'phones' ? [$d <= $lo / 2, -$i] : [$d <= $lo / 2, $n, $d];
        }
        arsort($good);
        $top = array_slice(array_keys($good), 0, 10);
        if ($top) $out[(string) $top[$day % count($top)]] = $kind;
    }
    W::useKind($was);
    return $out;
}

/** Running line: the biggest differences between stores right now, every section. */
function v_ticker(): string
{
    $gaps = [];
    $was = W::$kind;
    foreach (array_keys(W::sections()) as $kind) { W::useKind($kind); $gaps += W::gaps(8); }
    W::useKind($was);
    arsort($gaps);
    $gaps = array_slice($gaps, 0, 14, true);
    if (count($gaps) < 3) return '';
    $items = '';
    foreach ($gaps as $k => $d) {
        $p = W::product($k);
        [$sid] = W::best($p);
        $items .= '<a href="' . W::item($k) . '"><b>' . e($p['name'] . ' ' . W::size($p)) . '</b> ' . e(W::t(W::store($sid)['name'] . 'da ' . W::mln($d) . ' arzonroq', 'в ' . W::store($sid)['name'] . ' дешевле на ' . W::mln($d))) . '</a>';
    }
    return '<section class="ticker" aria-label="' . e(W::t('Do‘konlar orasidagi eng katta farqlar', 'Самая большая разница между магазинами')) . '"><span class="ticker__l">' . v_mascot(28, 36) . e(W::t('Arzonbek topdi', 'Arzonbek нашёл')) . '</span>'
        . '<div class="ticker__m"><div class="ticker__in">' . $items . '</div><div class="ticker__in" aria-hidden="true">' . preg_replace('~<a ~', '<a tabindex="-1" ', $items) . '</div></div></section>';
}

/** Search form: the header one and the big one on the home page share the same behaviour (site.js). */
function v_search(string $id, string $cls = ''): string
{
    return '<form class="search' . ($cls ? " $cls" : '') . '" role="search" autocomplete="off" action="' . W::url() . '">'
        . '<label class="sr" for="' . $id . '">' . e(W::t('Mahsulot qidirish', 'Поиск товара')) . '</label>'
        . '<svg class="search__ic" viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="7" fill="none" stroke="currentColor" stroke-width="2.2"/><path d="M16.5 16.5L21 21" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>'
        . '<input id="' . $id . '" class="search__q" type="search" placeholder="' . e(W::t('Qidiruv: iPhone 17, Samsung 55″, Redmi…', 'Поиск: iPhone 17, Samsung 55″, Redmi…')) . '" aria-autocomplete="list" aria-controls="' . $id . '-sg">'
        . ($cls ? '' : '<kbd class="search__kbd" aria-hidden="true">/</kbd>')
        . '<button class="search__go" aria-label="' . e(W::t('Qidirish', 'Найти')) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12h13M13 6l6 6-6 6" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"/></svg></button>'
        . '<div class="suggest" id="' . $id . '-sg" role="listbox" hidden data-api="' . W::url('api/search') . '" data-empty="' . e(W::t('Hech narsa topilmadi. Boshqacha yozib ko‘ring.', 'Ничего не нашлось. Попробуйте иначе.')) . '" data-stores="' . e(W::t('{n} ta do‘kon', '{n} магазин|{n} магазина|{n} магазинов')) . '"></div></form>';
}

/** Section tiles grouped like the catalog menu. $compact: the menu version (with brands). */
function v_sections(): string
{
    $h = '';
    foreach (W::sections() as $s) $h .= '<a class="tile7" href="' . $s['url'] . '"><img src="' . $s['ph'] . '" alt="" width="72" height="62" loading="lazy"><span><b>' . e($s['name']) . '</b><small>' . e(W::t($s['count'] . ' ta model', $s['count'] . ' ' . W::plural($s['count'], 'модель', 'модели', 'моделей'))) . '</small></span></a>';
    return $h;
}

function v_home(): string
{
    $secs = W::sections();
    $shared = array_sum(array_column($secs, 'shared')); // sold in 2+ stores: what can really be compared
    $stores = W::liveStores(); $total = W::total();
    $upd = max(array_map(fn($c) => (int) ($c['updated'] ?? 0), W::$cats ?: [[]]));

    $h = '<section class="hero">'
        . '<div class="hero__text"><p class="chip"><span class="chip__dot" aria-hidden="true"></span>' . e(W::t('Narxlar ' . W::ago($upd) . ' yangilandi', 'Цены обновлены ' . W::ago($upd))) . '</p>'
        . '<h1>' . W::t('Salom, men <em>Arzonbek</em>! Do‘konlardagi eng arzon narxni topaman.', 'Привет, я <em>Arzonbek</em>! Найду самую низкую цену в магазинах.') . '</h1>'
        . (W::$ai && !Support::on(W::$config['storage']) ? '<button type="button" class="askhint" data-ask-open data-ask-q="' . e(W::t('5 mln gacha yaxshi kamerali telefon kerak', 'Нужен телефон с хорошей камерой до 5 млн')) . '"><img src="' . W::asset('img/mark.svg') . '" width="28" height="28" alt=""><span>' . W::t('Yoki <b>Arzonbekdan so‘rang</b>: «5 mln gacha yaxshi kamerali telefon kerak»', 'Или <b>спросите Arzonbek</b>: «Нужен телефон с хорошей камерой до 5 млн»') . '</span></button>' : '')
        . '<ul class="facts"><li><b data-count="' . $total . '">' . $total . '</b>' . e(W::t("ta model, $shared tasi 2+ do‘konda", W::plural($total, 'модель', 'модели', 'моделей') . ", $shared в 2+ магазинах")) . '</li>'
        . '<li><b data-count="' . count($secs) . '">' . count($secs) . '</b>' . e(W::t('ta bo‘lim', W::plural(count($secs), 'раздел', 'раздела', 'разделов'))) . '</li>'
        . '<li><b data-count="' . $stores . '">' . $stores . '</b>' . e(W::t('ta do‘kon', W::plural($stores, 'магазин', 'магазина', 'магазинов'))) . '</li></ul></div>'
        . '<div class="hero__m" aria-hidden="true">' . v_mascot(220, 284) . '</div></section>';

    if ($picks = v_home_picks()) $h .= '<section class="top top--home" aria-label="' . e(W::t('Bo‘limlar bo‘yicha tanlov', 'Выбор по разделам')) . '">' . v_showcase($picks) . '</section>';

    // Sections.
    $h .= '<section class="wrap reveal sects" id="bolimlar">' . v_two(W::t('Bo‘limlar.', 'Разделы.'), W::t('Nima qidiryapsiz?', 'Что ищете?')) . '<div class="tiles7 is-cut">' . v_sections() . '</div>' . (count($secs) > 8 ? '<button type="button" class="m-more' . (count($secs) <= 21 ? ' m-more--sm' : '') . '" data-more="#bolimlar .tiles7">' . e(W::t('Barcha bo‘limlar (' . count($secs) . ')', 'Все разделы (' . count($secs) . ')')) . '</button>' : '') . '</section>';
    $h .= v_ticker();

    // Where stores differ the most, a tab per section.
    $tabs = ''; $panels = ''; $i = 0;
    $was = W::$kind;
    foreach (v_day_kinds() as $kind) {
        $s = $secs[$kind];
        W::useKind($kind);
        $keys = array_keys(W::gaps(8));
        if (count($keys) < 4) continue;
        $id = 'gp-' . $kind;
        $tabs .= '<button type="button" role="tab" id="t-' . $id . '" aria-controls="' . $id . '" aria-selected="' . ($i ? 'false' : 'true') . '"' . ($i ? ' tabindex="-1"' : '') . '>' . e($s['name']) . '</button>';
        $panels .= '<div role="tabpanel" id="' . $id . '" aria-labelledby="t-' . $id . '"' . ($i ? ' hidden' : '') . '><div class="grid">';
        foreach ($keys as $k) $panels .= v_card($k, W::$cat['products'][$k]);
        $panels .= '</div><p class="more"><a class="pill" href="' . $s['url'] . '">' . e(W::t('Barcha ' . mb_strtolower($s['name']) . ' (' . $s['count'] . ')', 'Все ' . mb_strtolower($s['name']) . ' (' . $s['count'] . ')')) . '</a></p></div>';
        $i++;
    }
    W::useKind($was);
    if ($panels) {
        $h .= '<section class="wrap reveal deals"><div class="headrow">' . v_two(W::t('Farq katta.', 'Большая разница.'), W::t('Do‘konlar orasida narxi eng ko‘p farq qiladiganlar.', 'Где цены в магазинах отличаются сильнее всего.'))
            . ($i > 1 ? '<div class="tabs gtabs" role="tablist" aria-label="' . e(W::t('Bo‘limlar', 'Разделы')) . '">' . $tabs . '</div>' : '') . '</div>' . $panels . '</section>';
    }

    // Popular: only from real store visits, never invented.
    $pop = W::popular(8);
    if (count($pop) >= 4) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Mashhur.', 'Популярное.'), W::t('Oxirgi 7 kunda do‘konga eng ko‘p o‘tilganlar.', 'Чаще всего переходили в магазин за 7 дней.')) . '<div class="grid">';
        foreach (array_keys($pop) as $k) $h .= v_card($k, W::product($k));
        $h .= '</div></section>';
    }

    // Recently viewed: filled from the browser (site.js), stays hidden when empty.
    $h .= '<section class="wrap seenrow" data-seen-home hidden>' . v_two(W::t('Siz ko‘rgan.', 'Вы смотрели.'), W::t('Tanlovga qaytish uchun.', 'Чтобы вернуться к выбору.')) . '<div class="seenrow__l" data-seen-list></div></section>';

    // Brands across sections: each goes to the section where it has the most models.
    $bk = [];
    foreach ($secs as $kind => $s) foreach ($s['brands'] as $b => $n) { $bk[$b]['n'] = ($bk[$b]['n'] ?? 0) + $n; if ($n > ($bk[$b]['top'] ?? 0)) { $bk[$b]['top'] = $n; $bk[$b]['url'] = W::brandUrl($kind, (string) $b); } }
    uasort($bk, fn($a, $b) => $b['n'] <=> $a['n']);
    $h .= '<section class="wrap reveal">' . v_two(W::t('Brendlar.', 'Бренды.'), W::t('Eng ko‘p modeli borlar.', 'У кого больше всего моделей.')) . '<div class="brands">';
    foreach (array_slice($bk, 0, 18, true) as $b => $x) $h .= '<a class="brand" href="' . e($x['url']) . '" title="' . e((string) $b) . '" aria-label="' . e((string) $b) . '">' . (($l = W::brandLogo((string) $b)) ? $l : '<b class="brand__w">' . e((string) $b) . '</b>') . '<small>' . e(W::t($x['n'] . ' ta model', $x['n'] . ' ' . W::plural($x['n'], 'модель', 'модели', 'моделей'))) . '</small></a>';
    $h .= '</div></section>';

    // Stores and how the site works.
    $h .= '<section class="wrap trust reveal">' . v_two(W::t('Do‘konlar.', 'Магазины.'), W::t('Narxlarni shu yerdan olamiz.', 'Откуда мы берём цены.')) . '<div class="trust__in"><div class="trust__stores">';
    foreach (W::$config['stores'] as $sid => $st) {
        $n = 0;
        foreach (W::$cats as $c) foreach ($c['products'] as $p) if (isset($p['offers'][$sid])) $n++;
        if (!$n) continue;
        $h .= '<a href="' . W::url('dokonlar/') . '#' . e($sid) . '">' . W::av($sid) . '<span><b>' . e($st['name']) . '</b><small>' . e(W::t($n . ' ta model', $n . ' ' . W::plural($n, 'модель', 'модели', 'моделей'))) . '</small></span></a>';
    }
    $h .= '</div><ul class="trust__facts">'
        . '<li><b>' . e(W::t('Har soatda', 'Каждый час')) . '</b>' . e(W::t('narxlar qayta tekshiriladi, har bir narx yonida vaqti yozilgan.', 'цены проверяются заново, у каждой цены указано время.')) . '</li>'
        . '<li><b>' . e(W::t('Hech narsa sotmaymiz', 'Ничего не продаём')) . '</b>' . e(W::t('xarid do‘kon saytida bo‘ladi, biz faqat solishtiramiz.', 'покупка на сайте магазина, мы только сравниваем.')) . '</li>'
        . '<li><b>' . e(W::t('Bepul', 'Бесплатно')) . '</b>' . e(W::t('ro‘yxatdan o‘tish va reklama to‘lovlarisiz.', 'без регистрации и платных мест в выдаче.')) . '</li></ul></div></section>';

    return $h . v_faq();
}

/** FAQ: answers that follow from how the site works. Also used for FAQPage JSON-LD. */
function v_faq_items(): array
{
    $stores = implode(', ', array_map(fn($s) => $s['name'], W::$config['stores']));
    // Stores whose prices come as a file are not checked every hour: say so.
    $files = implode(', ', array_column(array_filter(W::$config['stores'], fn($s) => isset($s['feed_file'])), 'name'));
    $fileUz = $files === '' ? '' : " $files narxlari do‘kon ma’lumot fayli yangilanganda o‘zgaradi.";
    $fileRu = $files === '' ? '' : " Цены $files обновляются, когда приходит новый файл с данными магазина.";
    return [
        [W::t('Arzonbekda telefon sotib olsa bo‘ladimi?', 'Можно ли купить телефон на Arzonbek?'), W::t('Yo‘q. Arzonbek faqat narxlarni solishtiradi. «Do‘konga o‘tish» tugmasi sizni do‘kon saytiga olib boradi, xarid o‘sha yerda bo‘ladi.', 'Нет. Arzonbek только сравнивает цены. Кнопка «В магазин» ведёт на сайт магазина, покупка оформляется там.')],
        [W::t('Narxlar qayerdan olinadi?', 'Откуда берутся цены?'), W::t("Do‘konlarning ochiq sahifalaridan: hozir $stores. Narxlar har soatda yangilanadi, har bir narx yonida tekshirilgan vaqti yozilgan.$fileUz", "С открытых страниц магазинов: сейчас это $stores. Цены обновляются каждый час, у каждой цены указано время проверки.$fileRu")],
        [W::t('Narx do‘kon saytidagidan farq qilsa-chi?', 'Что если цена отличается от сайта магазина?'), W::t('Do‘kon narxni tekshiruvlar orasida o‘zgartirgan bo‘lishi mumkin. Har doim do‘kon saytidagi narx to‘g‘ri hisoblanadi.', 'Магазин мог изменить цену между проверками. Верной всегда считается цена на сайте магазина.')],
        [W::t('Arzonbek bepulmi?', 'Arzonbek бесплатный?'), W::t('Ha, sayt bepul va ro‘yxatdan o‘tish shart emas.', 'Да, сайт бесплатный и не требует регистрации.')],
    ];
}

function v_faq(): string
{
    $h = '<section class="wrap faq reveal">' . v_two(W::t('Savollar.', 'Вопросы.'), W::t('Qisqa javoblar.', 'Короткие ответы.'));
    foreach (v_faq_items() as [$q, $a]) $h .= '<details><summary>' . e($q) . '</summary><p>' . e($a) . '</p></details>';
    return $h . '</section>';
}

/** Cards of one page of the list (also returned alone for "show more"). */
function v_cards(array $list, int $page, int $per = 24): string
{
    $h = '';
    foreach (array_slice($list, ($page - 1) * $per, $per, true) as $k => $p) $h .= v_card((string) $k, $p, true);
    return $h;
}

/** Section list: filters, counts and pages are worked out on the server; the URL keeps the state. */
function v_category(array $f = [], bool $brandPage = false): string
{
    $f += W::filterFromQuery([]);
    $per = 24;
    $list = W::filtered($f);
    $count = count($list);
    $pages = max(1, (int) ceil($count / $per));
    $f['page'] = min($f['page'], $pages);
    $total = count(W::$cat['products']);
    $secName = W::kindName(W::$kind);
    if (!$total) return '<section class="wrap cathead"><h1 class="two">' . e($secName . '.') . ' <span>' . e(W::t('Narxlar yig‘ilmoqda.', 'Собираем цены.')) . '</span></h1>'
        . '<p class="muted">' . e(W::t('Do‘konlardagi narxlar bir necha soatda shu yerda chiqadi.', 'Цены из магазинов появятся здесь через несколько часов.')) . '</p>'
        . '<p><a class="pill pill--blue" href="' . W::url() . '#bolimlar">' . e(W::t('Boshqa bo‘limlar', 'Другие разделы')) . '</a></p></section>';
    $clean = $f['brand'] === '' && $f['price'] === '' && $f['rom'] === '' && $f['all'] === '' && $f['mo'] === '' && $f['q'] === '' && $f['store'] === '' && $f['two'] === '' && $f['sort'] === 'best' && $f['page'] === 1;

    // Facet counts: each filter counts with the other filters applied; empty values are hidden.
    $brandN = array_count_values(array_column(W::matching($f, 'brand'), 'brand'));
    arsort($brandN);
    $romN = array_count_values(array_map(fn($p) => (string) $p['rom'], W::matching($f, 'rom')));
    ksort($romN, SORT_NUMERIC);
    $priceSet = W::matching($f, 'price');
    $storeN = [];
    foreach (W::matching($f, 'store') as $p) foreach ($p['offers'] as $s => $_) $storeN[$s] = ($storeN[$s] ?? 0) + 1;
    arsort($storeN);

    $title = $brandPage ? W::t($f['brand'] . ' ' . (W::$config['kinds'][W::$kind]['uz_of'] ?? mb_strtolower($secName)), $secName . ' ' . $f['brand']) : $secName;
    $h = '<section class="wrap cathead"><nav class="crumbs" aria-label="' . e(W::t('Yo‘l', 'Навигация')) . '"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / '
        . ($brandPage ? '<a href="' . W::list() . '">' . e($secName) . '</a> / ' . e($f['brand']) : e($secName)) . '</nav>'
        . '<div class="cathead__h"><h1 class="two">' . e($title . '.') . ' <span id="found">' . e(W::t("$count ta model", $count . ' ' . W::plural($count, 'модель', 'модели', 'моделей'))) . '</span></h1>';
    // Tiles or rows: the choice stays in the browser (html.v-rows).
    $h .= '<div class="viewsw" role="group" aria-label="' . e(W::t('Ko‘rinish', 'Вид')) . '">';
    foreach (['grid' => [W::t('Plitka', 'Плиткой'), 'M4 4h7v7H4zM13 4h7v7h-7zM4 13h7v7H4zM13 13h7v7h-7z'], 'rows' => [W::t('Ro‘yxat', 'Списком'), 'M4 6h16M4 12h16M4 18h16']] as $v => [$l, $d]) {
        $h .= '<button type="button" data-view="' . $v . '" title="' . e($l) . '" aria-label="' . e($l) . '"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="' . $d . '"/></svg></button>';
    }
    $h .= '</div></div>';

    // A few sentences of the page's own, from today's prices: for people who arrive from search, and for search itself.
    $plain = $f['price'] . $f['rom'] . $f['mo'] . $f['all'] . $f['q'] . $f['store'] . $f['two'] === '' && $f['page'] === 1 && ($f['brand'] === '' || $brandPage);
    if ($plain && ($text = v_intro($title, W::matching($f))) !== '') $h .= '<p class="intro">' . e($text) . '</p>';

    // Brands: links (brand pages for big brands), with counts.
    $h .= '<nav class="chips chips--nav" id="brands" aria-label="' . e(W::t('Brendlar', 'Бренды')) . '"><a href="' . e(W::listUrl($f, ['brand' => '', 'page' => 1])) . '"' . ($f['brand'] === '' ? ' aria-current="true"' : '') . '>' . e(W::t('Hammasi', 'Все')) . '</a>';
    foreach ($brandN as $b => $n) $h .= '<a href="' . e(W::listUrl($f, ['brand' => (string) $b, 'page' => 1])) . '"' . ($f['brand'] === (string) $b ? ' aria-current="true"' : '') . '>' . e((string) $b) . ' <span>' . $n . '</span></a>';
    if ($f['brand'] !== '' && !isset($brandN[$f['brand']])) $h .= '<a href="' . e(W::listUrl($f, ['page' => 1])) . '" aria-current="true">' . e($f['brand']) . ' <span>0</span></a>';
    $h .= '</nav>';

    // Filters: a plain GET form (works without JS); site.js submits it on change. On phones it opens as a sheet.
    $active = ($f['price'] !== '') + ($f['rom'] !== '') + ($f['mo'] === '1') + ($f['all'] === '1') + ($f['q'] !== '') + ($f['store'] !== '') + ($f['two'] === '1');
    $h .= '<button type="button" class="fbtn" data-fsheet aria-expanded="false" aria-controls="filters"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 6h16M7 12h10M10 18h4" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"/></svg>' . e(W::t('Filtrlar', 'Фильтры')) . ($active ? ' <b>' . $active . '</b>' : '') . '</button>'
        . '<nav class="qsort" aria-label="' . e(W::t('Saralash', 'Сортировка')) . '">'
        . '<a href="' . e(W::listUrl($f, ['sort' => 'best', 'page' => 1])) . '"' . ($f['sort'] === 'best' ? ' aria-current="true"' : '') . '>' . e(W::t('Foydalisi', 'Выгодные')) . '</a>'
        . '<a href="' . e(W::listUrl($f, ['sort' => 'price', 'page' => 1])) . '"' . ($f['sort'] === 'price' ? ' aria-current="true"' : '') . '>' . e(W::t('Avval arzoni', 'Дешёвые')) . '</a></nav>'
        . '<form class="filters fx" id="filters" method="get" action="' . ($brandPage ? W::list() . W::slug($f['brand']) . '/' : W::list()) . '">';
    if ($f['brand'] !== '' && !$brandPage) $h .= '<input type="hidden" name="brand" value="' . e($f['brand']) . '">';
    $h .= '<div class="fx__top"><span class="fx__q"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14zM20 20l-4-4"/></svg><input type="search" name="q" maxlength="60" enterkeyhint="search" value="' . e($f['q']) . '" placeholder="' . e(W::t('Model yoki xotira: masalan, pro 512', 'Модель или память: например, pro 512')) . '" aria-label="' . e(W::t('Shu bo‘limdan qidirish', 'Искать в этом разделе')) . '"></span>'
        . '<div class="fx__sort" role="radiogroup" aria-label="' . e(W::t('Saralash', 'Сортировка')) . '">';
    foreach (['best' => W::t('Foydali', 'Выгодные'), 'price' => W::t('Arzon', 'Дешёвые'), 'gap' => W::t('Farqi katta', 'Большая разница'), '-price' => W::t('Qimmat', 'Дорогие'), 'new' => W::t('Yangi', 'Новые')] as $v => $l) {
        $h .= '<label><input type="radio" name="sort" value="' . $v . '"' . ($f['sort'] === $v ? ' checked' : '') . '><span>' . e($l) . '</span></label>';
    }
    $h .= '</div></div><div class="fx__row"><label class="fx__sel"><span>' . e(W::t('Narx', 'Цена')) . '</span><select name="price"><option value="">' . e(W::t('Istalgan', 'Любая')) . '</option>';
    foreach (W::bands() as [$a, $b]) {
        $n = count(array_filter($priceSet, fn($p) => W::low($p) >= $a && ($b === 0 || W::low($p) < $b)));
        $v = "$a-$b";
        if (!$n && $f['price'] !== $v) continue;
        $h .= '<option value="' . $v . '"' . ($f['price'] === $v ? ' selected' : '') . '>' . e(W::bandLabel($a, $b)) . ' (' . $n . ')</option>';
    }
    $h .= '</select></label>';
    if (W::dimLabel() !== '') {
        $h .= '<label class="fx__sel"><span>' . e(W::dimLabel()) . '</span><select name="rom"><option value="">' . e(W::t('Istalgan', 'Любая')) . '</option>';
        foreach ($romN as $r => $n) if ($r) $h .= '<option value="' . e((string) $r) . '"' . ($f['rom'] === (string) $r ? ' selected' : '') . '>' . e(W::size(['kind' => W::$kind, 'rom' => $r])) . ' (' . $n . ')</option>';
        $h .= '</select></label>';
    }
    $h .= '<label class="fx__sel"><span>' . e(W::t('Do‘kon', 'Магазин')) . '</span><select name="store"><option value="">' . e(W::t('Hammasi', 'Все')) . '</option>';
    foreach ($storeN as $s => $n) $h .= '<option value="' . e($s) . '"' . ($f['store'] === $s ? ' selected' : '') . '>' . e(W::store($s)['name']) . ' (' . $n . ')</option>';
    $h .= '</select></label>';
    foreach (['two' => W::t('2+ do‘konda bor', 'В 2+ магазинах'), 'all' => W::t('Sotuvda yo‘qlari ham', 'И нет в наличии')] as $k => $l) {
        $h .= '<label class="fx__tog"><input type="checkbox" name="' . $k . '" value="1"' . ($f[$k] === '1' ? ' checked' : '') . '><span>' . e($l) . '</span></label>';
    }
    $h .= '</div><button class="pill pill--sm pill--blue fapply">' . e(W::t('Ko‘rsatish', 'Показать')) . '</button></form>';


    // Chosen filters as chips, each removable.
    $sel = [];
    if ($f['brand'] !== '' && !$brandPage) $sel[] = [$f['brand'], ['brand' => '']];
    if ($f['q'] !== '') $sel[] = ['«' . $f['q'] . '»', ['q' => '']];
    if ($f['store'] !== '') $sel[] = [W::store($f['store'])['name'], ['store' => '']];
    if ($f['two'] === '1') $sel[] = [W::t('2+ do‘konda', 'В 2+ магазинах'), ['two' => '']];
    if ($f['price'] !== '') { [$a, $b] = array_map('intval', explode('-', $f['price'])); $sel[] = [W::bandLabel($a, $b), ['price' => '']]; }
    if ($f['rom'] !== '') $sel[] = [W::size(['kind' => W::$kind, 'rom' => (int) $f['rom']]), ['rom' => '']];
    if ($f['all'] === '1') $sel[] = [W::t('Sotuvda yo‘qlari ham', 'И нет в наличии'), ['all' => '']];
    if ($sel) {
        $h .= '<div class="fsel">';
        foreach ($sel as [$l, $ch]) $h .= '<a href="' . e(W::listUrl($f, $ch + ['page' => 1])) . '" aria-label="' . e(W::t('Olib tashlash: ', 'Убрать: ') . $l) . '">' . e($l) . ' <i aria-hidden="true">×</i></a>';
        $h .= '<a class="fsel__all" href="' . ($brandPage ? W::list() . W::slug($f['brand']) . '/' : W::list()) . '">' . e(W::t('Tozalash', 'Сбросить')) . '</a></div>';
    }
    $h .= '</section>';

    $h .= '<section class="wrap"><h2 class="sr">' . e(W::t('Modellar ro‘yxati', 'Список моделей')) . '</h2><div class="grid" id="list">' . v_cards($list, $f['page'], $per) . '</div>';
    if ($count === 0) {
        $h .= '<div class="empty">' . v_mascot(120, 155) . '<p>' . e(W::t('Bunday model topilmadi. Filtrlarni o‘zgartirib ko‘ring.', 'Таких моделей не нашлось. Попробуйте изменить фильтры.')) . '</p><a class="pill" href="' . W::list() . '">' . e(W::t('Filtrlarni tozalash', 'Сбросить фильтры')) . '</a></div>';
    }
    if ($f['page'] < $pages) {
        $left = $count - $f['page'] * $per;
        $h .= '<p class="more"><a class="pill" id="more" href="' . e(W::listUrl($f, ['page' => $f['page'] + 1])) . '" data-left="' . $left . '">' . e(W::t('Yana ko‘rsatish', 'Показать ещё')) . ' <span>' . min($per, $left) . ' / ' . $left . '</span></a></p>';
    }
    if ($pages > 1) {
        $h .= '<nav class="pager" aria-label="' . e(W::t('Sahifalar', 'Страницы')) . '">';
        for ($i = 1; $i <= $pages; $i++) {
            if ($pages > 9 && $i > 2 && $i < $pages - 1 && abs($i - $f['page']) > 2) { if (!str_ends_with($h, '…</span>')) $h .= '<span>…</span>'; continue; }
            $h .= $i === $f['page'] ? '<b aria-current="page">' . $i . '</b>' : '<a href="' . e(W::listUrl($f, ['page' => $i])) . '">' . $i . '</a>';
        }
        $h .= '</nav>';
    }
    $h .= '</section>';

    // Brand pages of this section (internal links for people and search engines).
    $bp = W::brandPages();
    if (!$brandPage && count($bp) > 1) {
        $h .= '<section class="wrap reveal"><h2 class="tile__t">' . e(W::t($secName . ' brendlar bo‘yicha', $secName . ' по брендам')) . '</h2><div class="chips chips--links">';
        foreach ($bp as $b => $n) $h .= '<a href="' . W::list() . W::slug((string) $b) . '/">' . e((string) $b) . ' <span>' . $n . '</span></a>';
        $h .= '</div></section>';
    }
    return $h;
}

function v_product(string $key): string
{
    $p = W::product($key);
    [$sid, $best] = W::best($p);
    $offers = Catalog::offers($p);
    $sibs = W::siblings($p);
    $n = count($offers);
    $vals2 = array_column($offers, 'price');
    $rows = [[W::t('Brend', 'Бренд'), $p['brand']], [W::t('Model', 'Модель'), $p['model'] ?? $p['name']]];
    if (W::spec($p) !== '') $rows[] = [W::dimLabel(), W::spec($p)];
    $rows[] = [W::t('Do‘konlarda', 'В магазинах'), (string) $n];
    $rows[] = [W::t('Eng arzon', 'Минимум'), W::price(min($vals2))];
    if ($n > 1) {
        $rows[] = [W::t('Eng qimmat', 'Максимум'), W::price(max($vals2))];
        $rows[] = [W::t('Farq', 'Разница'), W::price(max($vals2) - min($vals2))];
    }
    if (!empty($p['first'])) $rows[] = [W::t('Kuzatuv boshlandi', 'Отслеживаем с'), W::day((int) $p['first'])];
    $h = '<section class="wrap pdp"><nav class="crumbs"><a href="' . W::list() . '">' . e(W::kindName()) . '</a> / <a href="' . e(W::brandUrl($p['kind'] ?? W::$kind, $p['brand'])) . '">' . e($p['brand']) . '</a></nav>'
        . '<div class="pdp__h"><h1>' . e($p['name']) . ' <span>' . e(W::size($p)) . '</span></h1><span class="pdp__acts">' . v_favbtn($key, $p, true) . v_cmpbtn($key, $p, true) . '</span></div>'
        . '<p class="pdp__meta"><span class="' . ($best['avail'] ? 'is-in' : 'is-out') . '">' . e($best['avail'] ? W::t('Sotuvda bor', 'В наличии') : W::t('Sotuvda yo‘q', 'Нет в наличии')) . '</span><span>' . e(W::inStores($n)) . '</span><span>' . e(W::t('Yangilandi ', 'Обновлено ') . W::ago((int) $best['seen'])) . '</span></p>'
    ;
    if (count($sibs) > 1) {
        $h .= '<div class="mems" aria-label="' . e(W::dimLabel()) . '"><span class="mini">' . e(W::dimLabel()) . '</span>';
        foreach ($sibs as $k => $q) {
            $h .= $k === $key ? '<span class="mem" aria-current="true">' . e(W::spec($q)) . '</span>'
                : '<a class="mem mem--off" href="' . W::item($k) . '">' . e(W::spec($q)) . '<small>' . e(W::mln(W::low($q))) . '</small></a>';
        }
        $h .= '</div>';
    }
    $h .= '<div class="pdp__row"><div class="gallery">' . W::img($p, 440, 440, 'gallery__img') . '</div><div class="pdp__main" id="narxlar">';
    $h .= '<div class="best' . ($best['avail'] ? '' : ' best--off') . '"><div class="best__l"><p class="best__t">' . e($n > 1 ? W::t('Eng arzon narx', 'Самая низкая цена') : W::t('Topilgan narx', 'Найденная цена')) . '</p>'
        . '<p class="best__p">' . W::price($best['price']) . '</p>'
        . '<p class="best__s">' . W::av($sid) . '<b>' . e(W::store($sid)['name']) . '</b></p>';
    if ($n > 1 && ($save = end($offers)['price'] - $best['price']) > 0) $h .= '<p class="best__save">' . e(W::t('Eng qimmatidan ' . W::price($save) . ' arzon', 'Дешевле самой дорогой на ' . W::price($save))) . '</p>';
    $h .= '<p class="best__trust">' . e(W::t('Narx ' . W::ago((int) $best['seen']) . ' tekshirildi · xarid do‘kon saytida', 'Цена проверена ' . W::ago((int) $best['seen']) . ' · покупка на сайте магазина')) . '</p>';
    $h .= '</div><a class="pill pill--blue best__go" href="' . W::go($sid, $key) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga o‘tish ↗', 'Перейти в магазин ↗')) . '</a></div>';
    if ($bu = W::botUrl()) $h .= '<a class="best__bot" href="' . e($bu . '?start=p_' . Bot::id($key)) . '" target="_blank" rel="noopener">' . e(W::t('🔔 Narx tushsa Telegramda xabar berish', '🔔 Сообщить в Telegram, если подешевеет')) . '</a>';
    $list = '';
    if ($n > 1) {
        $list .= '<div class="offs"><p class="offs__h">' . e(W::t('Narxlarni solishtiring', 'Сравните цены')) . ' · ' . e(W::inStores($n)) . '</p>';
        $i = 0;
        foreach ($offers as $s => $o) {
            $d = $o['price'] - $best['price'];
            $list .= '<a class="off' . ($i === 0 && $o['avail'] ? ' is-best' : '') . ($o['avail'] ? '' : ' is-out') . '" href="' . W::go($s, $key) . '" rel="nofollow noopener" target="_blank">' . W::av($s) . '<b>' . e(W::store($s)['name']) . '<small>' . e($o['avail'] ? W::t('sotuvda bor', 'в наличии') : W::t('sotuvda yo‘q', 'нет в наличии')) . '</small></b>'
                . '<span>' . W::price($o['price']) . ($d > 0 ? '<small>+' . e(W::price($d)) . '</small>' : '<small class="ok">' . e(W::t('eng arzon', 'минимум')) . '</small>') . '</span><i aria-hidden="true">↗</i></a>';
            $i++;
        }
        $list .= '</div>';
    }
    $sp = W::specs($p);
    $skip = [W::t('Eng arzon', 'Минимум'), W::t('Eng qimmat', 'Максимум'), W::t('Farq', 'Разница')];
    if ($sp) $skip[] = W::dimLabel();
    $facts = array_values(array_filter($rows, fn($r) => !in_array($r[0], $skip, true)));
    $title = $sp ? W::t('Asosiy xususiyatlar', 'Основные характеристики') : W::t('Qisqacha ma‘lumot', 'Кратко о товаре');
    $sp = array_merge($sp, array_slice($facts, 0, max(0, 6 - count($sp))));
    $h .= '</div><aside class="pdp__side" id="malumot"><h2 class="mini">' . e($title) . '</h2><dl class="specs2">';
    foreach ($sp as [$k, $v]) $h .= '<div><dt>' . e($k) . '</dt><dd>' . e((string) $v) . '</dd></div>';
    $h .= '</dl></aside></div>';
    $h .= $list . '<p class="muted note">' . e(W::t('Narx va mavjudlik do‘kon saytida tekshirilgan vaqtdagi holatda. Xariddan oldin do‘kon saytida tekshiring.', 'Цена и наличие указаны на момент проверки. Перед покупкой уточните на сайте магазина.')) . '</p>'
        . v_report($key, array_keys($offers)) . '</section>';

    if ($chart = v_chart($key)) $chart .= v_chart($key, 1200);
    $hh = W::$hist[$key] ?? [];
    $h .= '<section class="wrap" id="tarix"><div>' . v_two(W::t('Narx tarixi.', 'История цены.'), W::t('Kunlar bo‘yicha.', 'По дням.')) . '<div class="histbox">';
    if ($chart) {
        $vals = array_values($hh);
        $h .= '<div class="stats stats--3"><div><small>' . e(W::t('Eng past', 'Минимум')) . '</small><b>' . W::price(min($vals)) . '</b></div><div><small>' . e(W::t('Eng yuqori', 'Максимум')) . '</small><b>' . W::price(max($vals)) . '</b></div><div><small>' . e(W::t('Kuzatilmoqda', 'Отслеживаем')) . '</small><b>' . e(W::t(count($vals) . ' kun', count($vals) . ' ' . W::plural(count($vals), 'день', 'дня', 'дней'))) . '</b></div></div>' . $chart;
    } else {
        if (count(W::live($p)) > 1) $h .= '<h3 class="panel__h">' . e(W::t('Bugun do‘konlar bo‘yicha', 'Сегодня по магазинам')) . '</h3>' . v_bars($p, $key);
        $h .= '<div class="histempty">' . v_mascot(90, 116) . '<p>' . e(W::t('Narx tarixini ' . W::day(strtotime(array_key_first($hh) ?? W::$today)) . 'dan beri yig‘yapman. Bir necha kundan keyin bu yerda grafik paydo bo‘ladi.', 'Собираю историю цены с ' . W::day(strtotime(array_key_first($hh) ?? W::$today)) . '. Через несколько дней здесь появится график.')) . '</p></div>';
    }
    $h .= '</div></div></section>';

    $ser = W::dim() !== 'mem' ? [] : W::seriesModels($p);
    if (count($ser) >= 2) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Shu seriyadan.', 'Из той же серии.'), trim((string) preg_replace('~\s*\d.*$~u', '', $p['name']))) . '<div class="series">';
        foreach (array_slice($ser, 0, 10, true) as $q) {
            $sk = $q['key'];
            $h .= '<a class="series__i" href="' . W::item($sk) . '"><b>' . e($q['name']) . '</b><span>' . e(W::from(W::low($q))) . '</span><small class="muted">' . e(W::inStores(count($q['offers']))) . '</small></a>';
        }
        $h .= '</div></section>';
    }
    $faq = v_product_faq($key);
    $h .= '<section class="wrap reveal faq" id="savollar">' . v_two(W::t('Savollar.', 'Вопросы.'), $p['name'] . ' ' . W::size($p));
    foreach ($faq as [$q, $a]) $h .= '<details><summary>' . e($q) . '</summary><p>' . e($a) . '</p></details>';
    $h .= '</section>';

    // Similar: same price band ±30%, other models first.
    $lo = W::low($p);
    $sim = W::sorted(fn($q) => $q['model'] !== $p['model'] && abs(W::low($q) - $lo) <= $lo * 0.3 && W::best($q)[1]['avail']);
    uasort($sim, fn($a, $b) => abs(W::low($a) - $lo) <=> abs(W::low($b) - $lo));
    if ($sim) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Yana qarang.', 'Ещё варианты.'), W::t('Shu narxdagi ' . mb_strtolower(W::kindName()) . '.', W::kindName() . ' в той же цене.')) . '<div class="grid">';
        foreach (array_slice($sim, 0, 4, true) as $k => $q) $h .= v_card($k, $q);
        $h .= '</div></section>';
    }
    $h .= '<div class="sticky"><span><b>' . W::price($best['price']) . '</b><small>' . e(W::store($sid)['name']) . ' · ' . e(W::ago((int) $best['seen'])) . '</small></span><a class="pill pill--blue" href="' . W::go($sid, $key) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga o‘tish ↗', 'В магазин ↗')) . '</a></div>';
    return $h;
}

/** Add-to-compare toggle; the list lives in the browser (localStorage), JS keeps the state in sync. */
/** Save (heart) toggle, kept in the browser like the compare list. */
function v_favbtn(string $key, array $p, bool $big = false): string
{
    return '<button type="button" class="addfav' . ($big ? ' addfav--big' : '') . '" data-fav="' . e($key) . '" data-n="' . e($p['name'] . ' ' . W::size($p)) . '" data-p="' . e(W::price(W::low($p))) . '" data-i="' . e(W::src($p)) . '" data-u="' . e(W::item($key)) . '" aria-pressed="false" aria-label="' . e(W::t('Saqlash', 'В избранное')) . '">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 20s-7-4.4-7-10a4 4 0 0 1 7-2.6A4 4 0 0 1 19 10c0 5.6-7 10-7 10z" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"/></svg></button>';
}
function v_cmpbtn(string $key, array $p, bool $big = false): string
{
    return '<button type="button" class="addcmp' . ($big ? ' addcmp--big' : '') . '" data-cmp="' . e($key) . '" data-n="' . e($p['name'] . ' ' . W::size($p)) . '" data-p="' . e(W::price(W::low($p))) . '" data-i="' . e(W::src($p)) . '" data-u="' . e(W::item($key)) . '" aria-pressed="false" aria-label="' . e(W::t('Solishtirish', 'Сравнить')) . '">'
        . '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 4v16M8 20h8M5 7h14M12 4l-1 3M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/></svg>'
        . '<span class="addcmp__off">' . e(W::t('Solishtirish', 'Сравнить')) . '</span><span class="addcmp__on">' . e(W::t('Ro‘yxatda', 'В сравнении')) . '</span></button>';
}
function v_compare(array $keys): string
{
    $ps = [];
    foreach ($keys as $k) if ($p = W::product($k)) $ps[$k] = $p;
    // One kind per comparison: the kind of the first product (a phone and a TV have nothing to compare).
    if ($ps) { W::useKind(reset($ps)['kind']); $ps = array_filter($ps, fn($p) => $p['kind'] === W::$kind); }
    $h = '<section class="wrap pagehead"><nav class="crumbs"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / ' . e(W::t('Solishtirish', 'Сравнение')) . '</nav>'
        . '<h1 class="two">' . e(W::t('Solishtirish.', 'Сравнение.')) . ' <span>' . e(W::t('Farqi bir qarashda.', 'Разница с одного взгляда.')) . '</span></h1>'
        . (count($ps) >= 2 ? '<div class="cmptools"><label class="switch"><input type="checkbox" id="diff"><i aria-hidden="true"></i>' . e(W::t('Faqat farqlar', 'Только различия')) . '</label><span class="muted">' . e(W::t('Yashil — eng yaxshi qiymat', 'Зелёным — лучшее значение')) . '</span></div>' : '') . '</section>';
    if (count($ps) < 2) {
        return $h . '<section class="wrap"><div class="emptybox" data-cmp-empty>' . v_mascot(120, 155) . '<div><h2>' . e(W::t('Solishtirish uchun 2–4 ta model tanlang', 'Выберите 2–4 модели для сравнения')) . '</h2><p>' . e(W::t('Model kartochkasidagi «Solishtirish» tugmasini bosing. Ro‘yxat o‘ng pastdagi tugmada saqlanadi.', 'Нажмите «Сравнить» на карточке модели. Список хранится в кнопке справа внизу.')) . '</p><a class="pill pill--blue" href="' . W::list() . '">' . e(W::t('Telefonlarga o‘tish', 'К телефонам')) . ' →</a></div></div></section>';
    }
    $n = count($ps);
    $h .= '<section class="wrap compare" style="--n:' . $n . '"><div class="compare__row compare__row--head">';
    $lows = array_map(fn($p) => W::low($p), $ps);
    foreach ($ps as $k => $p) {
        [$sid, $o] = W::best($p);
        $h .= '<div class="compare__card' . (W::low($p) === min($lows) ? ' is-best' : '') . '">' . (W::low($p) === min($lows) ? '<span class="badge">' . e(W::t('Eng arzoni', 'Дешевле всех')) . '</span>' : '')
            . '<button type="button" class="compare__x" data-cmp-remove="' . e($k) . '" aria-label="' . e(W::t('Olib tashlash', 'Убрать')) . '">×</button>'
            . '<a href="' . W::item($k) . '" class="compare__img">' . W::img($p, 200, 200) . '</a><a class="compare__n" href="' . W::item($k) . '">' . e($p['name']) . ' <span>' . e(W::size($p)) . '</span></a>'
            . '<b class="compare__p">' . W::price($o['price']) . '</b><small class="muted">' . e(W::store($sid)['name']) . ' · ' . e(W::ago((int) $o['seen'])) . '</small>'
            . '<a class="pill pill--blue pill--sm" href="' . W::go($sid, $k) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga ↗', 'В магазин ↗')) . '</a></div>';
    }
    $h .= '</div>';
    // Rows: label, value as text, number for "best" (higher or lower is better), or null.
    $rows = [
        [W::t('Eng arzon narx', 'Самая низкая цена'), fn($p) => W::price(W::low($p)), fn($p) => -W::low($p)],
        [W::t('Eng qimmat narx', 'Самая высокая цена'), fn($p) => W::price(max(array_column($p['offers'], 'price'))), null],
        [W::t('Narxlar farqi', 'Разброс цен'), fn($p) => ($d = W::spread($p)[2]) > 0 ? W::price($d) : '—', null],
        ...(W::isTv() ? [
            [W::t('Diagonal', 'Диагональ'), fn($p) => W::size($p) . ' (' . round($p['rom'] * 2.54) . ' sm)', fn($p) => $p['rom']],
            [W::t('1 dyuym narxi', 'Цена за 1 дюйм'), fn($p) => W::price((int) round(W::low($p) / max(1, $p['rom']))), fn($p) => -W::low($p) / max(1, $p['rom'])],
        ] : (W::dim() !== 'mem' ? (W::dimLabel() !== '' ? [[W::dimLabel(), fn($p) => W::size($p) ?: '—', fn($p) => $p['rom'] ?: null]] : []) : [
            [W::t('Xotira', 'Память'), fn($p) => W::size($p), fn($p) => $p['rom']],
            ['RAM', fn($p) => $p['ram'] ? $p['ram'] . ' GB' : '—', fn($p) => $p['ram'] ?: null],
            [W::t('1 GB narxi', 'Цена за 1 GB'), fn($p) => W::price((int) round(W::low($p) / max(1, $p['rom']))), fn($p) => -W::low($p) / max(1, $p['rom'])],
        ])),
        [W::t('Do‘konlar soni', 'Магазинов'), fn($p) => (string) count($p['offers']), fn($p) => count($p['offers'])],
        [W::t('Sotuvda', 'В наличии'), fn($p) => W::best($p)[1]['avail'] ? W::t('Bor', 'Есть') : W::t('Yo‘q', 'Нет'), null],
        [W::t('Brend', 'Бренд'), fn($p) => $p['brand'], null],
    ];
    // Key specs of the section (read from a store page): one row per label, '—' where a model has none.
    $spec = array_map(fn($p) => array_column(W::specs($p), 1, 0), $ps);
    $labels = [];
    foreach ($spec as $r) foreach (array_keys($r) as $l) $labels[$l] = true;
    foreach (array_keys($labels) as $l) $rows[] = [$l, fn($p) => $spec[$p['key']][$l] ?? '—', null];
    foreach ($rows as [$label, $fn, $score]) {
        $vals = array_map($fn, $ps);
        $best = null;
        if ($score) {
            $sc = array_filter(array_map($score, $ps), fn($v) => $v !== null);
            if (count($sc) >= 2 && count(array_unique($sc)) > 1) $best = max($sc);
        }
        $h .= '<div class="compare__line' . (count(array_unique($vals)) === 1 ? ' is-same' : '') . '"><span>' . e($label) . '</span><div class="compare__row">';
        foreach ($ps as $k => $p) {
            $win = $best !== null && $score($p) === $best;
            $h .= '<b' . ($win ? ' class="is-win"' : '') . '>' . e($vals[$k]) . '</b>';
        }
        $h .= '</div></div>';
    }
    return $h . '</section>';
}

function v_stores(): string
{
    $total = W::total();
    $rows = [];
    foreach (W::$config['stores'] as $id => $s) {
        $n = 0; $cheap = 0; $secs = 0; $ok = 0;
        foreach (W::$cats as $kind => $c) {
            $has = 0;
            foreach ($c['products'] as $p) {
                if (!isset($p['offers'][$id])) continue;
                $n++; $has = 1;
                if (count($p['offers']) > 1 && W::best($p)[0] === $id) $cheap++;
            }
            $secs += $has;
            $ok = max($ok, (int) (W::$statuses[$kind][$id]['ok'] ?? 0));
        }
        $rows[$id] = [$s, ['ok' => $ok], $n, $cheap, $secs];
    }
    uasort($rows, fn($a, $b) => $b[2] <=> $a[2]);
    $live = count(array_filter($rows, fn($r) => $r[2] > 0));
    $nsec = count(W::sections());
    $h = '<section class="wrap pagehead"><nav class="crumbs"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / ' . e(W::t('Do‘konlar', 'Магазины')) . '</nav>'
        . '<h1 class="two">' . e(W::t('Do‘konlar.', 'Магазины.')) . ' <span>' . e(W::t('Narxlar qayerdan olinadi.', 'Откуда берутся цены.')) . '</span></h1>'
        . '<div class="kpis" data-run="' . e(implode(':', array_map('intval', (array) json_decode((string) @file_get_contents(W::$config['storage'] . '/run.json'), true)))) . '"><div><b data-count="' . $live . '">' . $live . '</b><small>' . e(W::t('do‘kon ishlayapti', W::plural($live, 'магазин работает', 'магазина работают', 'магазинов работают'))) . '</small></div><div><b data-count="' . $nsec . '">' . $nsec . '</b><small>' . e(W::t('bo‘lim', W::plural($nsec, 'раздел', 'раздела', 'разделов'))) . '</small></div><div><b data-count="' . $total . '">' . $total . '</b><small>' . e(W::t('model', W::plural($total, 'модель', 'модели', 'моделей'))) . '</small></div><div><b>1 ' . e(W::t('soat', 'ч')) . '</b><small>' . e(W::t('yangilanish oralig‘i', 'интервал обновления')) . '</small></div></div></section>';
    $h .= '<section class="wrap"><div class="shops">';
    foreach ($rows as $id => [$s, $st, $n, $cheap, $secs]) {
        $ok = !empty($st['ok']);
        $share = $total ? max(2, (int) round($n / $total * 100)) : 0;
        $h .= '<article class="shop reveal" id="' . e($id) . '" style="--c:' . e($s['color']) . '">'
            . '<div class="shop__top"><span class="shop__av">' . e(mb_substr($s['name'], 0, 1)) . '</span><div><h2>' . e($s['name']) . '</h2><a href="' . e($s['site']) . '" rel="nofollow noopener" target="_blank" class="muted">' . e((string) parse_url($s['site'], PHP_URL_HOST)) . ' ↗</a></div>'
            . '<span class="state' . ($ok ? ' is-ok' : '') . '"><i aria-hidden="true"></i>' . e($ok ? W::t('Ishlayapti', 'Работает') : W::t('Ulanmoqda', 'Подключается')) . '</span></div>'
            . '<div class="shop__nums"><div><b>' . $n . '</b><small>' . e(W::t('model', W::plural($n, 'модель', 'модели', 'моделей'))) . '</small></div><div><b>' . $cheap . '</b><small>' . e(W::t('eng arzoni shu yerda', 'здесь дешевле всех')) . '</small></div><div><b>' . $secs . '</b><small>' . e(W::t('bo‘lim', W::plural($secs, 'раздел', 'раздела', 'разделов'))) . '</small></div></div>'
            . '<div class="shop__bar" title="' . e(W::t('Katalogdagi ulushi', 'Доля в каталоге')) . '"><i style="width:' . $share . '%"></i></div>'
            . '<p class="muted">' . e($ok ? W::t(W::ago((int) $st['ok']) . ' yangilandi', 'Обновлено ' . W::ago((int) $st['ok'])) : W::t('Narxlar tez orada chiqadi', 'Цены скоро появятся')) . '</p></article>';
    }
    $h .= '</div></section>';
    $h .= '<section class="wrap reveal">' . v_two(W::t('Qanday ishlaydi.', 'Как это работает.'), W::t('Oddiy va ochiq.', 'Просто и открыто.')) . '<div class="steps">'
        . '<div class="step"><span>1</span><h3>' . e(W::t('Ochiq sahifalarni o‘qiymiz', 'Читаем открытые страницы')) . '</h3><p>' . e(W::t('Do‘konning robots.txt qoidalariga amal qilamiz, o‘zimizni «Arzonbek» deb tanishtiramiz va so‘rovlar orasida pauza qilamiz.', 'Соблюдаем robots.txt магазина, представляемся как «Arzonbek» и делаем паузы между запросами.')) . '</p></div>'
        . '<div class="step"><span>2</span><h3>' . e(W::t('Modellarni birlashtiramiz', 'Объединяем модели')) . '</h3><p>' . e(W::t('Bir xil modelni xotira yoki diagonal bo‘yicha birlashtiramiz. Ranglardan eng arzonini ko‘rsatamiz.', 'Одну модель в разных магазинах склеиваем по памяти или диагонали. Из цветов показываем самый дешёвый.')) . '</p></div>'
        . '<div class="step"><span>3</span><h3>' . e(W::t('Har soatda yangilaymiz', 'Обновляем каждый час')) . '</h3><p>' . e(W::t('Ro‘yxat faqat narx bo‘yicha: do‘konlar tartibga pul to‘lamaydi.', 'Порядок только по цене: магазины не платят за место в списке.')) . '</p></div></div></section>';
    $h .= '<section class="wrap reveal"><div class="ctaband"><div><h2>' . e(W::t('Do‘koningiz ro‘yxatda yo‘qmi?', 'Вашего магазина нет в списке?')) . '</h2><p>' . e(W::t('Fid yoki API bering, narxlaringiz bir-ikki kunda saytda chiqadi.', 'Дайте фид или API, и ваши цены появятся на сайте через день-два.')) . '</p></div><a class="pill pill--blue" href="' . W::url('dokonlarga/') . '">' . e(W::t('So‘rov qoldirish', 'Оставить заявку')) . ' →</a></div></section>';
    return $h;
}

function v_info(string $page): string
{
    $crumb = fn($t) => '<nav class="crumbs"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / ' . e($t) . '</nav>';
    $ic = fn($d) => '<span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="' . $d . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
    if ($page === 'about') {
        $n = W::total(); $st = W::storeCount();
        $h = '<section class="wrap aboutHero">' . '<div class="aboutHero__text">' . $crumb(W::t('Biz haqimizda', 'Об Arzonbek'))
            . '<h1 class="two">' . e(W::t('Arzonbek haqida.', 'Об Arzonbek.')) . ' <span>' . e(W::t('Do‘ppi kiygan narx yordamchisi.', 'Помощник по ценам в тюбетейке.')) . '</span></h1>'
            . '<p class="lead">' . e(W::t('Arzonbek O‘zbekistondagi internet-do‘konlarda texnika narxlarini solishtiradi va eng arzonini ko‘rsatadi. Bitta xarid uchun o‘nta saytni ochish shart emas.', 'Arzonbek сравнивает цены на технику в интернет-магазинах Узбекистана и показывает самую низкую. Не нужно открывать десять сайтов ради одной покупки.')) . '</p>'
            . '<div class="kpis kpis--3"><div><b data-count="' . $n . '">' . $n . '</b><small>' . e(W::t('model', 'моделей')) . '</small></div><div><b data-count="' . $st . '">' . $st . '</b><small>' . e(W::t('do‘kon', 'магазинов')) . '</small></div><div><b>24×</b><small>' . e(W::t('kuniga tekshiruv', 'проверок в день')) . '</small></div></div></div>'
            . '<div class="aboutHero__m">' . v_mascot(220, 285) . '</div></section>';
        $cards = [
            ['M3 7h18M6 7l1 13h10l1-13M9 7V4h6v3', W::t('Saytda hech narsa sotilmaydi', 'Ничего не продаём'), W::t('Biz faqat narxni ko‘rsatamiz va do‘kon sahifasiga havola beramiz. Xarid do‘kon saytida bo‘ladi.', 'Показываем цену и даём ссылку на страницу магазина. Покупка — на сайте магазина.')],
            ['M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z M9 12l2 2 4-4', W::t('Tartib faqat narx bo‘yicha', 'Порядок только по цене'), W::t('Do‘konlar bizga pul to‘lamaydi va tartibga ta’sir qilmaydi: ro‘yxat faqat narx bo‘yicha.', 'Магазины нам не платят и не влияют на порядок: список только по цене.')],
            ['M12 7v5l3 2 M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18z', W::t('Har soatda yangi narx', 'Свежие цены каждый час'), W::t('Narx va mavjudlikni kuniga 24 marta tekshiramiz, narx tarixini saqlaymiz.', 'Проверяем цену и наличие 24 раза в день и храним историю цены.')],
            ['M4 6h16M4 12h10M4 18h7', W::t('Keyin yana ko‘proq', 'Дальше — больше'), W::t('Hozir ', 'Сейчас ') . mb_strtolower(implode(', ', array_column(W::sections(), 'name'))) . W::t('. Yangi bo‘limlar va do‘konlar qo‘shilib boradi.', '. Новые разделы и магазины будут добавляться.')],
        ];
        $h .= '<section class="wrap"><div class="tiles">';
        foreach ($cards as [$d, $t, $p]) $h .= '<div class="tile reveal">' . $ic($d) . '<h2>' . e($t) . '</h2><p>' . e($p) . '</p></div>';
        $h .= '<div class="tile tile--wide reveal" id="huquq">' . $ic('M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z M9 12h6') . '<h2>' . e(W::t('Huquq egalariga', 'Правообладателям')) . '</h2><p>'
            . e(W::t('Narxlar va mavjudlik do‘konlarning ochiq sahifalaridan olinadi, har bir narx yonida manba va vaqt ko‘rsatilgan. Mahsulot rasmlari, do‘kon va brend logotiplari faqat ularni tanib olish uchun ko‘rsatiladi va ularning egalariga tegishli. Arzonbek ularning hamkori emas. Rasm, logotip yoki do‘kon ma’lumotini olib tashlashni xohlasangiz, info@arzonbek.uz ga yozing: 3 ish kuni ichida olib tashlaymiz.', 'Цены и наличие берутся с открытых страниц магазинов, у каждой цены указаны источник и время. Фото товаров, логотипы магазинов и брендов показаны только для узнаваемости и принадлежат их владельцам. Arzonbek не является их партнёром. Если хотите убрать фото, логотип или данные магазина, напишите на info@arzonbek.uz: уберём в течение 3 рабочих дней.')) . '</p></div>';
        return $h . '</div></section>' . v_faq();
    }
    $blocks = [
        ['M12 3l8 4v5c0 5-3.5 8-8 9-4.5-1-8-4-8-9V7z', W::t('Ro‘yxatdan o‘tish yo‘q', 'Без регистрации'), W::t('Arzonbek ro‘yxatdan o‘tishni so‘ramaydi va kuzatuv cookie-larini ishlatmaydi. Biz o‘zimiz ism, telefon raqami yoki to‘lov ma’lumotlarini yig‘maymiz.', 'Arzonbek не просит регистрации и не использует cookie для слежки. Сами мы не собираем имя, номер телефона или платёжные данные.')],
        ['M4 5h16v11H8l-4 4z', W::t('Siz yuborgan formalar', 'Формы, которые вы отправили'), W::t('Agar siz o‘zingiz forma yuborsangiz («Do‘konlarga» so‘rovi yoki narx xatosi haqida xabar), biz faqat yozganingizni saqlaymiz va undan faqat javob berish yoki narxni tuzatish uchun foydalanamiz. Kunlik cheklov uchun IP-manzilning bir tomonlama xeshi bir kun saqlanadi.', 'Если вы сами отправляете форму (заявка «Магазинам» или сообщение об ошибке в цене), мы храним только то, что вы написали, и используем это только для ответа или исправления цены. Для дневного лимита сутки хранится односторонний хеш IP-адреса.')],
        ['M12 4v16M8 20h8M5 7h14M12 4l-1 3M5 7l-3 6.5a3 3 0 0 0 6 0zM19 7l-3 6.5a3 3 0 0 0 6 0z', W::t('Solishtirish ro‘yxati', 'Список сравнения'), W::t('Solishtirish uchun tanlagan modellaringiz faqat sizning brauzeringizda saqlanadi, serverga yuborilmaydi.', 'Модели, которые вы выбрали для сравнения, хранятся только в вашем браузере и не отправляются на сервер.')],
        ['M5 18l-1.5 3.5L8 20a9 9 0 1 0-3-2z', W::t('Arzonbek yordamchisi', 'Помощник Arzonbek'), W::t('Yordamchiga yozgan savolingiz javob olish uchun ' . W::$aiCo . ' sun’iy intellekt xizmatiga yuboriladi' . (str_starts_with(W::$aiCo, 'Anthropic') ? '' : ', bu xizmat savollarni o‘z modellarini yaxshilash uchun ishlatishi mumkin') . '. Savolni IP-manzilsiz saqlaymiz, xizmatni yaxshilash uchun. Suhbatga shaxsiy ma’lumot yozmang.', 'Вопрос помощнику отправляется в сервис ИИ ' . W::$aiCo . ', чтобы получить ответ' . (str_starts_with(W::$aiCo, 'Anthropic') ? '' : '; этот сервис может использовать вопросы для улучшения своих моделей') . '. Мы храним вопрос без IP-адреса, чтобы улучшать сервис. Не пишите в чат личные данные.')],
        ['M4 6h16v12H4z M4 10h16', W::t('Texnik loglar', 'Технические логи'), W::t('Server odatdagidek texnik loglarni (IP-manzil, sahifa, vaqt) xavfsizlik uchun qisqa muddat saqlaydi.', 'Сервер, как обычно, недолго хранит технические логи (IP-адрес, страница, время) для безопасности.')],
        ['M14 4h6v6 M20 4l-9 9 M18 14v6H4V6h6', W::t('Do‘kon saytlari', 'Сайты магазинов'), W::t('«Do‘konga o‘tish» tugmasini bossangiz, do‘kon saytiga o‘tasiz: u yerda do‘konning o‘z maxfiylik qoidalari amal qiladi.', 'Нажав «В магазин», вы переходите на сайт магазина: там действуют его правила конфиденциальности.')],
        ['M4 6h16v12H4z M4 7l8 6 8-6', W::t('Savollar', 'Вопросы'), W::t('Ma’lumotlaringiz bo‘yicha savol bo‘lsa, yozing: info@arzonbek.uz', 'Вопросы о данных пишите на info@arzonbek.uz')],
    ];
    if (Support::on(W::$config['storage'])) array_splice($blocks, -1, 0, [['M4 5h16v11H9l-5 4z', W::t('Operator bilan yozishma', 'Переписка с оператором'), W::t('Arzonbek yordamchisiga yozgan xabarlaringiz operatorga Telegram orqali yuboriladi, javobi shu chatda chiqadi. Ism yozish ixtiyoriy, telefon so‘ralmaydi. Yozishma saytda 90 kungacha saqlanadi. Shaxsiy ma’lumot yozmang.', 'Сообщения помощнику Arzonbek передаются оператору в Telegram, его ответ появляется в этом же чате. Имя можно указать по желанию, телефон не спрашивается. Переписка хранится на сайте до 90 дней. Не пишите личные данные.')]]);
    if (W::botUrl()) array_splice($blocks, -1, 0, [['M4 12l16-7-3 15-5-4-3 3v-5l8-6-10 5z', W::t('Telegram-bot', 'Telegram-бот'), W::t('Botdan foydalansangiz, Telegramdagi chat raqamingiz, tilingiz va kuzatayotgan modellaringizni saqlaymiz: narx tushganda xabar yuborish uchun. Ism va telefon raqami saqlanmaydi. Botda nima qidirilgani va ochilgani statistika uchun saqlanadi. Botni bloklasangiz, keyingi xabar paytida ma’lumotlar o‘chiriladi.', 'Если вы пользуетесь ботом, мы храним номер чата в Telegram, язык и модели, за которыми вы следите, чтобы сообщать о снижении цены. Имя и номер телефона не сохраняются. Что искали и открывали в боте, сохраняем для статистики. Если заблокировать бота, данные удалятся при следующем уведомлении.')]]);
    $h = '<section class="wrap pagehead">' . $crumb(W::t('Maxfiylik', 'Конфиденциальность')) . '<h1 class="two">' . e(W::t('Maxfiylik.', 'Конфиденциальность.')) . ' <span>' . e(W::t('Qisqa va tushunarli.', 'Коротко и понятно.')) . '</span></h1></section><section class="wrap"><div class="tiles tiles--3">';
    foreach ($blocks as [$d, $t, $p]) $h .= '<div class="tile reveal">' . $ic($d) . '<h2>' . e($t) . '</h2><p>' . e($p) . '</p></div>';
    return $h . '</div></section>';
}

/** FAQ of a model page, written from today's data. Also used for its FAQPage JSON-LD. */
function v_product_faq(string $key): array
{
    $p = W::product($key);
    [$sid, $best] = W::best($p);
    $name = $p['name'] . ' ' . W::size($p);
    $n = count($p['offers']);
    $day = W::day(time());
    $out = [];
    $out[] = [W::t("$name narxi qancha?", "Сколько стоит $name?"),
        W::t("Bugun ($day) $name " . W::price($best['price']) . "dan, " . W::inStores($n) . '.', "Сегодня ($day) $name стоит от " . W::price($best['price']) . ', ' . W::inStores($n) . '.')];
    $out[] = [W::t("$name qayerda arzon?", "Где купить $name дешевле?"),
        W::t('Hozir eng arzoni ' . W::store($sid)['name'] . 'da: ' . W::price($best['price']) . '. Barcha do‘konlar narxi yuqorida, har soatda yangilanadi.', 'Сейчас дешевле всего в ' . W::store($sid)['name'] . ': ' . W::price($best['price']) . '. Цены всех магазинов выше, обновляются каждый час.')];
    if ($mo = W::month($p)) {
        $out[] = [W::t("$name ni bo‘lib to‘lashga olsa bo‘ladimi?", "Можно ли купить $name в рассрочку?"),
            W::t('Ha. ' . W::store($mo[1])['name'] . 'da ' . W::perMonth($mo[0]) . '. Muddat va shartlar do‘konga bog‘liq.', 'Да. В ' . W::store($mo[1])['name'] . ' ' . W::perMonth($mo[0]) . '. Срок и условия зависят от магазина.')];
    }
    if (W::dim() === 'mem' && ($prev = W::previous($p))) {
        $pn = $prev['name'] . ' ' . W::size($prev);
        $a = W::low($p); $b = W::low($prev);
        $out[] = [W::t("$name yoki $pn: qaysi biri arzon?", "$name или $pn: что дешевле?"),
            W::t("Bugun $name " . W::price($a) . "dan, $pn " . W::price($b) . 'dan. ' . ($a === $b ? 'Narxi bir xil.' : ($a < $b ? $name : $pn) . ' ' . W::price(abs($a - $b)) . ' arzonroq.'),
                "Сегодня $name от " . W::price($a) . ", $pn от " . W::price($b) . '. ' . ($a === $b ? 'Цена одинаковая.' : ($a < $b ? $name : $pn) . ' дешевле на ' . W::price(abs($a - $b)) . '.'))];
    }
    $sibs = W::siblings($p);
    if (count($sibs) > 1) {
        $list = implode(', ', array_map(fn($q) => W::spec($q) . ' — ' . W::from(W::low($q)), $sibs));
        $out[] = [match (W::dim()) { 'mem' => W::t($p['name'] . ' qaysi xotira bilan bor?', 'Какая память есть у ' . $p['name'] . '?'), 'inch' => W::t($p['name'] . ' qaysi diagonallarda bor?', 'Какие диагонали есть у ' . $p['name'] . '?'), default => W::t($p['name'] . ' qaysi variantlarda bor?', 'Какие варианты есть у ' . $p['name'] . '?') }, W::t("Do‘konlarda: $list.", "В магазинах: $list.")];
    }
    return $out;
}

/** "Narx xato?" form: a visitor reports a wrong price, a wrong model or stock. Works without JS. */
function v_report(string $key, array $stores): string
{
    $h = '<details class="report"' . (isset($_GET['xato']) ? ' open' : '') . '><summary>' . e(W::t('Narx yoki model xatomi? Xabar bering', 'Ошибка в цене или модели? Сообщите')) . '</summary>';
    if (($_GET['xato'] ?? '') === 'ok') return $h . '<p class="report__ok">' . e(W::t('Rahmat! Tekshirib, tuzatamiz.', 'Спасибо! Проверим и исправим.')) . '</p></details>';
    if (($_GET['xato'] ?? '') === 'limit') $h .= '<p class="report__err">' . e(W::t('Bugun juda ko‘p xabar yubordingiz. Ertaga urinib ko‘ring.', 'Сегодня отправлено слишком много сообщений. Попробуйте завтра.')) . '</p>';
    $h .= '<form method="post" action="' . W::url('xato/') . '" class="report__f"><input type="hidden" name="key" value="' . e($key) . '">'
        . '<label>' . e(W::t('Do‘kon', 'Магазин')) . ' <select name="store">';
    foreach ($stores as $s) $h .= '<option value="' . e($s) . '">' . e(W::store($s)['name']) . '</option>';
    $h .= '</select></label><label>' . e(W::t('Nima xato', 'Что не так')) . ' <select name="kind">'
        . '<option value="price">' . e(W::t('Narx boshqacha', 'Цена другая')) . '</option>'
        . '<option value="model">' . e(W::t('Boshqa model yoki xotira', 'Другая модель или память')) . '</option>'
        . '<option value="stock">' . e(W::t('Sotuvda yo‘q', 'Нет в наличии')) . '</option>'
        . '<option value="other">' . e(W::t('Boshqa', 'Другое')) . '</option></select></label>'
        . '<label class="report__c">' . e(W::t('Izoh (ixtiyoriy)', 'Комментарий (необязательно)')) . ' <input name="note" maxlength="300"></label>'
        . '<input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
        . '<button class="pill pill--sm pill--blue">' . e(W::t('Yuborish', 'Отправить')) . '</button></form></details>';
    return $h;
}

/** Page for stores: why and how to connect, and a request form. Only real numbers from the catalog. */
function v_partners(?string $state = null, array $old = []): string
{
    $models = W::total();
    $stores = W::storeCount();
    $ic = fn($d) => '<span class="ic" aria-hidden="true"><svg viewBox="0 0 24 24"><path d="' . $d . '" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg></span>';
    // Demo card: the real model that most stores sell, plus an empty "your store" row.
    $demo = null; $max = 0;
    foreach (W::$cat['products'] as $k => $p) { if (count($p['offers']) > $max) { $max = count($p['offers']); $demo = [$k, $p]; } }
    $card = '';
    if ($demo) {
        [$dk, $dp] = $demo;
        $offers = array_filter($dp['offers'], fn($o) => $o['avail']);
        uasort($offers, fn($a, $b) => $a['price'] <=> $b['price']);
        $rows = '';
        $i = 0;
        foreach (array_slice($offers, 0, 3, true) as $sid => $o) {
            $rows .= '<li style="--d:' . ($i++ * 120) . 'ms">' . W::av($sid) . '<span>' . e(W::store($sid)['name']) . '</span><b>' . e(W::price($o['price'])) . '</b></li>';
        }
        $rows .= '<li class="is-you" style="--d:' . ($i * 120) . 'ms"><span class="av av--you" aria-hidden="true">+</span><span>' . e(W::t('Sizning do‘koningiz', 'Ваш магазин')) . '</span><b>' . e(W::t('shu yerda', 'здесь')) . '</b></li>';
        $card = '<div class="pHero__card" aria-hidden="true"><div class="pHero__ph"><img src="' . e(W::src($dp)) . '" alt="" loading="lazy" width="72" height="72"><div><small>' . e(W::t('Xaridor ko‘radi', 'Покупатель видит')) . '</small><b>' . e($dp['name']) . '</b></div></div><ul>' . $rows . '</ul>'
            . '<div class="pHero__click"><svg viewBox="0 0 24 24"><path d="M5 3l14 8-6 2-2 6z" fill="currentColor"/></svg>' . e(W::t('Do‘konga o‘tish', 'Перейти в магазин')) . '</div></div>';
    }
    $h = '<section class="wrap pHero"><div class="pHero__text"><nav class="crumbs"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / ' . e(W::t('Do‘konlarga', 'Магазинам')) . '</nav>'
        . '<p class="chip"><span class="chip__dot" aria-hidden="true"></span>' . e(W::t('Ulanish bepul', 'Подключение бесплатно')) . '</p>'
        . '<h1>' . e(W::t('Xaridorlar narxni solishtiradi.', 'Покупатели сравнивают цены.')) . ' <span>' . e(W::t('Do‘koningiz ham ro‘yxatda bo‘lsin.', 'Пусть ваш магазин тоже будет в списке.')) . '</span></h1>'
        . '<p class="lead">' . e(W::t("Arzonbek $stores ta do‘kondagi $models ta model narxini solishtiradi va xaridorni to‘g‘ridan-to‘g‘ri do‘kon sahifasiga yuboradi. Savatcha yo‘q: xarid sizning saytingizda.", "Arzonbek сравнивает цены на $models " . W::plural($models, 'модель', 'модели', 'моделей') . " техники в $stores " . W::plural($stores, 'магазине', 'магазинах', 'магазинах') . " и отправляет покупателя прямо на страницу магазина. Корзины нет: покупка на вашем сайте.")) . '</p>'
        . '<div class="pHero__cta"><a class="pill pill--blue" href="#lead">' . e(W::t('So‘rov qoldirish', 'Оставить заявку')) . ' →</a><a class="pill" href="#how">' . e(W::t('Qanday ulanadi', 'Как подключиться')) . '</a></div>'
        . '<div class="kpis kpis--3"><div><b data-count="' . $stores . '">' . $stores . '</b><small>' . e(W::t('do‘kon ulangan', 'магазинов подключено')) . '</small></div><div><b data-count="' . $models . '">' . $models . '</b><small>' . e(W::t('model', 'моделей')) . '</small></div><div><b>0 ' . e(W::t('so‘m', 'сум')) . '</b><small>' . e(W::t('ulanish narxi', 'стоимость подключения')) . '</small></div></div></div>'
        . '<div class="pHero__vis">' . $card . v_mascot(150, 194, 'pHero__m') . '</div></section>';
    $h .= '<section class="wrap reveal">' . v_two(W::t('Nima olasiz.', 'Что вы получаете.'), W::t('Tayyor xaridor.', 'Готового покупателя.')) . '<div class="tiles">';
    foreach ([
        ['M12 1v22 M17 5H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6', W::t('Bepul joylashuv', 'Бесплатно'), W::t('Ro‘yxatdagi o‘rin pulga sotilmaydi: tartib faqat narx bo‘yicha.', 'Место в списке не продаётся: порядок только по цене.')],
        ['M3 12h4l3 8 4-16 3 8h4', W::t('Qaynoq trafik', 'Тёплый трафик'), W::t('Xaridor narxlarni solishtirib, aynan sizning taklifingizni tanlab keladi.', 'Покупатель уже сравнил цены и выбрал именно ваше предложение.')],
        ['M12 7v5l3 2 M12 21a9 9 0 1 1 0-18 9 9 0 0 1 0 18z', W::t('Har soatda', 'Каждый час'), W::t('Narx va mavjudlik avtomatik yangilanadi, bo‘lib to‘lash narxi ham ko‘rinadi.', 'Цена и наличие обновляются сами, видна и цена в рассрочку.')],
        ['M4 20V10 M10 20V4 M16 20v-7 M22 20H2', W::t('O‘tishlar hisoboti', 'Отчёт по переходам'), W::t('Saytingizga qancha xaridor o‘tganini aytib beramiz.', 'Расскажем, сколько покупателей перешло на ваш сайт.')],
    ] as [$d, $t, $p]) $h .= '<article class="tile">' . $ic($d) . '<h2>' . e($t) . '</h2><p>' . e($p) . '</p></article>';
    $h .= '</div></section>';
    $h .= '<section class="wrap reveal" id="how">' . v_two(W::t('Qanday ulanadi.', 'Как подключиться.'), W::t('Uchta yo‘l, bittasini tanlang.', 'Три способа, выберите любой.')) . '<div class="ways">'
        . '<article class="way"><span class="way__n">1</span><h3>' . e(W::t('Tovarlar fidi', 'Фид товаров')) . '</h3><p>' . e(W::t('YML, XML, CSV yoki JSON havolasi. Eng tez yo‘l.', 'Ссылка на YML, XML, CSV или JSON. Самый быстрый путь.')) . '</p><pre>&lt;offer&gt;&#10;  &lt;name&gt;iPhone 17 256GB&lt;/name&gt;&#10;  &lt;price&gt;12990000&lt;/price&gt;&#10;  &lt;available&gt;true&lt;/available&gt;&#10;&lt;/offer&gt;</pre></article>'
        . '<article class="way"><span class="way__n">2</span><h3>API</h3><p>' . e(W::t('Tovarlar ro‘yxati JSON ko‘rinishida, token bilan.', 'Список товаров в JSON по токену.')) . '</p><pre>GET /api/products&#10;{ "name": "Galaxy A57",&#10;  "price": 5490000,&#10;  "url": "https://…" }</pre></article>'
        . '<article class="way"><span class="way__n">3</span><h3>' . e(W::t('Botga ruxsat', 'Доступ для бота')) . '</h3><p>' . e(W::t('Saytingizda Arzonbek botiga ruxsat bering. robots.txt ga amal qilamiz va sekin o‘qiymiz.', 'Разрешите нашего бота на сайте. Соблюдаем robots.txt и читаем медленно.')) . '</p><pre>User-Agent: Arzonbek/1.0&#10;Allow: /catalog/</pre></article>'
        . '</div><ol class="flow"><li><b>' . e(W::t('So‘rov', 'Заявка')) . '</b><span>' . e(W::t('2 daqiqa', '2 минуты')) . '</span></li><li><b>' . e(W::t('Ulash', 'Подключение')) . '</b><span>' . e(W::t('1–2 kun', '1–2 дня')) . '</span></li><li><b>' . e(W::t('Narxlar saytda', 'Цены на сайте')) . '</b><span>' . e(W::t('har soatda', 'каждый час')) . '</span></li></ol></section>';
    $h .= '<section class="wrap reveal"><div class="plogos"><p>' . e(W::t('Allaqachon ulangan', 'Уже подключены')) . '</p><div>';
    foreach (W::$config['stores'] as $sid => $s) $h .= '<span>' . W::av($sid) . e($s['name']) . '</span>';
    $h .= '</div></div></section>';
    $h .= '<section class="wrap reveal" id="lead"><div class="pForm"><div class="pForm__text">' . v_mascot(110, 142, 'pForm__m') . '<h2>' . e(W::t('Ulanish uchun so‘rov', 'Заявка на подключение')) . '</h2><p>' . e(W::t('Kontaktingizni qoldiring, biz o‘zimiz yozamiz va fid yoki API bo‘yicha yordam beramiz.', 'Оставьте контакт: мы сами напишем и поможем с фидом или API.')) . '</p>'
        . '<ul class="pForm__ok"><li>' . e(W::t('Shartnoma va to‘lov yo‘q', 'Без договора и оплаты')) . '</li><li>' . e(W::t('Istalgan vaqtda o‘chirish mumkin', 'Отключить можно в любой момент')) . '</li><li>' . e(W::t('Ma’lumotlar faqat bog‘lanish uchun', 'Данные только для связи')) . '</li></ul></div><div class="partners__box">';
    if ($state === 'ok') {
        $h .= '<div class="pForm__done">' . v_mascot(110, 142) . '<h2>' . e(W::t('Rahmat, so‘rov qabul qilindi!', 'Спасибо, заявка принята!')) . '</h2><p>' . e(W::t('Tez orada siz bilan bog‘lanamiz.', 'Скоро свяжемся с вами.')) . '</p></div>';
    } else {
        $err = ['bad' => W::t('Do‘kon nomi va telefon yoki Telegramni yozing.', 'Укажите название магазина и телефон или Telegram.'), 'limit' => W::t('Bugun juda ko‘p so‘rov yuborildi. Ertaga urinib ko‘ring.', 'Сегодня отправлено слишком много заявок. Попробуйте завтра.')][$state ?? ''] ?? null;
        $v = fn($k) => e((string) ($old[$k] ?? ''));
        $h .= ($err ? '<p class="report__err">' . e($err) . '</p>' : '')
            . '<form method="post" action="' . W::url('dokonlarga/') . '#lead" class="lead">'
            . '<div class="lead__2"><label>' . e(W::t('Do‘kon nomi', 'Название магазина')) . ' *<input name="shop" maxlength="100" required value="' . $v('shop') . '"></label>'
            . '<label>' . e(W::t('Sayt', 'Сайт')) . '<input name="site" maxlength="200" placeholder="https://" value="' . $v('site') . '"></label></div>'
            . '<div class="lead__2"><label>' . e(W::t('Telefon yoki Telegram', 'Телефон или Telegram')) . ' *<input name="contact" maxlength="100" required value="' . $v('contact') . '"></label>'
            . '<label>' . e(W::t('Ismingiz', 'Ваше имя')) . '<input name="name" maxlength="100" value="' . $v('name') . '"></label></div>'
            . '<label>' . e(W::t('Izoh: fid havolasi yoki savol', 'Комментарий: ссылка на фид или вопрос')) . '<textarea name="text" maxlength="1000" rows="3">' . $v('text') . '</textarea></label>'
            . '<input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
            . '<button class="pill pill--blue pill--wide">' . e(W::t('So‘rov yuborish', 'Отправить заявку')) . ' →</button></form>';
    }
    return $h . '</div></div></section>';
}
