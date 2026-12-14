<?php
/** Site settings. */
declare(strict_types=1);

return [
    'site_url' => 'https://arzonbek.uz',
    'name'     => 'Arzonbek',
    'storage'  => __DIR__ . '/../storage',
    // Demo for the placeholder: conditional prices, no real store names (shown with a "sample" note).
    'demo' => [
        ['iPhone 16 128 GB', [12890000, 12450000, 13190000, 11990000, 12690000]],
        ['Samsung Galaxy S25 256 GB', [11290000, 10790000, 11590000, 10990000, 11890000]],
        ['Xiaomi Redmi Note 14 8/256 GB', [3190000, 2890000, 2990000, 3290000, 2790000]],
    ],
];
