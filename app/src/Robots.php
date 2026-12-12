<?php
declare(strict_types=1);

namespace App;

/**
 * robots.txt rules for one user agent: the group naming our bot, else "*".
 * Longest matching rule wins; on a tie Allow wins (Google's rules). Supports "*" and "$".
 */
final class Robots
{
    /** @var list<array{bool,string}> [allow, pattern] */
    private array $rules = [];

    public function __construct(string $txt, string $agent = 'ArzonbekBot')
    {
        $groups = [];
        $agents = [];
        $inRules = false;
        foreach (preg_split('/\R/', $txt) ?: [] as $line) {
            $line = trim(preg_replace('/#.*$/', '', $line) ?? '');
            if ($line === '' || !str_contains($line, ':')) {
                continue;
            }
            [$k, $v] = array_map('trim', explode(':', $line, 2));
            $k = strtolower($k);
            if ($k === 'user-agent') {
                if ($inRules) {
                    $agents = [];
                    $inRules = false;
                }
                $agents[] = strtolower($v);
                continue;
            }
            if ($k === 'allow' || $k === 'disallow') {
                $inRules = true;
                foreach ($agents as $a) {
                    $groups[$a][] = [$k === 'allow', $v];
                }
            }
        }
        $mine = strtolower($agent);
        foreach ($groups as $a => $rules) {
            if ($a !== '*' && str_contains($mine, $a)) {
                $this->rules = $rules;
                return;
            }
        }
        $this->rules = $groups['*'] ?? [];
    }

    public function allowed(string $url): bool
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '/');
        $q = parse_url($url, PHP_URL_QUERY);
        if (is_string($q) && $q !== '') {
            $path .= '?' . $q;
        }
        $best = -1;
        $allow = true;
        foreach ($this->rules as [$isAllow, $pattern]) {
            if ($pattern === '') {
                continue; // "Disallow:" with no value allows everything
            }
            if (self::matches($pattern, $path)) {
                $len = strlen($pattern);
                if ($len > $best || ($len === $best && $isAllow)) {
                    $best = $len;
                    $allow = $isAllow;
                }
            }
        }
        return $allow;
    }

    private static function matches(string $pattern, string $path): bool
    {
        $anchored = str_ends_with($pattern, '$');
        if ($anchored) {
            $pattern = substr($pattern, 0, -1);
        }
        // Rules without a leading slash (e.g. "*?q*") match anywhere, like crawlers treat them.
        $re = preg_quote($pattern, '~');
        $re = str_replace('\*', '.*', $re);
        $prefix = str_starts_with($pattern, '/') ? '^' : '^.*';
        return (bool) preg_match('~' . $prefix . $re . ($anchored ? '$' : '') . '~', $path);
    }
}
