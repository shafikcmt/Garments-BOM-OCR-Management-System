@extends('layouts.app')

@section('title', 'General Stock — Comparative Statements')

@php($isAdmin = auth()->user()?->hasRole('admin') ?? false)
@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'Comparative Statements']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="columns-gap" eyebrow="General Stock Purchasing" title="Comparative Statements">
        <x-slot:actions>
            @if($canCreate)
                <a href="{{ route('store.purchasing.queue') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Comparative Statement
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('store.purchasing._nav')

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            {{-- Status as one-click chips, search on the same line. --}}
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                @php($curStatus = $filters['status'] ?? '')
                <div class="d-flex flex-wrap gap-1" role="group" aria-label="Filter by status">
                    <a href="{{ route('store.purchasing.cs.index', array_filter(['search' => $filters['search'] ?? null])) }}"
                       class="badge rounded-pill gx-stock-chip fw-semibold px-3 py-2 {{ $curStatus === '' ? 'text-bg-primary' : 'bg-light text-body-secondary' }}" @if($curStatus === '') aria-current="true" @endif>All</a>
                    @foreach($statusLabels as $value => $label)
                        <a href="{{ route('store.purchasing.cs.index', array_filter(['status' => $value, 'search' => $filters['search'] ?? null])) }}"
                           class="badge rounded-pill gx-stock-chip fw-semibold px-3 py-2 {{ $curStatus === $value ? 'text-bg-primary' : 'bg-light text-body-secondary' }}" @if($curStatus === $value) aria-current="true" @endif>{{ $label }}</a>
                    @endforeach
                </div>
                <form method="GET" class="d-flex gap-2 ms-auto flex-shrink-0" role="search">
                    @if($curStatus !== '')<input type="hidden" name="status" value="{{ $curStatus }}">@endif
                    <input type="search" name="search" value="{{ $filters['search'] ?? '' }}" class="form-control form-control-sm" style="width:260px;" placeholder="CS no, item or supplier" aria-label="Search">
                    <button class="btn btn-sm btn-primary text-nowrap flex-shrink-0"><i class="bi bi-search me-1" aria-hidden="true"></i>Search</button>
                    @if(array_filter($filters))
                        <a href="{{ route('store.purchasing.cs.index') }}" class="btn btn-sm btn-outline-secondary text-nowrap flex-shrink-0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </form>
            </div>

            <div class="table-responsive">
                <table class="table align-middle gx-stock-table">
                    <thead>
                        <tr>
                            <th style="min-width:150px;">CS No</th>
                            <th style="min-width:110px;">Date</th>
                            <th class="text-end" style="min-width:70px;">Items</th>
                            <th style="min-width:260px;">Suppliers compared</th>
                            <th style="min-width:150px;">Made by</th>
                            <th style="min-width:170px;">Status</th>
                            <th style="min-width:{{ $isAdmin ? 190 : 100 }}px;"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($statements as $cs)
                            <tr>
                                <td class="fw-semibold">{{ $cs->cs_no }}</td>
                                <td>{{ $cs->cs_date?->dmy() }}</td>
                                <td class="text-end">{{ $cs->items_count }}</td>
                                <td>{{ $cs->suppliers->pluck('name')->implode(', ') }}</td>
                                <td>{{ $cs->creator?->name }}</td>
                                <td>@include('store.purchasing._badge', ['status' => $cs->status, 'label' => $cs->statusLabel()])</td>
                                <td class="text-end text-nowrap">
                                    <a href="{{ route('store.purchasing.cs.show', $cs) }}" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                                    @if($isAdmin)
                                        @include('store.purchasing._delete-modal', [
                                            'id' => 'deleteCs'.$cs->id,
                                            'action' => route('store.purchasing.cs.destroy', $cs),
                                            'title' => 'Delete '.$cs->cs_no,
                                            'what' => 'This permanently removes '.$cs->cs_no.' and its '.$cs->items_count.' item(s). The items go back on the To Purchase list. A Comparative Statement that has a purchase order cannot be deleted until that PO is deleted.',
                                        ])
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">No Comparative Statements yet. Start one from the To Purchase list.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            {{ $statements->links() }}
        </div>
    </div>
</div>
@endsection
