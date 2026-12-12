<?php
declare(strict_types=1);

namespace App;

/**
 * Turns a store's product title into a model key: brand + model + RAM/storage, plus a colour.
 * "Смартфон Apple iPhone 16 128GB Pink" and "Apple iPhone 16 128 ГБ, Розовый" give the same key.
 */
final class Title
{
    /** Canonical brand => words that point to it (checked as whole words). */
    private const BRANDS = [
        'Apple'    => ['apple', 'iphone'],
        'Samsung'  => ['samsung', 'galaxy'],
        'Xiaomi'   => ['xiaomi', 'redmi', 'poco', 'mi'],
        'Google'   => ['google', 'pixel'],
        'Honor'    => ['honor'],
        'Huawei'   => ['huawei'],
        'Tecno'    => ['tecno'],
        'Infinix'  => ['infinix'],
        'Realme'   => ['realme'],
        'Vivo'     => ['vivo', 'iqoo'],
        'Oppo'     => ['oppo'],
        'OnePlus'  => ['oneplus'],
        'Nothing'  => ['nothing'],
        'Motorola' => ['motorola', 'moto'],
        'Nokia'    => ['nokia'],
        'ZTE'      => ['zte'],
        'itel'     => ['itel'],
    ];

    /** Words that only name the brand and are dropped from the model name. */
    private const BRAND_ONLY = ['apple', 'samsung', 'xiaomi', 'google', 'honor', 'huawei', 'tecno', 'infinix', 'realme', 'vivo', 'oppo', 'oneplus', 'motorola', 'nokia', 'zte', 'itel'];

    /** Not a new phone, or not a phone at all. */
    private const REJECT = '~(чехол|стекл|плёнк|пленк|case\b|cover\b|g\'?ilof|himoya|держател|зарядн|кабел|наушник|часы|watch\b|band\b|планшет|\bpad\b|\btab\b|б/у|уценк|восстановл|refurb|demo\b|витрин|кнопочн)~ui';

    /** Noise inside titles. */
    private const NOISE = ['смартфон', 'smartfon', 'мобильный', 'телефон', 'telefon', 'smartphone', 'dual', 'sim', 'esim', 'nano', 'global', 'version', 'ru', 'eac', 'cn', 'eu', 'uz', 'ds', 'gb', 'гб', 'tb', 'тб', 'ram', 'rom'];

    /** Colour words (ru / en / uz) => canonical key. */
    private const COLORS = [
        'black' => ['черный', 'чёрный', 'black', 'qora', 'midnight', 'obsidian', 'graphite', 'onyx', 'phantom black', 'space black'],
        'white' => ['белый', 'white', 'oq', 'starlight', 'porcelain', 'cloud white'],
        'blue' => ['синий', 'голубой', 'blue', 'ko\'k', 'navy', 'ultramarine', 'deep blue', 'icy blue', 'mist blue', 'темно-синий', 'темно синий'],
        'green' => ['зеленый', 'зелёный', 'green', 'yashil', 'mint', 'sage', 'olive', 'темно зеленый', 'темно-зеленый'],
        'red' => ['красный', 'red', 'qizil', 'burgundy', 'бордовый'],
        'pink' => ['розовый', 'pink', 'pushti', 'rose'],
        'purple' => ['фиолетовый', 'лавандовый', 'сиреневый', 'purple', 'violet', 'lavender', 'binafsha', 'cobalt violet'],
        'yellow' => ['желтый', 'жёлтый', 'yellow', 'sariq'],
        'orange' => ['оранжевый', 'orange', 'cosmic orange', 'apelsin'],
        'gold' => ['золотой', 'золотистый', 'gold', 'oltin', 'desert', 'desert titanium'],
        'silver' => ['серебристый', 'серебряный', 'silver', 'kumush'],
        'gray' => ['серый', 'gray', 'grey', 'kulrang', 'titanium', 'natural', 'titan'],
        'beige' => ['бежевый', 'beige', 'cream', 'sand'],
    ];

    /**
     * @return array{brand:string, family:string, ram:?int, storage:?int, color:?string, sim:?string, key:string, near:string, name:string, slug:string}|array{reject:string}
     */
    public static function parse(string $title, ?string $brandHint = null): array
    {
        $t = mb_strtolower(trim($title));
        // iPhones come as eSIM-only or SIM + eSIM, and the price differs: shown next to the offer.
        $sim = null;
        if (preg_match('~(?<!e)sim\s*\+\s*(1\s*)?esim|nano[\s-]*sim~u', $t)) {
            $sim = 'sim+esim';
        } elseif (preg_match('~esim\s*\+\s*(1\s*)?esim|2\s*esim|esim[\s-]*only|только\s*esim|\(\s*1?\s*esim\s*\)~u', $t)) {
            $sim = 'esim';
        }
        $t = str_replace(['ё', '‘', '’', 'ʻ', '`', '+'], ['е', "'", "'", "'", "'", ' plus '], $t);
        if (preg_match(self::REJECT, $t, $m)) {
            return ['reject' => 'not a new phone: ' . $m[1]];
        }
        $t = preg_replace('~\([^)]*sim[^)]*\)~u', ' ', $t) ?? $t;

        // Memory: "8/256GB", "8/256 ГБ", "12+256", "256 GB", "1TB". Titles read "Brand Model MEMORY Colour",
        // so whatever follows the memory is colour and noise, and the model name is what comes before it.
        $ram = null;
        $storage = null;
        $tail = '';
        if (preg_match('~(?<!\d)(\d{1,2})\s*(?:gb|гб)?\s*[/+]\s*(\d{2,4}|1|2)\s*(gb|гб|tb|тб)?(?![\p{L}\d])~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $ram = (int) $m[1][0];
            $storage = self::toGb((int) $m[2][0], $m[3][0] ?? '');
        } elseif (preg_match('~(?<!\d)(\d{1,4})\s*(gb|гб|tb|тб)(?![\p{L}])~u', $t, $m, PREG_OFFSET_CAPTURE)) {
            $storage = self::toGb((int) $m[1][0], $m[2][0]);
        }
        if (isset($m[0]) && $storage !== null) {
            $head = substr($t, 0, $m[0][1]);
            $tail = substr($t, $m[0][1] + strlen($m[0][0]));
            if (preg_match('~[a-z]~', $head)) {
                $t = $head;
            } else {
                $t = $head . ' ' . $tail;
                $tail = '';
            }
        }
        if ($storage !== null && $storage < 8) {
            $storage = null;
        }

        // Colour: from the tail first, longest phrase first; colour words are also cut from the model name.
        $phrases = [];
        foreach (self::COLORS as $key => $words) {
            foreach ($words as $w) {
                $phrases[$w] = $key;
            }
        }
        uksort($phrases, static fn ($a, $b) => mb_strlen((string) $b) <=> mb_strlen((string) $a));
        $color = null;
        foreach ([$tail, $t] as $i => $part) {
            foreach ($phrases as $w => $key) {
                $re = '~(?<![\p{L}\d])' . preg_quote((string) $w, '~') . '(?![\p{L}\d])~u';
                if (preg_match($re, $part)) {
                    $color ??= $key;
                    if ($i === 1) {
                        $t = preg_replace($re, ' ', $t) ?? $t;
                    }
                }
            }
        }

        $t = preg_replace('~\(\s*(19|20)\d\d\s*\)|\b(19|20)\d\d\b~u', ' ', $t) ?? $t; // model year
        $t = preg_replace('~[^\p{L}\d\s-]+~u', ' ', $t) ?? $t;
        $words = preg_split('~[\s-]+~u', $t, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter($words, static fn ($w) => !in_array($w, self::NOISE, true)));

        $brand = self::brandOf($words, $brandHint);
        if ($brand === null) {
            return ['reject' => 'unknown brand'];
        }
        $family = array_values(array_filter($words, static fn ($w) => !in_array($w, self::BRAND_ONLY, true) && !preg_match('~^\p{Cyrillic}+$~u', $w)));
        if ($family === [] || $storage === null) {
            return ['reject' => $storage === null ? 'no storage size' : 'no model name'];
        }
        if ($brand === 'Apple') {
            $ram = null; // iPhone titles mention RAM inconsistently; the storage size defines the model
        }
        $familyName = self::display($family);
        $mem = ($ram !== null ? $ram . '/' : '') . self::gbLabel($storage);
        $slugBase = self::slugify($brand . ' ' . $familyName);
        $key = $slugBase . '|' . ($ram ?? '') . '|' . $storage;
        // "near" ignores the 5G/4G/NFC suffixes and RAM: used to send close but different titles to manual review.
        $nearFamily = array_values(array_filter($family, static fn ($w) => !in_array($w, ['5g', '4g', 'lte', 'nfc'], true)));
        return [
            'brand'   => $brand,
            'family'  => $familyName,
            'ram'     => $ram,
            'storage' => $storage,
            'color'   => $color,
            'sim'     => $sim,
            'key'     => $key,
            'near'    => self::slugify($brand . ' ' . implode(' ', $nearFamily)) . '|' . $storage,
            'name'    => $brand . ' ' . $familyName . ' ' . $mem,
            'slug'    => self::slugify($brand . ' ' . $familyName . ' ' . ($ram !== null ? $ram . ' ' : '') . self::gbLabel($storage)),
        ];
    }

    private static function toGb(int $n, string $unit): int
    {
        return in_array($unit, ['tb', 'тб'], true) || ($unit === '' && $n <= 2) ? $n * 1024 : $n;
    }

    private static function gbLabel(int $gb): string
    {
        return $gb >= 1024 && $gb % 1024 === 0 ? ($gb / 1024) . 'TB' : $gb . 'GB';
    }

    /** @param list<string> $words */
    private static function brandOf(array $words, ?string $hint): ?string
    {
        foreach (self::BRANDS as $brand => $aliases) {
            if (array_intersect($words, $aliases) !== []) {
                // "mi" alone is too short to trust unless the store says Xiaomi.
                if ($brand === 'Xiaomi' && array_intersect($words, ['xiaomi', 'redmi', 'poco']) === [] && strcasecmp((string) $hint, 'xiaomi') !== 0) {
                    continue;
                }
                return $brand;
            }
        }
        if ($hint !== null) {
            foreach (array_keys(self::BRANDS) as $brand) {
                if (strcasecmp($brand, trim($hint)) === 0) {
                    return $brand;
                }
            }
        }
        return null;
    }

    /** @param list<string> $words */
    private static function display(array $words): string
    {
        $out = [];
        foreach ($words as $w) {
            $out[] = match (true) {
                $w === 'iphone' => 'iPhone',
                $w === 'plus' => 'Plus',
                in_array($w, ['5g', '4g', 'lte', 'nfc', 'se', 'fe', 'gt', 'xl'], true) => strtoupper($w),
                (bool) preg_match('~^[a-z]\d+[a-z]*$~', $w) => strtoupper($w[0]) . substr($w, 1), // a36 -> A36, s25 -> S25
                (bool) preg_match('~^\d+[a-z]+$~', $w) && $w !== preg_replace('~a$~', '', $w) . 'a' => strtoupper($w), // 15t -> 15T (Pixel 10a stays)
                default => ucfirst($w),
            };
        }
        return implode(' ', $out);
    }

    public static function slugify(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('~[^a-z0-9]+~', '-', $s) ?? $s;
        return trim($s, '-');
    }
}
