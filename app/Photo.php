<?php
/**
 * The only photos a channel post may carry: the whole product on a white or empty background, big enough to stay sharp.
 * A store picture that passes is cut to the product and kept in storage/photos; one that does not is remembered as bad.
 */
declare(strict_types=1);

final class Photo
{
    /** Downloads one request may spend: the admin page draws every post type at once. */
    private const BUDGET = 40;
    /** @var (callable(array): ?array)|null tests stand in for the network */
    public static $source = null;
    private static int $spent = 0;
    private static array $mem = [];

    /** @return array{file:string,url:string}|null the cheapest offer's usable photo first */
    public static function good(array $p): ?array
    {
        if (self::$source) return (self::$source)($p);
        $urls = [];
        // Stores in home_photo_skip upload text-filled infographics on white: the pixels cannot tell them apart.
        foreach (Catalog::offers($p) as $s => $o) if (!in_array($s, W::$config['home_photo_skip'] ?? [], true)) $urls[] = (string) ($o['image'] ?? '');
        foreach (array_unique($urls) as $url) if (str_starts_with($url, 'https://') && ($file = self::fetch($url))) return ['file' => $file, 'url' => $url];
        return null;
    }

    private static function fetch(string $url): ?string
    {
        if (array_key_exists($url, self::$mem)) return self::$mem[$url];
        $dir = W::$config['storage'] . '/photos';
        $base = $dir . '/' . md5($url);
        if (is_file("$base.jpg")) return self::$mem[$url] = "$base.jpg";
        if (is_file("$base.bad") && filemtime("$base.bad") > time() - 7 * 86400) return self::$mem[$url] = null;
        if (self::$spent++ >= self::BUDGET) return null;
        try {
            require_once __DIR__ . '/Http.php';
            $bin = Http::get($url, ['http_timeout' => 6] + W::$config);
        } catch (RuntimeException) { return self::$mem[$url] = null; } // the store may answer next time
        if (!is_dir($dir)) @mkdir($dir, 0775, true);
        $jpg = strlen($bin) <= 8 * 1048576 ? self::clean($bin) : null;
        if ($jpg === null) { @touch("$base.bad"); return self::$mem[$url] = null; }
        return self::$mem[$url] = file_put_contents("$base.jpg", $jpg) ? "$base.jpg" : null;
    }

    /** @return string|null the product cut out on white as JPEG; null when the picture is not good enough */
    public static function clean(string $bin): ?string
    {
        $size = @getimagesizefromstring($bin);
        if (!$size || max($size[0], $size[1]) < 500 || min($size[0], $size[1]) < 200 || max($size[0], $size[1]) > 3000) return null;
        if (!($src = @imagecreatefromstring($bin))) return null;
        [$w, $h] = [imagesx($src), imagesy($src)];
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, 0xffffff);
        imagecopy($im, $src, 0, 0, 0, 0, $w, $h); // a transparent picture lands on white
        $k = 200 / max($w, $h);
        $sw = max(1, (int) round($w * $k)); $sh = max(1, (int) round($h * $k));
        $small = imagecreatetruecolor($sw, $sh);
        imagecopyresampled($small, $im, 0, 0, 0, 0, $sw, $sh, $w, $h);
        $edge = 0; $white = 0; $x0 = $sw; $y0 = $sh; $x1 = -1; $y1 = -1;
        for ($y = 0; $y < $sh; $y++) for ($x = 0; $x < $sw; $x++) {
            $c = imagecolorat($small, $x, $y);
            $light = (($c >> 16) & 255) >= 238 && (($c >> 8) & 255) >= 238 && ($c & 255) >= 238;
            if ($x === 0 || $y === 0 || $x === $sw - 1 || $y === $sh - 1) { $edge++; $white += $light ? 1 : 0; }
            if (!$light) { $x0 = min($x0, $x); $y0 = min($y0, $y); $x1 = max($x1, $x); $y1 = max($y1, $y); }
        }
        // A coloured backdrop, or a product cut off by the frame.
        if ($white < $edge * 0.95 || $x1 < 0) return null;
        // A small product on a large canvas turns to mush when enlarged.
        if (max($x1 - $x0 + 1, $y1 - $y0 + 1) / $k < 380) return null;
        $pad = (int) (max($w, $h) * 0.02);
        $cx = max(0, (int) floor($x0 / $k) - $pad); $cy = max(0, (int) floor($y0 / $k) - $pad);
        $cw = min($w, (int) ceil(($x1 + 1) / $k) + $pad) - $cx; $ch = min($h, (int) ceil(($y1 + 1) / $k) + $pad) - $cy;
        $out = imagecreatetruecolor($cw, $ch);
        imagecopy($out, $im, 0, 0, $cx, $cy, $cw, $ch);
        ob_start();
        imagejpeg($out, null, 93);
        return (string) ob_get_clean();
    }
}
