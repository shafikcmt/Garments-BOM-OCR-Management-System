@extends('layouts.app')

@section('styles')
<style>
    .payment-request-table-wrap { overflow: visible; }
    /* Floating bar shown while rows are ticked. */
    .pra-select-bar {
        position: fixed; left: 50%; bottom: 24px; transform: translateX(-50%); z-index: 1040;
        display: flex; align-items: center; justify-content: space-between; gap: 28px;
        min-width: 360px; max-width: calc(100vw - 32px);
        padding: 10px 14px 10px 12px; border-radius: 16px;
        background: #0f1b4d; color: #fff; box-shadow: 0 14px 38px rgba(15, 27, 77, .38);
    }
    .pra-select-bar[hidden] { display: none; }
    .pra-select-info { display: flex; align-items: center; gap: 12px; }
    .pra-select-count {
        display: inline-flex; align-items: center; justify-content: center;
        min-width: 34px; height: 34px; padding: 0 8px; border-radius: 10px;
        background: #2f5bea; font-weight: 800; font-size: 15px;
    }
    .payment-request-table { width: 100%; table-layout: fixed; min-width: 0; }
    .payment-request-table th,
    .payment-request-table td {
        line-height: 1.18;
        padding: .48rem .32rem;
        vertical-align: middle;
        overflow: hidden;
        text-overflow: ellipsis;
    }
    .payment-request-table thead th {
        /* Wrap long headers onto two lines instead of cutting them ("PAY TE…"). */
        white-space: normal;
        text-overflow: clip;
        overflow-wrap: anywhere;
        vertical-align: bottom;
        font-size: .66rem;
        line-height: 1.2;
        letter-spacing: .01em;
        text-transform: uppercase;
        color: #1c2d5a;
    }
    .payment-request-table tbody td {
        white-space: nowrap;
        font-size: .68rem;
    }
    .payment-request-table .payment-code { font-size: .62rem; }
    .payment-request-table .comments-cell { max-width: 1px; }
    .payment-request-table .row-create-btn {
        font-size: .62rem;
        padding: .25rem .42rem;
        white-space: nowrap;
    }
    @media (max-width: 1199.98px) {
        .payment-request-table thead th { font-size: .62rem; letter-spacing: 0; }
        .payment-request-table tbody td { font-size: .62rem; }
        .payment-request-table th, .payment-request-table td { padding: .38rem .22rem; }
        .payment-request-table .payment-code { font-size: .56rem; }
        .payment-request-table .row-create-btn { font-size: .55rem; padding: .22rem .32rem; }
    }
    /* Tablet and phone: keep the table at a readable width and let the card scroll sideways
       instead of clipping the right-hand columns (including Action). */
    @media (max-width: 991.98px) {
        .payment-request-table-wrap { overflow-x: auto; -webkit-overflow-scrolling: touch; }
        .payment-request-table { min-width: 980px; }
    }
</style>
@endsection

@section('content')
@php
    $filterOptions = $filterOptions ?? [];
    $activeFilters = $activeFilters ?? [];
    $filterCards = [
        ['label' => 'Shipment Month', 'name' => 'shipment_month', 'list' => 'shipmentMonthOptions', 'options' => $filterOptions['shipment_months'] ?? []],
        ['label' => 'Vendor Type', 'name' => 'vendor_type', 'list' => 'vendorTypeOptions', 'options' => $filterOptions['vendor_types'] ?? []],
        ['label' => 'Final Status', 'name' => 'final_status', 'list' => 'finalStatusOptions', 'options' => $filterOptions['final_statuses'] ?? []],
        ['label' => 'Payment Term', 'name' => 'payment_term', 'list' => 'paymentTermOptions', 'options' => $filterOptions['payment_terms'] ?? []],
        ['label' => 'Payment Status', 'name' => 'payment_status', 'list' => 'paymentStatusOptions', 'options' => $filterOptions['payment_statuses'] ?? []],
        ['label' => 'Buyer', 'name' => 'buyer', 'list' => 'buyerOptions', 'options' => $filterOptions['buyers'] ?? []],
        ['label' => 'Season', 'name' => 'season', 'list' => 'seasonOptions', 'options' => $filterOptions['seasons'] ?? []],
        ['label' => 'Supplier / Vendor', 'name' => 'supplier', 'list' => 'supplierOptions', 'options' => $filterOptions['suppliers'] ?? []],
        ['label' => 'Material Type', 'name' => 'material_type', 'list' => 'materialTypeOptions', 'options' => $filterOptions['material_types'] ?? []],
        ['label' => 'PI Status', 'name' => 'pi_status', 'list' => 'piStatusOptions', 'options' => $filterOptions['pi_statuses'] ?? []],
        ['label' => 'PO Number', 'name' => 'po_no', 'list' => 'poNoOptions', 'options' => $filterOptions['po_numbers'] ?? []],
        ['label' => 'PI Number', 'name' => 'pi_number', 'list' => 'piNumberOptions', 'options' => $filterOptions['pi_numbers'] ?? []],
    ];
    $dateFilters = [
        ['label' => 'Contract Shipment', 'name' => 'contract_shipment'],
        ['label' => 'Committed Ex Mill', 'name' => 'committed_ex_mill'],
        ['label' => 'PCD Required', 'name' => 'pcd_required'],
        ['label' => 'Payment Required Date', 'name' => 'payment_required_date'],
    ];

    // Colour-coded status badges for the Payment Request List.
    $statusBadge = [
        'draft' => 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle',
        'pending_check' => 'bg-info-subtle text-info-emphasis border border-info-subtle',
        'pending_approval' => 'bg-warning-subtle text-warning-emphasis border border-warning-subtle',
        'approved' => 'bg-success-subtle text-success-emphasis border border-success-subtle',
        'rejected' => 'bg-danger-subtle text-danger-emphasis border border-danger-subtle',
        'cancelled' => 'bg-dark-subtle text-dark-emphasis border border-dark-subtle',
    ];
    $statusLabel = fn ($status) => \Illuminate\Support\Str::headline((string) $status);
@endphp

<div class="container-fluid py-2">
    @include('pra._head', ['active' => $activeTab])

    @if(session('success'))
        <div class="alert alert-success rounded-4 border-0 shadow-sm">{{ session('success') }}</div>
    @endif
    @if(session('warning'))
        <div class="alert alert-warning rounded-4 border-0 shadow-sm">{{ session('warning') }}</div>
    @endif

    <div class="mt-3" data-pra-pane="pending" @if($activeTab !== 'pending') hidden @endif>
    <div class="d-flex flex-wrap gap-2 mb-3">
        <div class="card border-0 shadow-sm flex-fill" style="border-radius:12px;min-width:160px;">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width:36px;height:36px;background:#eff6ff;color:#2563eb;font-size:16px;"><i class="bi bi-currency-dollar" aria-hidden="true"></i></div>
                <div><div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.04em;">PI Amount</div><div style="font-size:1.15rem;font-weight:800;color:#0f172a;letter-spacing:-.03em;">{{ number_format((float) ($kpis['total_pi_amount'] ?? 0), 2) }}</div></div>
            </div>
        </div>
        <div class="card border-0 shadow-sm flex-fill" style="border-radius:12px;min-width:140px;">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width:36px;height:36px;background:#f0fdf4;color:#15803d;font-size:16px;"><i class="bi bi-file-earmark-check" aria-hidden="true"></i></div>
                <div><div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.04em;">PO Count</div><div style="font-size:1.15rem;font-weight:800;color:#0f172a;letter-spacing:-.03em;">{{ $kpis['total_po_count'] ?? 0 }}</div></div>
            </div>
        </div>
        @php
            $totalBudget = (float) ($kpis['total_budget'] ?? 0);
            $totalSavings = (float) ($kpis['total_savings'] ?? 0);
            $kpiOverBudget = $totalBudget > 0 && $totalSavings < 0;
        @endphp
        <div class="card border-0 shadow-sm flex-fill" style="border-radius:12px;min-width:200px;{{ $kpiOverBudget ? 'background:#fff5f5;box-shadow:0 0 0 1px #fecaca inset;' : '' }}">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width:36px;height:36px;background:{{ $kpiOverBudget ? '#fff1f2' : '#fef9ec' }};color:{{ $kpiOverBudget ? '#e11d48' : '#b45309' }};font-size:16px;"><i class="bi {{ $kpiOverBudget ? 'bi-exclamation-triangle-fill' : 'bi-bar-chart' }}"></i></div>
                <div><div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.04em;">Budget / Savings @if($kpiOverBudget)<span class="text-danger">· Over budget</span>@endif</div><div style="font-size:1rem;font-weight:800;color:{{ $kpiOverBudget ? '#e11d48' : '#0f172a' }};letter-spacing:-.03em;">{{ number_format($totalBudget, 2) }} <span style="color:#cbd5e1;">/</span> {{ number_format($totalSavings, 2) }}</div></div>
            </div>
        </div>
        <div class="card border-0 shadow-sm flex-fill" style="border-radius:12px;min-width:180px;">
            <div class="card-body p-3 d-flex align-items-center gap-3">
                <div class="d-flex align-items-center justify-content-center rounded-3 flex-shrink-0" style="width:36px;height:36px;background:#fff1f2;color:#e11d48;font-size:16px;"><i class="bi bi-calendar-check" aria-hidden="true"></i></div>
                <div><div style="font-size:11px;font-weight:700;color:#94a3b8;text-transform:uppercase;letter-spacing:.04em;">Earliest Pay. Required</div><div style="font-size:1rem;font-weight:800;color:#0f172a;letter-spacing:-.03em;">{{ $kpis['earliest_payment_required_date'] ?: '—' }}</div></div>
            </div>
        </div>
    </div>

    </div>

    <div class="card border-0 shadow-sm mb-3" style="border-radius:var(--gx-radius);overflow:hidden;" data-pra-pane="pending" @if($activeTab !== 'pending') hidden @endif>
        <form method="GET" action="{{ route('supply_chain.payment_requests.index') }}">
            <div class="d-flex flex-wrap align-items-center gap-2 p-3 border-bottom" style="background:#f8fafc;">
                <span class="fw-bold text-slate-900 me-1" style="font-size:13px;white-space:nowrap;">Filters</span>
                @if(count($activeFilters))
                    <span class="badge rounded-pill text-bg-primary">{{ count($activeFilters) }} active</span>
                @endif
                <div class="ms-auto d-flex gap-2 flex-wrap align-items-center">
                    <button type="submit" class="btn btn-primary btn-sm px-3" style="min-height:32px;"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
                    <a href="{{ route('supply_chain.payment_requests.index') }}" class="btn btn-outline-secondary btn-sm" style="min-height:32px;">Reset</a>
                    <button type="button" class="btn btn-outline-secondary btn-sm" style="min-height:32px;" data-bs-toggle="collapse" data-bs-target="#advancedFilters" aria-expanded="false">
                        <i class="bi bi-sliders me-1" aria-hidden="true"></i>Advanced
                    </button>
                </div>
            </div>

            {{-- Primary filters row --}}
            <div class="d-flex flex-wrap gap-2 align-items-end p-3" style="background:#fff;">
                <div style="min-width:180px;flex:1 1 180px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Buyer</label>
                    <input list="buyerOptions" name="buyer" value="{{ request('buyer') }}" class="form-control form-control-sm" placeholder="All buyers" style="min-height:34px;">
                    <datalist id="buyerOptions">
                        @foreach($filterOptions['buyers'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                    </datalist>
                </div>
                <div style="min-width:180px;flex:1 1 180px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Supplier / Vendor</label>
                    <input list="supplierOptions" name="supplier" value="{{ request('supplier') }}" class="form-control form-control-sm" placeholder="All suppliers" style="min-height:34px;">
                    <datalist id="supplierOptions">
                        @foreach($filterOptions['suppliers'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                    </datalist>
                </div>
                <div style="min-width:150px;flex:1 1 150px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Season</label>
                    <input list="seasonOptions" name="season" value="{{ request('season') }}" class="form-control form-control-sm" placeholder="All seasons" style="min-height:34px;">
                    <datalist id="seasonOptions">
                        @foreach($filterOptions['seasons'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                    </datalist>
                </div>
                <div style="min-width:140px;flex:1 1 140px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">PI Status</label>
                    <input list="piStatusOptions" name="pi_status" value="{{ request('pi_status') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                    <datalist id="piStatusOptions">
                        @foreach($filterOptions['pi_statuses'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                    </datalist>
                </div>
                <div style="min-width:140px;flex:1 1 140px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Payment Status</label>
                    <input list="paymentStatusOptions" name="payment_status" value="{{ request('payment_status') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                    <datalist id="paymentStatusOptions">
                        @foreach($filterOptions['payment_statuses'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                    </datalist>
                </div>
                <div style="min-width:270px;flex:1 1 270px;">
                    <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Payment Required Date</label>
                    <div class="d-flex gap-1">
                        <input type="date" name="payment_required_date_from" aria-label="From" value="{{ request('payment_required_date_from') }}" class="form-control form-control-sm" style="min-height:34px;">
                        <input type="date" name="payment_required_date_to" aria-label="To" value="{{ request('payment_required_date_to') }}" class="form-control form-control-sm" style="min-height:34px;">
                    </div>
                </div>
            </div>

            {{-- Advanced filters (collapsed) --}}
            @php
                // Open when one of its filters is in use, so an active filter is never out of sight.
                $moreFilters = collect(['shipment_month', 'vendor_type', 'final_status', 'payment_term', 'material_type', 'po_no', 'pi_number'])
                    ->merge(collect($dateFilters)->pluck('name')->reject(fn ($name) => $name === 'payment_required_date')->flatMap(fn ($name) => [$name . '_from', $name . '_to']))
                    ->contains(fn ($name) => filled(request($name)));
            @endphp
            <div class="collapse {{ $moreFilters ? 'show' : '' }}" id="advancedFilters">
                <div class="d-flex flex-wrap gap-2 align-items-end p-3 pt-0" style="background:#fff;border-top:1px solid #f1f5f9;">
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Shipment Month</label>
                        <input list="shipmentMonthOptions" name="shipment_month" value="{{ request('shipment_month') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="shipmentMonthOptions">
                            @foreach($filterOptions['shipment_months'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Vendor Type</label>
                        <input list="vendorTypeOptions" name="vendor_type" value="{{ request('vendor_type') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="vendorTypeOptions">
                            @foreach($filterOptions['vendor_types'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Final Status</label>
                        <input list="finalStatusOptions" name="final_status" value="{{ request('final_status') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="finalStatusOptions">
                            @foreach($filterOptions['final_statuses'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Payment Term</label>
                        <input list="paymentTermOptions" name="payment_term" value="{{ request('payment_term') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="paymentTermOptions">
                            @foreach($filterOptions['payment_terms'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">Material Type</label>
                        <input list="materialTypeOptions" name="material_type" value="{{ request('material_type') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="materialTypeOptions">
                            @foreach($filterOptions['material_types'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">PO Number</label>
                        <input list="poNoOptions" name="po_no" value="{{ request('po_no') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="poNoOptions">
                            @foreach($filterOptions['po_numbers'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    <div style="min-width:140px;flex:1 1 140px;">
                        <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">PI Number</label>
                        <input list="piNumberOptions" name="pi_number" value="{{ request('pi_number') }}" class="form-control form-control-sm" placeholder="All" style="min-height:34px;">
                        <datalist id="piNumberOptions">
                            @foreach($filterOptions['pi_numbers'] ?? [] as $option)<option value="{{ $option }}"></option>@endforeach
                        </datalist>
                    </div>
                    {{-- Remaining date filters except payment_required_date (already shown above) --}}
                    @foreach($dateFilters as $field)
                        @if($field['name'] !== 'payment_required_date')
                        <div style="min-width:270px;flex:1 1 270px;">
                            <label class="form-label mb-1" style="font-size:11px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:.04em;">{{ $field['label'] }}</label>
                            <div class="d-flex gap-1">
                                <input type="date" name="{{ $field['name'] }}_from" aria-label="From" value="{{ request($field['name'] . '_from') }}" class="form-control form-control-sm" style="min-height:34px;">
                                <input type="date" name="{{ $field['name'] }}_to" aria-label="To" value="{{ request($field['name'] . '_to') }}" class="form-control form-control-sm" style="min-height:34px;">
                            </div>
                        </div>
                        @endif
                    @endforeach
                </div>
            </div>

            @if(count($activeFilters))
                <div class="d-flex flex-wrap gap-2 px-3 pb-3" style="background:#fff;">
                    @foreach($activeFilters as $label => $value)
                        <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle" style="font-size:11px;">{{ $label }}: {{ $value }}</span>
                    @endforeach
                </div>
            @endif
        </form>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden mb-4" id="pending-pi-payment" data-pra-pane="pending" @if($activeTab !== 'pending') hidden @endif>
        <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold mb-0">Pending PI Payment <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle ms-1">{{ $pendingRows->total() }}</span></h6>
                <div class="small text-muted">POs already sent for approval are hidden here. Use <strong>Preview</strong> on a row for one PO, or tick several rows (any vendors) to put them in one PRA.</div>
            </div>
        </div>

        {{-- ONE PRA FOR SEVERAL ROWS. Tick rows (any vendors) and a floating bar
             appears with the count, vendors and total. The Preview button on a row
             still makes a PRA for that one PO. Ticks are per page. --}}
        <form method="GET" action="{{ route('supply_chain.payment_requests.preview') }}" id="praBulkForm" class="pra-select-bar" hidden>
            <div class="pra-select-info">
                <span class="pra-select-count" id="praSelectedCount">0</span>
                <div class="lh-sm">
                    <div class="fw-semibold" id="praSelectionTitle">rows selected</div>
                    <div class="small opacity-75" id="praSelectionHint"></div>
                </div>
            </div>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-sm btn-link text-white text-decoration-none" id="praSelectClear">Clear</button>
                <button type="submit" class="btn btn-light btn-sm fw-semibold px-3" id="praBulkBtn" disabled>
                    <i class="bi bi-eye me-1" aria-hidden="true"></i>Preview PRA
                </button>
            </div>
        </form>
        <div class="payment-request-table-wrap">
            <table class="table table-hover align-middle mb-0 payment-request-table">
                <colgroup>
                    <col style="width:3%">
                    <col style="width:10%">
                    <col style="width:7%">
                    <col style="width:7%">
                    <col style="width:7%">
                    <col style="width:9%">
                    <col style="width:10%">
                    <col style="width:7%">
                    <col style="width:8%">
                    <col style="width:8%">
                    <col style="width:6%">
                    <col style="width:9%">
                    <col style="width:9%">
                </colgroup>
                <thead class="table-light">
                    <tr>
                        <th class="text-center"><input type="checkbox" class="form-check-input" id="praSelectAll" aria-label="Select all rows on this page"></th>
                        <th title="Vendor Name">Vendor</th>
                        <th title="Style">Style</th>
                        <th title="PCD Required">PCD Req.</th>
                        <th title="Payment Term">Pay Term</th>
                        <th title="Material PO Number">PO No.</th>
                        <th title="Material PI Number">PI No.</th>
                        <th title="Material Type">Mat Type</th>
                        <th title="Contract Shipment">Cont. Ship</th>
                        <th title="Committed Ex Mill">Ex Mill</th>
                        <th title="Comments">Comments</th>
                        <th class="text-end" title="PI Amount (USD)">PI Amt USD</th>
                        <th class="text-end" title="Action">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($pendingRows as $row)
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input pra-row-check" value="{{ $row['booking_po_id'] }}" data-amount="{{ (float) ($row['pi_amount'] ?? 0) }}"
                                       data-vendor="{{ \Illuminate\Support\Str::lower(trim((string) $row['supplier_name'])) }}"
                                       data-vendor-name="{{ $row['supplier_name'] ?: '-' }}"
                                       aria-label="Select PO {{ $row['po_no'] ?: '' }}">
                            </td>
                            <td title="{{ $row['supplier_name'] ?: '-' }}">
                                <div class="fw-semibold text-truncate">{{ $row['supplier_name'] ?: '-' }}</div>
                                <div class="text-muted small text-truncate" title="{{ ($row['buyer_name'] ?: '-') . ' · ' . ($row['season_name'] ?: '-') }}">{{ $row['buyer_name'] ?: '-' }} · {{ $row['season_name'] ?: '-' }}</div>
                            </td>
                            <td title="{{ $row['style_name'] ?: '-' }}">{{ $row['style_name'] ?: '-' }}</td>
                            <td title="{{ $row['pcd_required'] ?: '-' }}">{{ $row['pcd_required'] ?: '-' }}</td>
                            <td title="{{ $row['payment_term'] ?: '-' }}">{{ $row['payment_term'] ?: '-' }}</td>
                            <td class="fw-bold payment-code" title="{{ $row['po_no'] ?: '-' }}">{{ $row['po_no'] ?: '-' }}</td>
                            <td class="fw-bold payment-code" title="{{ $row['pi_number'] ?: '-' }}">{{ $row['pi_number'] ?: '-' }}</td>
                            <td title="{{ $row['material_type'] ?: '-' }}">{{ $row['material_type'] ?: '-' }}</td>
                            <td title="{{ $row['contract_shipment'] ?: '-' }}">{{ $row['contract_shipment'] ?: '-' }}</td>
                            <td title="{{ $row['committed_ex_mill'] ?: '-' }}">{{ $row['committed_ex_mill'] ?: '-' }}</td>
                            <td class="comments-cell" title="{{ $row['remarks'] ?: '(blank)' }}">{{ $row['remarks'] ?: '(blank)' }}</td>
                            @php
                                $rowBudget = (float) ($row['budget'] ?? 0);
                                $rowPi = (float) ($row['pi_amount'] ?? 0);
                                $rowOverBudget = $rowBudget > 0 && $rowPi > $rowBudget;
                                $rowOverBy = $rowOverBudget ? $rowPi - $rowBudget : 0;
                            @endphp
                            <td class="text-end fw-bold" title="{{ number_format($rowPi, 2) }}{{ $rowOverBudget ? ' — Over budget by ' . number_format($rowOverBy, 2) . ' (Budget ' . number_format($rowBudget, 2) . ')' : '' }}">
                                {{ number_format($rowPi, 2) }}
                                @if($rowOverBudget)
                                    <span class="badge rounded-pill text-bg-danger ms-1" style="font-size:.5rem;padding:.18em .4em;" title="PI Amount exceeds allocated Budget ({{ number_format($rowBudget, 2) }}) by {{ number_format($rowOverBy, 2) }}"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i></span>
                                @endif
                            </td>
                            <td class="text-end">
                                <form method="GET" action="{{ route('supply_chain.payment_requests.preview') }}" class="m-0 d-inline-block pra-preview-form"
                                      data-over-budget="{{ $rowOverBudget ? '1' : '0' }}"
                                      data-po="{{ $row['po_no'] ?: '-' }}"
                                      data-budget="{{ number_format($rowBudget, 2, '.', '') }}"
                                      data-pi="{{ number_format($rowPi, 2, '.', '') }}"
                                      data-over="{{ number_format($rowOverBy, 2, '.', '') }}">
                                    <input type="hidden" name="booking_po_ids[]" value="{{ $row['booking_po_id'] }}">
                                    <button type="submit" class="btn btn-sm btn-primary rounded-pill row-create-btn" title="Preview payment request approval for this PO">
                                        <i class="bi bi-eye" aria-hidden="true"></i>
                                        <span class="ms-1">Preview</span>
                                    </button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="13" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2" aria-hidden="true"></i>
                                No pending PI payment rows found. Verify PI Number, Payment Status, and Payment Doc No headers in the workspace.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
                @if($pendingRows->count())
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="11" class="text-end">Grand Total</th>
                            <th class="text-end">{{ number_format((float) ($kpis['total_pi_amount'] ?? 0), 2) }}</th>
                            <th></th>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="card-footer bg-white border-0">
            {{ $pendingRows->links() }}
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" id="payment-request-list" data-pra-pane="requests" @if($activeTab !== 'requests') hidden @endif>
        <div class="card-header bg-white border-0 py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0">Payment Request List <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle ms-1">{{ $paymentRequests->total() }}</span></h6>

            {{-- PRINT SEVERAL PRAs AS ONE SHEET. Tick two or more PRAs and open them as
                 one combined PRA (any mix of vendors) to print or save as PDF /
                 Excel. Read-only: nothing is created, changed or closed. --}}
            <form method="GET" action="{{ route('supply_chain.payment_requests.combined') }}" id="praCombineForm" class="d-flex flex-wrap align-items-center gap-2 m-0">
                <span class="small text-muted"><span id="praCombineCount">0</span> selected</span>
                <button type="submit" class="btn btn-sm btn-primary" id="praCombineBtn" disabled>
                    <i class="bi bi-printer me-1" aria-hidden="true"></i>Preview / Print Selected
                </button>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="width:34px;"></th>
                        <th>Request No</th>
                        <th>Supplier</th>
                        <th>Buyer</th>
                        <th>Season</th>
                        <th class="text-end">Total PI Amount</th>
                        <th>Status</th>
                        <th>Created By</th>
                        <th>Created At</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($paymentRequests as $paymentRequest)
                        <tr>
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input pra-combine-check" value="{{ $paymentRequest->id }}"
                                       aria-label="Select {{ $paymentRequest->request_no }}">
                            </td>
                            <td class="fw-bold">
                                {{ $paymentRequest->request_no }}
                            </td>
                            <td>{{ $paymentRequest->supplier_name ?: '-' }}</td>
                            <td>{{ $paymentRequest->buyer_name ?: '-' }}</td>
                            <td>{{ $paymentRequest->season_name ?: '-' }}</td>
                            <td class="text-end fw-bold">{{ number_format((float) $paymentRequest->total_pi_amount, 2) }}</td>
                            <td><span class="badge rounded-pill {{ $statusBadge[$paymentRequest->status] ?? 'bg-secondary-subtle text-secondary-emphasis border border-secondary-subtle' }}">{{ $statusLabel($paymentRequest->status) }}</span></td>
                            <td>{{ optional($paymentRequest->createdBy)->name ?: '-' }}</td>
                            <td>{{ optional($paymentRequest->created_at)->format('Y-m-d H:i') }}</td>
                            <td class="text-end">
                                <div class="d-inline-flex gap-1 justify-content-end flex-nowrap">
                                    <a href="{{ route('supply_chain.payment_requests.show', $paymentRequest) }}" class="btn btn-sm btn-outline-primary rounded-pill px-3" title="View this PRA">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>View
                                    </a>
                                    <a href="{{ route('supply_chain.payment_requests.download_pdf', $paymentRequest) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-danger rounded-pill px-3" title="Open PDF preview">
                                        <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF
                                    </a>
                                    <a href="{{ route('supply_chain.payment_requests.download_excel', $paymentRequest) }}" class="btn btn-sm btn-outline-success rounded-pill px-3" title="Download Excel">
                                        <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel
                                    </a>
                                    @if(auth()->user()->hasRole('admin') && $paymentRequest->canBeDeleted())
                                        <form method="POST" action="{{ route('admin.payment_requests.destroy', $paymentRequest) }}" onsubmit="return confirm('Delete {{ $paymentRequest->request_no }} permanently? This cannot be undone.');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger rounded-pill px-3"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="text-center py-4 text-muted">No payment request created yet.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="card-footer bg-white border-0">
            {{ $paymentRequests->links() }}
        </div>
    </div>
</div>

{{-- Over-budget confirmation (non-blocking): shown only when a PO's PI Amount exceeds its allocated Budget. --}}
<div class="modal fade" id="overBudgetModal" tabindex="-1" aria-labelledby="overBudgetModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content" style="border-radius:var(--gx-radius);">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title text-danger" id="overBudgetModalLabel"><i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>Budget Exceeded</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted small mb-3">This PO's PI Amount is higher than its allocated Budget. You can still continue and create the PRA for approval.</p>
                <div class="border rounded-3 p-3" style="background:#fff8f8;">
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">PO No.</span><span class="fw-bold" id="obPo">-</span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">Allocated Budget</span><span class="fw-semibold">$ <span id="obBudget">0.00</span></span></div>
                    <div class="d-flex justify-content-between py-1"><span class="text-muted">PI Amount</span><span class="fw-semibold">$ <span id="obPi">0.00</span></span></div>
                    <div class="d-flex justify-content-between py-1 border-top mt-1 pt-2"><span class="fw-bold text-danger">Over by</span><span class="fw-bold text-danger">$ <span id="obOver">0.00</span></span></div>
                </div>
            </div>
            <div class="modal-footer border-0">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="overBudgetContinue"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i>Continue Anyway</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        // --- Tabs whose list is already on this page switch without a reload ------
        const panes = Array.from(document.querySelectorAll('[data-pra-pane]'));
        const tabs = Array.from(document.querySelectorAll('[data-pra-tab]'));
        const showPane = function (name) {
            panes.forEach(function (pane) { pane.hidden = pane.dataset.praPane !== name; });
            tabs.forEach(function (tab) {
                if (tab.dataset.praTab === name) { tab.setAttribute('aria-current', 'page'); } else { tab.removeAttribute('aria-current'); }
            });
        };
        tabs.forEach(function (tab) {
            if (!panes.some(function (pane) { return pane.dataset.praPane === tab.dataset.praTab; })) return;
            tab.addEventListener('click', function (event) {
                if (event.ctrlKey || event.metaKey || event.shiftKey) return;
                event.preventDefault();
                showPane(tab.dataset.praTab);
                // Keep the filters in the address, so a refresh shows the same thing.
                const url = new URL(window.location.href);
                url.searchParams.set('tab', tab.dataset.praTab);
                url.hash = '';
                history.replaceState(null, '', url);
            });
        });
        // Bookmarks from before the tabs.
        if (window.location.hash === '#payment-request-list') showPane('requests');

        // --- Preview / print several existing PRAs as one sheet -----------------
        const combineForm = document.getElementById('praCombineForm');
        if (combineForm) {
            const combineChecks = Array.from(document.querySelectorAll('.pra-combine-check'));
            const combineBtn = document.getElementById('praCombineBtn');
            const combineCount = document.getElementById('praCombineCount');
            const refreshCombine = function () {
                const picked = combineChecks.filter(function (c) { return c.checked; });
                combineCount.textContent = picked.length;
                combineBtn.disabled = picked.length < 2;
            };
            combineChecks.forEach(function (c) { c.addEventListener('change', refreshCombine); });
            combineForm.addEventListener('submit', function () {
                combineForm.querySelectorAll('input[name="ids[]"]').forEach(function (n) { n.remove(); });
                combineChecks.filter(function (c) { return c.checked; }).forEach(function (c) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'ids[]';
                    input.value = c.value;
                    combineForm.appendChild(input);
                });
            });
            refreshCombine();
        }

        // --- Select rows for one PRA (any vendors) -------------------------------
        const bulkForm = document.getElementById('praBulkForm');
        if (bulkForm) {
            const checks = Array.from(document.querySelectorAll('.pra-row-check'));
            const selectAll = document.getElementById('praSelectAll');
            const bulkBtn = document.getElementById('praBulkBtn');
            const countEl = document.getElementById('praSelectedCount');
            const titleEl = document.getElementById('praSelectionTitle');
            const hintEl = document.getElementById('praSelectionHint');
            const fmtMoney = function (n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

            const refresh = function () {
                const picked = checks.filter(function (c) { return c.checked; });
                const vendors = new Set(picked.map(function (c) { return c.dataset.vendor; }));
                const total = picked.reduce(function (sum, c) { return sum + Number(c.dataset.amount || 0); }, 0);

                bulkForm.hidden = picked.length === 0;
                countEl.textContent = picked.length;
                titleEl.textContent = picked.length === 1 ? 'row selected' : 'rows selected';
                bulkBtn.disabled = picked.length < 2;
                hintEl.textContent = picked.length < 2
                    ? 'Tick one more row, or use Preview on the row'
                    : vendors.size + (vendors.size === 1 ? ' vendor' : ' vendors') + ' · ' + fmtMoney(total);

                if (selectAll) {
                    selectAll.checked = checks.length > 0 && picked.length === checks.length;
                }
            };

            checks.forEach(function (c) { c.addEventListener('change', refresh); });
            if (selectAll) {
                selectAll.addEventListener('change', function () {
                    checks.forEach(function (c) { c.checked = selectAll.checked; });
                    refresh();
                });
            }
            document.getElementById('praSelectClear').addEventListener('click', function () {
                checks.forEach(function (c) { c.checked = false; });
                refresh();
            });

            bulkForm.addEventListener('submit', function () {
                bulkForm.querySelectorAll('input[name="booking_po_ids[]"]').forEach(function (n) { n.remove(); });
                checks.filter(function (c) { return c.checked; }).forEach(function (c) {
                    const input = document.createElement('input');
                    input.type = 'hidden';
                    input.name = 'booking_po_ids[]';
                    input.value = c.value;
                    bulkForm.appendChild(input);
                });
            });

            refresh();
        }

        const modalEl = document.getElementById('overBudgetModal');
        if (!modalEl || !window.bootstrap) return;

        const modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        let pendingForm = null;

        const fmt = (value) => Number(value || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        document.querySelectorAll('.pra-preview-form').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                // Within-budget rows submit normally — no interruption.
                if (form.dataset.overBudget !== '1') return;

                event.preventDefault();
                pendingForm = form;
                document.getElementById('obPo').textContent = form.dataset.po || '-';
                document.getElementById('obBudget').textContent = fmt(form.dataset.budget);
                document.getElementById('obPi').textContent = fmt(form.dataset.pi);
                document.getElementById('obOver').textContent = fmt(form.dataset.over);
                modal.show();
            });
        });

        document.getElementById('overBudgetContinue').addEventListener('click', function () {
            if (!pendingForm) return;
            const form = pendingForm;
            pendingForm = null;
            modal.hide();
            form.submit(); // native submit bypasses the listener above — proceeds to Preview
        });
    });
</script>
@endsection
