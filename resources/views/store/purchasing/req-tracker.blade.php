@extends('layouts.app')

@section('title', 'Requisition Tracker')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $raw = fn ($n) => $n === null || $n === '' ? '' : rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
    $dmy = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
    $tone = ['Received' => 'success', 'Partly Received' => 'info', 'PO Issued' => 'primary', 'In CS' => 'secondary', 'Requested' => 'light', 'Pending' => 'light', 'Hold' => 'warning', 'Suspended' => 'danger'];
@endphp
<style>
    .rq-table { font-size: 12px; white-space: nowrap; }
    .rq-table thead th { position: sticky; top: 0; background: #eef2f7; z-index: 2; text-align: center; vertical-align: middle; font-weight: 700; white-space: normal; min-width: 70px; }
    .rq-table td { vertical-align: middle; }
    .rq-table td.num { text-align: right; }
    .rq-wrap { max-height: 68vh; overflow: auto; }
</style>
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'General Stock Purchasing', 'url' => route('store.purchasing.queue')], ['label' => 'Requisition Tracker']]" />

    <x-page-header icon="table" eyebrow="Supply Chain General" title="Requisition Tracker"
                   copy="Every requisition line from request to payment. Requisition, CS, PO and receiving fill in by themselves; add the payments here." />

    <x-flash />

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="list-ul" tone="primary" label="Lines" :value="$totals['lines']" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="cash-stack" tone="primary" label="Required amount" :value="$money($totals['required'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="check2-circle" tone="success" label="Amount paid" :value="$money($totals['paid'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="hourglass-split" tone="warning" label="Lines pending" :value="$totals['pending']" /></div>
    </div>

    <x-card body-class="p-3">
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-3">
                <label class="form-label small mb-1" for="rq">Search</label>
                <input type="search" id="rq" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Requisition, PO, item, supplier. Separate several with a comma.">
            </div>
            <div class="col-6 col-md-2 col-xl-1">
                <label class="form-label small mb-1" for="rm">Month</label>
                <select id="rm" name="month" class="form-select form-select-sm"><option value="">All</option>@foreach($options['months'] as $m)<option value="{{ $m }}" @selected(($filters['month'] ?? '') === $m)>{{ \Illuminate\Support\Carbon::parse($m.'-01')->format('M-Y') }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="rd">Department</label>
                <select id="rd" name="department" class="form-select form-select-sm"><option value="">All</option>@foreach($options['departments'] as $d)<option value="{{ $d }}" @selected(($filters['department'] ?? '') === $d)>{{ $d }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="rc">Category</label>
                <select id="rc" name="category" class="form-select form-select-sm"><option value="">All</option>@foreach($options['categories'] as $c)<option value="{{ $c }}" @selected(($filters['category'] ?? '') === $c)>{{ $c }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="rs">Supplier</label>
                <select id="rs" name="supplier" class="form-select form-select-sm"><option value="">All</option>@foreach($options['suppliers'] as $s)<option value="{{ $s }}" @selected(($filters['supplier'] ?? '') === $s)>{{ $s }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2 col-xl-1">
                <label class="form-label small mb-1" for="rt">Status</label>
                <select id="rt" name="status" class="form-select form-select-sm">
                    <option value="">All</option>
                    @foreach(['Pending', 'Done', 'Hold', 'Suspended'] as $s)<option value="{{ $s }}" @selected(($filters['status'] ?? '') === $s)>{{ $s }}</option>@endforeach
                </select>
            </div>
            <div class="col-6 col-md-2 col-xl-1">
                <label class="form-label small mb-1" for="rp">Payment</label>
                <select id="rp" name="pay" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="unpaid" @selected(($filters['pay'] ?? '') === 'unpaid')>Not paid</option>
                    <option value="paid" @selected(($filters['pay'] ?? '') === 'paid')>Paid</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                @if($filters)<a href="{{ route('store.purchasing.tracker.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
            </div>
        </form>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#rqTable" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy with headings</button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#rqTable" data-heads="0"><i class="bi bi-clipboard-plus me-1" aria-hidden="true"></i>Copy rows only</button>
            <a href="{{ route('store.purchasing.tracker.export', $filters) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>
            <a href="{{ route('store.purchasing.tracker.dashboard') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-bar-chart-line me-1" aria-hidden="true"></i>Summary Dashboard</a>
            @if($canEdit)
                <button type="button" class="btn btn-outline-dark btn-sm ms-auto" data-bs-toggle="collapse" data-bs-target="#rqImport"><i class="bi bi-upload me-1" aria-hidden="true"></i>Import old workbook</button>
            @endif
            <span class="acc-copy-msg w-100" data-copy-msg role="status"></span>
        </div>
        <div class="small text-muted mb-2">Copy gives the lines on this page (100 a page). Download Excel gives every line of the current filter.</div>

        @if($canEdit)
            <div class="collapse mb-3" id="rqImport">
                <form method="POST" action="{{ route('store.purchasing.tracker.import') }}" enctype="multipart/form-data" class="border rounded-3 p-3 bg-body-tertiary"
                      @if($hasImported) onsubmit="return confirm('The lines imported earlier will be replaced by this file. Payments typed on them are lost. Continue?');" @endif>
                    @csrf
                    <div class="fw-semibold mb-1">Import the old Requisition Tracker workbook</div>
                    <div class="small text-muted mb-2">Choose the .xlsx file; the sheet "Entry" is read. Department and payment names are tidied (for example "Maintanance" becomes "Maintenance"). A line with a Purchase Qty is counted as paid at Purchase Qty x Unit price, in its Procure Type.@if($hasImported) Importing again replaces the earlier import.@endif</div>
                    <div class="d-flex flex-wrap gap-2 align-items-center">
                        <input type="file" name="file" accept=".xlsx,.xlsm" class="form-control form-control-sm" style="max-width:360px;" required>
                        <button class="btn btn-dark btn-sm"><i class="bi bi-upload me-1" aria-hidden="true"></i>Import</button>
                    </div>
                </form>
            </div>
        @endif

        <div class="rq-wrap">
            <table class="table table-sm table-bordered align-middle mb-0 rq-table" id="rqTable">
                <thead>
                    <tr>
                        <th>Req. Date</th><th>Req. No</th><th>CS No</th><th>PO No</th><th>GRN</th><th>Requested By</th><th>Item Name</th><th>Unit</th><th>Specification</th>
                        <th>Department</th><th>Category</th><th>Req. Qty</th><th>Unit Price</th><th>Required Amount</th><th>Challan / Bill No</th><th>Supplier</th>
                        <th>Received Qty</th><th>Status</th><th>Completion Date</th><th>Days Given</th><th>Days Elapsed</th>
                        <th>Amount Paid</th><th>Last Paid On</th><th>Payment Type</th><th>Amount Adjusted</th><th class="no-copy">Action</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($rows as $r)
                    <tr>
                        <td>{{ $dmy($r['date']) }}</td>
                        <td class="fw-semibold">{{ $r['req_no'] }}</td>
                        <td>{{ $r['cs_no'] }}</td>
                        <td>{{ $r['po_no'] }}</td>
                        <td>{{ $r['grn'] }}</td>
                        <td>{{ $r['requested_by'] }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($r['item'], 45) }}</td>
                        <td>{{ $r['unit'] }}</td>
                        <td>{{ \Illuminate\Support\Str::limit($r['spec'], 30) }}</td>
                        <td>{{ $r['department'] }}</td>
                        <td>{{ $r['category'] }}</td>
                        <td class="num" data-copy="{{ $raw($r['req_qty']) }}">{{ $raw($r['req_qty']) }}</td>
                        <td class="num" data-copy="{{ $raw($r['unit_price']) }}">{{ $r['unit_price'] ? $money($r['unit_price']) : '' }}</td>
                        <td class="num" data-copy="{{ $raw($r['req_amount']) }}">{{ $money($r['req_amount']) }}</td>
                        <td>{{ $r['challan'] }}</td>
                        <td>{{ $r['supplier'] }}</td>
                        <td class="num" data-copy="{{ $raw($r['recv_qty']) }}">{{ $raw($r['recv_qty']) }}</td>
                        <td data-copy="{{ $r['status'] }}"><span class="badge text-bg-{{ $tone[$r['status']] ?? 'light' }} border">{{ $r['status'] }}</span>@if($r['hold_note'])<div class="small text-muted text-wrap">{{ $r['hold_note'] }}</div>@endif</td>
                        <td>{{ $dmy($r['completion']) }}</td>
                        <td class="num">{{ $r['days_given'] }}</td>
                        <td class="num">{{ $r['days_elapsed'] }}</td>
                        <td class="num fw-semibold" data-copy="{{ $r['paid'] ? $raw($r['paid']) : '' }}">{{ $r['paid'] ? $money($r['paid']) : '' }}</td>
                        <td>{{ $dmy($r['last_paid_on']) }}</td>
                        <td>{{ $r['pay_types'] }}</td>
                        <td class="num" data-copy="{{ $r['adjusted'] ? $raw($r['adjusted']) : '' }}">{{ $r['adjusted'] ? $money($r['adjusted']) : '' }}</td>
                        <td class="no-copy"><a href="{{ route('store.purchasing.tracker.payments', $r['key']) }}" class="btn btn-outline-primary btn-sm py-0"><i class="bi bi-cash-coin me-1" aria-hidden="true"></i>{{ $canEdit ? 'Payments' : 'View' }}</a></td>
                    </tr>
                @empty
                    <tr><td colspan="26" class="text-center text-muted py-4">No requisition lines match.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        <div class="mt-3">{{ $rows->links() }}</div>
    </x-card>
</div>
@include('account._copy-tools')
@endsection
