@extends('layouts.app')

@section('title', 'DHU Quality')

@section('styles')
@include('production-reports._styles')
@endsection

@php $k = $d['kpi']; $tone = fn ($v) => $v === null ? 'secondary' : ($v <= $d['target'] ? 'success' : ($v <= $d['target'] * 1.5 ? 'warning' : 'danger')); @endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="shield-check" eyebrow="Production" title="DHU Quality" copy="Defects found per 100 pieces checked. The factory goal is below {{ $d['target'] }}%.">
        <x-slot:actions>
            @if($canEntry)<a href="{{ route('production_reports.dhu.entry') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-pencil-square" aria-hidden="true"></i>Daily DHU Entry</a>@endif
            @if($canUpload)<a href="{{ route('production_reports.upload') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-upload" aria-hidden="true"></i>Upload Excel</a>@endif
        </x-slot:actions>
    </x-page-header>
    <x-flash />
    @include('production-reports._nav')

    <form method="GET" class="d-flex align-items-end gap-3 mb-3"><x-month-picker :value="$d['month']" :all="false" /><button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button></form>

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5"><div class="fs-5 fw-semibold mb-1">No DHU data for {{ $d['month_label'] }}</div><p class="text-muted mb-0">Upload the Daily Sewing DHU report or use Daily DHU Entry.</p></div></div>
    @else
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">DHU</div><div class="n">{{ $k['dhu'] }}%</div><div class="s">Goal below {{ $d['target'] }}% <span class="badge text-bg-{{ $tone($k['dhu']) }}">{{ $k['dhu'] <= $d['target'] ? 'Within goal' : 'Above goal' }}</span></div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Right first time</div><div class="n">{{ $k['rft'] }}%</div><div class="s">100% minus DHU</div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Checked / defects</div><div class="n">{{ number_format($k['check']) }}</div><div class="s">{{ number_format($k['defects']) }} defects found</div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Days above goal</div><div class="n">{{ $k['days_over'] }} <span class="fs-6 text-muted">of {{ $k['days'] }}</span></div><div class="s">@if($k['worst_day'])Worst: {{ $k['worst_day']['label'] }} ({{ $k['worst_day']['dhu'] }}%)@endif</div></div></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="col-lg-7"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-3">Daily DHU</h2>
                <div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
                    <thead><tr><th>Date</th><th class="text-end">Checked</th><th class="text-end">Defects</th><th class="text-end">DHU</th><th style="width:30%">Against goal</th></tr></thead>
                    <tbody>@foreach($d['daily'] as $r)
                        <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ number_format($r['check']) }}</td><td class="text-end">{{ number_format($r['defects']) }}</td>
                            <td class="text-end"><span class="badge text-bg-{{ $tone($r['dhu']) }}">{{ $r['dhu'] ?? '—' }}%</span></td>
                            <td><div class="prd-hbar"><i style="width:{{ min(100, ($r['dhu'] ?? 0) / ($d['target'] * 2) * 100) }}%; background:{{ ($r['dhu'] ?? 0) > $d['target'] ? '#b42318' : '#1f4e79' }}"></i></div></td></tr>
                    @endforeach</tbody></table></div>
            </div></div></div>
            <div class="col-lg-5"><div class="card h-100"><div class="card-body">
                <h2 class="h6 mb-3">Top defects</h2>
                @foreach($d['top_defects'] as $t)
                    <div class="mb-2"><div class="d-flex justify-content-between small"><span>{{ $t['name'] }}</span><span>{{ number_format($t['count']) }} · {{ $t['share'] }}%</span></div><div class="prd-hbar"><i style="width:{{ $t['share'] }}%"></i></div></div>
                @endforeach
                <h2 class="h6 mt-4 mb-2">Lines to follow up</h2>
                <ul class="small ps-3 mb-0">@forelse($d['worst_lines'] as $l)<li>Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}: {{ $l['dhu'] }}% DHU ({{ number_format($l['defects']) }} defects in {{ number_format($l['check']) }} checked)</li>@empty<li>None.</li>@endforelse</ul>
            </div></div></div>
        </div>

        <div class="card"><div class="card-body"><h2 class="h6 mb-3">Line-wise DHU for the month</h2>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
                <thead><tr><th>Line</th><th class="text-end">Days checked</th><th class="text-end">Checked</th><th class="text-end">Defects</th><th class="text-end">DHU</th></tr></thead>
                <tbody>@foreach($d['lines'] as $l)<tr><td>Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}</td><td class="text-end">{{ $l['days'] }}</td><td class="text-end">{{ number_format($l['check']) }}</td><td class="text-end">{{ number_format($l['defects']) }}</td><td class="text-end"><span class="badge text-bg-{{ $tone($l['dhu']) }}">{{ $l['dhu'] ?? '—' }}%</span></td></tr>@endforeach</tbody></table></div>
        </div></div>
    @endif
</div>
@endsection
