<?php
/** Product search for the header box: Latin, Cyrillic and common spellings ("айфон", "ksiomi") find the same models. */
declare(strict_types=1);

final class Search
{
    /** Spellings people type, mapped to the words in product names. Checked before letter-by-letter transliteration. */
    private const ALIASES = [
        'айфон' => 'iphone', 'ayfon' => 'iphone', 'iphon' => 'iphone', 'эпл' => 'apple', 'эппл' => 'apple', 'епл' => 'apple',
        'самсунг' => 'samsung', 'самсуг' => 'samsung', 'samsug' => 'samsung', 'галакси' => 'galaxy', 'galaksi' => 'galaxy', 'galaxi' => 'galaxy',
        'сяоми' => 'xiaomi', 'ксиоми' => 'xiaomi', 'ксяоми' => 'xiaomi', 'шаоми' => 'xiaomi', 'сиоми' => 'xiaomi', 'ksiomi' => 'xiaomi', 'shaomi' => 'xiaomi', 'xiomi' => 'xiaomi', 'siomi' => 'xiaomi',
        'редми' => 'redmi', 'поко' => 'poco', 'хонор' => 'honor', 'хуавей' => 'huawei', 'хуавэй' => 'huawei', 'реалми' => 'realme', 'риалми' => 'realme',
        'техно' => 'tecno', 'texno' => 'tecno', 'инфиникс' => 'infinix', 'виво' => 'vivo', 'оппо' => 'oppo', 'гугл' => 'google', 'пиксель' => 'pixel',
        'нокиа' => 'nokia', 'моторола' => 'motorola', 'ван плюс' => 'oneplus', 'ванплюс' => 'oneplus', 'нотинг' => 'nothing',
        'артел' => 'artel', 'артель' => 'artel', 'элджи' => 'lg', 'эл джи' => 'lg', 'сони' => 'sony', 'филипс' => 'philips', 'хайер' => 'haier', 'хисенс' => 'hisense',
        'тсл' => 'tcl', 'шивакі' => 'shivaki', 'шиваки' => 'shivaki', 'иммер' => 'immer', 'ясин' => 'yasin', 'премьер' => 'premier',
        'про' => 'pro', 'макс' => 'max', 'ультра' => 'ultra', 'плюс' => 'plus', 'plyus' => 'plus', 'мини' => 'mini', 'нот' => 'note', 'ноут' => 'note', 'эйр' => 'air', 'эир' => 'air',
        'гб' => 'gb', 'тб' => 'tb', 'дюйм' => '', 'дюймов' => '', 'dyuym' => '',
        'smartfon' => 'telefon', 'смартфон' => 'telefon', 'телефон' => 'telefon', 'тв' => 'tv', 'телевизор' => 'televizor', 'телевизоры' => 'televizor', 'televizorlar' => 'televizor', 'telefonlar' => 'telefon', 'планшет' => 'planshet', 'планшеты' => 'planshet', 'planshetlar' => 'planshet', 'айпад' => 'ipad', 'tablet' => 'planshet', 'кондиционер' => 'konditsioner', 'кондиционеры' => 'konditsioner', 'konditsionerlar' => 'konditsioner', 'kondisioner' => 'konditsioner', 'kondicioner' => 'konditsioner', 'сплит' => 'split', 'ноутбук' => 'noutbuk', 'ноутбуки' => 'noutbuk', 'noutbuklar' => 'noutbuk', 'макбук' => 'macbook', 'леново' => 'lenovo', 'асус' => 'asus', 'асер' => 'acer', 'наушники' => 'naushnik', 'наушник' => 'naushnik', 'quloqchinlar' => 'quloqchin', 'аирподс' => 'airpods', 'эйрподс' => 'airpods', 'бадс' => 'buds', 'стиральная' => 'stiralka', 'стиральные' => 'stiralka', 'стиралка' => 'stiralka', 'машина' => 'mashina', 'машинка' => 'mashina', 'холодильник' => 'xolodilnik', 'холодильники' => 'xolodilnik', 'holodilnik' => 'xolodilnik', 'muzlatgichlar' => 'muzlatgich', 'muzlatkich' => 'muzlatgich',
    ];
    private const CYR = ['а' => 'a', 'б' => 'b', 'в' => 'v', 'г' => 'g', 'д' => 'd', 'е' => 'e', 'ё' => 'e', 'ж' => 'j', 'з' => 'z', 'и' => 'i', 'й' => 'y', 'к' => 'k', 'л' => 'l', 'м' => 'm',
        'н' => 'n', 'о' => 'o', 'п' => 'p', 'р' => 'r', 'с' => 's', 'т' => 't', 'у' => 'u', 'ф' => 'f', 'х' => 'x', 'ц' => 's', 'ч' => 'ch', 'ш' => 'sh', 'щ' => 'sh', 'ъ' => '', 'ы' => 'i',
        'ь' => '', 'э' => 'e', 'ю' => 'yu', 'я' => 'ya', 'ў' => 'o', 'қ' => 'q', 'ғ' => 'g', 'ҳ' => 'h'];

    /** Lower case, Latin letters, digits split from letters: "Galaxy S25 256GB" and "галакси с25 256 гб" give the same words. */
    public static function norm(string $s): string
    {
        $s = mb_strtolower($s);
        $s = preg_replace('~[‘’ʻʼ`\']~u', '', $s);
        $s = preg_replace('~[^\p{L}\p{N}]+~u', ' ', $s);
        $s = ' ' . trim($s) . ' ';
        foreach (self::ALIASES as $from => $to) $s = str_replace(" $from ", $to === '' ? ' ' : " $to ", $s);
        $s = strtr($s, self::CYR);
        $s = preg_replace('~(?<=\d)(?=[a-z])|(?<=[a-z])(?=\d)~', ' ', $s);
        return trim(preg_replace('~\s+~', ' ', $s));
    }

    /** The text a product is found by. */
    public static function index(array $p, string $key): string
    {
        $kind = ['tv' => 'televizor tv', 'tablets' => 'planshet', 'ac' => 'konditsioner split', 'audio' => 'quloqchin naushnik', 'laptops' => 'noutbuk laptop', 'washer' => 'kir yuvish mashina stiralka', 'fridge' => 'muzlatgich xolodilnik', 'watch' => 'soat smart watch chasy', 'speaker' => 'kolonka', 'vacuum' => 'changyutgich pilesos', 'microwave' => 'mikroto lqinli pech mikrovolnovka', 'dishwasher' => 'idish yuvish mashina posudomoyka', 'stove' => 'gaz plita', 'heater' => 'isitgich obogrevatel', 'iron' => 'dazmol utyug', 'hairdryer' => 'fen', 'kettle' => 'choynak chaynik', 'blender' => 'blender', 'hob' => 'pishirish panel varochnaya', 'oven' => 'duxovka duhovka'][$p['kind'] ?? 'phones'] ?? 'telefon';
        $size = in_array($p['kind'] ?? 'phones', ['phones', 'tablets'], true) ? ((int) $p['rom'] >= 1024 ? ((int) $p['rom'] / 1024) . ' tb' : (int) $p['rom'] . ' gb') : (int) $p['rom'];
        return self::norm(implode(' ', [$p['brand'], $p['name'], $p['model'] ?? '', $size, str_replace('-', ' ', $key), $kind]));
    }

    /** @return string[] query words, at most 6 */
    public static function words(string $q): array
    {
        return array_slice(array_values(array_filter(explode(' ', self::norm(mb_substr($q, 0, 80))), 'strlen')), 0, 6);
    }

    /**
     * Best matches: every word must appear; whole-word matches, more stores and shorter names rank higher.
     * @return array<int, array{kind:string,key:string,name:string,brand:string,image:string,size:int,low:int,stores:int}>
     */
    public static function find(?PDO $pdo, array $cats, string $q, int $limit = 8): array
    {
        $words = self::words($q);
        if (!$words) return [];
        $rows = [];
        if ($pdo) {
            $sql = 'SELECT kind, pkey, name, brand, image, size, low, stores, search FROM products WHERE ' . implode(' AND ', array_fill(0, count($words), 'search LIKE ?')) . ' LIMIT 300';
            $st = $pdo->prepare($sql);
            $st->execute(array_map(fn($w) => "%$w%", $words));
            $rows = $st->fetchAll(PDO::FETCH_ASSOC);
            // A model united from two sections (W::unite) is shown once, with the united price and store count.
            foreach (class_exists('W', false) ? $rows : [] as $i => $r) {
                if (!($home = W::$moved[$r['pkey']] ?? null)) continue;
                if ($r['kind'] !== $home || !($p = $cats[$home]['products'][$r['pkey']] ?? null)) { unset($rows[$i]); continue; }
                $rows[$i]['low'] = (int) (Catalog::best($p)[1]['price'] ?? 0);
                $rows[$i]['stores'] = count($p['offers']);
            }
            $rows = array_values($rows);
        } else {
            foreach ($cats as $kind => $c) foreach ($c['products'] as $k => $p) {
                $s = self::index($p + ['kind' => $kind], (string) $k);
                foreach ($words as $w) if (!str_contains($s, $w)) continue 2;
                $rows[] = ['kind' => $kind, 'pkey' => (string) $k, 'name' => $p['name'], 'brand' => $p['brand'], 'image' => (string) ($p['image'] ?? ''), 'size' => (int) $p['rom'],
                    'low' => (int) (Catalog::best($p)[1]['price'] ?? 0), 'stores' => count($p['offers']), 'search' => $s];
            }
        }
        foreach ($rows as &$r) {
            $tokens = array_flip(explode(' ', $r['search']));
            $whole = count(array_filter($words, fn($w) => isset($tokens[$w])));
            $r['score'] = $whole * 10 + min((int) $r['stores'], 9) - mb_strlen($r['name']) / 8;
        }
        unset($r);
        usort($rows, fn($a, $b) => $b['score'] <=> $a['score'] ?: $a['low'] <=> $b['low']);
        return array_map(fn($r) => ['kind' => $r['kind'], 'key' => $r['pkey'], 'name' => $r['name'], 'brand' => $r['brand'], 'image' => $r['image'],
            'size' => (int) $r['size'], 'low' => (int) $r['low'], 'stores' => (int) $r['stores']], array_slice($rows, 0, $limit));
    }
}
