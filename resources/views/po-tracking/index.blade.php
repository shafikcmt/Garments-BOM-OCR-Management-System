@extends('layouts.app')

@section('title', 'Buyer POs')

@section('content')
@php
    $active = collect($filters)->filter()->isNotEmpty();
    // A tile or chip changes the status and keeps the other filters.
    $link = fn (?string $status) => route('po_tracking.index', array_filter(['status' => $status] + $filters));
@endphp
@include('po-tracking._ui')
<div class="container-fluid pt">
    <x-page-header icon="list-check" eyebrow="PO Tracking" title="Buyer POs">
        <x-slot:actions>
            @can('po_tracking.export')<a href="{{ route('po_tracking.export', request()->query()) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>@endcan
            @can('po_tracking.create')
                <a href="{{ route('po_tracking.import.index') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Upload old Excel</a>
                <a href="{{ route('po_tracking.create') }}" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New PO without PDF</a>
                <a href="{{ route('po_tracking.files.index') }}" class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload PDFs</a>
            @endcan
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    <div class="pt-tiles">
        @foreach([
            [route('po_tracking.index'), 'list-check', '', 'All POs', $counts['all'], ! $active],
            [route('po_tracking.index', ['status' => 'open']), 'hourglass-split', 'warning', 'Not shipped', $counts['open'], $filters['status'] === 'open'],
            [route('po_tracking.index', ['status' => 'late']), 'exclamation-triangle', $counts['late'] ? 'danger' : 'success', 'IHOD passed', $counts['late'], $filters['status'] === 'late'],
            [route('po_tracking.files.index'), 'file-earmark-pdf', $counts['todo'] ? 'warning' : 'success', 'PDFs to enter', $counts['todo'], false],
        ] as [$href, $icon, $tone, $label, $value, $on])
            <a href="{{ $href }}" class="pt-tile {{ $on ? 'active' : '' }}" @if($on) aria-current="true" @endif>
                <span class="pt-ico {{ $tone }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                <span><span class="l d-block">{{ $label }}</span><span class="n d-block">{{ number_format($value) }}</span></span>
            </a>
        @endforeach
    </div>

    <div class="pt-card pt-pad">
        <div class="pt-chips mb-3" role="group" aria-label="Filter by status">
            <a href="{{ $link(null) }}" class="pt-chip {{ $filters['status'] === '' ? 'active' : '' }}" @if($filters['status'] === '') aria-current="true" @endif>All</a>
            @foreach(\App\Models\ExportPo::STATUSES as $k => $label)
                <a href="{{ $link($k) }}" class="pt-chip {{ $filters['status'] === $k ? 'active' : '' }}" @if($filters['status'] === $k) aria-current="true" @endif>{{ $label }} <b>{{ $byStatus[$k] ?? 0 }}</b></a>
            @endforeach
            <a href="{{ $link('nopdf') }}" class="pt-chip {{ $filters['status'] === 'nopdf' ? 'active' : '' }}" @if($filters['status'] === 'nopdf') aria-current="true" @endif><i class="bi bi-file-earmark-x" aria-hidden="true"></i>Without PDF <b>{{ $counts['nopdf'] }}</b></a>
        </div>
        <form method="GET" class="pt-filter" role="search">
            @if($filters['status'] !== '')<input type="hidden" name="status" value="{{ $filters['status'] }}">@endif
            <input type="search" name="q" value="{{ $filters['q'] }}" class="form-control grow" placeholder="PO, contract, style, colour, destination, or text in the PDF" aria-label="Search">
            <select name="buyer_id" class="form-select" aria-label="Buyer" onchange="this.form.submit()"><option value="">All buyers</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected($filters['buyer_id'] === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select>
            <select name="season" class="form-select" aria-label="Season" onchange="this.form.submit()"><option value="">All seasons</option>@foreach($seasons as $s)<option @selected($filters['season'] === $s)>{{ $s }}</option>@endforeach</select>
            <label class="pt-sub mb-0" for="fIhod">IHOD month</label>
            <input type="month" name="ihod" id="fIhod" value="{{ $filters['ihod'] }}" class="form-control" style="width:165px">
            <button class="btn btn-primary"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
            @if($active)<a href="{{ route('po_tracking.index') }}" class="btn btn-light border"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
        </form>
    </div>

    @if($looseFiles->isNotEmpty())
        <div class="pt-card">
            <h2 class="pt-h">PDFs with '{{ $filters['q'] }}' that are not entered yet</h2>
            <div class="px-3 pb-3 d-grid gap-2">
                @foreach($looseFiles as $f)
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <div class="pt-file me-auto"><span class="pt-ico warning"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></span><div class="text-break"><span class="fw-semibold">{{ $f->original_name }}</span><div class="pt-sub">{{ $f->buyer?->buyer_name }}</div></div></div>
                        <div class="pt-acts">
                            @include('po-tracking._pdf_buttons', ['file' => $f, 'find' => $filters['q']])
                            @can('po_tracking.create')<a href="{{ route('po_tracking.create', ['file' => $f->id]) }}" class="btn btn-primary btn-sm"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Enter PO</a>@endcan
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="pt-card">
        @if($pos->isEmpty())
            <div class="pt-empty">
                <span class="pt-ico muted"><i class="bi bi-{{ $active ? 'search' : 'file-earmark-pdf' }}" aria-hidden="true"></i></span>
                <strong>{{ $active ? 'No PO found' : 'No POs yet' }}</strong>
                @if($active)<a href="{{ route('po_tracking.index') }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear filters</a>
                @else @can('po_tracking.create')<a href="{{ route('po_tracking.files.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload PDFs</a>@endcan @endif
            </div>
        @else
        <div class="table-responsive">
            <table class="table gx-table align-middle mb-0" style="min-width:0">
                <thead><tr><th>PO no</th><th>Buyer</th><th>Style</th><th>Destination</th><th class="text-end">Qty</th><th>IHOD</th><th>Status</th><th></th></tr></thead>
                <tbody>
                @foreach($pos as $po)
                    @php
                        $styles = $po->lines->unique('style_no')->values();
                        $places = $po->lines->pluck('destination')->filter()->unique();
                        $dates = $po->lines->pluck('ihod')->filter()->unique()->sort()->values();
                        $days = $po->daysToShip();
                    @endphp
                    <tr>
                        <td class="text-nowrap"><a href="{{ route('po_tracking.show', $po) }}" class="fw-bold text-decoration-none">{{ $po->po_no }}</a>@if($po->contract_no)<div class="pt-sub">{{ $po->contract_no }}</div>@endif</td>
                        <td>{{ $po->buyer?->buyer_name }}<div class="pt-sub">{{ $po->season ?: 'No season' }}</div></td>
                        <td>{{ $styles->first()?->style_no }}@if($styles->count() > 1) <span class="pt-sub">+{{ $styles->count() - 1 }} more</span>@endif<div class="pt-sub">{{ $styles->first()?->style_name }}</div></td>
                        <td>{{ $places->take(2)->implode(', ') ?: '—' }}@if($places->count() > 2)<div class="pt-sub">+{{ $places->count() - 2 }} more</div>@endif</td>
                        <td class="text-end text-nowrap"><span class="fw-bold">{{ number_format($po->totalQty()) }}</span><div class="pt-sub">{{ $po->currency }} {{ number_format($po->totalValue(), 2) }}</div></td>
                        <td class="text-nowrap">{{ $dates->first()?->dmy() ?? '—' }}@if($dates->count() > 1)<span class="pt-sub"> to {{ $dates->last()->dmy() }}</span>@endif
                            @if($days !== null)<div class="pt-sub {{ $days < 0 ? 'late' : ($days <= 14 ? 'soon' : '') }}">{{ $po->shipHint() }}</div>@endif</td>
                        <td><span class="pt-pill {{ \App\Models\ExportPo::TONES[$po->status] ?? '' }}">{{ $po->statusLabel() }}</span></td>
                        <td>
                            <div class="pt-acts">
                                @if($po->files->isNotEmpty())
                                    @include('po-tracking._pdf_buttons', ['file' => $po->files->first(), 'find' => $po->po_no])
                                @elseif(auth()->user()->can('po_tracking.create') && auth()->user()->can('po_tracking.edit'))
                                    <a href="{{ route('po_tracking.show', $po) }}#pdfs" class="btn btn-outline-primary btn-sm"><i class="bi bi-upload me-1" aria-hidden="true"></i>Add PDF</a>
                                @endif
                                <a href="{{ route('po_tracking.show', $po) }}" class="btn btn-primary btn-sm"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        @endif
        @if($pos->hasPages())<div class="p-3">{{ $pos->links() }}</div>@endif
    </div>
</div>
@endsection
