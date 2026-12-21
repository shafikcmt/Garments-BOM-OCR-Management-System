<?php

namespace App\Services;

use App\Models\ProductionDprEntry;
use Carbon\Carbon;

/** Everything the daily management mail says, for one date, as plain arrays. */
class ProductionDailySummary
{
    public function __construct(private ProductionReportService $reports, private ProductionQualityShipmentService $quality, private ProductionOverviewService $overview)
    {
    }

    /** The newest date that has DPR numbers (not later than today), or null. */
    public function latestDate(): ?string
    {
        $today = Carbon::now('Asia/Dhaka')->toDateString();

        return ProductionDprEntry::where('report_date', '<=', $today)->counted()->max('report_date')
            ? Carbon::parse(ProductionDprEntry::where('report_date', '<=', $today)->counted()->max('report_date'))->toDateString()
            : null;
    }

    /** @return array<string, mixed>|null null when there is no DPR for that date */
    public function build(string $date): ?array
    {
        $day = Carbon::parse($date);
        $month = $day->format('Y-m');
        $d = $this->reports->build($month, 'any');
        $today = $d['daily']->firstWhere('date', $day->toDateString());

        if (! $today) {
            return null;
        }

        $rows = ProductionDprEntry::whereDate('report_date', $day->toDateString())->counted()->get();
        if ($rows->where('source', 'entry')->isNotEmpty()) {
            $rows = $rows->where('source', 'entry'); // a day typed in by the floor replaces the Excel
        }

        $lines = $rows->groupBy('line_no')->map(function ($g, $line) {
            $plan = (int) $g->sum('plan_qty');
            $out = (int) $g->sum('output_qty');

            return ['line' => (int) $line, 'style' => $g->sortByDesc('output_qty')->first()->style, 'plan' => $plan, 'output' => $out, 'pct' => $plan > 0 ? round($out / $plan * 100, 1) : null];
        })->sortBy('line')->values();

        $follow = $lines->where('plan', '>', 0)->sortBy(fn ($l) => $l['pct'])->take(5)->values();

        $dhu = $this->quality->dhu($month);
        $dhuToday = $dhu['daily']->firstWhere('date', $day->toDateString());
        $ship = $this->quality->shipment($month, $day->copy()->startOfDay());

        // Same data checks as the dashboard, said short.
        $checks = collect($d['flags'])->filter(fn ($f) => str_starts_with($f, $today['label']))->values()->all();

        return [
            'date' => $day->toDateString(), 'date_label' => $day->format('l, d F Y'), 'month_label' => $day->format('F Y'),
            'today' => $today, 'mtd' => $d['kpi'], 'follow_up' => $follow, 'dhu_today' => $dhuToday, 'dhu_mtd' => $dhu['kpi'], 'dhu_target' => $dhu['target'],
            'top_defects' => $dhu['top_defects']->take(3)->values()->all(), 'ship' => $ship['kpi'], 'next_ship' => $ship['next_dates']->all(), 'checks' => $checks,
            // The full report, so people with no login still see everything the dashboard shows.
            'all_lines' => $lines->all(),
            'overview' => $ov = $this->overview->build($month, $day->toDateString()),
            'cards' => $this->overview->cards($ov),
        ];
    }
}
