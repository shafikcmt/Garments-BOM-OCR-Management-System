<?php

namespace App\Support;

use App\Services\ProductionOverviewService;
use App\Services\ProductionQualityShipmentService;
use Carbon\Carbon;

/**
 * The production charts as plain SVG. Drawn on the server, so the Overview page, the Machine
 * Efficiency page and the PDF show the same picture and need no chart library.
 * On a page the shapes carry a data-tip text for the hover box; a PDF reader ignores it.
 */
final class ProductionCharts
{
    public const BLUE = '#1f5fa8';

    public const ORANGE = '#d9822b';

    public const GREY = '#8a97b1';

    public const STATUS = ['success' => '#16a34a', 'warning' => '#f59e0b', 'danger' => '#dc2626', 'secondary' => '#94a3b8'];

    private const LEFT = 40;

    private const BOTTOM = 24;

    /** Output against plan, day by day. */
    public static function output(iterable $daily, int $w, int $h): string
    {
        $rows = collect($daily)->values();

        return self::lines($w, $h, 'Daily sewing output against plan', $rows->map(fn ($r) => Carbon::parse($r['date'])->format('j'))->all(), [
            ['values' => $rows->pluck('output')->all(), 'color' => self::BLUE, 'area' => '#e3edfb'],
            ['values' => $rows->pluck('dpr_plan')->all(), 'color' => self::GREY, 'dashed' => true],
        ], $rows->map(fn ($r) => $r['label']."\nOutput ".number_format($r['output']).($r['pct'] === null ? '' : ' ('.$r['pct'].'%)')."\nPlan ".number_format($r['dpr_plan']))->all(),
            fn ($v) => $v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : (string) $v);
    }

    /** All lines (DPR) and, when the Machine Efficiency Excel is there, the lines that ran, against the target. */
    public static function efficiency(iterable $daily, array $machine, int $w, int $h): string
    {
        $rows = collect($daily)->values();
        $has = $machine['has_data'];
        $run = fn ($r) => $has ? ($machine['daily'][$r['date']]['eff'] ?? null) : null;
        $second = $has ? ['values' => $rows->map($run)->all(), 'color' => self::ORANGE] : ['values' => $rows->pluck('eff_plan')->all(), 'color' => self::GREY, 'dashed' => true];

        return self::lines($w, $h, 'Daily efficiency', $rows->map(fn ($r) => Carbon::parse($r['date'])->format('j'))->all(),
            [['values' => $rows->pluck('eff')->all(), 'color' => self::BLUE], $second],
            $rows->map(fn ($r) => $r['label']."\nAll lines ".self::pct($r['eff']).($has ? "\nRunning lines ".($run($r) === null ? 'no Excel yet' : self::pct($run($r))) : "\nPlan ".self::pct($r['eff_plan'])))->all(),
            fn ($v) => $v.'%', $has ? $machine['target'] : null);
    }

    /** Zero-output lines of each day, stacked by reason. */
    public static function stopped(array $machine, int $w, int $h): string
    {
        $tips = $machine['daily']->map(fn ($d) => $d['label']."\n".(collect($d['stopped'])->map(fn ($lines, $k) => $machine['reasons'][$k]['name'].': line '.implode(', ', $lines))->implode("\n") ?: 'No zero-output line'));

        return self::columns($w, $h, 'Zero-output lines per day by reason', $machine['daily']->pluck('day')->all(), $tips->values()->all(), max(1, $machine['daily']->max('zero')), fn ($v) => $v,
            function (int $i, float $mid, float $band, callable $y) use ($machine) {
                $day = $machine['daily']->values()[$i];
                $bw = min(26, $band - 4);
                $from = 0;
                $svg = '';
                foreach ($machine['reasons'] as $key => $reason) {
                    if ($n = count($day['stopped'][$key] ?? [])) {
                        $svg .= sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="2" fill="%s"/>', $mid - $bw / 2, $y($from + $n) + 1, $bw, $y($from) - $y($from + $n) - 2, $reason['color']);
                        $from += $n;
                    }
                }

                return $svg;
            });
    }

    /** Output as % of plan for every line, coloured by status, with a mark at 100%. */
    public static function achievement(iterable $lines, int $w, int $h): string
    {
        $rows = collect($lines)->values();

        return self::columns($w, $h, 'Line achievement, % of plan', $rows->pluck('line')->all(),
            $rows->map(fn ($l) => 'Line '.$l['line'].': '.self::pct($l['pct'])."\nOutput ".number_format($l['output']).' of '.number_format($l['plan'])."\nZero-output days ".$l['zero'])->all(),
            min(150, max(110, (float) $rows->max('pct'))), fn ($v) => $v.'%',
            fn (int $i, float $mid, float $band, callable $y) => self::bar($mid, min(24, $band - 4), $y($rows[$i]['pct'] ?? 0), $y(0), self::STATUS[ProductionOverviewService::status($rows[$i]['pct'])[1]]),
            fn (callable $y) => self::rule($w, $y(100), '#0f1b4d'));
    }

    /** Plan and output of every line on one day. */
    public static function lineDay(iterable $lines, int $w, int $h): string
    {
        $rows = collect($lines)->values();

        return self::columns($w, $h, 'Line-wise plan and output', $rows->pluck('line')->all(),
            $rows->map(fn ($l) => 'Line '.$l['line'].($l['style'] ? ', '.$l['style'] : '')."\nOutput ".number_format($l['output']).' of '.number_format($l['plan']).($l['reason'] ? "\n".$l['reason'] : ''))->all(),
            max(1, $rows->max('plan'), $rows->max('output')), fn ($v) => number_format($v),
            function (int $i, float $mid, float $band, callable $y) use ($rows) {
                $bw = min(12, ($band - 5) / 2);
                $l = $rows[$i];

                return self::bar($mid - $bw / 2 - 1, $bw, $y($l['output']), $y(0), self::BLUE).self::bar($mid + $bw / 2 + 1, $bw, $y($l['plan']), $y(0), '#a9b9d3')
                    .($l['output'] > 0 ? '' : self::text($mid - $bw / 2 - 1, $y(0) - 5, '0', 'middle', '#b42318', true));
            });
    }

    /** Output of each day as a column in its status colour, with the plan as a line over it. */
    public static function outputColumns(iterable $daily, int $w, int $h): string
    {
        $rows = collect($daily)->values();
        $points = [];

        return self::columns($w, $h, 'Daily sewing output against plan', $rows->map(fn ($r) => Carbon::parse($r['date'])->format('j'))->all(),
            $rows->map(fn ($r) => $r['label']."\nOutput ".number_format($r['output'])."\nPlan ".number_format($r['dpr_plan']))->all(),
            max(1, (float) $rows->max('output'), (float) $rows->max('dpr_plan')), fn ($v) => $v >= 1000 ? rtrim(rtrim(number_format($v / 1000, 1), '0'), '.').'k' : (string) $v,
            function (int $i, float $mid, float $band, callable $y) use ($rows, &$points) {
                $points[] = round($mid, 1).','.round($y($rows[$i]['dpr_plan']), 1);

                return self::bar($mid, min(24, $band - 5), $y($rows[$i]['output']), $y(0), self::STATUS[ProductionOverviewService::status($rows[$i]['pct'])[1]]);
            },
            function (callable $y) use (&$points) {
                return count($points) < 2 ? '' : '<polyline points="'.implode(' ', $points).'" fill="none" stroke="#0f1b4d" stroke-width="2" stroke-dasharray="5 4"/>';
            });
    }

    /**
     * Names on the left with one bar per number, for names too long to stand under a column.
     *
     * @param  list<array{name: string, bars: list<array{value: int|float|null, color: string, label: string}>}>  $rows
     */
    public static function rows(array $rows, string $name, int $w, int $h, int $left = 150): string
    {
        $right = 62; // room for the number at the end of the longest bar
        $max = max(1, ...array_map(fn ($r) => max(0, ...array_map(fn ($b) => (float) $b['value'], $r['bars'])), $rows ?: [['bars' => [['value' => 0]]]]));
        $band = min(46, $h / max(1, count($rows)));
        $svg = sprintf('<line x1="%d" x2="%d" y1="0" y2="%.1f" stroke="#cfd9ec" stroke-width="1"/>', $left, $left, $band * count($rows));
        foreach ($rows as $i => $row) {
            $bh = min(15, ($band - 6) / max(1, count($row['bars'])));
            $size = $bh < 11 ? 9 : 11;
            $top = $band * $i + ($band - $bh * count($row['bars'])) / 2;
            $svg .= self::text($left - 7, $band * ($i + .5) + 4, mb_strimwidth($row['name'], 0, 23, '…'), 'end', '#1b2b4f', false, 11);
            foreach ($row['bars'] as $j => $b) {
                $y = $top + $bh * $j;
                $width = (float) $b['value'] / $max * ($w - $left - $right);
                if ($width >= 0.5) {
                    $svg .= sprintf('<rect x="%d" y="%.1f" width="%.1f" height="%.1f" fill="%s"/>', $left, $y, $width, $bh - 1.5, $b['color']);
                }
                $svg .= self::text($left + $width + 5, $y + $bh / 2 + $size * .3, $b['label'], 'start', '#34456b', false, $size);
            }
        }

        return self::svg($w, $h, $name, $svg);
    }

    /** Efficiency of the days each line ran, against the target. */
    public static function runningByLine(array $machine, int $w, int $h): string
    {
        $rows = $machine['lines']->values();

        return self::columns($w, $h, 'Running efficiency by line', $rows->pluck('line')->all(), $rows->map(fn ($l) => 'Line '.$l['line'].': '.self::pct($l['eff'])."\nOutput ".number_format($l['output'])."\nZero-output days ".$l['zero'])->all(),
            max($machine['target'] * 1.15, (float) $rows->max('eff')), fn ($v) => $v.'%',
            fn (int $i, float $mid, float $band, callable $y) => self::bar($mid, min(24, $band - 4), $y($rows[$i]['eff'] ?? 0), $y(0), ($rows[$i]['eff'] ?? 0) >= $machine['target'] ? '#0f1b4d' : '#6f9bd1'),
            fn (callable $y) => self::target($w, $y, $machine['target']));
    }

    /** DHU of each day or line, coloured by how far it is from the goal. @param iterable<array{x: string, name: string, dhu: ?float, check: int, defects: int}> $rows */
    public static function dhu(iterable $rows, float $target, string $name, int $w, int $h): string
    {
        $rows = collect($rows)->values();

        return self::columns($w, $h, $name, $rows->pluck('x')->all(),
            $rows->map(fn ($r) => $r['name'].': '.($r['dhu'] === null ? '—' : $r['dhu'].'%')."\n".number_format($r['defects']).' defects in '.number_format($r['check']).' checked')->all(),
            max($target * 1.3, (float) $rows->max('dhu')), fn ($v) => $v.'%',
            fn (int $i, float $mid, float $band, callable $y) => self::bar($mid, min(24, $band - 4), $y($rows[$i]['dhu'] ?? 0), $y(0), self::STATUS[ProductionQualityShipmentService::dhuTone($rows[$i]['dhu'])]),
            fn (callable $y) => self::rule($w, $y($target), '#0f1b4d'));
    }

    /** Share of each zero-output reason, with the total in the middle. */
    public static function donut(array $machine, int $size = 180): string
    {
        $total = max(1, $machine['kpi']['zero']);
        $svg = '';
        $at = 0.0;
        foreach ($machine['reasons'] as $r) {
            $part = $r['count'] / $total;
            $svg .= self::arc(90, 90, 70, $at, $at + $part, $r['color'], 24, count($machine['reasons']) > 1 ? 0.004 : 0, $r['name']."\n".$r['count'].' line-days on '.$r['lines'].' line(s)');
            $at += $part;
        }

        return self::svg(180, 180, 'Zero-output line-days by reason', $svg.self::text(90, 94, (string) $machine['kpi']['zero'], 'middle', '#0f1b4d', true, 32).self::text(90, 113, 'line-days', 'middle', '#5d6a89', false, 13), $size, $size);
    }

    /** A small progress ring with its percentage inside. */
    public static function ring(?float $pct, string $color, int $size = 62): string
    {
        return self::svg(62, 62, self::pct($pct), self::arc(31, 31, 26, 0, 1, '#e8edf7', 7).self::arc(31, 31, 26, 0, min(1, max(0, (float) $pct / 100)), $color, 7)
            .self::text(31, 35, self::pct($pct), 'middle', '#0f1b4d', true, 12), $size, $size);
    }

    /** A tiny trend without axes: a line, or bars for counts. @param list<int|float|null> $values */
    public static function spark(array $values, bool $bars = false, int $w = 120, int $h = 44): string
    {
        $values = array_map(fn ($v) => (float) $v, array_values($values));
        $count = count($values);
        if ($count < 2) {
            return '';
        }
        $max = max(1, ...$values);
        $y = fn ($v) => round($h - 2 - $v / $max * ($h - 6), 1);

        if ($bars) {
            $band = $w / $count;
            $svg = implode('', array_map(fn ($i, $v) => $v > 0 ? sprintf('<rect x="%.1f" y="%.1f" width="%.1f" height="%.1f" rx="1" fill="%s"/>', $i * $band, $y($v), max(1, $band - 1.5), $h - 2 - $y($v), self::BLUE) : '', array_keys($values), $values));
        } else {
            $points = array_map(fn ($i, $v) => round($i * $w / ($count - 1), 1).','.$y($v), array_keys($values), $values);
            $svg = '<path d="M0,'.$h.' L'.implode(' L', $points).' L'.$w.','.$h.' Z" fill="#dfeafb"/><polyline points="'.implode(' ', $points).'" fill="none" stroke="'.self::BLUE.'" stroke-width="2"/>';
        }

        return self::svg($w, $h, '', $svg, $w, $h);
    }

    /** Cell colours of the line-by-day table: light blue is low, dark blue is high. */
    public static function shade(float $efficiency): string
    {
        $k = min(1, max(0, $efficiency / 55));
        $mix = fn ($a, $b) => (int) round($a + ($b - $a) * $k);

        return sprintf('background:rgb(%d,%d,%d);color:%s', $mix(236, 31), $mix(243, 95), $mix(252, 168), $k > .78 ? '#fff' : '#0f1b4d');
    }

    /** The same drawing as an image tag, which is what the PDF writer understands. */
    public static function image(string $svg, int $w, int $h): string
    {
        // The PDF writer sizes the picture from the img tag and expects the drawing at its own size.
        $svg = preg_replace('/viewBox="0 0 (\d+) (\d+)" width="[^"]*"(?: height="[^"]*")?/', 'viewBox="0 0 $1 $2" width="$1" height="$2"', $svg, 1);

        return '<img src="data:image/svg+xml;base64,'.base64_encode($svg).'" width="'.$w.'" height="'.$h.'" alt="">';
    }

    /**
     * @param  list<string>  $labels
     * @param  list<array{values: list<int|float|null>, color: string, area?: string, dashed?: bool}>  $series
     * @param  list<string>  $tips
     */
    private static function lines(int $w, int $h, string $name, array $labels, array $series, array $tips, callable $format, ?float $target = null): string
    {
        $top = max(1, $target ?? 0, ...array_map(fn ($s) => (float) max(0, 0, ...array_map(fn ($v) => (float) $v, $s['values'])), $series));
        [$max, $step] = self::scale($top);
        $y = fn ($v) => $h - self::BOTTOM - $v / $max * ($h - self::BOTTOM - 14);
        $band = ($w - self::LEFT - 6) / max(1, count($labels));
        $svg = self::axis($w, $max, $step, $y, $format);

        foreach ($series as $s) {
            $points = [];
            foreach ($s['values'] as $i => $v) {
                if ($v !== null) {
                    $points[] = [round(self::LEFT + $band * ($i + .5), 1), round($y($v), 1)];
                }
            }
            if ($points === []) {
                continue;
            }
            $path = implode(' ', array_map(fn ($p) => $p[0].','.$p[1], $points));
            if (isset($s['area'])) {
                $base = $h - self::BOTTOM;
                $svg .= '<path d="M'.$points[0][0].','.$base.' L'.str_replace(' ', ' L', $path).' L'.end($points)[0].','.$base.' Z" fill="'.$s['area'].'"/>';
            }
            $svg .= '<polyline points="'.$path.'" fill="none" stroke="'.$s['color'].'" stroke-width="2.5" stroke-linejoin="round"'.(($s['dashed'] ?? false) ? ' stroke-dasharray="5 4"' : '').'/>';
            if (! ($s['dashed'] ?? false)) {
                $svg .= implode('', array_map(fn ($p) => '<circle cx="'.$p[0].'" cy="'.$p[1].'" r="4" fill="'.$s['color'].'" stroke="#ffffff" stroke-width="2"/>', $points));
            }
        }

        return self::svg($w, $h, $name, $svg.($target === null ? '' : self::target($w, $y, $target)).self::labels($labels, $tips, $band, $h));
    }

    /** @param callable(int, float, float, callable): string $draw index, middle of the band, band width, y() */
    private static function columns(int $w, int $h, string $name, array $labels, array $tips, float $top, callable $format, callable $draw, ?callable $over = null): string
    {
        [$max, $step] = self::scale($top);
        $y = fn ($v) => $h - self::BOTTOM - min($v, $max) / $max * ($h - self::BOTTOM - 14);
        $band = ($w - self::LEFT - 6) / max(1, count($labels));
        $svg = self::axis($w, $max, $step, $y, $format);
        foreach (array_keys($labels) as $i) {
            $svg .= $draw($i, self::LEFT + $band * ($i + .5), $band, $y);
        }

        return self::svg($w, $h, $name, $svg.($over ? $over($y) : '').self::labels($labels, $tips, $band, $h));
    }

    /** A round top for the axis and the gap between its lines. @return array{0: float|int, 1: float|int} */
    private static function scale(float $top): array
    {
        $unit = 10 ** floor(log10($top / 4));
        $step = collect([1, 2, 2.5, 5, 10])->map(fn ($m) => $m * $unit)->first(fn ($s) => $s >= 1 && floor($s) == $s && $top / $s <= 5) ?? max(1, 10 * $unit);

        return [(int) (ceil($top / $step) * $step), (int) $step];
    }

    private static function axis(int $w, int $max, int $step, callable $y, callable $format): string
    {
        $svg = '';
        for ($v = 0; $v <= $max; $v += $step) {
            $svg .= sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="#e8edf7" stroke-width="1"/>', self::LEFT, $w, $y($v), $y($v)).self::text(self::LEFT - 6, $y($v) + 4, (string) $format($v), 'end');
        }

        return $svg;
    }

    /** Names under the axis (some left out when it is crowded) and the invisible hover areas. */
    private static function labels(array $labels, array $tips, float $band, int $h): string
    {
        $every = $band < 17 ? 3 : ($band < 22 ? 2 : 1);
        $svg = '';
        foreach ($labels as $i => $label) {
            $svg .= $i % $every ? '' : self::text(self::LEFT + $band * ($i + .5), $h - 6, (string) $label, 'middle');
            $svg .= sprintf('<rect class="pc-hit" x="%.1f" y="0" width="%.1f" height="%d" fill="none" data-tip="%s"/>', self::LEFT + $band * $i, $band, $h - self::BOTTOM + 2, self::attr($tips[$i] ?? ''));
        }

        return $svg;
    }

    private static function target(int $w, callable $y, float $target): string
    {
        return self::rule($w, $y($target), '#b42318').self::text($w - 4, $y($target) - 6, 'Target '.self::pct($target), 'end', '#b42318', true);
    }

    private static function rule(int $w, float $y, string $color): string
    {
        return sprintf('<line x1="%d" x2="%d" y1="%.1f" y2="%.1f" stroke="%s" stroke-width="1.3" stroke-dasharray="6 4"/>', self::LEFT, $w, $y, $y, $color);
    }

    private static function bar(float $mid, float $width, float $top, float $base, string $color): string
    {
        $height = $base - $top;
        if ($height < 0.5) {
            return '';
        }
        $r = min(3, $height, $width / 2);
        $x = $mid - $width / 2;

        return sprintf('<path d="M%1$.1f,%2$.1f L%1$.1f,%3$.1f Q%1$.1f,%4$.1f %5$.1f,%4$.1f L%6$.1f,%4$.1f Q%7$.1f,%4$.1f %7$.1f,%3$.1f L%7$.1f,%2$.1f Z" fill="%8$s"/>', $x, $base, $top + $r, $top, $x + $r, $x + $width - $r, $x + $width, $color);
    }

    /** Part of a circle, from and to as shares of a full turn starting at the top. */
    private static function arc(float $cx, float $cy, float $r, float $from, float $to, string $color, int $width, float $gap = 0, string $tip = ''): string
    {
        $tip = $tip === '' ? '' : ' data-tip="'.self::attr($tip).'"';
        if ($to - $from >= 0.999) {
            return sprintf('<circle cx="%s" cy="%s" r="%s" fill="none" stroke="%s" stroke-width="%d"%s/>', $cx, $cy, $r, $color, $width, $tip);
        }
        $to = max($from + 0.002, $to - $gap);
        $at = fn ($t) => sprintf('%.2f,%.2f', $cx + $r * sin(2 * M_PI * $t), $cy - $r * cos(2 * M_PI * $t));

        return sprintf('<path d="M%s A%s,%s 0 %d,1 %s" fill="none" stroke="%s" stroke-width="%d"%s/>', $at($from), $r, $r, $to - $from > .5 ? 1 : 0, $at($to), $color, $width, $tip);
    }

    private static function text(float $x, float $y, string $text, string $anchor, string $color = '#5d6a89', bool $bold = false, int $size = 12): string
    {
        return sprintf('<text x="%.1f" y="%.1f" text-anchor="%s" font-family="Helvetica, Arial, sans-serif" font-size="%d"%s fill="%s">%s</text>', $x, $y, $anchor, $size, $bold ? ' font-weight="bold"' : '', $color, self::attr($text));
    }

    private static function svg(int $w, int $h, string $name, string $body, ?int $width = null, ?int $height = null): string
    {
        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$w.' '.$h.'" '.($width ? 'width="'.$width.'" height="'.$height.'"' : 'width="100%"').' '
            .($name === '' ? 'aria-hidden="true"' : 'role="img" aria-label="'.self::attr($name).'"').'>'.$body.'</svg>';
    }

    private static function attr(string $s): string
    {
        return str_replace("\n", '&#10;', htmlspecialchars($s, ENT_QUOTES | ENT_XML1));
    }

    private static function pct(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    }
}
