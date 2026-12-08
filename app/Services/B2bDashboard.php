<?php

namespace App\Services;

use App\Models\SalesContract;
use Illuminate\Support\Collection;

/**
 * The Back-to-Back Limit Utilization table: per export SC/LC, how much of its back-to-back
 * limit (SC amount x BTB %) has been approved for payment and how much is actually paid.
 * Pure calculation over contracts and tracker rows, so it can be tested without a database.
 */
class B2bDashboard
{
    /**
     * @param  Collection<int, SalesContract>  $contracts
     * @param  Collection<int, array<string, mixed>>  $rows  tracker rows (sc_key, pi_value, done)
     * @return array{lines: list<array<string, mixed>>, totals: array<string, float>, unmatched: list<array<string, mixed>>}
     */
    public function build(Collection $contracts, Collection $rows): array
    {
        $bySc = $rows->groupBy('sc_key');
        $known = [];
        $lines = [];

        foreach ($contracts as $c) {
            $key = SalesContract::keyFor($c->sc_no);
            $known[$key] = true;
            $mine = $bySc->get($key, collect());

            $approved = round((float) $mine->sum('pi_value'), 2);
            $done = round((float) $mine->where('done', true)->sum('pi_value'), 2);
            $amount = (float) $c->amount;
            $eligible = round($amount * (float) $c->btb_percent / 100, 2);
            $remaining = round($eligible - $done, 2);

            $lines[] = [
                'id' => $c->id,
                'sc_no' => $c->sc_no,
                'lc_date' => $c->lc_date?->format('Y-m-d'),
                'last_shipment_date' => $c->last_shipment_date?->format('Y-m-d'),
                'amount' => $amount,
                'importer' => (string) $c->importer,
                'buyer' => (string) $c->buyer_name,
                'season' => (string) $c->season_name,
                'btb_percent' => (float) $c->btb_percent,
                'eligible' => $eligible,
                'approved' => $approved,
                'pending' => round($approved - $done, 2),
                'done' => $done,
                'opened_pct' => $eligible > 0 ? $done / $eligible : null,
                'remaining' => $remaining,
                'remain_pct' => $eligible > 0 ? $remaining / $eligible : null,
                'status' => $remaining < 0 ? 'Exceeded' : ($remaining == 0.0 ? 'Full Utilized' : 'Available'),
                'approved_pct' => $amount > 0 ? $approved / $amount : null,
                'lien_bank' => (string) $c->lien_bank,
                'season_status' => ucfirst((string) $c->status),
                'shipped_qty' => $c->shipped_qty !== null ? (float) $c->shipped_qty : null,
                'shipped_value' => $c->shipped_value !== null ? (float) $c->shipped_value : null,
            ];
        }

        $totals = ['amount' => 0.0, 'eligible' => 0.0, 'approved' => 0.0, 'pending' => 0.0, 'done' => 0.0, 'remaining' => 0.0, 'shipped_qty' => 0.0, 'shipped_value' => 0.0];
        foreach ($lines as $l) {
            foreach ($totals as $k => $_) {
                $totals[$k] += (float) ($l[$k] ?? 0);
            }
        }
        $totals['opened_pct'] = $totals['eligible'] > 0 ? $totals['done'] / $totals['eligible'] : null;
        $totals['remain_pct'] = $totals['eligible'] > 0 ? $totals['remaining'] / $totals['eligible'] : null;

        // PI lines whose SC/LC number is not in the contract list (or has none): shown apart so
        // nothing is silently left out of the picture.
        $unmatched = $bySc->reject(fn ($g, $key) => isset($known[$key]))->map(fn ($g, $key) => [
            'sc_no' => $g->first()['sc_no'] ?: '(no SC/LC number)',
            'sc_key' => $key,
            'lines' => $g->count(),
            'approved' => round((float) $g->sum('pi_value'), 2),
            'done' => round((float) $g->where('done', true)->sum('pi_value'), 2),
        ])->values()->all();

        return ['lines' => $lines, 'totals' => $totals, 'unmatched' => $unmatched];
    }
}
