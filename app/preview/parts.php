<?php
/** Markup of the preview pages. */
declare(strict_types=1);

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

final class PV
{
    public static string $lang = 'uz';
    public static array $D = [];
    public static function t(string $uz, string $ru): string { return self::$lang === 'ru' ? $ru : $uz; }
    public static function url(string $sub = ''): string { return (self::$lang === 'ru' ? '/ru' : '') . '/preview/' . $sub; }
    public static function asset(string $f): string { return '/assets/' . $f . '?v=' . filemtime(__DIR__ . '/../../assets/' . $f); }
    public static function num(int $n): string { return number_format($n, 0, '', "\u{202F}"); }
    public static function price(int $n): string { return self::num($n) . "\u{202F}" . self::t('so‘m', 'сум'); }
    public static function from(int $n): string { return self::t(self::price($n) . 'dan', 'от ' . self::price($n)); }
    public static function inStores(int $n): string { return self::t("$n ta do‘konda", 'в ' . $n . ($n % 10 === 1 && $n !== 11 ? ' магазине' : ' магазинах')); }
    public static function ago(int $m): string { return self::t("$m daqiqa oldin", "$m мин назад"); }
    public static function old(int $p, int $drop): int { return (int) round($p / (1 - $drop / 100) / 10000) * 10000; }

    /** Demo offers of a product, cheapest first. */
    public static function offers(array $p): array
    {
        $out = [];
        foreach (array_slice(self::$D['stores'], 0, $p['n']) as [$letter, $color, $du, $dr, $min, $diff]) {
            $d = (int) round($diff * $p['lo'] / 11990000 / 10000) * 10000;
            $out[] = ['name' => self::t("Do‘kon $letter", "Магазин $letter"), 'letter' => $letter, 'color' => $color,
                'delivery' => self::t($du, $dr), 'min' => $min, 'price' => $p['lo'] + $d, 'diff' => $d];
        }
        return $out;
    }
}

function pv_img(string $name, int $w, int $h, string $alt = '', string $cls = ''): string
{
    return '<img' . ($cls ? ' class="' . $cls . '"' : '') . ' src="' . PV::asset("preview/$name.svg") . '" width="' . $w . '" height="' . $h . '" alt="' . e($alt) . '">';
}
function pv_av(array $o): string { return '<span class="av" style="background:' . $o['color'] . '" aria-hidden="true">' . $o['letter'] . '</span>'; }
function pv_go(string $label, string $store, string $cls = 'pill pill--blue'): string
{
    return '<button type="button" class="' . $cls . '" data-store="' . e($store) . '">' . e($label) . '</button>';
}
function pv_two(string $a, string $b, string $tag = 'h2'): string { return "<$tag class=\"two\">" . e($a) . ' <span>' . e($b) . "</span></$tag>"; }

function pv_chart(array $p): string
{
    $k = $p['lo'] / 11990000;
    $mn = array_map(fn($v) => $v * $k, PV::$D['hist_min']);
    $av = array_map(fn($v) => $v * $k, PV::$D['hist_avg']);
    $lo = min($mn) * 0.965; $hi = max($av) * 1.012;
    $W = 420; $H = 270; $L = 62; $R = 10; $T = 10; $B = 28;
    $x = fn(int $i) => round($L + $i * ($W - $L - $R) / 12, 1);
    $y = fn(float $v) => round($T + ($hi - $v) * ($H - $T - $B) / ($hi - $lo), 1);
    $s = '';
    for ($g = 0; $g <= 4; $g++) {
        $v = $lo + ($hi - $lo) * $g / 4;
        $s .= '<path class="grid" d="M' . $L . ' ' . $y($v) . 'H' . ($W - $R) . '"/><text x="' . ($L - 8) . '" y="' . ($y($v) + 4) . '" text-anchor="end">' . number_format($v / 1000, 1, ',', '') . PV::t(' mln', ' млн') . '</text>';
    }
    foreach ([0 => PV::t('15-sen', '15 сен'), 4 => PV::t('15-okt', '15 окт'), 8 => PV::t('14-noy', '14 ноя'), 12 => PV::t('14-dek', '14 дек')] as $i => $lab) {
        $a = $i === 0 ? 'start' : ($i === 12 ? 'end' : 'middle');
        $s .= '<text x="' . $x($i) . '" y="' . ($H - 6) . '" text-anchor="' . $a . '">' . $lab . '</text>';
    }
    $path = function (array $d) use ($x, $y) { $o = []; foreach ($d as $i => $v) $o[] = $x($i) . ' ' . $y($v); return 'M' . implode(' L', $o); };
    $s .= '<path class="avg" d="' . $path($av) . '"/><path class="min" d="' . $path($mn) . '"/><circle cx="' . $x(12) . '" cy="' . $y($mn[12]) . '" r="6"/>';
    return '<div class="legend"><span class="l-min">' . e(PV::t('Eng past narx', 'Минимальная цена')) . '</span><span class="l-avg">' . e(PV::t('O‘rtacha narx', 'Средняя цена')) . '</span></div>'
        . '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e(PV::t('90 kunlik narx grafigi', 'График цены за 90 дней')) . '">' . $s . '</svg>';
}

function pv_rows(array $offers, int $n): string
{
    $s = '<div class="rows">';
    foreach (array_slice($offers, 0, $n) as $i => $o) {
        $s .= '<button type="button" class="orow' . ($i === 0 ? ' is-best' : '') . '" data-store="' . e($o['name']) . '">' . pv_av($o)
            . '<span class="orow__n"><b>' . e($o['name']) . '</b><small>' . PV::ago($o['min']) . '</small></span>'
            . '<span class="orow__p"><b>' . PV::price($o['price']) . '</b><small>' . ($i === 0 ? e(PV::t('Eng arzoni', 'Самая низкая')) : '+' . PV::num($o['diff'])) . '</small></span><i aria-hidden="true">↗</i></button>';
    }
    return $s . '</div>';
}

function pv_card(string $slug, bool $compare = false): string
{
    $p = PV::$D['products'][$slug];
    $href = PV::url("p/$slug/");
    return '<article class="card" data-brand="' . e($p['brand']) . '" data-price="' . $p['lo'] . '" data-drop="' . $p['drop'] . '">'
        . '<div class="card__top"><span class="badge">−' . $p['drop'] . '% ' . e(PV::t('haftada', 'за неделю')) . '</span>'
        . ($compare ? '<label class="cmp"><input type="checkbox" value="' . $slug . '">' . e(PV::t('Solishtirish', 'Сравнить')) . '</label>' : '') . '</div>'
        . '<a href="' . $href . '" class="card__img">' . pv_img($slug, 240, 282, $p['name']) . '</a>'
        . '<h3><a href="' . $href . '">' . e($p['name']) . '</a></h3>'
        . '<p class="card__price"><b>' . PV::from($p['lo']) . '</b> <s>' . PV::num(PV::old($p['lo'], $p['drop'])) . '</s></p>'
        . '<p class="muted">' . PV::inStores($p['n']) . ' · ' . PV::ago(PV::$D['stores'][0][4]) . '</p>'
        . '<a class="pill pill--blue" href="' . $href . '">' . e(PV::t('Narxlarni ko‘rish', 'Смотреть цены')) . '</a></article>';
}

function pv_home(): string
{
    $D = PV::$D; $tabs = ''; $panels = '';
    foreach ($D['top'] as $i => $slug) {
        $p = $D['products'][$slug]; $offers = PV::offers($p);
        $tabs .= '<button type="button" role="tab" id="tab-' . $slug . '" aria-controls="top-' . $slug . '" aria-selected="' . ($i === 0 ? 'true' : 'false') . '">' . ($i + 1) . '. ' . e($p['short']) . '</button>';
        $drop = (int) round(900000 * $p['lo'] / 11990000 / 10000) * 10000;
        $panels .= '<div class="top__panel" role="tabpanel" id="top-' . $slug . '" aria-labelledby="tab-' . $slug . '"' . ($i ? ' hidden' : '') . '>'
            . '<a class="top__prod" href="' . PV::url("p/$slug/") . '">' . pv_img($slug, 320, 375, $p['name']) . '<span class="top__text"><b class="top__name">' . e($p['short']) . '</b><span class="muted">' . $p['mem'] . ' · ' . PV::inStores($p['n']) . '</span><b class="top__from">' . PV::from($p['lo']) . '</b></span></a>'
            . '<div class="panel"><h2>' . e(PV::t('Narxlar', 'Цены')) . '</h2>' . pv_rows($offers, 5)
            . '<div class="panel__btns">' . pv_go(PV::t('Do‘konga o‘tish ↗', 'В магазин ↗'), $offers[0]['name']) . '<a class="pill" href="' . PV::url("p/$slug/") . '#narxlar">' . e(PV::t("Barchasi ({$p['n']})", "Все ({$p['n']})")) . '</a></div></div>'
            . '<div class="panel"><h2>' . e(PV::t('Narx grafigi', 'График цены')) . '</h2>' . pv_chart($p)
            . '<div class="stats"><div><small>' . e(PV::t('90 kunlik minimum', 'Минимум за 90 дней')) . '</small><b>' . PV::num($p['lo']) . '</b></div><div><small>' . e(PV::t('90 kunda arzonlashdi', 'Подешевел за 90 дней')) . '</small><b>−' . PV::num($drop) . '</b></div></div>'
            . '<button type="button" class="pill" data-soon>' . e(PV::t('Narx tushsa xabar bering', 'Сообщить о снижении')) . '</button></div></div>';
    }
    $h = '<section class="top" aria-label="' . e(PV::t('Qidiruvda top', 'Топ поиска')) . '"><div class="top__head"><h1 class="two">' . e(PV::t('Qidiruvda top', 'Топ поиска')) . ' <span>' . e(PV::t('bugun', 'сегодня')) . '</span></h1><div class="tabs" role="tablist">' . $tabs . '</div></div>' . $panels . '</section>';

    $h .= '<section class="wrap cats">';
    foreach ([['phone', 'Telefonlar', 'Телефоны'], ['laptop', 'Noutbuklar', 'Ноутбуки'], ['tv', 'Televizorlar', 'Телевизоры'], ['tablet', 'Planshetlar', 'Планшеты'], ['head', 'Quloqchinlar', 'Наушники'], ['watch', 'Smart soatlar', 'Смарт-часы'], ['home', 'Maishiy texnika', 'Бытовая техника']] as [$k, $uz, $ru]) {
        $inner = pv_img("cat-$k", 200, 150) . '<span>' . e(PV::t($uz, $ru)) . '</span>';
        $h .= $k === 'phone' ? '<a href="' . PV::url('telefonlar/') . '">' . $inner . '</a>' : '<button type="button" data-soon>' . $inner . '</button>';
    }
    $h .= '</section>';

    $h .= '<section class="wrap">' . pv_two(PV::t('Eng yangisi.', 'Новинки.'), PV::t('Narxi bilan birga.', 'Сразу с ценой.')) . '<div class="talls">';
    foreach ([['rose', 'tall-honor', 'Honor X9c', 3690000, 8], ['sky', 'tall-watch', PV::t('Smart soat', 'Смарт-часы'), 2650000, 7], ['lilac', 'tall-laptop', PV::t('Noutbuk 15″', 'Ноутбук 15″'), 6450000, 6], ['mint', 'tall-head', PV::t('Simsiz quloqchin', 'Беспроводные наушники'), 1390000, 9]] as [$tint, $img, $name, $price, $n]) {
        $inner = '<b>' . e($name) . '</b><strong>' . PV::from($price) . '</strong><small>' . PV::inStores($n) . '</small>' . pv_img($img, 270, 230);
        $h .= $img === 'tall-honor' ? '<a class="tall ' . $tint . '" href="' . PV::url('p/honor-x9c/') . '">' . $inner . '</a>' : '<button type="button" class="tall ' . $tint . '" data-soon>' . $inner . '</button>';
    }
    $h .= '</div></section>';

    $avs = '';
    foreach (PV::offers($D['products']['iphone-16']) as $o) $avs .= '<span class="store">' . pv_av($o) . e($o['name']) . '</span>';
    $h .= '<section class="wrap bento"><div class="bento__a"><div>' . pv_two(PV::t('Narx tushsa,', 'Подешевеет —'), PV::t('Arzonbek xabar beradi.', 'Arzonbek сообщит.'))
        . '<p>' . e(PV::t('Tovarni kuzatuvga qo‘shing — kerakli narxga yetganda Telegram orqali yozamiz.', 'Добавьте товар в отслеживание — напишем в Telegram, когда цена дойдёт до нужной.')) . '</p><button type="button" class="pill pill--blue" data-soon>' . e(PV::t('Narxni kuzatish', 'Следить за ценой')) . '</button></div>' . pv_img('mascot', 200, 260) . '</div>'
        . '<div class="bento__b"><span class="big">9</span><b>' . e(PV::t('ta do‘kon bir sahifada', 'магазинов на одной странице')) . '</b><div class="stores">' . $avs . '</div></div></section>';

    $h .= '<section class="wrap">' . pv_two(PV::t('Arzonlashdi.', 'Подешевели.'), PV::t('Oxirgi 7 kunda narxi tushganlar.', 'Цена снизилась за 7 дней.')) . '<div class="grid">';
    foreach (['redmi-note-14-pro', 'galaxy-a56', 'infinix-note-50', 'galaxy-s25'] as $s) $h .= pv_card($s);
    $h .= '</div></section>';

    $side = function (string $s) use ($D) { $p = $D['products'][$s]; return '<a href="' . PV::url("p/$s/") . '">' . pv_img($s, 250, 290, $p['name']) . '<b>' . e($p['short']) . '</b><span class="muted">' . $p['scr'] . ' · ' . $p['mem'] . ' · ' . $p['cam'] . '</span><strong>' . PV::from($p['lo']) . '</strong></a>'; };
    $h .= '<section class="wrap versus">' . pv_two(PV::t('Qaysi birini olasiz?', 'Что выбрать?'), PV::t('Yonma-yon qarang.', 'Сравните рядом.')) . '<div>' . $side('iphone-16') . $side('galaxy-s25') . '</div><a class="pill pill--blue" href="' . PV::url('solishtirish/') . '?p=iphone-16,galaxy-s25">' . e(PV::t('To‘liq solishtirish', 'Сравнить полностью')) . '</a></section>';
    return $h;
}

function pv_product(string $slug): string
{
    $p = PV::$D['products'][$slug]; $offers = PV::offers($p); $best = $offers[0];
    $save = end($offers)['price'] - $best['price'];
    $sw = '';
    if ($slug === 'iphone-16') {
        $sw = '<div class="swatches">';
        foreach (['#3e5cc2', '#2b2f3a', '#e9ebf0', '#f2b8cb', '#6fb8b4'] as $i => $c) {
            $sw .= '<button type="button" aria-label="' . e(PV::t('Rang', 'Цвет')) . ' ' . ($i + 1) . '" aria-pressed="' . ($i === 0 ? 'true' : 'false') . '" data-img="' . PV::asset("preview/iphone-16-c$i.svg") . '"><span style="background:' . $c . '"></span></button>';
        }
        $sw .= '</div>';
    }
    $h = '<section class="wrap pdp"><div class="gallery">' . pv_img($slug, 420, 493, $p['name'], 'gallery__img') . '</div><div class="buy">'
        . '<nav class="crumbs"><a href="' . PV::url('telefonlar/') . '">' . e(PV::t('Telefonlar', 'Телефоны')) . '</a> / ' . e($p['brand']) . '</nav><h1>' . e($p['short']) . '</h1>' . $sw
        . '<span class="mem">' . $p['mem'] . '</span>'
        . '<div class="best"><p class="best__t">' . pv_img('mark', 48, 48) . e(PV::t('Arzonbek topdi — eng arzoni', 'Arzonbek нашёл — дешевле всего')) . '</p><p class="best__p">' . PV::price($best['price']) . '</p>'
        . '<p class="best__s">' . pv_av($best) . '<b>' . e($best['name']) . '</b><span class="muted">· ' . PV::ago($best['min']) . '</span></p>'
        . pv_go(PV::t('Do‘konga o‘tish ↗', 'Перейти в магазин ↗'), $best['name'], 'pill pill--blue pill--wide')
        . '<p class="best__save">' . e(PV::t('Eng qimmatiga nisbatan ' . PV::price($save) . ' tejaysiz', 'Экономия ' . PV::price($save) . ' против самой высокой цены')) . '</p></div></div></section>';

    $h .= '<section class="wrap" id="narxlar">' . pv_two(PV::t('Barcha narxlar.', 'Все цены.'), PV::t("{$p['n']} ta do‘kon yonma-yon.", "{$p['n']} магазинов рядом.")) . '<div class="table">';
    foreach ($offers as $i => $o) {
        $h .= '<div class="tr' . ($i === 0 ? ' is-best' : '') . '"><span class="td-n">' . pv_av($o) . '<b>' . e($o['name']) . '</b></span><b class="td-p">' . PV::price($o['price']) . '</b><span class="td-d">' . e($o['delivery']) . '</span><span class="td-t muted">' . PV::ago($o['min']) . '</span>'
            . pv_go(PV::t('Do‘konga o‘tish ↗', 'В магазин ↗'), $o['name'], 'pill pill--sm' . ($i === 0 ? ' pill--blue' : '')) . '</div>';
    }
    $h .= '</div></section>';
    $h .= '<section class="wrap specs">';
    foreach ([['sky', $p['scr'], PV::t('ekran', 'экран')], ['lilac', $p['cam'], PV::t('asosiy kamera', 'основная камера')], ['sand', $p['ram'], 'RAM'], ['mint', PV::num($p['bat']), PV::t('mAh batareya', 'мАч батарея')]] as [$tint, $v, $l]) {
        $h .= '<div class="' . $tint . '"><b>' . e($v) . '</b><span>' . e($l) . '</span></div>';
    }
    $h .= '</section><section class="wrap">' . pv_two(PV::t('Narx tarixi.', 'История цены.'), PV::t('90 kun ichida.', 'За 90 дней.')) . '<div class="histbox">' . pv_chart($p) . '</div></section>';
    $h .= '<section class="wrap">' . pv_two(PV::t('Yana qarang.', 'Ещё варианты.'), PV::t('O‘xshash telefonlar.', 'Похожие телефоны.')) . '<div class="grid">';
    foreach (array_slice(array_values(array_diff(array_keys(PV::$D['products']), [$slug])), 0, 4) as $s) $h .= pv_card($s);
    $h .= '</div></section>';
    $h .= '<div class="sticky"><span><b>' . PV::price($best['price']) . '</b><small>' . e($best['name']) . ' · ' . PV::ago($best['min']) . '</small></span>' . pv_go(PV::t('Do‘konga o‘tish ↗', 'В магазин ↗'), $best['name']) . '</div>';
    return $h;
}

function pv_category(): string
{
    $count = count(PV::$D['products']);
    $h = '<section class="wrap cathead"><h1 class="two">' . e(PV::t('Telefonlar.', 'Телефоны.')) . ' <span>' . e(PV::t("$count ta model.", "$count моделей.")) . '</span></h1><div class="chips">';
    $brands = array_values(array_unique(array_column(PV::$D['products'], 'brand')));
    $h .= '<button type="button" data-brand="" aria-pressed="true">' . e(PV::t('Hammasi', 'Все')) . '</button>';
    foreach ($brands as $b) $h .= '<button type="button" data-brand="' . e($b) . '" aria-pressed="false">' . e($b) . '</button>';
    $h .= '</div><label class="sort">' . e(PV::t('Saralash', 'Сортировка')) . ' <select id="sort"><option value="">' . e(PV::t('Ommaboplari', 'Популярные')) . '</option><option value="price">' . e(PV::t('Avval arzoni', 'Сначала дешёвые')) . '</option><option value="drop">' . e(PV::t('Ko‘p arzonlaganlari', 'Сильнее подешевели')) . '</option></select></label></section>';
    $h .= '<section class="wrap"><div class="grid" id="list">';
    foreach (array_keys(PV::$D['products']) as $s) $h .= pv_card($s, true);
    $h .= '</div></section><a class="cmpbar pill pill--blue" id="cmpbar" hidden href="' . PV::url('solishtirish/') . '" data-label="' . e(PV::t('Solishtirish', 'Сравнить')) . '"></a>';
    return $h;
}

function pv_compare(): string
{
    $q = is_string($_GET['p'] ?? null) ? explode(',', $_GET['p']) : [];
    $slugs = array_slice(array_values(array_unique(array_filter($q, fn($s) => isset(PV::$D['products'][$s])))), 0, 3);
    if (count($slugs) < 2) $slugs = ['iphone-16', 'galaxy-s25', 'xiaomi-15'];
    $ps = array_map(fn($s) => PV::$D['products'][$s], $slugs);
    $cols = count($ps);
    $min = min(array_column($ps, 'lo'));
    $h = '<section class="wrap cmphead"><h1 class="two">' . e(PV::t('Solishtirish.', 'Сравнение.')) . ' <span>' . e(PV::t('Farqi bir qarashda.', 'Разница с одного взгляда.')) . '</span></h1><label class="cmp"><input type="checkbox" id="diff">' . e(PV::t('Faqat farqlar', 'Только различия')) . '</label></section>';
    $h .= '<section class="wrap compare" style="--n:' . $cols . '"><div class="compare__row compare__row--head">';
    foreach ($slugs as $i => $s) {
        $p = $ps[$i]; $best = PV::offers($p)[0];
        $h .= '<div>' . pv_img($s, 260, 305, $p['name']) . '<b class="compare__n">' . e($p['short']) . '</b><b class="compare__p' . ($p['lo'] === $min ? ' is-best' : '') . '">' . PV::from($p['lo']) . '</b><small class="muted">' . e($best['name']) . ' · ' . PV::ago($best['min']) . '</small>' . pv_go(PV::t('Do‘konga ↗', 'В магазин ↗'), $best['name']) . '</div>';
    }
    $h .= '</div>';
    foreach ([[PV::t('Ekran', 'Экран'), 'scr'], [PV::t('Xotira', 'Память'), 'mem'], ['RAM', 'ram'], [PV::t('Asosiy kamera', 'Основная камера'), 'cam'], [PV::t('Batareya, mAh', 'Батарея, мАч'), 'bat'], [PV::t('Og‘irligi, g', 'Вес, г'), 'w'], [PV::t('Do‘konlar soni', 'Магазинов'), 'n']] as [$label, $key]) {
        $vals = array_column($ps, $key);
        $h .= '<div class="compare__line' . (count(array_unique($vals)) === 1 ? ' is-same' : '') . '"><span>' . e($label) . '</span><div class="compare__row">';
        foreach ($vals as $v) $h .= '<b>' . e(is_int($v) ? PV::num($v) : $v) . '</b>';
        $h .= '</div></div>';
    }
    return $h . '</section>';
}

/** Full document, or false when the path is unknown (the caller answers 404). */
function pv_page(array $D, string $lang, ?string $page, ?string $slug, string $sub): bool
{
    if ($page === null) return false;
    PV::$D = $D; PV::$lang = $lang;
    $titles = ['home' => PV::t('Narxlarni solishtirish', 'Сравнение цен'), 'category' => PV::t('Telefonlar', 'Телефоны'), 'compare' => PV::t('Solishtirish', 'Сравнение'), 'product' => $slug ? $D['products'][$slug]['name'] : ''];
    $body = match ($page) { 'home' => pv_home(), 'product' => pv_product($slug), 'category' => pv_category(), 'compare' => pv_compare() };
    $other = ($lang === 'ru' ? '' : '/ru') . '/preview/' . $sub;
    $cur = (PV::url($sub));
    $search = [];
    foreach ($D['products'] as $s => $p) $search[] = ['n' => $p['name'], 'u' => PV::url("p/$s/"), 'p' => PV::from($p['lo'])];
    $nav = '<a href="' . PV::url('telefonlar/') . '"' . ($page === 'category' ? ' aria-current="page"' : '') . '>' . e(PV::t('Telefonlar', 'Телефоны')) . '</a>';
    foreach ([['Noutbuklar', 'Ноутбуки'], ['Televizorlar', 'Телевизоры'], ['Planshetlar', 'Планшеты'], ['Quloqchinlar', 'Наушники']] as [$uz, $ru]) $nav .= '<button type="button" data-soon>' . e(PV::t($uz, $ru)) . '</button>';
    $nav .= '<a href="' . PV::url('solishtirish/') . '"' . ($page === 'compare' ? ' aria-current="page"' : '') . '>' . e(PV::t('Solishtirish', 'Сравнение')) . '</a>';
    ?><!DOCTYPE html>
<html lang="<?= $lang ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<meta name="theme-color" content="#1652f0">
<title><?= e($titles[$page]) ?> | Arzonbek (<?= e(PV::t('sinov', 'тест')) ?>)</title>
<link rel="icon" type="image/svg+xml" href="<?= PV::asset('preview/mark.svg') ?>">
<link rel="preload" href="/assets/fonts/manrope-latin-wght-normal.woff2" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="<?= PV::asset('preview.css') ?>">
</head>
<body class="pg-<?= $page ?>">
<p class="demobar"><?= e(PV::t('Sinov versiyasi: do‘konlar, narxlar va xususiyatlar shartli (demo).', 'Тестовая версия: магазины, цены и характеристики условные (демо).')) ?></p>
<header class="nav">
  <a class="logo" href="<?= PV::url() ?>" aria-label="Arzonbek"><?= pv_img('mark', 44, 44) ?><span>arzon<b>bek</b></span></a>
  <nav id="menu"><?= $nav ?></nav>
  <div class="lang"><a href="<?= $lang === 'uz' ? $cur : $other ?>"<?= $lang === 'uz' ? ' aria-current="true"' : '' ?>>O‘zb</a><a href="<?= $lang === 'ru' ? $cur : $other ?>"<?= $lang === 'ru' ? ' aria-current="true"' : '' ?>>Рус</a></div>
  <button type="button" class="burger" aria-controls="menu" aria-expanded="false" aria-label="<?= e(PV::t('Menyu', 'Меню')) ?>"><i></i><i></i></button>
</header>
<form class="search" role="search" autocomplete="off">
  <label class="sr" for="q"><?= e(PV::t('Qidiruv', 'Поиск')) ?></label>
  <input id="q" type="search" placeholder="<?= e(PV::t('Qaysi telefon kerak?', 'Какой телефон нужен?')) ?>">
  <button class="pill pill--blue"><?= e(PV::t('Qidirish', 'Найти')) ?></button>
  <div class="suggest" id="suggest" hidden data-empty="<?= e(PV::t('Hech narsa topilmadi', 'Ничего не нашлось')) ?>"></div>
</form>
<main><?= $body ?></main>
<footer class="foot"><a class="logo" href="<?= PV::url() ?>"><?= pv_img('mark', 36, 36) ?><span>arzon<b>bek</b></span></a>
  <p><?= e(PV::t('Arzonbek narxlarni solishtiradi. Saytda hech narsa sotilmaydi — xarid do‘kon saytida amalga oshadi.', 'Arzonbek сравнивает цены. На сайте ничего не продаётся — покупка оформляется на сайте магазина.')) ?></p></footer>
<div class="toast" role="status" hidden
  data-store="<?= e(PV::t('Demo: bu yerda {s} saytiga havola bo‘ladi.', 'Демо: здесь будет ссылка на сайт «{s}».')) ?>"
  data-soon="<?= e(PV::t('Bu bo‘lim tez orada.', 'Этот раздел скоро появится.')) ?>"></div>
<script type="application/json" id="catalog"><?= json_encode($search, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script src="<?= PV::asset('preview.js') ?>" defer></script>
</body>
</html>
<?php
    return true;
}
