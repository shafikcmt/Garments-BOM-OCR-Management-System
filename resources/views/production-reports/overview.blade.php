@extends('layouts.app')

@section('title', 'Production Overview')

@php
    $n = fn ($v) => $v === null ? '—' : number_format($v);
    $sg = fn ($v) => ($v < 0 ? '−' : '+').number_format(abs($v));
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $pp = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : '+').rtrim(rtrim(number_format(abs($v), 1), '0'), '.').' pp';
    $status = fn ($v) => \App\Services\ProductionOverviewService::status($v);
    $tone = fn ($gap) => $gap === null ? '' : ($gap < 0 ? 'ov-neg' : 'ov-pos');
    $qs = ['month' => $filters['month'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor']];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="speedometer2" eyebrow="Production" title="Production Overview"
                   copy="Humana total: cutting, sewing, finishing, shipment, efficiency and quality in one view.">
        <x-slot:actions>
            @can('production_reports.mail.send')
                <form method="POST" action="{{ route('production_reports.mail.send') }}" class="d-inline" onsubmit="return confirm('Send the daily summary mail to all active recipients now?')">@csrf
                    <button class="btn btn-outline-primary d-inline-flex align-items-center gap-2"><i class="bi bi-envelope" aria-hidden="true"></i>Send summary mail now</button></form>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._styles')
    @include('production-reports._filters', ['route' => 'production_reports.index'])

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $d['month_label'] }}</div>
            <p class="text-muted mb-3">Upload the Line Plan, DPR, DHU and Shipment Excel files. This page then fills in by itself.</p>
            @can('production_reports.upload.create')<a href="{{ route('production_reports.upload') }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endcan
        </div></div>
    @else
        @php
            $sew = $d['sewing']; $src = $d['sources']; $ship = $d['ship']; $dhu = $d['dhu']; $su = $ship['upto']; $sn = $ship['next'];
            $allFloors = $d['floor'] === null;
        @endphp

        <div class="ov-banner mb-3">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-3">
                <div>
                    <div class="small text-uppercase text-muted fw-semibold" style="letter-spacing:.06em">Humana Apparels · Sewing, shipment</div>
                    <div class="fs-4 fw-bold" style="color:#0f1b4d">Report date: {{ $d['up_to_label'] }}</div>
                    <div class="small text-muted">Cumulative {{ $d['range_label'] }} · {{ $sew['days'] }} DPR day(s) · {{ $d['floor_label'] }}</div>
                </div>
                <div class="d-flex flex-wrap gap-2 justify-content-end">
                    <span class="ov-chip"><i class="bi bi-check2-circle" aria-hidden="true"></i>DPR to {{ $src['dpr_to'] }}</span>
                    <span class="ov-chip {{ $src['has_ship'] ? '' : 'warn' }}"><i class="bi bi-truck" aria-hidden="true"></i>{{ $src['has_ship'] ? 'Shipment as of '.$src['ship_asof'] : 'No shipment file' }}</span>
                    <span class="ov-chip {{ $src['has_buildup'] ? '' : 'warn' }}"><i class="bi bi-layers" aria-hidden="true"></i>{{ $src['has_buildup'] ? 'Cutting and finishing loaded' : 'No build-up sheet' }}</span>
                    <span class="ov-chip {{ $src['has_dhu'] ? '' : 'warn' }}"><i class="bi bi-shield-check" aria-hidden="true"></i>{{ $src['has_dhu'] ? 'DHU loaded' : 'No DHU file' }}</span>
                    @if($src['missing'])<span class="ov-chip warn"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>DPR missing: {{ $src['missing'][0] }}{{ count($src['missing']) > 1 ? ' +'.(count($src['missing']) - 1).' more' : '' }}</span>@endif
                </div>
            </div>
        </div>

        <div class="ov-sentence mb-3"><b>Summary</b> · {{ $d['sentence'] }}</div>

        {{-- Row 1: the four stage cards --}}
        @php
            $cut = $d['stages']['cutting'] ?? null; $fin = $d['stages']['finishing'] ?? null;
            $cards = [
                ['label' => 'Cutting', 'icon' => 'scissors', 'has' => $cut['has'] ?? false, 'actual' => $cut['actual'] ?? 0, 'plan' => $cut['plan'] ?? 0, 'pct' => $cut['pct'] ?? null, 'var' => $cut['var'] ?? 0, 'avg' => $cut['avg'] ?? 0, 'plan_avg' => $cut['plan_avg'] ?? 0, 'all' => true],
                ['label' => 'Sewing', 'icon' => 'vector-pen', 'has' => true, 'actual' => $sew['output'], 'plan' => $sew['plan'], 'pct' => $sew['pct'], 'var' => $sew['var'], 'avg' => $sew['avg_day'], 'plan_avg' => $sew['plan_day'], 'all' => false],
                ['label' => 'Finishing', 'icon' => 'box-seam', 'has' => $fin['has'] ?? false, 'actual' => $fin['actual'] ?? 0, 'plan' => $fin['plan'] ?? 0, 'pct' => $fin['pct'] ?? null, 'var' => $fin['var'] ?? 0, 'avg' => $fin['avg'] ?? 0, 'plan_avg' => $fin['plan_avg'] ?? 0, 'all' => true],
            ];
        @endphp
        <div class="row g-3 mb-3">
            @foreach($cards as $c)
                @php [$st, $tn] = $c['has'] ? $status($c['pct']) : ['No data', 'secondary']; @endphp
                <div class="col-md-6 col-xl-3"><div class="ov-card {{ $tn }}">
                    <div class="t"><span><i class="bi bi-{{ $c['icon'] }} me-1" aria-hidden="true"></i>{{ $c['label'] }} · {{ $d['range_label'] }}</span>@if($c['all'] && ! $allFloors)<span class="ov-tag">All floors</span>@endif</div>
                    @if($c['has'])
                        <div class="big">{{ $n($c['actual']) }} <span class="of">of {{ $n($c['plan']) }}</span></div>
                        <div class="ov-bar"><i style="width:{{ min(100, $c['pct'] ?? 0) }}%"></i></div>
                        <div class="d-flex justify-content-between align-items-center"><span class="pct">{{ $p($c['pct']) }}</span><span class="ov-pill {{ $tn }}">{{ $st }}</span></div>
                        <div class="ov-sub mt-1"><span class="{{ $tone($c['var']) }}">{{ $sg($c['var']) }} pcs ({{ $c['plan'] > 0 ? $sg(round($c['var'] / $c['plan'] * 100, 1)).'%' : '—' }})</span><br>Average per day <b>{{ $n($c['avg']) }}</b> vs plan {{ $n($c['plan_avg']) }}</div>
                    @else
                        <div class="ov-sub py-3">Upload the DPR workbook (it holds the "Build up plan Vs. actual" sheet) to see {{ strtolower($c['label']) }}.</div>
                    @endif
                </div></div>
            @endforeach
            @php [$sst, $stn] = $su['order'] > 0 ? $status($su['pct']) : ['No data', 'secondary']; @endphp
            <div class="col-md-6 col-xl-3"><div class="ov-card {{ $stn }}">
                <div class="t"><span><i class="bi bi-truck me-1" aria-hidden="true"></i>Shipped · up to {{ \Illuminate\Support\Carbon::parse($d['up_to'])->format('j M') }}</span>@if(! $allFloors)<span class="ov-tag">All floors</span>@endif</div>
                @if($su['order'] > 0)
                    <div class="big">{{ $n($su['ship']) }} <span class="of">of {{ $n($su['order']) }}</span></div>
                    <div class="ov-bar"><i style="width:{{ min(100, $su['pct'] ?? 0) }}%"></i></div>
                    <div class="d-flex justify-content-between align-items-center"><span class="pct">{{ $p($su['pct']) }}</span><span class="ov-pill {{ $stn }}">{{ $sst }}</span></div>
                    <div class="ov-sub mt-1"><span class="{{ $tone($su['var']) }}">{{ $sg($su['var']) }} pcs not shipped</span><br>{{ $d['month_label'] }}: shipped <b>{{ $n($ship['month']['ship']) }}</b> of {{ $n($ship['month']['order']) }} · {{ $p($ship['month']['pct']) }}<br>FOB <b>${{ number_format($su['fob_ship'] / 1000, 1) }}K</b> of ${{ number_format($su['fob_plan'] / 1000, 1) }}K ({{ $p($su['fob_pct']) }})</div>
                @else
                    <div class="ov-sub py-3">Upload the Style Wise Shipment Plan to see shipments.</div>
                @endif
            </div></div>
        </div>

        {{-- Row 2: five quick-read cards --}}
        <div class="row row-cols-1 row-cols-md-2 row-cols-xl-5 g-3 mb-3">
            <div class="col"><div class="ov-card {{ $sew['eff_gap'] === null ? '' : ($sew['eff_gap'] >= -0.5 ? 'success' : ($sew['eff_gap'] >= -3 ? 'warning' : 'danger')) }}">
                <div class="t">Efficiency · {{ $d['range_label'] }}</div>
                <div class="big sm">{{ $p($sew['eff']) }}</div>
                <div class="ov-sub">plan {{ $p($sew['eff_plan']) }} · <span class="{{ $tone($sew['eff_gap']) }}">{{ $pp($sew['eff_gap']) }}</span></div>
                <div class="ov-sub mt-2">@foreach($d['floors'] as $f)<div>{{ explode(' ', $f['label'])[0] }} <b>{{ $p($f['eff']) }}</b> vs {{ $p($f['eff_plan']) }} <span class="{{ $tone($f['eff_gap']) }}">{{ $pp($f['eff_gap']) }}</span></div>@endforeach</div>
            </div></div>
            <div class="col"><div class="ov-card">
                <div class="t">Average sewing output</div>
                <div class="big sm">{{ $n($sew['avg_day']) }} <span class="of">per day</span></div>
                <div class="ov-sub">plan {{ $n($sew['plan_day']) }} · <span class="{{ $tone($sew['avg_day'] - $sew['plan_day']) }}">{{ $sg($sew['avg_day'] - $sew['plan_day']) }}</span></div>
                <div class="ov-sub mt-2">Per running line <b>{{ $n($sew['avg_line']) }}</b> vs plan {{ $n($sew['plan_line']) }}<br><span class="{{ $tone($sew['avg_line_gap']) }}">{{ $sg($sew['avg_line_gap']) }} ({{ $sew['avg_line_pct'] === null ? '—' : $sg($sew['avg_line_pct']).'%' }})</span></div>
            </div></div>
            <div class="col"><div class="ov-card {{ $sew['zero'] >= 50 ? 'danger' : ($sew['zero'] > 0 ? 'warning' : 'success') }}">
                <div class="t">Zero output days</div>
                <div class="big sm">{{ $sew['zero'] }}</div>
                <div class="ov-sub">Empty lines a day · of {{ $sew['lines'] }}<br>Plan <b>{{ $sew['empty_plan'] }}</b> · Actual <b class="{{ $sew['empty_actual'] > $sew['empty_plan'] ? 'ov-neg' : '' }}">{{ $sew['empty_actual'] }}</b></div>
                <div class="ov-sub mt-2">Had plan, zero output: <b>{{ $sew['planned_zero'] }}</b><br>Most: {{ collect($sew['top_zero'])->map(fn ($z) => 'Line '.str_pad($z['line'], 2, '0', STR_PAD_LEFT).' ('.$z['days'].')')->implode(', ') ?: '—' }}</div>
            </div></div>
            <div class="col"><div class="ov-card">
                <div class="t">Style changes</div>
                <div class="big sm">{{ $sew['changes'] }}</div>
                <div class="ov-sub">Average <b>{{ $sew['changes_avg'] }}</b> per line</div>
                <div class="ov-sub mt-2">Two or more changes:<br>{{ collect($sew['change_lines'])->map(fn ($l) => 'Line '.str_pad($l, 2, '0', STR_PAD_LEFT))->implode(', ') ?: 'None' }}</div>
            </div></div>
            @php $dk = $dhu['kpi'] ?? null; $dTone = ! ($dhu['has_data'] ?? false) || $dk['dhu'] === null ? 'secondary' : ($dk['dhu'] <= $dhu['target'] ? 'success' : ($dk['dhu'] <= $dhu['target'] * 1.5 ? 'warning' : 'danger')); @endphp
            <div class="col"><div class="ov-card {{ $dTone }}">
                <div class="t">DHU quality</div>
                @if($dhu['has_data'] ?? false)
                    <div class="big sm">{{ $p($dk['dhu']) }}</div>
                    <div class="ov-sub">target below {{ $dhu['target'] }}% · RFT {{ $p($dk['rft']) }}</div>
                    <div class="ov-sub mt-2">{{ $n($dk['defects']) }} defects in {{ $n($dk['check']) }} checked<br>Days over target <b>{{ $dk['days_over'] }}</b> of {{ $dk['days'] }}<br>Worst: {{ ($w = $dhu['worst_lines']->first()) ? 'Line '.str_pad($w['line'], 2, '0', STR_PAD_LEFT).' ('.$p($w['dhu']).')' : '—' }}</div>
                @else
                    <div class="ov-sub py-3">Upload the Daily Sewing DHU report to see quality here.</div>
                @endif
            </div></div>
        </div>

        {{-- Floor-wise --}}
        <h2 class="h6 mb-2">Floor-wise · {{ $d['range_label'] }}</h2>
        <div class="row g-3 mb-3">
            @foreach($d['floors'] as $f)
                @php [$fst, $ftn] = $status($f['pct']); @endphp
                <div class="col-lg-4"><div class="ov-card {{ $ftn }}">
                    <div class="t"><span>{{ $f['label'] }} <span class="text-muted fw-normal">· {{ $f['range'] }}</span></span><span class="ov-pill {{ $ftn }}">{{ $fst }}</span></div>
                    <div class="d-flex align-items-baseline gap-2"><span class="big">{{ $p($f['pct']) }}</span><span class="of">of plan</span></div>
                    <div class="ov-bar"><i style="width:{{ min(100, $f['pct'] ?? 0) }}%"></i></div>
                    <div class="ov-kv"><div><span>Plan</span><b>{{ $n($f['plan']) }}</b></div><div><span>Actual</span><b>{{ $n($f['output']) }}</b></div><div><span>Variance</span><b class="{{ $tone($f['var']) }}">{{ $sg($f['var']) }}</b></div></div>
                    <div class="ov-sub">Output per running line <b>{{ $n($f['avg_line']) }}</b> vs plan {{ $n($f['plan_line']) }} · <span class="{{ $tone($f['avg_line_gap']) }}">{{ $sg($f['avg_line_gap']) }}</span><br>
                        Efficiency <b>{{ $p($f['eff']) }}</b> vs {{ $p($f['eff_plan']) }} · <span class="{{ $tone($f['eff_gap']) }}">{{ $pp($f['eff_gap']) }}</span><br>
                        Empty lines a day <b>{{ $f['empty_actual'] }}</b> vs plan {{ $f['empty_plan'] }} (of {{ $f['lines_total'] }}) · Zero days <b>{{ $f['zero'] }}</b> · Style changes <b>{{ $f['changes'] }}</b></div>
                </div></div>
            @endforeach
        </div>

        {{-- Shipment vs production --}}
        @if($ship['has'])
            <h2 class="h6 mb-2">Shipment vs production · as of {{ \Illuminate\Support\Carbon::parse($d['up_to'])->format('j M') }}</h2>
            <div class="row g-3 mb-3">
                <div class="col-lg-5"><div class="ov-card {{ $stn }}">
                    <div class="t">Up to {{ \Illuminate\Support\Carbon::parse($d['up_to'])->format('j M') }}</div>
                    <div class="big sm">{{ $n($su['ship']) }} <span class="of">of {{ $n($su['order']) }} pcs shipped · {{ $p($su['pct']) }}</span></div>
                    <div class="ov-bar"><i style="width:{{ min(100, $su['pct'] ?? 0) }}%"></i></div>
                    <div class="ov-sub">Not shipped <b class="{{ $su['left'] > 0 ? 'ov-neg' : '' }}">{{ $n($su['left']) }} pcs</b></div>
                    <div class="ov-sub mt-2">Packed {{ $n($su['pack']) }} · Sewing output {{ $n($su['output']) }} · Cutting {{ $n($su['cutting']) }} (orders due up to this date)</div>
                </div></div>
                <div class="col-lg-7"><div class="ov-card">
                    <div class="t"><span>Upcoming orders ({{ $sn['from'] ?? '—' }}–{{ $sn['to'] ?? '—' }}) · {{ $n($sn['order']) }} pcs</span><span class="ov-tag">progress on these orders only</span></div>
                    @foreach([['Cutting', 'cutting', 'cutting_pct'], ['Sewing input', 'input', 'input_pct'], ['Sewing output', 'output', 'output_pct'], ['Packed', 'pack', 'pack_pct']] as [$lb, $k, $pk])
                        <div class="ov-row"><span class="l">{{ $lb }}</span><span class="bar"><i style="width:{{ min(100, $sn[$pk] ?? 0) }}%"></i></span><span class="v"><b>{{ $p($sn[$pk]) }}</b> · {{ $n($sn[$k]) }}</span></div>
                    @endforeach
                    <div class="ov-sub mt-2">To sew <b>{{ $n($sn['to_sew']) }}</b> pcs · To pack <b>{{ $n($sn['to_pack']) }}</b> pcs</div>
                    @if($ship['by_date']->isNotEmpty())
                        <div class="ov-sub mt-2"><b>Next ex-factory dates</b></div>
                        @foreach($ship['by_date']->take(3) as $sd)
                            <div class="ov-row"><span class="l">{{ $sd['label'] }}</span><span class="bar"><i style="width:{{ min(100, $sd['pack_pct'] ?? 0) }}%;background:{{ ($sd['pack_pct'] ?? 0) >= 95 ? '#16a34a' : (($sd['pack_pct'] ?? 0) >= 80 ? '#f59e0b' : '#dc2626') }}"></i></span><span class="v"><b>{{ $p($sd['pack_pct']) }}</b> packed · {{ $n($sd['left']) }} left</span></div>
                        @endforeach
                    @endif
                </div></div>
            </div>
        @endif

        {{-- Day trend --}}
        @php
            $maxQ = max(1, (int) $d['daily']->max(fn ($r) => max($r['dpr_plan'], $r['output'])));
            $maxE = max(1, (float) $d['daily']->max(fn ($r) => max($r['eff'] ?? 0, $r['eff_plan'] ?? 0)));
        @endphp
        <div class="row g-3 mb-3">
            <div class="col-lg-6"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-1">Sewing by day</h2><div class="small text-muted mb-2">Light bar = DPR plan, dark bar = actual output (pcs)</div>
                <div class="ov-chart">@foreach($d['daily'] as $r)<div class="c"><div class="p"><i class="pl" style="height:{{ round($r['dpr_plan'] / $maxQ * 116) }}px" title="Plan {{ number_format($r['dpr_plan']) }}"></i><i class="ac {{ ($r['pct'] ?? 100) < 85 ? 'low' : (($r['pct'] ?? 100) < 95 ? 'mid' : '') }}" style="height:{{ round($r['output'] / $maxQ * 116) }}px" title="Output {{ number_format($r['output']) }}"></i></div><div class="d">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j M') }}</div></div>@endforeach</div>
            </div></div></div>
            <div class="col-lg-6"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-1">Efficiency by day</h2><div class="small text-muted mb-2">Light bar = plan %, dark bar = actual % (red: under plan by more than 3 points)</div>
                <div class="ov-chart">@foreach($d['daily'] as $r)@php $gap = ($r['eff'] ?? 0) - ($r['eff_plan'] ?? 0); @endphp<div class="c"><div class="p"><i class="pl" style="height:{{ round(($r['eff_plan'] ?? 0) / $maxE * 116) }}px" title="Plan {{ $r['eff_plan'] }}%"></i><i class="ac {{ $gap < -3 ? 'low' : ($gap < -0.5 ? 'mid' : '') }}" style="height:{{ round(($r['eff'] ?? 0) / $maxE * 116) }}px" title="Actual {{ $r['eff'] }}%"></i></div><div class="d">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j M') }}</div></div>@endforeach</div>
            </div></div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-7"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-2">Needs attention</h2>
                <ul class="ov-list">@forelse($d['attention'] as $a)<li><span class="ov-dot {{ $a['level'] }}"></span><span>{{ $a['text'] }}</span></li>@empty<li><span class="ov-dot"></span><span>Nothing urgent found.</span></li>@endforelse</ul>
            </div></div></div>
            <div class="col-lg-5"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-2">Data checks</h2>
                <ul class="ov-list">@forelse($d['checks'] as $c)<li><span class="ov-dot warning"></span><span>{{ $c }}</span></li>@empty<li><span class="ov-dot"></span><span>All files agree.</span></li>@endforelse</ul>
            </div></div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <a class="btn btn-primary" href="{{ route('production_reports.days', $qs) }}"><i class="bi bi-calendar-day me-1" aria-hidden="true"></i>See day-wise details</a>
            <a class="btn btn-outline-secondary" href="{{ route('production_reports.production', $qs) }}"><i class="bi bi-scissors me-1" aria-hidden="true"></i>Sewing details</a>
            @can('production_reports.dhu.view')<a class="btn btn-outline-secondary" href="{{ route('production_reports.dhu', $qs) }}"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>DHU details</a>@endcan
            @can('production_reports.shipment.view')<a class="btn btn-outline-secondary" href="{{ route('production_reports.shipment', ['month' => $qs['month']]) }}"><i class="bi bi-truck me-1" aria-hidden="true"></i>Shipment details</a>@endcan
        </div>
    @endif
</div>
@endsection
