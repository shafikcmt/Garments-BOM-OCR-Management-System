<?php

namespace App\Services;

use App\Models\ProductionDhuEntry;
use App\Models\ProductionShipmentFob;
use App\Models\ProductionShipmentRow;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Numbers behind the DHU (quality) and Shipment dashboards.
 *
 * DHU = defects found per 100 pieces checked. The factory goal printed on its own
 * report is "below 5%", so that is the target used here.
 */
class ProductionQualityShipmentService
{
    public const DHU_TARGET = 5.0;

    /** Within the goal, up to one and a half times the goal, or above that. */
    public static function dhuTone(?float $dhu): string
    {
        return $dhu === null ? 'secondary' : ($dhu <= self::DHU_TARGET ? 'success' : ($dhu <= self::DHU_TARGET * 1.5 ? 'warning' : 'danger'));
    }

    /** @return array<string, mixed> */
    public function dhu(string $month, ?array $lineNos = null, ?string $upTo = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();

        $all = ProductionDhuEntry::whereBetween('report_date', [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()])
            ->counted()->get();

        if ($lineNos !== null) {
            $all = $all->filter(fn ($r) => in_array((int) $r->line_no, $lineNos, true))->values();
        }
        if ($upTo !== null) {
            $all = $all->filter(fn ($r) => $r->report_date->toDateString() <= $upTo)->values();
        }

        // A day typed in by the floor replaces the uploaded Excel for that day.
        $entryDays = $all->where('source', 'entry')->map(fn ($r) => $r->report_date->toDateString())->unique()->flip();
        $rows = $all->filter(fn ($r) => $r->source === 'entry' || ! $entryDays->has($r->report_date->toDateString()))->values();

        $pct = fn (int|float $part, int|float $whole) => $whole > 0 ? round($part / $whole * 100, 2) : null;

        $daily = $rows->groupBy(fn ($r) => $r->report_date->toDateString())->sortKeys()->map(function (Collection $g, string $date) use ($pct) {
            $check = (int) $g->sum('check_qty');
            $def = (int) $g->sum('total_defects');

            return ['date' => $date, 'label' => Carbon::parse($date)->format('d M · D'), 'check' => $check, 'defects' => $def, 'dhu' => $pct($def, $check), 'lines' => $g->pluck('line_no')->unique()->count()];
        })->values();

        $lines = $rows->groupBy('line_no')->sortKeys()->map(function (Collection $g, $line) use ($pct) {
            $check = (int) $g->sum('check_qty');
            $def = (int) $g->sum('total_defects');
            $dhu = $pct($def, $check);

            return ['line' => (int) $line, 'check' => $check, 'defects' => $def, 'dhu' => $dhu, 'days' => $g->pluck('report_date')->map->toDateString()->unique()->count(), 'over' => $dhu !== null && $dhu > self::DHU_TARGET];
        })->values();

        $defectTotals = [];
        foreach ($rows as $r) {
            foreach (($r->defects ?? []) as $name => $n) {
                $defectTotals[$name] = ($defectTotals[$name] ?? 0) + (int) $n;
            }
        }
        arsort($defectTotals);
        $totalDef = array_sum($defectTotals);
        $top = collect($defectTotals)->take(8)->map(fn ($n, $name) => ['name' => $name, 'count' => $n, 'share' => $pct($n, $totalDef)])->values();

        $check = (int) $rows->sum('check_qty');
        $def = (int) $rows->sum('total_defects');
        $dhu = $pct($def, $check);

        return [
            'month' => $start->format('Y-m'), 'month_label' => $start->format('F Y'), 'has_data' => $rows->isNotEmpty(), 'target' => self::DHU_TARGET,
            'kpi' => [
                'check' => $check, 'defects' => $def, 'dhu' => $dhu, 'rft' => $dhu === null ? null : round(100 - $dhu, 2),
                'days_over' => $daily->where('dhu', '>', self::DHU_TARGET)->count(), 'days' => $daily->count(),
                'worst_day' => $daily->sortByDesc('dhu')->first(),
            ],
            'daily' => $daily, 'lines' => $lines, 'top_defects' => $top,
            'style_rows' => $rows->map(fn ($r) => ['style' => $r->style, 'check' => (int) $r->check_qty, 'defects' => (int) $r->total_defects])->values(),
            'worst_lines' => $lines->where('check', '>=', 50)->sortByDesc('dhu')->take(5)->values(),
        ];
    }

    /** @return array<string, mixed> */
    public function shipment(string $month, ?Carbon $today = null): array
    {
        $today ??= Carbon::now('Asia/Dhaka')->startOfDay();
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $range = [$start->toDateString(), $start->copy()->endOfMonth()->toDateString()];

        $rows = ProductionShipmentRow::whereBetween('ex_factory_date', $range)->orderBy('ex_factory_date')->get();
        $fob = ProductionShipmentFob::whereBetween('ex_factory_date', $range)->get();

        $sum = fn (Collection $g) => [
            'order' => (int) $g->sum('order_qty'), 'cutting' => (int) $g->sum('cutting_qty'), 'input' => (int) $g->sum('input_qty'),
            'output' => (int) $g->sum('output_qty'), 'pack' => (int) $g->sum('pack_qty'), 'ship' => (int) $g->sum('ship_qty'),
        ];

        $byDate = $rows->groupBy(fn ($r) => $r->ex_factory_date->toDateString())->sortKeys()->map(function (Collection $g, string $date) use ($sum, $fob, $today) {
            $t = $sum($g);
            $f = $fob->filter(fn ($x) => $x->ex_factory_date->toDateString() === $date);
            $due = Carbon::parse($date)->lessThan($today);

            return $t + [
                'date' => $date, 'label' => Carbon::parse($date)->format('d M · D'), 'styles' => $g->count(),
                'balance' => max(0, $t['order'] - $t['ship']), 'plan_fob' => round((float) $f->sum('plan_fob'), 2), 'ship_fob' => round((float) $f->sum('ship_fob'), 2),
                'pct' => $t['order'] > 0 ? round($t['ship'] / $t['order'] * 100, 1) : null,
                'late' => $due && $t['ship'] < $t['order'],
            ];
        })->values();

        $byBuyer = $rows->groupBy('buyer')->map(function (Collection $g, $buyer) use ($sum) {
            $t = $sum($g);

            return $t + ['buyer' => $buyer ?: '—', 'balance' => max(0, $t['order'] - $t['ship']), 'pct' => $t['order'] > 0 ? round($t['ship'] / $t['order'] * 100, 1) : null];
        })->sortByDesc('order')->values();

        $t = $sum($rows);
        $planFob = round((float) $fob->sum('plan_fob'), 2);
        $shipFob = round((float) $fob->sum('ship_fob'), 2);

        return [
            'month' => $start->format('Y-m'), 'month_label' => $start->format('F Y'), 'has_data' => $rows->isNotEmpty() || $fob->isNotEmpty(),
            'kpi' => $t + [
                'styles' => $rows->count(), 'balance' => max(0, $t['order'] - $t['ship']), 'pct' => $t['order'] > 0 ? round($t['ship'] / $t['order'] * 100, 1) : null,
                'plan_fob' => $planFob, 'ship_fob' => $shipFob, 'fob_pct' => $planFob > 0 ? round($shipFob / $planFob * 100, 1) : null,
                'late_dates' => $byDate->where('late', true)->count(),
            ],
            'by_date' => $byDate, 'by_buyer' => $byBuyer,
            'next_dates' => $byDate->filter(fn ($d) => Carbon::parse($d['date'])->greaterThanOrEqualTo($today))->take(3)->values(),
            'late' => $byDate->where('late', true)->sortByDesc('balance')->take(5)->values(),
        ];
    }
}
