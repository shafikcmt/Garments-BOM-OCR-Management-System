<?php

namespace App\Services;

use App\Support\StyleCodeParser;
use Illuminate\Support\Collection;

/**
 * Every style of the month next to each other, joined from the four uploads:
 *   DPR                 plan, output, lines, zero-output line-days
 *   Machine Efficiency  efficiency of the line-days that ran (the DPR hours when that Excel is not uploaded)
 *   DHU                 defects per 100 checked
 *   Shipment Plan       order, packed and shipped of the whole month
 *
 * The uploads are typed by different people, so styles are matched without looking at spaces or capitals.
 * A style that one upload does not have keeps null there, never 0.
 */
class ProductionStyleComparison
{
    /**
     * @param  array<string, mixed>  $rep  output of ProductionReportService::build()
     * @param  Collection<int, \App\Models\ProductionShipmentRow>  $shipRows
     * @return array{rows: Collection<int, array<string, mixed>>, says: array<string, string>}
     */
    public function build(array $rep, Collection $shipRows, array $dhu, array $machine): array
    {
        $by = fn (iterable $rows) => collect($rows)->groupBy(fn ($r) => 's'.StyleCodeParser::key((string) $r['style']));
        $pct = fn ($a, $b, int $d = 1) => $b > 0 ? round($a / $b * 100, $d) : null;

        $made = $by($rep['style_rows']);
        $ship = $by($shipRows);
        $quality = $by($dhu['style_rows'] ?? []);
        $ran = $by($machine['has_data'] ? $machine['line_days']->where('output', '>', 0) : $rep['line_days']->where('output', '>', 0));
        $minutes = $machine['has_data'] ? 'available' : 'allocated';

        $rows = $made->keys()->merge($ship->keys())->unique()->map(function (string $key) use ($made, $ship, $quality, $ran, $minutes, $pct) {
            $m = $made->get($key);
            $s = $ship->get($key);
            $q = $quality->get($key);
            $r = $ran->get($key);
            $main = ($m ?? $s)->sortByDesc($m ? 'output' : 'order_qty')->first();
            $plan = $m ? (int) $m->sum('plan') : null;
            $output = $m ? (int) $m->sum('output') : null;
            $order = $s ? (int) $s->sum('order_qty') : null;
            $shipped = $s ? (int) $s->sum('ship_qty') : null;

            return [
                'style' => trim((string) $main['style']), 'buyer' => collect($m)->pluck('buyer')->merge(collect($s)->pluck('buyer'))->merge(collect($r)->pluck('buyer'))->first(fn ($b) => $b && $b !== 'Not entered'),
                'plan' => $plan, 'output' => $output, 'var' => $m ? $output - $plan : null, 'pct' => $m ? $pct($output, $plan) : null,
                'lines' => $m?->pluck('line')->unique()->count(), 'run' => $m?->where('output', '>', 0)->count(), 'zero' => $m?->where('output', 0)->count(),
                'eff' => $r ? $pct($r->sum('earned'), $r->sum($minutes)) : null,
                'dhu' => $q ? $pct($q->sum('defects'), $q->sum('check')) : null,
                'order' => $order, 'cutting' => $s ? (int) $s->sum('cutting_qty') : null, 'pack' => $s ? (int) $s->sum('pack_qty') : null, 'ship' => $shipped,
                'left' => $s ? max(0, $order - $shipped) : null, 'ship_pct' => $s ? $pct($shipped, $order) : null,
            ];
        })->sortBy([['plan', 'desc'], ['order', 'desc']])->values();

        return ['rows' => $rows, 'says' => $this->says($rows, $machine)];
    }

    /** One sentence above each chart. @return array<string, string> */
    private function says(Collection $rows, array $machine): array
    {
        $n = fn ($v) => number_format((float) $v);
        $made = $rows->whereNotNull('pct');
        $behind = $made->where('pct', '<', 85);
        $worst = $made->sortBy('var')->first();
        $eff = $rows->whereNotNull('eff')->sortByDesc('eff');
        $dhu = $rows->whereNotNull('dhu')->sortByDesc('dhu');
        $over = $dhu->where('dhu', '>', ProductionQualityShipmentService::DHU_TARGET)->count();
        $left = $rows->where('left', '>', 0)->sortByDesc('left')->first();

        return [
            'output' => $made->isEmpty() ? 'No style had a plan.' : $behind->count().' of '.$made->count().' styles are below 85% of plan.'
                .($worst['var'] < 0 ? ' Most short: '.$worst['style'].' ('.$n(-$worst['var']).' pcs).' : ''),
            'ship' => $left ? 'Most left to ship: '.$left['style'].' ('.$n($left['left']).' of '.$n($left['order']).' pcs).' : 'Every order of this month is shipped.',
            'eff' => $eff->isEmpty() ? '' : ($eff->count() === 1 ? $eff->first()['style'].' ran at '.$eff->first()['eff'].'%.'
                : 'Best: '.$eff->first()['style'].' ('.$eff->first()['eff'].'%). Lowest: '.$eff->last()['style'].' ('.$eff->last()['eff'].'%).'),
            'dhu' => $dhu->isEmpty() ? '' : $over.' of '.$dhu->count().' styles are above the '.ProductionQualityShipmentService::DHU_TARGET.'% target.'.($over ? ' Highest: '.$dhu->first()['style'].'.' : ''),
        ];
    }
}
