<?php
declare(strict_types=1);

namespace App;

/** Current language: texts and URLs. Uzbek (Latin) has no prefix, Russian lives under /ru/. */
final class Lang
{
    /** @var array<string,string> */
    private array $dict;

    public function __construct(public readonly string $code)
    {
        $this->dict = require ROOT . '/app/lang/' . ($code === 'ru' ? 'ru' : 'uz') . '.php';
    }

    /** @param array<string,string|int> $vars */
    public function t(string $key, array $vars = []): string
    {
        $s = $this->dict[$key] ?? $key;
        foreach ($vars as $k => $v) {
            $s = str_replace('{' . $k . '}', (string) $v, $s);
        }
        return $s;
    }

    public function url(string $path = '/'): string
    {
        return self::urlFor($this->code, $path);
    }

    public static function urlFor(string $lang, string $path = '/'): string
    {
        return ($lang === 'ru' ? '/ru' : '') . $path;
    }

    /** "12 990 000 so'm" / "12 990 000 сум" */
    public function price(?int $sum): string
    {
        if ($sum === null) {
            return '—';
        }
        return number_format($sum, 0, '', "\u{00A0}") . "\u{00A0}" . $this->t('sum');
    }
}
