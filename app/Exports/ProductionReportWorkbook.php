<?php

namespace App\Exports;

use App\Services\ProductionMachineService;
use App\Services\ProductionOverviewService;
use App\Services\ProductionQualityShipmentService;
use App\Support\ChartXmlOrder;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Facades\Excel;

/**
 * The full production report as one Excel file, attached to the daily summary mail. The first sheet, Summary,
 * is a dashboard with the cards of the mail and charts. After it come the tables: Lines Today, Daily (month to
 * date), Lines Month, Floors, Ex-factory and, when the Machine Efficiency Excel is uploaded, one row per line per
 * day from it. Key Figures lists every number of the dashboard in two columns; Chart Data feeds the charts.
 * The Daily and Lines Month sheets use the same columns as the Sewing page download; Lines Month adds the PM.
 */
class ProductionReportWorkbook implements WithMultipleSheets
{
    public const DAILY_HEADINGS = ['Date', 'Line Plan', 'DPR Plan', 'Output', 'Variance', 'Achieved %', 'Zero-output Lines', 'Running Lines', 'Efficiency %'];

    public const LINE_HEADINGS = ['Line', 'DPR Plan', 'Output', 'Achieved %', 'Running Days', 'Zero-output Days', 'Planned, Zero', 'Style Changes', 'Avg Output / Running Day', 'Efficiency %'];

    /** @param array<string, mixed> $s output of ProductionDailySummary::build() */
    public function __construct(private array $s)
    {
    }

    /** The finished file. Use this, not Excel::raw() on its own: it also puts the chart parts in the order Excel asks for. */
    public function xlsx(): string
    {
        return ChartXmlOrder::fix(Excel::raw($this, \Maatwebsite\Excel\Excel::XLSX));
    }

    public static function dailyRows(iterable $daily): array
    {
        return collect($daily)->map(fn ($r) => [$r['date'], $r['line_plan'], $r['dpr_plan'], $r['output'], $r['variance'], $r['pct'], $r['zero'], $r['running'], $r['eff']])->values()->all();
    }

    public static function lineRows(iterable $lines): array
    {
        return collect($lines)->map(fn ($r) => [self::line($r['line']), $r['plan'], $r['output'], $r['pct'], $r['run'], $r['zero'], $r['planned_zero'], $r['changes'], $r['avg'], $r['eff']])->values()->all();
    }

    public static function line(int|string $no): string
    {
        return 'Line '.str_pad((string) $no, 2, '0', STR_PAD_LEFT);
    }

    public function sheets(): array
    {
        $s = $this->s;
        $o = $s['overview'] ?? [];
        $has = $o['has_data'] ?? false;
        $t = $s['today'];
        $m = $s['mtd'];

        $summary = [
            ['Report date', $s['date_label']],
            ['Output today (pcs)', $t['output']], ['DPR plan today (pcs)', $t['dpr_plan']], ['Achieved today %', $t['pct']],
            ['Running lines today', $t['running']], ['Zero-output lines today', $t['zero']],
            ['Month', $s['month_label']],
            ['Output month to date (pcs)', $m['output']], ['Plan month to date (pcs)', $m['plan']], ['Achieved month to date %', $m['pct']],
            ['Short against plan (pcs)', $m['short']], ['Efficiency %'.($has && $o['machine']['has_data'] ? ' (Machine Efficiency report, to '.$o['machine']['last_label'].')' : ''), $has ? $o['sewing']['eff'] : null], ['Efficiency target %', ProductionMachineService::TARGET],
            ['Style changes', $has ? $o['sewing']['changes'] : $m['style_changes']], ['Planned style changes (Line Plan)', $has ? $o['sewing']['changes_plan'] : $m['style_changes_plan']],
            ['DHU today %', $s['dhu_today']['dhu'] ?? null], ['DHU month to date %', $s['dhu_mtd']['dhu'] ?? null], ['DHU target (below) %', $s['dhu_target']],
            ['Shipped this month (pcs)', $s['ship']['ship']], ['Ordered this month (pcs)', $s['ship']['order']], ['Shipped %', $s['ship']['pct']],
        ];
        foreach ($has ? ($o['stages'] ?? []) : [] as $st) {
            if ($st['has']) {
                $summary[] = [$st['label'].' month to date (pcs)', $st['actual']];
                $summary[] = [$st['label'].' plan (pcs)', $st['plan']];
            }
        }
        foreach ($has ? $o['people'] : [] as $x) {
            $summary[] = [$x['range'].' achieved %: PM '.$x['pm'].($x['head'] ? ', Head '.$x['head'] : ''), $x['pct']];
        }
        foreach ($has ? $o['heads'] : [] as $x) {
            $summary[] = [$x['range'].' achieved %: Head '.$x['head'], $x['pct']];
        }
        $machine = $has ? $o['machine'] : ['has_data' => false];
        if ($machine['has_data']) {
            array_push($summary, ['Zero-output line-days', $machine['kpi']['zero']], ['Estimated loss (pcs)', $machine['kpi']['loss']]);
            foreach ($machine['reasons'] as $r) {
                $summary[] = ['Zero-output reason: '.$r['name'].' (line-days)', $r['count']];
            }
        }
        foreach ($has ? $o['attention'] : [] as $a) {
            $summary[] = ['Needs attention', $a['text']];
        }
        foreach ($s['checks'] as $c) {
            $summary[] = ['Data check', $c];
        }

        $today = collect($s['all_lines'])->map(fn ($l) => [self::line($l['line']), $l['style'], $l['plan'], $l['output'], $l['pct'], $l['reason'], $l['pm'] ?? null])->all();

        $floors = collect($has ? $o['floors'] : [])->map(fn ($f) => [$f['label'], $f['range'], $f['plan'], $f['output'], $f['var'], $f['pct'], $f['eff'], $f['zero'], $f['changes']])->values()->all();

        $ship = collect($has ? $o['ship']['by_date'] : [])->map(fn ($d) => [$d['date'], $d['order'], $d['cutting'], $d['input'], $d['output'], $d['pack'], $d['pack_pct'], $d['left']])->values()->all();

        $data = $this->chartData($has ? $o : []);

        // The charts of a sheet, leaving out the ones without data.
        $chart = fn (string $key, string $title, array $colors, ?int $lineAt = null, string $lineColor = '', string $format = '#,##0', bool $bars = false) => isset($data[$key])
            ? [ProductionReportChart::plot($data[$key], $colors, $lineAt, $lineColor, $format, $bars, $title)] : [];
        [$blue, $grey, $orange, $status] = [ProductionReportChart::BLUE, ProductionReportChart::GREY, ProductionReportChart::ORANGE, ProductionReportChart::STATUS];
        $says = $o['says'] ?? [];
        $range = $has ? $o['range_label'] : $s['month_label'];

        $sheets = [
            new ProductionDashboardSheet($s, $data),
            new ProductionTableSheet('Lines Today', ['Line', 'Style', 'Plan', 'Output', 'Achieved %', 'Zero-output Reason', 'PM'], $today, 'Line-wise Production, '.$s['date_label'], $says['last_day'] ?? '', [
                ...$chart('today', 'Plan and output by line, pcs', [$grey, $blue]),
                ...$chart('today_pct', 'Achieved % by line', $status, 3, $grey, '0'),
            ]),
            new ProductionTableSheet('Daily', self::DAILY_HEADINGS, self::dailyRows($has ? $o['daily'] : []), 'Daily Production, '.$range, $says['output'] ?? '', [
                ...$chart('output', 'Output against plan, pcs', $status, 3, $grey),
                ...$chart('efficiency', 'Efficiency, %', [$blue], 1, $orange, '0'),
                ...$chart('dhu', 'DHU by day, %', $status, 3, $grey, '0'),
            ]),
            new ProductionTableSheet('Lines Month', [...self::LINE_HEADINGS, 'PM'], $has ? array_map(fn ($row, $pm) => [...$row, $pm], self::lineRows($o['lines']), collect($o['lines'])->pluck('pm')->all()) : [], 'Line-wise Production, '.$range, $says['lines'] ?? '', [
                ...$chart('lines', 'Achieved % by line', $status, 3, $grey, '0'),
                ...$chart('line_zero', 'Zero-output days by line', [$status[2]], format: '0'),
            ]),
            new ProductionTableSheet('Floors', ['Floor', 'Lines', 'Plan', 'Output', 'Variance', 'Achieved %', 'Efficiency %', 'Zero-output Days', 'Style Changes'], $floors, 'Floor-wise Performance, '.$range, $says['floors'] ?? '', [
                ...$chart('floors', 'Plan and output by floor, pcs', [$grey, $blue]),
                ...$chart('floor_eff', 'Efficiency by floor, %', [$blue], 1, $orange, '0'),
            ]),
            new ProductionTableSheet('Ex-factory', ['Ex-factory Date', 'Order', 'Cutting', 'Sewing Input', 'Sewing Output', 'Packed', 'Packed %', 'Left to Pack'], $ship, 'Upcoming Shipments', $ship === [] ? 'No coming ex-factory dates in the Shipment Plan.' : ($says['shipment'] ?? ''), [
                ...$chart('shipments', 'Order and packed, pcs', [$grey, $blue]),
                ...$chart('left', 'Left to pack, pcs', [$orange]),
            ]),
        ];

        if ($machine['has_data']) {
            $rows = $machine['line_days']->map(fn ($d) => [$d['date'], self::line($d['line']), $d['buyer'], $d['style'], $d['machines'], $d['output'], round($d['available']), round($d['earned']),
                $d['output'] > 0 && $d['available'] > 0 ? round($d['earned'] / $d['available'] * 100, 1) : null, $d['output'] > 0 ? null : $machine['reasons'][$d['reason']]['name']])->values()->all();
            $sheets[] = new ProductionTableSheet('Machine Efficiency', ['Date', 'Line', 'Buyer', 'Style', 'Machines', 'Output', 'Available Min', 'Earned Min', 'Efficiency %', 'Zero-output Reason'], $rows, 'Machine Efficiency, '.$machine['range_label'], $says['efficiency'] ?? '', [
                ...$chart('line_eff', 'Efficiency by line, %', [$blue], 1, $orange, '0'),
                ...$chart('reasons', 'Zero-output reasons, line-days', [$blue], format: '0', bars: true),
                ...$chart('buyers', 'Output by buyer, pcs', [$blue], bars: true),
            ]);
        }

        $sheets[] = new ProductionTableSheet('Key Figures', ['Item', 'Value'], $summary, 'Key Figures', $s['date_label'], tab: '94A3B8');
        if ($data !== []) {
            $sheets[] = new ProductionChartDataSheet($data);
        }

        return $sheets;
    }

    /**
     * The numbers behind each chart of the dashboard, as blocks next to each other on the Chart Data sheet.
     * A chart without data has no block, and the dashboard leaves it out.
     *
     * @return array<string, array{title: string, headings: list<string>, rows: list<list<mixed>>, col: int}>
     */
    private function chartData(array $o): array
    {
        if ($o === []) {
            return [];
        }

        $day = fn (string $d) => Carbon::parse($d)->format('j M');
        // One column per status, so each status has its own colour and its own name in the legend. The other two are 0 and draw nothing.
        $split = fn (?float $pct, int|float|null $v) => array_map(fn ($tone) => ProductionOverviewService::status($pct)[1] === $tone ? ($v ?? 0) : 0, ['success', 'warning', 'danger']);
        $status = ['On track', 'Watch', 'Behind'];
        $m = $o['machine'];

        $blocks = [
            'output' => ['Daily output', ['Day', ...$status, 'Plan'], collect($o['daily'])->map(fn ($r) => [$day($r['date']), ...$split($r['pct'] ?? 100.0, $r['output']), $r['dpr_plan']])],
            'efficiency' => $m['has_data']
                ? ['Efficiency %', ['Day', 'Efficiency', 'Target'], $m['daily']->map(fn ($r) => [$r['label'], $r['eff'] ?? 0, $m['target']])]
                : ['Efficiency %', ['Day', 'Efficiency', 'Target'], collect()],
            'lines' => ['Line-wise achieved %', ['Line', ...$status, 'Plan (100%)'], collect($o['lines'])->map(fn ($l) => [(string) $l['line'], ...$split($l['pct'], $l['pct']), 100])],
            'today' => ['Lines on the last day', ['Line', 'Plan', 'Output'], collect($o['last_day'])->map(fn ($l) => [(string) $l['line'], $l['plan'], $l['output']])],
            'floors' => ['Floors', ['Floor', 'Plan', 'Output'], collect($o['floors'])->map(fn ($f) => [$f['label'].($f['pct'] === null ? '' : ' ('.$f['pct'].'%)'), $f['plan'], $f['output']])],
            // Smallest first: Excel draws the last row of a bar chart at the top.
            'reasons' => ['Zero-output reasons', ['Reason', 'Line-days'], collect($m['has_data'] ? $m['reasons'] : [])->map(fn ($r) => [$r['name'].' ('.$r['count'].')', $r['count']])->reverse()],
            'shipments' => ['Upcoming shipments', ['Ex-factory', 'Order', 'Packed'], collect($o['ship']['by_date'])->take(8)->map(fn ($d) => [$day($d['date']).' ('.($d['pack_pct'] ?? 0).'%)', $d['order'], $d['pack']])],
            // The charts of the other sheets.
            'today_pct' => ['Lines on the last day, achieved %', ['Line', ...$status, 'Plan (100%)'], collect($o['last_day'])->map(fn ($l) => [(string) $l['line'], ...$split($l['pct'], $l['pct']), 100])],
            'line_zero' => ['Zero-output days', ['Line', 'Zero-output days'], collect($o['lines'])->sum('zero') > 0 ? collect($o['lines'])->map(fn ($l) => [(string) $l['line'], $l['zero']]) : collect()],
            'floor_eff' => ['Floor efficiency %', ['Floor', 'Efficiency', 'Target'], collect($o['floors'])->whereNotNull('eff')->map(fn ($f) => [$f['label'], $f['eff'], $m['target']])],
            'left' => ['Left to pack', ['Ex-factory', 'Left to pack'], collect($o['ship']['by_date'])->take(8)->map(fn ($d) => [$day($d['date']), $d['left']])],
            'dhu' => ['DHU %', ['Day', 'Within target', 'Watch', 'High', 'Target'], collect($o['dhu']['daily'])->whereNotNull('dhu')->map(fn ($r) => [$day($r['date']), ...array_map(fn ($t) => ProductionQualityShipmentService::dhuTone($r['dhu']) === $t ? $r['dhu'] : 0, ['success', 'warning', 'danger']), $o['dhu']['target']])],
            'line_eff' => ['Efficiency by line %', ['Line', 'Efficiency', 'Target'], collect($m['has_data'] ? $m['lines'] : [])->map(fn ($l) => [(string) $l['line'], $l['eff'] ?? 0, $m['target']])],
            'buyers' => ['Output by buyer', ['Buyer', 'Output'], collect($m['has_data'] ? $m['buyers'] : [])->take(8)->map(fn ($b) => [mb_strimwidth($b['buyer'], 0, 24, '…'), $b['output']])->reverse()],
        ];

        $out = [];
        $col = 1;
        foreach ($blocks as $key => [$title, $headings, $rows]) {
            if ($rows->isEmpty()) {
                continue;
            }
            $out[$key] = ['title' => $title, 'headings' => $headings, 'rows' => $rows->values()->all(), 'col' => $col];
            $col += count($headings) + 1;
        }

        return $out;
    }
}
