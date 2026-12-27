@extends('layouts.app')

@section('title', 'Shipment Plan')

@section('styles')
@include('production-reports._styles')
@endsection

@php $k = $d['kpi']; $money = fn ($v) => '$'.number_format($v); @endphp

@section('content')
<div class="container-fluid">
    <x-page-header icon="truck" eyebrow="Production" title="Shipment Plan" copy="Style-wise ex-factory plan: how much is ordered, packed and shipped, and what is still open.">
        <x-slot:actions>@if($canUpload)<a href="{{ route('production_reports.upload', ['type' => 'shipment']) }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-upload" aria-hidden="true"></i>Upload Excel</a>@endif</x-slot:actions>
    </x-page-header>
    <x-flash />
    @include('production-reports._nav')

    <form method="GET" class="d-flex align-items-end gap-3 mb-3"><x-month-picker :value="$d['month']" :all="false" /><button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button></form>

    @if(! $d['has_data'])
        <div class="card"><div class="card-body text-center py-5"><div class="fs-5 fw-semibold mb-1">No shipment data for {{ $d['month_label'] }}</div><p class="text-muted mb-0">Upload the Style Wise Shipment Plan Excel{{ $canCreate && config('production.manual_entry') ? ' or add a row below' : '' }}.</p></div></div>
    @else
        <div class="row g-3 mb-3">
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Shipped</div><div class="n">{{ number_format($k['ship']) }}</div><div class="s">of {{ number_format($k['order']) }} ordered · <b>{{ $k['pct'] ?? '—' }}%</b></div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Still to ship</div><div class="n">{{ number_format($k['balance']) }}</div><div class="s">{{ $k['styles'] }} style line(s) · packed {{ number_format($k['pack']) }}</div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">FOB shipped</div><div class="n">{{ $money($k['ship_fob']) }}</div><div class="s">of {{ $money($k['plan_fob']) }} planned · <b>{{ $k['fob_pct'] ?? '—' }}%</b></div></div></div>
            <div class="col-6 col-xl-3"><div class="prd-card"><div class="l">Dates not fully shipped</div><div class="n {{ $k['late_dates'] ? 'prd-neg' : '' }}">{{ $k['late_dates'] }}</div><div class="s">Ex-factory date passed, shipped less than ordered</div></div></div>
        </div>

        <div class="card mb-3"><div class="card-body"><h2 class="h6 mb-3">By ex-factory date</h2>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
                <thead><tr><th>Ex-factory</th><th class="text-end">Styles</th><th class="text-end">Order</th><th class="text-end">Cutting</th><th class="text-end">Input</th><th class="text-end">Output</th><th class="text-end">Packed</th><th class="text-end">Shipped</th><th class="text-end">Balance</th><th class="text-end">FOB plan</th><th class="text-end">FOB shipped</th><th>Status</th></tr></thead>
                <tbody>@foreach($d['by_date'] as $r)
                    <tr><td>{{ $r['label'] }}</td><td class="text-end">{{ $r['styles'] }}</td><td class="text-end">{{ number_format($r['order']) }}</td><td class="text-end">{{ number_format($r['cutting']) }}</td><td class="text-end">{{ number_format($r['input']) }}</td><td class="text-end">{{ number_format($r['output']) }}</td><td class="text-end">{{ number_format($r['pack']) }}</td><td class="text-end fw-semibold">{{ number_format($r['ship']) }}</td><td class="text-end {{ $r['late'] ? 'prd-neg' : '' }}">{{ number_format($r['balance']) }}</td><td class="text-end">{{ $money($r['plan_fob']) }}</td><td class="text-end">{{ $money($r['ship_fob']) }}</td>
                        <td>@if($r['late'])<span class="badge text-bg-danger">Open</span>@elseif($r['pct'] !== null && $r['pct'] >= 100)<span class="badge text-bg-success">Shipped</span>@else<span class="badge text-bg-secondary">Upcoming</span>@endif</td></tr>
                @endforeach</tbody></table></div>
        </div></div>

        <div class="card mb-3"><div class="card-body"><h2 class="h6 mb-3">By buyer</h2>
            <div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
                <thead><tr><th>Buyer</th><th class="text-end">Order</th><th class="text-end">Packed</th><th class="text-end">Shipped</th><th class="text-end">Balance</th><th class="text-end">Shipped %</th></tr></thead>
                <tbody>@foreach($d['by_buyer'] as $r)<tr><td>{{ $r['buyer'] }}</td><td class="text-end">{{ number_format($r['order']) }}</td><td class="text-end">{{ number_format($r['pack']) }}</td><td class="text-end">{{ number_format($r['ship']) }}</td><td class="text-end">{{ number_format($r['balance']) }}</td><td class="text-end">{{ $r['pct'] ?? '—' }}%</td></tr>@endforeach</tbody></table></div>
        </div></div>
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
    <div class="card"><div class="card-body"><h2 class="h6 mb-3">Style rows</h2>
        <div class="table-responsive"><table class="table table-sm align-middle mb-0 prd-t">
            <thead><tr><th>Ex-factory</th><th>Buyer</th><th>Style</th><th class="text-end">Order</th><th class="text-end">Packed</th><th class="text-end">Shipped</th><th>Source</th>@if($canCreate)<th>Action</th>@endif</tr></thead>
            <tbody>@foreach($rows as $r)<tr><td>{{ $r->ex_factory_date->format('d M') }}</td><td>{{ $r->buyer ?: '—' }}</td><td>{{ $r->style }}</td><td class="text-end">{{ number_format($r->order_qty) }}</td><td class="text-end">{{ number_format($r->pack_qty) }}</td><td class="text-end">{{ number_format($r->ship_qty) }}</td>
                <td><span class="badge text-bg-{{ $r->source === 'upload' ? 'info' : 'secondary' }}">{{ $r->source === 'upload' ? 'Excel upload' : 'Entered' }}</span></td>
                @if($canCreate)<td>@if($r->source === 'entry')<form method="POST" action="{{ route('production_reports.shipment.destroy', $r) }}" onsubmit="return confirm('Remove this shipment row?')">@csrf @method('DELETE')<button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>@else<span class="text-muted small">Replace by upload</span>@endif</td>@endif</tr>@endforeach</tbody></table></div>
    </div></div>
    @endif
</div>
@endsection
