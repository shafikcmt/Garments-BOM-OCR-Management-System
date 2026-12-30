<?php

namespace App\Services;

use Carbon\Carbon;

/**
 * The production report in a few plain sentences: two headline cards, and one line above each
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

        // Sewing and the other stages are on the cards above these two, so they are not repeated here.
        $out = [];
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
            $says['efficiency'] = 'Efficiency reached the '.$m['target'].'% target on '.$hit.' of '.$m['daily']->count().' days.';
        } else {
            $says['efficiency'] = 'Upload the Machine Efficiency Excel to see efficiency.';
        }

        if ($m['has_data'] && $m['kpi']['zero'] > 0) {
            $two = collect($m['reasons'])->take(2);
            $says['reasons'] = $two->pluck('name')->implode(' and ').($two->count() > 1 ? ' cause ' : ' causes ').round($two->sum('count') / $m['kpi']['zero'] * 100).'% of the stopped line-days.';
            $max = $m['lines']->max('zero');
            $most = $m['lines']->where('zero', $max)->pluck('line')->values()->all();
            $days = $max.($max === 1 ? ' day' : ' days');
            $says['stopped'] = match (true) {
                count($most) === 1 => 'Line '.$most[0].' stood still the most ('.$days.').',
                count($most) <= 5 => 'Lines '.$this->list($most).' stood still the most ('.$days.' each).',
                default => count($most).' lines stood still the most ('.$days.' each).',
            };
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
