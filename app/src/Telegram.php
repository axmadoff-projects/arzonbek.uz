<?php
declare(strict_types=1);

namespace App;

use RuntimeException;

/** Minimal Telegram Bot API client. Token lives in storage/bot.php (array token/secret), never in git. */
class Telegram
{
    public function __construct(private string $token)
    {
    }

    /** @param array<string,mixed> $params @return array<string,mixed> */
    public function call(string $method, array $params = []): array
    {
        $ch = curl_init("https://api.telegram.org/bot{$this->token}/$method");
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => json_encode($params, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
            CURLOPT_TIMEOUT        => 20,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        $r = is_string($body) ? json_decode($body, true) : null;
        if (!is_array($r)) {
            throw new RuntimeException("Telegram $method: no answer");
        }
        return $r;
    }

    /** @param array<string,mixed> $extra */
    public function send(int $chatId, string $html, array $extra = []): array
    {
        return $this->call('sendMessage', ['chat_id' => $chatId, 'text' => $html, 'parse_mode' => 'HTML', 'link_preview_options' => ['is_disabled' => true]] + $extra);
    }
}
