@extends('layouts.app')

@section('title', 'General Stock — '.$supplier->name)

@php
    $qty = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.');
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
    $fmt = fn ($v) => $v ? \Illuminate\Support\Carbon::parse($v)->format('d-M-Y') : '—';
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ...($crumbs ?? [['label' => 'Store', 'url' => route('store.dashboard')], ['label' => 'General Stock'], ['label' => 'Master Setup', 'url' => route('store.stock.setup', ['tab' => 'suppliers'])]]),
        ['label' => $supplier->name],
    ]" />

    @include('store.stock._stock-ui')

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <span class="app-stat-icon gx-stock-hero-icon"><i class="bi bi-shop" aria-hidden="true"></i></span>
                <div>
                    <div class="app-hero-eyebrow">General Stock Supplier</div>
                    <h3 class="app-hero-title mb-0">{{ $supplier->name }}</h3>
                    <p class="app-hero-copy mb-0">
                        @if($supplier->is_active)
                            Active — offered in the Record Purchase dropdown.
                        @else
                            Inactive — hidden from the Record Purchase dropdown.
                        @endif
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                @if($canEdit)
                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#supplierEditModal"
                            data-supplier="{{ json_encode($supplier->editPayload()) }}"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit Supplier</button>
                @endif
                <a href="{{ $backUrl ?? route('store.stock.setup', ['tab' => 'suppliers']) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to {{ $backLabel ?? 'Suppliers' }}
                </a>
            </div>
        </div>
    </div>

    @include('store._flash')

    <div class="row g-4">

        {{-- ---------------- Contact details ---------------- --}}
        <div class="col-12 col-xl-4">
            <div class="card gx-stock-card">
                <div class="gx-stock-card-body">
                    <div class="d-flex align-items-center justify-content-between mb-3">
                        <h5 class="mb-0">Contact Details</h5>
                        @if($canEdit)
                            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#supplierEditModal"
                                    data-supplier="{{ json_encode($supplier->editPayload()) }}"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</button>
                        @endif
                    </div>

                    @php
                        $contactRows = [
                            ['bi-person', 'Contact person', $supplier->contact_person],
                            ['bi-telephone', 'Phone', $supplier->phone],
                            ['bi-envelope', 'Email', $supplier->email],
                            ['bi-geo-alt', 'Address', $supplier->address],
                        ];
                        $bankRows = [
                            ['Bank', trim(($supplier->bank_name ?: '').($supplier->bank_branch ? ', '.$supplier->bank_branch : ''), ', ')],
                            ['Account name', $supplier->bank_account_name],
                            ['Account number', $supplier->bank_account_number],
                            ['Routing number', $supplier->bank_routing_number],
                            ['SWIFT code', $supplier->bank_swift_code],
                        ];
                    @endphp
                    <dl class="mb-0">
                        @foreach($contactRows as [$icon, $label, $value])
                            <div class="d-flex gap-3 py-2 border-bottom">
                                <i class="bi {{ $icon }} text-muted" aria-hidden="true"></i>
                                <div class="min-w-0">
                                    <dt class="small text-muted fw-normal">{{ $label }}</dt>
                                    <dd class="mb-0 fw-semibold text-slate-900" style="overflow-wrap:anywhere;">{{ $value ?: '—' }}</dd>
                                </div>
                            </div>
                        @endforeach
                    </dl>

                    <h6 class="mt-4 mb-2"><i class="bi bi-bank me-1" aria-hidden="true"></i>Bank Details</h6>
                    <dl class="mb-0">
                        @foreach($bankRows as [$label, $value])
                            <div class="d-flex justify-content-between gap-3 py-2 border-bottom small">
                                <dt class="text-muted fw-normal">{{ $label }}</dt>
                                <dd class="mb-0 fw-semibold text-end" style="overflow-wrap:anywhere;">{{ $value ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                </div>
            </div>
        </div>

        {{-- ---------------- Purchase history ---------------- --}}
        <div class="col-12 col-xl-8">
            <div class="card gx-stock-card">
                <div class="gx-stock-card-body">
                    <h5 class="mb-1">Purchase History</h5>
                    <p class="gx-stock-help mb-3">
                        Every General Stock receiving recorded against this supplier. Read-only —
                        record a purchase from the Receiving screen.
                    </p>

                    @if($purchases->isNotEmpty())
                        <div class="row g-3 mb-4">
                            <div class="col-6 col-md-3">
                                <div class="gx-stock-help">Item lines</div>
                                <div class="fw-bold fs-5 text-slate-900">{{ number_format($summary['lines']) }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="gx-stock-help">Deliveries</div>
                                <div class="fw-bold fs-5 text-slate-900">{{ number_format($summary['deliveries']) }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="gx-stock-help">Total value</div>
                                <div class="fw-bold fs-5 text-slate-900">{{ $money($summary['total']) }}</div>
                            </div>
                            <div class="col-6 col-md-3">
                                <div class="gx-stock-help">Last purchase</div>
                                <div class="fw-bold fs-5 text-slate-900">{{ $fmt($summary['last_date']) }}</div>
                            </div>
                        </div>
                    @endif

                    <div class="table-responsive">
                        <table class="table gx-stock-table align-middle mb-0">
                            <thead>
                                <tr>
                                    <th>Item</th>
                                    <th style="min-width:130px;">GRN No</th>
                                    <th>Challan No</th>
                                    <th>Challan Date</th>
                                    <th class="text-end">Qty</th>
                                    <th class="text-end">Rate</th>
                                    <th class="text-end">Amount</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($purchases as $purchase)
                                    <tr>
                                        <td class="fw-semibold text-slate-900">
                                            {{ optional($purchase->stockItem)->name ?: '—' }}
                                            @if(optional($purchase->stockItem)->uom)
                                                <span class="gx-stock-spec">{{ $purchase->stockItem->uom }}</span>
                                            @endif
                                        </td>
                                        <td>{{ $purchase->rv_no ?: '—' }}</td>
                                        <td class="small">{{ $purchase->challan_no ?: '—' }}</td>
                                        <td class="small">{{ $fmt($purchase->purchase_date) }}</td>
                                        <td class="text-end">{{ $qty($purchase->qty) }}</td>
                                        <td class="text-end">{{ $money($purchase->unit_price) }}</td>
                                        <td class="text-end fw-semibold">{{ $money((float) $purchase->qty * (float) $purchase->unit_price) }}</td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="7" class="gx-stock-empty">
                                            <span class="gx-stock-empty-icon"><i class="bi bi-truck" aria-hidden="true"></i></span>
                                            <div class="gx-stock-empty-title">Nothing purchased from this supplier yet</div>
                                            <div class="gx-stock-empty-hint">
                                                Receivings recorded before the supplier list was linked keep only a
                                                typed name, so they do not appear here.
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                            @if($purchases->isNotEmpty())
                                <tfoot>
                                    <tr>
                                        <td colspan="6" class="text-end gx-stock-total-label">Total-</td>
                                        <td class="text-end fw-bold">{{ $money($summary['total']) }}</td>
                                    </tr>
                                </tfoot>
                            @endif
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>
@if($canEdit)
    @include('store.stock._supplier-edit-modal')
@endif
@endsection
