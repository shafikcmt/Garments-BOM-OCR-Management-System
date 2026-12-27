@extends('layouts.app')

@section('title', 'Machine Efficiency')

@php
    $n = fn ($v) => number_format((float) $v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $chart = \App\Support\ProductionCharts::class;
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="grid-3x3-gap" eyebrow="Production" title="Machine Efficiency">
        @if($m['has_data'])
            <x-slot:copy><span class="mx-date"><i class="bi bi-calendar-check" aria-hidden="true"></i>{{ $m['range_label'] }}</span><span class="mx-meta">{{ $m['kpi']['days'] }} working days · {{ \App\Support\ProductionFloors::label($filters['floor']) }}</span></x-slot:copy>
        @endif
    </x-page-header>

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._filters', ['route' => 'production_reports.machine'])

    @if(! $m['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No machine efficiency data for {{ $m['month_label'] }}</div>
            <p class="text-muted mb-3">Upload the Machine Efficiency Excel. This page then fills in by itself.</p>
            @if(\App\Models\ProductionReportUpload::mayUpload(auth()->user(), 'machine'))<a href="{{ route('production_reports.upload', ['type' => 'machine']) }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endif
        </div></div>
    @else
        @php
            $k = $m['kpi'];
            $gap = $k['eff'] === null ? null : round($k['eff'] - $m['target'], 1);
            $hit = $m['lines']->filter(fn ($l) => ($l['eff'] ?? 0) >= $m['target'])->keys();
            $hitBuyers = $m['buyers']->filter(fn ($b) => ($b['eff'] ?? 0) >= $m['target'])->pluck('buyer');
            $cells = $m['line_days']->keyBy(fn ($r) => $r['line'].'|'.$r['date']);
            $lastStopped = $m['line_days']->where('date', $m['last'])->where('output', 0);
            $top = max($m['target'] * 1.4, (float) $m['buyers']->max('eff'));
        @endphp
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
            <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Running lines efficiency</div><div class="mx-v">{{ $p($k['eff']) }}</div><div class="small {{ $gap < 0 ? 'mx-neg' : 'mx-pos' }}">target {{ $p($m['target']) }}@if($gap !== null), {{ abs($gap) }} pp {{ $gap < 0 ? 'below' : 'above' }}@endif</div></div>{!! $chart::spark($m['daily']->pluck('eff')->all()) !!}</div></div>
            <div class="col"><div class="mx-card"><div class="mx-sub">Including zero-output lines</div><div class="mx-v">{{ $p($k['eff_all']) }}</div><div class="mx-sub">same output, time of all lines</div></div></div>
            <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Zero-output line-days</div><div class="mx-v">{{ $n($k['zero']) }}</div><div class="mx-sub">of {{ $n($k['line_days']) }}, on {{ $k['lines_zero'] }} of {{ $k['lines'] }} lines</div></div>{!! $chart::ring($k['zero_share'], $chart::STATUS['danger']) !!}</div></div>
            <div class="col"><div class="mx-card"><div class="mx-sub">Estimated loss</div><div class="mx-v">{{ $n($k['loss']) }} <span class="mx-sub">pcs</span></div><div class="mx-sub">about {{ $n($k['loss_day']) }} pcs a day</div></div></div>
        </div>

        <div class="mx-card h-auto mb-3">
            <div class="mx-hd"><h2>Efficiency % by line and day</h2></div>
            <p class="mx-say">Darker blue is better. Red letters are days with zero output, and why.</p>
            <div class="mx-leg mb-2"><span><i style="{{ $chart::shade(5) }}"></i>Low</span><span><i style="{{ $chart::shade(55) }}"></i>High</span>@foreach($m['reasons'] as $r)<span><b class="mx-neg">{{ $r['letter'] }}</b> {{ $r['name'] }}</span>@endforeach</div>
            <div class="table-responsive"><table class="mx-heat">
                <thead><tr><th class="n">Line</th>@foreach($m['daily'] as $day)<th>{{ $day['day'] }}</th>@endforeach<th>Month</th></tr></thead>
                <tbody>
                @foreach($m['lines'] as $no => $l)
                    <tr><td class="n">Line {{ $no }}</td>
                    @foreach($m['daily'] as $date => $day)
                        @php $cell = $cells[$no.'|'.$date] ?? null; @endphp
                        @if(! $cell)<td></td>
                        @elseif($cell['output'] === 0)<td class="z" data-tip="Line {{ $no }}, {{ $day['label'] }}&#10;Zero output: {{ $m['reasons'][$cell['reason']]['name'] }}">{{ $m['reasons'][$cell['reason']]['letter'] }}</td>
                        @else @php $e = $cell['available'] > 0 ? $cell['earned'] / $cell['available'] * 100 : null; @endphp<td @if($e !== null) style="{{ $chart::shade($e) }}" @endif data-tip="Line {{ $no }}, {{ $day['label'] }}&#10;{{ $cell['style'] }}, {{ $n($cell['output']) }} pcs&#10;Efficiency {{ $p($e) }}">{{ $e === null ? '—' : round($e) }}</td>
                        @endif
                    @endforeach
                    <td><b>{{ $p($l['eff']) }}</b></td></tr>
                @endforeach
                </tbody>
            </table></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-7"><div class="mx-card">
                <div class="mx-hd"><h2>Running Efficiency by Line</h2><span class="mx-sub">target {{ $p($m['target']) }}</span></div>
                <p class="mx-say">{{ $hit->isEmpty() ? 'No line reaches the target.' : 'Lines that reach the target: '.$hit->implode(', ').'.' }}</p>
                <div class="mx-plot">{!! $chart::runningByLine($m, 780, 320) !!}</div>
            </div></div>
            <div class="col-xl-5"><div class="mx-card">
                <div class="mx-hd"><h2>Efficiency by Buyer</h2><span class="mx-sub">running lines</span></div>
                <p class="mx-say">{{ $hitBuyers->isEmpty() ? 'No buyer is at the target.' : 'At or above the target: '.$hitBuyers->implode(', ').'.' }}</p>
                @foreach($m['buyers'] as $b)
                    <div class="mx-bl"><div class="mx-kv"><span><strong>{{ $b['buyer'] }}</strong> <span class="mx-sub">{{ $n($b['output']) }} pcs, {{ $b['zero'] }} zero line-days</span></span><strong>{{ $p($b['eff']) }}</strong></div>
                        <div class="mx-track"><i style="width:{{ ($b['eff'] ?? 0) / $top * 100 }}%;background:{{ $chart::BLUE }}"></i><u style="left:{{ $m['target'] / $top * 100 }}%"></u></div></div>
                @endforeach
            </div></div>
        </div>

        <div class="row g-3 mb-4">
            @if($k['zero'] > 0)
                <div class="col-xl-5"><div class="mx-card">
                    <div class="mx-hd"><h2>Zero-output Reasons</h2><span class="mx-sub">{{ $m['range_label'] }}</span></div>
                    @include('production-reports._reasons')
                </div></div>
            @endif
            <div class="{{ $k['zero'] > 0 ? 'col-xl-7' : 'col-12' }}"><div class="mx-card">
                <div class="mx-hd"><h2>Top 10 Styles by Output</h2></div>
                <div class="table-responsive"><table class="mx-t"><thead><tr><th>Style</th><th>Buyer</th><th>Lines</th><th class="text-end">Output</th><th class="text-end">Efficiency</th><th class="text-end">Line-days</th><th class="text-end">Zero</th></tr></thead>
                    <tbody>@foreach($m['styles']->take(10) as $s)<tr><td>{{ $s['style'] }}</td><td>{{ $s['buyer'] }}</td><td>{{ implode(', ', $s['lines']) }}</td><td class="text-end">{{ $n($s['output']) }}</td><td class="text-end">{{ $p($s['eff']) }}</td><td class="text-end">{{ $s['line_days'] }}</td><td class="text-end">{{ $s['zero'] }}</td></tr>@endforeach</tbody></table></div>
            </div></div>
            <div class="col-12"><div class="mx-card">
                <div class="mx-hd"><h2>Zero-output Lines, {{ $m['last_label'] }}</h2><span class="mx-sub">latest day in the Excel</span></div>
                @if($lastStopped->isEmpty())
                    <p class="mb-0">Every line had output.</p>
                @else
                    <div class="table-responsive"><table class="mx-t"><thead><tr><th>Line</th><th>Buyer</th><th>Style</th><th class="text-end">Machines</th><th>Reason</th></tr></thead>
                        <tbody>@foreach($lastStopped as $r)<tr><td>{{ $r['line'] }}</td><td>{{ $r['buyer'] }}</td><td>{{ $r['style'] }}</td><td class="text-end">{{ $r['machines'] }}</td><td><b>{{ $m['reasons'][$r['reason']]['name'] }}</b></td></tr>@endforeach</tbody></table></div>
                @endif
            </div></div>
        </div>
    @endif
</div>
@endsection
