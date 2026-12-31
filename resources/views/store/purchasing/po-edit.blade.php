@extends('layouts.app')

@section('title', 'General Stock — Edit '.$order->po_no)

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchasing'],
        ['label' => 'Internal POs', 'url' => route('store.purchasing.po.index')],
        ['label' => $order->po_no, 'url' => route('store.purchasing.po.show', $order)],
        ['label' => 'Edit'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="file-earmark-text" eyebrow="General Stock Purchasing" :title="'Edit '.$order->po_no" />

    <x-flash />

    @php
        $splitLines = fn ($text) => array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) $text), fn ($l) => trim($l) !== ''));
        $deliveryLines = old('delivery_lines', $splitLines($order->delivery_terms)) ?: [''];
        $remarkLines = old('remark_lines', $splitLines($order->remarks)) ?: [''];
        // An item can leave the PO only while it is a draft, and never the last one.
        $canRemove = ! $amending && $order->items->count() > 1;
        $fmt = fn ($n, $d = 4) => rtrim(rtrim(number_format((float) $n, $d), '0'), '.') ?: '0';
    @endphp
    <style>
        .pe-card { border: 1px solid var(--bs-border-color, #dfe3e8); border-radius: .75rem; background: var(--bs-body-bg, #fff); margin-bottom: 1rem; overflow: hidden; }
        .pe-card-head { display: flex; align-items: center; gap: .5rem; padding: .65rem 1rem; background: var(--bs-tertiary-bg, #f4f6f9); border-bottom: 1px solid var(--bs-border-color, #dfe3e8); font-weight: 700; font-size: .85rem; }
        .pe-card-body { padding: 1rem; }
        .pe-term { border: 1px solid var(--bs-border-color, #dfe3e8); border-radius: .6rem; padding: .75rem; height: 100%; }
        .pe-term-head { display: flex; justify-content: space-between; align-items: baseline; gap: .5rem; margin-bottom: .4rem; }
        .pe-term-head .form-label { margin: 0; font-weight: 600; }
        .pe-preset { display: flex; flex-wrap: wrap; gap: .35rem; margin-top: .5rem; align-items: center; }
        .pe-preset select { flex: 1 1 100%; min-width: 0; }
        .pe-preset .btn { white-space: nowrap; }
        .pe-note { font-size: .75rem; min-height: 1rem; }
        .pe-summary dt { font-weight: 500; color: var(--bs-secondary-color, #6c757d); font-size: .78rem; }
        .pe-summary dd { margin-bottom: .6rem; font-weight: 600; }
        .pe-side { position: sticky; top: calc(var(--app-header, 60px) + 16px); }
        .pe-ro { background: var(--bs-tertiary-bg, #f4f6f9); }
        /* Long POs: the table scrolls inside its card so the headings stay on top. */
        .pe-scroll { max-height: 70vh; overflow: auto; }
        .pe-scroll > table > thead > tr > th { position: sticky; top: 0; z-index: 2; background: var(--bs-body-bg, #fff); box-shadow: inset 0 -1px 0 var(--bs-border-color, #dfe3e8); }
    </style>

    <form method="POST" action="{{ route('store.purchasing.po.update', $order) }}" novalidate id="poEditForm">
        @csrf @method('PUT')

        <div class="row g-3">
            <div class="col-12 col-xl-9">
                <div class="pe-card">
                    <div class="pe-card-head"><i class="bi bi-list-check" aria-hidden="true"></i>Items</div>
                    <div class="pe-card-body">
                        @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                        <div class="row g-2 align-items-end mb-2">
                            <div class="col-12 col-md-5 col-lg-4">
                                <label class="form-label small mb-1" for="poRowSearch">Find an item</label>
                                <input type="search" id="poRowSearch" class="form-control form-control-sm" placeholder="Type part of an item name">
                            </div>
                            <div class="col-auto small text-muted pb-1" id="poRowCount" aria-live="polite"></div>
                            @if(collect($maxQty)->filter(fn ($m) => $m !== null)->isNotEmpty())
                                <div class="col-auto ms-auto pb-1">
                                    <div class="form-check mb-0">
                                        <input class="form-check-input" type="checkbox" name="allow_over" value="1" id="allowOver" @checked(old('allow_over'))>
                                        <label class="form-check-label small" for="allowOver">Allow more than the requisition</label>
                                    </div>
                                </div>
                            @endif
                        </div>
                        <div class="table-responsive pe-scroll">
                            <table class="table align-middle table-sm mb-0" id="poEditTable">
                                <thead>
                                    <tr>
                                        <th style="min-width:200px;">Item</th>
                                        @if($approved)<th class="text-end" style="width:120px;">Approved on CS</th>@endif
                                        <th class="text-end" style="width:90px;">Received</th>
                                        <th style="width:120px;">Qty</th>
                                        <th style="width:120px;">Rate</th>
                                        <th style="width:110px;">Due on</th>
                                        <th style="min-width:160px;">Remarks</th>
                                        <th class="text-end" style="width:110px;">Amount</th>
                                        @if($canRemove)<th class="text-end" style="width:140px;">Action</th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($order->items as $line)
                                        @php($max = $maxQty[$line->id] ?? null)
                                        <tr data-po-line data-name="{{ mb_strtolower($line->item_name) }}">
                                            <td class="fw-semibold">{{ $line->item_name }}<div class="small text-muted fw-normal">{{ $line->uom }}</div></td>
                                            @if($approved)
                                                @php($ok = $approved[$line->id] ?? null)
                                                <td class="text-end text-nowrap" @if($ok) data-cs-room="{{ $ok['room'] }}" @endif>
                                                    @if($ok){{ $fmt($ok['qty']) }}@if($ok['rate'] !== null) <span class="text-muted">@ {{ $fmt($ok['rate']) }}</span>@endif
                                                        <div class="small" data-cs-note hidden></div>
                                                    @else—@endif
                                                </td>
                                            @endif
                                            <td class="text-end">{{ $fmt($received[$line->id] ?? 0) }}</td>
                                            <td><input type="number" step="any" min="{{ $fmt($received[$line->id] ?? 0) }}" name="lines[{{ $line->id }}][qty]" class="form-control form-control-sm text-end" data-po-qty
                                                       value="{{ old('lines.'.$line->id.'.qty', $fmt($line->qty)) }}" aria-label="Quantity"
                                                       @if($max !== null) title="Requisition needs {{ $fmt($max) }}" @endif>
                                                @if($max !== null)<div class="small text-warning-emphasis text-end mt-1 text-nowrap" data-req-max="{{ $max }}" hidden>Requisition: {{ $fmt($max) }}</div>@endif</td>
                                            <td><input type="number" step="any" min="0" name="lines[{{ $line->id }}][rate]" class="form-control form-control-sm text-end" data-po-rate
                                                       value="{{ old('lines.'.$line->id.'.rate', $fmt($line->rate)) }}" aria-label="Rate"></td>
                                            <td><input type="text" maxlength="60" name="lines[{{ $line->id }}][due_on]" class="form-control form-control-sm"
                                                       value="{{ old('lines.'.$line->id.'.due_on', $line->due_on) }}" aria-label="Due on"></td>
                                            <td><input type="text" maxlength="500" name="lines[{{ $line->id }}][remarks]" class="form-control form-control-sm"
                                                       value="{{ old('lines.'.$line->id.'.remarks', $line->remarks) }}" aria-label="Remarks"></td>
                                            <td class="text-end" data-po-amount>{{ $fmt($line->amount, 2) }}</td>
                                            @if($canRemove)
                                                <td class="text-end text-nowrap">
                                                    <input type="hidden" name="lines[{{ $line->id }}][remove]" value="{{ old('lines.'.$line->id.'.remove') ? 1 : 0 }}" data-po-remove>
                                                    <button type="button" class="btn btn-sm btn-outline-danger" data-po-remove-btn><i class="bi bi-trash me-1" aria-hidden="true"></i><span>Remove Item</span></button>
                                                    <div class="small text-danger" data-po-remove-note hidden>Removed when you save</div>
                                                </td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                                <tfoot>
                                    <tr><th colspan="{{ $approved ? 7 : 6 }}" class="text-end">Total</th><th class="text-end" id="poEditTotal">{{ $fmt($order->total_amount, 2) }}</th>@if($canRemove)<th></th>@endif</tr>
                                </tfoot>
                            </table>
                        </div>
                        @if($amending)
                            <div class="mt-3">
                                <label class="form-label fw-semibold" for="amend_reason">Reason for the change <span class="text-danger">*</span></label>
                                <input type="text" id="amend_reason" name="amend_reason" maxlength="500" required
                                       class="form-control @error('amend_reason') is-invalid @enderror" value="{{ old('amend_reason') }}"
                                       placeholder="For example: supplier agreed a lower quantity">
                                @error('amend_reason')<div class="invalid-feedback">{{ $message }}</div>@enderror
                            </div>
                        @endif
                    </div>
                </div>
                @if($amendments->isNotEmpty())
                    @include('store.purchasing._po-amendments', ['amendments' => $amendments])
                @endif

                <div class="pe-card">
                    <div class="pe-card-head"><i class="bi bi-people" aria-hidden="true"></i>Parties</div>
                    <div class="pe-card-body">
                        <div class="row g-3">
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="invoice_to">Invoice to</label>
                                <textarea id="invoice_to" name="invoice_to" rows="3" class="form-control">{{ old('invoice_to', $order->invoice_to) }}</textarea>
                            </div>
                            <div class="col-12 col-md-6">
                                <label class="form-label" for="consignee">Consignee (ship to)</label>
                                <textarea id="consignee" name="consignee" rows="3" class="form-control">{{ old('consignee', $order->consignee) }}</textarea>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pe-card">
                    <div class="pe-card-head"><i class="bi bi-truck" aria-hidden="true"></i>Reference and shipping</div>
                    <div class="pe-card-body">
                        <div class="row g-3">
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="reference_no">Reference No. &amp; date</label>
                                <input type="text" id="reference_no" name="reference_no" class="form-control" maxlength="100" value="{{ old('reference_no', $order->reference_no) }}">
                            </div>
                            <div class="col-6 col-md-3">
                                <label class="form-label" for="bin_number">BIN number</label>
                                <input type="text" id="bin_number" class="form-control pe-ro" value="{{ \App\Support\PurchasingSettings::poDefaults()['bin_number'] }}" readonly>
                            </div>
                            <div class="col-12 col-md-3" data-term data-kind="dispatch" data-single>
                                <label class="form-label" for="dispatched_through">Dispatched through</label>
                                <input type="text" id="dispatched_through" name="dispatched_through" class="form-control" maxlength="150" value="{{ old('dispatched_through', $order->dispatched_through) }}" data-field>
                                @include('store.purchasing._po-preset-tools')
                            </div>
                            <div class="col-12 col-md-3" data-term data-kind="destination" data-single>
                                <label class="form-label" for="destination">Destination</label>
                                <input type="text" id="destination" name="destination" class="form-control" maxlength="255" value="{{ old('destination', $order->destination) }}" data-field>
                                @include('store.purchasing._po-preset-tools')
                            </div>
                        </div>
                    </div>
                </div>

                <div class="pe-card">
                    <div class="pe-card-head"><i class="bi bi-card-text" aria-hidden="true"></i>Terms printed on the PO</div>
                    <div class="pe-card-body">
                        <div class="row g-3">
                            <div class="col-12 col-lg-4">
                                <div class="pe-term" data-term data-kind="payment" data-single>
                                    <div class="pe-term-head"><label class="form-label" for="payment_terms">Mode / terms of payment</label></div>
                                    <textarea id="payment_terms" name="payment_terms" rows="4" class="form-control" data-field>{{ old('payment_terms', $order->payment_terms) }}</textarea>
                                    @include('store.purchasing._po-preset-tools')
                                </div>
                            </div>
                            <div class="col-12 col-lg-4">
                                <div class="pe-term" data-term data-kind="delivery" data-lines data-max="5">
                                    <div class="pe-term-head"><label class="form-label">Terms of delivery</label><span class="text-muted small">up to 5 lines</span></div>
                                    <div data-lines-list>
                                        @foreach($deliveryLines as $line)
                                            <input type="text" name="delivery_lines[]" class="form-control form-control-sm mb-1" maxlength="190" value="{{ $line }}" aria-label="Terms of delivery line" data-field>
                                        @endforeach
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-lines-add><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Line</button>
                                    @error('delivery_terms')<div class="text-danger small mt-1">{{ $message }}</div>@enderror
                                    @include('store.purchasing._po-preset-tools')
                                </div>
                            </div>
                            <div class="col-12 col-lg-4">
                                <div class="pe-term" data-term data-kind="remark" data-lines data-max="10">
                                    <div class="pe-term-head"><label class="form-label">Remarks</label><span class="text-muted small">numbered on the PO</span></div>
                                    <div data-lines-list>
                                        @foreach($remarkLines as $line)
                                            <input type="text" name="remark_lines[]" class="form-control form-control-sm mb-1" maxlength="190" value="{{ $line }}" aria-label="Remark" data-field>
                                        @endforeach
                                    </div>
                                    <button type="button" class="btn btn-sm btn-outline-secondary mt-1" data-lines-add><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Remark</button>
                                    @include('store.purchasing._po-preset-tools')
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

            </div>

            <div class="col-12 col-xl-3">
                <div class="pe-side">
                    <div class="pe-card">
                        <div class="pe-card-head"><i class="bi bi-file-earmark-text" aria-hidden="true"></i>Purchase order</div>
                        <div class="pe-card-body">
                            <dl class="pe-summary mb-2">
                                <dt>PO No</dt><dd>{{ $order->po_no }}</dd>
                                <dt>Supplier</dt><dd>{{ $order->supplier_name }}</dd>
                                <dt>Items</dt><dd>{{ $order->items->count() }}</dd>
                                <dt>Total</dt><dd>{{ $fmt($order->total_amount, 2) }}</dd>
                            </dl>
                            <label class="form-label" for="po_date">Date</label>
                            <input type="date" id="po_date" name="po_date" class="form-control mb-3 @error('po_date') is-invalid @enderror" value="{{ old('po_date', $order->po_date?->toDateString()) }}">
                            @error('po_date')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save</button>
                                <a href="{{ route('store.purchasing.po.show', $order) }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>
</div>
<script>
(function () {
    var total = document.getElementById('poEditTotal');
    function recalc() {
        var sum = 0;
        document.querySelectorAll('[data-po-qty]').forEach(function (q) {
            var tr = q.closest('tr'), r = tr.querySelector('[data-po-rate]');
            var gone = tr.querySelector('[data-po-remove]');
            var a = gone && gone.value === '1' ? 0 : (parseFloat(q.value) || 0) * (parseFloat(r.value) || 0);
            tr.querySelector('[data-po-amount]').textContent = a.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
            sum += a;
            // Against the approved statement: what goes back to pending, or what is more than approved.
            var cs = tr.querySelector('[data-cs-room]');
            if (cs) {
                var note = cs.querySelector('[data-cs-note]');
                var diff = Math.round((parseFloat(cs.dataset.csRoom) - (gone && gone.value === '1' ? 0 : (parseFloat(q.value) || 0))) * 10000) / 10000;
                note.hidden = diff === 0;
                note.className = 'small ' + (diff < 0 ? 'text-danger' : 'text-muted');
                note.textContent = diff < 0 ? -diff + ' more than approved' : diff + ' pending';
            }
        });
        if (total) total.textContent = sum.toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }
    document.querySelectorAll('[data-po-qty],[data-po-rate]').forEach(function (i) { i.addEventListener('input', recalc); });

    // Remove Item marks the row; Save takes it off the PO. Undo puts it back before saving.
    document.querySelectorAll('[data-po-remove-btn]').forEach(function (btn) {
        var tr = btn.closest('tr'), flag = tr.querySelector('[data-po-remove]');
        function paint() {
            var gone = flag.value === '1';
            tr.classList.toggle('table-danger', gone);
            tr.querySelectorAll('input:not([type=hidden])').forEach(function (i) { i.readOnly = gone; });
            btn.querySelector('span').textContent = gone ? 'Undo' : 'Remove Item';
            btn.querySelector('i').className = 'bi me-1 ' + (gone ? 'bi-arrow-counterclockwise' : 'bi-trash');
            tr.querySelector('[data-po-remove-note]').hidden = !gone;
        }
        btn.addEventListener('click', function () {
            flag.value = flag.value === '1' ? '0' : '1';
            flag.dispatchEvent(new Event('change', { bubbles: true }));
            paint();
            recalc();
        });
        paint();
    });
    recalc();

    // A quantity above what the requisition still needs: say so under the box.
    function overReq(q) {
        var hint = q.closest('td').querySelector('[data-req-max]');
        if (!hint) return;
        var over = (parseFloat(q.value) || 0) > parseFloat(hint.dataset.reqMax) + 0.00005;
        hint.hidden = !over;
        q.classList.toggle('border-warning', over);
    }
    document.querySelectorAll('[data-po-qty]').forEach(function (q) { overReq(q); q.addEventListener('input', function () { overReq(q); }); });

    // Find an item: hides the other rows only; every row is still saved and counted in the total.
    var search = document.getElementById('poRowSearch');
    var count = document.getElementById('poRowCount');
    var rows = Array.prototype.slice.call(document.querySelectorAll('#poEditTable tr[data-po-line]'));
    function filter() {
        var needle = (search.value || '').trim().toLowerCase(), shown = 0;
        rows.forEach(function (row) {
            var show = !needle || row.dataset.name.indexOf(needle) !== -1;
            row.hidden = !show;
            if (show) shown++;
        });
        count.textContent = needle ? 'Showing ' + shown + ' of ' + rows.length + ' items' : rows.length + ' items';
    }
    if (search) { search.addEventListener('input', filter); filter(); }
})();
</script>
@endsection

@section('scripts')
<script>
(function () {
    var presets = @json($presets);
    var routes = {
        store: @json(route('store.purchasing.po.presets.store')),
        def: @json(url('/store/purchasing/po-presets')) + '/:id/default',
        del: @json(url('/store/purchasing/po-presets')) + '/:id'
    };
    var csrf = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

    // Add Line / Add Remark: one more box, up to the list's limit.
    document.querySelectorAll('[data-lines]').forEach(function (group) {
        var list = group.querySelector('[data-lines-list]');
        var add = group.querySelector('[data-lines-add]');
        var max = parseInt(group.dataset.max || '10', 10);
        function refresh() { add.disabled = list.querySelectorAll('input').length >= max; }
        add.addEventListener('click', function () {
            var input = list.querySelector('input').cloneNode(false);
            input.value = '';
            list.appendChild(input);
            input.focus();
            refresh();
        });
        group._refresh = refresh;
        refresh();
    });

    function call(url, method, body) {
        return fetch(url, {
            method: method,
            headers: { 'X-CSRF-TOKEN': csrf, 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            body: body ? JSON.stringify(body) : undefined
        }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, data: j }; }); });
    }

    document.querySelectorAll('[data-term]').forEach(function (box) {
        var kind = box.dataset.kind;
        var single = box.hasAttribute('data-single');
        var select = box.querySelector('[data-preset-select]');
        var note = box.querySelector('[data-preset-note]');
        var btnDefault = box.querySelector('[data-preset-default]');
        var btnDelete = box.querySelector('[data-preset-delete]');

        function read() {
            var f = box.querySelectorAll('[data-field]');
            return Array.prototype.map.call(f, function (i) { return i.value.trim(); }).filter(Boolean).join('\n');
        }
        function write(text) {
            var fields = box.querySelectorAll('[data-field]');
            if (single) { fields[0].value = text; return; }
            var list = box.querySelector('[data-lines-list]');
            var lines = text.split('\n');
            var tpl = fields[0].cloneNode(false);
            list.innerHTML = '';
            lines.forEach(function (l) { var i = tpl.cloneNode(false); i.value = l; list.appendChild(i); });
            if (box._refresh) box._refresh();
        }
        function say(msg, bad) { note.textContent = msg || ''; note.className = 'pe-note ' + (bad ? 'text-danger' : 'text-success'); }
        function selected() { return (presets[kind] || []).find(function (p) { return String(p.id) === select.value; }); }
        function sync() {
            var p = selected();
            btnDelete.hidden = ! p;
            btnDefault.hidden = ! p || p.is_default;
        }
        function render(selectId) {
            select.innerHTML = '<option value="">Choose a saved wording…</option>';
            (presets[kind] || []).forEach(function (p) {
                var o = document.createElement('option');
                o.value = p.id;
                o.textContent = (p.is_default ? '★ ' : '') + p.body.replace(/\n/g, ' / ');
                if (selectId && p.id === selectId) o.selected = true;
                select.appendChild(o);
            });
            sync();
        }

        render(null);

        // The default fills an empty box, so a new PO shows it without a click.
        var dflt = (presets[kind] || []).find(function (p) { return p.is_default; });
        if (dflt && ! read()) { write(dflt.body); select.value = String(dflt.id); sync(); }

        select.addEventListener('change', function () {
            var p = selected();
            if (p) write(p.body);
            say('');
            sync();
        });

        box.querySelector('[data-preset-save]').addEventListener('click', function () {
            var text = read();
            if (! text) { say('Type the wording first.', true); return; }
            call(routes.store, 'POST', { kind: kind, body: text }).then(function (r) {
                if (! r.ok) { say(r.data.message || 'Could not save.', true); return; }
                presets[kind] = r.data.presets; render(r.data.selected); say(r.data.message);
            });
        });
        btnDefault.addEventListener('click', function () {
            var p = selected(); if (! p) return;
            call(routes.def.replace(':id', p.id), 'POST').then(function (r) {
                if (! r.ok) { say(r.data.message || 'Could not set.', true); return; }
                presets[kind] = r.data.presets; render(r.data.selected); say(r.data.message);
            });
        });
        btnDelete.addEventListener('click', async function () {
            var p = selected(); if (! p) return;
            if (! await appConfirm('Remove this saved wording from the list? POs already made keep their text.')) return;
            call(routes.del.replace(':id', p.id), 'DELETE').then(function (r) {
                if (! r.ok) { say(r.data.message || 'Could not remove.', true); return; }
                presets[kind] = r.data.presets; render(null); say(r.data.message);
            });
        });
    });
})();
</script>
@endsection
