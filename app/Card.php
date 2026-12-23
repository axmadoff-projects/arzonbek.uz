<?php
/**
 * A channel post as one square picture (1080×1080), drawn with GD: same header, same footer, everything centred.
 * $card = ['label' => string, 'items' => [['key','name','price','store','image']], 'boxes' => [[title, value]]]; 1, 2 or 5 items.
 */
declare(strict_types=1);

final class Card
{
    /** theme => [background, header text, pill, pill text, panel, ink, muted, accent, box] */
    private const THEMES = [
        'card' => [0x4335d6, 0xffffff, 0xffd166, 0x1d1a4a, 0xffffff, 0x14122b, 0x6b6a80, 0x4335d6, 0xf1f0fb],
        'light' => [0xeeedf6, 0x1d1a4a, 0x4335d6, 0xffffff, 0xffffff, 0x14122b, 0x6b6a80, 0x12a150, 0xf3f3f6],
    ];
    /** Drawn twice as large and shrunk, so round corners come out smooth. */
    private const S = 2;
    private GdImage $im;

    public static function ready(): bool { return function_exists('imagettftext'); }

    /** @return string|null JPEG bytes; null when this server cannot draw */
    public static function render(array $card, string $theme): ?string
    {
        if (!self::ready()) return null;
        // The font has no inch sign.
        array_walk_recursive($card, function (&$v) { if (is_string($v)) $v = str_replace('″', '"', $v); });
        $c = new self();
        [$bg, $head, $pill, $pillInk, $panel, $ink, $muted, $accent, $box] = self::THEMES[$theme] ?? self::THEMES['card'];
        $c->im = imagecreatetruecolor(1080 * self::S, 1080 * self::S);
        $c->rect(0, 0, 1080, 1080, 0, $bg);
        $c->text(540, 70, 30, 'Arzonbek', $head);
        $w = min(940, $c->width(24, $card['label']) + 64);
        $c->rect(540 - $w / 2, 96, $w, 68, 34, $pill);
        $c->text(540, 141, 24, $card['label'], $pillInk, true, $w - 40);
        $items = $card['items'];
        if (count($items) === 1) {
            $i = $items[0];
            $c->rect(50, 194, 980, 800, 36, $panel);
            $c->photo($i, 90, 214, 900, 390);
            $y = $c->lines(540, 658, 28, $i['name'], $ink, 900);
            $c->text(540, $y + 70, 56, $i['price'], $accent, true, 900);
            $c->text(540, $y + 118, 24, $i['store'], $muted, false, 900);
            $boxes = array_slice($card['boxes'] ?? [], 0, 2);
            $bw = count($boxes) === 1 ? 900 : 440;
            foreach ($boxes as $n => [$title, $value]) {
                $x = 90 + $n * 460;
                $c->rect($x, 862, $bw, 110, 22, $box);
                $c->text($x + $bw / 2, 903, 18, $title, $muted, false, $bw - 30);
                $c->text($x + $bw / 2, 950, 28, $value, $ink, true, $bw - 30);
            }
        } elseif (count($items) === 2) {
            foreach ($items as $n => $i) {
                $x = 40 + $n * 510;
                $c->rect($x, 194, 490, 800, 32, $panel);
                $c->photo($i, $x + 30, 224, 430, 440);
                $c->lines($x + 245, 730, 25, $i['name'], $ink, 440);
                $c->text($x + 245, 890, 36, $i['price'], $accent, true, 440);
                $c->text($x + 245, 942, 21, $i['store'], $muted, false, 440);
            }
            $c->rect(492, 396, 96, 96, 48, $pill);
            $c->text(540, 458, 30, 'VS', $pillInk);
        } else {
            foreach (array_slice($items, 0, 5) as $n => $i) {
                $y = 194 + $n * 162;
                $c->rect(50, $y, 980, 150, 26, $panel);
                $c->rect(76, $y + 47, 56, 56, 28, $box);
                $c->text(104, $y + 87, 24, (string) ($n + 1), $accent);
                $c->photo($i, 152, $y + 12, 126, 126);
                $two = count($c->wrap(21, $i['name'], 400)) > 1;
                $c->lines(505, $y + ($two ? 66 : 87), 21, $i['name'], $ink, 400);
                $c->text(1000, $y + 72, 28, $i['price'], $accent, true, 270, 'right');
                $c->text(1000, $y + 114, 19, $i['store'], $muted, false, 270, 'right');
            }
        }
        $c->text(540, 1048, 22, 'arzonbek.uz  ·  @arzonbek_uz', $head, false);
        $out = imagecreatetruecolor(1080, 1080);
        imagecopyresampled($out, $c->im, 0, 0, 0, 0, 1080, 1080, 1080 * self::S, 1080 * self::S);
        ob_start();
        imagejpeg($out, null, 90);
        return (string) ob_get_clean();
    }

    private static function font(bool $bold): string { return dirname(__DIR__) . '/assets/fonts/golos-' . ($bold ? 'extrabold' : 'medium') . '.ttf'; }

    private function width(float $size, string $s, bool $bold = true): float
    {
        $b = imagettfbbox($size, 0, self::font($bold), $s);
        return $b[2] - $b[0];
    }

    private function rect(float $x, float $y, float $w, float $h, float $r, int $color): void
    {
        [$x, $y, $w, $h, $r] = array_map(fn($v) => (int) round($v * self::S), [$x, $y, $w, $h, $r]);
        imagefilledrectangle($this->im, $x + $r, $y, $x + $w - $r - 1, $y + $h - 1, $color);
        imagefilledrectangle($this->im, $x, $y + $r, $x + $w - 1, $y + $h - $r - 1, $color);
        if ($r) foreach ([[$x + $r, $y + $r], [$x + $w - $r - 1, $y + $r], [$x + $r, $y + $h - $r - 1], [$x + $w - $r - 1, $y + $h - $r - 1]] as [$cx, $cy]) imagefilledellipse($this->im, $cx, $cy, $r * 2, $r * 2, $color);
    }

    /** One line, centred on $x (or ending there), made smaller until it fits $max. */
    private function text(float $x, float $y, float $size, string $s, int $color, bool $bold = true, float $max = 1000, string $align = 'center'): void
    {
        while ($size > 10 && $this->width($size, $s, $bold) > $max) $size -= 1;
        $w = $this->width($size, $s, $bold);
        imagettftext($this->im, $size * self::S, 0, (int) (($x - ($align === 'right' ? $w : $w / 2)) * self::S), (int) ($y * self::S), $color, self::font($bold), $s);
    }

    /** @return string[] at most two lines, the second cut with an ellipsis */
    private function wrap(float $size, string $s, float $max): array
    {
        $lines = [''];
        foreach (explode(' ', $s) as $word) {
            $try = trim(end($lines) . ' ' . $word);
            if (end($lines) !== '' && $this->width($size, $try) > $max) $lines[] = $word;
            else $lines[count($lines) - 1] = $try;
        }
        if (count($lines) > 2) $lines = [$lines[0], rtrim($lines[1]) . '…'];
        return $lines;
    }

    /** @return float the baseline of the last line */
    private function lines(float $x, float $y, float $size, string $s, int $color, float $max): float
    {
        foreach ($this->wrap($size, $s, $max) as $n => $line) $this->text($x, $last = $y + $n * $size * 1.7, $size, $line, $color, true, $max);
        return $last;
    }

    /** The model's photo inside a white box, keeping its proportions; our mascot when there is none. */
    private function photo(array $item, float $x, float $y, float $w, float $h): void
    {
        $src = @imagecreatefromstring(self::bytes($item)) ?: @imagecreatefrompng(dirname(__DIR__) . '/assets/icon-p-512.png');
        if (!$src) return;
        $k = min($w / imagesx($src), $h / imagesy($src));
        $nw = imagesx($src) * $k; $nh = imagesy($src) * $k;
        // White behind: store photos come on white, and a transparent picture must not turn black.
        $this->rect($x + ($w - $nw) / 2, $y + ($h - $nh) / 2, $nw, $nh, 0, 0xffffff);
        imagecopyresampled($this->im, $src, (int) (($x + ($w - $nw) / 2) * self::S), (int) (($y + ($h - $nh) / 2) * self::S), 0, 0, (int) ($nw * self::S), (int) ($nh * self::S), imagesx($src), imagesy($src));
    }

    private static function bytes(array $item): string
    {
        static $mem = [];
        // Our own thumbnail first: no request to the store.
        $local = dirname(__DIR__) . '/media/p/' . ($item['key'] ?? '') . '.webp';
        if (!empty($item['key']) && is_file($local)) return (string) file_get_contents($local);
        $url = (string) ($item['image'] ?? '');
        if (!str_starts_with($url, 'https://')) return '';
        if (!isset($mem[$url])) {
            try {
                require_once __DIR__ . '/Http.php';
                $bin = Http::get($url, ['http_timeout' => 6] + W::$config);
                $size = strlen($bin) <= 8 * 1048576 ? @getimagesizefromstring($bin) : false;
                $mem[$url] = $size && $size[0] <= 5000 && $size[1] <= 5000 ? $bin : '';
            } catch (RuntimeException) { $mem[$url] = ''; }
        }
        return $mem[$url];
    }
}
