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
            'page' => '?page=%d',
            'parser' => 'parseCards',
            // Only real smartphones; used, refurbished and replica listings are skipped.
            'name_match' => '~^смартфон\s~iu',
            'name_skip' => '~б/у|восстановл|реплик|копия|refurb|demo|демо~iu',
            'max_pages' => 140,
            'pause_ms' => 1500,
        ],
        'idea' => [
            'name' => 'Idea',
            'site' => 'https://idea.uz',
            'color' => '#e30613',
            // Smartphones category; pages are paths (/page_2), robots.txt only closes "?" URLs and search.
            'list' => 'https://idea.uz/category/55-mobil-nye-telefony',
            'page' => '/page_%d',
            'parser' => 'parseIdea',
            'name_match' => '~^смартфон~iu',
            'name_skip' => '~б/у|восстановл|реплик|копия|refurb~iu',
            'max_pages' => 30,
            'pause_ms' => 2000,
        ],
    ],
    // Stores whose prices are entered by hand in /admin/ (their sites block robots). host: links must point there.
    'manual' => [
        'mediapark' => ['name' => 'Mediapark', 'site' => 'https://mediapark.uz', 'host' => 'mediapark.uz', 'color' => '#7b2cbf'],
        'asaxiy' => ['name' => 'Asaxiy', 'site' => 'https://asaxiy.uz', 'host' => 'asaxiy.uz', 'color' => '#0a6cff'],
        'olcha' => ['name' => 'Olcha', 'site' => 'https://olcha.uz', 'host' => 'olcha.uz', 'color' => '#f05a22'],
        'uzum' => ['name' => 'Uzum Market', 'site' => 'https://uzum.uz', 'host' => 'uzum.uz', 'color' => '#7000ff'],
        'elmakon' => ['name' => 'Elmakon', 'site' => 'https://elmakon.uz', 'host' => 'elmakon.uz', 'color' => '#d9232d'],
        'goodzone' => ['name' => 'Goodzone', 'site' => 'https://goodzone.uz', 'host' => 'goodzone.uz', 'color' => '#00a651'],
    ],
];
