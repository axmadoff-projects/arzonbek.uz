<?php
declare(strict_types=1);

/**
 * Key specs (5-10 per section, list in specs_map.php) read from a store's product page of each model.
 * Kept in storage/specs_<kind>.json as {key: {t: time, s: {row index: value}}}; the site shows them on the product and compare pages.
 */
final class Specs
{
    // Stores whose product pages carry a spec list, the fullest first.
    // shortcut: OpenShop and Diskont pages are not parsed, add them if many models stay without specs.
    private const SOURCES = ['texnomart', 'alifshop', 'idea', 'kattachegirma', 'radius'];

    // Other stores' names for a row of specs_map.php (keyed by its Uzbek label), and the unit of a bare number.
    private const ALIASES = [
        'Ekran' => ['Диагональ экрана', 'Диагональ', 'Диагональ дисплея', 'Диагональ экрана (дюймы)', 'Диагональ дисплея, дюймы', 'Размер диагонали', 'Диагональ экрана TV', 'Экран'],
        'Ekran turi' => ['Тип экрана', 'Тип матрицы', 'Технология матрицы'],
        'Ekran ruxsati' => ['Разрешение экрана', 'Разрешение', 'Разрешение экрана, px', 'Разрешение дисплей', 'Разрешение дисплея'],
        'Yangilanish chastotasi' => ['Частота обновления экрана', 'Частота обновления', 'Частота обновления экрана, Гц', 'Частота смены кадров'],
        'Protsessor' => ['Процессор', 'Чипсет'],
        'Operativ xotira' => ['Объем оперативной памяти', 'Объем оперативной память', 'Оперативная память', 'Оперативная память (RAM), Гб'],
        'Ichki xotira' => ['Объем встроенной памяти', 'Встроенная память', 'Встроенная память (ROM), Гб'],
        'Asosiy kamera' => ['Основная камера', 'Основная камера МПикс', 'Основная камера (MP)', 'Разрешение основной (тыловой) камеры'],
        'Old kamera' => ['Фронтальная камера', 'Фронтальная камера МПикс', 'Разрешение фронтальной камеры'],
        'Batareya' => ['Емкость аккумулятора', 'Объем аккумулятора (мАч)', 'Емкость аккумулятора (мА/ч)'],
        'SSD' => ['Емкость накопителя'],
        'Videokarta' => ['Модель видеокарты'],
        'Operatsion tizim' => ['Операционная система', 'ОС', 'Версия ОС', 'Версия ОС на начало продаж'],
        'Vazni' => ['Вес', 'Вес, кг'],
        'Matritsa' => ['Тип матрицы', 'Тип матрицы экрана', 'Технология экрана', 'Тип экрана'],
        'Smart TV' => ['Поддержка Smart TV', 'Smart TV', 'Технология Smart TV'],
        'Ovoz quvvati' => ['Суммарная мощность звука', 'Мощность звука, Вт'],
        'Sig‘imi' => ['Максимальная загрузка белья', 'Максимальная загрузка белья (кг)', 'Максимальная загрузка'],
        'Inverter motor' => ['Инверторный мотор', 'Тип мотора', 'Тип двигателя'],
        'Boshqaruv' => ['Тип управления', 'Управление'],
        'Yuklash' => ['Тип загрузки'],
        'Umumiy hajm' => ['Общий объем', 'Общий объем, л'],
        'Sovutgich kamerasi' => ['Объем холодильной камеры, л'],
        'Muzlatgich kamerasi' => ['Объем морозильной камеры, л'],
        'Muzlatish turi' => ['Система разморозки', 'Размораживание холодильника'],
        'Energiya sinfi' => ['Класс энергоэффективности', 'Класс энергопотребления'],
        'Shovqin' => ['Уровень шума', 'Уровень шума, дБ'],
        'Xona maydoni' => ['Площадь помещения', 'Рекомендуемая площадь', 'Рекомендуемая площадь помещения, м²'],
        'Inverter' => ['Инвертор', 'Компрессор'],
        'Xladagent' => ['Хладагент', 'Тип Фреона'],
        'Turi' => ['Тип', 'Тип пылесоса', 'Тип кондиционера', 'Вид стиральной машины', 'Форм-фактор'],
        'Tozalash' => ['Тип уборки'],
        'So‘rish quvvati' => ['Мощность всасывания', 'Мощность всасывания, Вт', 'Максимальная мощность всасывания (Вт)'],
        'Chang idishi' => ['Емкость пылесборника, л'],
        'Ulanish' => ['Тип подключения', 'Тип подключение'],
        'Bluetooth' => ['Версия Bluetooth'],
        'Shovqin bostirish' => ['Шумоподавление', 'Система активного подавления шума'],
        'Hajmi' => ['Объем', 'Объем (л)', 'Объем камеры, л', 'Объём камеры'],
        'Quvvati' => ['Мощность', 'Мощность микроволн, Вт', 'Мощность микроволн'],
    ];
    private const UNITS = ['Ekran' => '"', 'Operativ xotira' => ' ГБ', 'Ichki xotira' => ' ГБ', 'Batareya' => ' мАч', 'Asosiy kamera' => ' МП', 'Old kamera' => ' МП',
        'Yangilanish chastotasi' => ' Гц', 'Umumiy hajm' => ' л', 'Sovutgich kamerasi' => ' л', 'Muzlatgich kamerasi' => ' л', 'Shovqin' => ' дБ'];

    private static function label(string $l): string
    {
        return rtrim(mb_strtolower(strtr(trim((string) preg_replace('~\s+~u', ' ', $l)), ['ё' => 'е'])), ' :');
    }

    /** All "name: value" pairs of a store's product page, first occurrence of a name wins. @return array<string,string> */
    public static function parse(string $html): array
    {
        $out = [];
        // Full list first, then the short "Коротко о товаре" list some pages have only.
        foreach (['~class="list__name[^"]*">\s*<span[^>]*>\s*(.*?)\s*</span>.*?class="list__value[^"]*">\s*(.*?)\s*</div>~su',
                  '~class="characteristic__name[^"]*"[^>]*><span[^>]*>\s*(.*?)\s*</span></h2>\s*<span class="characteristic__value"[^>]*>\s*(.*?)\s*</span>~su',
                  '~<dt\b[^>]*>(.*?)</dt>\s*<dd\b[^>]*>(.*?)</dd>~su', // Idea, Katta Chegirma
                  '~typeDetail[^"]*"><h5>(.*?)</h5>.{0,120}?infoDetail[^"]*">(.*?)</div>~su'] as $re) { // Radius
            if (!preg_match_all($re, $html, $m, PREG_SET_ORDER)) continue;
            foreach ($m as $r) {
                $k = trim(html_entity_decode(strip_tags($r[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $v = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($r[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if ($k !== '' && $v !== '' && !isset($out[$k])) $out[$k] = $v;
            }
        }
        // Alif Shop: schema.org additionalProperty in JSON-LD.
        preg_match_all('~<script type="application/ld\+json"[^>]*>(.*?)</script>~su', $html, $ld);
        foreach ($ld[1] as $json) {
            $d = json_decode($json, true);
            foreach (is_array($d) ? (array_is_list($d) ? $d : [$d]) : [] as $node) {
                foreach ((array) ($node['additionalProperty'] ?? []) as $p) {
                    $k = trim((string) ($p['name'] ?? ''));
                    $v = is_scalar($p['value'] ?? null) ? trim((string) preg_replace('~\s+~u', ' ', (string) $p['value'])) : '';
                    if ($k !== '' && $v !== '' && !isset($out[$k])) $out[$k] = $v;
                }
            }
        }
        return $out;
    }

    /** The key rows of a kind out of all parsed pairs: {row index => value}, at most 10. @return array<int,string> */
    public static function pick(string $kind, array $pairs): array
    {
        $out = []; $have = [];
        foreach ($pairs as $k => $v) $have[self::label((string) $k)] ??= $v;
        foreach ((require __DIR__ . '/specs_map.php')[$kind] ?? [] as $i => [$labels, $uz]) {
            foreach (array_merge($labels, self::ALIASES[$uz] ?? []) as $l) {
                $v = $have[self::label($l)] ?? '';
                if ($v === '' || $v === '-') continue;
                $out[$i] = preg_match('~^\d+([.,]\d+)?$~', $v) ? $v . (self::UNITS[$uz] ?? '') : $v;
                break;
            }
        }
        return $out;
    }

    /** Rows to show: [[label, value], ...] in the language of the page. */
    public static function rows(string $kind, array $entry, string $lang): array
    {
        $map = (require __DIR__ . '/specs_map.php')[$kind] ?? [];
        $out = [];
        foreach ($entry['s'] ?? [] as $i => $v) if (isset($map[$i])) $out[] = [$lang === 'ru' ? $map[$i][2] : $map[$i][1], mb_strimwidth($lang === 'ru' ? $v : self::uz($v), 0, 60, '…')];
        return $out;
    }

    /** Units and the most common words of a Russian value in Uzbek (Latin). */
    public static function uz(string $v): string
    {
        static $w = ['ГБ' => 'GB', 'Гб' => 'GB', 'ТБ' => 'TB', 'Мб' => 'MB', 'ГГц' => 'GHz', 'Гц' => 'Hz', 'МП' => 'MP', 'Мп' => 'MP', 'мА·ч' => 'mAh', 'мАч' => 'mAh', 'Вт⋅ч' => 'Wh', 'кВт / ч' => 'kVt/soat',
            'кВт' => 'kVt', 'Вт' => 'Vt', 'кг/сут' => 'kg/kun', 'кг' => 'kg', 'гр' => 'g', 'мл' => 'ml', 'г/мин' => 'g/min', 'мин' => 'daq', 'дБ' => 'dB', 'кв.м' => 'kv.m', 'шт' => 'dona', ' л' => ' l', ' м' => ' m', ' ч' => ' soat',
            'Есть' => 'Bor', 'Отсутствует' => 'Yo‘q', 'Нет' => 'Yo‘q', 'Газовая' => 'Gaz', 'Электрическая' => 'Elektr', 'Механическое' => 'Mexanik', 'Сенсорное' => 'Sensorli', 'Вертикальная' => 'Vertikal', 'Фронтальная' => 'Frontal',
            'Белый' => 'Oq', 'Черный' => 'Qora', 'Сплит-система' => 'Split-tizim', 'Пластик' => 'Plastik', 'Нержавеющая сталь' => 'Zanglamas po‘lat', 'Вертикальный пылесос' => 'Vertikal changyutgich', 'Сухая, влажная' => 'Quruq, nam',
            'Наушники вставные' => 'Quloqqa tiqiladigan', 'Наушники накладные' => 'Quloqli (nakladnoy)', 'Динамические' => 'Dinamik', 'Классический' => 'Klassik', 'Круглая' => 'Dumaloq'];
        return strtr(preg_replace('~м[АA]·ч~u', 'mAh', $v), $w);
    }

    /** Reads missing specs with up to $budget page requests (several stores' models first, one request per 1.5 s: stores throttle faster readers). */
    public static function refresh(array $config, Store $store, int $budget): int
    {
        $todo = [];
        $all = [];
        foreach ($config['kinds'] as $kind => $kc) {
            $cat = $store->load($kc['file']) ?? ['products' => []];
            $sp = $store->load('specs_' . $kind) ?? [];
            $all[$kind] = [$cat, $sp];
            foreach ($cat['products'] as $k => $p) {
                $urls = [];
                foreach (self::SOURCES as $sid) if (isset($p['offers'][$sid]['url'])) $urls[$sid] = $p['offers'][$sid]['url'];
                if (!$urls) continue;
                $e = $sp[$k] ?? null;
                // A full entry is kept 90 days, a thin one is retried after a week. Thin ones from before other stores were read: now.
                if ($e && (isset($e['v']) || count($e['s']) >= 5) && time() - $e['t'] < (count($e['s']) >= 5 ? 90 : 7) * 86400) continue;
                $todo[] = [count($p['offers']) > 1 ? 0 : 1, (int) ($e['t'] ?? 0), $kind, $k, $urls];
            }
        }
        usort($todo, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $done = 0; $asked = 0; $fails = []; $dirty = [];
        foreach ($todo as [, , $kind, $k, $urls]) {
            if ($asked >= $budget) break;
            $rows = []; $pages = 0;
            foreach ($urls as $sid => $url) {
                if (($fails[$sid] ?? 0) >= 4) continue; // the store answers badly: leave it until the next run
                usleep(1500000);
                $asked++;
                try {
                    $pairs = self::parse(Http::get($url, $config));
                    if (!$pairs) throw new RuntimeException('no specs on the page');
                    $rows += self::pick($kind, $pairs);
                    $fails[$sid] = 0;
                } catch (Throwable $e) {
                    echo date('c') . " specs $kind $k $sid: " . mb_substr($e->getMessage(), 0, 100) . "\n";
                    $fails[$sid] = ($fails[$sid] ?? 0) + 1;
                }
                if (++$pages >= 2 || count($rows) >= 5) break;
            }
            if (!$pages) continue;
            ksort($rows);
            $all[$kind][1][$k] = ['t' => time(), 'v' => 2, 's' => $rows];
            $dirty[$kind] = true;
            $done++;
        }
        foreach (array_keys($dirty) as $kind) {
            // Keep entries only for models still in the catalog.
            $store->save(array_intersect_key($all[$kind][1], $all[$kind][0]['products']), 'specs_' . $kind);
        }
        return $done;
    }
}
