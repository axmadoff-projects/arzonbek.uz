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
    // Catalog kinds: storage files and URL paths. Phones read the store's own fields below, TVs its 'tv' sub-array.
    // Catalog groups (menu "Katalog", home, footer). A group shows only when one of its sections has products.
    'groups' => [
        'gadjetlar' => ['uz' => 'Smartfon va gadjetlar', 'ru' => 'Смартфоны и гаджеты'],
        'tv-audio' => ['uz' => 'TV va audio', 'ru' => 'ТВ и аудио'],
        'kompyuter' => ['uz' => 'Kompyuterlar', 'ru' => 'Компьютеры'],
        'maishiy' => ['uz' => 'Maishiy texnika', 'ru' => 'Бытовая техника'],
        'iqlim' => ['uz' => 'Iqlim texnikasi', 'ru' => 'Климатическая техника'],
        'kichik' => ['uz' => 'Kichik texnika', 'ru' => 'Мелкая техника'],
    ],
    'kinds' => [
        'phones' => ['file' => 'phones', 'hist' => 'history', 'status' => 'status', 'list' => 'telefonlar/', 'item' => 'telefon/', 'ph' => 'img/phone.svg', 'group' => 'gadjetlar', 'uz' => 'Telefonlar', 'ru' => 'Телефоны', 'uz_of' => 'telefonlari'],
        'tv' => ['file' => 'tv', 'hist' => 'tv_history', 'status' => 'status_tv', 'list' => 'televizorlar/', 'item' => 'televizor/', 'ph' => 'img/tv.svg', 'group' => 'tv-audio', 'uz' => 'Televizorlar', 'ru' => 'Телевизоры', 'uz_of' => 'televizorlari'],
    ],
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
            'tv' => [
                'sitemap' => 'https://texnomart.uz/sitemap-ru-categories.xml',
                'cat_match' => '~^https://texnomart\.uz/ru/katalog/[^/]*televiz~i',
                'cat_skip' => '~aksessuar|tyuner|telekart|kronsht|pult|pristavk~i',
                'item_skip' => '~кронштейн|пульт|приставк|антенн|тюнер|аксессуар~iu',
                'max_pages' => 40,
            ],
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
            'tv' => ['list' => 'https://alifshop.uz/ru/categories/televizori', 'page' => '?page=%d', 'parser' => 'parseCards',
                'name_match' => '~^телевизор~iu', 'name_skip' => '~б/у|восстановл|уценк~iu', 'max_pages' => 40],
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
            'tv' => ['list' => 'https://idea.uz/category/9-televizor', 'page' => '/page_%d', 'parser' => 'parseIdea',
                'name_match' => '~^телевизор~iu', 'name_skip' => '~б/у|восстановл|уценк~iu', 'max_pages' => 15],
        ],
        'radius' => [
            'name' => 'Radius',
            'site' => 'https://radius.uz',
            'color' => '#ff6b00',
            // Smartphones plus the iPhone categories (iPhones are not in the main one); ?page=N is allowed by robots.txt.
            'list' => ['https://radius.uz/ru/category/2314-smartfony', 'https://radius.uz/ru/category/2334-iphone-17-17-pro-17-pro-max-air', 'https://radius.uz/ru/category/2478-iphone-18-18-pro-18-pro-max'],
            'page' => '?page=%d',
            'parser' => 'parseRadius',
            'name_match' => '~смартфон|iphone|zte|honor|samsung|xiaomi|redmi|poco|tecno|vivo|realme|huawei~iu',
            'name_skip' => '~б/у|восстановл|реплик|копия|refurb|чехол|стекло|часы|наушник|планшет~iu',
            'max_pages' => 20,
            'pause_ms' => 2000,
            'tv' => ['list' => ['https://radius.uz/ru/category/1862-televizory', 'https://radius.uz/ru/category/1861-televizory-samsung', 'https://radius.uz/ru/category/1860-televizory-lg', 'https://radius.uz/ru/category/1863-televizory-premier', 'https://radius.uz/ru/category/2004-televizory-artel'],
                'page' => '?page=%d', 'parser' => 'parseRadius', 'name_match' => '~телевизор~iu', 'name_skip' => '~б/у|восстановл|кронштейн|пульт~iu', 'max_pages' => 10],
        ],
        'beemarket' => [
            'name' => 'Beeline Market',
            'site' => 'https://market.beeline.uz',
            'color' => '#f2c200',
            // schema.org ItemList with prices on every listing page; robots.txt asks for 10 s between requests.
            'list' => 'https://market.beeline.uz/smartfony',
            'page' => '?page=%d',
            'parser' => 'parseLd',
            'name_match' => '~\d~u',
            'name_skip' => '~б/у|восстановл|refurb|чехол|стекло|часы|наушник|планшет|watch|buds|pad~iu',
            'max_pages' => 30,
            'pause_ms' => 10000,
        ],
        'ispace' => [
            'name' => 'iSpace',
            'site' => 'https://ispace.uz',
            'color' => '#1d1d1f',
            // Apple partner. robots.txt closes URLs with "?", so only the first page of each iPhone category.
            'list' => ['https://ispace.uz/category/iphone', 'https://ispace.uz/category/iphone-17', 'https://ispace.uz/category/iphone-17-air', 'https://ispace.uz/category/iphone-17e', 'https://ispace.uz/category/iphone-18-pro', 'https://ispace.uz/category/iphone-series-16', 'https://ispace.uz/category/iphone-series-17-pro', 'https://ispace.uz/category/iphone-series-18-pro', 'https://ispace.uz/category/iphone-duo'],
            'page' => '',
            'parser' => 'parseLd',
            'name_match' => '~iphone~iu',
            'name_skip' => '~чехол|case|стекло~iu',
            'max_pages' => 1,
            'pause_ms' => 2000,
        ],
        'kattachegirma' => [
            'name' => 'Katta Chegirma',
            'site' => 'https://kattachegirma.uz',
            'color' => '#e4002b',
            'list' => 'https://kattachegirma.uz/category/smartfony',
            'page' => '?page=%d',
            'parser' => 'parseIdea',
            'name_match' => '~смартфон|smartfon~iu',
            'name_skip' => '~б/у|восстановл|refurb|чехол|стекло~iu',
            'max_pages' => 20,
            'pause_ms' => 2000,
            'tv' => ['list' => 'https://kattachegirma.uz/category/televizor', 'page' => '?page=%d', 'parser' => 'parseIdea',
                'name_match' => '~телевизор|televizor~iu', 'name_skip' => '~б/у|восстановл|кронштейн|пульт~iu', 'max_pages' => 10],
        ],
        'diskont' => [
            'name' => 'Diskont',
            'site' => 'https://diskont.uz',
            'color' => '#ffcc00',
            // robots.txt closes URLs with "?": first page of the smartphones category only.
            'list' => 'https://diskont.uz/categories/92-smartfony/',
            'page' => '',
            'parser' => 'parseIdea',
            'name_match' => '~[сc]мартфон|iphone|samsung|xiaomi|redmi|honor~iu',
            'name_skip' => '~б/у|восстановл|refurb|чехол|стекло~iu',
            'max_pages' => 1,
            'pause_ms' => 2000,
            'tv' => ['list' => 'https://diskont.uz/categories/94-televizory/', 'page' => '', 'parser' => 'parseIdea',
                'name_match' => '~телевизор~iu', 'name_skip' => '~б/у|кронштейн|пульт~iu', 'max_pages' => 1],
        ],
        'openshop' => [
            'name' => 'OpenShop',
            'site' => 'https://openshop.uz',
            'color' => '#00b2a9',
            'list' => 'https://openshop.uz/shop/subcategory/4-smartfonlar?lang=uz',
            'page' => '&page=%d',
            'parser' => 'parseOpenshop',
            'name_match' => '~\d~u',
            'name_skip' => '~b/u|refurb|g\'ilof|chexol|buds|soat|watch|\s\+\s~iu',
            'max_pages' => 30,
            'pause_ms' => 2000,
        ],
    ],
];
