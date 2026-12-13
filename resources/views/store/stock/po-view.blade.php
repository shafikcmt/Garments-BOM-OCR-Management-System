@extends('layouts.app')

@section('title', 'General Stock — '.$order->po_no)

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'PO List', 'url' => route('store.stock.pos.index')],
        ['label' => $order->po_no],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="file-earmark-text" eyebrow="General Stock" :title="$order->po_no">
        <x-slot:actions>
            <a href="{{ route('store.stock.pos.pdf', $order) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Print / PDF</a>
            <a href="{{ route('store.stock.pos.excel', $order) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel Download</a>
            <a href="{{ route('store.stock.pos.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to PO List</a>
        </x-slot:actions>
    </x-page-header>

    <div class="d-flex flex-wrap align-items-center gap-3 mb-3">
        @include('store.purchasing._badge', ['status' => $order->status, 'label' => $order->statusLabel()])
        <span class="small text-muted">{{ $order->supplier_name }} · {{ $order->po_date?->format('d-M-Y') }}</span>
    </div>

    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body">
            <h6 class="mb-2">Items and receiving progress</h6>
            <div class="table-responsive">
                <table class="table gx-table table-sm align-middle mb-0">
                    <thead><tr><th style="width:48px;">SL</th><th>Item</th><th>UoM</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Still to come</th></tr></thead>
                    <tbody>
                        @foreach($order->items as $line)
                            @php($got = $received[$line->id] ?? 0)
                            <tr>
                                <td class="text-muted">{{ $loop->iteration }}</td>
                                <td class="fw-semibold">{{ $line->item_name }}</td>
                                <td>{{ $line->uom }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->qty, 4), '0'), '.') }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $got, 4), '0'), '.') ?: '0' }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format(max(0, (float) $line->qty - $got), 4), '0'), '.') ?: '0' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="card gx-stock-card mb-5">
        <div class="gx-stock-card-body">
            <div class="table-responsive">
                <div style="min-width:720px;max-width:820px;margin:0 auto;">
                    @include('store.purchasing._po-sheet', ['order' => $order])
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
