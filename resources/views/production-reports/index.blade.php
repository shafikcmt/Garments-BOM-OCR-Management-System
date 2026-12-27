@extends('layouts.app')

@section('title', 'Sewing Production')

@php
    $k = $d['kpi'];
    $chart = \App\Support\ProductionCharts::class;
    $status = fn ($pct) => \App\Services\ProductionOverviewService::status($pct);
    $fmt = fn ($v) => $v === null ? '—' : number_format($v);
    $sg = fn ($v) => $v === null ? '—' : ($v < 0 ? '−' : ($v > 0 ? '+' : '')).number_format(abs($v));
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $sign = fn ($v) => ! $v ? '' : ($v < 0 ? 'mx-neg' : 'mx-pos');
    $effTone = fn ($a, $b) => $a === null || $b === null ? '' : ($a - $b >= -0.5 ? 'success' : ($a - $b >= -3 ? 'warning' : 'danger'));
    $lineName = fn ($l) => 'Line '.str_pad($l, 2, '0', STR_PAD_LEFT);
    $qs = fn (array $extra = []) => array_merge(['month' => $d['month'], 'source' => $d['source'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor']], $extra);
    $dayUrl = fn ($date) => route('production_reports.days', ['month' => $d['month'], 'up_to' => $filters['up_to'], 'floor' => $filters['floor'], 'date' => $date]).'#day';
    $groups = ['success' => 'On track', 'warning' => 'Watch', 'danger' => 'Behind'];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="scissors" eyebrow="Production" title="Sewing Production"
                   copy="Sewing output against plan, zero-output lines, style changes and efficiency, line by line.">
        <x-slot:actions>
            @can('production_reports.mail.send')
                <form method="POST" action="{{ route('production_reports.mail.send') }}" class="d-inline" data-confirm-message="Send the daily summary mail to all assigned users now?">@csrf
                    <button class="btn btn-outline-primary d-inline-flex align-items-center gap-2"><i class="bi bi-envelope" aria-hidden="true"></i>Send summary mail now</button></form>
            @endcan
            @if($canExport && $d['has_data'])
                <a href="{{ route('production_reports.export', $qs(['part' => 'daily'])) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-download" aria-hidden="true"></i>Daily Excel</a>
                <a href="{{ route('production_reports.export', $qs(['part' => 'lines'])) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-download" aria-hidden="true"></i>Lines Excel</a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._tables')

    @include('production-reports._filters', ['route' => 'production_reports.production', 'showSource' => $showSource, 'sources' => $sources, 'note' => $d['month_label'].' · '.$d['counts']['upload'].' upload row(s), '.$d['counts']['entry'].' entry row(s)'])

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $d['month_label'] }}</div>
            <p class="text-muted mb-3">Upload your Line Plan and DPR Excel files{{ $canEntry ? ', or start the daily entry' : '' }}. Then this page fills in by itself.</p>
            @if($canUpload)<a href="{{ route('production_reports.upload') }}" class="btn btn-primary me-2"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endif
            @if($canEntry)<a href="{{ route('production_reports.entry') }}" class="btn btn-outline-secondary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Open Daily Entry</a>@endif
        </div></div>
    @else
        <nav class="dy-seg dy-tabs mb-3" aria-label="Sewing views">
            @foreach(['summary' => 'Summary', 'daily' => 'Daily details', 'lines' => 'Line details'] + ($d['compare'] !== null ? ['compare' => 'Upload vs entry'] : []) as $key => $label)
                <a href="{{ route('production_reports.production', $qs(['view' => $key])) }}" @if($view === $key) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>

        @if($view === 'summary')
            @php $gap = $k['output'] - $k['plan']; $daily = $d['daily']; @endphp
            <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-3 g-3 mb-3">
                <div class="col"><div class="mx-card mx-kv">
                    <div><div class="mx-sub">Sewing output</div><div class="mx-v">{{ $fmt($k['output']) }}</div><div class="small"><span class="mx-sub">of {{ $fmt($k['plan']) }}</span> <span class="{{ $sign($gap) }}">{{ $sg($gap) }}</span></div></div>
                    @if($k['pct'] !== null){!! $chart::ring($k['pct'], $chart::STATUS[$status($k['pct'])[1]]) !!}@endif
                </div></div>
                <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Output per day</div><div class="mx-v">{{ $fmt($k['avg_daily']) }}</div><div class="mx-sub">{{ $k['days'] }} day(s) so far</div></div>{!! $chart::spark($daily->pluck('output')->all()) !!}</div></div>
                <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Output per running line, per day</div><div class="mx-v">{{ $fmt($k['avg_output']) }}</div><div class="mx-sub">{{ $k['lines'] }} line(s)</div></div>{!! $chart::spark($daily->map(fn ($r) => $r['running'] ? $r['output'] / $r['running'] : 0)->all()) !!}</div></div>
                <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Efficiency</div><div class="mx-v">{{ $p($k['eff']) }}</div><div class="mx-sub">plan {{ $p($k['eff_plan']) }}</div></div>{!! $chart::spark($daily->pluck('eff')->all()) !!}</div></div>
                <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Zero-output line days</div><div class="mx-v">{{ $k['zero_days'] }}</div><div class="mx-sub">{{ $k['planned_zero'] }} had a plan but made nothing</div></div>{!! $chart::spark($daily->pluck('zero')->all(), true) !!}</div></div>
                <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Style changes</div><div class="mx-v">{{ $k['style_changes'] }}</div><div class="mx-sub">{{ $k['lines'] ? number_format($k['style_changes'] / $k['lines'], 1) : 0 }} per line</div></div>{!! $chart::spark($d['lines']->pluck('changes')->all(), true) !!}</div></div>
            </div>

            <div class="row g-3 mb-3">
                <div class="col-xl-8"><div class="mx-card">
                    <div class="mx-hd"><h2>Daily plan vs actual</h2><span class="mx-leg"><span><i style="background:{{ $chart::BLUE }}"></i>Output</span><span><i style="background:{{ $chart::GREY }}"></i>DPR plan (dashed)</span></span></div>
                    <div class="mx-plot">{!! $chart::output($daily, 880, 350) !!}</div>
                </div></div>
                <div class="col-xl-4"><div class="mx-card">
                    <div class="mx-hd"><h2>Needs attention</h2></div>
                    <ul class="mx-list">
                        @forelse($d['flags'] as $flag)<li><i></i><span>{{ $flag }}</span></li>@empty<li><span>No plan mismatch found.</span></li>@endforelse
                        @foreach($d['lines']->where('attention', true)->sortBy('pct')->take(5) as $l)
                            <li class="danger"><i></i><span>{{ $lineName($l['line']) }}: {{ $l['pct'] === null ? 'no plan' : $l['pct'].'% of plan' }}, {{ $l['zero'] }} zero-output day(s), {{ $l['changes'] }} style change(s).</span></li>
                        @endforeach
                    </ul>
                </div></div>
            </div>
            <div class="mx-card h-auto mb-3">
                <div class="mx-hd"><h2>Line achievement, % of plan</h2><span class="mx-leg">@foreach(['success' => 'On track, 95%+', 'warning' => 'Watch, 85–95%', 'danger' => 'Behind, under 85%'] as $t => $label)<span><i style="background:{{ $chart::STATUS[$t] }}"></i>{{ $label }}</span>@endforeach</span></div>
                <div class="mx-plot">{!! $chart::achievement($d['lines'], 1200, 270) !!}</div>
            </div>

        @elseif($view === 'daily')
            <div class="mx-card h-auto dy-panel mb-3" data-dy-panel>
                <div class="mx-hd dy-pad"><h2>Daily details</h2>@include('production-reports._seg', ['all' => 'All days', 'total' => $d['daily']->count(), 'counts' => $d['daily']->countBy(fn ($r) => $status($r['pct'])[1])])</div>
                <div class="dy-scroll" tabindex="0" role="region" aria-label="Daily details table"><table class="dy-t dy-one">
                    <thead><tr><th class="dy-first">Date</th><th>Line plan</th><th>DPR plan</th><th>Output</th><th>Variance</th><th class="dy-l">Achieved</th><th class="dy-l">Status</th><th class="dy-s">Running lines</th><th>Zero lines</th><th class="dy-s">Eff. plan</th><th>Eff. actual</th></tr></thead>
                    <tbody>
                    @foreach($d['daily'] as $r)
                        @php [$st, $tone] = $status($r['pct']); @endphp
                        <tr data-tone="{{ $tone }}">
                            <th scope="row" class="dy-first">@can('production_reports.view')<a href="{{ $dayUrl($r['date']) }}">{{ $r['label'] }}</a>@else{{ $r['label'] }}@endcan</th>
                            <td class="dy-m">{{ $r['line_plan'] === null ? 'No plan' : number_format($r['line_plan']) }}</td><td>{{ $fmt($r['dpr_plan']) }}</td><td class="dy-b">{{ $fmt($r['output']) }}</td>
                            <td class="{{ $sign($r['variance']) }}">{{ $sg($r['variance']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $r['pct']])</td>
                            <td class="dy-l"><span class="mx-pill mx-tone {{ $tone }}">{{ $st }}</span></td>
                            <td class="dy-s">{{ $r['running'] }}</td><td>{{ $r['zero'] }}</td>
                            <td class="dy-s dy-m">{{ $p($r['eff_plan']) }}</td><td class="dy-ink {{ $effTone($r['eff'], $r['eff_plan']) }}">{{ $p($r['eff']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="dy-none" hidden><td colspan="11" class="dy-empty">No day with this status.</td></tr>
                    </tbody>
                    <tfoot><tr><th scope="row" class="dy-first">Total</th><td></td><td>{{ $fmt($k['plan']) }}</td><td>{{ $fmt($k['output']) }}</td><td class="{{ $sign($k['output'] - $k['plan']) }}">{{ $sg($k['output'] - $k['plan']) }}</td>
                        <td class="dy-l">@include('production-reports._bar', ['v' => $k['pct']])</td><td></td><td class="dy-s"></td><td>{{ $k['zero_days'] }}</td><td class="dy-s">{{ $p($k['eff_plan']) }}</td><td>{{ $p($k['eff']) }}</td></tr></tfoot>
                </table></div>
            </div>

        @elseif($view === 'lines')
            @php $review = $d['lines']->where('attention', true)->count(); @endphp
            <div class="mx-card h-auto dy-panel mb-3" data-dy-panel>
                <div class="mx-hd dy-pad"><h2>Line details</h2>@include('production-reports._seg', ['all' => 'All lines', 'total' => $d['lines']->count(), 'groups' => ['warning' => 'Review', 'success' => 'OK'], 'counts' => ['warning' => $review, 'success' => $d['lines']->count() - $review]])</div>
                <div class="dy-scroll" tabindex="0" role="region" aria-label="Line details table"><table class="dy-t dy-one">
                    <thead><tr><th class="dy-first">Line</th><th>DPR plan</th><th>Output</th><th class="dy-l">Achieved</th><th class="dy-l">Status</th><th class="dy-s">Running days</th><th>Zero-output days</th><th>Planned, zero</th><th>Style changes</th><th class="dy-s">Avg output</th><th>Eff. plan</th><th>Eff. actual</th></tr></thead>
                    <tbody>
                    @foreach($d['lines'] as $l)
                        <tr data-tone="{{ $l['attention'] ? 'warning' : 'success' }}">
                            <th scope="row" class="dy-first">{{ $lineName($l['line']) }}</th>
                            <td>{{ $fmt($l['plan']) }}</td><td class="dy-b">{{ $fmt($l['output']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $l['pct']])</td>
                            <td class="dy-l"><span class="mx-pill mx-tone {{ $l['attention'] ? 'warning' : 'success' }}">{{ $l['attention'] ? 'Review' : 'OK' }}</span></td>
                            <td class="dy-s">{{ $l['run'] }}</td><td class="{{ $l['zero'] >= 5 ? 'mx-neg' : '' }}">{{ $l['zero'] }}</td><td>{{ $l['planned_zero'] }}</td><td class="{{ $l['changes'] >= 2 ? 'mx-neg' : '' }}">{{ $l['changes'] }}</td>
                            <td class="dy-s">{{ $fmt($l['avg']) }}</td><td class="dy-m">{{ $p($l['eff_plan']) }}</td><td class="dy-ink {{ $effTone($l['eff'], $l['eff_plan']) }}">{{ $p($l['eff']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="dy-none" hidden><td colspan="12" class="dy-empty">No line with this status.</td></tr>
                    </tbody>
                </table></div>
                <div class="dy-pad dy-foot mx-sub">Review = 5 or more zero-output days, 2 or more style changes, or under 85% of plan. Zero-output day = the line has a DPR row with output 0. Style change = the line runs a different style from its previous day.</div>
            </div>

        @elseif($view === 'compare' && $d['compare'] !== null)
            <div class="mx-card h-auto dy-panel mb-3">
                <div class="mx-hd dy-pad"><h2>Upload vs entry</h2></div>
                <div class="dy-scroll-x"><table class="dy-t">
                    <thead><tr><th class="dy-first">Date</th><th>Excel upload output</th><th>Daily entry output</th><th>Difference</th><th class="dy-l">Result</th></tr></thead>
                    <tbody>
                    @forelse($d['compare'] as $r)
                        <tr><th scope="row" class="dy-first">{{ $r['label'] }}</th><td>{{ $fmt($r['upload']) }}</td><td>{{ $fmt($r['entry']) }}</td><td class="{{ $r['gap'] ? 'mx-neg' : '' }}">{{ $sg($r['gap']) }}</td>
                            <td class="dy-l"><span class="mx-pill mx-tone {{ $r['status'] === 'Same' ? 'success' : ($r['status'] === 'Different' ? 'danger' : '') }}">{{ $r['status'] }}</span></td></tr>
                    @empty
                        <tr><td colspan="5" class="dy-empty">Nothing to compare yet. Both an upload and a daily entry are needed for the same day.</td></tr>
                    @endforelse
                    </tbody></table></div>
            </div>
        @endif
    @endif
</div>
@endsection
