@extends('layouts.app')

@section('title', 'General Stock — Review Selected Items')

@section('content')
@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4), '0'), '.');
@endphp
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'To Purchase', 'url' => route('store.purchasing.queue')], ['label' => 'Review']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="card-checklist" eyebrow="General Stock Purchasing" title="Review Selected Items"
                   copy="Check the items you ticked. Remove any that should not be on this Comparative Statement, then make it." />

    <x-flash />

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-3 px-3 py-2 border rounded bg-body-tertiary position-sticky" style="top:0;z-index:5;">
                <span class="small">
                    <strong>{{ number_format($total) }}</strong> item{{ $total === 1 ? '' : 's' }}
                    · <strong>{{ $groups->count() }}</strong> categor{{ $groups->count() === 1 ? 'y' : 'ies' }}
                    · <strong>{{ $requisitionCount }}</strong> requisition{{ $requisitionCount === 1 ? '' : 's' }}
                </span>
                <a href="{{ route('store.purchasing.queue') }}" class="btn btn-sm btn-outline-secondary ms-auto"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to list</a>
                <a href="{{ route('store.purchasing.cs.create') }}" class="btn btn-sm btn-primary"><i class="bi bi-columns-gap me-1" aria-hidden="true"></i>Make Comparative Statement</a>
            </div>

            @foreach($groups as $category => $items)
                <div class="table-responsive mb-4">
                    <table class="table align-middle gx-stock-table mb-0">
                        <thead>
                            <tr class="table-light">
                                <th colspan="8">
                                    <i class="bi bi-tags text-primary me-1" aria-hidden="true"></i><span class="fw-semibold">{{ $category }}</span>
                                    <span class="badge bg-primary-subtle text-primary ms-1">{{ $items->count() }} item(s)</span>
                                </th>
                            </tr>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th style="min-width:240px;">Item</th>
                                <th style="min-width:160px;">Specification</th>
                                <th style="min-width:70px;">UoM</th>
                                <th class="text-end" style="min-width:110px;">Qty to buy</th>
                                <th class="text-end" style="min-width:110px;">Last rate</th>
                                <th style="min-width:200px;">Requisition</th>
                                <th style="width:110px;"></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($items as $line)
                                @php($req = $line->requisition)
                                <tr>
                                    <td class="text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $line->displayName() }}
                                        @if($line->isCustomItem())<span class="badge bg-warning-subtle text-warning-emphasis ms-1">Not in Item Master</span>@endif
                                    </td>
                                    <td>{{ $line->specification }}</td>
                                    <td>{{ $line->uom_snapshot ?: $line->stockItem?->uom }}</td>
                                    <td class="text-end">{{ $qty($line->outstanding_qty) }}</td>
                                    <td class="text-end">{{ $line->last_purchase_rate_snapshot !== null ? rtrim(rtrim(number_format((float) $line->last_purchase_rate_snapshot, 2), '0'), '.') : '—' }}</td>
                                    <td class="small">{{ $req->requisition_no }}
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $req->isIndividual() ? 'Individual' : 'Final' }}</span></td>
                                    <td class="text-end">
                                        <form method="POST" action="{{ route('store.purchasing.cs.review.remove') }}">
                                            @csrf
                                            <input type="hidden" name="line" value="{{ $line->id }}">
                                            <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove</button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach

            <div class="d-flex flex-wrap gap-2 justify-content-end">
                <a href="{{ route('store.purchasing.queue') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to list</a>
                <a href="{{ route('store.purchasing.cs.create') }}" class="btn btn-primary"><i class="bi bi-columns-gap me-1" aria-hidden="true"></i>Make Comparative Statement</a>
            </div>
        </div>
    </div>
</div>
@endsection
