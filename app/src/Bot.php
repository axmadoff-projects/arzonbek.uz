<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

/**
 * @arzonbek_bot: subscribe to a model, get a message when its lowest price drops.
 * /start m123 (from the "Follow in Telegram" button on a model page) subscribes at once.
 * Any text is a model search; /list shows subscriptions; /lang switches uz/ru.
 */
final class Bot
{
    private const T = [
        'uz' => [
            'hello' => "Salom! Men Arzonbek: qayerda arzonroq, aytib beraman.\n\nModel nomini yozing (masalan, <i>iPhone 16 128</i>), men narxlarni ko‘rsataman. «Kuzatish» tugmasini bossangiz, narx tushganda xabar beraman.",
            'subscribed' => "✅ Kuzatyapman: <b>{name}</b>\nHozir eng arzoni: {price} ({store}).\nNarx tushsa, darhol yozaman.",
            'subscribed_np' => "✅ Kuzatyapman: <b>{name}</b>\nHozir hech qaysi do‘konda yo‘q. Narx paydo bo‘lsa yoki tushsa, yozaman.",
            'already' => 'Bu modelni allaqachon kuzatyapman.',
            'unsub' => '❌ Kuzatish to‘xtatildi: {name}',
            'list_h' => 'Siz kuzatayotgan modellar:',
            'list_empty' => "Hozircha hech narsa kuzatmayapsiz. Model nomini yozing.",
            'found' => 'Topildi:',
            'not_found' => "Hech narsa topilmadi. Qisqaroq yozib ko‘ring, masalan <i>Galaxy A56</i>.",
            'follow' => '🔔 Kuzatish', 'stop' => '❌ To‘xtatish', 'open' => 'Saytda ochish',
            'drop' => "📉 Narx tushdi: <b>{name}</b>\n{old} → <b>{new}</b> ({store})\n\n<a href=\"{url}\">Barcha narxlar</a>",
            'lang' => 'Til: o‘zbekcha', 'limit' => 'Ko‘pi bilan 30 ta modelni kuzatish mumkin.',
        ],
        'ru' => [
            'hello' => "Привет! Я Арзонбек: подскажу, где дешевле.\n\nНапишите название модели (например, <i>iPhone 16 128</i>), я покажу цены. Нажмёте «Следить» — сообщу, когда цена упадёт.",
            'subscribed' => "✅ Слежу: <b>{name}</b>\nСейчас дешевле всего: {price} ({store}).\nКак только цена упадёт, напишу.",
            'subscribed_np' => "✅ Слежу: <b>{name}</b>\nСейчас ни в одном магазине нет. Напишу, когда цена появится или снизится.",
            'already' => 'Эту модель я уже отслеживаю.',
            'unsub' => '❌ Больше не слежу: {name}',
            'list_h' => 'Модели, за которыми вы следите:',
            'list_empty' => 'Пока вы ничего не отслеживаете. Напишите название модели.',
            'found' => 'Нашёл:',
            'not_found' => 'Ничего не нашлось. Попробуйте короче, например <i>Galaxy A56</i>.',
            'follow' => '🔔 Следить', 'stop' => '❌ Не следить', 'open' => 'Открыть на сайте',
            'drop' => "📉 Цена снизилась: <b>{name}</b>\n{old} → <b>{new}</b> ({store})\n\n<a href=\"{url}\">Все цены</a>",
            'lang' => 'Язык: русский', 'limit' => 'Можно следить не больше чем за 30 моделями.',
        ],
    ];

    /** @param array<string,mixed> $config */
    public function __construct(private PDO $db, private Telegram $tg, private array $config)
    {
    }

    /** @param array<string,mixed> $u a Telegram update */
    public function handle(array $u): void
    {
        if (isset($u['callback_query'])) {
            $this->callback($u['callback_query']);
            return;
        }
        $msg = $u['message'] ?? null;
        if (!is_array($msg) || ($msg['chat']['type'] ?? '') !== 'private' || !isset($msg['text'])) {
            return;
        }
        $chat = (int) $msg['chat']['id'];
        $lang = $this->user($chat, $msg['from'] ?? []);
        $text = trim((string) $msg['text']);
        if (preg_match('~^/start(?:\s+m(\d+))?~', $text, $m)) {
            if (!empty($m[1])) {
                $this->subscribe($chat, $lang, (int) $m[1]);
            } else {
                $this->tg->send($chat, $this->t($lang, 'hello'), $this->langKeyboard());
            }
            return;
        }
        if ($text === '/list') {
            $this->list($chat, $lang);
            return;
        }
        if ($text === '/lang') {
            $this->tg->send($chat, $this->t($lang, 'lang'), $this->langKeyboard());
            return;
        }
        $this->search($chat, $lang, mb_substr($text, 0, 60));
    }

    private function callback(array $cb): void
    {
        $chat = (int) ($cb['message']['chat']['id'] ?? $cb['from']['id'] ?? 0);
        $lang = $this->user($chat, $cb['from'] ?? []);
        $data = (string) ($cb['data'] ?? '');
        try {
            if (preg_match('~^sub:(\d+)$~', $data, $m)) {
                $this->subscribe($chat, $lang, (int) $m[1]);
            } elseif (preg_match('~^unsub:(\d+)$~', $data, $m)) {
                $name = $this->modelName((int) $m[1]);
                $this->db->prepare('DELETE FROM subscriptions WHERE chat_id = ? AND model_id = ?')->execute([$chat, (int) $m[1]]);
                $this->tg->send($chat, $this->t($lang, 'unsub', ['name' => e($name)]));
            } elseif (preg_match('~^lang:(uz|ru)$~', $data, $m)) {
                $this->db->prepare('UPDATE bot_users SET lang = ? WHERE chat_id = ?')->execute([$m[1], $chat]);
                $this->tg->send($chat, $this->t($m[1], 'hello'));
            }
        } finally {
            $this->tg->call('answerCallbackQuery', ['callback_query_id' => $cb['id'] ?? '']);
        }
    }

    /** Registers the user; returns their language. */
    private function user(int $chat, array $from): string
    {
        $st = $this->db->prepare('SELECT lang FROM bot_users WHERE chat_id = ?');
        $st->execute([$chat]);
        $lang = $st->fetchColumn();
        if ($lang === false) {
            $lang = str_starts_with((string) ($from['language_code'] ?? ''), 'ru') ? 'ru' : 'uz';
            $this->db->prepare('INSERT INTO bot_users (chat_id, lang, first_name, created_at, last_seen) VALUES (?, ?, ?, NOW(), NOW())')
                ->execute([$chat, $lang, mb_substr((string) ($from['first_name'] ?? ''), 0, 100)]);
            (new Stats($this->db))->bump(date('Y-m-d'), 'bot_starts');
        } else {
            $this->db->prepare('UPDATE bot_users SET last_seen = NOW(), blocked = 0 WHERE chat_id = ?')->execute([$chat]);
        }
        return (string) $lang;
    }

    private function subscribe(int $chat, string $lang, int $modelId): void
    {
        $st = $this->db->prepare('SELECT m.id, m.name, m.min_price, m.slug, c.slug_uz, c.slug_ru FROM models m JOIN categories c ON c.id = m.category_id WHERE m.id = ?');
        $st->execute([$modelId]);
        $m = $st->fetch();
        if (!$m) {
            $this->tg->send($chat, $this->t($lang, 'not_found'));
            return;
        }
        $count = $this->db->prepare('SELECT COUNT(*) FROM subscriptions WHERE chat_id = ?');
        $count->execute([$chat]);
        if ((int) $count->fetchColumn() >= 30) {
            $this->tg->send($chat, $this->t($lang, 'limit'));
            return;
        }
        $ins = $this->db->prepare('INSERT IGNORE INTO subscriptions (chat_id, model_id, price_at_subscribe, last_notified_price, created_at) VALUES (?, ?, ?, ?, NOW())');
        $ins->execute([$chat, $modelId, $m['min_price'], $m['min_price']]);
        if ($ins->rowCount() === 0) {
            $this->tg->send($chat, $this->t($lang, 'already'));
            return;
        }
        $best = $this->bestOffer($modelId);
        $key = $best ? 'subscribed' : 'subscribed_np';
        $this->tg->send($chat, $this->t($lang, $key, ['name' => e($m['name']), 'price' => $this->price($lang, $best['price'] ?? null), 'store' => e($best['store'] ?? '')]), [
            'reply_markup' => ['inline_keyboard' => [[['text' => $this->t($lang, 'open'), 'url' => $this->config['base_url'] . Url::model($lang, $m)]]]],
        ]);
    }

    private function list(int $chat, string $lang): void
    {
        $st = $this->db->prepare('SELECT m.id, m.name, m.min_price FROM subscriptions s JOIN models m ON m.id = s.model_id WHERE s.chat_id = ? ORDER BY s.id');
        $st->execute([$chat]);
        $rows = $st->fetchAll();
        if (!$rows) {
            $this->tg->send($chat, $this->t($lang, 'list_empty'));
            return;
        }
        $kb = [];
        $lines = [$this->t($lang, 'list_h')];
        foreach ($rows as $r) {
            $lines[] = '• ' . e($r['name']) . ': ' . $this->price($lang, $r['min_price'] !== null ? (int) $r['min_price'] : null);
            $kb[] = [['text' => $this->t($lang, 'stop') . ' ' . $r['name'], 'callback_data' => 'unsub:' . $r['id']]];
        }
        $this->tg->send($chat, implode("\n", $lines), ['reply_markup' => ['inline_keyboard' => $kb]]);
    }

    private function search(int $chat, string $lang, string $q): void
    {
        $models = (new Repo($this->db))->models(['q' => $q], 5);
        if (!$models) {
            $this->tg->send($chat, $this->t($lang, 'not_found'));
            return;
        }
        $lines = [$this->t($lang, 'found')];
        $kb = [];
        foreach ($models as $m) {
            $lines[] = '• <a href="' . e($this->config['base_url'] . Url::model($lang, $m)) . '">' . e($m['name']) . '</a>: ' . $this->price($lang, (int) $m['min_price']);
            $kb[] = [['text' => $this->t($lang, 'follow') . ': ' . $m['name'], 'callback_data' => 'sub:' . $m['id']]];
        }
        $this->tg->send($chat, implode("\n", $lines), ['reply_markup' => ['inline_keyboard' => $kb]]);
    }

    /**
     * Sends "price dropped" messages. A drop counts when the lowest price is at least 1% (and 20 000 sum)
     * below the price the user last heard about. Returns the number of messages sent.
     */
    public function notifyDrops(): int
    {
        $rows = $this->db->query("SELECT s.id, s.chat_id, s.last_notified_price old, m.id model_id, m.name, m.min_price new, m.slug, c.slug_uz, c.slug_ru, u.lang
            FROM subscriptions s JOIN models m ON m.id = s.model_id JOIN categories c ON c.id = m.category_id JOIN bot_users u ON u.chat_id = s.chat_id AND u.blocked = 0
            WHERE m.min_price IS NOT NULL AND (s.last_notified_price IS NULL OR m.min_price <= s.last_notified_price * 0.99 AND s.last_notified_price - m.min_price >= 20000)")->fetchAll();
        $sent = 0;
        foreach ($rows as $r) {
            $best = $this->bestOffer((int) $r['model_id']);
            $lang = (string) $r['lang'];
            try {
                if ($r['old'] !== null) {
                    $res = $this->tg->send((int) $r['chat_id'], $this->t($lang, 'drop', [
                        'name' => e($r['name']), 'old' => $this->price($lang, (int) $r['old']), 'new' => $this->price($lang, (int) $r['new']),
                        'store' => e($best['store'] ?? ''), 'url' => e($this->config['base_url'] . Url::model($lang, $r)),
                    ]));
                    if (($res['ok'] ?? false) !== true && (int) ($res['error_code'] ?? 0) === 403) {
                        $this->db->prepare('UPDATE bot_users SET blocked = 1 WHERE chat_id = ?')->execute([$r['chat_id']]);
                        continue;
                    }
                    $sent++;
                    usleep(60000); // well under Telegram's 30 messages per second
                }
                $this->db->prepare('UPDATE subscriptions SET last_notified_price = ? WHERE id = ?')->execute([$r['new'], $r['id']]);
            } catch (Throwable $e) {
                error_log('arzonbek bot notify: ' . $e->getMessage());
            }
        }
        // When the price goes up, follow it, so the next drop is measured from the current level.
        $this->db->exec('UPDATE subscriptions s JOIN models m ON m.id = s.model_id SET s.last_notified_price = m.min_price WHERE m.min_price > s.last_notified_price');
        return $sent;
    }

    private function bestOffer(int $modelId): ?array
    {
        return (new Repo($this->db))->offers($modelId)[0] ?? null;
    }

    private function modelName(int $id): string
    {
        $st = $this->db->prepare('SELECT name FROM models WHERE id = ?');
        $st->execute([$id]);
        return (string) $st->fetchColumn();
    }

    private function langKeyboard(): array
    {
        return ['reply_markup' => ['inline_keyboard' => [[['text' => 'O‘zbekcha', 'callback_data' => 'lang:uz'], ['text' => 'Русский', 'callback_data' => 'lang:ru']]]]];
    }

    private function price(string $lang, ?int $sum): string
    {
        return $sum === null ? '—' : number_format($sum, 0, '', ' ') . ($lang === 'ru' ? ' сум' : ' so‘m');
    }

    private function t(string $lang, string $key, array $vars = []): string
    {
        $s = self::T[$lang === 'ru' ? 'ru' : 'uz'][$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
        return $s;
    }
}
