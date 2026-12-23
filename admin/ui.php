<?php
/**
 * Admin building blocks: tiles, charts (inline SVG, drawn on the server), bars, status badges.
 * Charts follow one system: thin marks, 4px rounded bar ends on the baseline, 2px gaps, recessive grid,
 * a hover tooltip (data-tip, admin.js) and a table view under every chart.
 */
declare(strict_types=1);
if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) { http_response_code(404); exit; }

function a_e(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function a_n(int|float $n): string { return number_format((float) $n, 0, '', "\u{00A0}"); }
function a_day(string $d): string { return date('d.m', strtotime($d)); }

/** KPI tile: label, value, optional change against the previous period (good when up unless $upIsBad). */
function a_tile(string $label, string $value, ?float $delta = null, string $sub = '', bool $upIsBad = false): string
{
    $d = '';
    if ($delta !== null) {
        $good = $upIsBad ? $delta < 0 : $delta > 0;
        $cls = abs($delta) < 0.5 ? 'flat' : ($good ? 'up' : 'down');
        $arrow = $cls === 'flat' ? '→' : ($delta > 0 ? '↑' : '↓');
        $d = '<span class="tile__d tile__d--' . $cls . '"><span aria-hidden="true">' . $arrow . '</span> ' . ($delta > 0 ? '+' : '') . round($delta) . '% <small>к прошлым 7 дням</small></span>';
    }
    return '<div class="tile"><span class="tile__l">' . a_e($label) . '</span><b class="tile__v">' . a_e($value) . '</b>' . $d . ($sub ? '<span class="tile__s">' . a_e($sub) . '</span>' : '') . '</div>';
}

/** Percent change, null when there is nothing to compare with. */
function a_delta(int $now, int $before): ?float { return $before > 0 ? ($now - $before) / $before * 100 : null; }

/** Nice axis maximum and 3 ticks. */
function a_scale(int $max): array
{
    if ($max <= 4) return [4, [0, 2, 4]];
    $p = 10 ** floor(log10($max));
    foreach ([1, 2, 2.5, 5, 10] as $m) if ($m * $p >= $max) { $top = (int) ($m * $p); break; }
    return [$top, [0, (int) ($top / 2), $top]];
}

/**
 * Column chart of one series per day. $rows: day => value.
 */
function a_columns(array $rows, string $name, string $color = 'var(--c1)'): string
{
    $w = 1100; $h = 260; $l = 36; $b = 26; $t = 10;
    $n = max(1, count($rows));
    [$top, $ticks] = a_scale(max($rows ?: [0]));
    $pw = $w - $l - 4; $ph = $h - $b - $t;
    $slot = $pw / $n; $bw = max(3, $slot - 2);
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . a_e($name) . '">';
    foreach ($ticks as $tk) {
        $y = $t + $ph - $tk / $top * $ph;
        $svg .= '<line class="grid" x1="' . $l . '" x2="' . $w . '" y1="' . $y . '" y2="' . $y . '"/><text class="ax" x="' . ($l - 6) . '" y="' . ($y + 4) . '" text-anchor="end">' . a_n($tk) . '</text>';
    }
    $i = 0;
    foreach ($rows as $day => $v) {
        $x = $l + $i * $slot + 1;
        $bh = $v > 0 ? max(2, $v / $top * $ph) : 0;
        $y = $t + $ph - $bh;
        $r = min(4, $bw / 2, $bh);
        $tip = a_day((string) $day) . ': ' . a_n($v) . ' — ' . $name;
        // Hit target: the whole column height, wider than the bar.
        $svg .= '<g class="hit" data-tip="' . a_e($tip) . '"><rect class="hitbox" x="' . ($l + $i * $slot) . '" y="' . $t . '" width="' . $slot . '" height="' . $ph . '"/>';
        if ($bh > 0) $svg .= '<path fill="' . $color . '" d="M' . $x . ' ' . ($t + $ph) . 'V' . ($y + $r) . 'Q' . $x . ' ' . $y . ' ' . ($x + $r) . ' ' . $y . 'H' . ($x + $bw - $r) . 'Q' . ($x + $bw) . ' ' . $y . ' ' . ($x + $bw) . ' ' . ($y + $r) . 'V' . ($t + $ph) . 'Z"/>';
        $svg .= '</g>';
        if ($i % 5 === 0 || $i === $n - 1) $svg .= '<text class="ax" x="' . ($x + $bw / 2) . '" y="' . ($h - 8) . '" text-anchor="middle">' . a_day((string) $day) . '</text>';
        $i++;
    }
    return $svg . '<line class="base" x1="' . $l . '" x2="' . $w . '" y1="' . ($t + $ph) . '" y2="' . ($t + $ph) . '"/></svg>';
}

/**
 * Line chart, up to 3 series in the same unit. $series: name => [color, [day => value]]. Ends are labelled with the name.
 */
function a_lines(array $series): string
{
    $w = 1100; $h = 280; $l = 40; $r = 130; $b = 26; $t = 12;
    $days = array_keys(reset($series)[1]);
    $n = max(2, count($days));
    $max = 0;
    foreach ($series as [, $pts]) $max = max($max, max($pts ?: [0]));
    [$top, $ticks] = a_scale($max);
    $pw = $w - $l - $r; $ph = $h - $b - $t;
    $X = fn(int $i) => $l + $i / ($n - 1) * $pw;
    $Y = fn(int $v) => $t + $ph - $v / $top * $ph;
    $svg = '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="' . a_e(implode(', ', array_keys($series))) . '">';
    foreach ($ticks as $tk) $svg .= '<line class="grid" x1="' . $l . '" x2="' . ($w - $r) . '" y1="' . $Y($tk) . '" y2="' . $Y($tk) . '"/><text class="ax" x="' . ($l - 6) . '" y="' . ($Y($tk) + 4) . '" text-anchor="end">' . a_n($tk) . '</text>';
    foreach ($days as $i => $d) if ($i % 5 === 0 || $i === $n - 1) $svg .= '<text class="ax" x="' . $X($i) . '" y="' . ($h - 8) . '" text-anchor="middle">' . a_day((string) $d) . '</text>';
    $ends = [];
    foreach ($series as $name => [$color, $pts]) {
        $d = '';
        foreach (array_values($pts) as $i => $v) $d .= ($i ? 'L' : 'M') . round($X($i), 1) . ' ' . round($Y((int) $v), 1);
        $svg .= '<path class="line" stroke="' . $color . '" d="' . $d . '"/>';
        $last = (int) end($pts);
        $ends[] = [$Y($last), $name, $color, $last];
    }
    // End labels, pushed apart when they would overlap.
    usort($ends, fn($a, $b) => $a[0] <=> $b[0]);
    for ($i = 1; $i < count($ends); $i++) if ($ends[$i][0] - $ends[$i - 1][0] < 16) $ends[$i][0] = $ends[$i - 1][0] + 16;
    // Lines lying on the baseline must not push their labels down onto the dates.
    $over = $ends ? end($ends)[0] - ($t + $ph) : 0;
    if ($over > 0) foreach ($ends as &$end) $end[0] -= $over;
    unset($end);
    foreach ($ends as [$y, $name, $color, $v]) $svg .= '<circle cx="' . ($w - $r) . '" cy="' . $Y($v) . '" r="4" fill="' . $color . '" stroke="#fff" stroke-width="2"/><text class="lbl" x="' . ($w - $r + 10) . '" y="' . ($y + 4) . '">' . a_e($name) . ' ' . a_n($v) . '</text>';
    // Hover: one hit column per day with every series in the tooltip.
    foreach ($days as $i => $d) {
        $tip = a_day((string) $d);
        foreach ($series as $name => [, $pts]) $tip .= ' · ' . $name . ': ' . a_n((int) $pts[$d]);
        $svg .= '<g class="hit hit--x" data-tip="' . a_e($tip) . '"><rect class="hitbox" x="' . ($X($i) - $pw / ($n - 1) / 2) . '" y="' . $t . '" width="' . ($pw / ($n - 1)) . '" height="' . $ph . '"/><line class="cross" x1="' . $X($i) . '" x2="' . $X($i) . '" y1="' . $t . '" y2="' . ($t + $ph) . '"/></g>';
    }
    return $svg . '</svg>';
}

/** Legend for 2+ series. */
function a_legend(array $items): string
{
    $h = '<ul class="legend">';
    foreach ($items as $name => $color) $h .= '<li><i style="background:' . $color . '"></i>' . a_e($name) . '</li>';
    return $h . '</ul>';
}

/** Horizontal bars (HTML): label => value. $links: label => url. */
function a_hbars(array $data, array $links = [], string $unit = ''): string
{
    if (!$data) return '<p class="empty">Пока нет данных.</p>';
    $max = max($data) ?: 1;
    $h = '<ul class="hbars' . ($links ? ' hbars--stack' : '') . '">';
    foreach ($data as $label => $v) {
        $name = isset($links[$label]) ? '<a href="' . a_e($links[$label]) . '">' . a_e((string) $label) . '</a>' : a_e((string) $label);
        $h .= '<li data-tip="' . a_e($label . ': ' . a_n($v) . $unit) . '"><span class="hbars__n">' . $name . '</span><span class="hbars__t"><i style="width:' . max(1, round($v / $max * 100, 1)) . '%"></i></span><b>' . a_n($v) . '</b></li>';
    }
    return $h . '</ul>';
}

/** Table view of a chart: header row + rows. */
function a_table(array $head, array $rows, string $summary = 'Таблица'): string
{
    $h = '<details class="tview"><summary>' . a_e($summary) . '</summary><div class="tbl"><table><tr>';
    foreach ($head as $c) $h .= '<th>' . a_e($c) . '</th>';
    $h .= '</tr>';
    foreach ($rows as $r) { $h .= '<tr>'; foreach ($r as $c) $h .= '<td>' . a_e((string) $c) . '</td>'; $h .= '</tr>'; }
    return $h . '</table></div></details>';
}

/** Status badge with icon and word (never colour alone): good, warn, bad. */
function a_status(string $s, string $text): string
{
    $icon = ['good' => '<path d="M5 12.5l4.2 4L19 7"/>', 'warn' => '<path d="M12 7v6M12 16.5v.5"/>', 'bad' => '<path d="M7 7l10 10M17 7L7 17"/>'][$s] ?? '';
    return '<span class="st st--' . $s . '"><svg viewBox="0 0 24 24" aria-hidden="true">' . $icon . '</svg>' . a_e($text) . '</span>';
}

/** Price history sparkline for a product page in the admin. */
function a_spark(array $pts): string
{
    if (count($pts) < 2) return '<p class="empty">История цены появится через пару дней.</p>';
    $w = 520; $h = 120; $p = 8;
    $min = min($pts); $max = max($pts); $span = max(1, $max - $min);
    $i = 0; $n = count($pts); $d = '';
    foreach ($pts as $v) { $d .= ($i ? 'L' : 'M') . round($p + $i / ($n - 1) * ($w - 2 * $p), 1) . ' ' . round($h - $p - ($v - $min) / $span * ($h - 2 * $p), 1); $i++; }
    return '<svg class="chart" viewBox="0 0 ' . $w . ' ' . $h . '" role="img" aria-label="История минимальной цены"><path class="line" stroke="var(--c1)" d="' . $d . '"/></svg>'
        . '<p class="muted">Минимум ' . a_n($min) . ' · максимум ' . a_n($max) . ' · дней: ' . $n . '</p>';
}
