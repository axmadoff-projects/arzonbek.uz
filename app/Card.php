<?php
/**
 * A channel post as one square picture (1080×1080), drawn with GD: same header, same footer, everything centred.
 * $card = ['label' => string, 'items' => [['key','name','price','store','file']], 'boxes' => [[title, value]]]; 1, 2, 3 or 5 items.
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
            $c->store(540, $y + 118, 24, $i['store'], $muted, 900);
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
                $c->store($x + 245, 942, 21, $i['store'], $muted, 440);
            }
            $c->rect(492, 396, 96, 96, 48, $pill);
            $c->text(540, 458, 30, 'VS', $pillInk);
        } else {
            $items = array_slice($items, 0, 5);
            // Three rows get taller, so the photos fill the picture.
            $step = count($items) > 3 ? 162 : 268;
            foreach ($items as $n => $i) {
                $y = 194 + $n * $step;
                $hh = $step - 12;
                $mid = $y + $hh / 2;
                $c->rect(50, $y, 980, $hh, 26, $panel);
                $c->rect(76, $mid - 28, 56, 56, 28, $box);
                $c->text(104, $mid + 12, 24, (string) ($n + 1), $accent);
                $c->photo($i, 152, $y + 12, $hh - 24, $hh - 24);
                $left = 152 + $hh - 24;
                $room = 700 - $left;
                $two = count($c->wrap(21, $i['name'], $room)) > 1;
                $c->lines($left + $room / 2, $mid + ($two ? -9 : 12), 21, $i['name'], $ink, $room);
                $c->text(1000, $mid - 3, 28, $i['price'], $accent, true, 270, 'right');
                $c->store(1000, $mid + 39, 19, $i['store'], $muted, 270, 'right');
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

    /** The logo file of the store with this name, or ''. */
    public static function logo(string $name): string
    {
        foreach (W::$config['stores'] ?? [] as $id => $s) {
            if ($s['name'] === $name && is_file($f = dirname(__DIR__) . "/assets/logos/stores/$id.png")) return $f;
        }
        return '';
    }

    /** A store's name with its logo in front; only the name when we have no logo. */
    private function store(float $x, float $y, float $size, string $name, int $color, float $max, string $align = 'center'): void
    {
        $file = self::logo($name);
        $logo = $file !== '' ? @imagecreatefrompng($file) : false;
        if (!$logo) { $this->text($x, $y, $size, $name, $color, false, $max, $align); return; }
        $d = round($size * 1.6); $gap = 8;
        $w = min($this->width($size, $name, false), $max - $d - $gap);
        $left = $align === 'right' ? $x - $w - $d - $gap : $x - ($w + $d + $gap) / 2;
        $ly = $y - $size / 2 - $d / 2;
        $this->rect($left, $ly, $d, $d, 0, 0xffffff);
        imagecopyresampled($this->im, $logo, (int) ($left * self::S), (int) ($ly * self::S), 0, 0, (int) ($d * self::S), (int) ($d * self::S), imagesx($logo), imagesy($logo));
        $this->text($left + $d + $gap + $w / 2, $y, $size, $name, $color, false, $w + 1);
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
        // Only a photo that Photo::good() has passed is ever drawn.
        $file = (string) ($item['file'] ?? '');
        return $file !== '' && is_file($file) ? (string) file_get_contents($file) : '';
    }
}
