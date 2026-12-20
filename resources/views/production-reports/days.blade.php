@extends('layouts.app')

@section('title', 'Day Details')

@php
    $n = fn ($v) => $v === null ? '—' : number_format($v);
    $sg = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : ($v > 0 ? '+' : '')).number_format(abs($v));
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $tone = fn ($v) => $v === null ? '' : ($v < 0 ? 'ov-neg' : ($v > 0 ? 'ov-pos' : ''));
    $pc = fn ($v) => $v === null ? '' : ($v >= 95 ? 'ov-pos' : ($v < 85 ? 'ov-neg' : ''));
    $qs = ['month' => $filters['month'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor']];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="calendar-day" eyebrow="Production" title="Day Details"
                   copy="Every day of the month: plan, output, efficiency, cutting, finishing, quality and shipment. Click a date to see floor and line details." />

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._styles')
    @include('production-reports._filters', ['route' => 'production_reports.days', 'upLabel' => 'Up to date'])

    @if(! $days['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $days['month_label'] }}</div>
            <p class="text-muted mb-0">Upload the DPR and Line Plan Excel files first.</p>
        </div></div>
    @else
        <div class="card mb-3">
            <div class="card-header bg-white fw-semibold">Day-wise summary · {{ $days['range_label'] }} · {{ $days['floor'] ? \App\Support\ProductionFloors::label($days['floor']) : 'All floors' }}</div>
            <div class="table-responsive" style="max-height:480px">
                <table class="table table-sm table-hover align-middle mb-0 prd-sticky">
                    <thead><tr>
                        <th>Date</th><th class="text-end">Line plan</th><th class="text-end">DPR plan</th><th class="text-end">Output</th><th class="text-end">Variance</th><th class="text-end">%</th>
                        @foreach(\App\Support\ProductionFloors::MAP as $f)<th class="text-end">{{ explode(' ', $f['label'])[0] }}</th>@endforeach
                        <th class="text-end">Eff. plan</th><th class="text-end">Eff. actual</th><th class="text-end">Cutting</th><th class="text-end">Finishing</th><th class="text-end">DHU</th><th class="text-end">Shipped</th>
                    </tr></thead>
                    <tbody>
                    @foreach($days['rows'] as $r)
                        <tr @class(['table-active' => $r['date'] === $selected])>
                            <td class="fw-semibold text-nowrap"><a href="{{ route('production_reports.days', $qs + ['date' => $r['date']]) }}#day">{{ $r['label'] }}</a></td>
                            <td class="text-end">{{ $n($r['line_plan']) }}</td><td class="text-end">{{ $n($r['dpr_plan']) }}</td><td class="text-end fw-semibold">{{ $n($r['output']) }}</td>
                            <td class="text-end {{ $tone($r['output'] - $r['dpr_plan']) }}">{{ $sg($r['output'] - $r['dpr_plan']) }}</td><td class="text-end {{ $pc($r['pct']) }}">{{ $p($r['pct']) }}</td>
                            @foreach($r['floors'] as $fp)<td class="text-end {{ $pc($fp) }}">{{ $p($fp) }}</td>@endforeach
                            <td class="text-end">{{ $p($r['eff_p']) }}</td><td class="text-end {{ ($r['eff_a'] ?? 0) < ($r['eff_p'] ?? 0) - 3 ? 'ov-neg' : '' }}">{{ $p($r['eff_a']) }}</td>
                            <td class="text-end {{ $pc($r['cutting']['pct'] ?? null) }}"><span title="{{ $r['cutting'] ? $n($r['cutting']['actual']).' of '.$n($r['cutting']['plan']) : '' }}">{{ $r['cutting'] ? $p($r['cutting']['pct']) : '—' }}</span></td>
                            <td class="text-end {{ $pc($r['finishing']['pct'] ?? null) }}"><span title="{{ $r['finishing'] ? $n($r['finishing']['actual']).' of '.$n($r['finishing']['plan']) : '' }}">{{ $r['finishing'] ? $p($r['finishing']['pct']) : '—' }}</span></td>
                            <td class="text-end {{ ($r['dhu'] ?? 0) > 5 ? 'ov-neg' : '' }}">{{ $p($r['dhu']) }}</td>
                            <td class="text-end">{{ $r['ship_order'] ? $n($r['ship_qty']).' / '.$n($r['ship_order']) : '—' }}</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if($detail)
            <div id="day" class="d-flex flex-wrap justify-content-between align-items-center mb-2">
                <h2 class="h5 mb-0">{{ $detail['label'] }}</h2>
                <span class="small text-muted">{{ $detail['has_line_plan'] ? 'Line Plan loaded for this date' : 'No Line Plan for this date' }}</span>
            </div>
            @foreach($detail['floors'] as $f)
                @continue($f['rows']->isEmpty())
                @php $t = $f['total']; [$fs, $ft] = \App\Services\ProductionOverviewService::status($t['pct']); @endphp
                <div class="card mb-3">
                    <div class="card-header bg-white d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <span class="fw-semibold">{{ $f['label'] }} <span class="text-muted fw-normal">· {{ $f['range'] }}</span></span>
                        <span><b>{{ $n($t['output']) }}</b> of {{ $n($t['plan']) }} · {{ $p($t['pct']) }} <span class="ov-pill {{ $ft }} ms-1">{{ $fs }}</span></span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead class="table-light"><tr><th>Line</th><th class="text-end">Line plan</th><th class="text-end">DPR plan</th><th class="text-end">Output</th><th class="text-end">Variance</th><th class="text-end">%</th><th>Status</th><th>Note</th><th class="text-end">Month %</th><th class="text-end">Zero days</th><th class="text-end">Eff. plan</th><th class="text-end">Eff. actual</th></tr></thead>
                            <tbody>
                            @foreach($f['rows'] as $r)
                                <tr>
                                    <td class="fw-semibold">Line {{ str_pad($r['line'], 2, '0', STR_PAD_LEFT) }}</td>
                                    <td class="text-end">{{ $n($r['line_plan']) }}</td><td class="text-end">{{ $n($r['plan']) }}</td><td class="text-end fw-semibold">{{ $n($r['output']) }}</td>
                                    <td class="text-end {{ $tone($r['var']) }}">{{ $sg($r['var']) }}</td><td class="text-end {{ $pc($r['pct']) }}">{{ $p($r['pct']) }}</td>
                                    <td><span class="ov-pill {{ $r['status'][1] }}">{{ $r['status'][0] }}</span></td><td class="small text-muted">{{ $r['note'] }}</td>
                                    <td class="text-end">{{ $p($r['cum_pct']) }}</td><td class="text-end">{{ $r['zero_days'] }}</td>
                                    <td class="text-end">{{ $p($r['eff_p']) }}</td><td class="text-end">{{ $p($r['eff_a']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot class="table-light fw-semibold"><tr><td>Floor total</td><td class="text-end">{{ $n($t['line_plan']) }}</td><td class="text-end">{{ $n($t['plan']) }}</td><td class="text-end">{{ $n($t['output']) }}</td><td class="text-end {{ $tone($t['var']) }}">{{ $sg($t['var']) }}</td><td class="text-end">{{ $p($t['pct']) }}</td><td colspan="2" class="small text-muted">{{ $t['running'] }} of {{ $t['lines'] }} lines running</td><td class="text-end">{{ $p($t['cum_pct']) }}</td><td></td><td class="text-end">{{ $p($t['eff_p']) }}</td><td class="text-end">{{ $p($t['eff_a']) }}</td></tr></tfoot>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif
    @endif
</div>
@endsection
