{{-- One Edit Supplier dialog shared by the Suppliers list and the supplier page.
     Any button with data-bs-target="#supplierEditModal" and a data-supplier JSON
     (see App\Models\GeneralStockSupplier::editPayload) opens it filled in. --}}
@php
    $reopen = old('_supplier_edit') ? true : false;
@endphp
<div class="modal fade" id="supplierEditModal" tabindex="-1" aria-labelledby="supplierEditTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content gx-stock-card">
            <form method="POST" action="{{ old('_supplier_action', '#') }}" id="supplierEditForm">
                @csrf @method('PUT')
                <input type="hidden" name="_supplier_edit" value="1">
                <input type="hidden" name="_supplier_action" id="seAction" value="{{ old('_supplier_action') }}">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="supplierEditTitle">Edit Supplier</h5>
                        <div class="small text-muted">Contact and bank details are optional.</div>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    @if($reopen && $errors->any())
                        <div class="alert alert-danger py-2 small">{{ $errors->first() }}</div>
                    @endif
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="seName">Supplier name <span class="text-danger">*</span></label>
                            <input id="seName" name="name" class="form-control" maxlength="255" required value="{{ $reopen ? old('name') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="seContact">Contact person</label>
                            <input id="seContact" name="contact_person" class="form-control" maxlength="255" value="{{ $reopen ? old('contact_person') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="sePhone">Phone</label>
                            <input id="sePhone" name="phone" class="form-control" maxlength="50" value="{{ $reopen ? old('phone') : '' }}">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="seEmail">Email</label>
                            <input id="seEmail" type="email" name="email" class="form-control" maxlength="255" value="{{ $reopen ? old('email') : '' }}">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="seAddress">Address</label>
                            <textarea id="seAddress" name="address" rows="2" class="form-control" maxlength="1000">{{ $reopen ? old('address') : '' }}</textarea>
                        </div>
                        <div class="col-12">
                            <div class="fw-semibold border-top pt-3"><i class="bi bi-bank me-1" aria-hidden="true"></i>Bank details</div>
                            <div class="small text-muted">Used for payment requests.</div>
                        </div>
                        @foreach(['bank_name' => ['Bank name', 'col-md-4', 255], 'bank_branch' => ['Branch', 'col-md-4', 255], 'bank_account_name' => ['Account name', 'col-md-4', 255],
                                  'bank_account_number' => ['Account number', 'col-md-4', 100], 'bank_routing_number' => ['Routing number', 'col-md-4', 100], 'bank_swift_code' => ['SWIFT code', 'col-md-4', 50]] as $f => [$label, $col, $max])
                            <div class="{{ $col }}">
                                <label class="form-label" for="se_{{ $f }}">{{ $label }}</label>
                                <input id="se_{{ $f }}" name="{{ $f }}" class="form-control" maxlength="{{ $max }}" value="{{ $reopen ? old($f) : '' }}">
                            </div>
                        @endforeach
                        <div class="col-12">
                            <div class="form-check form-switch border-top pt-3">
                                <input type="hidden" name="is_active" value="0">
                                <input class="form-check-input ms-0 me-2" type="checkbox" role="switch" name="is_active" value="1" id="seActive" @checked($reopen ? old('is_active', '1') : true)>
                                <label class="form-check-label" for="seActive">Active (shown in the purchase dropdown)</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Supplier</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
(function () {
    var modal = document.getElementById('supplierEditModal');
    if (!modal) { return; }
    var map = {name: 'seName', contact_person: 'seContact', phone: 'sePhone', email: 'seEmail', address: 'seAddress',
               bank_name: 'se_bank_name', bank_branch: 'se_bank_branch', bank_account_name: 'se_bank_account_name',
               bank_account_number: 'se_bank_account_number', bank_routing_number: 'se_bank_routing_number', bank_swift_code: 'se_bank_swift_code'};
    modal.addEventListener('show.bs.modal', function (e) {
        var btn = e.relatedTarget, raw = btn && btn.getAttribute('data-supplier');
        if (!raw) { return; }
        var d = JSON.parse(raw);
        Object.keys(map).forEach(function (k) { document.getElementById(map[k]).value = d[k] || ''; });
        document.getElementById('seActive').checked = !!d.is_active;
        document.getElementById('supplierEditForm').action = d.url;
        document.getElementById('seAction').value = d.url;
        document.getElementById('supplierEditTitle').textContent = 'Edit Supplier';
    });
    @if($reopen && $errors->any())
    window.addEventListener('load', function () { if (window.bootstrap) { new bootstrap.Modal(modal).show(); } });
    @endif
})();
</script>
