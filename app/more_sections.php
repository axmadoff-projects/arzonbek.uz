<?php
/**
 * Sections added 12-24 ("everything the stores sell"): models are matched by brand + model code (Shop::codeKey).
 * Goods without such codes (furniture, cosmetics, clothes, dishes) cannot be compared and are not read.
 * Takes $config, returns it with the sections and their store listings added.
 */
declare(strict_types=1);

return static function (array $config): array {
    $config['groups'] += [
        'gozallik' => ['uz' => 'Go‘zallik', 'ru' => 'Красота'],
        'asboblar' => ['uz' => 'Asboblar', 'ru' => 'Инструменты'],
    ];
    // Where each store keeps a section. t: word in Texnomart's category address (sitemap), a: Alif category,
    // i: Idea id, r: Radius id, k: Katta Chegirma slug, o: OpenShop id, d: Diskont id, w: Russian word that picks
    // the section out of a mixed Alif category.
    $sections = [
        //  key => [group, uz, ru, one_uz, one_ru, stores]
        'monitor' => ['kompyuter', 'Monitorlar', 'Мониторы', 'monitor', 'монитор', ['t' => 'monitory|monitor-2', 'i' => '80-monitory', 'k' => 'monitory', 'o' => '1274-monitorlar']],
        'printer' => ['kompyuter', 'Printerlar', 'Принтеры и МФУ', 'printer', 'принтер', ['t' => 'printer|mfu', 'a' => 'printeri-i-mfu', 'i' => ['81-printery', '82-mfu'], 'r' => '2210-printery', 'k' => 'printer', 'o' => '1268-printerlar', 'd' => '136-printery']],
        'router' => ['kompyuter', 'Routerlar', 'Роутеры', 'router', 'роутер', ['t' => 'wi-fi-router', 'i' => '110-router', 'r' => '2173-wi-fi-modemy-i-setevye-adaptery', 'k' => 'routery', 'o' => '1259-wi-fi-routerlar']],
        'keyboard' => ['kompyuter', 'Klaviaturalar', 'Клавиатуры', 'klaviatura', 'клавиатура', ['t' => 'klaviatur', 'i' => '77-klaviatury', 'r' => '2174-klaviatury', 'k' => 'klaviatury', 'o' => '1253-klaviaturalar']],
        'mouse' => ['kompyuter', 'Sichqonchalar', 'Компьютерные мыши', 'sichqoncha', 'мышь', ['i' => '79-myshki', 'r' => '2175-myshi', 'k' => 'kompyuternye-myshi', 'o' => '1254-sichqonchalar']],
        'webcam' => ['kompyuter', 'Veb-kameralar', 'Веб-камеры', 'veb-kamera', 'веб-камера', ['t' => 'veb-kamery', 'i' => '230-veb-kamery', 'r' => '2228-veb-kamery-2', 'k' => 'veb-kamery', 'o' => '1273-veb-kameralar']],
        'powerbank' => ['gadjetlar', 'Powerbanklar', 'Внешние аккумуляторы', 'powerbank', 'внешний аккумулятор', ['t' => 'vneshnie-akkumulyatory', 'i' => '113-powerbank', 'r' => '2260-vneshnie-akkumuliatory', 'o' => '1-tashqi-akkumulyatorlar-power-banklar']],
        'soundbar' => ['tv-audio', 'Saundbarlar', 'Саундбары', 'saundbar', 'саундбар', ['t' => 'saundbar', 'o' => '1501-soundbarlar']],
        'freezer' => ['maishiy', 'Muzlatish kameralari', 'Морозильники', 'muzlatish kamerasi', 'морозильник', ['t' => 'morozilni|morozilnye-kamery', 'i' => '216-morozilniki', 'k' => 'morozilnik', 'o' => '34-muzlatgichlar', 'd' => '127-morozilnik']],
        'dryer' => ['maishiy', 'Kir quritish mashinalari', 'Сушильные машины', 'kir quritish mashinasi', 'сушильная машина', ['t' => 'sushilnye-mashiny', 'i' => '164-sushilki', 'k' => 'kir-quritish-mashinasi', 'o' => '1567-kir-quritish-mashinalari']],
        'steamer' => ['maishiy', 'Bug‘ dazmollari', 'Отпариватели', 'bug‘ dazmoli', 'отпариватель', ['t' => 'otparivatel|parogenerator', 'i' => ['125-otparivatel', '235-parogeneratory'], 'r' => '1989-otparivatel', 'k' => 'buglagich-otparivatel', 'o' => '1288-bug-dazmol-va-bug-generatorlar', 'd' => '133-otparivateli']],
        'sewing' => ['maishiy', 'Tikuv mashinalari', 'Швейные машины', 'tikuv mashinasi', 'швейная машина', ['t' => 'shvejn', 'i' => '101-shvejnaya-mashina', 'r' => '1987-shveinaia-mashinka', 'o' => '1443-tikuvchilik-uskunalari']],
        'waterheater' => ['iqlim', 'Suv isitgichlar', 'Водонагреватели', 'suv isitgich', 'водонагреватель', ['t' => 'vodonagrevatel', 'i' => '13-vodonagrevateli', 'k' => 'suv-isitgichlar', 'o' => '1377-suv-isitgichlari']],
        'humidifier' => ['iqlim', 'Havo namlagichlar', 'Увлажнители воздуха', 'havo namlagich', 'увлажнитель', ['t' => 'uvlazhnitel', 'i' => '16-uvlazhnitel-vozduha', 'r' => '1845-uvlazhniteli-vozdukha', 'k' => 'havo-namlagich', 'o' => '1349-havo-namlantirgichlar']],
        'purifier' => ['iqlim', 'Havo tozalagichlar', 'Очистители воздуха', 'havo tozalagich', 'очиститель воздуха', ['t' => 'ochistitel', 'a' => 'ochistiteli-vozduha', 'i' => '211-ochistiteli-vozduha', 'r' => '2030-ochistiteli-vozdukha', 'k' => 'xavo-tozalagich', 'o' => '1371-havo-tozalagichlar']],
        'cooler' => ['oshxona', 'Suv kulerlari', 'Кулеры для воды', 'suv kuleri', 'кулер', ['t' => 'kulery-dlya-vody', 'i' => '171-kulery', 'r' => '1855-kulery-dlia-vody', 'k' => 'kuller', 'o' => '35-suv-uchun-kulerlar', 'd' => '135-kulery']],
        'hood' => ['oshxona', 'Havo so‘rgichlar', 'Вытяжки', 'havo so‘rgich', 'вытяжка', ['t' => 'vytyazhk', 'a' => 'vityazhki', 'i' => '18-vytyazhki', 'r' => '1852-vytiazhki', 'k' => 'dud-boron', 'o' => '38-dudboronlar']],
        'coffee' => ['oshxona', 'Qahva mashinalari', 'Кофеварки и кофемашины', 'qahva mashinasi', 'кофемашина', ['t' => 'kofevark|kofemashin', 'a' => 'kofevarki', 'i' => ['35-kofevarki', '36-kofemashiny'], 'r' => '1930-kofevarki', 'k' => ['kofemoshina', 'kofe-qaynatgich'], 'o' => '1287-kofeqaynatgichlar-va-kofemashinalar']],
        'meatgrinder' => ['oshxona', 'Go‘sht maydalagichlar', 'Мясорубки', 'go‘sht maydalagich', 'мясорубка', ['t' => 'myasorub', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => 'мясорубк', 'i' => '41-myasorubki', 'r' => '1873-elektricheskie-miasorubki', 'k' => 'goshtmaydalagich', 'o' => '1276-gosht-maydalagichlar']],
        'multicooker' => ['oshxona', 'Multivarkalar', 'Мультиварки', 'multivarka', 'мультиварка', ['t' => 'multivark', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => 'мультиварк|скороварк', 'i' => '40-mul-tivarki', 'k' => 'multivarka', 'o' => '1284-multipechlar']],
        'mixer' => ['oshxona', 'Mikserlar', 'Миксеры', 'mikser', 'миксер', ['t' => 'mikser', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => '^миксер', 'i' => '39-miksery', 'r' => '1894-miksery', 'k' => 'mikser', 'o' => '1271-mikserlar']],
        'juicer' => ['oshxona', 'Sharbat chiqargichlar', 'Соковыжималки', 'sharbat chiqargich', 'соковыжималка', ['t' => 'sokovyzhim', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => 'соковыжим', 'i' => '42-sokovyzhimalki', 'r' => '1991-sokovyzhimalki', 'k' => 'sharbat-chiqargich', 'o' => '1267-sharbat-chiqargichlar']],
        'toaster' => ['oshxona', 'Tosterlar', 'Тостеры', 'toster', 'тостер', ['t' => 'toster', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => 'тостер', 'i' => '43-tostery', 'r' => '1890-tostery', 'k' => 'toster-gril', 'o' => '1266-tosterlar']],
        'airfryer' => ['oshxona', 'Aerogrillar', 'Аэрогрили', 'aerogril', 'аэрогриль', ['t' => 'aerogril', 'a' => 'melkaya-kuhonnaya-tehnika', 'w' => 'аэрогрил|фритюрниц', 'i' => '239-aerogrili', 'r' => '2421-aerogrili-2', 'o' => '1375-aerogrillar']],
        'minioven' => ['oshxona', 'Mini pechlar', 'Мини-печи', 'mini pech', 'мини-печь', ['t' => 'mini-pech', 'a' => 'mini-pechi', 'i' => '22-mini-pech', 'r' => '1853-mini-pechi', 'k' => 'mini-pech', 'o' => '1215-pechlar', 'd' => '134-mini-pechi']],
        'waffle' => ['oshxona', 'Vafli pishirgichlar', 'Вафельницы и сэндвичницы', 'vafli pishirgich', 'вафельница', ['t' => 'vafeln', 'i' => '174-vafel-nica', 'r' => ['2450-vafelnitsy', '1895-sendvichmeikery'], 'k' => 'sendvichnitsa-vafelnitsa', 'o' => '1418-vafli-va-sendvich-tayyorlagichlar']],
        'chopper' => ['oshxona', 'Kombayn va maydalagichlar', 'Комбайны и измельчители', 'kombayn', 'кухонный комбайн', ['t' => 'kuhonnye-kombajn|izmelchitel', 'i' => '38-kuhonnye-kombajny', 'r' => ['2425-kukhonnye-kombainy', '2000-izmelchiteli'], 'k' => ['oshxona-kombayni', 'izmelchitel'], 'o' => '1450-maydalagichlar']],
        'trimmer' => ['gozallik', 'Trimmerlar', 'Триммеры и бритвы', 'trimmer', 'триммер', ['t' => 'trimmer|trimmeri|elektrobritv', 'a' => 'elektrobritvi', 'i' => ['51-trimmery', '98-elektrobritvy'], 'r' => ['1990-trimmer', '2473-mashinki-dlia-strizhki'], 'k' => ['trimmer', 'elektr-ustara'], 'o' => ['1416-trimmerlar', '1344-elektr-ustaralar']]],
        'styler' => ['gozallik', 'Soch to‘g‘rilagichlar', 'Выпрямители и стайлеры', 'soch to‘g‘rilagich', 'стайлер', ['t' => 'vypryamitel|plojk', 'a' => 'ukladka-volos', 'w' => 'выпрямител|стайлер|плойк|щипц', 'i' => ['50-vypryamiteli', '49-plojki', '53-fen-shetki'], 'r' => '1983-ukladka-volos', 'o' => '1342-soch-dazmollari']],
        'epilator' => ['gozallik', 'Epilyatorlar', 'Эпиляторы', 'epilyator', 'эпилятор', ['t' => 'epilyator', 'i' => '54-epilyatory', 'k' => 'fotoepilyator', 'o' => '1415-epilyatorlar']],
        'scales' => ['gozallik', 'Tarozilar', 'Напольные весы', 'tarozi', 'весы', ['t' => 'napolnye-vesy', 'i' => '27-vesy', 'k' => 'napolnye-vesy', 'o' => '1412-tana-tarozilari']],
        'drill' => ['asboblar', 'Drel va shurupovertlar', 'Дрели и шуруповёрты', 'drel', 'дрель', ['t' => 'drel|shurupovert', 'i' => ['167-drel', '192-shurupoverty'], 'o' => ['1355-drellar', '1358-simsiz-tornavidalar']]],
        'grinder' => ['asboblar', 'Bolgarkalar', 'Болгарки', 'bolgarka', 'болгарка', ['t' => 'bolgark', 'i' => '168-bolgarka', 'o' => '1357-bolgarkalar-burchakli-silliqlash-mashinalari']],
        'perforator' => ['asboblar', 'Perforatorlar', 'Перфораторы', 'perforator', 'перфоратор', ['t' => 'perforator', 'i' => '166-pervorator', 'o' => '1359-perforatorlar']],
    ];
    $skip = '~б/у|восстановл|уценк|b/u|refurb|чехол|g\'ilof|chexol|сумк|картридж|запчаст|насадк|мешк|кронштейн|пульт~iu';
    // [store key, store id, listing address, parser, page suffix, max pages]
    $stores = [
        ['a', 'alifshop', 'https://alifshop.uz/ru/categories/%s', 'parseCards', '?page=%d', 30],
        ['i', 'idea', 'https://idea.uz/category/%s', 'parseIdea', '/page_%d', 15],
        ['r', 'radius', 'https://radius.uz/ru/category/%s', 'parseRadius', '?page=%d', 10],
        ['k', 'kattachegirma', 'https://kattachegirma.uz/category/%s', 'parseIdea', '?page=%d', 15],
        ['o', 'openshop', 'https://openshop.uz/shop/subsubcategory/%s?lang=uz', 'parseOpenshop', '&page=%d', 15],
        ['d', 'diskont', 'https://diskont.uz/categories/%s/', 'parseIdea', '', 1], // robots.txt closes "?": first page only
    ];
    foreach ($sections as $kind => [$group, $uz, $ru, $oneUz, $oneRu, $at]) {
        $config['kinds'][$kind] = ['file' => $kind, 'hist' => $kind . '_history', 'status' => 'status_' . $kind, 'list' => $kind . '-narxlari/', 'item' => $kind . '-narxi/',
            'ph' => "img/$kind.svg", 'group' => $group, 'uz' => $uz, 'ru' => $ru, 'uz_of' => mb_strtolower($uz), 'dim' => 'none',
            'word' => $oneUz . ' ' . $oneRu, 'one_uz' => $oneUz, 'one_ru' => $oneRu];
        if (isset($at['t'])) $config['stores']['texnomart'][$kind] = ['sitemap' => $config['stores']['texnomart']['sitemap'],
            'cat_match' => '~^https://texnomart\.uz/ru/katalog/(' . $at['t'] . ')~i', 'cat_skip' => '~aksessuar|dlya-planshet|posudomo|chehl~i',
            'item_skip' => '~аксессуар|чехл|картридж|насадк~iu', 'max_pages' => 15];
        foreach ($stores as [$s, $id, $url, $parser, $page, $max]) {
            if (!isset($at[$s])) continue;
            $config['stores'][$id][$kind] = ['list' => array_map(fn($p) => sprintf($url, $p), (array) $at[$s]), 'page' => $page, 'parser' => $parser,
                'name_match' => $s === 'a' && isset($at['w']) ? '~' . $at['w'] . '~iu' : '~\d~u', 'name_skip' => $skip, 'max_pages' => $max];
        }
    }
    // Trial run of 12-24: these listings have no model codes at all, so they would only show as errors in the admin.
    foreach (['router' => ['kattachegirma'], 'webcam' => ['radius'], 'powerbank' => ['openshop'], 'dryer' => ['idea'], 'sewing' => ['radius'],
        'humidifier' => ['kattachegirma'], 'purifier' => ['radius'], 'cooler' => ['radius'], 'meatgrinder' => ['alifshop'], 'multicooker' => ['kattachegirma'],
        'mixer' => ['alifshop'], 'minioven' => ['radius', 'diskont'], 'epilator' => ['kattachegirma'], 'scales' => ['kattachegirma'], 'drill' => ['idea'],
        'grinder' => ['texnomart', 'idea'], 'perforator' => ['idea'], 'heater' => ['openshop']] as $kind => $ids)
        foreach ($ids as $id) unset($config['stores'][$id][$kind]);
    return $config;
};
