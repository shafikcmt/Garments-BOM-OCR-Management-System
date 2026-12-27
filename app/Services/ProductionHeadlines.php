<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * The production report in a few plain sentences: four headline boxes, and one line above each
 * chart that says what the chart shows. The Overview page, the mail and the PDF all use these.
 */
class ProductionHeadlines
{
    /**
     * @param  array<string, mixed>  $d  output of ProductionOverviewService::build() with data
     * @return array{glance: list<array{tone: string, label: string, value: string, sub: string}>, says: array<string, string>}
     */
    public function for(array $d): array
    {
        return ['glance' => $this->glance($d), 'says' => $this->says($d)];
    }

    private function glance(array $d): array
    {
        $n = fn ($v) => number_format(abs((float) $v));
        $sew = $d['sewing'];
        $m = $d['machine'];

        $out = [[
            'tone' => ProductionOverviewService::status($sew['pct'])[1], 'label' => 'Sewing',
            'value' => $sew['pct'] === null ? $n($sew['output']).' pcs' : $sew['pct'].'% of plan',
            'sub' => $n($sew['var']).' pcs '.($sew['var'] < 0 ? 'behind' : 'ahead of').' plan this month',
        ]];

        $worst = collect($d['stages'])->filter(fn ($s) => $s['has'] && $s['pct'] !== null)->push(['label' => 'Sewing', 'pct' => $sew['pct'], 'var' => $sew['var']])
            ->filter(fn ($s) => $s['pct'] !== null)->sortBy('pct')->first();
        $out[] = $worst && $worst['pct'] < 95
            ? ['tone' => ProductionOverviewService::status($worst['pct'])[1], 'label' => 'Biggest delay', 'value' => $worst['label'].' '.$worst['pct'].'%', 'sub' => $n($worst['var']).' pcs behind plan']
            : ['tone' => 'success', 'label' => 'Biggest delay', 'value' => 'None', 'sub' => 'Every stage is at 95% of plan or more'];

        $top = $m['has_data'] ? collect($m['reasons'])->first() : null;
        $out[] = $top
            ? ['tone' => 'danger', 'label' => 'Main reason lines stop', 'value' => $top['name'], 'sub' => $top['count'].' of '.$m['kpi']['zero'].' stopped line-days, to '.$m['last_label']]
            : ['tone' => $sew['zero'] > 0 ? 'danger' : 'success', 'label' => 'Stopped lines', 'value' => $sew['zero'].' line-days', 'sub' => 'with zero output this month'];

        $risk = $this->shipmentRisk($d);
        $out[] = $risk
            ? ['tone' => ProductionOverviewService::status($risk['pack_pct'])[1], 'label' => 'Shipment risk', 'value' => Carbon::parse($risk['date'])->format('j M').', '.$n($risk['left']).' pcs', 'sub' => 'not packed yet, '.($risk['pack_pct'] ?? 0).'% packed']
            : ($d['ship']['has']
                ? ['tone' => 'success', 'label' => 'Shipment risk', 'value' => 'None', 'sub' => 'Coming dates are packed 95% or more']
                : ['tone' => 'secondary', 'label' => 'Shipment risk', 'value' => 'No data', 'sub' => 'Shipment Plan is not uploaded']);

        return $out;
    }

    /** @return array<string, string> */
    private function says(array $d): array
    {
        $n = fn ($v) => number_format((float) $v);
        $day = fn ($r) => Carbon::parse($r['date'])->format('j M');
        $daily = $d['daily'];
        $m = $d['machine'];
        $last = $daily->last();
        $low = $daily->sortBy('output')->first();
        $says = [];

        $says['output'] = $daily->count() < 2 ? $n($last['output']).' pcs on '.$day($last).'.'
            : ($low['date'] === $last['date'] ? 'The latest day, '.$day($last).', is the lowest of the month ('.$n($low['output']).' pcs).'
                : 'Lowest on '.$day($low).' ('.$n($low['output']).' pcs). '.$n($last['output']).' pcs on '.$day($last).'.');

        if ($m['has_data']) {
            $hit = $m['daily']->filter(fn ($r) => $r['eff'] !== null && $r['eff'] >= $m['target'])->count();
            $says['efficiency'] = 'Running lines reached the '.$m['target'].'% target on '.$hit.' of '.$m['daily']->count().' days.';
        } else {
            $known = $daily->whereNotNull('eff');
            $says['efficiency'] = $known->isEmpty() ? 'Efficiency needs operators, hours and SMV in the DPR.'
                : 'Highest on '.$day($known->sortByDesc('eff')->first()).' ('.$known->max('eff').'%), lowest on '.$day($known->sortBy('eff')->first()).' ('.$known->min('eff').'%).';
        }

        if ($m['has_data'] && $m['kpi']['zero'] > 0) {
            $two = collect($m['reasons'])->take(2);
            $says['reasons'] = $two->pluck('name')->implode(' and ').($two->count() > 1 ? ' cause ' : ' causes ').round($two->sum('count') / $m['kpi']['zero'] * 100).'% of the stopped line-days.';
            $most = $m['daily']->sortByDesc('zero')->first();
            $says['stopped'] = 'Most lines stood still on '.$most['label'].' ('.$most['zero'].' of '.$most['lines'].').';
            $says['reasons_short'] = $m['kpi']['lines_zero'].' of '.$m['kpi']['lines'].' lines had at least one stopped day.';
        }

        $floor = collect($d['floors'])->filter(fn ($f) => $f['pct'] !== null)->sortBy('pct')->first();
        $says['floors'] = ! $floor ? '' : ($floor['pct'] < 95 ? $floor['label'].' is furthest behind plan ('.$floor['pct'].'%).' : 'Every floor is at 95% of plan or more.');

        $behind = $d['lines']->filter(fn ($l) => $l['pct'] !== null && $l['pct'] < 85)->pluck('line');
        $says['lines'] = $behind->isEmpty() ? 'No line is below 85% of plan.' : $behind->count().' of '.$d['lines']->count().' lines are behind: '.$this->list($behind->all()).'.';

        $none = collect($d['last_day'])->where('output', 0)->pluck('line');
        $says['last_day'] = $none->isEmpty() ? 'Every line had output.' : ($none->count() === 1 ? '1 line made nothing: ' : $none->count().' lines made nothing: ').$this->list($none->all()).'.';

        $risk = $this->shipmentRisk($d);
        $says['shipment'] = $risk ? Carbon::parse($risk['date'])->format('j M').' needs attention: '.$n($risk['left']).' pcs still to pack.' : 'Every coming date is packed 95% or more.';

        return $says;
    }

    /** The coming ex-factory date with the most pieces still to pack, if it is under 95% packed. */
    private function shipmentRisk(array $d): ?array
    {
        return $d['ship']['by_date']->filter(fn ($s) => $s['order'] > 0 && ($s['pack_pct'] ?? 0) < 95)->sortByDesc('left')->first();
    }

    /** "3, 5, 7 and 13" @param list<int> $lines */
    private function list(array $lines): string
    {
        $end = array_pop($lines);

        return $lines === [] ? (string) $end : implode(', ', $lines).' and '.$end;
    }
}
