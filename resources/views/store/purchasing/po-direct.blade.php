@extends('layouts.app')

@section('title', 'General Stock — Make Purchase Order')

@section('content')
@php
    $qtyFmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
@endphp
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'To Purchase', 'url' => route('store.purchasing.queue')], ['label' => 'Make PO']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="file-earmark-plus" eyebrow="General Stock Purchasing" title="Make Purchase Order"
                   copy="A purchase order straight from the To Purchase items, without a Comparative Statement. Choose the supplier, enter the rate, then create the PO. It is checked and authorised like any other PO." />

    <x-flash />

    @if($errors->any())
        <div class="alert alert-danger py-2 small">
            @foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach
        </div>
    @endif

    <form method="POST" action="{{ route('store.purchasing.po.direct.store') }}" id="directPoForm">
        @csrf
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="row g-3">
                    <div class="col-12 col-md-5">
                        <label class="form-label small mb-1" for="dpSupplier">Supplier <span class="text-danger">*</span></label>
                        <select name="supplier" id="dpSupplier" class="form-select @error('supplier') is-invalid @enderror" required>
                            <option value="">Choose supplier</option>
                            @foreach($suppliers as $s)
                                <option value="{{ $s->id }}" data-phone="{{ $s->phone }}" data-address="{{ $s->address }}" data-contact="{{ $s->contact_person }}" @selected((int) old('supplier') === $s->id)>{{ $s->name }}{{ $s->phone ? ' — '.$s->phone : '' }}</option>
                            @endforeach
                        </select>
                        <div class="form-text">Not in the list? <a href="{{ route('store.purchasing.suppliers.index') }}" target="_blank" rel="noopener">Add or edit suppliers</a> (opens in a new tab), then reload this page.</div>
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1" for="dpRef">Reference No.</label>
                        <input type="text" name="reference_no" id="dpRef" class="form-control" maxlength="100" value="{{ old('reference_no') }}">
                    </div>
                    <div class="col-12 col-md-4">
                        <label class="form-label small mb-1" for="dpPay">Payment terms</label>
                        <input type="text" name="payment_terms" id="dpPay" class="form-control" maxlength="2000" value="{{ old('payment_terms') }}" placeholder="Leave empty to use the default">
                    </div>
                </div>
            </div>
        </div>

        <div class="card gx-stock-card mb-3" id="dpSupplierCard" hidden>
            <div class="gx-stock-card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                    <h6 class="mb-0"><i class="bi bi-shop me-1" aria-hidden="true"></i>Supplier details on this PO</h6>
                    <span class="small text-muted">Correct them here if they changed. They print on the PO.</span>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1" for="dpContact">Contact person</label>
                        <input type="text" name="contact_person" id="dpContact" class="form-control" maxlength="255" value="{{ old('contact_person') }}">
                    </div>
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1" for="dpPhone">Phone</label>
                        <input type="text" name="supplier_phone" id="dpPhone" class="form-control" maxlength="50" value="{{ old('supplier_phone') }}">
                    </div>
                    <div class="col-12 col-md-6">
                        <label class="form-label small mb-1" for="dpAddress">Address</label>
                        <input type="text" name="supplier_address" id="dpAddress" class="form-control" maxlength="1000" value="{{ old('supplier_address') }}">
                    </div>
                </div>
                <div class="form-check mt-2">
                    <input class="form-check-input" type="checkbox" name="save_supplier" id="dpSave" value="1" @checked(old('save_supplier'))>
                    <label class="form-check-label small" for="dpSave">Also save these details on the supplier</label>
                </div>
            </div>
        </div>

        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table mb-0">
                        <thead>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th style="min-width:240px;">Item</th>
                                <th style="min-width:140px;">Specification</th>
                                <th style="min-width:60px;">UoM</th>
                                <th class="text-end" style="min-width:100px;">Left to buy</th>
                                <th style="width:130px;">Order qty</th>
                                <th style="width:130px;">Rate</th>
                                <th class="text-end" style="min-width:120px;">Amount</th>
                                <th style="min-width:180px;">Remarks <span class="fw-normal text-muted">(optional)</span></th>
                                <th style="min-width:160px;">Requisition</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines as $line)
                                @php($req = $line->requisition)
                                <tr>
                                    <td class="text-muted">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $line->displayName() }}</td>
                                    <td class="small">{{ $line->specification }}</td>
                                    <td>{{ $line->uom_snapshot ?: $line->stockItem?->uom }}</td>
                                    <td class="text-end">{{ $qtyFmt($line->outstanding_qty) }}</td>
                                    <td><input type="number" step="any" min="0" max="{{ $qtyFmt($line->outstanding_qty) }}" name="lines[{{ $line->id }}][qty]" class="form-control form-control-sm text-end" data-qty
                                               value="{{ old('lines.'.$line->id.'.qty', $qtyFmt($line->outstanding_qty)) }}" aria-label="Order quantity"></td>
                                    <td><input type="number" step="any" min="0" name="lines[{{ $line->id }}][rate]" class="form-control form-control-sm text-end" data-rate
                                               value="{{ old('lines.'.$line->id.'.rate', $line->last_purchase_rate_snapshot !== null ? rtrim(rtrim(number_format((float) $line->last_purchase_rate_snapshot, 4, '.', ''), '0'), '.') : '') }}" aria-label="Rate"></td>
                                    <td class="text-end" data-amount>0.00</td>
                                    <td><input type="text" name="lines[{{ $line->id }}][remarks]" maxlength="500" class="form-control form-control-sm"
                                               value="{{ old('lines.'.$line->id.'.remarks') }}" placeholder="Printed on the PO" aria-label="Remarks for this item"></td>
                                    <td class="small">{{ $req->requisition_no }}
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $req->isIndividual() ? 'Individual' : 'Final' }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <th colspan="7" class="text-end">Total</th>
                                <th class="text-end" id="dpTotal">0.00</th>
                                <th></th>
                                <th></th>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <div class="mt-3">
                    <label class="form-label small mb-1" for="dpRemarks">Remarks</label>
                    <input type="text" name="remarks" id="dpRemarks" class="form-control" maxlength="2000" value="{{ old('remarks') }}" placeholder="Leave empty to use the default">
                    <div class="form-text">The last rate paid is filled in where there is one. Change it to today's rate. Enter 0 as the quantity to leave an item out.</div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 justify-content-end mb-5">
            <a href="{{ route('store.purchasing.queue') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to list</a>
            <button type="submit" class="btn btn-success"><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Create Purchase Order</button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
(function () {
    var rows = document.querySelectorAll('#directPoForm tbody tr');
    var totalEl = document.getElementById('dpTotal');
    function money(n) { return n.toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2}); }
    function calc() {
        var total = 0;
        rows.forEach(function (r) {
            var q = parseFloat(r.querySelector('[data-qty]').value) || 0;
            var p = parseFloat(r.querySelector('[data-rate]').value) || 0;
            var a = q * p;
            total += a;
            r.querySelector('[data-amount]').textContent = money(a);
        });
        totalEl.textContent = money(total);
    }
    rows.forEach(function (r) { r.addEventListener('input', calc); });
    calc();

    // Choosing a supplier fills in its details, which can be corrected before the PO is made.
    var sel = document.getElementById('dpSupplier'), card = document.getElementById('dpSupplierCard');
    var fresh = {{ old('supplier') ? 'true' : 'false' }};   // coming back after an error: keep what was typed
    function showSupplier() {
        var o = sel.options[sel.selectedIndex];
        card.hidden = !sel.value;
        if (!sel.value) return;
        if (fresh) { fresh = false; return; }
        document.getElementById('dpContact').value = o.dataset.contact || '';
        document.getElementById('dpPhone').value = o.dataset.phone || '';
        document.getElementById('dpAddress').value = o.dataset.address || '';
    }
    sel.addEventListener('change', showSupplier);
    showSupplier();
})();
</script>
@endsection
