<?php

namespace App\Services;

use App\Models\ProductionBuildupDay;
use App\Models\ProductionDprEntry;
use App\Models\ProductionDutyDay;
use App\Models\ProductionLinePlan;
use App\Models\ProductionOffDay;
use App\Models\ProductionResponsible;
use App\Models\ProductionShipmentFob;
use App\Models\ProductionShipmentRow;
use App\Support\ProductionFloors;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The management picture: Humana total, cumulative from the 1st of the month up to a chosen day,
 * with cutting, sewing, finishing, shipment, efficiency, DHU and the three floors side by side.
 * Same words and thresholds as the printed Daily Production Summary:
 *   On track 95% or more of plan, Watch 85-95%, Behind under 85%.
 */
class ProductionOverviewService
{
    public function __construct(private ProductionReportService $reports, private ProductionQualityShipmentService $quality, private ProductionMachineService $machines, private ProductionHeadlines $headlines)
    {
    }

    public static function status(?float $pct): array
    {
        return $pct === null ? ['—', 'secondary'] : ($pct >= 95 ? ['On track', 'success'] : ($pct >= 85 ? ['Watch', 'warning'] : ['Behind', 'danger']));
    }

    /** Newest day that has DPR numbers, inside a month when one is given. */
    public function latestDate(?string $month = null): ?string
    {
        $q = ProductionDprEntry::query()->counted()->notIdleOffDay();
        if ($month) {
            $s = Carbon::createFromFormat('!Y-m', $month);
            $q->whereDate('report_date', '>=', $s->toDateString())->whereDate('report_date', '<=', $s->copy()->endOfMonth()->toDateString());
        }
        $d = $q->max('report_date');

        return $d ? Carbon::parse($d)->toDateString() : null;
    }

    public function latestMonth(): string
    {
        $d = $this->latestDate() ?? ProductionLinePlan::max('plan_date');

        return $d ? Carbon::parse($d)->format('Y-m') : Carbon::now('Asia/Dhaka')->format('Y-m');
    }

    /** The day the numbers run up to: the one asked for if it lies in the month, else the newest DPR day. */
    public function resolveUpTo(string $month, ?string $upTo): ?string
    {
        $s = Carbon::createFromFormat('!Y-m', $month);
        if ($upTo && preg_match('/^\d{4}-\d{2}-\d{2}$/', $upTo) && Carbon::parse($upTo)->between($s, $s->copy()->endOfMonth())) {
            return $upTo;
        }

        return $this->latestDate($month);
    }

    /** @return array<string, mixed> */
    public function build(string $month, ?string $upTo = null, ?string $floor = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $end = $start->copy()->endOfMonth();
        $upTo = $this->resolveUpTo($month, $upTo);
        $floor = array_key_exists((string) $floor, ProductionFloors::MAP) ? $floor : null;
        $base = ['month' => $month, 'month_label' => $start->format('F Y'), 'floor' => $floor, 'floor_label' => ProductionFloors::label($floor), 'up_to' => $upTo, 'has_data' => false];

        if (! $upTo) {
            return $base;
        }

        $rep = $this->reports->build($month, 'any', ProductionFloors::lines($floor), $upTo);
        if (! $rep['has_data']) {
            return $base;
        }

        $to = Carbon::parse($upTo);
        $ld = $rep['line_days'];
        $days = max(1, $rep['daily']->count());
        $sew = $this->metrics($ld, $days);

        $machine = $rep['machine'];
        $sew['eff'] = $rep['kpi']['eff'];
        $sew['changes_plan'] = $rep['kpi']['style_changes_plan'];

        $floors = [];
        foreach (ProductionFloors::MAP as $key => $f) {
            $g = $ld->filter(fn ($r) => ProductionFloors::of($r['line']) === $key)->values();
            if ($g->isNotEmpty()) {
                $floors[$key] = $this->metrics($g, $days) + ['eff' => $machine['floors'][$key]['eff'] ?? null, 'key' => $key, 'label' => $f['label'], 'range' => ProductionFloors::range($key), 'lines_total' => $g->pluck('line')->unique()->count()];
            }
        }

        // The same figures for each PM and for each Head: their lines this month, and on the last day.
        $responsibles = ProductionResponsible::ordered();
        $pmOf = fn (int $line) => $responsibles->first(fn ($x) => $x->covers($line))?->pm_name;
        $team = function (Collection $rows) use ($ld, $days, $machine, $upTo): ?array {
            $mine = fn ($r) => $rows->contains(fn ($x) => $x->covers($r['line']));
            $g = $ld->filter($mine)->values();
            if ($g->isEmpty()) {
                return null;
            }
            $last = $g->where('date', $upTo);
            $lastPlan = (int) $last->sum('plan');

            return $this->metrics($g, $days) + [
                'range' => ProductionResponsible::rangeOf($rows), 'eff' => $machine['has_data'] ? $this->machines->efficiency($machine['line_days']->where('output', '>', 0)->filter($mine)) : null,
                'last_plan' => $lastPlan, 'last_output' => (int) $last->sum('output'), 'last_pct' => $lastPlan > 0 ? round($last->sum('output') / $lastPlan * 100, 1) : null,
            ];
        };
        $people = $heads = [];
        foreach ($responsibles as $x) {
            if ($t = $team(collect([$x]))) {
                $people[] = $t + ['pm' => $x->pm_name, 'head' => $x->head_name];
            }
        }
        foreach (ProductionResponsible::byHead($responsibles) as $rows) {
            if ($t = $team($rows)) {
                $heads[] = $t + ['head' => trim($rows->first()->head_name), 'pms' => $rows->pluck('pm_name')->unique()->values()->all()];
            }
        }

        $stages = [];
        $bu = ProductionBuildupDay::whereDate('report_date', '>=', $start->toDateString())->whereDate('report_date', '<=', $upTo)->get();
        $bu = ProductionOffDay::withoutIdle($bu, 'report_date', 'actual_qty', 'stage');
        foreach (ProductionBuildupDay::STAGES as $key => $label) {
            $g = $bu->where('stage', $key)->filter(fn ($r) => $r->plan_qty > 0 || $r->actual_qty > 0);
            if ($key === 'sewing') {
                continue; // sewing comes from the DPR lines, which can be split by floor
            }
            $plan = (int) $g->sum('plan_qty');
            $act = (int) $g->sum('actual_qty');
            $n = max(1, $g->count());
            $stages[$key] = [
                'label' => $label, 'plan' => $plan, 'actual' => $act, 'var' => $act - $plan, 'pct' => $plan > 0 ? round($act / $plan * 100, 1) : null,
                'avg' => (int) round($act / $n), 'plan_avg' => (int) round($plan / $n), 'has' => $g->isNotEmpty(),
            ];
        }

        $ship = $this->shipment($start, $end, $to);
        $dhu = $this->quality->dhu($month, ProductionFloors::lines($floor), $upTo);

        $lastDpr = $this->latestDate();
        $missing = $lastDpr ? ProductionLinePlan::whereDate('plan_date', '>', $lastDpr)->whereDate('plan_date', '<=', Carbon::now('Asia/Dhaka')->toDateString())
            ->where('plan_qty', '>', 0)->orderBy('plan_date')->pluck('plan_date')->map(fn ($d) => Carbon::parse($d)->toDateString())->unique()->values()->all() : [];
        if ($lastDpr) {
            $now = Carbon::now('Asia/Dhaka')->toDateString();
            $missing = collect($missing)->merge(ProductionDutyDay::between(Carbon::parse($lastDpr)->addDay()->toDateString(), $now))
                ->diff(ProductionOffDay::between($lastDpr, $now)->keys())->unique()->sort()->values()->all();
        }

        $cut = $stages['cutting'] ?? null;
        $fin = $stages['finishing'] ?? null;
        $sentence = sprintf(
            'Humana %s: Sewing %s of plan (%s)%s%s. Efficiency %s, target %s. Zero output days %d.%s',
            $this->range($start, $to), $this->pct($sew['pct']), $this->signed($sew['var']).', '.$this->signedPct($sew['pct']),
            $cut && $cut['has'] ? ', Cutting '.$this->pct($cut['pct']) : '', $fin && $fin['has'] ? ', Finishing '.$this->pct($fin['pct']) : '',
            $this->pct($sew['eff']), $this->pct($machine['target']), $sew['zero'],
            $ship['upto']['order'] > 0 ? ' Shipped '.$this->pct($ship['upto']['pct']).' of orders up to '.$to->format('j M').'.' : ''
        );

        // The lines of the last day, each with its reason when it made nothing.
        $covered = $machine['has_data'] && $machine['daily']->has($upTo);
        $lastDay = $ld->where('date', $upTo)->sortBy('line')->map(fn ($r) => [
            'line' => $r['line'], 'pm' => $pmOf($r['line']), 'style' => $r['style'], 'plan' => $r['plan'], 'output' => $r['output'], 'pct' => $r['plan'] > 0 ? round($r['output'] / $r['plan'] * 100, 1) : null,
            'reason' => $r['output'] > 0 ? null : (ProductionMachineService::reasonFor($machine, $r['line'], $upTo) ?? ($covered || ! $machine['has_data'] ? null : 'Waiting for Excel')),
        ])->values();

        $d = array_merge($base, [
            'has_data' => true, 'range_label' => $this->range($start, $to), 'mtd_label' => 'Month to Date: '.$this->range($start, $to).' '.$to->format('Y'), 'up_to_label' => $to->format('D, j M Y'), 'sentence' => $sentence,
            'sewing' => $sew, 'floors' => $floors, 'people' => $people, 'heads' => $heads, 'stages' => $stages, 'ship' => $ship, 'dhu' => $dhu, 'daily' => $rep['daily'], 'lines' => $rep['lines']->map(fn ($l) => $l + ['pm' => $pmOf($l['line'])]),
            'machine' => $machine, 'last_day' => $lastDay,
            'attention' => $this->attention($rep, $ship, $dhu, $machine, $to),
            'sources' => [
                'dpr_to' => $to->format('j M'), 'ship_asof' => $to->format('j M'), 'has_ship' => $ship['has'],
                'has_buildup' => $bu->isNotEmpty(), 'has_dhu' => $dhu['has_data'], 'missing' => array_map(fn ($d) => Carbon::parse($d)->format('j M'), array_slice($missing, 0, 4)),
            ],
            'checks' => array_merge($this->checks($rep, $bu, $ld), $this->machines->compare($machine, $ld)),
        ]);

        return $d + $this->headlines->for($d);
    }

    /**
     * One row per DPR day: sewing against plan, the three floors, running lines, efficiency, cutting, finishing,
     * DHU and what was due to ship that day. Used by the Day Details page.
     *
     * @return array<string, mixed>
     */
    public function days(string $month, ?string $upTo = null, ?string $floor = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $upTo = $this->resolveUpTo($month, $upTo);
        $floor = array_key_exists((string) $floor, ProductionFloors::MAP) ? $floor : null;
        $base = ['month' => $month, 'month_label' => $start->format('F Y'), 'floor' => $floor, 'up_to' => $upTo, 'has_data' => false, 'rows' => collect()];
        if (! $upTo) {
            return $base;
        }

        $lines = ProductionFloors::lines($floor);
        $rep = $this->reports->build($month, 'any', $lines, $upTo);
        if (! $rep['has_data']) {
            return $base;
        }

        $ld = $rep['line_days']->groupBy('date');
        $bu = ProductionBuildupDay::whereDate('report_date', '>=', $start->toDateString())->whereDate('report_date', '<=', $upTo)->get()->groupBy(fn ($b) => $b->report_date->toDateString());
        $dhuMonth = $this->quality->dhu($month, $lines, $upTo);
        $dhu = $dhuMonth['daily']->keyBy('date');
        $bu = $bu->map(fn ($g) => ProductionOffDay::withoutIdle($g, 'report_date', 'actual_qty', 'stage'));
        $ship = ProductionShipmentRow::whereDate('ex_factory_date', '>=', $start->toDateString())->whereDate('ex_factory_date', '<=', $upTo)->get()
            ->groupBy(fn ($r) => $r->ex_factory_date->toDateString());

        $rows = $rep['daily']->map(function (array $d) use ($ld, $bu, $dhu, $ship) {
            $g = $ld->get($d['date'], collect());
            $fp = [];
            foreach (ProductionFloors::MAP as $key => $f) {
                $fg = $g->filter(fn ($r) => ProductionFloors::of($r['line']) === $key);
                $p = (int) $fg->sum('plan');
                $fp[$key] = $fg->isEmpty() || $p <= 0 ? null : round($fg->sum('output') / $p * 100, 1);
            }
            $stage = fn (string $k) => ($b = $bu->get($d['date'])?->firstWhere('stage', $k)) ? ['plan' => $b->plan_qty, 'actual' => $b->actual_qty, 'pct' => $b->plan_qty > 0 ? round($b->actual_qty / $b->plan_qty * 100, 1) : null] : null;
            $sh = $ship->get($d['date']);

            return $d + [
                'floors' => $fp, 'cutting' => $stage('cutting'), 'finishing' => $stage('finishing'),
                'dhu' => ($x = $dhu->get($d['date'])) ? $x['dhu'] : null,
                'ship_order' => $sh ? (int) $sh->sum('order_qty') : null, 'ship_qty' => $sh ? (int) $sh->sum('ship_qty') : null,
            ];
        })->values();

        // The month so far, worked out the same way as the Overview cards so both pages agree.
        $pc = fn ($a, $b) => $b > 0 ? round($a / $b * 100, 1) : null;
        $stageTotal = fn (string $k) => ($g = $bu->flatten(1)->where('stage', $k))->sum('plan_qty') > 0
            ? ['plan' => (int) $g->sum('plan_qty'), 'actual' => (int) $g->sum('actual_qty'), 'pct' => $pc($g->sum('actual_qty'), $g->sum('plan_qty'))] : null;
        $byFloor = $rep['line_days']->groupBy(fn ($r) => ProductionFloors::of($r['line']) ?? '');
        $shipped = $ship->flatten(1);
        $total = [
            'line_plan' => $rows->whereNotNull('line_plan')->isEmpty() ? null : (int) $rows->sum('line_plan'),
            'dpr_plan' => $rep['kpi']['plan'], 'output' => $rep['kpi']['output'], 'pct' => $rep['kpi']['pct'],
            'floors' => array_map(fn ($key) => $pc($byFloor->get($key, collect())->sum('output'), $byFloor->get($key, collect())->sum('plan')), array_combine(array_keys(ProductionFloors::MAP), array_keys(ProductionFloors::MAP))),
            'eff' => $rep['kpi']['eff'],
            'cutting' => $stageTotal('cutting'), 'finishing' => $stageTotal('finishing'), 'dhu' => $dhuMonth['kpi']['dhu'] ?? null,
            'ship_order' => $shipped->isEmpty() ? null : (int) $shipped->sum('order_qty'), 'ship_qty' => $shipped->isEmpty() ? null : (int) $shipped->sum('ship_qty'),
        ];

        return array_merge($base, ['has_data' => true, 'rows' => $rows, 'total' => $total, 'dhu_target' => $dhuMonth['target'], 'range_label' => $this->range($start, Carbon::parse($upTo))]);
    }

    /**
     * All lines of one day, grouped by floor, with the month-to-date result of each line next to the day.
     *
     * @return array<string, mixed>
     */
    public function dayDetail(string $month, string $date, ?string $floor = null): array
    {
        $floor = array_key_exists((string) $floor, ProductionFloors::MAP) ? $floor : null;
        $rep = $this->reports->build($month, 'any', ProductionFloors::lines($floor), $date);
        $ld = $rep['line_days'];
        $today = $ld->where('date', $date);
        $ran = $rep['machine']['has_data'] ? $rep['machine']['line_days']->where('date', $date)->where('output', '>', 0) : collect();
        $cum = $ld->groupBy('line');

        $lp = ProductionLinePlan::whereDate('plan_date', $date)->get();
        $lp = $lp->where('source', 'entry')->isNotEmpty() ? $lp->where('source', 'entry') : $lp;
        $lpBy = $lp->groupBy('line_no')->map(fn ($g) => (int) $g->sum('plan_qty'));
        $hasLp = $lp->isNotEmpty();

        $responsibles = ProductionResponsible::ordered();
        $floors = [];
        foreach (ProductionFloors::MAP as $key => $f) {
            $rows = $today->filter(fn ($r) => ProductionFloors::of($r['line']) === $key)->sortBy('line')->map(function (array $r) use ($cum, $lpBy, $hasLp, $ran, $responsibles) {
                $c = $cum->get($r['line'], collect());
                $cp = (int) $c->sum('plan');
                $linePlan = $hasLp ? (int) $lpBy->get($r['line'], 0) : null;
                $pct = $r['plan'] > 0 ? round($r['output'] / $r['plan'] * 100, 1) : null;
                $diff = $r['output'] - $r['plan'];

                if ($r['output'] === 0) {
                    $status = ['Empty', 'dark'];
                    $note = $r['plan'] > 0 ? 'Plan in DPR, no output' : ($linePlan ? 'Planned, not run' : '');
                } else {
                    $status = ProductionOverviewService::status($pct);
                    $note = $hasLp && ! $linePlan ? 'Ran without Line Plan' : ($diff > 0 ? 'Above plan +'.number_format($diff) : ($diff === 0 ? 'Plan achieved' : 'Short '.number_format(-$diff).' pcs'));
                }

                return $r + [
                    'pm' => $responsibles->first(fn ($x) => $x->covers($r['line']))?->pm_name,
                    'line_plan' => $linePlan, 'var' => $diff, 'pct' => $pct, 'status' => $status, 'note' => $note,
                    'cum_pct' => $cp > 0 ? round($c->sum('output') / $cp * 100, 1) : null, 'zero_days' => $c->where('output', 0)->count(),
                    'eff' => $this->machines->efficiency($ran->where('line', $r['line'])),
                ];
            })->values();

            if ($rows->isEmpty()) {
                continue;
            }

            $plan = (int) $rows->sum('plan');
            $out = (int) $rows->sum('output');
            $cm = $ld->filter(fn ($r) => ProductionFloors::of($r['line']) === $key);
            $cmPlan = (int) $cm->sum('plan');

            $floors[$key] = [
                'key' => $key, 'label' => $f['label'], 'range' => ProductionFloors::range($key), 'rows' => $rows,
                'total' => [
                    'line_plan' => $hasLp ? (int) $rows->sum(fn ($r) => (int) $r['line_plan']) : null, 'plan' => $plan, 'output' => $out, 'var' => $out - $plan,
                    'pct' => $plan > 0 ? round($out / $plan * 100, 1) : null, 'cum_pct' => $cmPlan > 0 ? round($cm->sum('output') / $cmPlan * 100, 1) : null,
                    'running' => $rows->where('output', '>', 0)->count(), 'lines' => $rows->count(),
                    'eff' => $this->machines->efficiency($ran->filter(fn ($r) => ProductionFloors::of($r['line']) === $key)),
                ],
            ];
        }

        return ['date' => $date, 'label' => Carbon::parse($date)->format('l, j F Y'), 'floors' => $floors, 'has_line_plan' => $hasLp];
    }

    /** Totals and averages for any set of line-days. */
    private function metrics(Collection $ld, int $days): array
    {
        $plan = (int) $ld->sum('plan');
        $out = (int) $ld->sum('output');
        $run = $ld->where('output', '>', 0)->count();
        $planned = $ld->where('plan', '>', 0)->count();
        $avgLine = $run ? (int) round($out / $run) : 0;
        $planLine = $planned ? (int) round($plan / $planned) : 0;

        $changes = 0;
        $changeLines = [];
        foreach ($ld->groupBy('line') as $line => $g) {
            $g = $g->sortBy('date')->values();
            $n = 0;
            for ($i = 1; $i < $g->count(); $i++) {
                $n += $g[$i]['style'] !== $g[$i - 1]['style'] ? 1 : 0;
            }
            $changes += $n;
            if ($n >= 2) {
                $changeLines[] = (int) $line;
            }
        }
        sort($changeLines);

        $zeroByLine = $ld->where('output', 0)->groupBy('line')->map->count()->sortDesc();
        $lineCount = max(1, $ld->pluck('line')->unique()->count());

        return [
            'plan' => $plan, 'output' => $out, 'var' => $out - $plan, 'pct' => $plan > 0 ? round($out / $plan * 100, 1) : null,
            'days' => $days, 'avg_day' => (int) round($out / $days), 'plan_day' => (int) round($plan / $days),
            'avg_line' => $avgLine, 'plan_line' => $planLine, 'avg_line_gap' => (int) round(($run ? $out / $run : 0) - ($planned ? $plan / $planned : 0)),
            'avg_line_pct' => $planned && $plan > 0 ? round((($run ? $out / $run : 0) / ($plan / $planned) - 1) * 100, 1) : null, 'avg_line_x' => $run ? $out / $run : 0, 'plan_line_x' => $planned ? $plan / $planned : 0,
            'zero' => $ld->where('output', 0)->count(), 'planned_zero' => $ld->where('output', 0)->where('planned', true)->count(),
            'empty_actual' => round($ld->where('output', 0)->count() / $days, 1), 'empty_plan' => round($ld->where('planned', false)->count() / $days, 1),
            'lines' => $lineCount, 'top_zero' => $zeroByLine->take(4)->map(fn ($n, $l) => ['line' => (int) $l, 'days' => $n])->values()->all(),
            'changes' => $changes, 'changes_avg' => round($changes / $lineCount, 1), 'change_lines' => $changeLines,
        ];
    }

    /** @return array<string, mixed> */
    private function shipment(Carbon $start, Carbon $end, Carbon $to): array
    {
        $rows = ProductionShipmentRow::whereDate('ex_factory_date', '>=', $start->toDateString())->whereDate('ex_factory_date', '<=', $end->toDateString())->get();
        $fob = ProductionShipmentFob::whereDate('ex_factory_date', '>=', $start->toDateString())->whereDate('ex_factory_date', '<=', $end->toDateString())->get();
        $by = fn (Collection $g) => ['order' => (int) $g->sum('order_qty'), 'cutting' => (int) $g->sum('cutting_qty'), 'input' => (int) $g->sum('input_qty'), 'output' => (int) $g->sum('output_qty'), 'pack' => (int) $g->sum('pack_qty'), 'ship' => (int) $g->sum('ship_qty')];
        $pc = fn ($a, $b) => $b > 0 ? round($a / $b * 100, 1) : null;

        $past = $rows->filter(fn ($r) => $r->ex_factory_date->lte($to));
        $next = $rows->filter(fn ($r) => $r->ex_factory_date->gt($to));
        $u = $by($past);
        $up = $by($next);
        $all = $by($rows);
        $fobPast = $fob->filter(fn ($r) => $r->ex_factory_date->lte($to));

        return [
            'has' => $rows->isNotEmpty(),
            'upto' => $u + ['pct' => $pc($u['ship'], $u['order']), 'left' => max(0, $u['order'] - $u['ship']), 'var' => $u['ship'] - $u['order'],
                'fob_plan' => (float) $fobPast->sum('plan_fob'), 'fob_ship' => (float) $fobPast->sum('ship_fob'), 'fob_pct' => $pc((float) $fobPast->sum('ship_fob'), (float) $fobPast->sum('plan_fob'))],
            'month' => $all + ['pct' => $pc($all['ship'], $all['order'])],
            'next' => $up + [
                'from' => $next->min('ex_factory_date')?->format('j M'), 'to' => $next->max('ex_factory_date')?->format('j M'),
                'cutting_pct' => $pc($up['cutting'], $up['order']), 'input_pct' => $pc($up['input'], $up['order']), 'output_pct' => $pc($up['output'], $up['order']), 'pack_pct' => $pc($up['pack'], $up['order']),
                'to_sew' => (int) $next->sum(fn ($r) => max(0, $r->order_qty - $r->output_qty)), 'to_pack' => (int) $next->sum(fn ($r) => max(0, $r->order_qty - $r->pack_qty)),
            ],
            'by_date' => $next->groupBy(fn ($r) => $r->ex_factory_date->toDateString())->sortKeys()->map(function (Collection $g, string $d) use ($by, $pc) {
                $t = $by($g);

                return $t + ['date' => $d, 'label' => Carbon::parse($d)->format('j M · D'), 'pack_pct' => $pc($t['pack'], $t['order']), 'left' => max(0, $t['order'] - $t['pack'])];
            })->values(),
        ];
    }

    /** What a manager should look at first, most urgent first. @return list<array{level: string, text: string}> */
    private function attention(array $rep, array $ship, array $dhu, array $machine, Carbon $to): array
    {
        $out = [];

        foreach ($ship['by_date']->filter(fn ($d) => Carbon::parse($d['date'])->lte($to->copy()->addDays(3)) && ($d['pack_pct'] ?? 100) < 95)->take(3) as $d) {
            $out[] = ['level' => 'danger', 'text' => sprintf('Ex-factory %s: %s pcs not packed yet (%s%% packed).', $d['label'], number_format($d['left']), $d['pack_pct'] ?? 0)];
        }

        if ($machine['has_data'] && $top = collect($machine['reasons'])->first()) {
            $out[] = ['level' => 'danger', 'text' => sprintf('%s stopped %d line(s) for %d line-days, about %s pcs lost (to %s).', $top['name'], $top['lines'], $top['count'], number_format($top['loss']), $machine['last_label'])];
        }

        foreach ($rep['lines']->filter(fn ($l) => $l['pct'] !== null && $l['pct'] < 85 && $l['plan'] >= 500)->sortBy('pct')->take(3) as $l) {
            $out[] = ['level' => 'warning', 'text' => sprintf('Line %02d is at %s%% of plan, %d zero-output day(s).', $l['line'], $l['pct'], $l['zero'])];
        }

        foreach (($dhu['worst_lines'] ?? collect())->take(2) as $l) {
            if ($l['dhu'] > $dhu['target']) {
                $out[] = ['level' => 'warning', 'text' => sprintf('Line %02d DHU is %s%%, above the %s%% target.', $l['line'], $l['dhu'], $dhu['target'])];
            }
        }

        return array_slice($out, 0, 7);
    }

    /** Data checks, in plain words. @return list<string> */
    private function checks(array $rep, Collection $bu, Collection $ld): array
    {
        $c = array_slice($rep['flags'], 0, 4);

        // The build-up sheet and the DPR lines should say the same about sewing.
        foreach ($bu->where('stage', 'sewing') as $b) {
            $dprOut = (int) $ld->where('date', $b->report_date->toDateString())->sum('output');
            if ($dprOut > 0 && abs($dprOut - $b->actual_qty) >= 10 && count($c) < 6) {
                $c[] = sprintf('%s sewing: %s in the DPR lines, %s in the build-up sheet.', $b->report_date->format('j M'), number_format($dprOut), number_format($b->actual_qty));
            }
        }

        return $c;
    }

    /**
     * The management cards, ready to show: the same six tiles, six smaller cards, PM and Head cards and floor rows on the
     * Overview page and in the daily mail, so both always say the same thing.
     * Tone: success / warning / danger / secondary (no data).
     *
     * @param  array<string, mixed>  $d  output of build()
     * @return array{tiles: list<array<string, mixed>>, stats: list<array<string, mixed>>, floors: list<array<string, mixed>>, people: list<array<string, mixed>>, heads: list<array<string, mixed>>}
     */
    public function cards(array $d): array
    {
        if (! ($d['has_data'] ?? false)) {
            return ['tiles' => [], 'stats' => [], 'floors' => [], 'people' => [], 'heads' => []];
        }

        $sew = $d['sewing'];
        $sm = $d['ship']['month'];
        $dhu = $d['dhu'];
        $n = fn ($v) => number_format((float) $v);
        $qty = function (string $key, string $label, string $icon, bool $has, int $act, int $plan, ?float $pct, int $var, string $varText) use ($n) {
            [$status, $tone] = $has ? self::status($pct) : ['No data', 'secondary'];

            return ['key' => $key, 'label' => $label, 'icon' => $icon, 'has' => $has, 'value' => $n($act), 'of' => 'of '.$n($plan),
                'pct' => $this->pct($pct), 'bar' => min(100, (float) ($pct ?? 0)), 'status' => $status, 'tone' => $tone,
                'delta' => $this->signed($var).' '.$varText, 'delta_tone' => $var < 0 ? 'neg' : 'pos'];
        };

        $tiles = [];
        foreach (['cutting' => ['Cutting', 'scissors'], 'sewing' => ['Sewing', 'vector-pen'], 'finishing' => ['Finishing', 'box-seam']] as $k => [$label, $icon]) {
            $st = $k === 'sewing' ? ['has' => true, 'actual' => $sew['output'], 'plan' => $sew['plan'], 'pct' => $sew['pct'], 'var' => $sew['var']] : ($d['stages'][$k] ?? ['has' => false, 'actual' => 0, 'plan' => 0, 'pct' => null, 'var' => 0]);
            $tiles[] = $qty($k, $label, $icon, (bool) $st['has'], (int) $st['actual'], (int) $st['plan'], $st['pct'], (int) $st['var'], 'vs plan');
        }
        // The figures are the Grand Total of the shipment sheet (whole month). The status looks only at
        // the ex-factory dates already due, or the card would read Behind until the last day of the month.
        $shipped = $qty('shipped', 'Shipped', 'truck', $sm['order'] > 0, $sm['ship'], $sm['order'], $sm['pct'], $sm['ship'] - $sm['order'], 'not shipped');
        if ($shipped['has']) {
            [$shipped['status'], $shipped['tone']] = $d['ship']['upto']['order'] > 0 ? self::status($d['ship']['upto']['pct']) : ['Not due yet', 'secondary'];
        }
        $tiles[] = $shipped;

        // One efficiency everywhere: the Machine Efficiency report against its target.
        $m = $d['machine'];
        $gap = $sew['eff'] === null ? null : round($sew['eff'] - $m['target'], 1);
        $effTone = $gap === null ? 'secondary' : ($gap >= -0.5 ? 'success' : ($gap >= -3 ? 'warning' : 'danger'));
        $tiles[] = ['key' => 'efficiency', 'label' => 'Efficiency', 'icon' => 'speedometer', 'has' => $gap !== null, 'value' => $this->pct($sew['eff']), 'of' => 'target '.$this->pct($m['target']),
            'pct' => null, 'bar' => $gap === null ? 0 : min(100, $sew['eff'] / $m['target'] * 100), 'status' => ['success' => 'On target', 'warning' => 'Watch', 'danger' => 'Below', 'secondary' => 'No data'][$effTone], 'tone' => $effTone,
            'delta' => $gap === null ? '' : ($gap < 0 ? '−' : '+').rtrim(rtrim(number_format(abs($gap), 1), '0'), '.').' pp vs target', 'delta_tone' => ($gap ?? 0) < 0 ? 'neg' : 'pos',
            'note' => $gap !== null && $m['last'] < $d['up_to'] ? 'Data to '.$m['last_label'] : null];

        $dk = $dhu['kpi'] ?? null;
        $dv = $dk['dhu'] ?? null;
        $dTone = ! ($dhu['has_data'] ?? false) || $dv === null ? 'secondary' : ($dv <= $dhu['target'] ? 'success' : ($dv <= $dhu['target'] * 1.5 ? 'warning' : 'danger'));
        $tiles[] = ['key' => 'dhu', 'label' => 'DHU', 'icon' => 'shield-check', 'has' => $dTone !== 'secondary', 'value' => $this->pct($dv), 'of' => 'target '.$dhu['target'].'%',
            'pct' => null, 'bar' => $dv === null ? 0 : min(100, $dv / max(0.1, $dhu['target'] * 2) * 100), 'status' => ['success' => 'Good', 'warning' => 'Watch', 'danger' => 'High', 'secondary' => 'No data'][$dTone], 'tone' => $dTone,
            'delta' => $dv === null ? '' : 'RFT '.$this->pct($dk['rft']), 'delta_tone' => ''];

        // One row of six. The reason lines stop stands next to the zero-output days it explains.
        [$stop, $risk] = array_map(fn ($g) => ['label' => $g['label'], 'value' => $g['value'], 'sub' => $g['sub'], 'sub_tone' => '', 'dot' => $g['tone']], $d['glance']);
        $stats = [
            $stop,
            ['label' => 'Zero-output days', 'icon' => 'slash-circle', 'value' => $n($sew['zero']), 'sub' => $sew['planned_zero'].' had a plan', 'sub_tone' => $sew['zero'] > 0 ? 'neg' : ''],
            $risk,
            ['label' => 'Output per day', 'icon' => 'graph-up', 'value' => $n($sew['avg_day']), 'sub' => 'plan '.$n($sew['plan_day']), 'sub_tone' => $sew['avg_day'] < $sew['plan_day'] ? 'neg' : 'pos'],
            ['label' => 'Per running line', 'icon' => 'diagram-3', 'value' => $n($sew['avg_line']), 'sub' => 'plan '.$n($sew['plan_line']), 'sub_tone' => $sew['avg_line_gap'] < 0 ? 'neg' : 'pos'],
            ['label' => 'Style changes', 'icon' => 'arrow-repeat', 'value' => $n($sew['changes']), 'sub' => ($sew['changes_plan'] === null ? '' : 'plan '.$sew['changes_plan'].', ').$sew['changes_avg'].' per line', 'sub_tone' => $sew['changes_plan'] === null ? '' : ($sew['changes'] > $sew['changes_plan'] ? 'neg' : 'pos')],
        ];

        $floors = [];
        foreach ($d['floors'] as $f) {
            $mf = $d['machine']['has_data'] ? ($d['machine']['floors'][$f['key']] ?? null) : null;
            [$status, $tone] = self::status($f['pct']);
            $floors[] = ['label' => $f['label'], 'range' => $f['range'], 'plan' => $n($f['plan']), 'output' => $n($f['output']), 'var' => $this->signed($f['var']), 'var_tone' => $f['var'] < 0 ? 'neg' : 'pos',
                'pct' => $this->pct($f['pct']), 'bar' => min(100, (float) ($f['pct'] ?? 0)), 'status' => $status, 'tone' => $tone,
                'eff' => $this->pct($f['eff']),
                'per_line' => $n($f['avg_line']), 'zero' => $f['zero'], 'changes' => $f['changes'],
                'reason' => $mf && $mf['reason'] ? $mf['reason']['name'].' ('.$mf['reason']['count'].')' : null];
        }

        // PM and Head cards look the same: name, role, one line under the name, and the figures.
        $person = function (array $x, string $name, string $role, string $sub) use ($n) {
            [$status, $tone] = self::status($x['pct']);

            return ['name' => $name, 'role' => $role, 'sub' => $sub, 'range' => $x['range'], 'plan' => $n($x['plan']), 'output' => $n($x['output']), 'var' => $this->signed($x['var']), 'var_tone' => $x['var'] < 0 ? 'neg' : 'pos',
                'pct' => $this->pct($x['pct']), 'bar' => min(100, (float) ($x['pct'] ?? 0)), 'status' => $status, 'tone' => $tone, 'eff' => $this->pct($x['eff']), 'zero' => $x['zero'],
                'last_pct' => $this->pct($x['last_pct']), 'last_tone' => self::status($x['last_pct'])[1]];
        };
        $people = array_map(fn ($x) => $person($x, $x['pm'], 'PM', $x['head'] ? 'Head: '.$x['head'] : ''), $d['people']);
        $heads = array_map(fn ($x) => $person($x, $x['head'], 'Head', 'PM: '.implode(', ', $x['pms'])), $d['heads']);

        return ['tiles' => $tiles, 'stats' => $stats, 'floors' => $floors, 'people' => $people, 'heads' => $heads];
    }

    private function range(Carbon $a, Carbon $b): string
    {
        return $a->format('j').'–'.$b->format('j M');
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    }

    private function signed(int $v): string
    {
        return ($v < 0 ? '−' : '+').number_format(abs($v));
    }

    private function signedPct(?float $pct): string
    {
        return $pct === null ? '' : ($pct >= 100 ? '+' : '−').rtrim(rtrim(number_format(abs(100 - $pct), 1), '0'), '.').'%';
    }
}
