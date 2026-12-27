@extends('layouts.app')

@section('title', 'Shipment Plan')

@php
    $k = $d['kpi'];
    $chart = \App\Support\ProductionCharts::class;
    $n = fn ($v) => number_format($v);
    $money = fn ($v) => '$'.number_format($v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    // Open = the ex-factory day has passed and it is not fully shipped. A date that is not due yet is never red.
    $state = fn ($r) => $r['late'] ? 'danger' : ($r['pct'] !== null && $r['pct'] >= 100 ? 'success' : 'secondary');
    $groups = ['danger' => 'Open', 'secondary' => 'Upcoming', 'success' => 'Shipped'];
@endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="truck" eyebrow="Production" title="Shipment Plan" copy="Style-wise ex-factory plan: how much is ordered, packed and shipped, and what is still open.">
        <x-slot:actions>@if($canUpload)<a href="{{ route('production_reports.upload', ['type' => 'shipment']) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-upload" aria-hidden="true"></i>Upload Excel</a>@endif</x-slot:actions>
    </x-page-header>
    <x-flash />
    @include('production-reports._nav')
    @include('production-reports._dashboard')
    @include('production-reports._tables')

    @include('production-reports._filters', ['route' => 'production_reports.shipment', 'filters' => ['month' => $d['month']], 'showUpTo' => false, 'showFloor' => false])

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5"><div class="fs-5 fw-semibold mb-1">No shipment data for {{ $d['month_label'] }}</div><p class="text-muted mb-0">Upload the Style Wise Shipment Plan Excel{{ $canCreate && config('production.manual_entry') ? ' or add a row below' : '' }}.</p></div></div>
    @else
        <div class="row row-cols-1 row-cols-sm-2 row-cols-xl-4 g-3 mb-3">
            <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">Shipped</div><div class="mx-v">{{ $n($k['ship']) }}</div><div class="mx-sub">of {{ $n($k['order']) }} ordered</div></div>@if($k['pct'] !== null){!! $chart::ring($k['pct'], $chart::BLUE) !!}@endif</div></div>
            <div class="col"><div class="mx-card"><div class="mx-sub">Still to ship</div><div class="mx-v">{{ $n($k['balance']) }}</div><div class="mx-sub">{{ $k['styles'] }} style line(s) · {{ $n($k['pack']) }} packed</div></div></div>
            <div class="col"><div class="mx-card mx-kv"><div><div class="mx-sub">FOB shipped</div><div class="mx-v">{{ $money($k['ship_fob']) }}</div><div class="mx-sub">of {{ $money($k['plan_fob']) }} planned</div></div>@if($k['fob_pct'] !== null){!! $chart::ring($k['fob_pct'], $chart::BLUE) !!}@endif</div></div>
            <div class="col"><div class="mx-card mx-tone {{ $k['late_dates'] ? 'danger' : 'success' }}"><div class="mx-kv"><span class="mx-sub">Dates not fully shipped</span><span class="mx-pill">{{ $k['late_dates'] ? 'Open' : 'All clear' }}</span></div><div class="mx-v">{{ $k['late_dates'] }}</div><div class="mx-sub">Ex-factory date passed, shipped less than ordered</div></div></div>
        </div>

        <div class="mx-card h-auto dy-panel mb-3" data-dy-panel>
            <div class="mx-hd dy-pad"><h2>By ex-factory date <span class="mx-sub fw-normal">· {{ $d['month_label'] }}</span></h2>@include('production-reports._seg', ['all' => 'All dates', 'total' => $d['by_date']->count(), 'counts' => $d['by_date']->countBy($state)])</div>
            <div class="dy-scroll" tabindex="0" role="region" aria-label="Shipment by ex-factory date"><table class="dy-t dy-one">
                <thead><tr><th class="dy-first">Ex-factory</th><th>Styles</th><th>Order</th><th class="dy-s">Cutting</th><th>Input</th><th>Output</th><th>Packed</th><th class="dy-s">Shipped</th><th>Balance</th><th class="dy-l">Shipped %</th><th class="dy-l">Status</th><th class="dy-s">FOB plan</th><th>FOB shipped</th></tr></thead>
                <tbody>@foreach($d['by_date'] as $r)
                    <tr data-tone="{{ $state($r) }}"><th scope="row" class="dy-first">{{ $r['label'] }}</th><td class="dy-m">{{ $r['styles'] }}</td><td>{{ $n($r['order']) }}</td>
                        <td class="dy-s dy-m">{{ $n($r['cutting']) }}</td><td class="dy-m">{{ $n($r['input']) }}</td><td class="dy-m">{{ $n($r['output']) }}</td><td class="dy-m">{{ $n($r['pack']) }}</td>
                        <td class="dy-s dy-b">{{ $n($r['ship']) }}</td><td class="{{ $r['late'] ? 'mx-neg' : '' }}">{{ $n($r['balance']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $r['pct'], 'barTone' => $state($r)])</td>
                        <td class="dy-l"><span class="mx-pill mx-tone {{ $state($r) }}">{{ $groups[$state($r)] }}</span></td><td class="dy-s">{{ $money($r['plan_fob']) }}</td><td>{{ $money($r['ship_fob']) }}</td></tr>
                @endforeach
                <tr class="dy-none" hidden><td colspan="13" class="dy-empty">No date with this status.</td></tr></tbody>
                <tfoot><tr><th scope="row" class="dy-first">Month total</th><td>{{ $k['styles'] }}</td><td>{{ $n($k['order']) }}</td><td class="dy-s">{{ $n($k['cutting']) }}</td><td>{{ $n($k['input']) }}</td><td>{{ $n($k['output']) }}</td><td>{{ $n($k['pack']) }}</td>
                    <td class="dy-s">{{ $n($k['ship']) }}</td><td>{{ $n($k['balance']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $k['pct'], 'barTone' => 'info'])</td><td></td><td class="dy-s">{{ $money($k['plan_fob']) }}</td><td>{{ $money($k['ship_fob']) }}</td></tr></tfoot>
            </table></div>
        </div>

        <div class="row g-3 mb-3">
            <div class="{{ $d['next_dates']->isNotEmpty() ? 'col-xl-7' : 'col-12' }}"><div class="mx-card dy-panel">
                <div class="mx-hd dy-pad"><h2>By buyer</h2></div>
                <div class="dy-scroll-x"><table class="dy-t">
                    <thead><tr><th class="dy-first">Buyer</th><th>Order</th><th>Packed</th><th>Shipped</th><th>Balance</th><th class="dy-l">Shipped %</th></tr></thead>
                    <tbody>@foreach($d['by_buyer'] as $r)<tr><th scope="row" class="dy-first">{{ $r['buyer'] }}</th><td>{{ $n($r['order']) }}</td><td>{{ $n($r['pack']) }}</td><td class="dy-b">{{ $n($r['ship']) }}</td><td>{{ $n($r['balance']) }}</td><td class="dy-l">@include('production-reports._bar', ['v' => $r['pct'], 'barTone' => 'info'])</td></tr>@endforeach</tbody>
                </table></div>
            </div></div>
            @if($d['next_dates']->isNotEmpty())
                <div class="col-xl-5"><div class="mx-card">
                    <div class="mx-hd"><h2>Next ex-factory dates</h2><span class="mx-sub">packed against order</span></div>
                    @foreach($d['next_dates'] as $r)
                        @php $packed = $r['order'] > 0 ? round($r['pack'] / $r['order'] * 100, 1) : null; @endphp
                        <div class="mx-item"><div class="mx-kv"><b>{{ $r['label'] }}</b><span><b>{{ $p($packed) }}</b> <span class="mx-sub">packed</span></span></div>
                            <div class="mx-track lg"><i style="width:{{ min(100, $packed ?? 0) }}%;background:{{ $chart::BLUE }}"></i></div>
                            <div class="mx-sub">{{ $n($r['pack']) }} of {{ $n($r['order']) }} pcs packed · {{ $n($r['output']) }} sewn · {{ $r['styles'] }} style(s)</div></div>
                    @endforeach
                </div></div>
            @endif
        </div>
    @endif

    @if($canCreate && config('production.manual_entry'))
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6 mb-3">Add or update a shipment row</h2>
        <form method="POST" action="{{ route('production_reports.shipment.store') }}" class="row g-2 align-items-end">@csrf
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="sDate">Ex-factory date</label><input id="sDate" type="date" name="ex_factory_date" class="form-control form-control-sm" required></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="sBuyer">Buyer</label><input id="sBuyer" name="buyer" class="form-control form-control-sm" maxlength="255"></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="sStyle">Style</label><input id="sStyle" name="style" class="form-control form-control-sm" maxlength="255" required></div>
            @foreach(['order_qty' => 'Order', 'cutting_qty' => 'Cutting', 'input_qty' => 'Input', 'output_qty' => 'Output', 'pack_qty' => 'Packed', 'ship_qty' => 'Shipped'] as $f => $label)
                <div class="col-4 col-md-1"><label class="form-label small mb-1" for="s_{{ $f }}">{{ $label }}</label><input id="s_{{ $f }}" type="number" min="0" name="{{ $f }}" class="form-control form-control-sm" {{ $f === 'order_qty' ? 'required' : '' }}></div>
            @endforeach
            <div class="col-12 col-md-auto"><button class="btn btn-primary btn-sm"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Save row</button></div>
        </form>
        @if($errors->any())<div class="text-danger small mt-2">{{ $errors->first() }}</div>@endif
    </div></div>
    @endif

    @if($rows->isNotEmpty())
    <div class="mx-card h-auto dy-panel mb-3" data-dy-panel>
        <div class="mx-hd dy-pad"><h2>Style rows <span class="mx-sub fw-normal">· {{ $rows->count() }}</span></h2><input type="search" class="form-control dy-find" data-dy-find placeholder="Find buyer or style" aria-label="Find buyer or style"></div>
        <div class="dy-scroll" tabindex="0" role="region" aria-label="Style rows table"><table class="dy-t dy-one">
            <thead><tr><th class="dy-first">Ex-factory</th><th class="dy-l">Buyer</th><th class="dy-l">Style</th><th>Order</th><th>Packed</th><th>Shipped</th><th class="dy-l">Shipped %</th><th class="dy-l">Source</th>@if($canCreate)<th class="dy-l">Action</th>@endif</tr></thead>
            <tbody>@foreach($rows as $r)<tr data-tone=""><th scope="row" class="dy-first">{{ $r->ex_factory_date->format('d M') }}</th><td class="dy-l">{{ $r->buyer ?: '—' }}</td><td class="dy-l dy-b">{{ $r->style }}</td><td>{{ $n($r->order_qty) }}</td><td>{{ $n($r->pack_qty) }}</td><td>{{ $n($r->ship_qty) }}</td>
                <td class="dy-l">@include('production-reports._bar', ['v' => $r->order_qty > 0 ? round($r->ship_qty / $r->order_qty * 100, 1) : null, 'barTone' => 'info'])</td>
                <td class="dy-l dy-m">{{ $r->source === 'upload' ? 'Excel upload' : 'Entered' }}</td>
                @if($canCreate)<td class="dy-l">@if($r->source === 'entry')<form method="POST" action="{{ route('production_reports.shipment.destroy', $r) }}" data-confirm-message="Remove this shipment row?">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>@else<span class="dy-m">Replace by upload</span>@endif</td>@endif</tr>@endforeach
            <tr class="dy-none" hidden><td colspan="9" class="dy-empty">No row found.</td></tr></tbody>
        </table></div>
    </div>
    @endif
</div>
@endsection
