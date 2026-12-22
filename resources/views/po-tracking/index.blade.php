@extends('layouts.app')

@section('title', 'Buyer POs')

@section('content')
@php
    $tone = ['placed' => 'secondary', 'booked' => 'info', 'shipped' => 'primary', 'documents_sent' => 'primary', 'delivered' => 'success', 'cancelled' => 'danger'];
    $active = collect($filters)->filter()->isNotEmpty();
@endphp
<div class="container-fluid">
    <x-page-header icon="list-check" eyebrow="PO Tracking" title="Buyer POs" copy="Search a PO, style, contract, colour or destination and open its PDF.">
        <x-slot:actions>
            @can('po_tracking.export')<a href="{{ route('po_tracking.export', request()->query()) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>@endcan
            @can('po_tracking.create')
                <a href="{{ route('po_tracking.create') }}" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New PO without PDF</a>
                <a href="{{ route('po_tracking.files.index') }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload PDFs</a>
            @endcan
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    <div class="row g-3 mb-3">
        <div class="col-6 col-md-3"><x-stat-card icon="list-check" tone="primary" label="All POs" :value="$counts['all']" href="{{ route('po_tracking.index') }}" /></div>
        <div class="col-6 col-md-3"><x-stat-card icon="hourglass-split" tone="primary" label="Not shipped" :value="$counts['open']" href="{{ route('po_tracking.index', ['status' => 'open']) }}" /></div>
        <div class="col-6 col-md-3"><x-stat-card icon="exclamation-triangle" tone="danger" label="IHOD passed" :value="$counts['late']" href="{{ route('po_tracking.index', ['status' => 'late']) }}" /></div>
        <div class="col-6 col-md-3"><x-stat-card icon="file-earmark-pdf" tone="warning" label="PDFs to enter" :value="$counts['todo']" href="{{ route('po_tracking.files.index') }}" /></div>
    </div>

    <x-card class="mb-3" body-class="p-3">
        <form method="GET" class="row g-2 align-items-end">
            <div class="col-12 col-lg-4"><label class="form-label mb-1" for="fQ">Search</label>
                <input type="search" name="q" id="fQ" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="PO, contract, style, colour, destination, or text in the PDF"></div>
            <div class="col-6 col-lg-2"><label class="form-label mb-1" for="fBuyer">Buyer</label>
                <select name="buyer_id" id="fBuyer" class="form-select form-select-sm"><option value="">All</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected($filters['buyer_id'] === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select></div>
            <div class="col-6 col-lg-1"><label class="form-label mb-1" for="fSeason">Season</label>
                <select name="season" id="fSeason" class="form-select form-select-sm"><option value="">All</option>@foreach($seasons as $s)<option @selected($filters['season'] === $s)>{{ $s }}</option>@endforeach</select></div>
            <div class="col-6 col-lg-2"><label class="form-label mb-1" for="fStatus">Status</label>
                <select name="status" id="fStatus" class="form-select form-select-sm">
                    <option value="">All</option><option value="open" @selected($filters['status'] === 'open')>Not shipped</option><option value="late" @selected($filters['status'] === 'late')>IHOD passed</option>
                    @foreach(\App\Models\ExportPo::STATUSES as $k => $label)<option value="{{ $k }}" @selected($filters['status'] === $k)>{{ $label }}</option>@endforeach
                </select></div>
            <div class="col-6 col-lg-auto"><label class="form-label mb-1" for="fIhod">IHOD month</label>
                <input type="month" name="ihod" id="fIhod" value="{{ $filters['ihod'] }}" class="form-control form-control-sm"></div>
            <div class="col-auto"><button class="btn btn-primary btn-sm"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                @if($active)<a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif</div>
        </form>
    </x-card>

    @if($looseFiles->isNotEmpty())
        <x-card class="mb-3" body-class="p-3" :title="'PDFs with \'' . $filters['q'] . '\' that are not entered yet'">
            <ul class="list-unstyled mb-0">
                @foreach($looseFiles as $f)
                    <li class="d-flex flex-wrap align-items-center gap-2 py-1">
                        <span class="me-auto text-break">{{ $f->original_name }} <span class="text-muted small">{{ $f->buyer?->buyer_name }}</span></span>
                        <a href="{{ route('po_tracking.files.open', ['file' => $f, 'find' => $filters['q']]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
                        @can('po_tracking.create')<a href="{{ route('po_tracking.create', ['file' => $f->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Enter PO</a>@endcan
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif

    <x-card body-class="p-0">
        <div class="table-responsive">
            <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                <thead><tr><th>PO no</th><th>Buyer</th><th>Season</th><th>Style</th><th>Destination</th><th class="text-end">Qty</th><th class="text-end">Value</th><th>IHOD</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @forelse($pos as $po)
                    @php
                        $styles = $po->lines->map(fn ($l) => $l->style_name ? $l->style_no . ' ' . $l->style_name : $l->style_no)->unique();
                        $places = $po->lines->pluck('destination')->filter()->unique();
                        $dates = $po->lines->pluck('ihod')->filter()->unique()->sort()->values();
                    @endphp
                    <tr>
                        <td class="fw-semibold text-nowrap">{{ $po->po_no }}@if($po->contract_no)<div class="small text-muted fw-normal">{{ $po->contract_no }}</div>@endif</td>
                        <td>{{ $po->buyer?->buyer_name }}</td>
                        <td>{{ $po->season ?: '—' }}</td>
                        <td>{{ $styles->take(2)->implode(', ') }}@if($styles->count() > 2) <span class="text-muted small">+{{ $styles->count() - 2 }} more</span>@endif</td>
                        <td>{{ $places->take(3)->implode(', ') ?: '—' }}@if($places->count() > 3) <span class="text-muted small">+{{ $places->count() - 3 }} more</span>@endif</td>
                        <td class="text-end">{{ number_format($po->totalQty()) }}</td>
                        <td class="text-end text-nowrap">{{ $po->currency }} {{ number_format($po->totalValue(), 2) }}</td>
                        <td class="text-nowrap">{{ $dates->first()?->dmy() ?? '—' }}@if($dates->count() > 1)<div class="small text-muted">to {{ $dates->last()->dmy() }}</div>@endif @if($po->isLate())<span class="badge bg-danger text-white">Late</span>@endif</td>
                        <td><span class="badge bg-{{ $tone[$po->status] ?? 'secondary' }}">{{ $po->statusLabel() }}</span></td>
                        <td class="text-end text-nowrap">
                            @if($po->files->isNotEmpty())<a href="{{ route('po_tracking.files.open', ['file' => $po->files->first(), 'find' => $po->po_no]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>@endif
                            <a href="{{ route('po_tracking.show', $po) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="10" class="text-center text-muted py-4">{{ $active ? 'No PO found. Try fewer filters.' : 'No POs yet. Upload the buyer PDFs to start.' }}</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        @if($pos->hasPages())<div class="p-3">{{ $pos->links() }}</div>@endif
    </x-card>
</div>
@endsection
