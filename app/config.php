<?php
/** Site settings. */
declare(strict_types=1);

return [
    'site_url' => 'https://arzonbek.uz',
    'name'     => 'Arzonbek',
    'storage'  => __DIR__ . '/../storage',
    'user_agent' => 'Arzonbek/1.0 (+https://arzonbek.uz)',
    'http_timeout' => 30,
    // Search engine verification codes (Sherzod gives them): meta name => content.
    'verify' => ['google-site-verification' => '', 'yandex-verification' => '', 'msvalidate.01' => ''],
    // Stores we read. Only public pages allowed by the store's robots.txt, plain User-Agent, a pause between requests.
    'stores' => [
        'texnomart' => [
            'name' => 'Texnomart',
            'site' => 'https://texnomart.uz',
            'color' => '#e8740c',
            // Category pages (first page only: robots.txt disallows "page" parameters) carry a schema.org ItemList.
            'sitemap' => 'https://texnomart.uz/sitemap-ru-categories.xml',
            'cat_match' => '~^https://texnomart\.uz/ru/katalog/[^/]*(smartf|iphone|galaxy-(?!buds|watch|tab))~i',
            'cat_skip' => '~aksessuar|chehl|naushnik|zaryad|derzhatel|knopoch|radiotel|rassrochku~i',
            // Items whose category is clearly not a phone are skipped (Shop::phoneKey also drops accessories by name).
            'item_skip' => '~чехл|аксессуар|наушник|кнопоч|стекл|заряд|держател|планшет|часы|кабел|колонк~iu',
            'max_pages' => 150,
            'pause_ms' => 1500,
        ],
        'alifshop' => [
            'name' => 'Alif Shop',
            'site' => 'https://alifshop.uz',
            'color' => '#00a35c',
            // Listing pages ?page=N of the phones category (robots.txt allows them); product cards in the HTML.
            'list' => 'https://alifshop.uz/ru/categories/smartfoni-i-telefoni',
            // Only real smartphones; used, refurbished and replica listings are skipped.
            'name_match' => '~^смартфон\s~iu',
            'name_skip' => '~б/у|восстановл|реплик|копия|refurb|demo|демо~iu',
            'max_pages' => 140,
            'pause_ms' => 1500,
        ],
    ],
];
