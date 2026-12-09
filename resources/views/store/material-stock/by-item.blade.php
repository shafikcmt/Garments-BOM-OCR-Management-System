@extends('layouts.app')

@section('title', 'Material Stock — Stock by Item')

@php
    $fmt = fn($v) => rtrim(rtrim(number_format((float) $v, 4), '0'), '.');
@endphp

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Store', 'url' => route('store.dashboard')],
        ['label' => 'Buyer / Style Stock'],
        ['label' => 'Stock by Item'],
    ]" />

    <x-page-header icon="boxes" eyebrow="Buyer / Style Stock" title="Stock by Item"
                   copy="Receiving, issue and closing added up for each Material Item code.">
        <x-slot:actions>
            <a href="{{ route('store.material.ledger.by-item.excel', request()->query()) }}" class="btn btn-outline-success"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>
            <a href="{{ route('store.material.ledger') }}" class="btn btn-outline-secondary"><i class="bi bi-clipboard-data me-1" aria-hidden="true"></i>Closing Stock</a>
        </x-slot:actions>
    </x-page-header>

    <x-card class="mb-3" body-class="p-3">
        <form method="GET" class="row g-2 align-items-end">
            @foreach(['buyer' => ['Buyer', $buyers], 'season' => ['Season', $seasons], 'style' => ['Style', $styles]] as $key => [$label, $options])
                <div class="col-md-2">
                    <label class="form-label small mb-1" for="sbi-{{ $key }}">{{ $label }}</label>
                    <select id="sbi-{{ $key }}" name="{{ $key }}" class="form-select form-select-sm">
                        <option value="">All</option>
                        @foreach($options as $o)<option value="{{ $o }}" @selected(request($key) === $o)>{{ $o }}</option>@endforeach
                    </select>
                </div>
            @endforeach
            <div class="col-md-3">
                <label class="form-label small mb-1" for="sbi-q">Material or SAP code</label>
                <input id="sbi-q" type="text" name="q" value="{{ request('q') }}" class="form-control form-control-sm">
            </div>
            <div class="col-md-3">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                <a href="{{ route('store.material.ledger.by-item') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </form>
    </x-card>

    <x-card body-class="p-0">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Item</th>
                        <th class="text-end">Lines</th>
                        <th class="text-end">Received</th>
                        <th class="text-end">Bulk Issue</th>
                        <th class="text-end">Sample</th>
                        <th class="text-end">Running</th>
                        <th class="text-end">Liability</th>
                        <th class="text-end">Dead</th>
                        <th class="text-end pe-3">Total Closing</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($groups as $g)
                        <tr>
                            <td class="ps-3">
                                @if($g['sku'])<span class="badge bg-primary-subtle text-primary-emphasis me-1">Item {{ $g['sku'] }}</span>@endif
                                <span class="{{ $g['sku'] ? 'fw-semibold' : 'text-muted' }}">{{ $g['name'] }}</span>
                            </td>
                            <td class="text-end">{{ $g['lines'] }}</td>
                            <td class="text-end">{{ $fmt($g['total_receive_qty']) }}</td>
                            <td class="text-end">{{ $fmt($g['bulk_issue_qty']) }}</td>
                            <td class="text-end">{{ $fmt($g['sample_qty']) }}</td>
                            <td class="text-end text-success">{{ $fmt($g['running_closing_qty']) }}</td>
                            <td class="text-end text-warning">{{ $fmt($g['liability_closing_qty']) }}</td>
                            <td class="text-end text-danger">{{ $fmt($g['dead_closing_qty']) }}</td>
                            <td class="text-end fw-bold pe-3">{{ $fmt($g['total_closing_qty']) }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="text-center text-muted py-4">No stock rows yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
@endsection
