@extends('layouts.app')

@section('title', 'Production Reports')

@section('styles')
<style>
    .prd-card { border:1px solid #e3e8f4; border-radius:12px; background:#fff; padding:14px 16px; height:100%; }
    .prd-card .l { font-size:12px; color:#5d6a89; text-transform:uppercase; letter-spacing:.04em; }
    .prd-card .n { font-size:24px; font-weight:700; color:#0f1b4d; line-height:1.15; }
    .prd-card .s { font-size:12.5px; color:#4b5778; }
    .prd-bars { display:flex; align-items:flex-end; gap:8px; height:170px; overflow-x:auto; padding-bottom:4px; }
    .prd-bar { flex:1 0 44px; display:flex; flex-direction:column; align-items:center; gap:4px; }
    .prd-bar .pair { display:flex; align-items:flex-end; gap:3px; height:150px; }
    .prd-bar .pair i { display:block; width:15px; }
    .prd-plan { background:#b8c7db; } .prd-out { background:#1f4e79; }
    .prd-bar .d { font-size:11px; color:#5d6a89; }
    .prd-neg { color:#b42318; font-weight:600; } .prd-pos { color:#0b6b4a; font-weight:600; }
    table.prd-t th { font-size:12px; text-transform:uppercase; letter-spacing:.03em; color:#4b5778; white-space:nowrap; }
    table.prd-t td { font-variant-numeric:tabular-nums; }
</style>
@endsection

@php
    $k = $d['kpi'];
    $status = fn ($pct) => $pct === null ? ['—', 'secondary'] : ($pct >= 95 ? ['On track', 'success'] : ($pct >= 85 ? ['Watch', 'warning'] : ['Behind', 'danger']));
    $fmt = fn ($v) => $v === null ? '—' : number_format($v);
    $qs = fn (array $extra = []) => array_merge(['month' => $d['month'], 'source' => $d['source']], $extra);
    $max = max(1, (int) $d['daily']->max(fn ($r) => max($r['dpr_plan'], $r['output'])));
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="graph-up-arrow" eyebrow="Production" title="Production Reports"
                   copy="Line plan against actual sewing output, zero-output lines, style changes and efficiency.">
        <x-slot:actions>
            @can('production_reports.mail.send')
                <form method="POST" action="{{ route('production_reports.mail.send') }}" class="d-inline" onsubmit="return confirm('Send the daily summary mail to all assigned users now?')">@csrf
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

    <form method="GET" class="d-flex flex-wrap align-items-end gap-3 mb-3">
        <div><x-month-picker :value="$d['month']" :all="false" /></div>
        <div>
            <label for="prdSource" class="form-label small mb-1">Data source</label>
            <select id="prdSource" name="source" class="form-select" style="min-height:42px">
                @foreach($sources as $key => $label)<option value="{{ $key }}" @selected($d['source'] === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
        <button class="btn btn-primary" style="min-height:42px"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
        <span class="small text-muted ms-auto">{{ $d['month_label'] }} · {{ $d['counts']['upload'] }} upload row(s), {{ $d['counts']['entry'] }} entry row(s)</span>
    </form>

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5">
            <div class="fs-5 fw-semibold mb-1">No production data for {{ $d['month_label'] }}</div>
            <p class="text-muted mb-3">Upload your Line Plan and DPR Excel files, or start the daily entry. Then this page fills in by itself.</p>
            @if($canUpload)<a href="{{ route('production_reports.upload') }}" class="btn btn-primary me-2"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>@endif
            @if($canEntry)<a href="{{ route('production_reports.entry') }}" class="btn btn-outline-secondary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Open Daily Entry</a>@endif
        </div></div>
    @else
        <ul class="nav nav-tabs mb-3">
            @foreach(['summary' => 'Summary', 'daily' => 'Daily details', 'lines' => 'Line details'] + ($d['compare'] !== null ? ['compare' => 'Upload vs entry'] : []) as $key => $label)
                <li class="nav-item"><a class="nav-link {{ $view === $key ? 'active' : '' }}" href="{{ route('production_reports.index', $qs(['view' => $key])) }}">{{ $label }}</a></li>
            @endforeach
        </ul>

        @if($view === 'summary')
            @php [$st, $tone] = $status($k['pct']); @endphp
            <div class="row g-3 mb-3">
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Sewing output</div><div class="n">{{ $fmt($k['output']) }}</div>
                    <div class="s">Plan {{ $fmt($k['plan']) }} · <b>{{ $k['pct'] ?? '—' }}%</b> <span class="badge text-bg-{{ $tone }}">{{ $st }}</span></div></div></div>
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Short against plan</div><div class="n {{ $k['short'] > 0 ? 'prd-neg' : 'prd-pos' }}">{{ $k['short'] > 0 ? '−' : '+' }}{{ number_format(abs($k['short'])) }}</div>
                    <div class="s">{{ $k['days'] }} day(s) · avg {{ $fmt($k['avg_daily']) }} pcs a day</div></div></div>
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Zero-output line days</div><div class="n">{{ $k['zero_days'] }}</div>
                    <div class="s">Had a plan but made nothing: <b>{{ $k['planned_zero'] }}</b></div></div></div>
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Style changes</div><div class="n">{{ $k['style_changes'] }}</div>
                    <div class="s">{{ $k['lines'] ? number_format($k['style_changes'] / $k['lines'], 1) : 0 }} per line</div></div></div>
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Average output</div><div class="n">{{ $fmt($k['avg_output']) }}</div>
                    <div class="s">Per running line, per day</div></div></div>
                <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Efficiency</div><div class="n">{{ $k['eff'] === null ? '—' : $k['eff'].'%' }}</div>
                    <div class="s">Earned minutes ÷ allocated minutes</div></div></div>
            </div>

            <div class="row g-3">
                <div class="col-lg-8"><div class="card h-100"><div class="card-body">
                    <h2 class="h6 mb-1">Daily plan vs actual</h2>
                    <div class="small text-muted mb-3">Light bar is the DPR plan, dark bar is the actual output (pcs)</div>
                    <div class="prd-bars">
                        @foreach($d['daily'] as $r)
                            <div class="prd-bar"><div class="pair">
                                <i class="prd-plan" style="height:{{ round($r['dpr_plan'] / $max * 150) }}px" title="Plan {{ number_format($r['dpr_plan']) }}"></i>
                                <i class="prd-out" style="height:{{ round($r['output'] / $max * 150) }}px" title="Output {{ number_format($r['output']) }}"></i>
                            </div><div class="d">{{ \Illuminate\Support\Carbon::parse($r['date'])->format('d M') }}</div></div>
                        @endforeach
                    </div>
                </div></div></div>
                <div class="col-lg-4"><div class="card h-100"><div class="card-body">
                    <h2 class="h6 mb-2">Needs attention</h2>
                    <ul class="small ps-3 mb-0">
                        @forelse($d['flags'] as $flag)<li class="mb-1">{{ $flag }}</li>@empty<li>No plan mismatch found.</li>@endforelse
                        @foreach($d['lines']->where('attention', true)->sortBy('pct')->take(5) as $l)
                            <li class="mb-1">Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}: {{ $l['pct'] === null ? 'no plan' : $l['pct'].'% of plan' }}, {{ $l['zero'] }} zero-output day(s), {{ $l['changes'] }} style change(s).</li>
                        @endforeach
                    </ul>
                </div></div></div>
            </div>

        @elseif($view === 'daily')
            <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 prd-t">
                <thead><tr><th>Date</th><th class="text-end">Line plan</th><th class="text-end">DPR plan</th><th class="text-end">Output</th><th class="text-end">Variance</th><th class="text-end">Achieved</th><th class="text-end">Zero lines</th><th class="text-end">Running lines</th><th class="text-end">Efficiency</th></tr></thead>
                <tbody>
                @foreach($d['daily'] as $r)
                    @php [$st, $tone] = $status($r['pct']); @endphp
                    <tr>
                        <td>{{ $r['label'] }}</td>
                        <td class="text-end">{{ $r['line_plan'] === null ? 'No plan' : number_format($r['line_plan']) }}</td>
                        <td class="text-end">{{ number_format($r['dpr_plan']) }}</td>
                        <td class="text-end fw-semibold">{{ number_format($r['output']) }}</td>
                        <td class="text-end {{ $r['variance'] < 0 ? 'prd-neg' : 'prd-pos' }}">{{ $r['variance'] > 0 ? '+' : ($r['variance'] < 0 ? '−' : '') }}{{ number_format(abs($r['variance'])) }}</td>
                        <td class="text-end">{{ $r['pct'] ?? '—' }}% <span class="badge text-bg-{{ $tone }}">{{ $st }}</span></td>
                        <td class="text-end">{{ $r['zero'] }}</td><td class="text-end">{{ $r['running'] }}</td>
                        <td class="text-end">{{ $r['eff'] === null ? '—' : $r['eff'].'%' }}</td>
                    </tr>
                @endforeach
                <tr class="table-light fw-semibold"><td>Total</td><td></td><td class="text-end">{{ number_format($k['plan']) }}</td><td class="text-end">{{ number_format($k['output']) }}</td>
                    <td class="text-end {{ $k['short'] > 0 ? 'prd-neg' : 'prd-pos' }}">{{ $k['short'] > 0 ? '−' : '+' }}{{ number_format(abs($k['short'])) }}</td><td class="text-end">{{ $k['pct'] ?? '—' }}%</td><td class="text-end">{{ $k['zero_days'] }}</td><td></td><td class="text-end">{{ $k['eff'] === null ? '—' : $k['eff'].'%' }}</td></tr>
                </tbody></table></div></div>

        @elseif($view === 'lines')
            <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0 prd-t">
                <thead><tr><th>Line</th><th class="text-end">DPR plan</th><th class="text-end">Output</th><th class="text-end">Achieved</th><th class="text-end">Running days</th><th class="text-end">Zero-output days</th><th class="text-end">Planned, zero</th><th class="text-end">Style changes</th><th class="text-end">Avg output</th><th class="text-end">Efficiency</th><th>Status</th></tr></thead>
                <tbody>
                @foreach($d['lines'] as $l)
                    <tr>
                        <td class="fw-semibold">Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}</td>
                        <td class="text-end">{{ number_format($l['plan']) }}</td><td class="text-end">{{ number_format($l['output']) }}</td>
                        <td class="text-end">{{ $l['pct'] ?? '—' }}{{ $l['pct'] === null ? '' : '%' }}</td>
                        <td class="text-end">{{ $l['run'] }}</td><td class="text-end {{ $l['zero'] >= 5 ? 'prd-neg' : '' }}">{{ $l['zero'] }}</td>
                        <td class="text-end">{{ $l['planned_zero'] }}</td><td class="text-end">{{ $l['changes'] }}</td>
                        <td class="text-end">{{ number_format($l['avg']) }}</td><td class="text-end">{{ $l['eff'] === null ? '—' : $l['eff'].'%' }}</td>
                        <td>@if($l['attention'])<span class="badge text-bg-warning">Review</span>@else<span class="badge text-bg-success">OK</span>@endif</td>
                    </tr>
                @endforeach
                </tbody></table></div></div>
            <p class="small text-muted mt-2 mb-0">Review = 5 or more zero-output days, 2 or more style changes, or under 85% of plan. Zero-output day = the line has a DPR row with output 0. Style change = the line runs a different style from its previous day.</p>

        @elseif($view === 'compare' && $d['compare'] !== null)
            <div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
                <thead><tr><th>Date</th><th class="text-end">Excel upload output</th><th class="text-end">Daily entry output</th><th class="text-end">Difference</th><th>Result</th></tr></thead>
                <tbody>
                @forelse($d['compare'] as $r)
                    <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $fmt($r['upload']) }}</td><td class="text-end">{{ $fmt($r['entry']) }}</td>
                        <td class="text-end {{ ($r['gap'] ?? 0) !== 0 ? 'prd-neg' : '' }}">{{ $r['gap'] === null ? '—' : ($r['gap'] > 0 ? '+' : '').number_format($r['gap']) }}</td>
                        <td><span class="badge text-bg-{{ $r['status'] === 'Same' ? 'success' : ($r['status'] === 'Different' ? 'danger' : 'secondary') }}">{{ $r['status'] }}</span></td></tr>
                @empty
                    <tr><td colspan="5" class="text-center text-muted py-4">Nothing to compare yet. Both an upload and a daily entry are needed for the same day.</td></tr>
                @endforelse
                </tbody></table></div></div>
        @endif
    @endif
</div>
@endsection
