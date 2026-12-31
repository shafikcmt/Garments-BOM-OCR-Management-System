@extends('layouts.app')

@section('title', 'Purchase History '.$requisition->requisition_no)
@section('back_url', route('store.purchase-progress.index'))

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Requisition to PO Report', 'url' => route('store.purchase-progress.index')], ['label' => $requisition->requisition_no]]" />

    <x-page-header icon="clock-history" eyebrow="Purchase History" :title="$requisition->requisition_no"
                   :copy="$requisition->requisition_date?->dmy().' · '.$requisition->statusLabel().($sources->isNotEmpty() ? ' · Made from '.$sources->count().' department requisitions: '.$sources->implode(', ') : '')">
        <x-slot:actions>
            @if($link['requisition'])<a href="{{ route('store.stock.requisitions.show', $requisition) }}" class="btn btn-outline-secondary"><i class="bi bi-clipboard-check me-1" aria-hidden="true"></i>Open Requisition</a>@endif
            <a href="{{ route('store.purchase-progress.show.pdf', $requisition) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
            <a href="{{ route('store.purchase-progress.show.excel', $requisition) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Download Excel</a>
        </x-slot:actions>
    </x-page-header>

    @include('store.stock._stock-ui')
    @include('store.stock.purchase-progress._styles')

    <div class="pp-cards mb-3">
        @foreach([
            ['Items requested', $summary['items'], ''], ['Items to buy', $summary['to_buy'], ''], ['Items CS approved', $summary['cs_approved'], ''], ['Items on PO', $summary['po_made'], ''],
            ['Items received', $summary['received'], 'text-success'], ['Items pending PO', $summary['pending_po'], 'text-danger'], ['Items pending goods', $summary['pending_goods'], 'text-primary'],
        ] as [$label, $n, $tone])
            <div class="pp-card"><div class="l">{{ $label }}</div><div class="n {{ $tone }}">{{ number_format($n) }}</div></div>
        @endforeach
    </div>

    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body">
            <h5 class="mb-3">Items</h5>
            @include('store.stock.purchase-progress._lines')
        </div>
    </div>

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <h5 class="mb-3">History</h5>
            <div class="table-responsive">
                <table class="table gx-table table-sm align-middle mb-0 pp-table">
                    <thead><tr><th>Date &amp; Time</th><th>Step</th><th>What happened</th><th>Number</th><th>By</th><th>Note</th></tr></thead>
                    <tbody>
                    @forelse($history as $e)
                        <tr>
                            <td class="text-nowrap">{{ \App\Support\LocalTime::show($e['at']) }}</td>
                            <td>{{ $e['step'] }}</td>
                            <td><span class="badge text-bg-{{ $e['tone'] }}">{{ $e['what'] }}</span></td>
                            <td class="text-nowrap">{{ $e['no'] ?: '—' }}</td>
                            <td>{{ $e['by'] ?: '—' }}</td>
                            <td>{{ $e['note'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-muted">No history recorded yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
