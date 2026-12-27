@extends('layouts.app')

@section('title', 'Day Details')

@php
    $svc = \App\Services\ProductionOverviewService::class;
    $chart = \App\Support\ProductionCharts::class;
    $floorMap = \App\Support\ProductionFloors::MAP;
    $n = fn ($v) => $v === null ? '—' : number_format($v);
    $sg = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : ($v > 0 ? '+' : '')).number_format(abs($v));
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $sign = fn ($v) => ! $v ? '' : ($v < 0 ? 'mx-neg' : 'mx-pos');
    // Same limits everywhere: On track 95%+, Watch 85-95%, Behind under 85%.
    $tone = fn ($v) => $svc::status($v)[1];
    $effTone = fn ($a, $b) => $a === null || $b === null ? '' : ($a - $b >= -0.5 ? 'success' : ($a - $b >= -3 ? 'warning' : 'danger'));
    $target = $days['dhu_target'] ?? 5;
    $dhuTone = fn ($v) => $v === null ? '' : ($v <= $target ? 'success' : ($v <= $target * 1.5 ? 'warning' : 'danger'));
    $of = fn ($s) => $s ? $n($s['actual']).' of '.$n($s['plan']).' pcs' : '';
    $qs = ['month' => $filters['month'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor']];
    $dayUrl = fn ($date) => route('production_reports.days', $qs + ['date' => $date]).'#day';
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="calendar-day" eyebrow="Production" title="Day Details"
                   copy="Every day of the month in one table. Click a day to see its floors and lines." />

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._days_styles')
    @include('production-reports._filters', ['route' => 'production_reports.days', 'upLabel' => 'Up to date'])

    @if(! $days['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $days['month_label'] }}</div>
            <p class="text-muted mb-0">Upload the DPR and Line Plan Excel files first.</p>
        </div></div>
    @else
        @php
            $rows = $days['rows']; $tt = $days['total']; $allFloors = ! $days['floor'];
            $rated = $rows->whereNotNull('pct');
            $counts = $rated->countBy(fn ($r) => $tone($r['pct']));
            $best = $rated->sortByDesc('pct')->first(); $low = $rated->sortBy('pct')->first();
            $gap = $tt['output'] - $tt['dpr_plan'];
            $groups = ['success' => 'On track', 'warning' => 'Watch', 'danger' => 'Behind'];
        @endphp

        {{-- The month in four boxes --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
            <div class="col"><div class="mx-card mx-kv">
                <div><div class="mx-sub">Output, {{ $days['range_label'] }}</div><div class="mx-v">{{ $n($tt['output']) }}</div><div class="small"><span class="mx-sub">of {{ $n($tt['dpr_plan']) }}</span> <span class="{{ $sign($gap) }}">{{ $sg($gap) }}</span></div></div>
                @if($tt['pct'] !== null){!! $chart::ring($tt['pct'], $chart::STATUS[$tone($tt['pct'])]) !!}@endif
            </div></div>
            <div class="col"><div class="mx-card">
                <div class="mx-sub">Days on track</div><div class="mx-v">{{ $counts['success'] ?? 0 }} <span class="dy-of">of {{ $rated->count() }} days</span></div>
                <div class="dy-split" aria-hidden="true">@foreach($groups as $k => $label)@if($counts[$k] ?? 0)<i class="mx-tone {{ $k }}" style="flex:{{ $counts[$k] }}"></i>@endif @endforeach</div>
                <div class="mx-sub">{{ $counts['warning'] ?? 0 }} watch · {{ $counts['danger'] ?? 0 }} behind</div>
            </div></div>
            @foreach(['Best day' => $best, 'Lowest day' => $low] as $label => $r)
                @if($r)<div class="col"><a class="mx-card dy-link mx-kv" href="{{ $dayUrl($r['date']) }}">
                    <div><div class="mx-sub">{{ $label }}</div><div class="mx-v">{{ $r['label'] }}</div><div class="mx-sub">{{ $n($r['output']) }} of {{ $n($r['dpr_plan']) }} pcs</div></div>
                    <span class="dy-chip lg mx-tone {{ $tone($r['pct']) }}">{{ $p($r['pct']) }}</span>
                </a></div>@endif
            @endforeach
        </div>

        <div class="mx-card h-auto dy-panel mb-3">
            <div class="mx-hd dy-pad">
                <h2>Day-wise summary <span class="mx-sub fw-normal">· {{ $days['range_label'] }} · {{ \App\Support\ProductionFloors::label($days['floor']) }}</span></h2>
                <div class="dy-seg" role="group" aria-label="Show days by status">
                    <button type="button" data-dy-show="" aria-pressed="true">All days <b>{{ $rows->count() }}</b></button>
                    @foreach($groups as $k => $label)<button type="button" data-dy-show="{{ $k }}" aria-pressed="false" class="mx-tone {{ $k }}"><i></i>{{ $label }} <b>{{ $counts[$k] ?? 0 }}</b></button>@endforeach
                </div>
            </div>
            <div class="dy-scroll" id="dyScroll" tabindex="0" role="region" aria-label="Day-wise summary table">
                <table class="dy-t dy-days">
                    <thead>
                        <tr class="dy-g">
                            <th rowspan="2" class="dy-first">Date</th>
                            <th colspan="5" class="dy-s">Sewing</th>
                            @if($allFloors)<th colspan="{{ count($floorMap) }}" class="dy-s">Floors, % of plan</th>@endif
                            <th colspan="2" class="dy-s">Efficiency</th>
                            <th colspan="4" class="dy-s">Other stages{{ $allFloors ? '' : ' (DHU this floor, rest all floors)' }}</th>
                        </tr>
                        <tr>
                            <th class="dy-s">Line plan</th><th>DPR plan</th><th>Output</th><th>Variance</th><th class="dy-l">Achieved</th>
                            @if($allFloors)@foreach($floorMap as $f)<th @class(['dy-c', 'dy-s' => $loop->first])>{{ explode(' ', $f['label'])[0] }}</th>@endforeach @endif
                            <th class="dy-s">Plan</th><th>Actual</th>
                            <th class="dy-s">Cutting</th><th>Finishing</th><th>DHU</th><th>Shipped</th>
                        </tr>
                    </thead>
                    <tbody>
                    @foreach($rows as $r)
                        <tr @class(['on' => $r['date'] === $selected]) data-tone="{{ $tone($r['pct']) }}" data-href="{{ $dayUrl($r['date']) }}">
                            <th scope="row" class="dy-first"><a href="{{ $dayUrl($r['date']) }}" @if($r['date'] === $selected) aria-current="date" @endif>{{ $r['label'] }}</a></th>
                            <td class="dy-s dy-m">{{ $n($r['line_plan']) }}</td><td>{{ $n($r['dpr_plan']) }}</td><td class="dy-b">{{ $n($r['output']) }}</td>
                            <td class="{{ $sign($r['variance']) }}">{{ $sg($r['variance']) }}</td>
                            <td class="dy-l">@include('production-reports._days_bar', ['v' => $r['pct']])</td>
                            @if($allFloors)@foreach($r['floors'] as $fp)<td @class(['dy-c', 'dy-s' => $loop->first])>@if($fp === null)—@else<span class="dy-chip mx-tone {{ $tone($fp) }}">{{ $p($fp) }}</span>@endif</td>@endforeach @endif
                            <td class="dy-s dy-m">{{ $p($r['eff_p']) }}</td><td class="dy-ink {{ $effTone($r['eff_a'], $r['eff_p']) }}">{{ $p($r['eff_a']) }}</td>
                            <td class="dy-s dy-ink {{ $tone($r['cutting']['pct'] ?? null) }}" data-tip="{{ $of($r['cutting']) }}">{{ $p($r['cutting']['pct'] ?? null) }}</td>
                            <td class="dy-ink {{ $tone($r['finishing']['pct'] ?? null) }}" data-tip="{{ $of($r['finishing']) }}">{{ $p($r['finishing']['pct'] ?? null) }}</td>
                            <td class="dy-ink {{ $dhuTone($r['dhu']) }}">{{ $p($r['dhu']) }}</td>
                            <td>@if($r['ship_order']){{ $n($r['ship_qty']) }} <span class="dy-m">/ {{ $n($r['ship_order']) }}</span>@else<span class="dy-m">—</span>@endif</td>
                        </tr>
                    @endforeach
                    <tr id="dyNone" hidden><td colspan="15" class="dy-empty">No day with this status.</td></tr>
                    </tbody>
                    <tfoot><tr>
                        <th scope="row" class="dy-first">Month to date</th>
                        <td class="dy-s">{{ $n($tt['line_plan']) }}</td><td>{{ $n($tt['dpr_plan']) }}</td><td>{{ $n($tt['output']) }}</td><td class="{{ $sign($gap) }}">{{ $sg($gap) }}</td>
                        <td class="dy-l">@include('production-reports._days_bar', ['v' => $tt['pct']])</td>
                        @if($allFloors)@foreach($tt['floors'] as $fp)<td @class(['dy-c', 'dy-s' => $loop->first])>{{ $p($fp) }}</td>@endforeach @endif
                        <td class="dy-s">{{ $p($tt['eff_p']) }}</td><td>{{ $p($tt['eff_a']) }}</td>
                        <td class="dy-s" data-tip="{{ $of($tt['cutting']) }}">{{ $p($tt['cutting']['pct'] ?? null) }}</td><td data-tip="{{ $of($tt['finishing']) }}">{{ $p($tt['finishing']['pct'] ?? null) }}</td>
                        <td>{{ $p($tt['dhu']) }}</td><td>{{ $tt['ship_order'] ? $n($tt['ship_qty']).' / '.$n($tt['ship_order']) : '—' }}</td>
                    </tr></tfoot>
                </table>
            </div>
            <div class="mx-leg dy-pad dy-foot">
                @foreach(['success' => 'On track, 95%+ of plan', 'warning' => 'Watch, 85–95%', 'danger' => 'Behind, under 85%'] as $k => $label)<span><i style="background:{{ $chart::STATUS[$k] }}"></i>{{ $label }}</span>@endforeach
                <span>DHU target {{ $target }}%</span>
            </div>
        </div>

        @if($detail)
            @php
                $i = $rows->search(fn ($r) => $r['date'] === $selected);
                $r = $rows[$i]; $prev = $i > 0 ? $rows[$i - 1] : null; $next = $rows[$i + 1] ?? null;
                $tiles = [
                    ['Output', $n($r['output']), 'of '.$n($r['dpr_plan']).' · '.$p($r['pct']), $tone($r['pct'])],
                    ['Lines running', $r['running'].' of '.$r['lines'], $r['zero'].' with no output', $r['zero'] ? 'warning' : 'success'],
                    ['Efficiency', $p($r['eff_a']), 'plan '.$p($r['eff_p']), $effTone($r['eff_a'], $r['eff_p'])],
                    ['Cutting', $p($r['cutting']['pct'] ?? null), $of($r['cutting']) ?: 'No data', $tone($r['cutting']['pct'] ?? null)],
                    ['Finishing', $p($r['finishing']['pct'] ?? null), $of($r['finishing']) ?: 'No data', $tone($r['finishing']['pct'] ?? null)],
                    ['DHU', $p($r['dhu']), $r['dhu'] === null ? 'No data' : 'target '.$target.'%', $dhuTone($r['dhu'])],
                    ['Shipped', $r['ship_order'] ? $n($r['ship_qty']) : '—', $r['ship_order'] ? 'of '.$n($r['ship_order']).' due' : 'Nothing due', $r['ship_order'] ? $tone($r['ship_qty'] / $r['ship_order'] * 100) : ''],
                ];
            @endphp
            <div id="day" class="dy-day">
                <div><h2>{{ $detail['label'] }}</h2><span class="mx-sub">{{ $detail['has_line_plan'] ? 'Line Plan loaded for this date' : 'No Line Plan for this date' }}</span></div>
                <div class="d-flex gap-2">
                    @if($prev)<a class="btn btn-sm btn-light border" href="{{ $dayUrl($prev['date']) }}"><i class="bi bi-chevron-left me-1" aria-hidden="true"></i>{{ $prev['label'] }}</a>@endif
                    @if($next)<a class="btn btn-sm btn-light border" href="{{ $dayUrl($next['date']) }}">{{ $next['label'] }}<i class="bi bi-chevron-right ms-1" aria-hidden="true"></i></a>@endif
                </div>
            </div>
            <div class="dy-tiles mb-3">
                @foreach($tiles as [$label, $value, $sub, $t])
                    <div class="dy-tile mx-tone {{ $t }}"><span><i></i>{{ $label }}</span><b>{{ $value }}</b><small>{{ $sub }}</small></div>
                @endforeach
            </div>

            @foreach($detail['floors'] as $f)
                @continue($f['rows']->isEmpty())
                @php $t = $f['total']; [$fs, $ft] = $svc::status($t['pct']); @endphp
                <div class="mx-card h-auto dy-panel mb-3">
                    <div class="mx-hd dy-pad">
                        <h2>{{ $f['label'] }} <span class="mx-sub fw-normal">· {{ $f['range'] }} · {{ $t['running'] }} of {{ $t['lines'] }} lines running</span></h2>
                        <span class="mx-tone {{ $ft }}"><b>{{ $n($t['output']) }}</b> <span class="mx-sub">of {{ $n($t['plan']) }}</span> <b class="ms-2">{{ $p($t['pct']) }}</b> <span class="mx-pill ms-1">{{ $fs }}</span></span>
                    </div>
                    <div class="dy-scroll-x">
                        <table class="dy-t">
                            <thead><tr><th class="dy-first">Line</th><th>Line plan</th><th>DPR plan</th><th>Output</th><th>Variance</th><th class="dy-l">Achieved</th><th class="dy-l">Status</th><th class="dy-l">Note</th><th class="dy-s">Month %</th><th>Zero days</th><th class="dy-s">Eff. plan</th><th>Eff. actual</th></tr></thead>
                            <tbody>
                            @foreach($f['rows'] as $l)
                                <tr>
                                    <th scope="row" class="dy-first">Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}</th>
                                    <td class="dy-m">{{ $n($l['line_plan']) }}</td><td>{{ $n($l['plan']) }}</td><td class="dy-b">{{ $n($l['output']) }}</td>
                                    <td class="{{ $sign($l['var']) }}">{{ $sg($l['var']) }}</td>
                                    <td class="dy-l">@include('production-reports._days_bar', ['v' => $l['pct']])</td>
                                    <td class="dy-l"><span class="mx-pill mx-tone {{ $l['status'][1] }}">{{ $l['status'][0] }}</span></td><td class="dy-l dy-m">{{ $l['note'] }}</td>
                                    <td class="dy-s dy-ink {{ $tone($l['cum_pct']) }}">{{ $p($l['cum_pct']) }}</td><td>{{ $l['zero_days'] }}</td>
                                    <td class="dy-s dy-m">{{ $p($l['eff_p']) }}</td><td class="dy-ink {{ $effTone($l['eff_a'], $l['eff_p']) }}">{{ $p($l['eff_a']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                            <tfoot><tr>
                                <th scope="row" class="dy-first">Floor total</th><td>{{ $n($t['line_plan']) }}</td><td>{{ $n($t['plan']) }}</td><td>{{ $n($t['output']) }}</td><td class="{{ $sign($t['var']) }}">{{ $sg($t['var']) }}</td>
                                <td class="dy-l">@include('production-reports._days_bar', ['v' => $t['pct']])</td><td colspan="2"></td>
                                <td class="dy-s">{{ $p($t['cum_pct']) }}</td><td>{{ $f['rows']->sum('zero_days') }}</td><td class="dy-s">{{ $p($t['eff_p']) }}</td><td>{{ $p($t['eff_a']) }}</td>
                            </tr></tfoot>
                        </table>
                    </div>
                </div>
            @endforeach
        @endif

        <script>
            (function () {
                const box = document.getElementById('dyScroll');
                const rows = box.querySelectorAll('tbody tr[data-tone]');
                const buttons = document.querySelectorAll('[data-dy-show]');

                // Bring the open day into view inside the table, without moving the page.
                const on = box.querySelector('tr.on');
                if (on) box.scrollTop = on.offsetTop - box.clientHeight / 2;

                buttons.forEach(function (b) {
                    b.addEventListener('click', function () {
                        let shown = 0;
                        rows.forEach(function (r) { r.hidden = b.dataset.dyShow !== '' && r.dataset.tone !== b.dataset.dyShow; shown += r.hidden ? 0 : 1; });
                        document.getElementById('dyNone').hidden = shown > 0;
                        buttons.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                    });
                });

                // The whole row opens the day; the date stays a normal link. Selecting text does not.
                box.addEventListener('click', function (e) {
                    const row = e.target.closest('tr[data-href]');
                    if (row && ! e.target.closest('a') && ! String(getSelection())) location.href = row.dataset.href;
                });
            })();
        </script>
    @endif
</div>
@endsection
