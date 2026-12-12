<?php
declare(strict_types=1);

namespace App;

/** URLs of public pages. Uzbek has no prefix; Russian lives under /ru/. */
final class Url
{
    public const CHEAP = ['uz' => 'arzon', 'ru' => 'deshevle'];
    public const SEARCH = ['uz' => 'qidiruv', 'ru' => 'poisk'];
    public const ABOUT = ['uz' => 'haqida', 'ru' => 'o-proekte'];

    public static function about(string $lang): string
    {
        return Lang::urlFor($lang, '/' . self::ABOUT[$lang] . '/');
    }

    /** @param array<string,mixed> $cat a categories row, or a model row with slug_uz/slug_ru */
    public static function category(string $lang, array $cat): string
    {
        return Lang::urlFor($lang, '/' . $cat[$lang === 'ru' ? 'slug_ru' : 'slug_uz'] . '/');
    }

    /** @param array<string,mixed> $m a model row joined with its category slugs */
    public static function model(string $lang, array $m): string
    {
        return Lang::urlFor($lang, '/' . $m[$lang === 'ru' ? 'slug_ru' : 'slug_uz'] . '/' . $m['slug'] . '/');
    }

    public static function brand(string $lang, string $slug): string
    {
        return Lang::urlFor($lang, '/brend/' . $slug . '/');
    }

    public static function cheap(string $lang): string
    {
        return Lang::urlFor($lang, '/' . self::CHEAP[$lang] . '/');
    }

    public static function search(string $lang, string $q = ''): string
    {
        return Lang::urlFor($lang, '/' . self::SEARCH[$lang] . '/') . ($q !== '' ? '?q=' . rawurlencode($q) : '');
    }

    /** @return array<string,string> hreflang => path, for a page given as fn(lang) => path */
    public static function alternates(callable $path): array
    {
        return ['uz' => $path('uz'), 'ru' => $path('ru'), 'x-default' => $path('uz')];
    }

    public static function bot(string $start = ''): string
    {
        return 'https://t.me/arzonbek_bot' . ($start !== '' ? '?start=' . rawurlencode($start) : '');
    }
}
