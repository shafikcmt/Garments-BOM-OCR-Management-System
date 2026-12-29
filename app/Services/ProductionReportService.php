<?php

namespace App\Services;

use App\Models\ProductionDprDayTotal;
use App\Models\ProductionDprEntry;
use App\Models\ProductionLinePlan;
use App\Models\ProductionOffDay;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The numbers behind the Production Reports dashboard.
 *
 * Everything is worked out in PHP from the saved rows (at most about 25 lines
 * x 31 days a month), so it behaves the same on MySQL, PostgreSQL and SQLite.
 *
 * Source choice:
 *   any     per day, the daily entry if one was made that day, else the Excel upload
 *   upload  only what came from the Excel files
 *   entry   only what users typed in (drafts are not counted)
 *   compare as "any", plus a day-by-day upload-vs-entry table
 *
 * Definitions (same words as the management report):
 *   zero-output day  a line that has a DPR row for the day with output 0
 *   planned, zero    the DPR plan had pcs and output was 0
 *   style change     a line runs a different style from its previous DPR day
 *   avg output       total output / line-days where output was above 0
 *   efficiency       earned minutes (output x SMV) / allocated minutes (operators x hours x 60), stopped lines included;
 *                    a line without operators or hours is left out of both sides
 *   all lines        for an uploaded day, the Total row of its DPR sheet; without one, the lines of that day.
 *                    The month is the days weighted by allocated hours, so the cards and the day tables agree.
 */
class ProductionReportService
{
    public const SOURCES = ['any' => 'Upload or entry', 'upload' => 'Excel upload', 'entry' => 'Daily entry', 'compare' => 'Compare both'];

    /** @return array<string, mixed> */
    public function build(string $month, string $source = 'any', ?array $lineNos = null, ?string $upTo = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $source = array_key_exists($source, self::SOURCES) ? $source : 'any';

        $dprAll = ProductionDprEntry::whereBetween('report_date', [$start->toDateString(), $end->toDateString()])
            ->counted()
            ->get();
        $dprAll = ProductionOffDay::withoutIdle($dprAll, 'report_date', 'output_qty');
        $planAll = ProductionLinePlan::whereBetween('plan_date', [$start->toDateString(), $end->toDateString()])->get();

        // Optional narrowing: only some lines (one floor) and/or only days up to a date.
        if ($lineNos !== null) {
            $dprAll = $dprAll->filter(fn ($r) => in_array((int) $r->line_no, $lineNos, true))->values();
            $planAll = $planAll->filter(fn ($r) => in_array((int) $r->line_no, $lineNos, true))->values();
        }
        if ($upTo !== null) {
            $dprAll = $dprAll->filter(fn ($r) => $r->report_date->toDateString() <= $upTo)->values();
            $planAll = $planAll->filter(fn ($r) => $r->plan_date->toDateString() <= $upTo)->values();
        }

        $dpr = $this->pick($dprAll, 'report_date', $source);
        $plan = $this->pick($planAll, 'plan_date', $source);

        $lineDays = $this->lineDays($dpr);

        // "Planned" = the Line Plan had pieces for that line that day. A day with no Line Plan at all falls back to the DPR plan.
        $lpByKey = $plan->groupBy(fn ($r) => $r->plan_date->toDateString().'|'.$r->line_no)->map(fn ($g) => (int) $g->sum('plan_qty'));
        $lpDates = $plan->map(fn ($r) => $r->plan_date->toDateString())->unique()->flip();
        $lineDays = $lineDays->map(fn ($r) => $r + ['planned' => $lpDates->has($r['date']) ? $lpByKey->get($r['date'].'|'.$r['line'], 0) > 0 : $r['plan'] > 0]);
        $planByDate = $plan->groupBy(fn ($r) => $r->plan_date->toDateString())->map(fn ($g) => (int) $g->sum('plan_qty'));
        $dates = $lineDays->pluck('date')->unique()->sort()->values();

        // One floor has no Total row of its own, so it always uses its lines.
        $uploaded = $dpr->where('source', 'upload')->map(fn ($r) => $r->report_date->toDateString())->unique()->flip();
        $sheet = $lineNos !== null ? collect() : ProductionDprDayTotal::whereDate('report_date', '>=', $start->toDateString())->whereDate('report_date', '<=', $end->toDateString())->get()
            ->filter(fn ($t) => $t->allocated > 0 && $uploaded->has($t->report_date->toDateString()))->keyBy(fn ($t) => $t->report_date->toDateString());
        $effDays = $dates->mapWithKeys(fn (string $date) => [$date => $this->dayEfficiency($sheet->get($date), $lineDays->where('date', $date))]);

        $daily = $dates->map(function (string $date) use ($lineDays, $planByDate, $effDays) {
            $rows = $lineDays->where('date', $date);
            $dprPlan = (int) $rows->sum('plan');
            $out = (int) $rows->sum('output');
            $linePlan = $planByDate->get($date);

            return [
                'date' => $date, 'label' => Carbon::parse($date)->format('d M · D'),
                'line_plan' => $linePlan, 'dpr_plan' => $dprPlan, 'output' => $out,
                'variance' => $out - $dprPlan, 'pct' => $dprPlan > 0 ? round($out / $dprPlan * 100, 1) : null,
                'zero' => $rows->where('output', 0)->count(), 'running' => $rows->where('output', '>', 0)->count(),
                'lines' => $rows->count(), 'gap' => $linePlan === null ? null : $dprPlan - $linePlan,
                'eff' => $this->monthEfficiency($effDays->only([$date]), 'actual'), 'eff_plan' => $this->monthEfficiency($effDays->only([$date]), 'plan'),
            ];
        })->values();

        $lines = $lineDays->groupBy('line')->map(function (Collection $days, $line) {
            $days = $days->sortBy('date')->values();
            $changes = 0;
            for ($i = 1; $i < $days->count(); $i++) {
                $changes += $days[$i]['style'] !== $days[$i - 1]['style'] ? 1 : 0;
            }
            $run = $days->where('output', '>', 0);
            $plan = (int) $days->sum('plan');
            $out = (int) $days->sum('output');
            $zero = $days->where('output', 0)->count();

            return [
                'line' => (int) $line, 'days' => $days->count(), 'run' => $run->count(), 'zero' => $zero,
                'planned_zero' => $days->where('output', 0)->where('planned', true)->count(),
                'changes' => $changes, 'plan' => $plan, 'output' => $out,
                'avg' => $run->count() ? (int) round($out / $run->count()) : 0,
                'pct' => $plan > 0 ? round($out / $plan * 100, 1) : null,
                'eff' => $this->efficiency($days), 'eff_plan' => $this->planEfficiency($days),
                'attention' => $zero >= 5 || $changes >= 2 || ($plan > 0 && $out / $plan < 0.85),
            ];
        })->sortBy('line')->values();

        $plan_total = (int) $daily->sum('dpr_plan');
        $out_total = (int) $daily->sum('output');
        $runLineDays = (int) $daily->sum('running');

        $kpi = [
            'plan' => $plan_total, 'output' => $out_total, 'short' => $plan_total - $out_total,
            'pct' => $plan_total > 0 ? round($out_total / $plan_total * 100, 1) : null,
            'days' => $daily->count(), 'zero_days' => (int) $lines->sum('zero'),
            'planned_zero' => (int) $lines->sum('planned_zero'), 'style_changes' => (int) $lines->sum('changes'),
            'avg_output' => $runLineDays ? (int) round($out_total / $runLineDays) : 0,
            'eff' => $this->monthEfficiency($effDays, 'actual'), 'eff_plan' => $this->monthEfficiency($effDays, 'plan'), 'lines' => $lines->count(),
            'avg_daily' => $daily->count() ? (int) round($out_total / $daily->count()) : 0,
        ];

        return [
            'month' => $start->format('Y-m'), 'month_label' => $start->format('F Y'), 'source' => $source,
            'has_data' => $lineDays->isNotEmpty(), 'kpi' => $kpi, 'daily' => $daily, 'lines' => $lines, 'line_days' => $lineDays,
            'flags' => $this->flags($daily),
            'compare' => $source === 'compare' ? $this->compare($dprAll) : null,
            'counts' => ['upload' => $dprAll->where('source', 'upload')->count(), 'entry' => $dprAll->where('source', 'entry')->count()],
        ];
    }

    /** Choose which rows count, per the source setting. */
    private function pick(Collection $rows, string $dateColumn, string $source): Collection
    {
        $day = fn ($r) => $r->{$dateColumn}->toDateString();

        return match ($source) {
            'upload' => $rows->where('source', 'upload')->values(),
            'entry' => $rows->where('source', 'entry')->values(),
            default => (function () use ($rows, $day) {
                $entryDays = $rows->where('source', 'entry')->map($day)->unique()->flip();

                return $rows->filter(fn ($r) => $r->source === 'entry' || ! $entryDays->has($day($r)))->values();
            })(),
        };
    }

    /**
     * One record per line per day. Two styles on one line in a day are added
     * together; the style that made more pieces is the line's style for the day.
     *
     * @return Collection<int, array<string, mixed>>
     */
    private function lineDays(Collection $dpr): Collection
    {
        return $dpr->groupBy(fn ($r) => $r->report_date->toDateString().'|'.$r->line_no)->map(function (Collection $rows) {
            $main = $rows->sortByDesc('output_qty')->first();

            return [
                'date' => $main->report_date->toDateString(), 'line' => $main->line_no, 'style' => $main->style,
                'plan' => (int) $rows->sum('plan_qty'), 'output' => (int) $rows->sum('output_qty'),
                'earned' => (float) $rows->sum(fn ($r) => $r->output_qty * (float) $r->smv),
                'plan_earned' => (float) $rows->sum(fn ($r) => $r->plan_qty * (float) $r->smv),
                'allocated' => (float) ($rows->max('operators') * $rows->max('work_hours') * 60),
            ];
        })->values();
    }

    /** Earned minutes / allocated minutes as a percentage, or null when hours are not known. */
    private function efficiency(Collection $lineDays): ?float
    {
        $allocated = (float) $lineDays->sum('allocated');

        return $allocated > 0 ? round($lineDays->where('allocated', '>', 0)->sum('earned') / $allocated * 100, 1) : null;
    }

    /** The efficiency the DPR plan quantity would give: planned pieces x SMV / allocated minutes. */
    private function planEfficiency(Collection $lineDays): ?float
    {
        $allocated = (float) $lineDays->sum('allocated');

        return $allocated > 0 ? round($lineDays->where('allocated', '>', 0)->sum('plan_earned') / $allocated * 100, 1) : null;
    }

    /** Hours and earned hours of all lines on one day. @return array{hours: float, actual: float, plan: float} */
    private function dayEfficiency(?ProductionDprDayTotal $sheet, Collection $rows): array
    {
        if ($sheet) {
            $hours = (float) $sheet->allocated;

            return ['hours' => $hours, 'actual' => $sheet->actual_eff * $hours, 'plan' => $sheet->plan_eff * $hours];
        }
        $rows = $rows->where('allocated', '>', 0);

        return ['hours' => $rows->sum('allocated') / 60, 'actual' => $rows->sum('earned') / 60, 'plan' => $rows->sum('plan_earned') / 60];
    }

    /** Efficiency of one or more days in %, weighted by hours. */
    private function monthEfficiency(Collection $days, string $key): ?float
    {
        $hours = (float) $days->sum('hours');

        return $hours > 0 ? round($days->sum($key) / $hours * 100, 1) : null;
    }

    /** Things a manager should look at first, in plain words. @return list<string> */
    private function flags(Collection $daily): array
    {
        $flags = [];

        foreach ($daily->where('line_plan', null)->where('output', '>', 0) as $d) {
            $flags[] = "{$d['label']}: {$d['output']} pcs produced but the Line Plan has no plan for this day.";
        }

        foreach ($daily->filter(fn ($d) => $d['gap'] !== null && abs($d['gap']) >= 500)->sortByDesc(fn ($d) => abs($d['gap']))->take(3) as $d) {
            $flags[] = sprintf('%s: Line Plan %s vs DPR plan %s (%s pcs apart).', $d['label'], number_format($d['line_plan']), number_format($d['dpr_plan']), number_format(abs($d['gap'])));
        }

        return $flags;
    }

    /** Upload vs entry, day by day, for the Compare view. @return list<array<string, mixed>> */
    private function compare(Collection $dprAll): array
    {
        $days = fn (string $source) => $dprAll->where('source', $source)
            ->groupBy(fn ($r) => $r->report_date->toDateString())
            ->map(fn ($g) => ['plan' => (int) $g->sum('plan_qty'), 'output' => (int) $g->sum('output_qty'), 'lines' => $g->pluck('line_no')->unique()->count()]);

        $up = $days('upload');
        $en = $days('entry');

        return $up->keys()->merge($en->keys())->unique()->sort()->values()->map(function (string $date) use ($up, $en) {
            $u = $up->get($date);
            $e = $en->get($date);

            return [
                'label' => Carbon::parse($date)->format('d M · D'), 'upload' => $u['output'] ?? null, 'entry' => $e['output'] ?? null,
                'gap' => $u && $e ? $e['output'] - $u['output'] : null,
                'status' => ! $u ? 'Entry only' : (! $e ? 'Upload only' : ($e['output'] === $u['output'] ? 'Same' : 'Different')),
            ];
        })->all();
    }
}
