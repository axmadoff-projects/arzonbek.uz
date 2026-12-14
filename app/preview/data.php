<?php
/** Preview build: DEMO data only. Store names are deliberately fictitious letters, prices are made up. */
declare(strict_types=1);

// letter, avatar colour, delivery uz, delivery ru, minutes since check, difference to the cheapest (for 11 990 000), warranty months
$stores = [
    ['A', '#b45309', 'Ertaga · bepul', 'Завтра · бесплатно', 5, 0],
    ['B', '#4d7c0f', '2–3 kun · bepul', '2–3 дня · бесплатно', 9, 100000],
    ['C', '#6d28d9', 'Ertaga · bepul', 'Завтра · бесплатно', 3, 200000],
    ['D', '#be123c', '1–2 kun · 30 000', '1–2 дня · 30 000', 12, 360000],
    ['E', '#0f766e', '2 kun · bepul', '2 дня · бесплатно', 7, 500000],
    ['F', '#1d4ed8', 'Faqat olib ketish', 'Только самовывоз', 15, 600000],
    ['G', '#9a3412', '3–5 kun · 40 000', '3–5 дней · 40 000', 21, 800000],
    ['H', '#475569', '1–3 kun · bepul', '1–3 дня · бесплатно', 11, 960000],
    ['I', '#334155', 'Bugun · bepul', 'Сегодня · бесплатно', 8, 1200000],
];
// slug => name, short, brand, lowest price, stores, weekly drop %, screen, memory, ram, camera, battery mAh, weight g
$p = fn(string $name, string $short, string $brand, int $lo, int $n, int $drop, string $scr, string $mem, string $ram, string $cam, int $bat, int $w)
    => compact('name', 'short', 'brand', 'lo', 'n', 'drop', 'scr', 'mem', 'ram', 'cam', 'bat', 'w');

return [
    'stores' => $stores,
    'products' => [
        'iphone-16'         => $p('Apple iPhone 16 128 GB', 'iPhone 16', 'Apple', 11990000, 9, 3, '6,1″', '128 GB', '8 GB', '48 MP', 3561, 170),
        'galaxy-s25'        => $p('Samsung Galaxy S25 12/256 GB', 'Galaxy S25', 'Samsung', 9850000, 9, 8, '6,2″', '256 GB', '12 GB', '50 MP', 4000, 162),
        'redmi-note-14-pro' => $p('Redmi Note 14 Pro 8/256 GB', 'Redmi Note 14 Pro', 'Redmi', 3190000, 9, 12, '6,67″', '256 GB', '8 GB', '200 MP', 5110, 180),
        'honor-x9c'         => $p('Honor X9c 12/256 GB', 'Honor X9c', 'Honor', 3690000, 8, 5, '6,78″', '256 GB', '12 GB', '108 MP', 6600, 189),
        'galaxy-a56'        => $p('Samsung Galaxy A56 8/256 GB', 'Galaxy A56', 'Samsung', 4290000, 9, 10, '6,7″', '256 GB', '8 GB', '50 MP', 5000, 198),
        'tecno-camon-40'    => $p('Tecno Camon 40 8/256 GB', 'Camon 40', 'Tecno', 2790000, 7, 4, '6,78″', '256 GB', '8 GB', '50 MP', 5200, 180),
        'xiaomi-15'         => $p('Xiaomi 15 12/256 GB', 'Xiaomi 15', 'Xiaomi', 8490000, 8, 6, '6,36″', '256 GB', '12 GB', '50 MP', 5240, 191),
        'infinix-note-50'   => $p('Infinix Note 50 8/256 GB', 'Note 50', 'Infinix', 2650000, 7, 7, '6,78″', '256 GB', '8 GB', '50 MP', 5200, 209),
    ],
    'top' => ['iphone-16', 'galaxy-s25', 'redmi-note-14-pro', 'honor-x9c', 'galaxy-a56'],
    // 90 days, shape of the lowest and average price for 11 990 000
    'hist_min' => [12890, 12890, 12750, 12690, 12690, 12590, 12390, 12390, 12450, 12250, 12190, 12090, 11990],
    'hist_avg' => [13320, 13290, 13240, 13180, 13140, 13090, 12950, 12880, 12860, 12740, 12660, 12580, 12515],
];
