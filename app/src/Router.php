<?php
declare(strict_types=1);

namespace App;

/** Regex routes. Patterns match the path without the /ru prefix. */
final class Router
{
    /** @var list<array{string,string,callable}> */
    private array $routes = [];

    public function add(string $method, string $pattern, callable $handler): void
    {
        $this->routes[] = [$method, '~^' . $pattern . '$~', $handler];
    }

    /** @return array{callable, list<string>}|null */
    public function match(string $method, string $path): ?array
    {
        $method = $method === 'HEAD' ? 'GET' : $method;
        foreach ($this->routes as [$m, $re, $handler]) {
            if (($m === $method || $m === 'ANY') && preg_match($re, $path, $mm)) {
                return [$handler, array_slice($mm, 1)];
            }
        }
        return null;
    }

    /**
     * Splits the language prefix and checks the canonical form.
     * @return array{lang:string, path:string, redirect:?string}
     */
    public static function parse(string $uri, string $default = 'uz'): array
    {
        // Not parse_url(): it reads "//host/..." as a host name.
        [$path] = explode('?', $uri, 2);
        $path = '/' . ltrim(preg_replace('~/{2,}~', '/', rawurldecode($path)) ?? $path, '/');
        $lang = $default;
        if ($path === '/ru') {
            return ['lang' => 'ru', 'path' => '/', 'redirect' => '/ru/'];
        }
        if (str_starts_with($path, '/ru/')) {
            $lang = 'ru';
            $path = substr($path, 3);
        }
        $redirect = null;
        // Pages end with a slash; files (robots.txt, sitemap.xml) do not.
        if (!str_ends_with($path, '/') && !str_contains(basename($path), '.')) {
            $query = explode('?', $uri, 2)[1] ?? '';
            $redirect = ($lang === 'ru' ? '/ru' : '') . $path . '/' . ($query !== '' ? '?' . $query : '');
        }
        return ['lang' => $lang, 'path' => $path, 'redirect' => $redirect];
    }
}
