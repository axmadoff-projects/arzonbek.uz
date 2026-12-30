<?php
/**
 * Autoposts to the Telegram channel. Settings storage/tgchannel.json (admin page), what was sent storage/tgchannel_state.json.
 * Needs W::boot(). $send(method, params) -> Telegram's answer, so tests run without network.
 */
declare(strict_types=1);

require_once __DIR__ . '/Photo.php';

final class Channel
{
    public const TYPES = ['gap' => 'Один товар, разные цены', 'duel' => 'Дуэль двух моделей с опросом', 'top' => 'Бюджет: три лучших', 'drop' => 'Подешевело', 'quiz' => 'Угадай, где дешевле', 'week' => 'Итоги недели (по воскресеньям)'];
    public const STYLES = ['card' => 'Карточка синяя', 'light' => 'Карточка светлая', 'photo' => 'Фото и текст', 'text' => 'Только текст'];
    /** type => [in autoposts, time, second time, style] */
    private const POSTS = ['gap' => [true, '10:00', '', 'card'], 'duel' => [true, '14:00', '', 'card'], 'top' => [true, '19:00', '', 'card'], 'drop' => [true, '', '', 'card'], 'quiz' => [false, '12:00', '', 'card'], 'week' => [false, '18:00', '', 'card']];
    private const DEFAULTS = ['chat' => '@arzonbek_uz', 'enabled' => false, 'drops' => true];
    /** Sections and budgets the TOP-5 goes through in turn. */
    private const TOPS = [['phones', 3000000], ['tv', 5000000], ['phones', 5000000], ['washer', 5000000], ['laptops', 8000000], ['fridge', 6000000], ['phones', 2000000], ['ac', 6000000], ['vacuum', 2000000], ['audio', 1000000]];
    private const REPEAT_DAYS = 14;
    public static function settings(string $storage): array
    {
        $f = "$storage/tgchannel.json";
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        $d = is_array($d) ? $d : [];
        // Saved before the per-type form existed: its times are kept.
        if (!isset($d['posts']) && isset($d['slots'])) {
            foreach (self::POSTS as $type => $def) {
                $t = array_column(array_filter($d['slots'], fn($s) => $s[1] === $type), 0);
                $d['posts'][$type] = $type === 'drop' ? $def : [(bool) $t, $t[0] ?? $def[1], $t[1] ?? '', 'card'];
            }
        }
        $d['posts'] = ($d['posts'] ?? []) + self::POSTS;
        $d['slots'] = [];
        foreach ($d['posts'] as $type => [$on, $t1, $t2, $style]) if ($on && $type !== 'drop') foreach (array_unique([$t1, $t2]) as $t) if ($t !== '') $d['slots'][] = [$t, $type, $style];
        sort($d['slots']);
        return $d + self::DEFAULTS;
    }

    /** Cron and the admin button must not send or write the state at the same time. */
    public static function lock(string $storage)
    {
        $f = fopen("$storage/channel.lock", 'c');
        return $f && flock($f, LOCK_EX | LOCK_NB) ? $f : null;
    }

    /** A price gap that is believable: several stores, in stock, seen lately, and not so wide that it smells of a wrong match. */
    private static function honest(array $p): bool
    {
        [$lo, , $d] = W::spread($p);
        $best = W::best($p)[1];
        return $d > 0 && $d <= $lo * 0.35 && $best['avail'] && time() - (int) $best['seen'] < 2 * 86400;
    }

    /** Every model as key => product, all sections. */
    private static function all(): array
    {
        $out = [];
        foreach (W::$cats as $c) foreach ($c['products'] as $k => $p) $out[$k] = ['key' => (string) $k] + $p;
        return $out;
    }

    private static function title(array $p): string { return trim($p['name'] . ' ' . W::size($p)); }
    private static function link(string $key): string { return rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . W::item($key) . '?utm_source=telegram'; }
    private static function store(array $p): string { return W::store(W::best($p)[0])['name']; }

    private static function item(array $p): array
    {
        return ['key' => $p['key'], 'name' => self::title($p), 'price' => W::price(W::low($p)), 'store' => self::store($p), 'file' => Photo::good($p)['file'] ?? ''];
    }

    /** "10,6 mln so‘m" for big sums, the exact figure for small ones. */
    private static function money(int $n): string { return $n >= 1000000 ? W::mln($n) . W::t(' so‘m', ' сум') : W::price($n); }

    /** A button that leads to the shop itself, counted as coming from Telegram. */
    private static function shop(string $key, string $sid): string { return rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . (W::$lang === 'ru' ? '/ru' : '') . W::go($sid, $key) . '?src=tg'; }

    /** The first model of the list that has a photo fit for a post. */
    private static function shown(array $list): ?array
    {
        foreach ($list as $p) if (Photo::good($p)) return $p;
        return null;
    }

    /** Believable gaps of models not posted lately, the widest first. */
    private static function gaps(array $all, callable $new): array
    {
        $list = array_filter($all, fn($p) => self::honest($p) && $new($p));
        uasort($list, fn($a, $b) => W::spread($b)[2] <=> W::spread($a)[2]);
        return $list;
    }

    /** Picture links of the accepted photos: for bot users and as the preview. */
    private static function photos(array ...$ps): array { return array_values(array_filter(array_map(fn($p) => Photo::good($p)['url'] ?? null, $ps))); }
    private static function files(array ...$ps): array { return array_values(array_filter(array_map(fn($p) => Photo::good($p)['file'] ?? null, $ps))); }

    /** @return array{text:string,photos:string[],files:string[],rows:array,keys:string[],poll?:array}|null null when there is nothing worth posting, or no good photo for it */
    public static function compose(string $type, array $state, string $bot, ?string $key = null, int $old = 0, string $note = ''): ?array
    {
        $fresh = fn(string $k) => !isset($state['used'][$k]) || $state['used'][$k] < time() - self::REPEAT_DAYS * 86400;
        $alert = fn(array $p) => $bot !== '' ? [[['text' => W::t('🔔 Narx tushsa xabar ber', '🔔 Сообщить, если подешевеет'), 'url' => "$bot?start=p_" . Bot::id($p['key'])]]] : [];
        $rows = fn(array $p) => array_merge([[['text' => W::t('🛒 Narxlarni ko‘rish', '🛒 Смотреть цены'), 'url' => self::link($p['key'])]]], $alert($p));
        $shopRows = fn(array $p, string $sid) => array_merge([[['text' => W::t('🛒 Do‘konga o‘tish: ', '🛒 В магазин: ') . W::store($sid)['name'], 'url' => self::shop($p['key'], $sid)]], [['text' => W::t('📊 Hamma narxlar', '📊 Все цены'), 'url' => self::link($p['key'])]]], $alert($p));
        $post = fn(array $ps, array $data) => $data + ['photos' => self::photos(...$ps), 'files' => self::files(...$ps), 'keys' => array_column($ps, 'key'), 'kind' => $ps[0]['kind']];
        $all = self::all();
        // Another memory size of a model posted lately reads as the same post twice.
        $names = [];
        foreach (array_keys($state['used'] ?? []) as $k) if (!$fresh((string) $k) && isset($all[$k])) $names[$all[$k]['name']] = true;
        $new = fn(array $p) => $fresh($p['key']) && !isset($names[$p['name']]);
        $one = fn(string $kind) => W::$config['kinds'][$kind][W::$lang === 'ru' ? 'one_ru' : 'one_uz'] ?? W::t('mahsulot', 'товар');
        $dear = function (array $p): string {
            $hi = W::spread($p)[1];
            foreach ($p['offers'] as $s => $o) if ($o['price'] === $hi) return (string) $s;
            return '';
        };

        // One model picked in the admin: where it is cheapest today, what the others ask, and the admin's own words.
        if ($type === 'product') {
            if (!($p = $all[$key] ?? null) || !Photo::good($p)) return null;
            [$sid, $best] = W::best($p);
            $text = '💚 <b>' . e(self::title($p)) . W::t(': eng arzoni ', ': дешевле всего ') . e(self::money($best['price'])) . "</b>\n\n" . e(W::store($sid)['name']) . ': <b>' . W::price($best['price']) . '</b>';
            $others = array_diff_key(Catalog::offers($p), [$sid => 1]);
            if ($others) {
                $text .= "\n\n" . W::t('Boshqa do‘konlarda:', 'В других магазинах:');
                foreach ($others as $s => $o) $text .= "\n▫️ " . e(W::store($s)['name']) . ': ' . W::price($o['price']) . ($o['avail'] ? '' : ' (' . W::t('sotuvda yo‘q', 'нет в наличии') . ')');
            }
            if ($note !== '') $text .= "\n\n" . e($note);
            return $post([$p], ['text' => $text, 'rows' => $shopRows($p, $sid),
                'card' => ['label' => 'ENG ARZON NARX', 'items' => [self::item($p)], 'boxes' => array_map(fn($s, $o) => [W::store($s)['name'], W::price($o['price'])], array_keys($others), $others)]]);
        }

        if ($type === 'gap') {
            $list = self::gaps($all, $new);
            // Not the same section twice in a row.
            usort($list, fn($a, $b) => ($a['kind'] === ($state['kind'] ?? '')) <=> ($b['kind'] === ($state['kind'] ?? '')));
            if (!($p = self::shown($list))) return null;
            [$lo, $hi, $d] = W::spread($p);
            $sid = W::best($p)[0];
            $far = W::store($dear($p))['name'];
            $text = '<b>' . e(W::t('Bitta ' . $one($p['kind']) . '. Farqi ' . self::money($d) . '.', 'Один ' . $one($p['kind']) . '. Разница ' . self::money($d) . '.')) . "</b>\n" . e(self::title($p))
                . "\n\n🟢 <b>" . W::price($lo) . '</b> · ' . e(W::store($sid)['name']) . "\n🔴 <s>" . W::price($hi) . '</s> · ' . e($far)
                . "\n\n" . W::t('Ortiqcha to‘lamang: avval solishtiring 👇', 'Не переплачивайте: сначала сравните 👇');
            return $post([$p], ['text' => $text, 'rows' => $shopRows($p, $sid),
                'card' => ['label' => mb_strtoupper(self::money($d)) . ' TEJANG', 'items' => [self::item($p)], 'boxes' => [[$far . 'da', W::price($hi)], ['Tejaysiz', W::price($d)]]]]);
        }

        if ($type === 'drop') {
            if (!($p = $all[$key] ?? null) || !Photo::good($p)) return null;
            $lo = W::low($p);
            $sid = W::best($p)[0];
            $pct = $old > 0 ? (int) round(($old - $lo) / $old * 100) : 0;
            $text = "📉 <b>−$pct%: " . e(self::title($p)) . ' ' . W::t('arzonladi', 'подешевел') . "</b>\n\n" . W::t('Edi: ', 'Было: ') . '<s>' . W::price($old) . "</s>\n" . W::t('Endi: ', 'Стало: ') . '<b>' . W::price($lo) . "</b>\n"
                . W::t('Tejaysiz: ', 'Экономия: ') . '<b>' . W::price($old - $lo) . "</b>\n\n📍 " . e(W::store($sid)['name']);
            return $post([$p], ['text' => $text, 'rows' => $shopRows($p, $sid),
                'card' => ['label' => 'NARX TUSHDI  −' . $pct . '%', 'items' => [self::item($p)], 'boxes' => [['Edi', W::price($old)], ['Tejaysiz', W::price($old - $lo)]]]]);
        }

        if ($type === 'quiz') {
            if (!($p = self::shown(self::gaps($all, $new)))) return null;
            [$lo, , $d] = W::spread($p);
            $sid = W::best($p)[0];
            $options = [W::store($sid)['name'], W::store($dear($p))['name']];
            // The right answer is not always the first button.
            $correct = crc32($p['key']) % 2;
            if ($correct) $options = array_reverse($options);
            $ask = W::t('Qayerda arzonroq?', 'Где дешевле?');
            $text = '🤔 <b>' . e($ask) . "</b>\n\n" . e(self::title($p)) . '. ' . e(W::t('Do‘konlar orasida farq ' . self::money($d) . '.', 'Разница между магазинами ' . self::money($d) . '.'))
                . "\n\n" . W::t('Javobni ovoz bergach ko‘rasiz 👇', 'Ответ увидите после голосования 👇');
            // No buttons: a link to the model would give the answer away.
            return $post([$p], ['text' => $text, 'rows' => [],
                'poll' => ['question' => $ask . ' ' . mb_substr(self::title($p), 0, 200), 'options' => $options, 'correct' => $correct, 'explanation' => W::store($sid)['name'] . ': ' . W::price($lo)],
                'card' => ['label' => mb_strtoupper($ask), 'items' => [['price' => self::money($d) . W::t(' farq', ' разницы'), 'store' => ''] + self::item($p)]]]);
        }

        if ($type === 'week') {
            $gap = self::shown(self::gaps($all, fn() => true));
            $falls = []; $was = W::$kind;
            foreach (array_keys(W::$cats) as $kind) {
                W::useKind($kind);
                foreach (W::$cat['products'] as $k => $p) {
                    $c = W::change((string) $k);
                    // Over 35% in a week is a store's mistake more often than a sale.
                    if ($c && $c[2] < 0 && -$c[2] >= $c[0] * 0.05 && -$c[2] <= $c[0] * 0.35 && isset($all[$k]) && W::best($p)[1]['avail']) $falls[$k] = -$c[2];
                }
            }
            W::useKind($was);
            arsort($falls);
            $drop = self::shown(array_map(fn($k) => $all[$k], array_keys($falls)));
            if (!$gap) return null;
            $line = fn(array $p, string $sum) => '<a href="' . e(self::link($p['key'])) . '">' . e(self::title($p)) . '</a>: <b>' . $sum . '</b>';
            $text = '🗓 <b>' . W::t('Hafta yakuni', 'Итоги недели') . '</b>';
            if ($drop) $text .= "\n\n📉 " . W::t('Eng katta arzonlash', 'Сильнее всего подешевело') . "\n" . $line($drop, '−' . e(self::money($falls[$drop['key']])));
            $text .= "\n\n💰 " . W::t('Eng katta farq', 'Самая большая разница') . "\n" . $line($gap, e(self::money(W::spread($gap)[2])))
                . "\n\n" . W::t('Kerakli modelni botdan qidiring 🔎', 'Нужную модель ищите в боте 🔎');
            $face = $drop ?: $gap;
            return ['keys' => []] + $post([$face], ['text' => $text, 'rows' => $bot !== '' ? [[['text' => W::t('🤖 Botda qidirish', '🤖 Искать в боте'), 'url' => $bot]]] : [],
                'card' => ['label' => 'HAFTA YAKUNI', 'items' => [self::item($face)]]]);
        }

        if ($type === 'duel') {
            $kinds = ['phones', 'tv', 'laptops', 'tablets', 'watch', 'audio'];
            foreach (array_keys($kinds) as $i) {
                $kind = $kinds[(($state['duel'] ?? 0) + $i) % count($kinds)];
                $list = array_values(array_filter($all, fn($p) => $p['kind'] === $kind && self::honest($p) && $new($p)));
                usort($list, fn($a, $b) => [count($b['offers']), W::low($b)] <=> [count($a['offers']), W::low($a)]);
                foreach ($list as $a) foreach ($list as $b) {
                    // Two brands at about the same price: a choice a buyer really makes.
                    if ($a['brand'] === $b['brand'] || abs(W::low($a) - W::low($b)) > W::low($a) * 0.1 || !Photo::good($a) || !Photo::good($b)) continue;
                    $ask = self::title($a) . W::t(' yoki ', ' или ') . self::title($b) . '?';
                    $text = '⚔️ <b>' . e($ask) . '</b>';
                    foreach ([['1️⃣', $a], ['2️⃣', $b]] as [$n, $p]) {
                        $text .= "\n\n$n <b><a href=\"" . e(self::link($p['key'])) . '">' . e(self::title($p)) . "</a></b>\n💰 " . W::price(W::low($p)) . ' · ' . e(self::store($p));
                        if ($specs = array_column(array_slice(W::specs($p), 0, 3), 1)) $text .= "\n" . e(implode(' · ', $specs));
                    }
                    $text .= "\n\n" . W::t('Siz qaysi birini olasiz? 👇', 'Что выберете вы? 👇');
                    return $post([$a, $b], ['text' => $text, 'rows' => $rows($a),
                        'card' => ['label' => 'QAYSI BIRINI OLASIZ?', 'items' => [self::item($a), self::item($b)]],
                        'poll' => ['question' => mb_substr($ask, 0, 300), 'options' => [mb_substr(self::title($a), 0, 100), mb_substr(self::title($b), 0, 100)]]]);
                }
            }
            return null;
        }

        if ($type === 'top') {
            foreach (array_keys(self::TOPS) as $i) {
                [$kind, $max] = self::TOPS[(($state['top'] ?? 0) + $i) % count(self::TOPS)];
                $list = array_filter($all, fn($p) => $p['kind'] === $kind && count($p['offers']) > 1 && W::best($p)[1]['avail'] && W::low($p) <= $max && W::low($p) >= $max * 0.4);
                if (count($list) < 3) continue;
                // Sold in the most stores first: what people actually buy.
                uasort($list, fn($a, $b) => [count($b['offers']), W::low($b)] <=> [count($a['offers']), W::low($a)]);
                $three = [];
                foreach ($list as $p) if (Photo::good($p) && !isset($three[$p['name']])) { $three[$p['name']] = $p; if (count($three) === 3) break; }
                if (count($three) < 3) continue;
                $three = array_values($three);
                $name = mb_strtolower(W::sections()[$kind]['name'] ?? $kind);
                $head = W::t(self::money($max) . 'gacha qaysi ' . $one($kind) . '?', 'Какой ' . $one($kind) . ' взять до ' . self::money($max) . '?');
                $text = '💸 <b>' . e($head) . '</b>';
                foreach ($three as $n => $p) $text .= "\n\n" . ['🥇', '🥈', '🥉'][$n] . ' <a href="' . e(self::link($p['key'])) . '">' . e(self::title($p)) . "</a>\n<b>" . W::price(W::low($p)) . '</b> · ' . e(self::store($p));
                $text .= "\n\n" . W::t('Qolganlari saytda 👇', 'Остальные на сайте 👇');
                $all_of = rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . W::url(W::$config['kinds'][$kind]['list']) . "?price=0-$max&utm_source=telegram";
                return ['keys' => []] + $post($three, ['text' => $text, 'rows' => [[['text' => W::t('📋 Hammasini ko‘rish', '📋 Смотреть все'), 'url' => $all_of]]],
                    'card' => ['label' => mb_strtoupper(W::mln($max) . ' so‘mgacha · ' . $name), 'items' => array_map(fn($p) => self::item($p), $three)], 'top' => (($state['top'] ?? 0) + $i + 1) % count(self::TOPS)]);
            }
        }
        return null;
    }

    /**
     * Sends a sample of each type to the channel to see how it looks, in the chosen style or in all of them.
     * The models shown count as used, so the schedule does not repeat them. Drops are not sampled: a made-up "cheaper" must never reach the channel.
     * @return string '' when all went, else the first refusal
     */
    public static function demo(array $set, array &$state, string $bot, callable $send, bool $allStyles, int $pause = 1): string
    {
        W::$lang = 'uz';
        $first = '';
        $shown = [];
        foreach (['gap', 'duel', 'top', 'quiz', 'week'] as $type) {
            if (!($post = self::compose($type, $state, $bot))) continue;
            $shown = array_merge($shown, $post['keys']);
            foreach ($allStyles ? array_keys(self::STYLES) : [$set['posts'][$type][3] ?? 'card'] as $style) {
                $ids = [];
                $first = $first ?: self::publish($post, $set['chat'], $send, $style, $ids);
                $state['demo'] = array_merge($state['demo'] ?? [], $ids);
                sleep($pause); // Telegram slows a bot that floods a channel
            }
        }
        foreach ($shown as $k) $state['used'][$k] = time();
        return $first;
    }

    /** Removes the samples from the channel. */
    public static function clearDemo(array $set, array &$state, callable $send): void
    {
        foreach ($state['demo'] ?? [] as $id) $send('deleteMessage', ['chat_id' => $set['chat'], 'message_id' => $id]);
        unset($state['demo']);
    }

    /** @return string '' when sent, else Telegram's words; $ids gets the message ids */
    public static function publish(array $post, string $chat, callable $send, string $style = 'photo', array &$ids = []): string
    {
        $send = function (string $m, array $p) use ($send, &$ids) {
            $r = $send($m, $p);
            if (($r['ok'] ?? false) && is_array($r['result'] ?? null)) foreach (isset($r['result']['message_id']) ? [$r['result']] : $r['result'] as $x) if (isset($x['message_id'])) $ids[] = (int) $x['message_id'];
            return $r;
        };
        // In a channel (not in a private chat) every post ends with the way to subscribe, for those who get it forwarded.
        if (str_starts_with($chat, '@')) $post['text'] .= "\n\n📢 <b>$chat</b> · obuna bo‘ling";
        $base = ['chat_id' => $chat, 'parse_mode' => 'HTML'];
        $markup = $post['rows'] ? ['reply_markup' => ['inline_keyboard' => $post['rows']]] : [];
        $r = ['ok' => false];
        $short = mb_strlen(strip_tags($post['text'])) <= 1024;
        // The "photo" style has one picture: two or three models are drawn together instead.
        if ($style === 'photo' && count($post['photos']) > 1) $style = 'light';
        if (($style === 'card' || $style === 'light') && $short && isset($post['card'])) {
            require_once __DIR__ . '/Card.php';
            if (($jpg = Card::render($post['card'], $style)) !== null) {
                $file = tempnam(sys_get_temp_dir(), 'card');
                file_put_contents($file, $jpg);
                $r = $send('sendPhoto', $base + ['photo' => new CURLFile($file, 'image/jpeg', 'post.jpg'), 'caption' => $post['text']] + $markup);
                unlink($file);
            }
        }
        // Without a drawing (the "photo" style, or a server that cannot draw) the accepted photo goes itself.
        if (!($r['ok'] ?? false) && $style !== 'text' && !empty($post['photos'])) {
            $files = $post['files'] ?? [];
            if ($short) $r = $send('sendPhoto', $base + ['photo' => $files ? new CURLFile($files[0], 'image/jpeg', 'post.jpg') : $post['photos'][0], 'caption' => $post['text']] + $markup);
        }
        // A post with a picture never goes out as bare words: only the "text" style, or a post that has none.
        if (!($r['ok'] ?? false) && ($style === 'text' || !isset($post['card']))) $r = $send('sendMessage', $base + ['text' => $post['text'], 'link_preview_options' => ['is_disabled' => true]] + (isset($post['poll']) ? [] : $markup));
        if (($r['ok'] ?? false) && isset($post['poll'])) {
            $q = $post['poll'];
            $send('sendPoll', ['chat_id' => $chat, 'question' => $q['question'], 'options' => array_map(fn($o) => ['text' => $o], $q['options'])]
                + (isset($q['correct']) ? ['type' => 'quiz', 'correct_option_id' => $q['correct'], 'explanation' => mb_substr($q['explanation'], 0, 200)] : []));
        }
        return ($r['ok'] ?? false) ? '' : (string) ($r['description'] ?? 'error');
    }

    /** Composes, sends and remembers one post. @return string '' when sent, 'empty' or Telegram's words */
    public static function post(string $type, array $set, array &$state, string $bot, callable $send, ?string $key = null, int $old = 0, string $note = '', string $style = 'photo'): string
    {
        W::$lang = 'uz'; // the channel is Uzbek only
        $post = self::compose($type, $state, $bot, $key, $old, $note);
        if (!$post) return 'empty';
        $err = self::publish($post, $set['chat'], $send, $style);
        if ($err === '') {
            foreach ($post['keys'] as $k) $state['used'][$k] = time();
            $state['used'] = array_filter($state['used'] ?? [], fn($t) => $t > time() - self::REPEAT_DAYS * 86400);
            $state['kind'] = $post['kind'];
            if (isset($post['top'])) $state['top'] = $post['top'];
            if ($type === 'duel') $state['duel'] = ($state['duel'] ?? 0) + 1;
        }
        $state['log'] = array_slice(array_merge([['at' => time(), 'type' => $type, 'text' => mb_substr(strip_tags($post['text']), 0, 160), 'error' => $err]], $state['log'] ?? []), 0, 30);
        return $err;
    }

    /**
     * The biggest real drop since the last look: the same store, the same model, 5% or more, and now the lowest price.
     * @return array{string,int}|null [key, old price]; the snapshot in $state is renewed
     */
    public static function drop(array &$state): ?array
    {
        $snap = [];
        $found = null; $best = 0;
        foreach (self::all() as $k => $p) {
            [$sid, $o] = W::best($p);
            foreach ($p['offers'] as $s => $x) $snap["$k|$s"] = $x['price'];
            $was = $state['snap']["$k|$sid"] ?? 0;
            $d = $was - $o['price'];
            if ($o['avail'] && $d >= 100000 && $d >= $was * 0.05 && $d <= $was * 0.35 && $d > $best && !isset($state['used'][$k])) [$found, $best] = [[(string) $k, (int) $was], $d];
        }
        $state['snap'] = $snap;
        return $found;
    }

    /** Called every few minutes: sends what is due now. @return string[] what was done */
    public static function run(array $set, array &$state, string $bot, callable $send, DateTimeImmutable $now): array
    {
        $done = [];
        $today = $now->format('Y-m-d');
        foreach ($set['slots'] as $slot) {
            [$time, $type] = $slot;
            if (!preg_match('~^\d\d:\d\d$~', (string) $time) || !isset(self::TYPES[$type]) || ($type === 'week' && $now->format('N') !== '7')) continue;
            $late = $now->getTimestamp() - (new DateTimeImmutable("$today $time", $now->getTimezone()))->getTimestamp();
            // Up to an hour late is still today's post; older is skipped, so switching on never floods the channel.
            if ($late < 0 || $late > 3600 || isset($state['sent']["$today $time $type"])) continue;
            $state['sent'] = array_slice(($state['sent'] ?? []) + ["$today $time $type" => time()], -40, null, true);
            $done[] = "$type: " . (self::post($type, $set, $state, $bot, $send, null, 0, '', $slot[2] ?? 'photo') ?: 'ok');
        }
        // Drops: at most one a day, only in the daytime.
        $hour = (int) $now->format('G');
        if ($set['drops'] && $hour >= 9 && $hour < 22 && ($state['drop_day'] ?? '') !== $today && ($d = self::drop($state))) {
            $state['drop_day'] = $today;
            $done[] = 'drop: ' . (self::post('drop', $set, $state, $bot, $send, $d[0], $d[1], '', $set['posts']['drop'][3] ?? 'photo') ?: 'ok');
        }
        return $done;
    }
}
