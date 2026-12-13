@extends('layouts.app')

@section('title', 'Requisition Payments')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $dmy = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '-';
@endphp
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Requisition Tracker', 'url' => route('store.purchasing.tracker.index')], ['label' => 'Payments']]" />

    <x-page-header icon="cash-coin" eyebrow="Requisition Tracker" :title="$row['item']"
                   :copy="trim(($row['req_no'] ? 'Requisition '.$row['req_no'] : '').($row['po_no'] ? ' · PO '.$row['po_no'] : '').($row['supplier'] ? ' · '.$row['supplier'] : ''))" />

    <x-flash />

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="cash-stack" tone="primary" label="Required amount" :value="$money($row['req_amount'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="check2-circle" tone="success" label="Amount paid" :value="$money($row['paid'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="arrow-repeat" tone="info" label="Amount adjusted" :value="$money($row['adjusted'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="flag" tone="warning" label="Status" :value="$row['status']" /></div>
    </div>

    <div class="row g-3">
        <div class="col-lg-7">
            <x-card title="Payments" body-class="p-3">
                <div class="table-responsive">
                <table class="table gx-table table-sm align-middle mb-0">
                    <thead><tr><th>Paid on</th><th class="text-end">Amount</th><th>Type</th><th>Paid to</th><th class="text-end">Adjusted</th><th>Adjusted on</th><th>Remarks</th>@if($canEdit)<th></th>@endif</tr></thead>
                    <tbody>
                    @forelse($row['payments'] as $p)
                        <tr>
                            <td>{{ $dmy($p->paid_on) }}</td>
                            <td class="text-end fw-semibold">{{ $money($p->amount) }}</td>
                            <td>{{ $p->payment_type }}</td>
                            <td>{{ $p->paid_to }}</td>
                            <td class="text-end">{{ $p->adjusted_amount !== null ? $money($p->adjusted_amount) : '' }}</td>
                            <td>{{ $p->adjusted_on ? $dmy($p->adjusted_on) : '' }}</td>
                            <td>{{ $p->remarks }}</td>
                            @if($canEdit)
                            <td class="text-end">
                                <form method="POST" action="{{ route('store.purchasing.tracker.payments.destroy', $p) }}" onsubmit="return confirm('Remove this payment?');">
                                    @csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm py-0"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                                </form>
                            </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="8" class="text-muted">No payment entered yet.</td></tr>
                    @endforelse
                    </tbody>
                </table>
                </div>
            </x-card>

            @if($canEdit)
            <x-card title="Add a payment" body-class="p-3" class="mt-3">
                <form method="POST" action="{{ route('store.purchasing.tracker.payments.store', $row['key']) }}" class="row g-2">
                    @csrf
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pa">Amount paid</label><input type="number" step="0.01" min="0" name="amount" id="pa" value="{{ old('amount') }}" class="form-control form-control-sm @error('amount') is-invalid @enderror" required>@error('amount')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pd">Paid on</label><input type="date" name="paid_on" id="pd" value="{{ old('paid_on') }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm @error('paid_on') is-invalid @enderror">@error('paid_on')<div class="invalid-feedback">{{ $message }}</div>@enderror</div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pt">Payment type</label><select name="payment_type" id="pt" class="form-select form-select-sm"><option value=""></option>@foreach($types as $t)<option value="{{ $t }}" @selected(old('payment_type') === $t)>{{ $t }}</option>@endforeach</select></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pto">Paid to</label><input type="text" name="paid_to" id="pto" value="{{ old('paid_to') }}" maxlength="255" class="form-control form-control-sm"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pj">Amount adjusted</label><input type="number" step="0.01" min="0" name="adjusted_amount" id="pj" value="{{ old('adjusted_amount') }}" class="form-control form-control-sm"></div>
                    <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pjd">Adjusted on</label><input type="date" name="adjusted_on" id="pjd" value="{{ old('adjusted_on') }}" max="{{ now()->toDateString() }}" class="form-control form-control-sm"></div>
                    <div class="col-12 col-md-6"><label class="form-label small mb-1" for="pr">Remarks</label><input type="text" name="remarks" id="pr" value="{{ old('remarks') }}" maxlength="500" class="form-control form-control-sm"></div>
                    <div class="col-12"><button class="btn btn-success btn-sm"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save payment</button></div>
                </form>
            </x-card>
            @endif
        </div>

        <div class="col-lg-5">
            <x-card title="Line details" body-class="p-3">
                <dl class="row small mb-0">
                    @foreach([['Requisition date', $dmy($row['date'])], ['Requested by', $row['requested_by']], ['Department', $row['department']], ['Category', $row['category']],
                        ['Req. qty', $row['req_qty'] !== null ? rtrim(rtrim(number_format($row['req_qty'], 4, '.', ''), '0'), '.').' '.$row['unit'] : ''],
                        ['CS', $row['cs_no']], ['PO', $row['po_no']], ['GRN', $row['grn']], ['Challan / Bill', $row['challan']],
                        ['Received qty', $row['recv_qty'] !== null ? rtrim(rtrim(number_format($row['recv_qty'], 4, '.', ''), '0'), '.') : ''],
                        ['Completion', $dmy($row['completion'])], ['Days given', $row['days_given']], ['Days elapsed', $row['days_elapsed']]] as [$label, $value])
                        <dt class="col-5 text-muted fw-normal">{{ $label }}</dt><dd class="col-7">{{ $value !== null && $value !== '' ? $value : '-' }}</dd>
                    @endforeach
                </dl>
            </x-card>

            @if($canEdit && $row['status'] !== 'Received')
            <x-card title="Hold or suspend" body-class="p-3" class="mt-3">
                <form method="POST" action="{{ route('store.purchasing.tracker.hold', $row['key']) }}" class="row g-2">
                    @csrf
                    <div class="col-5">
                        <label class="form-label small mb-1" for="hs">Mark as</label>
                        <select name="status" id="hs" class="form-select form-select-sm">
                            <option value="">Active (clear)</option>
                            @foreach(['Hold', 'Suspended'] as $s)<option value="{{ $s }}" @selected($row['status'] === $s)>{{ $s }}</option>@endforeach
                        </select>
                    </div>
                    <div class="col-7"><label class="form-label small mb-1" for="hn">Reason</label><input type="text" name="note" id="hn" value="{{ $row['hold_note'] }}" maxlength="500" class="form-control form-control-sm"></div>
                    <div class="col-12"><button class="btn btn-outline-dark btn-sm"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save status</button></div>
                </form>
            </x-card>
            @endif
        </div>
    </div>
</div>
@endsection
