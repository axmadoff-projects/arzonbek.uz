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

    /** "5 моделей" / "5 ta model": $base is models, stores or days. */
    public function count(string $base, int $n): string
    {
        if ($this->code !== 'ru') {
            return $this->t($base . '_1', ['n' => $n]);
        }
        $m10 = $n % 10;
        $m100 = $n % 100;
        $form = ($m10 === 1 && $m100 !== 11) ? '_1' : (($m10 >= 2 && $m10 <= 4 && ($m100 < 12 || $m100 > 14)) ? '_2' : '_5');
        return $this->t($base . $form, ['n' => $n]);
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
