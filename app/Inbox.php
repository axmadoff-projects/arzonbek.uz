<?php
/**
 * Messages from visitors: store requests (storage/leads.json) and price error reports (storage/reports.json).
 * No accounts: a hidden honeypot field, a same-site check and a daily limit per IP (hashed, not stored as is).
 */
declare(strict_types=1);

final class Inbox
{
    public const LIMITS = ['leads' => 5, 'reports' => 30];
    public const KEEP = 500;

    public function __construct(private Store $store, private int $now = 0)
    {
        $this->now = $now ?: time();
    }

    /** Cleans a field: one line (or several for 'text'), no control characters, at most $max chars. */
    public static function clean(mixed $v, int $max, bool $multi = false): string
    {
        $s = is_string($v) ? $v : '';
        $s = (string) preg_replace($multi ? '~[^\P{C}\n]~u' : '~\p{C}~u', ' ', $s);
        $s = trim((string) preg_replace($multi ? '~[ \t]+~u' : '~\s+~u', ' ', $s));
        return mb_substr($s, 0, $max);
    }

    /** Adds a message; false when the IP is over today's limit. */
    public function add(string $box, array $row, string $ip): bool
    {
        $day = date('Y-m-d', $this->now);
        $rate = $this->store->load('inbox_rate') ?? [];
        if (($rate['day'] ?? '') !== $day) $rate = ['day' => $day, 'n' => []];
        $h = substr(hash('sha256', $box . '|' . $ip . '|' . $day), 0, 16);
        if (($rate['n'][$h] ?? 0) >= (self::LIMITS[$box] ?? 5)) return false;
        $rate['n'][$h] = ($rate['n'][$h] ?? 0) + 1;
        $this->store->save($rate, 'inbox_rate');
        $list = $this->store->load($box) ?? [];
        array_unshift($list, ['at' => $this->now] + $row);
        $this->store->save(array_slice($list, 0, self::KEEP), $box);
        return true;
    }

    /** True for a POST that comes from our own pages (Origin or Referer on the same host). */
    public static function sameSite(array $server): bool
    {
        $host = strtolower((string) preg_replace('~:\d+$~', '', (string) ($server['HTTP_HOST'] ?? '')));
        $src = (string) ($server['HTTP_ORIGIN'] ?? $server['HTTP_REFERER'] ?? '');
        return $host !== '' && strtolower((string) parse_url($src, PHP_URL_HOST)) === $host;
    }
}
