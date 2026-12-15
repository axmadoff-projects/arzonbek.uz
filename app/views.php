<?php
/** Public pages built from storage/phones.json. Markup and classes follow the approved showroom design. */
declare(strict_types=1);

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
    $href = W::url("telefon/$key/");
    $badge = (!$o['avail'] ? '<span class="badge badge--grey">' . e(W::t('Sotuvda yo‘q', 'Нет в наличии')) . '</span>' : '<span class="badge badge--plain">' . e(W::ram($p['ram'], $p['rom'])) . '</span>');
    $n = count($p['offers']);
    $d = W::spread($p)[2];
    $mo = W::month($p);
    return '<article class="card" data-brand="' . e($p['brand']) . '" data-price="' . $o['price'] . '" data-rom="' . $p['rom'] . '" data-avail="' . ($o['avail'] ? 1 : 0) . '" data-month="' . ($mo ? 1 : 0) . '" data-new="' . (int) ($p['first'] ?? 0) . '">'
        . '<div class="card__top">' . $badge . ($compare ? '<label class="cmp"><input type="checkbox" value="' . e($key) . '">' . e(W::t('Solishtirish', 'Сравнить')) . '</label>' : '') . '</div>'
        . '<a href="' . $href . '" class="card__img" tabindex="-1" aria-hidden="true">' . W::img($p, 240, 240) . '</a>'
        . '<h3><a href="' . $href . '">' . e($p['name']) . ' <span>' . e(W::mem($p['rom'])) . '</span></a></h3>'
        . '<p class="card__price"><b>' . ($n > 1 ? W::from($o['price']) : W::price($o['price'])) . '</b>' . ($mo ? '<small class="card__mo">' . e(W::perMonth($mo[0])) . '</small>' : '') . '</p>'
        . v_dots($p)
        . '<p class="muted">' . W::inStores($n) . ($d > 0 ? ' · <span class="gap">' . e(W::t(W::mln($d) . ' farq', 'разница ' . W::mln($d))) . '</span>' : ' · ' . W::ago((int) $o['seen'])) . '</p>'
        . '<a class="pill pill--blue" href="' . $href . '">' . e(W::t('Narxlarni ko‘rish', 'Смотреть цены')) . '</a></article>';
}

/** Small coloured dots of the stores that sell the phone, cheapest first. */
function v_dots(array $p): string
{
    if (count($p['offers']) < 2) return '';
    $h = '<p class="dots">';
    foreach (Catalog::offers($p) as $s => $o) $h .= '<span style="--c:' . e(W::store($s)['color']) . '"><i></i>' . e(W::store($s)['name']) . ' <b>' . e(W::mln($o['price'])) . '</b></span>';
    return $h . '</p>';
}

/** Lowest-price history chart (SVG), or null when there are fewer than 2 days. */
function v_chart(string $key): ?string
{
    $h = W::$hist[$key] ?? [];
    if (count($h) < 5) return null; // a line needs a few days to mean something
    $h = array_slice($h, -90, null, true);
    $dates = array_keys($h); $vals = array_values($h); $n = count($vals);
    $lo = min($vals); $hi = max($vals);
    if ($hi === $lo) { $lo = (int) ($lo * 0.97); $hi = (int) ($hi * 1.03); }
    $pad = ($hi - $lo) * 0.12; $lo -= $pad; $hi += $pad;
    $W = 640; $H = 240; $L = 70; $R = 14; $T = 10; $B = 28;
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
    return '<svg class="chart" viewBox="0 0 ' . $W . ' ' . $H . '" role="img" aria-label="' . e(W::t('Eng arzon narx tarixi', 'История минимальной цены')) . '">' . $s . '</svg>';
}

/** Store price bars: one bar per store, the cheapest is green. Width is relative to the highest price. */
function v_bars(array $p, string $key): string
{
    $offers = W::live($p);
    $hi = max(array_column($offers, 'price')) ?: 1;
    $lo = min(array_column($offers, 'price'));
    $h = '<ul class="bars">';
    foreach ($offers as $s => $o) {
        $w = max(18, round($o['price'] / $hi * 100));
        $h .= '<li' . ($o['price'] === $lo && count($offers) > 1 ? ' class="is-best"' : '') . '><span class="bars__n">' . W::av($s) . e(W::store($s)['name']) . '</span>'
            . '<span class="bars__t"><i style="--w:' . $w . '%"></i></span><b>' . e(W::mln($o['price'])) . '</b></li>';
    }
    return $h . '</ul>';
}

/** Home showcase: tabs of phones, each with photo, store prices and a price chart. */
function v_showcase(): string
{
    $keys = W::showcase(6);
    if (!$keys) return '';
    $tabs = ''; $panels = '';
    foreach ($keys as $i => $k) {
        $p = W::product($k);
        $offers = W::live($p);
        [$lo, $hi, $d] = W::spread($p);
        $href = W::url("telefon/$k/");
        $id = 'sc-' . $i;
        $tabs .= '<button type="button" role="tab" id="t-' . $id . '" aria-controls="' . $id . '" aria-selected="' . ($i ? 'false' : 'true') . '"' . ($i ? ' tabindex="-1"' : '') . '>' . e($p['model']) . ' <small>' . e(W::mem($p['rom'])) . '</small></button>';
        $rows = ''; $j = 0;
        foreach ($offers as $s => $o) {
            $rows .= '<a class="orow' . ($j === 0 && count($offers) > 1 ? ' is-best' : '') . '" href="' . W::go($s, $k) . '" rel="nofollow noopener" target="_blank">' . W::av($s)
                . '<span class="orow__n"><b>' . e(W::store($s)['name']) . '</b><small>' . e(W::ago((int) $o['seen'])) . ((int) ($o['colors'] ?? 1) > 1 ? ' · ' . e(W::t($o['colors'] . ' xil rang', $o['colors'] . ' ' . W::plural((int) $o['colors'], 'цвет', 'цвета', 'цветов'))) : '') . '</small></span>'
                . '<span class="orow__p"><b>' . W::price($o['price']) . '</b>' . ($j === 0 && $d > 0 ? '<small>' . e(W::t('eng arzoni', 'дешевле всех')) . '</small>' : ($d > 0 ? '<small>+' . e(W::mln($o['price'] - $lo)) . '</small>' : '')) . '</span><i aria-hidden="true">↗</i></a>';
            $j++;
        }
        $chart = v_chart($k);
        $sibs = W::siblings($p);
        $mem = '';
        if (count($sibs) > 1) {
            $mx = max(array_map(fn($q) => W::low($q), $sibs)) ?: 1;
            $mem = '<h3 class="panel__h">' . e(W::t('Xotira bo‘yicha narx', 'Цена по объёму памяти')) . '</h3><ul class="bars bars--mem">';
            foreach ($sibs as $sk => $q) {
                $mem .= '<li' . ($sk === $k ? ' class="is-cur"' : '') . '><a class="bars__n" href="' . W::url("telefon/$sk/") . '">' . e(W::ram($q['ram'], $q['rom'])) . '</a><span class="bars__t"><i style="--w:' . max(18, round(W::low($q) / $mx * 100)) . '%"></i></span><b>' . e(W::mln(W::low($q))) . '</b></li>';
            }
            $mem .= '</ul>';
        }
        $panels .= '<div class="top__panel" role="tabpanel" id="' . $id . '" aria-labelledby="t-' . $id . '"' . ($i ? ' hidden' : '') . '>'
            . '<a class="top__prod" href="' . $href . '">' . W::img($p, 260, 260) . '<span class="top__text"><b class="top__name">' . e($p['name']) . '</b><span class="muted">' . e(W::ram($p['ram'], $p['rom'])) . ' · ' . W::inStores(count($offers)) . '</span>'
            . '<b class="top__from">' . W::from($lo) . '</b></span></a>'
            . '<div class="panel"><h2>' . e(W::t('Do‘konlardagi narxlar', 'Цены в магазинах')) . '</h2><div class="rows">' . $rows . '</div>'
            . ($d > 0 ? '<p class="save">' . e(W::t('Arzonbek bilan ' . W::price($d) . ' tejaysiz', 'С Arzonbek экономия ' . W::price($d))) . '</p>' : '')
            . '<a class="pill pill--blue" href="' . $href . '">' . e(W::t('Batafsil ko‘rish', 'Подробнее')) . '</a></div>'
            . '<div class="panel"><h2>' . e(W::t('Narx grafigi', 'График цен')) . '</h2>'
            . ($chart ? '<div class="legend"><span>' . e(W::t('Eng arzon narx', 'Минимальная цена')) . '</span></div>' . $chart : v_bars($p, $k)
                . '<div class="stats"><div><small>' . e(W::t('Eng arzon', 'Минимум')) . '</small><b>' . e(W::mln($lo)) . '</b></div><div><small>' . e(W::t('Farq', 'Разница')) . '</small><b>' . ($d > 0 ? e(W::mln($d)) . ' · ' . round($d / $hi * 100) . '%' : '—') . '</b></div></div>')
            . $mem . '</div></div>';
    }
    return '<div class="top__head"><div class="tabs" role="tablist" aria-label="' . e(W::t('Mashhur telefonlar', 'Популярные телефоны')) . '">' . $tabs . '</div></div>' . $panels;
}

/** Running line: the biggest differences between stores right now. */
function v_ticker(): string
{
    $gaps = W::gaps(12);
    if (count($gaps) < 3) return '';
    $items = '';
    foreach ($gaps as $k => $d) {
        $p = W::product($k);
        [$sid] = W::best($p);
        $items .= '<a href="' . W::url("telefon/$k/") . '"><b>' . e($p['name'] . ' ' . W::mem($p['rom'])) . '</b> ' . e(W::t(W::store($sid)['name'] . 'da ' . W::mln($d) . ' arzonroq', 'в ' . W::store($sid)['name'] . ' дешевле на ' . W::mln($d))) . '</a>';
    }
    return '<section class="ticker" aria-label="' . e(W::t('Do‘konlar orasidagi eng katta farqlar', 'Самая большая разница между магазинами')) . '"><span class="ticker__l">' . v_mascot(28, 36) . e(W::t('Arzonbek topdi', 'Arzonbek нашёл')) . '</span>'
        . '<div class="ticker__m"><div class="ticker__in">' . $items . '</div><div class="ticker__in" aria-hidden="true">' . preg_replace('~<a ~', '<a tabindex="-1" ', $items) . '</div></div></section>';
}

function v_home(): string
{
    $all = W::$cat['products'];
    $count = count($all); $stores = W::storeCount();
    $gaps = W::gaps(200);
    $maxGap = $gaps ? max($gaps) : 0;
    $h = '<section class="top">'
        . '<div class="top__hello">' . v_mascot(84, 108, 'top__m') . '<div><p class="chip"><span class="chip__dot" aria-hidden="true"></span>' . e(W::t('Narxlar ' . W::ago(W::updated()) . ' yangilandi', 'Цены обновлены ' . W::ago(W::updated()))) . '</p>'
        . '<h1>' . W::t('Salom, men <em>Arzonbek</em>! Telefonning eng arzon narxini topaman.', 'Привет, я <em>Arzonbek</em>! Найду телефон дешевле.') . '</h1></div>'
        . '<ul class="facts"><li><b data-count="' . $count . '">' . $count . '</b>' . e(W::t('ta model', W::plural($count, 'модель', 'модели', 'моделей'))) . '</li>'
        . '<li><b data-count="' . $stores . '">' . $stores . '</b>' . e(W::t('ta do‘kon', W::plural($stores, 'магазин', 'магазина', 'магазинов'))) . '</li>'
        . ($maxGap ? '<li><b>' . e(W::mln($maxGap)) . '</b>' . e(W::t('eng katta farq', 'макс. разница')) . '</li>' : '') . '</ul></div>'
        . v_showcase() . '</section>' . v_ticker();

    // Where the difference between stores is the biggest.
    if (count($gaps) >= 4) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Farq katta.', 'Большая разница.'), W::t('Do‘konlar orasida narxi eng ko‘p farq qiladiganlar.', 'Где цены в магазинах отличаются сильнее всего.')) . '<div class="grid">';
        foreach (array_slice(array_keys($gaps), 0, 8) as $k) $h .= v_card($k, $all[$k]);
        $h .= '</div><p class="more"><a class="pill" href="' . W::url('telefonlar/') . '">' . e(W::t("Barcha telefonlar ($count)", "Все телефоны ($count)")) . '</a></p></section>';
    }

    // Brands and price bands.
    $brands = array_count_values(array_column($all, 'brand'));
    arsort($brands);
    $h .= '<section class="wrap split reveal"><div class="tile"><h2 class="tile__t">' . e(W::t('Brendlar', 'Бренды')) . '</h2><div class="chips chips--links">';
    foreach ($brands as $b => $n) $h .= '<a href="' . W::url('telefonlar/') . '#brand=' . rawurlencode($b) . '">' . e($b) . ' <span>' . $n . '</span></a>';
    $h .= '</div></div><div class="tile"><h2 class="tile__t">' . e(W::t('Byudjet bo‘yicha', 'По бюджету')) . '</h2><div class="bands">';
    foreach ([[0, 2000000], [2000000, 4000000], [4000000, 8000000], [8000000, 15000000], [15000000, 0]] as [$a, $b]) {
        $n = count(array_filter($all, fn($p) => W::low($p) >= $a && ($b === 0 || W::low($p) < $b)));
        if (!$n) continue;
        $label = $b === 0 ? W::t(W::mln($a) . ' dan qimmat', 'дороже ' . W::mln($a)) : ($a === 0 ? W::t(W::mln($b) . ' gacha', 'до ' . W::mln($b)) : W::mln($a) . ' – ' . W::mln($b));
        $h .= '<a href="' . W::url('telefonlar/') . '#price=' . $a . '-' . $b . '"><b>' . e($label) . '</b><span>' . $n . ' ' . e(W::t('ta model', W::plural($n, 'модель', 'модели', 'моделей'))) . '</span></a>';
    }
    $h .= '</div></div></section>';

    return $h . v_faq();
}

/** FAQ: answers that follow from how the site works. Also used for FAQPage JSON-LD. */
function v_faq_items(): array
{
    $stores = implode(', ', array_map(fn($s) => $s['name'], W::$config['stores']));
    return [
        [W::t('Arzonbekda telefon sotib olsa bo‘ladimi?', 'Можно ли купить телефон на Arzonbek?'), W::t('Yo‘q. Arzonbek faqat narxlarni solishtiradi. «Do‘konga o‘tish» tugmasi sizni do‘kon saytiga olib boradi, xarid o‘sha yerda bo‘ladi.', 'Нет. Arzonbek только сравнивает цены. Кнопка «В магазин» ведёт на сайт магазина, покупка оформляется там.')],
        [W::t('Narxlar qayerdan olinadi?', 'Откуда берутся цены?'), W::t("Do‘konlarning ochiq sahifalaridan: hozir $stores. Narxlar har 3 soatda yangilanadi, har bir narx yonida tekshirilgan vaqti yozilgan.", "С открытых страниц магазинов: сейчас это $stores. Цены обновляются каждые 3 часа, у каждой цены указано время проверки.")],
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

function v_category(): string
{
    $list = W::sorted();
    $count = count($list);
    $brands = array_count_values(array_column($list, 'brand'));
    arsort($brands);
    $roms = array_unique(array_column($list, 'rom'));
    sort($roms);
    $h = '<section class="wrap cathead"><nav class="crumbs"><a href="' . W::url() . '">' . e(W::t('Bosh sahifa', 'Главная')) . '</a> / ' . e(W::t('Telefonlar', 'Телефоны')) . '</nav>'
        . '<h1 class="two">' . e(W::t('Telefonlar.', 'Телефоны.')) . ' <span id="found" data-t="' . e(W::t('{n} ta model', '{n} моделей')) . '">' . e(W::t("$count ta model", "$count моделей")) . '</span></h1>'
        . '<div class="chips" id="brands"><button type="button" data-brand="" aria-pressed="true">' . e(W::t('Hammasi', 'Все')) . '</button>';
    foreach ($brands as $b => $n) $h .= '<button type="button" data-brand="' . e($b) . '" aria-pressed="false">' . e($b) . '</button>';
    $h .= '</div><div class="filters">'
        . '<label>' . e(W::t('Narx', 'Цена')) . ' <select id="price"><option value="">' . e(W::t('Istalgan', 'Любая')) . '</option>';
    foreach ([[0, 2000000], [2000000, 4000000], [4000000, 8000000], [8000000, 15000000], [15000000, 0]] as [$a, $b]) {
        $h .= '<option value="' . $a . '-' . $b . '">' . e($b === 0 ? W::t(W::mln($a) . ' dan qimmat', 'дороже ' . W::mln($a)) : ($a === 0 ? W::t(W::mln($b) . ' gacha', 'до ' . W::mln($b)) : W::mln($a) . ' – ' . W::mln($b))) . '</option>';
    }
    $h .= '</select></label><label>' . e(W::t('Xotira', 'Память')) . ' <select id="rom"><option value="">' . e(W::t('Istalgan', 'Любая')) . '</option>';
    foreach ($roms as $r) $h .= '<option value="' . $r . '">' . W::mem((int) $r) . '</option>';
    $h .= '</select></label><label class="cmp"><input type="checkbox" id="avail" checked>' . e(W::t('Faqat sotuvdagilar', 'Только в наличии')) . '</label><label class="cmp"><input type="checkbox" id="month">' . e(W::t('Bo‘lib to‘lash bor', 'Есть рассрочка')) . '</label>'
        . '<label>' . e(W::t('Saralash', 'Сортировка')) . ' <select id="sort"><option value="price">' . e(W::t('Avval arzoni', 'Сначала дешёвые')) . '</option><option value="-price">' . e(W::t('Avval qimmati', 'Сначала дорогие')) . '</option><option value="new">' . e(W::t('Yangi qo‘shilganlar', 'Новые на сайте')) . '</option></select></label></div></section>';
    $h .= '<section class="wrap"><div class="grid" id="list">';
    foreach ($list as $k => $p) $h .= v_card($k, $p, true);
    $h .= '</div><p class="more"><button type="button" class="pill" id="more" hidden>' . e(W::t('Yana ko‘rsatish', 'Показать ещё')) . '</button></p><div class="empty" id="empty" hidden>' . v_mascot(120, 155) . '<p>' . e(W::t('Bunday telefon topilmadi. Filtrlarni o‘zgartirib ko‘ring.', 'Таких телефонов не нашлось. Попробуйте изменить фильтры.')) . '</p></div></section>'
        . '<a class="cmpbar pill pill--blue" id="cmpbar" hidden href="' . W::url('solishtirish/') . '" data-label="' . e(W::t('Solishtirish', 'Сравнить')) . '"></a>';
    return $h;
}

function v_product(string $key): string
{
    $p = W::product($key);
    [$sid, $best] = W::best($p);
    $offers = Catalog::offers($p);
    $sibs = W::siblings($p);
    $h = '<section class="wrap pdp"><div class="gallery">' . W::img($p, 440, 440, 'gallery__img') . '</div><div class="buy">'
        . '<nav class="crumbs"><a href="' . W::url('telefonlar/') . '">' . e(W::t('Telefonlar', 'Телефоны')) . '</a> / <a href="' . W::url('telefonlar/') . '#brand=' . rawurlencode($p['brand']) . '">' . e($p['brand']) . '</a></nav>'
        . '<h1>' . e($p['name']) . ' <span>' . e(W::mem($p['rom'])) . '</span></h1>';
    if (count($sibs) > 1) {
        $h .= '<div class="mems" aria-label="' . e(W::t('Xotira', 'Память')) . '">';
        foreach ($sibs as $k => $q) {
            $h .= $k === $key ? '<span class="mem" aria-current="true">' . e(W::ram($q['ram'], $q['rom'])) . '</span>'
                : '<a class="mem mem--off" href="' . W::url("telefon/$k/") . '">' . e(W::ram($q['ram'], $q['rom'])) . '<small>' . e(W::mln(W::low($q))) . '</small></a>';
        }
        $h .= '</div>';
    } else {
        $h .= '<span class="mem">' . e(W::ram($p['ram'], $p['rom'])) . '</span>';
    }
    $n = count($offers);
    $live = W::live($p);
    $hi = max(array_column($live, 'price'));
    $h .= '<p class="today">' . e(W::t('Bugun, ' . W::day(time()) . ': ', 'Сегодня, ' . W::day(time()) . ': '))
        . ($n > 1 && $hi > $best['price'] ? '<b>' . e(W::t(W::price($best['price']) . 'dan ' . W::price($hi) . 'gacha', 'от ' . W::price($best['price']) . ' до ' . W::price($hi))) . '</b>' : '<b>' . e(W::price($best['price'])) . '</b>')
        . ', ' . e(W::inStores($n)) . '.</p>';
    $h .= '<div class="best' . ($best['avail'] ? '' : ' best--off') . '"><p class="best__t">' . v_mascot(40, 52) . e($n > 1 ? W::t('Arzonbek topdi: eng arzoni', 'Arzonbek нашёл: дешевле всего') : W::t('Arzonbek topgan narx', 'Цена, которую нашёл Arzonbek')) . '</p>'
        . '<p class="best__p">' . W::price($best['price']) . '</p>'
        . '<p class="best__s">' . W::av($sid) . '<b>' . e(W::store($sid)['name']) . '</b><span class="muted">· ' . ($best['avail'] ? e(W::t('sotuvda bor', 'в наличии')) : e(W::t('hozir sotuvda yo‘q', 'сейчас нет в наличии'))) . ' · ' . e(W::t('tekshirildi ', 'проверено ') . W::ago((int) $best['seen'])) . '</span></p>'
        . '<a class="pill pill--blue pill--wide" href="' . W::go($sid, $key) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga o‘tish ↗', 'Перейти в магазин ↗')) . '</a>';
    if ($mo = W::month($p)) $h .= '<p class="best__mo">' . e(W::t('Bo‘lib to‘lash: ', 'Рассрочка: ') . W::perMonth($mo[0]) . ' · ' . W::store($mo[1])['name']) . '</p>';
    if ($n > 1) {
        $save = end($offers)['price'] - $best['price'];
        if ($save > 0) $h .= '<p class="best__save">' . e(W::t('Eng qimmatiga nisbatan ' . W::price($save) . ' tejab qolasiz', 'Экономия ' . W::price($save) . ' против самой высокой цены')) . '</p>';
    } else {
        $h .= '<p class="best__note">' . e(W::t('Hozircha bu modelni faqat bitta do‘kondan topdim. Yangi do‘konlar ulanganda solishtirish shu yerda chiqadi.', 'Пока нашёл эту модель только в одном магазине. Подключим новые — сравнение появится здесь.')) . '</p>';
    }
    $h .= '</div></div></section>';

    $h .= '<section class="wrap reveal" id="narxlar">' . v_two(W::t('Barcha narxlar.', 'Все цены.'), W::t("$n ta do‘kon.", $n . ' ' . W::plural($n, 'магазин', 'магазина', 'магазинов') . '.')) . '<div class="table">';
    $i = 0;
    foreach ($offers as $s => $o) {
        $h .= '<div class="tr' . ($i === 0 && $o['avail'] ? ' is-best' : '') . '"><span class="td-n">' . W::av($s) . '<b>' . e(W::store($s)['name']) . '</b></span><b class="td-p">' . W::price($o['price']) . '</b>'
            . '<span class="td-d">' . ($o['avail'] ? e(W::t('Sotuvda bor', 'В наличии')) : e(W::t('Sotuvda yo‘q', 'Нет в наличии'))) . ((int) ($o['colors'] ?? 1) > 1 ? ' · ' . e(W::t($o['colors'] . ' xil rang', $o['colors'] . ' ' . W::plural((int) $o['colors'], 'цвет', 'цвета', 'цветов'))) : '') . (!empty($o['month']) ? ' · ' . e(W::perMonth((int) $o['month'])) : '') . '</span>'
            . '<span class="td-t muted">' . e(W::ago((int) $o['seen'])) . '</span>'
            . '<a class="pill pill--sm' . ($i === 0 ? ' pill--blue' : '') . '" href="' . W::go($s, $key) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga o‘tish ↗', 'В магазин ↗')) . '</a></div>';
        $i++;
    }
    $h .= '</div><p class="muted note">' . e(W::t('Narx va mavjudlik do‘kon saytida tekshirilgan vaqtdagi holatda. Bo‘lib to‘lash muddati va shartlari do‘konga bog‘liq. Xariddan oldin do‘kon saytida tekshiring.', 'Цена и наличие указаны на момент проверки. Срок и условия рассрочки зависят от магазина. Перед покупкой уточните на сайте магазина.')) . '</p>'
        . v_report($key, array_keys($offers)) . '</section>';

    $chart = v_chart($key);
    $hh = W::$hist[$key] ?? [];
    $h .= '<section class="wrap">' . v_two(W::t('Narx tarixi.', 'История цены.'), W::t('Eng arzon narx kunlar bo‘yicha.', 'Минимальная цена по дням.')) . '<div class="histbox">';
    if ($chart) {
        $vals = array_values($hh);
        $h .= '<div class="stats stats--3"><div><small>' . e(W::t('Eng past', 'Минимум')) . '</small><b>' . W::price(min($vals)) . '</b></div><div><small>' . e(W::t('Eng yuqori', 'Максимум')) . '</small><b>' . W::price(max($vals)) . '</b></div><div><small>' . e(W::t('Kuzatilmoqda', 'Отслеживаем')) . '</small><b>' . e(W::t(count($vals) . ' kun', count($vals) . ' ' . W::plural(count($vals), 'день', 'дня', 'дней'))) . '</b></div></div>' . $chart;
    } else {
        if (count(W::live($p)) > 1) $h .= '<h3 class="panel__h">' . e(W::t('Bugun do‘konlar bo‘yicha', 'Сегодня по магазинам')) . '</h3>' . v_bars($p, $key);
        $h .= '<div class="histempty">' . v_mascot(90, 116) . '<p>' . e(W::t('Narx tarixini ' . W::day(strtotime(array_key_first($hh) ?? W::$today)) . 'dan beri yig‘yapman. Bir necha kundan keyin bu yerda grafik paydo bo‘ladi.', 'Собираю историю цены с ' . W::day(strtotime(array_key_first($hh) ?? W::$today)) . '. Через несколько дней здесь появится график.')) . '</p></div>';
    }
    $h .= '</div></section>';

    $ser = W::seriesModels($p);
    if (count($ser) >= 2) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Shu seriyadan.', 'Из той же серии.'), trim((string) preg_replace('~\s*\d.*$~u', '', $p['name']))) . '<div class="series">';
        foreach (array_slice($ser, 0, 10, true) as $q) {
            $sk = $q['key'];
            $h .= '<a class="series__i" href="' . W::url("telefon/$sk/") . '"><b>' . e($q['name']) . '</b><span>' . e(W::from(W::low($q))) . '</span><small class="muted">' . e(W::inStores(count($q['offers']))) . '</small></a>';
        }
        $h .= '</div></section>';
    }
    $faq = v_product_faq($key);
    $h .= '<section class="wrap reveal faq">' . v_two(W::t('Savollar.', 'Вопросы.'), $p['name'] . ' ' . W::mem($p['rom']));
    foreach ($faq as [$q, $a]) $h .= '<details><summary>' . e($q) . '</summary><p>' . e($a) . '</p></details>';
    $h .= '</section>';

    // Similar: same price band ±30%, other models first.
    $lo = W::low($p);
    $sim = W::sorted(fn($q) => $q['model'] !== $p['model'] && abs(W::low($q) - $lo) <= $lo * 0.3 && W::best($q)[1]['avail']);
    uasort($sim, fn($a, $b) => abs(W::low($a) - $lo) <=> abs(W::low($b) - $lo));
    if ($sim) {
        $h .= '<section class="wrap reveal">' . v_two(W::t('Yana qarang.', 'Ещё варианты.'), W::t('Shu narxdagi telefonlar.', 'Телефоны в той же цене.')) . '<div class="grid">';
        foreach (array_slice($sim, 0, 4, true) as $k => $q) $h .= v_card($k, $q);
        $h .= '</div></section>';
    }
    $h .= '<div class="sticky"><span><b>' . W::price($best['price']) . '</b><small>' . e(W::store($sid)['name']) . ' · ' . e(W::ago((int) $best['seen'])) . '</small></span><a class="pill pill--blue" href="' . W::go($sid, $key) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga o‘tish ↗', 'В магазин ↗')) . '</a></div>';
    return $h;
}

function v_compare(array $keys): string
{
    $ps = [];
    foreach ($keys as $k) if ($p = W::product($k)) $ps[$k] = $p;
    $h = '<section class="wrap cmphead"><h1 class="two">' . e(W::t('Solishtirish.', 'Сравнение.')) . ' <span>' . e(W::t('Farqi bir qarashda.', 'Разница с одного взгляда.')) . '</span></h1>'
        . (count($ps) >= 2 ? '<label class="cmp"><input type="checkbox" id="diff">' . e(W::t('Faqat farqlar', 'Только различия')) . '</label>' : '') . '</section>';
    if (count($ps) < 2) {
        return $h . '<section class="wrap"><div class="empty">' . v_mascot(120, 155) . '<p>' . e(W::t('Ro‘yxatdan 2 yoki 3 ta telefonni belgilang, men ularni yonma-yon qo‘yib beraman.', 'Отметьте в каталоге 2 или 3 телефона, и я поставлю их рядом.')) . '</p><a class="pill pill--blue" href="' . W::url('telefonlar/') . '">' . e(W::t('Telefonlarga o‘tish', 'К телефонам')) . '</a></div></section>';
    }
    $min = min(array_map(fn($p) => W::low($p), $ps));
    $h .= '<section class="wrap compare" style="--n:' . count($ps) . '"><div class="compare__row compare__row--head">';
    foreach ($ps as $k => $p) {
        [$sid, $o] = W::best($p);
        $h .= '<div>' . W::img($p, 220, 220) . '<a class="compare__n" href="' . W::url("telefon/$k/") . '">' . e($p['name']) . '</a><b class="compare__p' . (W::low($p) === $min ? ' is-best' : '') . '">' . W::price($o['price']) . '</b><small class="muted">' . e(W::store($sid)['name']) . ' · ' . e(W::ago((int) $o['seen'])) . '</small>'
            . '<a class="pill pill--blue" href="' . W::go($sid, $k) . '" rel="nofollow noopener" target="_blank">' . e(W::t('Do‘konga ↗', 'В магазин ↗')) . '</a></div>';
    }
    $h .= '</div>';
    $rows = [
        [W::t('Brend', 'Бренд'), fn($p) => $p['brand']],
        [W::t('Xotira', 'Память'), fn($p) => W::mem($p['rom'])],
        ['RAM', fn($p) => $p['ram'] ? $p['ram'] . ' GB' : '—'],
        [W::t('Eng arzon narx', 'Самая низкая цена'), fn($p) => W::price(W::low($p))],
        [W::t('Do‘konlar soni', 'Магазинов'), fn($p) => (string) count($p['offers'])],
        [W::t('Sotuvda', 'В наличии'), fn($p) => W::best($p)[1]['avail'] ? W::t('Bor', 'Есть') : W::t('Yo‘q', 'Нет')],
    ];
    foreach ($rows as [$label, $fn]) {
        $vals = array_map($fn, $ps);
        $h .= '<div class="compare__line' . (count(array_unique($vals)) === 1 ? ' is-same' : '') . '"><span>' . e($label) . '</span><div class="compare__row">';
        foreach ($vals as $v) $h .= '<b>' . e($v) . '</b>';
        $h .= '</div></div>';
    }
    return $h . '</section>';
}

function v_stores(): string
{
    $h = '<section class="wrap info"><h1 class="two">' . e(W::t('Do‘konlar.', 'Магазины.')) . ' <span>' . e(W::t('Narxlar qayerdan olinadi.', 'Откуда берутся цены.')) . '</span></h1><div class="table">';
    foreach (W::$config['stores'] as $id => $s) {
        $st = W::$status[$id] ?? [];
        $n = count(array_filter(W::$cat['products'], fn($p) => isset($p['offers'][$id])));
        $h .= '<div class="tr tr--store"><span class="td-n">' . W::av($id) . '<b>' . e($s['name']) . '</b></span><span>' . e(W::t("$n ta model", "$n " . W::plural($n, 'модель', 'модели', 'моделей'))) . '</span>'
            . '<span class="muted">' . e(!empty($st['ok']) ? W::t('Yangilandi: ', 'Обновлено: ') . W::ago((int) $st['ok']) : W::t('Hali yangilanmagan', 'Ещё не обновлялся')) . '</span>'
            . '<a class="pill pill--sm" href="' . e($s['site']) . '" rel="nofollow noopener" target="_blank">' . e(parse_url($s['site'], PHP_URL_HOST)) . ' ↗</a></div>';
    }
    $h .= '</div><div class="prose">'
        . '<h2>' . e(W::t('Qanday ishlaymiz', 'Как мы работаем')) . '</h2>'
        . '<p>' . e(W::t('Arzonbek do‘konlarning hamma uchun ochiq sahifalarini o‘qiydi: do‘konning robots.txt qoidalariga amal qiladi, o‘zini «Arzonbek» deb tanishtiradi va so‘rovlar orasida pauza qiladi. Narxlar har 3 soatda yangilanadi.', 'Arzonbek читает открытые для всех страницы магазинов: соблюдает правила robots.txt магазина, представляется как «Arzonbek» и делает паузы между запросами. Цены обновляются каждые 3 часа.')) . '</p>'
        . '<p>' . e(W::t('Bir xil telefonni turli do‘konlarda model, xotira va RAM bo‘yicha birlashtiramiz. Rangi farq qilsa, eng arzon rangining narxini ko‘rsatamiz.', 'Один и тот же телефон в разных магазинах объединяем по модели, памяти и RAM. Если цвета отличаются по цене, показываем самый дешёвый цвет.')) . '</p>'
        . '<p>' . e(W::t('Do‘konmisiz va ro‘yxatga qo‘shilmoqchimisiz yoki narxlar feedini bermoqchimisiz? So‘rov qoldiring: ', 'Вы магазин и хотите в список или готовы дать фид цен? Оставьте заявку: ')) . '<a href="' . W::url('dokonlarga/') . '">' . e(W::t('Do‘konlarga sahifasi', 'страница «Магазинам»')) . '</a></p></div></section>';
    return $h;
}

function v_info(string $page): string
{
    if ($page === 'about') {
        return '<section class="wrap info prose"><h1 class="two">' . e(W::t('Arzonbek haqida.', 'Об Arzonbek.')) . '</h1>'
            . '<div class="about">' . v_mascot(180, 233) . '<div><p>' . e(W::t('Arzonbek — do‘ppi kiygan sun’iy intellektli yordamchi. U O‘zbekistondagi internet-do‘konlarda telefon narxlarini solishtiradi va eng arzonini ko‘rsatadi.', 'Arzonbek — ИИ-помощник в тюбетейке. Он сравнивает цены на телефоны в интернет-магазинах Узбекистана и показывает самую низкую.')) . '</p>'
            . '<p>' . e(W::t('Saytda hech narsa sotilmaydi: biz faqat narxni ko‘rsatamiz va do‘kon sahifasiga havola beramiz. Do‘konlar bizga pul to‘lamaydi va tartibga ta’sir qilmaydi: ro‘yxat faqat narx bo‘yicha.', 'На сайте ничего не продаётся: мы показываем цену и даём ссылку на страницу магазина. Магазины нам не платят и не влияют на порядок: список только по цене.')) . '</p>'
            . '<p>' . e(W::t('Hozir faqat telefonlar. Keyin noutbuklar, televizorlar va maishiy texnika qo‘shiladi.', 'Сейчас только телефоны. Дальше добавим ноутбуки, телевизоры и бытовую технику.')) . '</p></div></div></section>' . v_faq();
    }
    return '<section class="wrap info prose"><h1 class="two">' . e(W::t('Maxfiylik.', 'Конфиденциальность.')) . '</h1>'
        . '<p>' . e(W::t('Arzonbek ro‘yxatdan o‘tishni so‘ramaydi va cookie ishlatmaydi. Biz o‘zimiz ism, telefon raqami yoki to‘lov ma’lumotlarini yig‘maymiz.', 'Arzonbek не просит регистрации и не использует cookie. Сами мы не собираем имя, номер телефона или платёжные данные.')) . '</p>'
        . '<p>' . e(W::t('Agar siz o‘zingiz forma yuborsangiz («Do‘konlarga» so‘rovi yoki narx xatosi haqida xabar), biz faqat yozganingizni saqlaymiz va undan faqat javob berish yoki narxni tuzatish uchun foydalanamiz. Kunlik cheklov uchun IP-manzilning bir tomonlama xeshi bir kun saqlanadi.', 'Если вы сами отправляете форму (заявка «Магазинам» или сообщение об ошибке в цене), мы храним только то, что вы написали, и используем это только для ответа или исправления цены. Для дневного лимита сутки хранится односторонний хеш IP-адреса.')) . '</p>'
        . '<p>' . e(W::t('Server odatdagidek texnik loglarni (IP-manzil, sahifa, vaqt) xavfsizlik uchun qisqa muddat saqlaydi.', 'Сервер, как обычно, недолго хранит технические логи (IP-адрес, страница, время) для безопасности.')) . '</p>'
        . '<p>' . e(W::t('«Do‘konga o‘tish» tugmasini bossangiz, do‘kon saytiga o‘tasiz: u yerda do‘konning o‘z maxfiylik qoidalari amal qiladi.', 'Нажав «В магазин», вы переходите на сайт магазина: там действуют его правила конфиденциальности.')) . '</p></section>';
}

/** FAQ of a model page, written from today's data. Also used for its FAQPage JSON-LD. */
function v_product_faq(string $key): array
{
    $p = W::product($key);
    [$sid, $best] = W::best($p);
    $name = $p['name'] . ' ' . W::mem($p['rom']);
    $n = count($p['offers']);
    $day = W::day(time());
    $out = [];
    $out[] = [W::t("$name narxi qancha?", "Сколько стоит $name?"),
        W::t("Bugun ($day) $name " . W::price($best['price']) . "dan, " . W::inStores($n) . '.', "Сегодня ($day) $name стоит от " . W::price($best['price']) . ', ' . W::inStores($n) . '.')];
    $out[] = [W::t("$name qayerda arzon?", "Где купить $name дешевле?"),
        W::t('Hozir eng arzoni ' . W::store($sid)['name'] . 'da: ' . W::price($best['price']) . '. Barcha do‘konlar narxi yuqorida, har 3 soatda yangilanadi.', 'Сейчас дешевле всего в ' . W::store($sid)['name'] . ': ' . W::price($best['price']) . '. Цены всех магазинов выше, обновляются каждые 3 часа.')];
    if ($mo = W::month($p)) {
        $out[] = [W::t("$name ni bo‘lib to‘lashga olsa bo‘ladimi?", "Можно ли купить $name в рассрочку?"),
            W::t('Ha. ' . W::store($mo[1])['name'] . 'da ' . W::perMonth($mo[0]) . '. Muddat va shartlar do‘konga bog‘liq.', 'Да. В ' . W::store($mo[1])['name'] . ' ' . W::perMonth($mo[0]) . '. Срок и условия зависят от магазина.')];
    }
    if ($prev = W::previous($p)) {
        $pn = $prev['name'] . ' ' . W::mem($prev['rom']);
        $a = W::low($p); $b = W::low($prev);
        $out[] = [W::t("$name yoki $pn: qaysi biri arzon?", "$name или $pn: что дешевле?"),
            W::t("Bugun $name " . W::price($a) . "dan, $pn " . W::price($b) . 'dan. ' . ($a === $b ? 'Narxi bir xil.' : ($a < $b ? $name : $pn) . ' ' . W::price(abs($a - $b)) . ' arzonroq.'),
                "Сегодня $name от " . W::price($a) . ", $pn от " . W::price($b) . '. ' . ($a === $b ? 'Цена одинаковая.' : ($a < $b ? $name : $pn) . ' дешевле на ' . W::price(abs($a - $b)) . '.'))];
    }
    $sibs = W::siblings($p);
    if (count($sibs) > 1) {
        $list = implode(', ', array_map(fn($q) => W::ram($q['ram'], $q['rom']) . ' — ' . W::from(W::low($q)), $sibs));
        $out[] = [W::t($p['name'] . ' qaysi xotira bilan bor?', 'Какая память есть у ' . $p['name'] . '?'), W::t("Do‘konlarda: $list.", "В магазинах: $list.")];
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
    $models = count(W::$cat['products']);
    $stores = W::storeCount();
    $h = '<section class="wrap info partners"><h1 class="two">' . e(W::t('Do‘konlarga.', 'Магазинам.')) . ' <span>' . e(W::t('Narxlaringizni Arzonbekda ko‘rsating.', 'Покажите свои цены на Arzonbek.')) . '</span></h1>'
        . '<div class="partners__grid"><div class="prose">'
        . '<p>' . e(W::t("Arzonbek $stores ta do‘kondagi $models ta telefon modelining narxini solishtiradi va xaridorni to‘g‘ridan-to‘g‘ri do‘kon sahifasiga yuboradi. Saytda savatcha yo‘q: xarid sizning saytingizda bo‘ladi.", "Arzonbek сравнивает цены на $models моделей телефонов в $stores магазинах и отправляет покупателя прямо на страницу магазина. Корзины у нас нет: покупка происходит на вашем сайте.")) . '</p>'
        . '<h2>' . e(W::t('Nima olasiz', 'Что вы получаете')) . '</h2><ul>'
        . '<li>' . e(W::t('Bepul joylashuv: do‘konlar tartibga pul to‘lamaydi, ro‘yxat faqat narx bo‘yicha.', 'Бесплатное размещение: за место в списке не платят, порядок только по цене.')) . '</li>'
        . '<li>' . e(W::t('Xaridor tayyor bo‘lib keladi: u narxlarni solishtirgan va aynan sizning taklifingizni tanlagan.', 'Покупатель приходит готовым: он уже сравнил цены и выбрал именно ваше предложение.')) . '</li>'
        . '<li>' . e(W::t('Narx va mavjudlik har 3 soatda yangilanadi, bo‘lib to‘lash narxi ham ko‘rsatiladi.', 'Цена и наличие обновляются каждые 3 часа, показываем и цену в рассрочку.')) . '</li>'
        . '<li>' . e(W::t('Saytingizdan qancha o‘tishlar bo‘lganini aytib beramiz.', 'Расскажем, сколько переходов было на ваш сайт.')) . '</li></ul>'
        . '<h2>' . e(W::t('Qanday ulanadi', 'Как подключиться')) . '</h2><ol>'
        . '<li>' . e(W::t('Tovarlar fidi (YML, XML, CSV yoki JSON) yoki API havolasini bering: nom, narx, mavjudlik, havola, rasm.', 'Дайте ссылку на фид товаров (YML, XML, CSV или JSON) или API: название, цена, наличие, ссылка, фото.')) . '</li>'
        . '<li>' . e(W::t('Yoki saytingizda Arzonbek botiga ruxsat bering (User-Agent: Arzonbek/1.0). Biz robots.txt qoidalariga amal qilamiz va sekin o‘qiymiz.', 'Или разрешите на сайте нашего бота (User-Agent: Arzonbek/1.0). Мы соблюдаем robots.txt и читаем медленно.')) . '</li>'
        . '<li>' . e(W::t('Bir-ikki kunda narxlaringiz saytda chiqadi.', 'Через день-два ваши цены появятся на сайте.')) . '</li></ol></div>';
    $h .= '<div class="partners__box">';
    if ($state === 'ok') {
        $h .= v_mascot(110, 142) . '<h2>' . e(W::t('Rahmat, so‘rov qabul qilindi!', 'Спасибо, заявка принята!')) . '</h2><p>' . e(W::t('Tez orada siz bilan bog‘lanamiz.', 'Скоро свяжемся с вами.')) . '</p>';
    } else {
        $err = ['bad' => W::t('Do‘kon nomi va telefon yoki Telegramni yozing.', 'Укажите название магазина и телефон или Telegram.'), 'limit' => W::t('Bugun juda ko‘p so‘rov yuborildi. Ertaga urinib ko‘ring.', 'Сегодня отправлено слишком много заявок. Попробуйте завтра.')][$state ?? ''] ?? null;
        $v = fn($k) => e((string) ($old[$k] ?? ''));
        $h .= '<h2>' . e(W::t('Ulanish uchun so‘rov', 'Заявка на подключение')) . '</h2>' . ($err ? '<p class="report__err">' . e($err) . '</p>' : '')
            . '<form method="post" action="' . W::url('dokonlarga/') . '" class="lead">'
            . '<label>' . e(W::t('Do‘kon nomi', 'Название магазина')) . ' *<input name="shop" maxlength="100" required value="' . $v('shop') . '"></label>'
            . '<label>' . e(W::t('Sayt', 'Сайт')) . '<input name="site" maxlength="200" placeholder="https://" value="' . $v('site') . '"></label>'
            . '<label>' . e(W::t('Telefon yoki Telegram', 'Телефон или Telegram')) . ' *<input name="contact" maxlength="100" required value="' . $v('contact') . '"></label>'
            . '<label>' . e(W::t('Ismingiz', 'Ваше имя')) . '<input name="name" maxlength="100" value="' . $v('name') . '"></label>'
            . '<label>' . e(W::t('Izoh: fid havolasi yoki savol', 'Комментарий: ссылка на фид или вопрос')) . '<textarea name="text" maxlength="1000" rows="3">' . $v('text') . '</textarea></label>'
            . '<input class="hp" name="website" tabindex="-1" autocomplete="off" aria-hidden="true">'
            . '<button class="pill pill--blue pill--wide">' . e(W::t('So‘rov yuborish', 'Отправить заявку')) . '</button>'
            . '<p class="muted">' . e(W::t('Ma’lumotlar faqat siz bilan bog‘lanish uchun saqlanadi.', 'Данные храним только чтобы связаться с вами.')) . '</p></form>';
    }
    return $h . '</div></div></section>';
}
