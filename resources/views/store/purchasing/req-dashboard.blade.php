@extends('layouts.app')

@section('title', 'Requisition Summary')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $pct = fn ($n) => number_format((float) $n * 100, 1).'%';
    $raw = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
    $month = fn ($m) => \Illuminate\Support\Carbon::parse($m.'-01')->format('M-Y');
    $maxMonth = max(1, (float) $summary['monthly']->max('paid'));
@endphp
<style>
    .rqd-table { font-size: 12.5px; }
    .rqd-table th { background: #eef2f7; white-space: nowrap; }
    .rqd-table td.num, .rqd-table th.num { text-align: right; }
    .rqd-bar { height: 10px; background: #2563eb; border-radius: 3px; min-width: 2px; }
    .rqd-scroll { max-height: 420px; overflow: auto; }
</style>
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'General Stock Purchasing', 'url' => route('store.purchasing.queue')], ['label' => 'Requisition Tracker', 'url' => route('store.purchasing.tracker.index')], ['label' => 'Summary']]" />

    <x-page-header icon="bar-chart-line" eyebrow="Supply Chain General" title="Requisition Summary"
                   copy="Spending, status, suppliers and ABC analysis from the Requisition Tracker." />

    <x-card body-class="p-3" class="mb-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="dm">Month</label>
                <select id="dm" name="month" class="form-select form-select-sm"><option value="">All months</option>@foreach($options['months'] as $m)<option value="{{ $m }}" @selected(($filters['month'] ?? '') === $m)>{{ $month($m) }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1" for="dd">Department</label>
                <select id="dd" name="department" class="form-select form-select-sm"><option value="">All</option>@foreach($options['departments'] as $d)<option value="{{ $d }}" @selected(($filters['department'] ?? '') === $d)>{{ $d }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small mb-1" for="dc">Category</label>
                <select id="dc" name="category" class="form-select form-select-sm"><option value="">All</option>@foreach($options['categories'] as $c)<option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-md-4 d-flex gap-2">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                @if($filters)<a href="{{ route('store.purchasing.tracker.dashboard') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
                <a href="{{ route('store.purchasing.tracker.index', $filters) }}" class="btn btn-outline-secondary btn-sm ms-auto"><i class="bi bi-table me-1" aria-hidden="true"></i>Back to tracker</a>
            </div>
        </form>
        <span class="acc-copy-msg d-block mt-2" data-copy-msg role="status"></span>
    </x-card>

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-2"><x-stat-card icon="list-ul" tone="primary" label="Requisition lines" :value="$summary['lines']" /></div>
        <div class="col-6 col-xl-2"><x-stat-card icon="cash-stack" tone="primary" label="Required amount" :value="$money($summary['required'])" /></div>
        <div class="col-6 col-xl-2"><x-stat-card icon="check2-circle" tone="success" label="Amount paid" :value="$money($summary['paid'])" /></div>
        <div class="col-6 col-xl-2"><x-stat-card icon="percent" tone="info" label="Completion rate" :value="$pct($summary['completion_rate'])" /></div>
        <div class="col-6 col-xl-2"><x-stat-card icon="clock-history" tone="warning" label="Avg days to complete" :value="$summary['avg_days'] ?? '-'" /></div>
        <div class="col-6 col-xl-2"><x-stat-card icon="arrow-left-right" tone="secondary" label="Paid vs required" :value="$summary['variance'] === null ? '-' : $pct($summary['variance'])" /></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-4">
            <x-card title="Order status" body-class="p-3">
                <table class="table table-sm rqd-table mb-0" id="tStatus">
                    <thead><tr><th>Status</th><th class="num">Lines</th><th class="num">Share</th></tr></thead>
                    <tbody>
                    @foreach($summary['statuses'] as $name => $count)
                        <tr><td>{{ $name }}</td><td class="num">{{ $count }}</td><td class="num">{{ $summary['lines'] ? $pct($count / $summary['lines']) : '-' }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#tStatus" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="Payment type" body-class="p-3">
                <table class="table table-sm rqd-table mb-0" id="tType">
                    <thead><tr><th>Type</th><th class="num">Amount</th><th class="num">Share</th></tr></thead>
                    <tbody>
                    @forelse($summary['types'] as $t)
                        <tr><td>{{ $t['name'] }}</td><td class="num" data-copy="{{ $raw($t['paid']) }}">{{ $money($t['paid']) }}</td><td class="num">{{ $pct($t['share']) }}</td></tr>
                    @empty
                        <tr><td colspan="3" class="text-muted">No payments yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#tType" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
            </x-card>
        </div>
        <div class="col-lg-4">
            <x-card title="Watch list" body-class="p-3">
                <table class="table table-sm rqd-table mb-0">
                    <tbody>
                        <tr><td>Pending lines</td><td class="num fw-semibold">{{ $summary['pending_count'] }}</td></tr>
                        <tr><td>Pending value (required)</td><td class="num fw-semibold">{{ $money($summary['pending_value']) }}</td></tr>
                        <tr><td>High value lines (over {{ number_format($highValue) }})</td><td class="num fw-semibold">{{ $summary['high_count'] }}</td></tr>
                        <tr><td>High value spend</td><td class="num fw-semibold">{{ $money($summary['high_value']) }}</td></tr>
                        <tr><td>Amount adjusted</td><td class="num fw-semibold">{{ $money($summary['adjusted']) }}</td></tr>
                        @foreach(['factory_ho' => 'Factory : HO', 'monthly_extra' => 'Monthly : Extra'] as $k => $label)
                            @if(count($summary[$k]) && ! (count($summary[$k]) === 1 && array_key_exists('Not set', $summary[$k])))
                                <tr><td>{{ $label }}</td><td class="num">{{ collect($summary[$k])->reject(fn ($v, $n) => $n === 'Not set')->implode(' : ') }}</td></tr>
                            @endif
                        @endforeach
                    </tbody>
                </table>
            </x-card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach([['Category-wise spending', 'categories', 'tCat'], ['Department-wise spending', 'departments', 'tDept']] as [$title, $key, $id])
        <div class="col-lg-6">
            <x-card :title="$title" body-class="p-3">
                <div class="rqd-scroll">
                <table class="table table-sm rqd-table mb-0" id="{{ $id }}">
                    <thead><tr><th>Name</th><th class="num">Lines</th><th class="num">Required</th><th class="num">Paid</th><th class="num">Share</th></tr></thead>
                    <tbody>
                    @foreach($summary[$key] as $c)
                        <tr><td>{{ $c['name'] }}</td><td class="num">{{ $c['lines'] }}</td><td class="num" data-copy="{{ $raw($c['required']) }}">{{ $money($c['required']) }}</td><td class="num" data-copy="{{ $raw($c['paid']) }}">{{ $money($c['paid']) }}</td><td class="num">{{ $pct($c['share']) }}</td></tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#{{ $id }}" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
            </x-card>
        </div>
        @endforeach
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-6">
            <x-card title="Monthly trend" body-class="p-3">
                <table class="table table-sm rqd-table mb-0" id="tMonth">
                    <thead><tr><th>Month</th><th class="num">Lines</th><th class="num">Required</th><th class="num">Paid</th><th style="width:30%"></th></tr></thead>
                    <tbody>
                    @foreach($summary['monthly'] as $m)
                        <tr><td data-copy="{{ $month($m['month']) }}">{{ $month($m['month']) }}</td><td class="num">{{ $m['lines'] }}</td><td class="num" data-copy="{{ $raw($m['required']) }}">{{ $money($m['required']) }}</td><td class="num" data-copy="{{ $raw($m['paid']) }}">{{ $money($m['paid']) }}</td><td class="no-copy"><div class="rqd-bar" style="width:{{ round($m['paid'] / $maxMonth * 100) }}%"></div></td></tr>
                    @endforeach
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#tMonth" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
            </x-card>
        </div>
        <div class="col-lg-6">
            <x-card title="Top 10 suppliers (by amount paid)" body-class="p-3">
                <table class="table table-sm rqd-table mb-0" id="tSup">
                    <thead><tr><th>#</th><th>Supplier</th><th class="num">Lines</th><th class="num">Paid</th><th class="num">Share</th></tr></thead>
                    <tbody>
                    @forelse($summary['suppliers'] as $i => $s)
                        <tr><td>{{ $i + 1 }}</td><td>{{ $s['name'] }}</td><td class="num">{{ $s['lines'] }}</td><td class="num" data-copy="{{ $raw($s['paid']) }}">{{ $money($s['paid']) }}</td><td class="num">{{ $pct($s['share']) }}</td></tr>
                    @empty
                        <tr><td colspan="5" class="text-muted">No payments yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#tSup" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
            </x-card>
        </div>
    </div>

    <x-card title="ABC analysis (by amount paid)" body-class="p-3">
        <div class="row g-3 mb-2">
            @foreach($summary['abc']['classes'] as $c => $info)
                <div class="col-4 col-md-2">
                    <div class="border rounded-3 px-3 py-2 bg-body-tertiary">
                        <div class="small text-muted">Class {{ $c }} ({{ ['A' => 'first 70%', 'B' => 'next 20%', 'C' => 'last 10%'][$c] }})</div>
                        <div class="fw-bold">{{ $info['items'] }} items</div>
                        <div class="small">{{ $money($info['paid']) }} · {{ $pct($info['share']) }}</div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="rqd-scroll">
        <table class="table table-sm rqd-table mb-0" id="tAbc">
            <thead><tr><th>Rank</th><th>Item</th><th class="num">Lines</th><th class="num">Paid</th><th class="num">Cumulative</th><th>Class</th></tr></thead>
            <tbody>
            @forelse($summary['abc']['items'] as $i => $it)
                <tr><td>{{ $i + 1 }}</td><td>{{ $it['item'] }}</td><td class="num">{{ $it['lines'] }}</td><td class="num" data-copy="{{ $raw($it['paid']) }}">{{ $money($it['paid']) }}</td><td class="num">{{ $pct($it['cumulative']) }}</td><td>{{ $it['class'] }}</td></tr>
            @empty
                <tr><td colspan="6" class="text-muted">No payments yet.</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <button type="button" class="btn btn-outline-primary btn-sm mt-2" data-copy-table="#tAbc" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy</button>
    </x-card>
</div>
@include('account._copy-tools')
@endsection
