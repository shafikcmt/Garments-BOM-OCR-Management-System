<?php

namespace App\Services;

use App\Models\ProductionDprEntry;
use App\Models\ProductionOffDay;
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

        return ProductionDprEntry::where('report_date', '<=', $today)->counted()->notIdleOffDay()->max('report_date')
            ? Carbon::parse(ProductionDprEntry::where('report_date', '<=', $today)->counted()->notIdleOffDay()->max('report_date'))->toDateString()
            : null;
    }

    /** For the mail of today: says which off days passed since the report date, or null. */
    public function offDayNote(string $date): ?string
    {
        $days = ProductionOffDay::between(Carbon::parse($date)->addDay()->toDateString(), Carbon::now('Asia/Dhaka')->toDateString())->keys()->sort()
            ->map(fn ($d) => Carbon::parse($d)->format('l, j F'));

        return $days->isEmpty() ? null
            : $days->join('; ', ' and ').($days->count() === 1 ? ' was an off day.' : ' were off days.').' This report is for '.Carbon::parse($date)->format('l, j F').', the last day with production data.';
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

        $overview = $this->overview->build($month, $day->toDateString());
        $lines = $overview['last_day'];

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
            'overview' => $overview,
            'cards' => $this->overview->cards($overview),
        ];
    }
}
