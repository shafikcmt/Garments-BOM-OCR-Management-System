@extends('layouts.app')

@section('title', 'Requisition Summary')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $pct = fn ($n) => number_format((float) $n * 100, 1).'%';
    $raw = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
    $month = fn ($m) => \Illuminate\Support\Carbon::parse($m.'-01')->format('M-Y');

    $top = fn ($rows, $n = 8) => collect($rows)->sortByDesc('required')->take($n)->values();
    $chart = [
        'statuses' => collect($summary['statuses'])->map(fn ($v, $k) => ['name' => $k, 'value' => (int) $v])->values()->all(),
        'types' => collect($summary['types'])->map(fn ($t) => ['name' => $t['name'], 'paid' => (float) $t['paid']])->values()->all(),
        'categories' => $top($summary['categories'])->map(fn ($c) => ['name' => $c['name'], 'required' => (float) $c['required'], 'paid' => (float) $c['paid']])->all(),
        'departments' => $top($summary['departments'])->map(fn ($c) => ['name' => $c['name'], 'required' => (float) $c['required'], 'paid' => (float) $c['paid']])->all(),
        'months' => collect($summary['monthly'])->map(fn ($m) => ['label' => $month($m['month']), 'required' => (float) $m['required'], 'paid' => (float) $m['paid']])->values()->all(),
    ];
    $statusDot = ['Done' => 'success', 'Pending' => 'warning', 'Hold' => 'primary', 'Suspended' => 'danger'];
    $maxSupplier = max(1, (float) collect($summary['suppliers'])->max('paid'));
    $abcTone = ['A' => 'danger', 'B' => 'warning', 'C' => 'success'];
@endphp
<style>
    .rq-scope .rq-card-title { font-size: .95rem; font-weight: 700; color: var(--bs-emphasis-color); margin: 0; }
    .rq-scope .rq-card-sub { font-size: .75rem; color: var(--bs-secondary-color); }
    .rq-scope [class*="col-"] { min-width: 0; }
    .rq-scope .rq-chart { position: relative; width: 100%; min-width: 0; overflow: hidden; }
    .rq-scope .rq-list { list-style: none; margin: 0; padding: 0; }
    .rq-scope .rq-list li { display: flex; align-items: center; justify-content: space-between; gap: .75rem; padding: .6rem 0; border-bottom: 1px solid var(--bs-border-color-translucent); font-size: .85rem; }
    .rq-scope .rq-list li:last-child { border-bottom: 0; }
    .rq-scope .rq-list .rq-ico { width: 30px; height: 30px; border-radius: 8px; display: inline-flex; align-items: center; justify-content: center; flex: 0 0 auto; }
    .rq-scope .rq-rank { display: grid; grid-template-columns: 22px 1fr auto; gap: .25rem .75rem; align-items: center; padding: .55rem 0; border-bottom: 1px solid var(--bs-border-color-translucent); font-size: .85rem; }
    .rq-scope .rq-rank:last-child { border-bottom: 0; }
    .rq-scope .rq-meter { grid-column: 2 / 4; height: 6px; border-radius: 99px; background: var(--bs-tertiary-bg); overflow: hidden; }
    .rq-scope .rq-meter > span { display: block; height: 100%; border-radius: 99px; background: linear-gradient(90deg, #3b82f6, #10b981); }
    .rq-scope .rq-table { font-size: 12.5px; }
    .rq-scope .rq-scroll { max-height: 380px; overflow: auto; }
    .rq-scope .rq-empty { display: flex; flex-direction: column; align-items: center; justify-content: center; gap: .35rem; min-height: 200px; color: var(--bs-secondary-color); text-align: center; font-size: .85rem; }
    .rq-scope .rq-empty .bi { font-size: 1.8rem; opacity: .5; }
    .rq-scope .rq-abc { display: flex; height: 12px; border-radius: 99px; overflow: hidden; background: var(--bs-tertiary-bg); }
    .rq-scope .rq-toggle { font-size: .78rem; font-weight: 600; text-decoration: none; }
</style>
<div class="container-fluid gx-stock-scope rq-scope">
    <x-breadcrumb :items="[['label' => 'General Stock Purchasing', 'url' => route('store.purchasing.queue')], ['label' => 'Requisition Tracker', 'url' => route('store.purchasing.tracker.index')], ['label' => 'Summary']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="bar-chart-line" eyebrow="Supply Chain General" title="Requisition Summary"
                   copy="Spending, status, suppliers and ABC analysis from the Requisition Tracker.">
        <x-slot:actions>
            <a href="{{ route('store.purchasing.tracker.index', $filters) }}" class="btn btn-outline-secondary"><i class="bi bi-table me-1" aria-hidden="true"></i>Back to tracker</a>
        </x-slot:actions>
    </x-page-header>

    <x-card body-class="p-3" class="mb-4">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label small mb-1" for="dm">Month</label>
                <select id="dm" name="month" class="form-select"><option value="">All months</option>@foreach($options['months'] as $m)<option value="{{ $m }}" @selected(($filters['month'] ?? '') === $m)>{{ $month($m) }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label small mb-1" for="dd">Department</label>
                <select id="dd" name="department" class="form-select"><option value="">All departments</option>@foreach($options['departments'] as $d)<option value="{{ $d }}" @selected(($filters['department'] ?? '') === $d)>{{ $d }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-sm-4 col-lg-3">
                <label class="form-label small mb-1" for="dc">Category</label>
                <select id="dc" name="category" class="form-select"><option value="">All categories</option>@foreach($options['categories'] as $c)<option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>
            </div>
            <div class="col-12 col-lg-3 d-flex gap-2">
                <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                @if($filters)<a href="{{ route('store.purchasing.tracker.dashboard') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
            </div>
        </form>
    </x-card>

    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-4"><x-stat-card icon="list-ul" tone="primary" label="Requisition lines" :value="number_format($summary['lines'])" /></div>
        <div class="col-6 col-lg-4"><x-stat-card icon="cash-stack" tone="primary" label="Required amount" :value="$money($summary['required'])" /></div>
        <div class="col-6 col-lg-4"><x-stat-card icon="check2-circle" tone="success" label="Amount paid" :value="$money($summary['paid'])" /></div>
        <div class="col-6 col-lg-4"><x-stat-card icon="percent" tone="info" label="Completion rate" :value="$pct($summary['completion_rate'])" /></div>
        <div class="col-6 col-lg-4"><x-stat-card icon="clock-history" tone="warning" label="Avg days to complete" :value="$summary['avg_days'] ?? '-'" /></div>
        <div class="col-6 col-lg-4"><x-stat-card icon="arrow-left-right" tone="secondary" label="Paid vs required" :value="$summary['variance'] === null ? '-' : $pct($summary['variance'])" /></div>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6 col-xl-4">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">Order status</h5>
                <div class="rq-card-sub mb-2">Share of requisition lines</div>
                @if($summary['lines'])
                    <div class="rq-chart" style="height:220px;"><canvas id="rqStatusChart" aria-label="Order status chart" role="img"></canvas></div>
                @else
                    <div class="rq-empty"><i class="bi bi-inbox" aria-hidden="true"></i>No requisition lines.</div>
                @endif
                <a class="rq-toggle d-inline-block mt-2" data-bs-toggle="collapse" href="#rqStatusTable" role="button" aria-expanded="false"><i class="bi bi-table me-1" aria-hidden="true"></i>Show table</a>
                <div class="collapse" id="rqStatusTable">
                    <table class="table gx-stock-table rq-table mb-0 mt-2" id="tStatus">
                        <thead><tr><th>Status</th><th class="text-end">Lines</th><th class="text-end">Share</th></tr></thead>
                        <tbody>
                        @foreach($summary['statuses'] as $name => $count)
                            <tr><td>{{ $name }}</td><td class="text-end">{{ $count }}</td><td class="text-end">{{ $summary['lines'] ? $pct($count / $summary['lines']) : '-' }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
        <div class="col-md-6 col-xl-4">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">Payment type</h5>
                <div class="rq-card-sub mb-2">Amount paid, by how it was paid</div>
                @if(count($summary['types']))
                    <div class="rq-chart" style="height:220px;"><canvas id="rqTypeChart" aria-label="Payment type chart" role="img"></canvas></div>
                    <a class="rq-toggle d-inline-block mt-2" data-bs-toggle="collapse" href="#rqTypeTable" role="button" aria-expanded="false"><i class="bi bi-table me-1" aria-hidden="true"></i>Show table</a>
                    <div class="collapse" id="rqTypeTable">
                        <table class="table gx-stock-table rq-table mb-0 mt-2" id="tType">
                            <thead><tr><th>Type</th><th class="text-end">Amount</th><th class="text-end">Share</th></tr></thead>
                            <tbody>
                            @foreach($summary['types'] as $t)
                                <tr><td>{{ $t['name'] }}</td><td class="text-end" data-copy="{{ $raw($t['paid']) }}">{{ $money($t['paid']) }}</td><td class="text-end">{{ $pct($t['share']) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="rq-empty"><i class="bi bi-wallet2" aria-hidden="true"></i>No payments yet.<span class="small">Payments recorded on the tracker show here.</span></div>
                @endif
            </x-card>
        </div>
        <div class="col-xl-4">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">Watch list</h5>
                <div class="rq-card-sub mb-1">What needs attention</div>
                <ul class="rq-list">
                    <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-warning-subtle text-warning-emphasis"><i class="bi bi-hourglass-split" aria-hidden="true"></i></span>Pending lines</span><strong>{{ number_format($summary['pending_count']) }}</strong></li>
                    <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-warning-subtle text-warning-emphasis"><i class="bi bi-cash-coin" aria-hidden="true"></i></span>Pending value (required)</span><strong>{{ $money($summary['pending_value']) }}</strong></li>
                    <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-danger-subtle text-danger"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i></span>High value lines (over {{ number_format($highValue) }})</span><strong>{{ number_format($summary['high_count']) }}</strong></li>
                    <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-danger-subtle text-danger"><i class="bi bi-graph-up-arrow" aria-hidden="true"></i></span>High value spend</span><strong>{{ $money($summary['high_value']) }}</strong></li>
                    <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-info-subtle text-info-emphasis"><i class="bi bi-sliders" aria-hidden="true"></i></span>Amount adjusted</span><strong>{{ $money($summary['adjusted']) }}</strong></li>
                    @foreach(['factory_ho' => 'Factory : HO', 'monthly_extra' => 'Monthly : Extra'] as $k => $label)
                        @if(count($summary[$k]) && ! (count($summary[$k]) === 1 && array_key_exists('Not set', $summary[$k])))
                            <li><span class="d-flex align-items-center gap-2"><span class="rq-ico bg-secondary-subtle text-secondary"><i class="bi bi-diagram-2" aria-hidden="true"></i></span>{{ $label }}</span><strong>{{ collect($summary[$k])->reject(fn ($v, $n) => $n === 'Not set')->implode(' : ') }}</strong></li>
                        @endif
                    @endforeach
                </ul>
            </x-card>
        </div>
    </div>

    <div class="row g-3 mb-4">
        @foreach([['Category-wise spending', 'categories', 'tCat', 'rqCategoryChart'], ['Department-wise spending', 'departments', 'tDept', 'rqDepartmentChart']] as [$title, $key, $id, $canvas])
        <div class="col-xl-6">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">{{ $title }}</h5>
                <div class="rq-card-sub mb-2">Top {{ min(8, count($summary[$key])) }} by required amount &middot; required vs paid</div>
                @if(count($summary[$key]))
                    <div class="rq-chart" style="height:{{ max(220, min(8, count($summary[$key])) * 46 + 60) }}px;"><canvas id="{{ $canvas }}" aria-label="{{ $title }} chart" role="img"></canvas></div>
                @else
                    <div class="rq-empty"><i class="bi bi-bar-chart" aria-hidden="true"></i>Nothing to show.</div>
                @endif
                <a class="rq-toggle d-inline-block mt-2" data-bs-toggle="collapse" href="#{{ $id }}Wrap" role="button" aria-expanded="false"><i class="bi bi-table me-1" aria-hidden="true"></i>Show all {{ count($summary[$key]) }} in a table</a>
                <div class="collapse" id="{{ $id }}Wrap">
                    <div class="rq-scroll mt-2">
                        <table class="table gx-stock-table rq-table mb-0" id="{{ $id }}">
                            <thead><tr><th>Name</th><th class="text-end">Lines</th><th class="text-end">Required</th><th class="text-end">Paid</th><th class="text-end">Share</th></tr></thead>
                            <tbody>
                            @foreach($summary[$key] as $c)
                                <tr><td>{{ $c['name'] }}</td><td class="text-end">{{ $c['lines'] }}</td><td class="text-end" data-copy="{{ $raw($c['required']) }}">{{ $money($c['required']) }}</td><td class="text-end" data-copy="{{ $raw($c['paid']) }}">{{ $money($c['paid']) }}</td><td class="text-end">{{ $pct($c['share']) }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </x-card>
        </div>
        @endforeach
    </div>

    <div class="row g-3 mb-4">
        <div class="col-xl-7">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">Monthly trend</h5>
                <div class="rq-card-sub mb-2">Required vs paid, by requisition month</div>
                @if(count($summary['monthly']))
                    <div class="rq-chart" style="height:280px;"><canvas id="rqMonthChart" aria-label="Monthly trend chart" role="img"></canvas></div>
                @else
                    <div class="rq-empty"><i class="bi bi-graph-up" aria-hidden="true"></i>Nothing to show.</div>
                @endif
                <a class="rq-toggle d-inline-block mt-2" data-bs-toggle="collapse" href="#tMonthWrap" role="button" aria-expanded="false"><i class="bi bi-table me-1" aria-hidden="true"></i>Show table</a>
                <div class="collapse" id="tMonthWrap">
                    <table class="table gx-stock-table rq-table mb-0 mt-2" id="tMonth">
                        <thead><tr><th>Month</th><th class="text-end">Lines</th><th class="text-end">Required</th><th class="text-end">Paid</th></tr></thead>
                        <tbody>
                        @foreach($summary['monthly'] as $m)
                            <tr><td data-copy="{{ $month($m['month']) }}">{{ $month($m['month']) }}</td><td class="text-end">{{ $m['lines'] }}</td><td class="text-end" data-copy="{{ $raw($m['required']) }}">{{ $money($m['required']) }}</td><td class="text-end" data-copy="{{ $raw($m['paid']) }}">{{ $money($m['paid']) }}</td></tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </x-card>
        </div>
        <div class="col-xl-5">
            <x-card class="h-100" body-class="p-3">
                <h5 class="rq-card-title">Top 10 suppliers</h5>
                <div class="rq-card-sub mb-1">By amount paid</div>
                <div id="tSup">
                @forelse($summary['suppliers'] as $i => $s)
                    <div class="rq-rank">
                        <span class="text-muted small">{{ $i + 1 }}</span>
                        <span class="fw-semibold text-truncate" title="{{ $s['name'] }}">{{ $s['name'] }}</span>
                        <span class="text-end"><strong data-copy="{{ $raw($s['paid']) }}">{{ $money($s['paid']) }}</strong> <span class="text-muted small">&middot; {{ $s['lines'] }} lines &middot; {{ $pct($s['share']) }}</span></span>
                        <span class="rq-meter"><span style="width:{{ round($s['paid'] / $maxSupplier * 100) }}%"></span></span>
                    </div>
                @empty
                    <div class="rq-empty"><i class="bi bi-shop" aria-hidden="true"></i>No payments yet.<span class="small">Suppliers appear here once payments are recorded.</span></div>
                @endforelse
                </div>
            </x-card>
        </div>
    </div>

    <x-card body-class="p-3">
        <h5 class="rq-card-title">ABC analysis</h5>
        <div class="rq-card-sub mb-3">Items ranked by amount paid &middot; A is the first 70%, B the next 20%, C the last 10%</div>
        <div class="row g-3 mb-3">
            @foreach($summary['abc']['classes'] as $c => $info)
                <div class="col-12 col-md-4">
                    <div class="border rounded-3 px-3 py-2 bg-body-tertiary d-flex align-items-center gap-3">
                        <span class="rq-ico fw-bold bg-{{ $abcTone[$c] ?? 'secondary' }}-subtle text-{{ $abcTone[$c] ?? 'secondary' }}-emphasis" style="width:40px;height:40px;border-radius:10px;display:inline-flex;align-items:center;justify-content:center;font-size:1.1rem;">{{ $c }}</span>
                        <div>
                            <div class="fw-bold">{{ number_format($info['items']) }} items</div>
                            <div class="small text-muted">{{ $money($info['paid']) }} &middot; {{ $pct($info['share']) }}</div>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
        <div class="rq-scroll">
            <table class="table gx-stock-table rq-table mb-0" id="tAbc">
                <thead><tr><th>Rank</th><th>Item</th><th class="text-end">Lines</th><th class="text-end">Paid</th><th class="text-end">Cumulative</th><th>Class</th></tr></thead>
                <tbody>
                @forelse($summary['abc']['items'] as $i => $it)
                    <tr><td>{{ $i + 1 }}</td><td>{{ $it['item'] }}</td><td class="text-end">{{ $it['lines'] }}</td><td class="text-end" data-copy="{{ $raw($it['paid']) }}">{{ $money($it['paid']) }}</td><td class="text-end">{{ $pct($it['cumulative']) }}</td><td><span class="badge bg-{{ $abcTone[$it['class']] ?? 'secondary' }}-subtle text-{{ $abcTone[$it['class']] ?? 'secondary' }}-emphasis">{{ $it['class'] }}</span></td></tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted py-4">No payments yet. Items are ranked once payments are recorded.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
<script type="application/json" id="rq-chart-data">@json($chart)</script>
@vite('resources/js/req-summary.js')
@endsection
