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
    <x-page-header icon="speedometer2" eyebrow="Production" title="Production Overview">
        @if($d['has_data'])
            <x-slot:copy>
                <span class="mx-date"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ $d['up_to_label'] }}</span>
                <span class="mx-meta">{{ $d['range_label'] }} · {{ $d['sewing']['days'] }} days · {{ $d['floor_label'] }}</span>
                @unless($d['sources']['has_ship'])<span class="mx-flag">No shipment file</span>@endunless
                @unless($d['sources']['has_buildup'])<span class="mx-flag">No cutting / finishing</span>@endunless
                @unless($d['sources']['has_dhu'])<span class="mx-flag">No DHU file</span>@endunless
            </x-slot:copy>
        @endif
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
            @can('production_reports.upload.any')<a href="{{ route('production_reports.upload') }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endcan
        </div></div>
    @else
        @php
            $c = app(\App\Services\ProductionOverviewService::class)->cards($d);
            $sew = $d['sewing']; $src = $d['sources']; $ship = $d['ship']; $su = $ship['upto']; $sn = $ship['next'];
            $upTo = \Illuminate\Support\Carbon::parse($d['up_to'])->format('j M');
            $maxQ = max(1, (int) $d['daily']->max(fn ($r) => max($r['dpr_plan'], $r['output'])));
            $maxE = max(1, (float) $d['daily']->max(fn ($r) => max($r['eff'] ?? 0, $r['eff_plan'] ?? 0)));
        @endphp
        <style>
            .mx-date { display:inline-flex; align-items:center; gap:6px; font-weight:700; color:#0f1b4d; margin-right:10px; }
            .mx-date i { color:#2563eb; }
            .mx-meta { color:#5d6a89; margin-right:8px; }
            .mx-flag { display:inline-block; font-size:11.5px; font-weight:600; padding:1px 9px; border-radius:999px; background:#fff4dd; color:#7a4d00; border:1px solid #f3d28c; margin-right:4px; }
            .mx-tone { --c:#94a3b8; --t:#64748b; --s:#f1f4f9; }
            .mx-tile.success, .mx-tone.success { --c:#16a34a; --t:#0b6b4a; --s:#e8f6ee; } .mx-tile.warning, .mx-tone.warning { --c:#f59e0b; --t:#8a5a00; --s:#fff4dd; } .mx-tile.danger, .mx-tone.danger { --c:#dc2626; --t:#b42318; --s:#fdecec; }
            .mx-tile { position:relative; border:1px solid #e3e8f4; border-radius:14px; background:#fff; padding:14px 16px 13px; height:100%; --c:#94a3b8; --t:#64748b; --s:#f1f4f9; box-shadow:0 1px 2px rgba(15,23,42,.04); transition:box-shadow .15s, transform .15s; }
            .mx-tile:hover { box-shadow:0 6px 18px rgba(15,23,42,.08); transform:translateY(-1px); }
            .mx-tile .h { display:flex; justify-content:space-between; align-items:center; gap:8px; }
            .mx-tile .lb { display:flex; align-items:center; gap:9px; font-size:12.5px; font-weight:700; color:#334155; }
            .mx-ico { width:32px; height:32px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center; background:var(--s); color:var(--t); font-size:15px; flex:none; }
            .mx-tile .v { white-space:nowrap; overflow:hidden; text-overflow:ellipsis; font-size:27px; font-weight:800; color:#0f1b4d; line-height:1.1; margin-top:12px; font-variant-numeric:tabular-nums; letter-spacing:-.02em; }
            .mx-tile .v small { font-size:12.5px; font-weight:500; color:#64748b; letter-spacing:0; }
            .mx-tile .bar { height:7px; border-radius:99px; background:#eef2f8; margin:10px 0 9px; overflow:hidden; } .mx-tile .bar i { display:block; height:100%; border-radius:99px; background:var(--c); }
            .mx-tile .f { display:flex; justify-content:space-between; align-items:center; gap:8px; font-size:12.5px; white-space:nowrap; }
            .mx-tile .f .d { display:inline-flex; align-items:center; gap:3px; }
            .mx-tile .pc { font-size:17px; font-weight:800; color:var(--t); font-variant-numeric:tabular-nums; }
            .mx-tile.secondary .v { color:#94a3b8; font-size:18px; font-weight:700; margin-top:18px; }
            .mx-pill { font-size:11px; font-weight:700; padding:3px 9px; border-radius:999px; color:var(--t); background:var(--s); white-space:nowrap; }
            .mx-neg { color:#b42318; font-weight:600; } .mx-pos { color:#0b6b4a; font-weight:600; }
            .mx-stat { display:flex; align-items:center; gap:12px; border:1px solid #e3e8f4; border-radius:14px; background:#fff; padding:12px 14px; height:100%; box-shadow:0 1px 2px rgba(15,23,42,.04); }
            .mx-stat .mx-ico { width:38px; height:38px; font-size:17px; background:#eef3ff; color:#1d4ed8; }
            .mx-stat .l { font-size:12px; color:#64748b; font-weight:600; } .mx-stat .n { font-size:21px; font-weight:800; color:#0f1b4d; line-height:1.15; font-variant-numeric:tabular-nums; }
            .mx-stat .s { font-size:11.5px; font-weight:600; padding:1px 8px; border-radius:999px; background:#f1f4f9; color:#475569; margin-left:6px; white-space:nowrap; }
            .mx-stat .s.neg { background:#fdecec; color:#b42318; } .mx-stat .s.pos { background:#e8f6ee; color:#0b6b4a; }
            .mx-card { border:1px solid #e3e8f4; border-radius:12px; background:#fff; padding:14px 16px; height:100%; }
            .mx-card h3 { font-size:14px; font-weight:700; color:#1b2b4f; margin:0 0 10px; display:flex; justify-content:space-between; align-items:center; gap:8px; }
            .mx-card h3 span { font-size:12px; font-weight:500; color:#5d6a89; }
            table.mx-t { width:100%; font-size:13px; } table.mx-t th { font-size:11.5px; font-weight:600; color:#5d6a89; text-transform:uppercase; letter-spacing:.03em; padding:6px 8px; border-bottom:1px solid #e3e8f4; white-space:nowrap; }
            table.mx-t td { padding:9px 8px; border-bottom:1px solid #f0f3f9; font-variant-numeric:tabular-nums; vertical-align:middle; } table.mx-t tr:last-child td { border-bottom:0; }
            .mx-mbar { display:flex; align-items:center; gap:8px; min-width:150px; } .mx-mbar .b { flex:1; height:6px; border-radius:4px; background:#edf1f8; overflow:hidden; } .mx-mbar .b i { display:block; height:100%; }
            .mx-leg { font-size:12px; color:#5d6a89; display:flex; gap:12px; } .mx-leg i { display:inline-block; width:10px; height:10px; border-radius:2px; margin-right:4px; vertical-align:-1px; }
        </style>

        {{-- Six headline numbers --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-md-3 row-cols-xxl-6 g-3 mb-3">
            @foreach($c['tiles'] as $t)
                <div class="col"><div class="mx-tile {{ $t['tone'] }}">
                    <div class="h"><span class="lb"><span class="mx-ico"><i class="bi bi-{{ $t['icon'] }}" aria-hidden="true"></i></span>{{ $t['label'] }}</span>@if($t['has'])<span class="mx-pill">{{ $t['status'] }}</span>@endif</div>
                    @if($t['has'])
                        <div class="v">{{ $t['value'] }} <small>{{ $t['of'] }}</small></div>
                        <div class="bar"><i style="width:{{ $t['bar'] }}%"></i></div>
                        <div class="f"><span class="d {{ $t['delta_tone'] ? 'mx-'.$t['delta_tone'] : 'text-muted' }}">@if($t['delta_tone'])<i class="bi bi-arrow-{{ $t['delta_tone'] === 'neg' ? 'down' : 'up' }}-right" aria-hidden="true"></i>@endif{{ $t['delta'] }}</span>@if($t['pct'])<span class="pc">{{ $t['pct'] }}</span>@endif</div>
                    @else
                        <div class="v">No data</div>
                    @endif
                </div></div>
            @endforeach
        </div>

        {{-- Sewing quick stats --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-4 g-3 mb-3">
            @foreach($c['stats'] as $st)
                <div class="col"><div class="mx-stat">
                    <span class="mx-ico"><i class="bi bi-{{ $st['icon'] }}" aria-hidden="true"></i></span>
                    <div><div class="l">{{ $st['label'] }}</div><div class="n">{{ $st['value'] }}<span class="s {{ $st['sub_tone'] }}">{{ $st['sub'] }}</span></div></div>
                </div></div>
            @endforeach
        </div>

        {{-- Floors side by side --}}
        @if($c['floors'])
            <div class="mx-card mb-3">
                <h3>Floor-wise Performance <span>{{ $d['range_label'] }}</span></h3>
                <div class="table-responsive"><table class="mx-t">
                    <thead><tr><th>Floor</th><th class="text-end">Plan</th><th class="text-end">Actual</th><th class="text-end">Variance</th><th>Achieved</th><th class="text-end">Efficiency</th><th class="text-end">Per line</th><th class="text-end">Zero days</th><th class="text-end">Style chg.</th><th class="text-end">Status</th></tr></thead>
                    <tbody>
                    @foreach($c['floors'] as $f)
                        <tr class="mx-tone {{ $f['tone'] }}">
                            <td><b>{{ $f['label'] }}</b> <span class="text-muted small">{{ $f['range'] }}</span></td>
                            <td class="text-end">{{ $f['plan'] }}</td><td class="text-end">{{ $f['output'] }}</td>
                            <td class="text-end mx-{{ $f['var_tone'] }}">{{ $f['var'] }}</td>
                            <td><div class="mx-mbar"><span class="b"><i style="width:{{ $f['bar'] }}%;background:var(--c)"></i></span><b style="color:var(--t)">{{ $f['pct'] }}</b></div></td>
                            <td class="text-end"><b>{{ $f['eff'] }}</b> <span class="text-muted small">/ {{ $f['eff_plan'] }}</span></td>
                            <td class="text-end">{{ $f['per_line'] }}</td><td class="text-end">{{ $f['zero'] }}</td><td class="text-end">{{ $f['changes'] }}</td>
                            <td class="text-end"><span class="mx-pill">{{ $f['status'] }}</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif

        {{-- Trend --}}
        <div class="row g-3 mb-3">
            <div class="col-lg-6"><div class="mx-card">
                <h3>Daily Sewing Output <span class="mx-leg"><span><i style="background:#c3cfe3"></i>Plan</span><span><i style="background:#1f4e79"></i>Output</span></span></h3>
                <div class="ov-chart">@foreach($d['daily'] as $r)<div class="c"><div class="p"><i class="pl" style="height:{{ round($r['dpr_plan'] / $maxQ * 116) }}px" title="Plan {{ number_format($r['dpr_plan']) }}"></i><i class="ac {{ ($r['pct'] ?? 100) < 85 ? 'low' : (($r['pct'] ?? 100) < 95 ? 'mid' : '') }}" style="height:{{ round($r['output'] / $maxQ * 116) }}px" title="Output {{ number_format($r['output']) }} ({{ $r['pct'] ?? '—' }}%)"></i></div><span class="d">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j') }}</span></div>@endforeach</div>
            </div></div>
            <div class="col-lg-6"><div class="mx-card">
                <h3>Daily Efficiency <span class="mx-leg"><span><i style="background:#c3cfe3"></i>Plan</span><span><i style="background:#1f4e79"></i>Actual</span></span></h3>
                <div class="ov-chart">@foreach($d['daily'] as $r)@php $gap = ($r['eff'] ?? 0) - ($r['eff_plan'] ?? 0); @endphp<div class="c"><div class="p"><i class="pl" style="height:{{ round(($r['eff_plan'] ?? 0) / $maxE * 116) }}px" title="Plan {{ $r['eff_plan'] }}%"></i><i class="ac {{ $gap < -3 ? 'low' : ($gap < -0.5 ? 'mid' : '') }}" style="height:{{ round(($r['eff'] ?? 0) / $maxE * 116) }}px" title="Actual {{ $r['eff'] }}%"></i></div><span class="d">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('j') }}</span></div>@endforeach</div>
            </div></div>
        </div>

        <div class="row g-3 mb-3">
            @if($ship['has'])
                <div class="col-lg-7"><div class="mx-card">
                    <h3>Upcoming Shipments <span>{{ $sn['from'] ?? '—' }} – {{ $sn['to'] ?? '—' }} · {{ $n($sn['order']) }} pcs to ship</span></h3>
                    @foreach([['Cutting', 'cutting', 'cutting_pct'], ['Sewing input', 'input', 'input_pct'], ['Sewing output', 'output', 'output_pct'], ['Packed', 'pack', 'pack_pct']] as [$lb, $k, $pk])
                        <div class="ov-row"><span class="l">{{ $lb }}</span><span class="bar"><i style="width:{{ min(100, $sn[$pk] ?? 0) }}%"></i></span><span class="v"><b>{{ $p($sn[$pk]) }}</b> · {{ $n($sn[$k]) }}</span></div>
                    @endforeach
                    @if($ship['by_date']->isNotEmpty())
                        <div class="small fw-semibold mt-3 mb-1">Next Ex-factory Dates</div>
                        @foreach($ship['by_date']->take(3) as $sd)
                            <div class="ov-row"><span class="l">{{ $sd['label'] }}</span><span class="bar"><i style="width:{{ min(100, $sd['pack_pct'] ?? 0) }}%;background:{{ ($sd['pack_pct'] ?? 0) >= 95 ? '#16a34a' : (($sd['pack_pct'] ?? 0) >= 80 ? '#f59e0b' : '#dc2626') }}"></i></span><span class="v"><b>{{ $p($sd['pack_pct']) }}</b> · {{ $n($sd['left']) }} left</span></div>
                        @endforeach
                    @endif
                </div></div>
            @endif
            <div class="{{ $ship['has'] ? 'col-lg-5' : 'col-12' }}"><div class="mx-card">
                <h3>Needs Attention</h3>
                <ul class="ov-list">@forelse($d['attention'] as $a)<li><span class="ov-dot {{ $a['level'] }}"></span><span>{{ $a['text'] }}</span></li>@empty<li><span class="ov-dot"></span><span>Nothing urgent.</span></li>@endforelse</ul>
                @if($d['checks'])
                    <details class="mt-2 small"><summary class="text-muted">Data checks ({{ count($d['checks']) }})</summary>
                        <ul class="ov-list mt-1">@foreach($d['checks'] as $ck)<li><span class="ov-dot warning"></span><span>{{ $ck }}</span></li>@endforeach</ul>
                    </details>
                @endif
            </div></div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <a class="btn btn-sm btn-outline-primary" href="{{ route('production_reports.days', $qs) }}"><i class="bi bi-calendar-day me-1" aria-hidden="true"></i>Day details</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.production', $qs) }}"><i class="bi bi-scissors me-1" aria-hidden="true"></i>Sewing details</a>
            @can('production_reports.dhu.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.dhu', $qs) }}"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>DHU details</a>@endcan
            @can('production_reports.shipment.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.shipment', ['month' => $qs['month']]) }}"><i class="bi bi-truck me-1" aria-hidden="true"></i>Shipment details</a>@endcan
        </div>
    @endif
</div>
@endsection
