<?php
declare(strict_types=1);

/**
 * Messages from the site helper go to a Telegram group with Topics on: one topic ("room") per visitor.
 * What the operator writes in that topic shows up in the visitor's chat. Same bot as the price bot.
 *
 * storage/chat.json        {on, chat_id, chat_title, forum, bind_code, error}
 * storage/chat/{key}.json  {id, thread, read, typing, msgs: [{f: u|o, t, x, m: telegram message}]}
 *
 * Telegram tells a bot neither who has read nor who is typing. The operator's own signs stand in: any reaction
 * on a visitor's message means read, the writing hand means "writing an answer", and an answer means read.
 * storage/chat/index.json  {seq, threads: {topic => key}, msgs: {telegram message => key}, ips}
 */
final class Support
{
    public const MAX = 1000;
    public const KEEP_DAYS = 90;
    /** Spam brakes. Generous: mobile operators put many people behind one address. */
    public const PER_MINUTE = 20;
    public const ROOMS_PER_HOUR = 30;
    public const PER_IP_MINUTE = 100;
    /** A conversation that long is a flood, and its file is rewritten on every message. */
    public const MAX_MSGS = 500;
    public const HOOK = 2;
    private int $mid = 0;
    private string $dir;
    private string $note = '';

    /** @param callable(string,array):array $send one Telegram call, answering as the Bot API does */
    public function __construct(private string $storage, private $send, private int $now = 0)
    {
        $this->dir = "$storage/chat";
        $this->now = $now ?: time();
    }

    public static function settings(string $storage): array
    {
        $d = is_file("$storage/chat.json") ? json_decode((string) file_get_contents("$storage/chat.json"), true) : null;
        return (is_array($d) ? $d : []) + ['on' => true, 'chat_id' => 0, 'chat_title' => '', 'forum' => false, 'bind_code' => '', 'error' => ''];
    }

    public static function save(string $storage, array $s): void
    {
        file_put_contents("$storage/chat.json", json_encode($s, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** True when visitors' messages have somewhere to go. */
    public static function on(string $storage): bool
    {
        $s = self::settings($storage);
        return $s['on'] && $s['chat_id'] !== 0;
    }

    public static function validToken(mixed $t): bool { return is_string($t) && preg_match('~^[a-f0-9]{32}$~', $t) === 1; }

    private function file(string $key): string { return "{$this->dir}/$key.json"; }
    private static function key(string $token): string { return substr(hash('sha256', "ab-chat|$token"), 0, 24); }

    private function conv(string $key): ?array
    {
        $c = preg_match('~^[a-f0-9]{24}$~', $key) && is_file($this->file($key)) ? json_decode((string) file_get_contents($this->file($key)), true) : null;
        return is_array($c) ? $c : null;
    }

    private function put(string $key, array $c): void
    {
        file_put_contents($this->file($key), json_encode($c, JSON_UNESCAPED_UNICODE), LOCK_EX);
    }

    /** Runs $fn on the index under an exclusive lock. */
    private function index(callable $fn): mixed
    {
        if (!is_dir($this->dir)) @mkdir($this->dir, 0775, true);
        $fh = fopen("{$this->dir}/index.json", 'c+');
        flock($fh, LOCK_EX);
        $idx = json_decode((string) stream_get_contents($fh), true);
        $idx = (is_array($idx) ? $idx : []) + ['seq' => 0, 'threads' => [], 'msgs' => [], 'ips' => []];
        $out = $fn($idx);
        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, json_encode($idx));
        fflush($fh);
        flock($fh, LOCK_UN);
        fclose($fh);
        return $out;
    }

    /** Checks every link from the site to the group and says what to fix. @return list<array{0:bool,1:string,2:string}> [ok, what, detail] */
    public function diagnose(string $siteUrl): array
    {
        $s = self::settings($this->storage);
        $why = fn(array $r) => (string) ($r['description'] ?? 'нет ответа от Telegram');
        $me = ($this->send)('getMe', []);
        if (empty($me['ok'])) return [[false, 'Бот', $why($me) . '. Вставьте токен заново на вкладке «Подключение».']];
        $out = [[true, 'Бот', '@' . ($me['result']['username'] ?? '?')]];
        $w = ($this->send)('getWebhookInfo', []);
        $info = $w['result'] ?? [];
        $recent = !empty($info['last_error_message']) && $this->now - (int) ($info['last_error_date'] ?? 0) < 3600;
        $linked = !empty($w['ok']) && ($info['url'] ?? '') === rtrim($siteUrl, '/') . '/api/tg.php';
        $out[] = [$linked && !$recent, 'Ответы из Telegram на сайт', !$linked ? 'Связь не установлена. Вставьте токен заново на вкладке «Подключение».' : ($recent ? 'Последняя ошибка: ' . $info['last_error_message'] : 'Связь в норме')];
        $reacts = in_array('message_reaction', $info['allowed_updates'] ?? [], true);
        $out[] = [$reacts, 'Реакции («прочитано», «печатает»)', $reacts ? 'Приходят на сайт' : 'Не приходят. Нажмите «Проверить соединение» ещё раз.'];
        if (!$s['chat_id']) return array_merge($out, [[false, 'Группа', 'Не подключена. Получите код и отправьте его в группу.']]);
        $chat = ($this->send)('getChat', ['chat_id' => $s['chat_id']]);
        if (empty($chat['ok'])) return array_merge($out, [[false, 'Группа', $why($chat) . '. Добавьте бота в группу снова и подключите её новым кодом.']]);
        $forum = !empty($chat['result']['is_forum']);
        $out[] = [true, 'Группа', (string) ($chat['result']['title'] ?? $s['chat_title'])];
        $out[] = [$forum, 'Темы в группе', $forum ? 'Включены' : 'Выключены. Включите «Темы» в настройках группы.'];
        $m = ($this->send)('getChatMember', ['chat_id' => $s['chat_id'], 'user_id' => (int) ($me['result']['id'] ?? 0)]);
        $admin = ($m['result']['status'] ?? '') === 'administrator';
        $out[] = [$admin, 'Бот администратор', $admin ? 'Да' : 'Нет. Сделайте бота администратором группы.'];
        $topics = $admin && !empty($m['result']['can_manage_topics']);
        $out[] = [$topics, 'Право «Управление темами»', $topics ? 'Есть' : 'Нет. Включите его в правах администратора бота.'];
        if ($forum !== $s['forum']) self::save($this->storage, ['forum' => $forum] + $s);
        return $out;
    }

    /** Once: asks Telegram to send reactions too (a webhook set before the chat existed does not). */
    public function hook(string $siteUrl, string $secret): void
    {
        $s = self::settings($this->storage);
        if ($secret === '' || ($s['hook'] ?? 0) === self::HOOK) return;
        $r = ($this->send)('setWebhook', ['url' => rtrim($siteUrl, '/') . '/api/tg.php', 'secret_token' => $secret, 'allowed_updates' => Bot::UPDATES]);
        if (!empty($r['ok'])) self::save($this->storage, ['hook' => self::HOOK] + $s);
    }

    /** Deletes the visitors' topics in the group, with everything in them. @return string '' when all are gone, else Telegram's words */
    public function deleteTopics(): string
    {
        $chat = self::settings($this->storage)['chat_id'];
        $why = '';
        foreach ($this->index(fn(array &$idx) => array_keys($idx['threads'])) as $tid) {
            $r = ($this->send)('deleteForumTopic', ['chat_id' => $chat, 'message_thread_id' => (int) $tid]);
            $said = (string) ($r['description'] ?? 'нет ответа от Telegram');
            // Already deleted by hand counts as done; anything else stays listed for another try.
            if (!empty($r['ok']) || str_contains($said, 'TOPIC_ID_INVALID') || str_contains($said, 'not found')) $this->index(function (array &$idx) use ($tid) { unset($idx['threads'][$tid]); });
            else $why = $said;
        }
        return $why;
    }

    /** Forgets the conversations: numbering starts again from #1 and the spam counters are emptied. */
    public static function clear(string $storage): void
    {
        array_map('unlink', glob("$storage/chat/*.json") ?: []);
    }

    /** Forgets the group and the conversations. The bot itself (its token) stays. */
    public static function reset(string $storage): void
    {
        self::clear($storage);
        @unlink("$storage/chat.json");
    }

    /** A visitor's message. @return string 'ok', or why not: off, text, slow, fail */
    public function say(string $token, string $text, string $page, string $lang, bool $phone, string $ip, string $name = ''): string
    {
        $s = self::settings($this->storage);
        if (!$s['on'] || !$s['chat_id']) return 'off';
        $text = trim((string) preg_replace('~[\x00-\x08\x0B-\x1F]~', '', $text));
        if ($text === '' || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX) return 'text';
        // One address cannot add up the brakes of many rooms.
        $from = substr(hash('sha256', "ab-ip|$ip"), 0, 16);
        $flood = $this->index(function (array &$idx) use ($from) {
            foreach ($idx['hits'] ?? [] as $k => $times) if (max($times ?: [0]) <= $this->now - 60) unset($idx['hits'][$k]);
            $times = array_values(array_filter($idx['hits'][$from] ?? [], fn($t) => $t > $this->now - 60));
            if (count($times) >= self::PER_IP_MINUTE) return true;
            $idx['hits'][$from] = array_merge($times, [$this->now]);
            return false;
        });
        if ($flood) return 'slow';
        $key = self::key($token);
        $c = $this->conv($key);
        if ($c) {
            if (count($c['msgs']) >= self::MAX_MSGS) return 'slow';
            if (count(array_filter($c['msgs'], fn($m) => $m['f'] === 'u' && $m['t'] > $this->now - 60)) >= self::PER_MINUTE) return 'slow';
        } else {
            $who = substr(hash('sha256', "ab-ip|$ip"), 0, 16);
            $id = $this->index(function (array &$idx) use ($who) {
                foreach ($idx['ips'] as $k => $times) if (max($times ?: [0]) < $this->now - 3600) unset($idx['ips'][$k]);
                $times = array_filter($idx['ips'][$who] ?? [], fn($t) => $t > $this->now - 3600);
                if (count($times) >= self::ROOMS_PER_HOUR) return 0;
                $idx['ips'][$who] = array_merge(array_values($times), [$this->now]);
                return ++$idx['seq'];
            });
            if (!$id) return 'slow';
            foreach (glob("{$this->dir}/*.json") ?: [] as $f) {
                if (basename($f) !== 'index.json' && filemtime($f) < $this->now - self::KEEP_DAYS * 86400) @unlink($f);
            }
            $c = ['id' => $id, 'thread' => 0, 'msgs' => []];
        }
        $first = !$c['msgs'];
        // What to call the visitor, if they said: the topic is named after it.
        $name = mb_check_encoding($name, 'UTF-8') ? mb_substr(trim((string) preg_replace('~[\x00-\x1F]+~', ' ', $name)), 0, 40) : '';
        $named = $name !== '' && $name !== ($c['name'] ?? '');
        if ($named) {
            $c['name'] = $name;
            if ($c['thread']) ($this->send)('editForumTopic', ['chat_id' => $s['chat_id'], 'message_thread_id' => $c['thread'], 'name' => '#' . $c['id'] . ' · ' . $name]);
        }
        $who = $named ? 'Имя: ' . htmlspecialchars($name, ENT_NOQUOTES) . "\n" : '';
        $c['msgs'][] = ['f' => 'u', 't' => $this->now, 'x' => $text];
        $head = $first ? '<b>Обращение #' . $c['id'] . "</b>\nСтраница: " . htmlspecialchars($page, ENT_NOQUOTES) . ' · ' . ($lang === 'ru' ? 'RU' : 'UZ') . ' · ' . ($phone ? 'телефон' : 'компьютер') . "\n" . $who . "\n"
            : ($c['thread'] ? '' : '<b>#' . $c['id'] . '</b> ') . $who;
        $this->mid = 0;
        $error = $this->forward($key, $c, $head . htmlspecialchars($text, ENT_NOQUOTES), $s);
        $c['msgs'][array_key_last($c['msgs'])]['m'] = $this->mid;
        $this->put($key, $c);
        $s = self::settings($this->storage);
        // Delivered to the common chat instead of a topic: the visitor is fine, the admin page says why.
        $note = $error ?: $this->note;
        if ($s['error'] !== $note || ($c['thread'] && !$s['forum'])) self::save($this->storage, ['error' => $note, 'forum' => $s['forum'] || $c['thread'] > 0] + $s);
        return $error === '' ? 'ok' : 'fail';
    }

    /** Puts the text into the visitor's topic, opening one if needed. @return string '' or Telegram's words */
    private function forward(string $key, array &$c, string $html, array $s, bool $again = false): string
    {
        $chat = $s['chat_id'];
        $this->note = '';
        // Tried even when the group had no Topics at binding time: they may have been switched on since.
        if (!$c['thread']) {
            $t = ($this->send)('createForumTopic', ['chat_id' => $chat, 'name' => '#' . $c['id'] . ' · ' . ($c['name'] ?? 'Гость')]);
            $c['thread'] = (int) ($t['result']['message_thread_id'] ?? 0);
            if ($c['thread']) $this->index(function (array &$idx) use ($c, $key) { $idx['threads'][$c['thread']] = $key; });
            else $this->note = (string) ($t['description'] ?? 'тема не создана'); // still delivered to the common chat below
        }
        $r = ($this->send)('sendMessage', ['chat_id' => $chat, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]] + ($c['thread'] ? ['message_thread_id' => $c['thread']] : []));
        if (empty($r['ok'])) {
            // The group got a new id (Topics switched on), or the topic was deleted: fix that and try once more.
            $new = (int) ($r['parameters']['migrate_to_chat_id'] ?? 0);
            if (!$again && ($new || ($c['thread'] && str_contains((string) ($r['description'] ?? ''), 'thread not found')))) {
                if ($new) self::save($this->storage, ['chat_id' => $new] + $s);
                $c['thread'] = 0;
                return $this->forward($key, $c, $html, ['chat_id' => $new ?: $chat] + $s, true);
            }
            return (string) ($r['description'] ?? 'нет ответа от Telegram');
        }
        $mid = $this->mid = (int) ($r['result']['message_id'] ?? 0);
        $this->index(function (array &$idx) use ($mid, $key) { $idx['msgs'][$mid] = $key; $idx['msgs'] = array_slice($idx['msgs'], -2000, null, true); });
        return '';
    }

    /** A message from a group: /bind CODE from the admin page, or the operator's answer. */
    public function handle(array $u): void
    {
        if (isset($u['message_reaction'])) {
            $this->reaction($u['message_reaction']);
            return;
        }
        $m = $u['message'] ?? null;
        if (!is_array($m)) return;
        $chat = (int) ($m['chat']['id'] ?? 0);
        // An anonymous group admin comes as a bot speaking for the group itself; other bots are ignored.
        if (!empty($m['from']['is_bot']) && (int) ($m['sender_chat']['id'] ?? 0) !== $chat) return;
        $s = self::settings($this->storage);
        $text = (string) ($m['text'] ?? $m['caption'] ?? '');
        $group = in_array($m['chat']['type'] ?? '', ['group', 'supergroup'], true);
        $forum = !empty($m['chat']['is_forum']);
        if (!empty($m['migrate_to_chat_id']) && $chat === $s['chat_id']) {
            self::save($this->storage, ['chat_id' => (int) $m['migrate_to_chat_id']] + $s);
            return;
        }
        if (preg_match('~^/bind(?:@\w+)?\s+([A-F0-9]{8})\s*$~i', $text, $b)) {
            if (!$group || $s['bind_code'] === '' || !hash_equals($s['bind_code'], strtoupper($b[1]))) return;
            self::save($this->storage, ['chat_id' => $chat, 'chat_title' => mb_substr((string) ($m['chat']['title'] ?? ''), 0, 80), 'forum' => $forum, 'bind_code' => '', 'error' => ''] + $s);
            ($this->send)('sendMessage', ['chat_id' => $chat, 'text' => $forum
                ? 'Группа подключена. Каждый посетитель сайта будет отдельной темой, отвечайте прямо в теме.'
                : 'Группа подключена. Включите «Темы» в настройках группы, чтобы каждый посетитель был отдельной темой. Пока отвечайте ответом (reply) на сообщение бота.']);
            return;
        }
        if (!$chat || $chat !== $s['chat_id']) return;
        if ($forum !== $s['forum']) self::save($this->storage, ['forum' => $forum] + $s);
        $tid = !empty($m['is_topic_message']) ? (int) ($m['message_thread_id'] ?? 0) : 0;
        $reply = (int) ($m['reply_to_message']['message_id'] ?? 0);
        $key = (string) $this->index(fn(array &$idx) => $idx['threads'][$tid] ?? $idx['msgs'][$reply] ?? '');
        if (!($c = $this->conv($key)) || str_starts_with($text, '/')) return;
        if ($text === '') {
            // Service notes (topic renamed, pinned) are silent; a sticker or a file gets a word.
            if (array_intersect_key($m, array_flip(['photo', 'sticker', 'voice', 'video', 'document', 'audio']))) ($this->send)('sendMessage', ['chat_id' => $chat, 'text' => 'На сайт уходит только текст.'] + ($tid ? ['message_thread_id' => $tid] : []));
            return;
        }
        $c['msgs'][] = ['f' => 'o', 't' => $this->now, 'x' => mb_substr($text, 0, 3000)];
        $c['read'] = count($c['msgs']);
        $c['typing'] = 0;
        $this->put($key, $c);
    }

    private function reaction(array $r): void
    {
        if ((int) ($r['chat']['id'] ?? 0) !== self::settings($this->storage)['chat_id']) return;
        $mid = (int) ($r['message_id'] ?? 0);
        $key = (string) $this->index(fn(array &$idx) => $idx['msgs'][$mid] ?? '');
        if (!$mid || !($c = $this->conv($key))) return;
        $i = array_search($mid, array_map(fn($m) => $m['m'] ?? 0, $c['msgs']), true);
        $emoji = implode('', array_column($r['new_reaction'] ?? [], 'emoji'));
        if ($i !== false && !empty($r['new_reaction'])) $c['read'] = max($c['read'] ?? 0, $i + 1);
        $c['typing'] = str_contains($emoji, "\u{270D}") ? $this->now : 0;
        $this->put($key, $c);
    }

    /** The operator's answers after the first $after messages, and how many messages there are now. */
    public function answers(string $token, int $after): array
    {
        $c = $this->conv(self::key($token));
        $new = array_filter(array_slice($c['msgs'] ?? [], max(0, $after)), fn($m) => $m['f'] === 'o');
        // Whatever stands above the operator's last answer has been read.
        $read = $c['read'] ?? 0;
        foreach ($c['msgs'] ?? [] as $i => $m) if ($m['f'] === 'o') $read = max($read, $i + 1);
        $unread = array_filter(array_slice($c['msgs'] ?? [], $read), fn($m) => $m['f'] === 'u');
        return ['n' => count($c['msgs'] ?? []), 'msgs' => array_values(array_column($new, 'x')),
            // shortcut: the writing-hand sign fades after 3 minutes, so a forgotten one does not "type" for ever.
            'unread' => count($unread), 'typing' => $this->now - ($c['typing'] ?? 0) < 180];
    }
}
