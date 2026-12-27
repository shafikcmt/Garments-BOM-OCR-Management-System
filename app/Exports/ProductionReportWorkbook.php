<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;

/**
 * The full production report as one Excel file, attached to the daily summary mail:
 * Summary, Lines (that day), Daily (month to date), Lines (month to date), Floors, Ex-factory and,
 * when the Machine Efficiency Excel is uploaded, one row per line per day from it.
 * The Daily and Lines sheets use the same columns as the Sewing page download.
 */
class ProductionReportWorkbook implements WithMultipleSheets
{
    public const DAILY_HEADINGS = ['Date', 'Line Plan', 'DPR Plan', 'Output', 'Variance', 'Achieved %', 'Zero-output Lines', 'Running Lines', 'Efficiency %'];

    public const LINE_HEADINGS = ['Line', 'DPR Plan', 'Output', 'Achieved %', 'Running Days', 'Zero-output Days', 'Planned, Zero', 'Style Changes', 'Avg Output / Running Day', 'Efficiency %'];

    /** @param array<string, mixed> $s output of ProductionDailySummary::build() */
    public function __construct(private array $s)
    {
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
            ['Short against plan (pcs)', $m['short']], ['Efficiency %', $has ? $o['sewing']['eff'] : $m['eff']],
            ['DHU today %', $s['dhu_today']['dhu'] ?? null], ['DHU month to date %', $s['dhu_mtd']['dhu'] ?? null], ['DHU target (below) %', $s['dhu_target']],
            ['Shipped this month (pcs)', $s['ship']['ship']], ['Ordered this month (pcs)', $s['ship']['order']], ['Shipped %', $s['ship']['pct']],
        ];
        foreach ($has ? ($o['stages'] ?? []) : [] as $st) {
            if ($st['has']) {
                $summary[] = [$st['label'].' month to date (pcs)', $st['actual']];
                $summary[] = [$st['label'].' plan (pcs)', $st['plan']];
            }
        }
        $machine = $has ? $o['machine'] : ['has_data' => false];
        if ($machine['has_data']) {
            array_push($summary, ['Running lines efficiency % (to '.$machine['last_label'].')', $machine['kpi']['eff']], ['Running lines target %', $machine['target']], ['Zero-output line-days', $machine['kpi']['zero']], ['Estimated loss (pcs)', $machine['kpi']['loss']]);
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

        $today = collect($s['all_lines'])->map(fn ($l) => [self::line($l['line']), $l['style'], $l['plan'], $l['output'], $l['pct'], $l['reason']])->all();

        $floors = collect($has ? $o['floors'] : [])->map(fn ($f) => [$f['label'], $f['range'], $f['plan'], $f['output'], $f['var'], $f['pct'], $f['eff'], $f['eff_plan'], $f['zero'], $f['changes']])->values()->all();

        $ship = collect($has ? $o['ship']['by_date'] : [])->map(fn ($d) => [$d['date'], $d['order'], $d['cutting'], $d['input'], $d['output'], $d['pack'], $d['pack_pct'], $d['left']])->values()->all();

        $sheets = [
            new VendorSheetExport('Summary', ['Item', 'Value'], $summary),
            new VendorSheetExport('Lines Today', ['Line', 'Style', 'Plan', 'Output', 'Achieved %', 'Zero-output Reason'], $today),
            new VendorSheetExport('Daily', self::DAILY_HEADINGS, self::dailyRows($has ? $o['daily'] : [])),
            new VendorSheetExport('Lines Month', self::LINE_HEADINGS, self::lineRows($has ? $o['lines'] : [])),
            new VendorSheetExport('Floors', ['Floor', 'Lines', 'Plan', 'Output', 'Variance', 'Achieved %', 'Efficiency %', 'Plan Efficiency %', 'Zero-output Days', 'Style Changes'], $floors),
            new VendorSheetExport('Ex-factory', ['Ex-factory Date', 'Order', 'Cutting', 'Sewing Input', 'Sewing Output', 'Packed', 'Packed %', 'Left to Pack'], $ship),
        ];

        if ($machine['has_data']) {
            $rows = $machine['line_days']->map(fn ($d) => [$d['date'], self::line($d['line']), $d['buyer'], $d['style'], $d['machines'], $d['output'], round($d['available']), round($d['earned']),
                $d['output'] > 0 && $d['available'] > 0 ? round($d['earned'] / $d['available'] * 100, 1) : null, $d['output'] > 0 ? null : $machine['reasons'][$d['reason']]['name']])->all();
            $sheets[] = new class('Machine Efficiency', ['Date', 'Line', 'Buyer', 'Style', 'Machines', 'Output', 'Available Min', 'Earned Min', 'Efficiency %', 'Zero-output Reason'], $rows) extends VendorSheetExport implements WithStrictNullComparison {}; // an output of 0 must show as 0, not blank
        }

        return $sheets;
    }
}
