<?php

namespace App\Services;

use App\Models\ProductionMachineEntry;
use App\Models\ProductionOffDay;
use App\Support\ProductionFloors;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Numbers from the Machine Efficiency Excel: efficiency of the lines that ran, and why the others stood still.
 *
 * Definitions (same as the Excel dashboard):
 *   running efficiency  earned minutes / available minutes of the line-days that had output
 *   zero-output         a line-day whose output is 0; its Remarks cell is the reason
 *   estimated loss      zero-output line-days x average output of a running line-day
 */
class ProductionMachineService
{
    /** Target efficiency of the running lines, in %. */
    public const TARGET = 35.0;

    /** A colour per kind of reason, so one reason keeps its colour on every chart. Others take the spare ones in turn. */
    private const REASON_COLORS = ['input' => '#1f5fa8', 'sms' => '#0f9488', 'layout' => '#d9822b', 'print' => '#7c4fc4'];

    private const SPARE_COLORS = ['#b4487a', '#6b7a1f', '#64748b'];

    /** @return array<string, mixed> */
    public function build(string $month, ?array $lineNos = null, ?string $upTo = null): array
    {
        $start = Carbon::createFromFormat('!Y-m', $month)->startOfMonth();
        $rows = ProductionMachineEntry::whereDate('report_date', '>=', $start->toDateString())
            ->whereDate('report_date', '<=', $upTo ?? $start->copy()->endOfMonth()->toDateString())
            ->orderBy('report_date')->orderBy('line_no')->get();
        $rows = ProductionOffDay::withoutIdle($rows, 'report_date', 'output_qty');
        if ($lineNos !== null) {
            $rows = $rows->filter(fn ($r) => in_array($r->line_no, $lineNos, true))->values();
        }

        $base = ['has_data' => false, 'month' => $month, 'month_label' => $start->format('F Y'), 'target' => self::TARGET];
        if ($rows->isEmpty()) {
            return $base;
        }

        $buyerNames = $this->spellings($rows->pluck('buyer'), fn ($b) => $this->buyerKey($b));
        $days = $this->lineDays($rows, $buyerNames);
        $zero = $days->where('output', 0);
        $ran = $days->where('output', '>', 0);
        $avg = $ran->isEmpty() ? 0 : $ran->sum('output') / $ran->count();
        $reasons = $this->reasons($days, $avg);
        $last = $days->max('date');
        $dayCount = $days->pluck('date')->unique()->count();

        $group = fn (Collection $g) => ['output' => (int) $g->sum('output'), 'line_days' => $g->count(), 'zero' => $g->where('output', 0)->count(), 'eff' => $this->efficiency($g->where('output', '>', 0)), 'reason' => $this->topReason($g, $reasons)];

        return array_merge($base, [
            'has_data' => true, 'last' => $last, 'last_label' => Carbon::parse($last)->format('j M'), 'range_label' => Carbon::parse($days->min('date'))->format('j').'–'.Carbon::parse($last)->format('j M'),
            'kpi' => [
                'eff' => $this->efficiency($ran), 'eff_all' => $this->efficiency($days), 'output' => (int) $days->sum('output'), 'days' => $dayCount,
                'line_days' => $days->count(), 'zero' => $zero->count(), 'zero_share' => round($zero->count() / $days->count() * 100, 1),
                'lines' => $days->pluck('line')->unique()->count(), 'lines_zero' => $zero->pluck('line')->unique()->count(),
                'avg' => (int) round($avg), 'loss' => (int) round($zero->count() * $avg), 'loss_day' => (int) round($zero->count() * $avg / $dayCount),
                'machines' => round($days->avg('machines'), 1),
            ],
            'reasons' => $reasons,
            'daily' => $days->groupBy('date')->sortKeys()->map(fn (Collection $g, string $date) => [
                'date' => $date, 'day' => (int) substr($date, 8), 'label' => Carbon::parse($date)->format('j M'),
                'eff' => $this->efficiency($g->where('output', '>', 0)), 'zero' => $g->where('output', 0)->count(), 'lines' => $g->count(),
            ]),
            'lines' => $days->groupBy('line')->sortKeys()->map(fn (Collection $g, $line) => [
                'line' => (int) $line,
                // reason key => the days it stopped this line
                'stopped' => $g->where('output', 0)->groupBy('reason')->map(fn ($x) => $x->pluck('date')->sort()->values()->all())->all(),
            ] + $group($g)),
            'floors' => collect(ProductionFloors::MAP)->map(fn ($f, $key) => $days->filter(fn ($d) => ProductionFloors::of($d['line']) === $key))->reject->isEmpty()->map($group),
            'buyers' => $days->groupBy('buyer')->map(fn (Collection $g, $buyer) => ['buyer' => $buyer] + $group($g))->sortByDesc('output')->values(),
            'styles' => $days->groupBy('style')->map(fn (Collection $g, $style) => ['style' => (string) $style, 'buyer' => $g->first()['buyer'], 'lines' => $g->pluck('line')->unique()->sort()->values()->all()] + $group($g))->sortByDesc('output')->values(),
            'line_days' => $days,
        ]);
    }

    /** The reason name for one line on one day: null when it ran, or when the Excel does not have that day. */
    public static function reasonFor(array $machine, int $line, string $date): ?string
    {
        if (! $machine['has_data']) {
            return null;
        }
        $day = $machine['line_days']->first(fn ($d) => $d['line'] === $line && $d['date'] === $date);

        return $day && $day['output'] === 0 ? $machine['reasons'][$day['reason']]['name'] : null;
    }

    /**
     * Where this Excel and the DPR do not agree, in plain words. Both describe the same
     * lines and days, so a difference means one of the two files has a mistake.
     *
     * @param  Collection<int, array<string, mixed>>  $dpr  line_days of ProductionReportService::build()
     * @return list<string>
     */
    public function compare(array $machine, Collection $dpr): array
    {
        if (! $machine['has_data']) {
            return [];
        }

        $out = $zero = $minutes = $smv = [];
        $byKey = $dpr->keyBy(fn ($d) => $d['date'].'|'.$d['line']);
        foreach ($machine['line_days']->groupBy('date') as $date => $rows) {
            $both = $rows->filter(fn ($m) => $byKey->has($date.'|'.$m['line']));
            if ($both->isEmpty()) {
                continue; // no DPR for that day: the missing-data alert says so
            }
            $label = Carbon::parse($date)->format('j M');
            $d = $both->map(fn ($m) => $byKey[$date.'|'.$m['line']]);

            if ($both->sum('output') !== $d->sum('output')) {
                $out[] = $label.' ('.number_format($both->sum('output')).' / '.number_format($d->sum('output')).')';
            }
            if ($both->where('output', 0)->count() !== $d->where('output', 0)->count()) {
                $zero[] = $label.' ('.$both->where('output', 0)->count().' / '.$d->where('output', 0)->count().')';
            }
            foreach ($both as $m) {
                $x = $byKey[$date.'|'.$m['line']];
                if ($x['allocated'] > 0 && abs($m['available'] - $x['allocated']) > $x['allocated'] * 0.1) {
                    $minutes[] = $label.' line '.$m['line'];
                }
                if ($m['output'] > 0 && $x['output'] > 0 && $x['earned'] > 0 && abs($m['earned'] / $m['output'] - $x['earned'] / $x['output']) > 0.5) {
                    $smv[] = $label.' line '.$m['line'];
                }
            }
        }

        $say = fn (string $what, array $list, string $unit) => $list === [] ? null
            : $what.' differs on '.count($list).' '.$unit.(count($list) === 1 ? '' : 's').': '.implode(', ', array_slice($list, 0, 6)).(count($list) > 6 ? ' and '.(count($list) - 6).' more' : '').'.';

        return array_values(array_filter([
            $say('Machine Efficiency Excel / DPR: output', $out, 'day'),
            $say('Machine Efficiency Excel / DPR: number of zero-output lines', $zero, 'day'),
            $say('Machine Efficiency Excel / DPR: machines or hours', $minutes, 'line-day'),
            $say('Machine Efficiency Excel / DPR: SMV', $smv, 'line-day'),
        ]));
    }

    /** One record per line per day; two styles on one line in a day are added together, as in the DPR. */
    private function lineDays(Collection $rows, array $buyerNames): Collection
    {
        return $rows->groupBy(fn ($r) => $r->report_date->toDateString().'|'.$r->line_no)->map(function (Collection $g) use ($buyerNames) {
            $main = $g->sortByDesc('output_qty')->first();
            $output = (int) $g->sum('output_qty');

            return [
                'date' => $main->report_date->toDateString(), 'line' => $main->line_no, 'style' => $main->style,
                'buyer' => $buyerNames[$this->buyerKey($main->buyer)] ?? 'Not entered', 'machines' => (int) $g->max('machines'), 'output' => $output,
                'available' => (float) $g->sum('available_min'), 'earned' => (float) $g->sum(fn ($r) => $r->output_qty * $r->smv),
                'remarks' => $output === 0 ? $g->pluck('remarks')->filter()->first() : null,
                'reason' => $output === 0 ? mb_strtolower(trim((string) $g->pluck('remarks')->filter()->first())) : null,
            ];
        })->values();
    }

    /** @return array<string, array<string, mixed>> reason key => name, colour, one letter, counts; biggest first */
    private function reasons(Collection $days, float $avg): array
    {
        $zero = $days->where('output', 0);
        $names = $this->spellings($zero->pluck('remarks'), fn ($r) => mb_strtolower(trim((string) $r)));
        $spare = self::SPARE_COLORS;
        $letters = [];
        $out = [];

        foreach ($zero->groupBy('reason')->sortByDesc(fn ($g) => $g->count()) as $key => $g) {
            $key = (string) $key;
            $name = $key === '' ? 'No reason given' : mb_strtoupper(mb_substr($names[$key], 0, 1)).mb_substr($names[$key], 1);

            $color = null;
            foreach (self::REASON_COLORS as $word => $c) {
                if (str_contains($key, $word) && ! in_array($c, array_column($out, 'color'), true)) {
                    $color = $c;
                    break;
                }
            }

            $letter = collect(mb_str_split(mb_strtoupper(preg_replace('/[^\p{L}]/u', '', $name)).'ABCDEFGHIJKLMNOPQRSTUVWXYZ'))->first(fn ($l) => ! in_array($l, $letters, true)) ?? '?';
            $letters[] = $letter;

            $out[$key] = [
                'name' => $name, 'color' => $color ?? (count($spare) > 1 ? array_shift($spare) : $spare[0]), 'letter' => $letter,
                'count' => $g->count(), 'share' => (int) round($g->count() / $zero->count() * 100), 'lines' => $g->pluck('line')->unique()->count(), 'loss' => (int) round($g->count() * $avg),
            ];
        }

        return $out;
    }

    /** @return array{name: string, count: int}|null */
    private function topReason(Collection $days, array $reasons): ?array
    {
        $top = $days->where('output', 0)->countBy('reason')->sortDesc();

        return $top->isEmpty() ? null : ['name' => $reasons[(string) $top->keys()->first()]['name'], 'count' => $top->first()];
    }

    /** Earned minutes / available minutes in %, for the line-days given. */
    public function efficiency(Collection $days): ?float
    {
        $available = (float) $days->sum('available');

        return $available > 0 ? round($days->sum('earned') / $available * 100, 1) : null;
    }

    /** "MACY'S", "MACYS" and "Macy,s" are one buyer: compare letters and digits only. */
    private function buyerKey(?string $buyer): string
    {
        return mb_strtoupper(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $buyer));
    }

    /** @return array<string, string> key => the spelling used most often */
    private function spellings(Collection $values, callable $key): array
    {
        return $values->map(fn ($v) => trim((string) $v))->filter(fn ($v) => $v !== '')->groupBy($key)
            ->map(fn ($g) => (string) $g->countBy()->sortDesc()->keys()->first())->all();
    }
}
