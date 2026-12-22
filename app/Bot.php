<?php
/**
 * The Telegram bot: search, catalog, a model card with every store's price, and price-drop subscriptions.
 * Settings in storage/tgbot.json {token, username, secret, enabled}, written only by the admin page.
 * Needs W::boot() and the database (Db). All Telegram calls go through $send, so tests run without network.
 */
declare(strict_types=1);

final class Bot
{
    private const PER_PAGE = 8;
    private const MAX_SUBS = 50;
    private const MIN_DROP = 10000; // so'm: smaller moves are not worth a message

    /** @param callable(string,array):array $send method, params -> Telegram's answer */
    private bool $isNew = false;

    public function __construct(private PDO $db, private $send)
    {
    }

    public static function settings(string $storage): array
    {
        $f = "$storage/tgbot.json";
        $d = is_file($f) ? json_decode((string) file_get_contents($f), true) : null;
        return (is_array($d) ? $d : []) + ['token' => '', 'username' => '', 'secret' => '', 'enabled' => false];
    }

    public static function api(string $token, string $method, array $params = []): array
    {
        $ch = curl_init("https://api.telegram.org/bot$token/$method");
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => json_encode($params ?: new stdClass()), CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 8, CURLOPT_HTTPHEADER => ['Content-Type: application/json']]);
        $r = json_decode((string) curl_exec($ch), true);
        return is_array($r) ? $r : ['ok' => false, 'description' => 'no answer'];
    }

    /** Short id of a model: Telegram limits button data and start parameters to 64 bytes. */
    /** Address of the Mini App. */
    public static function appUrl(string $lang, array $q = []): string
    {
        return rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . '/tg/?' . http_build_query(['lang' => $lang] + $q);
    }

    /** Everything Telegram must know about the bot: webhook, commands, description, the menu button that opens the app. */
    public static function setup(string $token, string $siteUrl, string $secret): array
    {
        $url = rtrim($siteUrl, '/');
        $r = self::api($token, 'setWebhook', ['url' => "$url/api/tg.php", 'secret_token' => $secret, 'allowed_updates' => ['message', 'callback_query']]);
        if (empty($r['ok'])) return $r;
        $texts = [
            '' => [['Boshlash', 'Katalog', 'Kuzatayotganlarim'], "Qimmatga olmang! 🤝\nBir xil tovar do‘konlarda turli narxda turadi, farq ba’zan millionlab so‘m.\n\n🔍 Model nomi yoki havolani yuboring, eng arzonini topaman\n🔥 Eng foydali takliflarni ko‘rsataman\n🔔 Narx tushsa, darhol xabar beraman\n\nBepul, ro‘yxatdan o‘tishsiz. Boshlash tugmasini bosing 👇", 'Eng arzon narxni topaman va narx tushsa xabar beraman. Bepul.'],
            'ru' => [['Начало', 'Каталог', 'Мои подписки'], "Не переплачивайте! 🤝\nОдин и тот же товар в магазинах стоит по-разному, разница бывает в миллионы сумов.\n\n🔍 Пришлите модель или ссылку, найду где дешевле\n🔥 Покажу самые выгодные предложения\n🔔 Сообщу, когда цена упадёт\n\nБесплатно и без регистрации. Нажмите «Начать» 👇", 'Найду, где дешевле, и сообщу, когда цена упадёт. Бесплатно.'],
        ];
        foreach ($texts as $lc => [$c, $long, $short]) {
            self::api($token, 'setMyCommands', ['language_code' => $lc, 'commands' => [['command' => 'start', 'description' => $c[0]], ['command' => 'catalog', 'description' => $c[1]], ['command' => 'my', 'description' => $c[2]]]]);
            self::api($token, 'setMyDescription', ['language_code' => $lc, 'description' => $long]);
            self::api($token, 'setMyShortDescription', ['language_code' => $lc, 'short_description' => $short]);
        }
        return self::api($token, 'setChatMenuButton', ['menu_button' => ['type' => 'web_app', 'text' => 'Arzonbek', 'web_app' => ['url' => "$url/tg/"]]]);
    }

    public static function id(string $key): string { return substr(md5($key), 0, 12); }

    private static function keyOf(string $id): ?string
    {
        foreach (W::$cats as $c) foreach ($c['products'] as $k => $_) if (self::id((string) $k) === $id) return (string) $k;
        return null;
    }

    /** The cheapest price a buyer can get now; 0 when the model is out of stock everywhere. */
    private static function price(array $p): int
    {
        $b = W::best($p)[1];
        return $b['avail'] ? (int) $b['price'] : 0;
    }

    private static function title(array $p): string { return trim($p['name'] . ' ' . W::size($p)); }
    private static function btn(string $text, string $data, string $style = ''): array { return ['text' => $text, 'callback_data' => $data] + ($style ? ['style' => $style] : []); }
    private function app(string $text, array $q = [], string $style = 'primary'): array { return ['text' => $text, 'web_app' => ['url' => self::appUrl(W::$lang, $q)]] + ($style ? ['style' => $style] : []); }

    /** Sends; if Telegram refuses the message with coloured buttons, sends it again with plain ones. */
    private function post(string $method, array $params): array
    {
        $r = ($this->send)($method, $params);
        if (($r['ok'] ?? false) || ($r['error_code'] ?? 0) !== 400 || !isset($params['reply_markup'])) return $r;
        foreach ($params['reply_markup']['inline_keyboard'] as &$row) foreach ($row as &$b) unset($b['style']);
        return ($this->send)($method, $params);
    }

    private function say(int $chat, string $text, array $rows = []): array
    {
        return $this->post('sendMessage', ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]]
            + ($rows ? ['reply_markup' => ['inline_keyboard' => $rows]] : []));
    }

    private function q(string $sql, array $args = []): PDOStatement
    {
        $st = $this->db->prepare($sql);
        $st->execute($args);
        return $st;
    }

    private function user(int $chat, string $code): array
    {
        $u = $this->q('SELECT lang, wait FROM tg_users WHERE chat = ?', [$chat])->fetch(PDO::FETCH_ASSOC);
        if ($u) return $u;
        $this->isNew = true;
        $u = ['lang' => str_starts_with($code, 'ru') ? 'ru' : 'uz', 'wait' => ''];
        $this->q('INSERT INTO tg_users (chat, lang, wait, ts) VALUES (?,?,?,?)', [$chat, $u['lang'], '', time()]);
        return $u;
    }

    public function handle(array $up): void
    {
        $cb = $up['callback_query'] ?? null;
        $msg = $cb['message'] ?? $up['message'] ?? null;
        // Private chats only: the bot does not talk in groups.
        if (!$msg || ($msg['chat']['type'] ?? '') !== 'private') return;
        $chat = (int) $msg['chat']['id'];
        $this->isNew = false;
        $u = $this->user($chat, (string) (($cb['from'] ?? $msg['from'] ?? [])['language_code'] ?? ''));
        W::$lang = $u['lang'];
        if ($u['wait'] !== '') $this->q('UPDATE tg_users SET wait = ? WHERE chat = ?', ['', $chat]);
        if ($cb) {
            ($this->send)('answerCallbackQuery', ['callback_query_id' => $cb['id']]);
            $this->button($chat, (string) ($cb['data'] ?? ''));
            return;
        }
        $text = trim((string) ($msg['text'] ?? ''));
        if (preg_match('~^/start(?:\s+p_([a-f0-9]{12}))?~', $text, $m)) {
            if (isset($m[1])) $this->card($chat, $m[1]);
            else $this->isNew ? $this->chooseLang($chat) : $this->menu($chat);
            return;
        }
        if (preg_match('~https?://\S+~i', $text, $m)) { $this->link($chat, $m[0]); return; }
        if ($text === '/catalog') { $this->sections($chat); return; }
        if ($text === '/my') { $this->mine($chat); return; }
        if ($text === '' || $text[0] === '/') { $this->menu($chat); return; }
        $sum = preg_replace('~[^\d]~', '', $text);
        if ($u['wait'] !== '' && $sum !== '' && preg_match('~^[\d\s.,]+(so.?m|сум)?$~iu', $text)) { $this->target($chat, $u['wait'], (int) $sum); return; }
        $this->search($chat, $text);
    }

    private function button(int $chat, string $data): void
    {
        [$a, $x, $y, $z] = explode(':', $data, 4) + [1 => '', 2 => '', 3 => ''];
        match ($a) {
            'p' => $this->card($chat, $x),
            's' => $this->subscribe($chat, $x),
            't' => $this->askTarget($chat, $x),
            'u' => $this->unsubscribe($chat, $x),
            'my' => $this->mine($chat),
            'cat' => $this->sections($chat),
            'k' => $this->brands($chat, $x),
            'b' => $this->models($chat, $x, $y, (int) $z),
            'lang' => $this->lang($chat, $x),
            default => $this->menu($chat),
        };
    }

    private function chooseLang(int $chat): void
    {
        $this->say($chat, "🇺🇿 <b>Arzonbek’ka xush kelibsiz!</b> 👋\nDo‘konlardagi texnika narxlarini solishtiramiz.\n\n🇷🇺 <b>Добро пожаловать в Arzonbek!</b> 👋\nСравниваем цены на технику в магазинах.",
            [[self::btn('🇺🇿 O‘zbekcha', 'lang:uz')], [self::btn('🇷🇺 Русский', 'lang:ru')]]);
    }

    private function menu(int $chat): void
    {
        $text = W::t("<b>Men Arzonbek!</b> 👋\n\n" . W::liveStores() . " ta do‘kondagi narxlarni solishtirib, eng arzonini topaman. Narx tushsa xabar beraman.\n\nModel nomini yozing, masalan <i>iPhone 17 256</i>, yoki do‘kon havolasini yuboring.",
            "<b>Я Arzonbek!</b> 👋\n\nСравниваю цены в магазинах (" . W::liveStores() . ") и нахожу самую низкую. Когда цена упадёт, сообщу.\n\nНапишите модель, например <i>iPhone 17 256</i>, или пришлите ссылку из магазина.");
        $rows = [
            [$this->app(W::t('🚀 Arzonbek’ni ochish', '🚀 Открыть Arzonbek'))],
            [$this->app(W::t('🔥 Eng foydali narxlar', '🔥 Самые выгодные цены'), ['tab' => 'deals'], 'success')],
            [self::btn(W::t('🗂 Katalog', '🗂 Каталог'), 'cat'), self::btn(W::t('🔔 Kuzatuvlarim', '🔔 Мои подписки'), 'my')],
            [self::btn(W::$lang === 'uz' ? '🇷🇺 Русский' : '🇺🇿 O‘zbekcha', 'lang:' . (W::$lang === 'uz' ? 'ru' : 'uz'))],
        ];
        $r = $this->post('sendPhoto', ['chat_id' => $chat, 'photo' => rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . '/assets/tg-banner.png?v=' . filemtime(__DIR__ . '/../assets/tg-banner.png'), 'caption' => $text, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $rows]]);
        if (!($r['ok'] ?? false)) $this->say($chat, $text, $rows);
    }

    private function lang(int $chat, string $lang): void
    {
        W::$lang = $lang === 'ru' ? 'ru' : 'uz';
        $this->q('UPDATE tg_users SET lang = ? WHERE chat = ?', [W::$lang, $chat]);
        $this->menu($chat);
    }

    /** A pasted store link: find the model that has this offer. */
    private function link(int $chat, string $url): void
    {
        $norm = fn(string $u) => preg_replace('~^https?://(www\.)?|/(ru|uz)(?=/)|[?#].*$|/+$~i', '', $u);
        $want = $norm($url);
        foreach (W::$cats as $c) foreach ($c['products'] as $k => $p) foreach ($p['offers'] as $o) {
            if ($norm((string) $o['url']) === $want) { $this->card($chat, self::id((string) $k)); return; }
        }
        $this->say($chat, W::t('Bu havoladagi tovarni topmadim. Model nomini yozib ko‘ring.', 'Товар по этой ссылке не нашёл. Напишите название модели.'), [[$this->app(W::t('🔍 Qidirish', '🔍 Поиск'), ['tab' => 'catalog'])]]);
    }

    private function search(int $chat, string $text): void
    {
        $rows = [];
        foreach (Search::find($this->db, W::$cats, $text, self::PER_PAGE) as $r) {
            if (!($p = W::product($r['key']))) continue;
            $rows[] = [self::btn(self::title($p) . ' · ' . W::mln(W::low($p)), 'p:' . self::id($r['key']))];
        }
        $rows
            ? $this->say($chat, W::t('Topdim. Modelni tanlang:', 'Нашёл. Выберите модель:'), $rows)
            : $this->say($chat, W::t('Bunday model topilmadi. Nomini boshqacha yozib ko‘ring.', 'Такой модели не нашёл. Попробуйте написать иначе.'), [[self::btn(W::t('Katalog', 'Каталог'), 'cat')]]);
    }

    private function sections(int $chat): void
    {
        $btns = [];
        foreach (W::sections() as $kind => $s) $btns[] = self::btn($s['name'], "k:$kind");
        $this->say($chat, W::t('Bo‘limni tanlang:', 'Выберите раздел:'), array_chunk($btns, 2));
    }

    private function brands(int $chat, string $kind): void
    {
        $s = W::sections()[$kind] ?? null;
        if (!$s) { $this->sections($chat); return; }
        arsort($s['brands']);
        $btns = [];
        foreach (array_slice($s['brands'], 0, 15, true) as $b => $n) $btns[] = self::btn("$b ($n)", "b:$kind:" . W::slug((string) $b) . ':0');
        $rows = array_chunk($btns, 3);
        $rows[] = [self::btn(W::t('Hammasi', 'Все модели'), "b:$kind::0"), self::btn(W::t('Bo‘limlar', 'Разделы'), 'cat')];
        $this->say($chat, '<b>' . e($s['name']) . '</b>. ' . W::t('Brendni tanlang:', 'Выберите бренд:'), $rows);
    }

    private function models(int $chat, string $kind, string $brand, int $page): void
    {
        if (!isset(W::$cats[$kind])) { $this->sections($chat); return; }
        $list = array_filter(W::$cats[$kind]['products'], fn($p) => $brand === '' || W::slug($p['brand']) === $brand);
        // Models that can be compared first, the biggest price gap on top: the same order as the site's lists.
        uasort($list, fn($a, $b) => [count($a['offers']) < 2, -W::spread($a)[2], W::low($a)] <=> [count($b['offers']) < 2, -W::spread($b)[2], W::low($b)]);
        $rows = [];
        foreach (array_slice($list, $page * self::PER_PAGE, self::PER_PAGE, true) as $k => $p) $rows[] = [self::btn(self::title($p) . ' · ' . W::mln(W::low($p)), 'p:' . self::id((string) $k))];
        $nav = [];
        if ($page > 0) $nav[] = self::btn('←', "b:$kind:$brand:" . ($page - 1));
        $nav[] = self::btn(W::t('Brendlar', 'Бренды'), "k:$kind");
        if (($page + 1) * self::PER_PAGE < count($list)) $nav[] = self::btn('→', "b:$kind:$brand:" . ($page + 1));
        $rows[] = $nav;
        $this->say($chat, W::t('Modelni tanlang:', 'Выберите модель:'), $rows);
    }

    private function card(int $chat, string $id): void
    {
        $key = self::keyOf($id);
        if ($key === null) { $this->say($chat, W::t('Bu model endi yo‘q.', 'Этой модели больше нет.')); return; }
        $p = W::product($key);
        [$bsid, $best] = W::best($p);
        $save = W::spread($p)[2];
        $text = '<b>' . e(self::title($p)) . "</b>\n\n💚 <b>" . W::price($best['price']) . '</b> · ' . e(W::store($bsid)['name'])
            . ($save ? "\n" . W::t('Eng qimmatidan ' . W::price($save) . ' arzon', 'Дешевле самой дорогой на ' . W::price($save)) : '') . "\n";
        foreach (Catalog::offers($p) as $sid => $o) {
            $text .= "\n" . ($sid === $bsid ? '✅ ' : '▫️ ') . e(W::store($sid)['name']) . ': <b>' . W::price($o['price']) . '</b>' . ($o['avail'] ? '' : ' (' . W::t('sotuvda yo‘q', 'нет в наличии') . ')');
        }
        $text .= "\n\n<i>" . W::t('Narx ' . W::ago((int) $best['seen']) . ' tekshirilgan.', 'Цена проверена ' . W::ago((int) $best['seen']) . '.') . '</i>';
        $site = rtrim(W::$config['site_url'] ?? 'https://arzonbek.uz', '/') . (W::$lang === 'ru' ? '/ru' : '');
        $rows = [[['text' => W::t('🛒 Do‘konga: ', '🛒 В магазин: ') . W::store($bsid)['name'] . ' ↗', 'url' => $site . W::go($bsid, $key), 'style' => 'success']]];
        $sub = $this->q('SELECT 1 FROM tg_subs WHERE chat = ? AND pkey = ?', [$chat, $key])->fetchColumn();
        $rows[] = [$sub ? self::btn(W::t('🔕 To‘xtatish', '🔕 Не следить'), "u:$id", 'danger') : self::btn(W::t('🔔 Kuzatish', '🔔 Следить'), "s:$id", 'primary'),
            self::btn(W::t('🎯 O‘z narxim', '🎯 Своя цена'), "t:$id")];
        $rows[] = [$this->app(W::t('📊 Hamma do‘konlar va xususiyatlar', '📊 Все магазины и характеристики'), ['p' => $key], '')];
        // With the store's photo when Telegram can fetch it, otherwise as plain text.
        $photo = (string) ($p['image'] ?? '');
        if (str_starts_with($photo, 'https://')) {
            $r = $this->post('sendPhoto', ['chat_id' => $chat, 'photo' => $photo, 'caption' => $text, 'parse_mode' => 'HTML', 'reply_markup' => ['inline_keyboard' => $rows]]);
            if ($r['ok'] ?? false) return;
        }
        $this->say($chat, $text, $rows);
    }

    /**
     * Follow a model: any drop, or a price of $target and below.
     * @return string '' when saved, else why not: gone, limit, target (not below today's price)
     */
    public function watch(int $chat, string $key, int $target = 0, string $lang = 'uz'): string
    {
        if (!($p = W::product($key))) return 'gone';
        if ($target && ($target < 10000 || $target >= W::low($p))) return 'target';
        $had = $this->q('SELECT 1 FROM tg_subs WHERE chat = ? AND pkey = ?', [$chat, $key])->fetchColumn();
        if (!$had && (int) $this->q('SELECT COUNT(*) FROM tg_subs WHERE chat = ?', [$chat])->fetchColumn() >= self::MAX_SUBS) return 'limit';
        $this->user($chat, $lang); // someone who came through the app only still gets alerts
        $this->q('REPLACE INTO tg_subs (chat, pkey, base, target, ts) VALUES (?,?,?,?,?)', [$chat, $key, self::price($p) ?: W::low($p), $target, time()]);
        return '';
    }

    public function unwatch(int $chat, string $key): void
    {
        $this->q('DELETE FROM tg_subs WHERE chat = ? AND pkey = ?', [$chat, $key]);
    }

    /** What the person follows, newest first; progress = how far the price has come from the start to the wanted one, in percent. */
    public function watched(int $chat): array
    {
        $out = [];
        foreach ($this->q('SELECT pkey, base, target FROM tg_subs WHERE chat = ? ORDER BY ts DESC', [$chat])->fetchAll(PDO::FETCH_ASSOC) as $s) {
            if (!($p = W::product($s['pkey']))) continue;
            $now = W::low($p);
            $gap = $s['base'] - $s['target'];
            $out[] = ['key' => $s['pkey'], 'name' => self::title($p), 'image' => W::src(['key' => $s['pkey']] + $p), 'ph' => W::ph($p), 'price' => $now, 'base' => (int) $s['base'], 'target' => (int) $s['target'],
                'progress' => $s['target'] && $gap > 0 ? max(0, min(100, (int) round(($s['base'] - $now) / $gap * 100))) : 0];
        }
        return $out;
    }

    private function subscribe(int $chat, string $id, int $target = 0): void
    {
        $key = self::keyOf($id);
        if ($key === null) return;
        $p = W::product($key);
        if ($this->watch($chat, $key, $target) === 'limit') {
            $this->say($chat, W::t('Ko‘pi bilan ' . self::MAX_SUBS . ' ta model kuzatiladi.', 'Можно следить не более чем за ' . self::MAX_SUBS . ' моделями.'));
            return;
        }
        $this->say($chat, '<b>' . e(self::title($p)) . '</b>: ' . ($target
            ? W::t('narx ' . W::price($target) . ' yoki undan past bo‘lsa yozaman.', 'напишу, когда цена будет ' . W::price($target) . ' или ниже.')
            : W::t('narx tushsa yozaman. Hozir: ' . W::price(W::low($p)) . '.', 'напишу, если подешевеет. Сейчас: ' . W::price(W::low($p)) . '.')),
            [[$this->app(W::t('Kuzatayotganlarim', 'Мои подписки'), ['tab' => 'watch'])]]);
    }

    private function askTarget(int $chat, string $id): void
    {
        $key = self::keyOf($id);
        if ($key === null) return;
        $this->q('UPDATE tg_users SET wait = ? WHERE chat = ?', [$id, $chat]);
        $this->say($chat, W::t('Qaysi narxdan boshlab xabar beray? Sonni yozing, masalan <i>' . W::num((int) (round(W::low(W::product($key)) * 0.9 / 10000) * 10000)) . '</i>.',
            'С какой цены сообщить? Напишите число, например <i>' . W::num((int) (round(W::low(W::product($key)) * 0.9 / 10000) * 10000)) . '</i>.'));
    }

    private function target(int $chat, string $id, int $sum): void
    {
        $key = self::keyOf($id);
        if ($key === null) return;
        $now = W::low(W::product($key));
        if ($sum < 10000 || $sum >= $now) {
            $this->q('UPDATE tg_users SET wait = ? WHERE chat = ?', [$id, $chat]);
            $this->say($chat, W::t('Hozirgi narxdan (' . W::price($now) . ') past summani so‘mda yozing.', 'Напишите сумму в сумах ниже текущей цены (' . W::price($now) . ').'));
            return;
        }
        $this->subscribe($chat, $id, $sum);
    }

    private function unsubscribe(int $chat, string $id): void
    {
        foreach ($this->q('SELECT pkey FROM tg_subs WHERE chat = ?', [$chat])->fetchAll(PDO::FETCH_COLUMN) as $k) {
            if (self::id($k) === $id) $this->q('DELETE FROM tg_subs WHERE chat = ? AND pkey = ?', [$chat, $k]);
        }
        $this->mine($chat);
    }

    private function mine(int $chat): void
    {
        $subs = $this->q('SELECT pkey, target FROM tg_subs WHERE chat = ? ORDER BY ts DESC', [$chat])->fetchAll(PDO::FETCH_ASSOC);
        $rows = []; $text = '';
        foreach ($subs as $s) {
            if (!($p = W::product($s['pkey']))) continue;
            $text .= "\n• " . e(self::title($p)) . ': <b>' . W::price(W::low($p)) . '</b>' . ($s['target'] ? ' (' . W::t('kutilmoqda: ', 'жду: ') . W::price((int) $s['target']) . ')' : '');
            $rows[] = [self::btn(self::title($p), 'p:' . self::id($s['pkey'])), self::btn('✕', 'u:' . self::id($s['pkey']))];
        }
        $rows
            ? $this->say($chat, W::t('<b>Kuzatayotgan modellaringiz</b>', '<b>Вы следите за</b>') . "\n" . $text, $rows)
            : $this->say($chat, W::t('Hozircha hech narsa kuzatilmayapti. Model nomini yozing.', 'Пока ни за чем не следите. Напишите название модели.'), [[self::btn(W::t('Katalog', 'Каталог'), 'cat')]]);
    }

    /** After a price update: tells subscribers about drops. @return int messages sent */
    public function alerts(): int
    {
        $sent = 0;
        foreach ($this->q('SELECT s.chat, s.pkey, s.base, s.target, u.lang FROM tg_subs s JOIN tg_users u ON u.chat = s.chat')->fetchAll(PDO::FETCH_ASSOC) as $s) {
            $p = W::product($s['pkey']);
            $now = $p ? self::price($p) : 0;
            if (!$now) continue;
            $hit = $s['target'] ? $now <= $s['target'] : $s['base'] - $now >= self::MIN_DROP;
            if (!$hit) continue;
            W::$lang = $s['lang'];
            $sid = W::best($p)[0];
            $r = $this->say((int) $s['chat'], '<b>' . e(self::title($p)) . '</b> ' . W::t('arzonlashdi!', 'подешевел!') . "\n\n" . W::t('Edi: ', 'Было: ') . W::price((int) $s['base'])
                . "\n" . W::t('Hozir: ', 'Сейчас: ') . '<b>' . W::price($now) . '</b> (' . e(W::store($sid)['name']) . ')', [[self::btn(W::t('🛒 Narxlarni ko‘rish', '🛒 Смотреть цены'), 'p:' . self::id($s['pkey']), 'success')]]);
            if ($r['ok'] ?? false) {
                $sent++;
                $this->q('UPDATE tg_subs SET base = ?, target = 0 WHERE chat = ? AND pkey = ?', [$now, $s['chat'], $s['pkey']]);
            } elseif (($r['error_code'] ?? 0) === 403) { // the person blocked the bot
                $this->q('DELETE FROM tg_subs WHERE chat = ?', [$s['chat']]);
                $this->q('DELETE FROM tg_users WHERE chat = ?', [$s['chat']]);
            }
            usleep(50000); // Telegram allows about 30 messages a second
        }
        return $sent;
    }
}
