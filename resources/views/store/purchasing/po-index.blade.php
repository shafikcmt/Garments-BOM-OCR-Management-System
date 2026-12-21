@extends('layouts.app')

@section('title', 'General Stock — Internal POs')

@php($isAdmin = auth()->user()?->hasRole('admin') ?? false)
@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'Internal POs']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="file-earmark-text" eyebrow="General Stock Purchasing" title="Internal POs">
        @if(\App\Support\PurchasingSettings::mayManage(auth()->user()))
            <x-slot:actions>
                <a href="{{ route('store.purchasing.po.settings') }}" class="btn btn-outline-primary"><i class="bi bi-sliders me-1" aria-hidden="true"></i>PO format &amp; approvers</a>
            </x-slot:actions>
        @endif
    </x-page-header>

    <x-flash />
    @include('store.purchasing._nav')


    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            {{-- Status as one-click chips, search on the same line. --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                @php($curStatus = $filters['status'] ?? '')
                <div class="d-flex flex-wrap gap-1" role="group" aria-label="Filter by status">
                    <a href="{{ route('store.purchasing.po.index', array_filter(['search' => $filters['search'] ?? null])) }}"
                       class="badge rounded-pill gx-stock-chip fw-semibold px-3 py-2 {{ $curStatus === '' ? 'text-bg-primary' : 'bg-light text-body-secondary' }}" @if($curStatus === '') aria-current="true" @endif>All</a>
                    @foreach($statusLabels as $value => $label)
                        <a href="{{ route('store.purchasing.po.index', array_filter(['status' => $value, 'search' => $filters['search'] ?? null])) }}"
                           class="badge rounded-pill gx-stock-chip fw-semibold px-3 py-2 {{ $curStatus === $value ? 'text-bg-primary' : 'bg-light text-body-secondary' }}" @if($curStatus === $value) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                <form method="GET" class="d-flex gap-2 ms-auto flex-shrink-0" role="search">
                    @if($curStatus !== '')<input type="hidden" name="status" value="{{ $curStatus }}">@endif
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" style="width:260px;" placeholder="PO no, supplier or item" aria-label="Search">
                    <button class="btn btn-sm btn-primary text-nowrap flex-shrink-0"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                    @if(array_filter($filters))
                        <a href="{{ route('store.purchasing.po.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap flex-shrink-0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </form>
            </div>

            <div class="table-responsive">
                <table class="table align-middle gx-stock-table">
                    <thead>
                        <tr>
                            <th style="min-width:170px;">PO No</th>
                            <th style="min-width:110px;">Date</th>
                            <th style="min-width:220px;">Supplier</th>
                            <th style="min-width:140px;">CS No</th>
                            <th class="text-end" style="min-width:70px;">Items</th>
                            <th class="text-end" style="min-width:120px;">Amount</th>
                            <th style="min-width:150px;">Status</th>
                            <th class="text-end" style="min-width:{{ $isAdmin ? 520 : 440 }}px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($orders as $po)
                            <tr>
                                <td class="fw-semibold">{{ $po->po_no }}</td>
                                <td>{{ $po->po_date?->dmy() }}</td>
                                <td>{{ $po->supplier_name }}</td>
                                <td>{{ $po->statement?->cs_no }}</td>
                                <td class="text-end">{{ $po->items_count }}</td>
                                <td class="text-end">{{ rtrim(rtrim(number_format((float) $po->total_amount, 2), '0'), '.') }}</td>
                                <td>@include('store.purchasing._badge', ['status' => $po->status, 'label' => $po->statusLabel()])@if($po->waitingFor())<div class="small text-muted mt-1">{{ $po->waitingFor() }}</div>@endif</td>
                                <td class="text-end text-nowrap">
                                    @php($can = $actions[$po->id] ?? [])
                                    <a href="{{ route('store.purchasing.po.show', $po) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                                    @if(isset($can['edit']))
                                        <a href="{{ route('store.purchasing.po.edit', $po) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
                                    @endif
                                    @if(isset($can['check']))
                                        <form method="POST" action="{{ route('store.purchasing.po.check', $po) }}" class="d-inline">@csrf
                                            <button class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Check PO</button>
                                        </form>
                                    @endif
                                    @if(isset($can['authorise']))
                                        <form method="POST" action="{{ route('store.purchasing.po.authorise', $po) }}" class="d-inline"
                                              data-confirm-title="Authorise {{ $po->po_no }}?" data-confirm-message="Authorising makes the PO Issued and Store can receive goods against it. You can still take it back until goods are received."
                                              data-confirm-label="Authorise PO" data-confirm-tone="primary">@csrf
                                            <button class="btn btn-sm btn-success"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Authorise PO</button>
                                        </form>
                                    @endif
                                    @if(isset($can['undo_authorise']))
                                        <form method="POST" action="{{ route('store.purchasing.po.unauthorise', $po) }}" class="d-inline"
                                              data-confirm-title="Take back authorisation?" data-confirm-message="{{ $po->po_no }} goes back to Checked and Store can no longer receive against it until it is authorised again."
                                              data-confirm-label="Undo Authorise" data-confirm-tone="danger">@csrf
                                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Undo Authorise</button>
                                        </form>
                                    @endif
                                    <a href="{{ route('store.purchasing.po.pdf', $po) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF</a>
                                    @if($isAdmin)
                                        @include('store.purchasing._delete-modal', [
                                            'id' => 'deletePo'.$po->id,
                                            'action' => route('store.purchasing.po.destroy', $po),
                                            'title' => 'Delete '.$po->po_no,
                                            'what' => 'This permanently removes '.$po->po_no.' and its '.$po->items_count.' item(s). Its Comparative Statement stays, and the requisition items it covered are counted again.',
                                        ])
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">No purchase orders yet. Make one from an approved Comparative Statement.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $orders->links() }}
        </div>
    </div>
</div>
@endsection
