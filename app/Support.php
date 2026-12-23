<?php
declare(strict_types=1);

/**
 * Messages from the site helper go to a Telegram group with Topics on: one topic ("room") per visitor.
 * What the operator writes in that topic shows up in the visitor's chat. Same bot as the price bot.
 *
 * storage/chat.json        {on, chat_id, chat_title, forum, bind_code, error}
 * storage/chat/{key}.json  {id, thread, msgs: [{f: u|o, t, x}]}
 * storage/chat/index.json  {seq, threads: {topic => key}, msgs: {telegram message => key}, ips}
 */
final class Support
{
    public const MAX = 1000;
    public const KEEP_DAYS = 90;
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

    /** Forgets the group and the conversations. The bot itself (its token) stays. */
    public static function reset(string $storage): void
    {
        array_map('unlink', glob("$storage/chat/*.json") ?: []);
        @unlink("$storage/chat.json");
    }

    /** A visitor's message. @return string 'ok', or why not: off, text, slow, fail */
    public function say(string $token, string $text, string $page, string $lang, bool $phone, string $ip): string
    {
        $s = self::settings($this->storage);
        if (!$s['on'] || !$s['chat_id']) return 'off';
        $text = trim((string) preg_replace('~[\x00-\x08\x0B-\x1F]~', '', $text));
        if ($text === '' || !mb_check_encoding($text, 'UTF-8') || mb_strlen($text) > self::MAX) return 'text';
        $key = self::key($token);
        $c = $this->conv($key);
        if ($c) {
            if (count(array_filter($c['msgs'], fn($m) => $m['f'] === 'u' && $m['t'] > $this->now - 60)) >= 8) return 'slow';
        } else {
            $who = substr(hash('sha256', "ab-ip|$ip"), 0, 16);
            $id = $this->index(function (array &$idx) use ($who) {
                foreach ($idx['ips'] as $k => $times) if (max($times ?: [0]) < $this->now - 3600) unset($idx['ips'][$k]);
                $times = array_filter($idx['ips'][$who] ?? [], fn($t) => $t > $this->now - 3600);
                if (count($times) >= 5) return 0;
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
        $c['msgs'][] = ['f' => 'u', 't' => $this->now, 'x' => $text];
        $head = $first ? '<b>Обращение #' . $c['id'] . "</b>\nСтраница: " . htmlspecialchars($page, ENT_NOQUOTES) . ' · ' . ($lang === 'ru' ? 'RU' : 'UZ') . ' · ' . ($phone ? 'телефон' : 'компьютер') . "\n\n"
            : ($c['thread'] ? '' : '<b>#' . $c['id'] . '</b> ');
        $error = $this->forward($key, $c, $head . htmlspecialchars($text, ENT_NOQUOTES), $s);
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
            $t = ($this->send)('createForumTopic', ['chat_id' => $chat, 'name' => '#' . $c['id'] . ' · Гость']);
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
        $mid = (int) ($r['result']['message_id'] ?? 0);
        $this->index(function (array &$idx) use ($mid, $key) { $idx['msgs'][$mid] = $key; $idx['msgs'] = array_slice($idx['msgs'], -2000, null, true); });
        return '';
    }

    /** A message from a group: /bind CODE from the admin page, or the operator's answer. */
    public function handle(array $u): void
    {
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
        $this->put($key, $c);
    }

    /** The operator's answers after the first $after messages, and how many messages there are now. */
    public function answers(string $token, int $after): array
    {
        $c = $this->conv(self::key($token));
        $new = array_filter(array_slice($c['msgs'] ?? [], max(0, $after)), fn($m) => $m['f'] === 'o');
        return ['n' => count($c['msgs'] ?? []), 'msgs' => array_values(array_column($new, 'x'))];
    }
}
