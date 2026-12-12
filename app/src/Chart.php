<?php
declare(strict_types=1);

namespace App;

/** Server-rendered SVG step chart of the lowest price per day. No JavaScript needed. */
final class Chart
{
    /** @param list<array{day:string, min_price:int}> $points */
    public static function svg(array $points, Lang $L, int $w = 720, int $h = 220): string
    {
        if (count($points) < 2) {
            return '';
        }
        $pad = ['l' => 8, 'r' => 8, 't' => 16, 'b' => 26];
        $prices = array_column($points, 'min_price');
        $min = min($prices);
        $max = max($prices);
        if ($max === $min) {
            $max = $min + max(1, (int) ($min * 0.02));
        }
        $t0 = strtotime($points[0]['day']);
        $t1 = max($t0 + 86400, strtotime($points[count($points) - 1]['day']));
        $x = static fn (string $d) => $pad['l'] + (strtotime($d) - $t0) / ($t1 - $t0) * ($w - $pad['l'] - $pad['r']);
        $y = static fn (int $p) => $pad['t'] + (1 - ($p - $min) / ($max - $min)) * ($h - $pad['t'] - $pad['b']);
        $d = '';
        foreach ($points as $i => $pt) {
            $px = round($x($pt['day']), 1);
            $py = round($y($pt['min_price']), 1);
            $d .= $i === 0 ? "M$px $py" : " H$px V$py";
        }
        $d .= ' H' . ($w - $pad['r']);
        $area = $d . ' V' . ($h - $pad['b']) . ' H' . $pad['l'] . ' Z';
        $lowI = array_search($min, $prices, true);
        $lx = round($x($points[$lowI]['day']), 1);
        $ly = round($y($min), 1);
        $label = static fn (string $day) => date('d.m', strtotime($day));
        $title = e($L->t('chart_title'));
        return '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . $title . '">'
            . '<path class="chart-area" d="' . $area . '"/>'
            . '<path class="chart-line" d="' . $d . '"/>'
            . '<circle class="chart-low" cx="' . $lx . '" cy="' . $ly . '" r="4"/>'
            . '<text class="chart-lbl" x="' . ($lx > $w * 0.7 ? $lx - 10 : $lx + 10) . '" y="' . ($ly > $h / 2 ? $ly - 14 : $ly + 20) . '"' . ($lx > $w * 0.7 ? ' text-anchor="end"' : '') . '>' . e($L->price($min)) . '</text>'
            . '<text class="chart-axis" x="' . $pad['l'] . '" y="' . ($h - 6) . '">' . $label($points[0]['day']) . '</text>'
            . '<text class="chart-axis" x="' . ($w - $pad['r']) . '" y="' . ($h - 6) . '" text-anchor="end">' . $label($points[count($points) - 1]['day']) . '</text>'
            . '</svg>';
    }
}
