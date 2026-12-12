<?php
declare(strict_types=1);

namespace App;

use PDO;
use Throwable;

/** Privacy-friendly counters: page views, unique visitors (salted daily hash, no raw IP), clicks to stores. */
final class Stats
{
    public function __construct(private PDO $db)
    {
    }

    public static function isBot(string $ua): bool
    {
        return $ua === '' || (bool) preg_match('~bot|crawl|spider|slurp|preview|monitor|curl|wget|python|headless|lighthouse~i', $ua);
    }

    public static function visitorHash(string $ip, string $ua, string $day): string
    {
        return substr(hash('sha256', $day . '|' . $ip . '|' . $ua . '|arzonbek'), 0, 16);
    }

    public function view(string $ip, string $ua): void
    {
        if (self::isBot($ua)) {
            return;
        }
        try {
            $day = date('Y-m-d');
            $this->bump($day, 'views');
            $this->db->prepare('INSERT IGNORE INTO visitors_daily (day, vhash) VALUES (?, ?)')->execute([$day, self::visitorHash($ip, $ua, $day)]);
        } catch (Throwable) {
            // Counting must never break a page.
        }
    }

    public function click(int $offerId, int $storeId, string $ip, string $ua): void
    {
        if (self::isBot($ua)) {
            return;
        }
        $day = date('Y-m-d');
        $this->db->prepare('INSERT INTO clicks (offer_id, store_id, created_at, vhash) VALUES (?, ?, NOW(), ?)')->execute([$offerId, $storeId, self::visitorHash($ip, $ua, $day)]);
        $this->bump($day, 'clicks');
    }

    public function bump(string $day, string $metric, int $by = 1): void
    {
        $this->db->prepare('INSERT INTO stats_daily (day, metric, value) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE value = value + VALUES(value)')->execute([$day, $metric, $by]);
    }
}
