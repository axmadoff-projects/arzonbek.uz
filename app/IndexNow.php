<?php
declare(strict_types=1);

/**
 * IndexNow: asks Yandex, Bing and other IndexNow engines to recrawl the pages whose prices change (Google reads the sitemap).
 * The key is public by design: the engines check it at https://arzonbek.uz/{KEY}.txt.
 */
final class IndexNow
{
    public const KEY = '1e282a1bedf7d38f658d3228245f3d69';

    public static function body(array $config): string
    {
        $site = rtrim($config['site_url'], '/');
        $paths = array_merge(['', 'dokonlar/'], array_column($config['kinds'], 'list'));
        $urls = [];
        foreach (['/', '/ru/'] as $pre) foreach ($paths as $p) $urls[] = $site . $pre . $p;
        return json_encode(['host' => parse_url($site, PHP_URL_HOST), 'key' => self::KEY, 'keyLocation' => $site . '/' . self::KEY . '.txt', 'urlList' => $urls], JSON_UNESCAPED_SLASHES);
    }

    /** @return int HTTP status; 200 and 202 mean accepted. */
    public static function submit(array $config): int
    {
        $ch = curl_init('https://api.indexnow.org/indexnow');
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => self::body($config), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20,
            CURLOPT_USERAGENT => $config['user_agent'], CURLOPT_HTTPHEADER => ['Content-Type: application/json; charset=utf-8']]);
        curl_exec($ch);
        return (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    }
}
