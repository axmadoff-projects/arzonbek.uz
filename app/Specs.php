<?php
declare(strict_types=1);

/**
 * Key specs (5-10 per section, list in specs_map.php) read from the texnomart product page of each model.
 * Kept in storage/specs_<kind>.json as {key: {t: time, s: {row index: value}}}; the site shows them on the product and compare pages.
 */
final class Specs
{
    /** All "name: value" pairs of a texnomart product page, first occurrence of a name wins. @return array<string,string> */
    public static function parse(string $html): array
    {
        $out = [];
        // Full list first, then the short "Коротко о товаре" list some pages have only.
        foreach (['~class="list__name[^"]*">\s*<span[^>]*>\s*(.*?)\s*</span>.*?class="list__value[^"]*">\s*(.*?)\s*</div>~su',
                  '~class="characteristic__name[^"]*"[^>]*><span[^>]*>\s*(.*?)\s*</span></h2>\s*<span class="characteristic__value"[^>]*>\s*(.*?)\s*</span>~su'] as $re) {
            if (!preg_match_all($re, $html, $m, PREG_SET_ORDER)) continue;
            foreach ($m as $r) {
                $k = trim(html_entity_decode(strip_tags($r[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $v = trim((string) preg_replace('~\s+~u', ' ', html_entity_decode(strip_tags($r[2]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));
                if ($k !== '' && $v !== '' && !isset($out[$k])) $out[$k] = $v;
            }
        }
        return $out;
    }

    /** The key rows of a kind out of all parsed pairs: {row index => value}, at most 10. @return array<int,string> */
    public static function pick(string $kind, array $pairs): array
    {
        $out = [];
        foreach ((require __DIR__ . '/specs_map.php')[$kind] ?? [] as $i => [$labels]) {
            foreach ($labels as $l) {
                if (isset($pairs[$l])) { $out[$i] = $pairs[$l]; break; }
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
        static $w = ['ГБ' => 'GB', 'Гб' => 'GB', 'ТБ' => 'TB', 'Мб' => 'MB', 'ГГц' => 'GHz', 'Гц' => 'Hz', 'МП' => 'MP', 'Мп' => 'MP', 'мА·ч' => 'mAh', 'Вт⋅ч' => 'Wh', 'кВт / ч' => 'kVt/soat',
            'кВт' => 'kVt', 'Вт' => 'Vt', 'кг/сут' => 'kg/kun', 'кг' => 'kg', 'гр' => 'g', 'мл' => 'ml', 'г/мин' => 'g/min', 'мин' => 'daq', 'дБ' => 'dB', 'кв.м' => 'kv.m', 'шт' => 'dona', ' л' => ' l', ' м' => ' m', ' ч' => ' soat',
            'Есть' => 'Bor', 'Отсутствует' => 'Yo‘q', 'Нет' => 'Yo‘q', 'Газовая' => 'Gaz', 'Электрическая' => 'Elektr', 'Механическое' => 'Mexanik', 'Сенсорное' => 'Sensorli', 'Вертикальная' => 'Vertikal', 'Фронтальная' => 'Frontal',
            'Белый' => 'Oq', 'Черный' => 'Qora', 'Сплит-система' => 'Split-tizim', 'Пластик' => 'Plastik', 'Нержавеющая сталь' => 'Zanglamas po‘lat', 'Вертикальный пылесос' => 'Vertikal changyutgich', 'Сухая, влажная' => 'Quruq, nam',
            'Наушники вставные' => 'Quloqqa tiqiladigan', 'Наушники накладные' => 'Quloqli (nakladnoy)', 'Динамические' => 'Dinamik', 'Классический' => 'Klassik', 'Круглая' => 'Dumaloq'];
        return strtr(preg_replace('~м[АA]·ч~u', 'mAh', $v), $w);
    }

    /** Reads missing specs of up to $budget models (several stores' models first, one request per 1.5 s: the store throttles faster readers). */
    public static function refresh(array $config, Store $store, int $budget): int
    {
        $todo = [];
        $all = [];
        foreach ($config['kinds'] as $kind => $kc) {
            $cat = $store->load($kc['file']) ?? ['products' => []];
            $sp = $store->load('specs_' . $kind) ?? [];
            $all[$kind] = [$cat, $sp];
            foreach ($cat['products'] as $k => $p) {
                $url = $p['offers']['texnomart']['url'] ?? null;
                if (!$url) continue;
                $e = $sp[$k] ?? null;
                if ($e && (!empty($e['s']) ? time() - $e['t'] < 90 * 86400 : time() - $e['t'] < 7 * 86400)) continue;
                $todo[] = [count($p['offers']) > 1 ? 0 : 1, (int) ($e['t'] ?? 0), $kind, $k, $url];
            }
        }
        usort($todo, fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $done = 0; $fails = 0; $dirty = [];
        foreach (array_slice($todo, 0, $budget) as [, , $kind, $k, $url]) {
            usleep(1500000);
            try {
                $html = Http::get($url, $config);
                $pairs = self::parse($html);
                if (!$pairs) throw new RuntimeException('no specs on the page');
                $all[$kind][1][$k] = ['t' => time(), 's' => self::pick($kind, $pairs)];
                $fails = 0;
            } catch (Throwable $e) {
                $all[$kind][1][$k] = ['t' => time(), 's' => []];
                echo date('c') . " specs $kind $k: " . mb_substr($e->getMessage(), 0, 100) . "\n";
                if (++$fails >= 4) { $dirty[$kind] = true; break; } // the store answers badly: stop, try next run
            }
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
