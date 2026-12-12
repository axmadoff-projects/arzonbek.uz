<?php
declare(strict_types=1);

namespace App;

use RuntimeException;

/**
 * Polite HTTP client for store pages: honest User-Agent, robots.txt check, a pause between requests
 * to the same host, and a file cache so a rerun does not hit the store again.
 */
class Fetcher
{
    /** @var array<string,Robots> */
    private array $robots = [];
    /** @var array<string,float> */
    private array $lastHit = [];
    public int $requests = 0;

    /** @param array<string,mixed> $config */
    public function __construct(private array $config)
    {
    }

    public function get(string $url): string
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        if (!$this->robotsFor($host)->allowed($url)) {
            throw new RuntimeException("robots.txt disallows $url");
        }
        $cache = $this->cacheFile($url);
        if (is_file($cache) && time() - (int) filemtime($cache) < (int) $this->config['fetch_cache_ttl']) {
            return (string) file_get_contents($cache);
        }
        $body = $this->download($url, $host);
        @file_put_contents($cache, $body);
        return $body;
    }

    public function robotsFor(string $host): Robots
    {
        if (!isset($this->robots[$host])) {
            try {
                $txt = $this->download("https://$host/robots.txt", $host);
            } catch (RuntimeException $e) {
                // No robots.txt (404) means no rules; any other failure means we do not crawl this run.
                if (!str_contains($e->getMessage(), 'HTTP 404')) {
                    throw $e;
                }
                $txt = '';
            }
            $this->robots[$host] = new Robots($txt, 'ArzonbekBot');
        }
        return $this->robots[$host];
    }

    protected function download(string $url, string $host): string
    {
        $wait = (float) $this->config['fetch_delay'] - (microtime(true) - ($this->lastHit[$host] ?? 0.0));
        if ($wait > 0) {
            usleep((int) ($wait * 1e6));
        }
        $this->lastHit[$host] = microtime(true);
        $this->requests++;

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER  => true,
            CURLOPT_FOLLOWLOCATION  => true,
            CURLOPT_MAXREDIRS       => 3,
            CURLOPT_PROTOCOLS       => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP,
            CURLOPT_TIMEOUT         => 40,
            CURLOPT_CONNECTTIMEOUT  => 15,
            CURLOPT_IPRESOLVE       => CURL_IPRESOLVE_V4,
            CURLOPT_USERAGENT       => $this->config['user_agent'],
            CURLOPT_ENCODING        => '',
            CURLOPT_HTTPHEADER      => ['Accept: text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8', 'Accept-Language: ru,uz;q=0.9'],
        ]);
        $body = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if (!is_string($body) || $code < 200 || $code >= 300) {
            throw new RuntimeException("HTTP $code $err for $url");
        }
        return $body;
    }

    private function cacheFile(string $url): string
    {
        $dir = $this->config['storage'] . '/cache';
        if (!is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        return $dir . '/' . sha1($url) . '.html';
    }

    /** Deletes cache files older than two days. */
    public function pruneCache(): void
    {
        foreach (glob($this->config['storage'] . '/cache/*.html') ?: [] as $f) {
            if (time() - (int) filemtime($f) > 2 * 86400) {
                @unlink($f);
            }
        }
    }
}
