@extends('layouts.app')

@section('title', 'Production Overview')

@php
    $n = fn ($v) => $v === null ? '—' : number_format($v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $status = fn ($v) => \App\Services\ProductionOverviewService::status($v);
    $qs = ['month' => $filters['month'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor']];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="speedometer2" eyebrow="Production" title="Production Overview">
        @if($d['has_data'])
            <x-slot:copy>
                <span class="mx-date"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ $d['up_to_label'] }}</span>
                <span class="mx-meta">{{ $d['mtd_label'] }} · {{ $d['sewing']['days'] }} days · {{ $d['floor_label'] }}</span>
                @unless($d['sources']['has_ship'])<span class="mx-flag">No shipment file</span>@endunless
                @unless($d['sources']['has_buildup'])<span class="mx-flag">No cutting / finishing</span>@endunless
                @unless($d['sources']['has_dhu'])<span class="mx-flag">No DHU file</span>@endunless
                @if($d['machine']['has_data'] && $d['machine']['last'] < $d['up_to'])<span class="mx-flag">Efficiency up to {{ $d['machine']['last_label'] }}</span>@endif
            </x-slot:copy>
        @endif
        <x-slot:actions>
            @can('production_reports.mail.send')
                <form method="POST" action="{{ route('production_reports.mail.send') }}" class="d-inline" data-confirm-message="Send the daily summary mail to all active recipients now?">@csrf
                    <button class="btn btn-outline-primary d-inline-flex align-items-center gap-2"><i class="bi bi-envelope" aria-hidden="true"></i>Send summary mail now</button></form>
            @endcan
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._filters', ['route' => 'production_reports.index'])

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $d['month_label'] }}</div>
            <p class="text-muted mb-3">Upload the Line Plan, DPR, DHU and Shipment Excel files. This page then fills in by itself.</p>
            @can('production_reports.upload.any')<a href="{{ route('production_reports.upload') }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endcan
        </div></div>
    @else
        @php
            $chart = \App\Support\ProductionCharts::class;
            $c = app(\App\Services\ProductionOverviewService::class)->cards($d);
            $m = $d['machine']; $says = $d['says']; $ship = $d['ship']; $sn = $ship['next'];
            $dayLabel = \Illuminate\Support\Carbon::parse($d['up_to'])->format('j M');
            $sparks = [
                'Output per day' => [$d['daily']->pluck('output')->all(), false],
                'Per running line' => [$d['daily']->map(fn ($r) => $r['running'] ? $r['output'] / $r['running'] : 0)->all(), false],
                'Zero-output days' => [$d['daily']->pluck('zero')->all(), true],
                'Style changes' => [$d['lines']->pluck('changes')->all(), true],
            ];
        @endphp

        {{-- Six headline numbers --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-6 g-3 mb-3">
            @foreach($c['tiles'] as $t)
                <div class="col"><div class="mx-card mx-tile mx-tone {{ $t['tone'] }}">
                    <div class="mx-hd"><span class="mx-lb"><i class="bi bi-{{ $t['icon'] }}" aria-hidden="true"></i>{{ $t['label'] }}</span>@if($t['has'])<span class="mx-pill">{{ $t['status'] }}</span>@endif</div>
                    @if(! $t['has'])
                        <div class="mx-v text-muted">No data</div>
                    @elseif($t['pct'])
                        <div class="mx-kv"><div><div class="mx-v">{{ $t['value'] }}</div><div class="mx-sub">{{ $t['of'] }}</div></div>{!! $chart::ring((float) $t['pct'], $chart::STATUS[$t['tone']]) !!}</div>
                        <div class="mt-2 small mx-{{ $t['delta_tone'] }}">{{ $t['delta'] }}</div>
                    @else
                        <div class="mx-kv"><div class="mx-v">{{ $t['value'] }}</div><span class="mx-sub">{{ $t['of'] }}</span></div>
                        <div class="mx-track"><i style="width:{{ $t['bar'] }}%;background:var(--c)"></i></div>
                        <div class="mt-2 small {{ $t['delta_tone'] ? 'mx-'.$t['delta_tone'] : 'mx-sub' }}">{{ $t['delta'] }}</div>
                        @if($t['note'] ?? null)<div class="mx-sub">{{ $t['note'] }}</div>@endif
                    @endif
                </div></div>
            @endforeach
        </div>

        {{-- Six smaller cards: why lines stop next to the zero-output days, then the rest with their trend --}}
        <div class="row row-cols-1 row-cols-sm-2 row-cols-lg-3 row-cols-xxl-6 g-3 mb-3">
            @foreach($c['stats'] as $st)
                <div class="col"><div class="mx-card mx-tone {{ $st['dot'] ?? '' }}"><div class="mx-sub">@isset($st['dot'])<i class="mx-dot" aria-hidden="true"></i>@endisset{{ $st['label'] }}</div>
                    <div class="mx-kv"><div class="mx-v mx-v-sm">{{ $st['value'] }}</div>@isset($sparks[$st['label']]){!! $chart::spark(...[...$sparks[$st['label']], 64, 28]) !!}@endisset</div>
                    <div class="small {{ $st['sub_tone'] ? 'mx-'.$st['sub_tone'] : 'mx-sub' }}">{{ $st['sub'] }}</div></div></div>
            @endforeach
        </div>

        {{-- Who is responsible: the result of the lines of each PM, then of each Head --}}
        @foreach(['Responsible Persons' => [$c['people'], 4], 'Head-wise Summary' => [$c['heads'], min(4, max(2, count($c['heads'])))]] as $title => [$cards, $perRow])
            @continue(! $cards)
            <div class="mx-hd mb-2 px-1"><h2>{{ $title }}</h2><span class="mx-sub">{{ $d['range_label'] }}, output vs plan</span></div>
            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-{{ $perRow }} g-3 mb-3">
                @foreach($cards as $x)
                    <div class="col"><div class="mx-card mx-tone {{ $x['tone'] }} {{ $x['role'] === 'Head' ? 'mx-head' : '' }}">
                        <div class="mx-person"><span class="mx-av" aria-hidden="true">{{ mb_strtoupper(mb_substr($x['name'], 0, 1)) }}</span>
                            <div class="flex-grow-1"><b>{{ $x['name'] }}</b> <span class="mx-sub">{{ $x['role'] }}</span><div class="mx-sub">@if($x['sub']){{ $x['sub'] }}@else&nbsp;@endif</div></div><span class="mx-chip">{{ $x['range'] }}</span></div>
                        <div class="mx-kv"><div class="mx-v">{{ $x['pct'] }}</div><span class="mx-pill">{{ $x['status'] }}</span></div>
                        <div class="mx-track"><i style="width:{{ $x['bar'] }}%;background:var(--c)"></i></div>
                        <div class="mx-kv small mt-2"><span class="mx-sub">{{ $x['output'] }} of {{ $x['plan'] }}</span><span class="mx-{{ $x['var_tone'] }}">{{ $x['var'] }}</span></div>
                        <div class="mx-facts"><span>Efficiency<b>{{ $x['eff'] }}</b></span><span>Zero days<b>{{ $x['zero'] }}</b></span><span>{{ $dayLabel }}<b class="mx-tone {{ $x['last_tone'] }}">{{ $x['last_pct'] }}</b></span></div>
                    </div></div>
                @endforeach
            </div>
        @endforeach

        <div class="row g-3 mb-3">
            <div class="col-xl-7"><div class="mx-card">
                <div class="mx-hd"><h2>Daily Sewing Output</h2><span class="mx-leg"><span><i style="background:{{ $chart::BLUE }}"></i>Output</span><span><i style="background:{{ $chart::GREY }}"></i>Plan (dashed)</span></span></div>
                <p class="mx-say">{{ $says['output'] }}</p><div class="mx-plot">{!! $chart::output($d['daily'], 780, 260) !!}</div>
            </div></div>
            <div class="col-xl-5"><div class="mx-card">
                <div class="mx-hd"><h2>Daily Efficiency</h2><span class="mx-leg"><span><i style="background:{{ $chart::BLUE }}"></i>Efficiency</span><span><i style="background:{{ $chart::STATUS['danger'] }}"></i>Target {{ $p($m['target']) }} (dashed)</span></span></div>
                <p class="mx-say">{{ $says['efficiency'] }}</p><div class="mx-plot">{!! $chart::efficiency($d['daily'], $m, 560, 265) !!}</div>
            </div></div>
        </div>

        {{-- Why lines stood still: only when the Machine Efficiency Excel is uploaded --}}
        @if($m['has_data'] && $m['kpi']['zero'] > 0)
            <div class="row g-3 mb-3">
                <div class="col-xl-5"><div class="mx-card">
                    <div class="mx-hd"><h2>Zero-output Reasons</h2><span class="mx-sub">{{ $m['range_label'] }}</span></div>
                    <p class="mx-say">{{ $says['reasons'] }}</p>
                    @include('production-reports._reasons')
                </div></div>
                <div class="col-xl-7"><div class="mx-card">
                    <div class="mx-hd"><h2>Zero-output Days per Line</h2><span class="mx-sub">{{ $m['range_label'] }}</span></div>
                    <p class="mx-say">{{ $says['stopped'] }}</p><div class="mx-plot">{!! $chart::stopped($m, 780, 240) !!}</div>
                    <div class="mx-leg mt-2">@foreach($m['reasons'] as $r)<span><i style="background:{{ $r['color'] }}"></i>{{ $r['name'] }}</span>@endforeach</div>
                </div></div>
            </div>
        @endif

        <div class="row g-3 mb-3">
            <div class="col-xl-4"><div class="mx-card">
                <div class="mx-hd"><h2>Floor-wise Performance</h2><span class="mx-sub">output vs plan</span></div>
                <p class="mx-say">{{ $says['floors'] }}</p>
                @foreach($c['floors'] as $f)
                    <div class="mx-item mx-tone {{ $f['tone'] }}">
                        <div class="mx-kv"><span><b>{{ $f['label'] }}</b> <span class="mx-sub">{{ $f['range'] }}</span></span><span><b>{{ $f['pct'] }}</b> <span class="mx-pill">{{ $f['status'] }}</span></span></div>
                        <div class="mx-track lg"><i style="width:{{ $f['bar'] }}%;background:var(--c)"></i></div>
                        <div class="mx-sub">{{ $f['output'] }} of {{ $f['plan'] }} pcs · {{ $f['zero'] }} zero days<br>Efficiency {{ $f['eff'] }} @if($f['reason'])<br>Main stop reason: {{ $f['reason'] }}@endif</div>
                    </div>
                @endforeach
            </div></div>
            <div class="col-xl-8"><div class="mx-card">
                <div class="mx-hd"><h2>Line Achievement, % of plan</h2><span class="mx-leg"><span><i style="background:{{ $chart::STATUS['success'] }}"></i>On track, 95%+</span><span><i style="background:{{ $chart::STATUS['warning'] }}"></i>Watch, 85–95%</span><span><i style="background:{{ $chart::STATUS['danger'] }}"></i>Behind</span></span></div>
                <p class="mx-say">{{ $says['lines'] }}</p><div class="mx-plot">{!! $chart::achievement($d['lines'], 880, 300) !!}</div>
            </div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="{{ $ship['by_date']->isNotEmpty() ? 'col-xl-7' : 'col-12' }}"><div class="mx-card">
                <div class="mx-hd"><h2>Line-wise Production, {{ $dayLabel }}</h2><span class="mx-leg"><span><i style="background:{{ $chart::BLUE }}"></i>Output</span><span><i style="background:#a9b9d3"></i>Plan</span></span></div>
                <p class="mx-say">{{ $says['last_day'] }}</p><div class="mx-plot">{!! $chart::lineDay($d['last_day'], 780, 280) !!}</div>
                <details class="mx-more"><summary>View line table</summary><div class="table-responsive"><table class="mx-t">
                    <thead><tr><th>Line</th><th>PM</th><th>Style</th><th class="text-end">Plan</th><th class="text-end">Output</th><th class="text-end">%</th><th>Zero-output reason</th></tr></thead>
                    <tbody>@foreach($d['last_day'] as $l)<tr><td>{{ $l['line'] }}</td><td>{{ $l['pm'] ?? '—' }}</td><td>{{ $l['style'] }}</td><td class="text-end">{{ $n($l['plan']) }}</td><td class="text-end {{ $l['output'] ? '' : 'mx-neg' }}">{{ $n($l['output']) }}</td><td class="text-end">{{ $p($l['pct']) }}</td><td>{{ $l['reason'] }}</td></tr>@endforeach</tbody>
                </table></div></details>
            </div></div>
            @if($ship['by_date']->isNotEmpty())
                <div class="col-xl-5"><div class="mx-card">
                    <div class="mx-hd"><h2>Upcoming Shipments</h2><span class="mx-sub">{{ $n($sn['order']) }} pcs to ship</span></div>
                    <p class="mx-say">{{ $says['shipment'] }}</p>
                    @foreach($ship['by_date']->take(5) as $sd)
                        <div class="mx-item"><div class="mx-kv"><b>{{ $sd['label'] }}</b><span><b>{{ $p($sd['pack_pct']) }}</b> <span class="mx-sub">packed</span></span></div>
                            <div class="mx-track lg"><i style="width:{{ min(100, $sd['pack_pct'] ?? 0) }}%;background:{{ $chart::STATUS[$status($sd['pack_pct'])[1]] }}"></i></div>
                            <div class="mx-sub">{{ $n($sd['pack']) }} of {{ $n($sd['order']) }} pcs packed · {{ $n($sd['output']) }} sewn · {{ $n($sd['left']) }} left</div></div>
                    @endforeach
                </div></div>
            @endif
        </div>

        <div class="mx-card h-auto mb-3">
            <div class="mx-hd"><h2>Needs Attention</h2></div>
            <ul class="mx-list row row-cols-1 row-cols-lg-2 gx-4">@forelse($d['attention'] as $a)<li class="col {{ $a['level'] }}"><i></i><span>{{ $a['text'] }}</span></li>@empty<li class="col"><span>Nothing urgent.</span></li>@endforelse</ul>
            @if($d['checks'])
                <details class="mx-more"><summary>Data checks ({{ count($d['checks']) }})</summary><ul class="mx-list">@foreach($d['checks'] as $ck)<li><i></i><span>{{ $ck }}</span></li>@endforeach</ul></details>
            @endif
            <details class="mx-more"><summary>View daily numbers</summary><div class="table-responsive"><table class="mx-t">
                <thead><tr><th>Date</th><th class="text-end">Plan</th><th class="text-end">Output</th><th class="text-end">%</th><th class="text-end">Running</th><th class="text-end">Zero</th><th class="text-end">Efficiency</th></tr></thead>
                <tbody>@foreach($d['daily'] as $r)<tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $n($r['dpr_plan']) }}</td><td class="text-end">{{ $n($r['output']) }}</td><td class="text-end">{{ $p($r['pct']) }}</td><td class="text-end">{{ $r['running'] }}</td><td class="text-end">{{ $r['zero'] }}</td><td class="text-end">{{ $p($r['eff']) }}</td></tr>@endforeach</tbody>
            </table></div></details>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <a class="btn btn-sm btn-outline-primary" href="{{ route('production_reports.days', $qs) }}"><i class="bi bi-calendar-day me-1" aria-hidden="true"></i>Day details</a>
            <a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.production', $qs) }}"><i class="bi bi-scissors me-1" aria-hidden="true"></i>Sewing details</a>
            @can('production_reports.machine.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.machine', $qs) }}"><i class="bi bi-grid-3x3-gap me-1" aria-hidden="true"></i>Machine efficiency</a>@endcan
            @can('production_reports.dhu.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.dhu', $qs) }}"><i class="bi bi-shield-check me-1" aria-hidden="true"></i>DHU details</a>@endcan
            @can('production_reports.shipment.view')<a class="btn btn-sm btn-outline-secondary" href="{{ route('production_reports.shipment', ['month' => $qs['month']]) }}"><i class="bi bi-truck me-1" aria-hidden="true"></i>Shipment details</a>@endcan
        </div>
    @endif
</div>
@endsection
