@extends('layouts.app')

@section('title', 'DHU Quality')

@php
    $k = $d['kpi'];
    $chart = \App\Support\ProductionCharts::class;
    $tone = fn ($v) => \App\Services\ProductionQualityShipmentService::dhuTone($v);
    $n = fn ($v) => number_format($v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 2), '0'), '.').'%';
    $lineName = fn ($l) => 'Line '.str_pad($l, 2, '0', STR_PAD_LEFT);
    $groups = ['success' => 'Within goal', 'warning' => 'Watch', 'danger' => 'High'];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="shield-check" eyebrow="Production" title="DHU Quality" copy="Defects found per 100 pieces checked. The factory goal is below {{ $d['target'] }}%.">
        <x-slot:actions>
            @if($canEntry)<a href="{{ route('production_reports.dhu.entry') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-pencil-square" aria-hidden="true"></i>Daily DHU Entry</a>@endif
            @if($canUpload)<a href="{{ route('production_reports.upload', ['type' => 'dhu']) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-upload" aria-hidden="true"></i>Upload Excel</a>@endif
        </x-slot:actions>
    </x-page-header>
    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._tables')

    @include('production-reports._filters', ['route' => 'production_reports.dhu'])

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5"><div class="fs-5 fw-semibold mb-1">No DHU data for {{ $d['month_label'] }}</div><p class="text-muted mb-0">Upload the Daily Sewing DHU report{{ $canEntry ? ' or use Daily DHU Entry' : '' }}.</p></div></div>
    @else
        @php $counts = $d['daily']->countBy(fn ($r) => $tone($r['dhu'])); $lineCounts = $d['lines']->countBy(fn ($l) => $tone($l['dhu'])); $w = $k['worst_day']; @endphp
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
            <div class="col"><div class="mx-card mx-tone {{ $tone($k['dhu']) }}">
                <div class="mx-kv"><span class="mx-sub">DHU</span><span class="mx-pill">{{ $k['dhu'] === null ? 'No data' : ($k['dhu'] <= $d['target'] ? 'Within goal' : 'Above goal') }}</span></div>
                <div class="mx-v">{{ $p($k['dhu']) }}</div><div class="mx-track"><i style="width:{{ min(100, ($k['dhu'] ?? 0) / ($d['target'] * 2) * 100) }}%;background:var(--c)"></i><u style="left:50%"></u></div><div class="mx-sub mt-2">Goal below {{ $d['target'] }}%</div>
            </div></div>
            <div class="col"><div class="mx-card"><div class="mx-sub">Right first time</div><div class="mx-v">{{ $p($k['rft']) }}</div><div class="mx-sub">{{ $n($k['defects']) }} defects in {{ $n($k['check']) }} checked</div></div></div>
            <div class="col"><div class="mx-card">
                <div class="mx-sub">Days above goal</div><div class="mx-v">{{ $k['days_over'] }} <span class="dy-of">of {{ $k['days'] }} days</span></div>
                <div class="dy-split" aria-hidden="true">@foreach($groups as $g => $label)@if($counts[$g] ?? 0)<i class="mx-tone {{ $g }}" style="flex:{{ $counts[$g] }}"></i>@endif @endforeach</div>
                <div class="mx-sub">{{ $counts['warning'] ?? 0 }} watch · {{ $counts['danger'] ?? 0 }} high</div>
            </div></div>
            <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Worst day</div><div class="mx-v">{{ $w['label'] ?? '—' }}</div><div class="mx-sub">{{ $w ? $n($w['defects']).' defects in '.$n($w['check']) : '' }}</div></div>@if($w)<span class="dy-chip lg mx-tone {{ $tone($w['dhu']) }}">{{ $p($w['dhu']) }}</span>@endif</div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-xl-8"><div class="mx-card">
                <div class="mx-hd"><h2>DHU by day</h2><span class="mx-leg">@foreach(['success' => 'Within goal', 'warning' => 'Watch, up to '.($d['target'] * 1.5).'%', 'danger' => 'High'] as $g => $label)<span><i style="background:{{ $chart::STATUS[$g] }}"></i>{{ $label }}</span>@endforeach<span>Dashed line: goal {{ $d['target'] }}%</span></span></div>
                <div class="mx-plot">{!! $chart::dhu($d['daily']->map(fn ($r) => $r + ['x' => \Illuminate\Support\Carbon::parse($r['date'])->format('j'), 'name' => $r['label']]), $d['target'], 'DHU by day', 880, 230) !!}</div>
                <div class="mx-hd mt-3"><h2>DHU by line</h2></div>
                <div class="mx-plot">{!! $chart::dhu($d['lines']->map(fn ($l) => $l + ['x' => (string) $l['line'], 'name' => $lineName($l['line'])]), $d['target'], 'DHU by line', 880, 230) !!}</div>
            </div></div>
            <div class="col-xl-4"><div class="mx-card">
                <div class="mx-hd"><h2>Top defects</h2><span class="mx-sub">share of all defects</span></div>
                @forelse($d['top_defects'] as $t)
                    <div class="mx-bl"><div class="mx-kv"><span>{{ $t['name'] }}</span><span><strong>{{ $p($t['share']) }}</strong> <span class="mx-sub">{{ $n($t['count']) }}</span></span></div><div class="mx-track"><i style="width:{{ $t['share'] ?? 0 }}%;background:{{ $chart::BLUE }}"></i></div></div>
                @empty<p class="mx-sub">No defect names in the data.</p>@endforelse
                <div class="mx-hd mt-4 mb-1"><h2>Lines to follow up</h2></div>
                <ul class="mx-list">@forelse($d['worst_lines'] as $l)<li class="mx-kv"><span><b>{{ $lineName($l['line']) }}</b><br><span class="mx-sub">{{ $n($l['defects']) }} defects in {{ $n($l['check']) }} checked</span></span><span class="dy-chip mx-tone {{ $tone($l['dhu']) }}">{{ $p($l['dhu']) }}</span></li>@empty<li><span>None.</span></li>@endforelse</ul>
            </div></div>
        </div>

        <div class="row g-3 mb-3">
            @foreach([['Daily DHU', 'All days', $d['daily'], $counts, 'Date', 'Lines checked', 'lines', fn ($r) => $r['label']], ['Line-wise DHU', 'All lines', $d['lines'], $lineCounts, 'Line', 'Days checked', 'days', fn ($r) => $lineName($r['line'])]] as [$title, $all, $list, $c, $head, $extra, $key, $name])
                <div class="col-xl-6"><div class="mx-card dy-panel" data-dy-panel>
                    <div class="mx-hd dy-pad"><h2>{{ $title }}</h2>@include('production-reports._seg', ['all' => $all, 'total' => $list->count(), 'counts' => $c])</div>
                    <div class="dy-scroll" tabindex="0" role="region" aria-label="{{ $title }} table"><table class="dy-t dy-one">
                        <thead><tr><th class="dy-first">{{ $head }}</th><th>{{ $extra }}</th><th>Checked</th><th>Defects</th><th class="dy-l">DHU</th></tr></thead>
                        <tbody>@foreach($list as $r)
                            <tr data-tone="{{ $tone($r['dhu']) }}"><th scope="row" class="dy-first">{{ $name($r) }}</th><td class="dy-m">{{ $r[$key] }}</td><td>{{ $n($r['check']) }}</td><td>{{ $n($r['defects']) }}</td>
                                <td class="dy-l">@include('production-reports._bar', ['v' => $r['dhu'], 'barTone' => $tone($r['dhu']), 'barFull' => $d['target'] * 2])</td></tr>
                        @endforeach
                        <tr class="dy-none" hidden><td colspan="5" class="dy-empty">Nothing with this status.</td></tr></tbody>
                        <tfoot><tr><th scope="row" class="dy-first">Total</th><td></td><td>{{ $n($k['check']) }}</td><td>{{ $n($k['defects']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $k['dhu'], 'barTone' => $tone($k['dhu']), 'barFull' => $d['target'] * 2])</td></tr></tfoot>
                    </table></div>
                </div></div>
            @endforeach
        </div>
    @endif
</div>
@endsection
