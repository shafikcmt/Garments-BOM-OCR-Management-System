@extends('layouts.app')

@section('title', 'General Stock — '.($cs ? 'Edit '.$cs->cs_no : 'New Comparative Statement'))

@php
    $max = $maxSuppliers;
    $suppliersByKey = collect($state['suppliers'])->mapWithKeys(fn ($s, $idx) => [(string) ($s['key'] ?? $idx) => $s]);

    // A new sheet starts with the minimum number of supplier columns open.
    $active = $suppliersByKey->isEmpty() ? range(0, max(1, $minSuppliers) - 1) : $suppliersByKey->keys()->map(fn ($k) => (int) $k)->all();

    $lines = array_values($state['lines']);
    $categoryNames = collect($lines)->pluck('category')->filter()->unique()->values();
    $totalCols = 5 + ($max * 3) + 1;
    $fmt = fn ($n) => $n === null || $n === '' ? '' : rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchasing'],
        ['label' => 'Comparative Statements', 'url' => route('store.purchasing.cs.index')],
        ['label' => $cs ? $cs->cs_no : 'New'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="columns-gap" eyebrow="General Stock Purchasing"
                   :title="$cs ? 'Edit '.$cs->cs_no : 'New Comparative Statement'">
        <x-slot:actions>
            <a href="{{ $cs ? route('store.purchasing.cs.show', $cs) : route('store.purchasing.queue') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back
            </a>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @if($cs?->return_note)
        <div class="alert alert-warning">
            <strong>Sent back{{ $cs->returnedBy ? ' by '.$cs->returnedBy->name : '' }}:</strong> {{ $cs->return_note }}
        </div>
    @endif

    <form method="POST" id="csForm" novalidate
          action="{{ $cs ? route('store.purchasing.cs.update', $cs) : route('store.purchasing.cs.store') }}">
        @csrf
        @if($cs) @method('PUT') @endif
        {{-- The item grid is sent as this one field (see ComparativeStatementController::unpackLines). --}}
        <input type="hidden" name="lines_json" id="linesJson" value="">

        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="row g-3">
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="csNo">CS No</label>
                        <input type="text" id="csNo" class="form-control" value="{{ $nextNo }}" readonly>
                    </div>
                    <div class="col-6 col-md-3">
                        <label class="form-label" for="csDate">Date</label>
                        <input type="date" id="csDate" name="cs_date" class="form-control @error('cs_date') is-invalid @enderror" value="{{ $state['cs_date'] }}">
                        @error('cs_date')<div class="invalid-feedback">{{ $message }}</div>@enderror
                    </div>
                </div>
            </div>
        </div>

        {{-- Suppliers being compared. Up to $max column groups; a closed slot is hidden AND
             disabled, so it posts nothing. --}}
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Suppliers compared</h5>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="addSupplier">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add supplier
                    </button>
                </div>
                @error('suppliers')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror
                <div class="row g-3" id="supplierSlots">
                    @for($k = 0; $k < $max; $k++)
                        @php($s = $suppliersByKey[(string) $k] ?? [])
                        @php($on = in_array($k, $active, true))
                        <div class="col-12 col-md-6 col-xl-3" data-slot="{{ $k }}" @unless($on) hidden @endunless>
                            <div class="border rounded p-3 h-100">
                                <input type="hidden" name="suppliers[{{ $k }}][key]" value="{{ $k }}" @unless($on) disabled @endunless>
                                <input type="hidden" name="suppliers[{{ $k }}][general_stock_supplier_id]" value="{{ $s['general_stock_supplier_id'] ?? '' }}" data-f="supplier-id" @unless($on) disabled @endunless>
                                <div class="d-flex justify-content-between align-items-center mb-2">
                                    <strong>Supplier {{ $k + 1 }}</strong>
                                    <button type="button" class="btn btn-sm btn-outline-danger" data-remove="{{ $k }}">
                                        <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove
                                    </button>
                                </div>
                                <label class="form-label small" for="pick{{ $k }}">From supplier list</label>
                                <select id="pick{{ $k }}" class="form-select form-select-sm mb-2" data-pick="{{ $k }}" @unless($on) disabled @endunless>
                                    <option value="">Choose a saved supplier</option>
                                    @foreach($savedSuppliers as $gs)
                                        <option value="{{ $gs->id }}" data-name="{{ $gs->name }}" data-address="{{ $gs->address }}" data-phone="{{ $gs->phone }}"
                                            @selected((string) ($s['general_stock_supplier_id'] ?? '') === (string) $gs->id)>{{ $gs->name }}</option>
                                    @endforeach
                                </select>
                                <label class="form-label small" for="sname{{ $k }}">Name</label>
                                <input type="text" id="sname{{ $k }}" name="suppliers[{{ $k }}][name]" value="{{ $s['name'] ?? '' }}"
                                       class="form-control form-control-sm mb-2 @error('suppliers.'.$k.'.name') is-invalid @enderror" data-f="name" @unless($on) disabled @endunless>
                                @error('suppliers.'.$k.'.name')<div class="invalid-feedback d-block mb-2">{{ $message }}</div>@enderror
                                <label class="form-label small" for="sphone{{ $k }}">Phone</label>
                                <input type="text" id="sphone{{ $k }}" name="suppliers[{{ $k }}][phone]" value="{{ $s['phone'] ?? '' }}" class="form-control form-control-sm mb-2" data-f="phone" @unless($on) disabled @endunless>
                                <label class="form-label small" for="saddr{{ $k }}">Address</label>
                                <textarea id="saddr{{ $k }}" name="suppliers[{{ $k }}][address]" rows="2" class="form-control form-control-sm mb-2" data-f="address" @unless($on) disabled @endunless>{{ $s['address'] ?? '' }}</textarea>
                                <label class="form-label small" for="sterms{{ $k }}">Terms (VAT, credit)</label>
                                <textarea id="sterms{{ $k }}" name="suppliers[{{ $k }}][terms]" rows="2" class="form-control form-control-sm mb-2" @unless($on) disabled @endunless>{{ $s['terms'] ?? 'Excluding VAT. One month credit along with work order.' }}</textarea>
                                <label class="form-label small" for="scomment{{ $k }}">Comment <span class="text-muted">(optional)</span></label>
                                <textarea id="scomment{{ $k }}" name="suppliers[{{ $k }}][comment]" rows="2" class="form-control form-control-sm mb-2"
                                          placeholder="e.g. N.B. The model offered does not match the sample." @unless($on) disabled @endunless>{{ $s['comment'] ?? '' }}</textarea>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="recommended_supplier" id="rec{{ $k }}" value="{{ $k }}" @checked((string) ($state['recommended'] ?? '') === (string) $k) @unless($on) disabled @endunless>
                                    <label class="form-check-label small" for="rec{{ $k }}">Recommended supplier</label>
                                </div>
                            </div>
                        </div>
                    @endfor
                </div>
            </div>
        </div>

        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Items and rates</h5>
                    <div class="d-flex gap-2 flex-wrap">
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="pickLowest">
                            <i class="bi bi-arrow-down-circle me-1" aria-hidden="true"></i>Choose lowest price for every item
                        </button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="pickRecommended">
                            <i class="bi bi-hand-thumbs-up me-1" aria-hidden="true"></i>Choose recommended supplier
                        </button>
                    </div>
                </div>
                @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

                <div class="row g-2 align-items-end mb-2" id="gridTools">
                    <div class="col-12 col-md-3">
                        <label class="form-label small mb-1" for="rowSearch">Find an item</label>
                        <input type="search" id="rowSearch" class="form-control form-control-sm" placeholder="Type part of an item name">
                    </div>
                    @if($categoryNames->count() > 1)
                        <div class="col-6 col-md-2">
                            <label class="form-label small mb-1" for="catFilter">Category</label>
                            <select id="catFilter" class="form-select form-select-sm">
                                <option value="">All categories</option>
                                @foreach($categoryNames as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div class="col-6 col-md-3">
                        <label class="form-label small mb-1" for="viewFilter">Show</label>
                        <select id="viewFilter" class="form-select form-select-sm">
                            <option value="">All items</option>
                            <option value="unpriced">Items still missing a price</option>
                            <option value="nochoice">Items with no supplier chosen</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <label class="form-label small mb-1" for="freezeCols">Freeze columns</label>
                        <select id="freezeCols" class="form-select form-select-sm">
                            <option value="0">None</option>
                            <option value="2">Item</option>
                            <option value="3">Item, Qty</option>
                            <option value="4">Item to Specification</option>
                            <option value="5">Item to Current supplier</option>
                        </select>
                    </div>
                    <div class="col-6 col-md-2">
                        <button type="button" class="btn btn-sm btn-outline-secondary w-100" id="copyList" title="Copy the items in order, to paste into Excel. Paste a supplier price column back into the first price box with Ctrl+V.">
                            <i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy item list
                        </button>
                    </div>
                    <div class="col-12 d-flex flex-wrap gap-1" id="progress" aria-live="polite"></div>
                </div>
                <div class="table-responsive gx-stock-scroll" id="csScroll">
                    <table class="table align-middle gx-stock-table" id="csTable">
                        <thead>
                            <tr>
                                <th rowspan="2" style="min-width:40px;">#</th>
                                <th rowspan="2" style="min-width:220px;">Item</th>
                                <th rowspan="2" style="min-width:110px;">Qty</th>
                                <th rowspan="2" style="min-width:160px;">Specification / Brand &amp; Model</th>
                                <th rowspan="2" style="min-width:150px;">Current supplier</th>
                                @for($k = 0; $k < $max; $k++)
                                    <th colspan="3" class="text-center" data-slot="{{ $k }}" data-head="{{ $k }}" @unless(in_array($k, $active, true)) hidden @endunless>{{ trim((string) ($suppliersByKey[(string) $k]['name'] ?? '')) ?: 'Supplier ' . ($k + 1) }}</th>
                                @endfor
                                <th rowspan="2" style="min-width:150px;">Remarks</th>
                            </tr>
                            <tr>
                                @for($k = 0; $k < $max; $k++)
                                    <th data-slot="{{ $k }}" style="min-width:140px;" @unless(in_array($k, $active, true)) hidden @endunless>Spec / Model</th>
                                    <th data-slot="{{ $k }}" style="min-width:150px;" @unless(in_array($k, $active, true)) hidden @endunless>Unit price &middot; Choose</th>
                                    <th data-slot="{{ $k }}" class="text-end" style="min-width:100px;" @unless(in_array($k, $active, true)) hidden @endunless>Total</th>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($lines as $i => $line)
                                @if(filled($line['category'] ?? null) && ($i === 0 || ($lines[$i - 1]['category'] ?? null) !== $line['category']))
                                    <tr class="table-light" data-cat-row="{{ $line['category'] }}">
                                        <td colspan="{{ $totalCols }}" class="fw-semibold"><span class="d-inline-block position-sticky" style="left:.5rem;"><i class="bi bi-tags text-primary me-1" aria-hidden="true"></i>{{ $line['category'] }}</span></td>
                                    </tr>
                                @endif
                                <tr data-line="{{ $i }}" data-name="{{ mb_strtolower($line['item_name'] ?? '') }}" data-cat="{{ $line['category'] ?? '' }}">
                                    <td>{{ $i + 1 }}
                                        <input type="hidden" name="lines[{{ $i }}][purchase_requisition_item_id]" value="{{ $line['purchase_requisition_item_id'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][item_name]" value="{{ $line['item_name'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][uom]" value="{{ $line['uom'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][category]" value="{{ $line['category'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][requisition_no]" value="{{ $line['requisition_no'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][last_rate]" value="{{ $line['last_rate'] ?? '' }}">
                                        <input type="hidden" name="lines[{{ $i }}][max_qty]" value="{{ $line['max_qty'] ?? '' }}">
                                    </td>
                                    <td>
                                        <div class="fw-semibold">{{ $line['item_name'] ?? '' }}</div>
                                        <div class="small text-muted">
                                            {{ $line['uom'] ?? '' }}
                                            @if(!empty($line['requisition_no'])) &middot; {{ $line['requisition_no'] }}@endif
                                            @if(isset($line['last_rate']) && $line['last_rate'] !== '' && $line['last_rate'] !== null) &middot; last rate {{ $fmt($line['last_rate']) }}@endif
                                        </div>
                                    </td>
                                    <td>
                                        <input type="number" step="any" min="0" name="lines[{{ $i }}][qty]" value="{{ $line['qty'] ?? '' }}"
                                               class="form-control form-control-sm text-end @error('lines.'.$i.'.qty') is-invalid @enderror" data-qty
                                               @if(!empty($line['max_qty'])) max="{{ $line['max_qty'] }}" @endif aria-label="Quantity of {{ $line['item_name'] ?? 'item' }}">
                                        @error('lines.'.$i.'.qty')<div class="invalid-feedback">{{ $message }}</div>@enderror
                                    </td>
                                    <td><input type="text" name="lines[{{ $i }}][specification]" value="{{ $line['specification'] ?? '' }}" class="form-control form-control-sm" aria-label="Specification"></td>
                                    <td><input type="text" name="lines[{{ $i }}][current_supplier]" value="{{ $line['current_supplier'] ?? '' }}" class="form-control form-control-sm" aria-label="Current supplier"></td>
                                    @for($k = 0; $k < $max; $k++)
                                        @php($on = in_array($k, $active, true))
                                        @php($q = $line['quotes'][$k] ?? $line['quotes'][(string) $k] ?? [])
                                        <td data-slot="{{ $k }}" @unless($on) hidden @endunless>
                                            <input type="text" name="lines[{{ $i }}][quotes][{{ $k }}][spec]" value="{{ $q['spec'] ?? '' }}" class="form-control form-control-sm" aria-label="Supplier {{ $k + 1 }} specification" @unless($on) disabled @endunless>
                                        </td>
                                        <td data-slot="{{ $k }}" @unless($on) hidden @endunless>
                                            <div class="input-group input-group-sm">
                                                <span class="input-group-text">
                                                    <input class="form-check-input mt-0" type="radio" name="lines[{{ $i }}][selected]" value="{{ $k }}"
                                                           @checked((string) ($line['selected'] ?? '') === (string) $k) data-choose="{{ $k }}" aria-label="Choose supplier {{ $k + 1 }} for this item" @unless($on) disabled @endunless>
                                                </span>
                                                <input type="number" step="any" min="0" name="lines[{{ $i }}][quotes][{{ $k }}][price]" value="{{ $q['price'] ?? '' }}"
                                                       class="form-control text-end @error('lines.'.$i.'.quotes.'.$k.'.price') is-invalid @enderror" data-price="{{ $k }}" aria-label="Supplier {{ $k + 1 }} unit price" @unless($on) disabled @endunless>
                                            </div>
                                        </td>
                                        <td data-slot="{{ $k }}" class="text-end" data-total="{{ $k }}" @unless($on) hidden @endunless>—</td>
                                    @endfor
                                    <td>
                                        <input type="text" name="lines[{{ $i }}][remarks]" value="{{ $line['remarks'] ?? '' }}" class="form-control form-control-sm" aria-label="Remarks">
                                        <div class="small text-warning-emphasis mt-1" data-manual-note hidden>Chosen manually, not the lowest price.</div>
                                        <button type="button" class="btn btn-sm btn-outline-danger mt-1" data-remove-line><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove item</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr class="table-light fw-semibold">
                                <td colspan="5" class="text-end">Total per supplier</td>
                                @for($k = 0; $k < $max; $k++)
                                    <td data-slot="{{ $k }}" @unless(in_array($k, $active, true)) hidden @endunless></td>
                                    <td data-slot="{{ $k }}" class="text-end" @unless(in_array($k, $active, true)) hidden @endunless>Total</td>
                                    <td data-slot="{{ $k }}" class="text-end" data-sum="{{ $k }}" @unless(in_array($k, $active, true)) hidden @endunless>0</td>
                                @endfor
                                <td></td>
                            </tr>
                            <tr class="fw-semibold">
                                <td colspan="5" class="text-end">Total of the suppliers chosen</td>
                                <td colspan="{{ $max * 3 + 1 }}"><span id="chosenTotal">0</span></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
            </div>
        </div>

        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="row g-3">
                    <div class="col-12 col-lg-6">
                        <label class="form-label" for="recommendation">Recommendation from committee members</label>
                        <textarea id="recommendation" name="recommendation" rows="3" class="form-control" placeholder="Based on the terms and conditions, quality and lead time, we could go with ...">{{ $state['recommendation'] }}</textarea>
                    </div>
                    <div class="col-12 col-lg-6">
                        <label class="form-label" for="remarks">Remarks</label>
                        <textarea id="remarks" name="remarks" rows="3" class="form-control">{{ $state['remarks'] }}</textarea>
                    </div>
                    <div class="col-12">
                        <label class="form-label">Signature boxes on the printed form</label>
                        @php($signSlots = range(0, \App\Models\GsComparativeStatement::MAX_SIGNATORIES - 1))
                        <div class="row g-2">
                            @foreach($signSlots as $i)
                                @php($box = $state['signatories'][$i] ?? ['label' => '', 'role' => 'blank'])
                                <div class="col-12 col-md-6 col-xl">
                                    <input type="text" name="signatories[{{ $i }}][label]" value="{{ $box['label'] ?? '' }}" maxlength="60" class="form-control form-control-sm mb-1" placeholder="Box {{ $i + 1 }} title (empty = not printed)">
                                    <select name="signatories[{{ $i }}][role]" class="form-select form-select-sm">
                                        @foreach(\App\Models\GsComparativeStatement::SIGN_ROLES as $key => $text)
                                            <option value="{{ $key }}" @selected(($box['role'] ?? 'blank') === $key)>{{ $text }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="d-flex flex-wrap gap-2 mb-5">
            <button type="submit" name="action" value="draft" class="btn btn-outline-primary">
                <i class="bi bi-save me-1" aria-hidden="true"></i>Save Draft
            </button>
            <button type="submit" name="action" value="submit" class="btn btn-primary">
                <i class="bi bi-send me-1" aria-hidden="true"></i>Save &amp; Send for Checking
            </button>
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('csForm');
    var maxSlots = {{ $max }};

    function num(v) { var n = parseFloat(v); return isNaN(n) ? null : n; }
    function fmt(n) { return n.toLocaleString('en-US', { maximumFractionDigits: 2 }); }
    function slotOn(k) { var el = form.querySelector('[data-slot="' + k + '"]'); return el && !el.hidden; }
    function activeKeys() { var out = []; for (var k = 0; k < maxSlots; k++) if (slotOn(k)) out.push(k); return out; }

    function recalc() {
        var keys = activeKeys();
        var sums = {}, chosen = 0;
        keys.forEach(function (k) { sums[k] = 0; });

        form.querySelectorAll('tr[data-line]').forEach(function (row) {
            var qty = num(row.querySelector('[data-qty]').value) || 0;
            var lowest = null, manual = false;
            keys.forEach(function (k) {
                var p = num(row.querySelector('[data-price="' + k + '"]').value);
                if (p !== null && (lowest === null || p < lowest)) lowest = p;
            });
            keys.forEach(function (k) {
                var input = row.querySelector('[data-price="' + k + '"]');
                var p = num(input.value);
                var cell = row.querySelector('[data-total="' + k + '"]');
                cell.textContent = p === null ? '—' : fmt(qty * p);
                if (p !== null) sums[k] += qty * p;
                input.classList.toggle('border-success', p !== null && p === lowest);
                input.classList.toggle('text-success', p !== null && p === lowest);
                var radio = row.querySelector('[data-choose="' + k + '"]');
                if (radio && radio.checked && p !== null) chosen += qty * p;
                // The chosen supplier's price is shaded, so the choice is easy to see.
                input.classList.toggle('bg-success-subtle', !!(radio && radio.checked && p !== null));
                if (radio && radio.checked && p !== null && p - lowest > 0.00001) manual = true;
            });
            var note = row.querySelector('[data-manual-note]');
            if (note) note.hidden = !manual;
        });

        keys.forEach(function (k) { form.querySelector('[data-sum="' + k + '"]').textContent = fmt(sums[k]); });
        document.getElementById('chosenTotal').textContent = fmt(chosen);
    }

    function lowestKey(row) {
        var best = null, bestKey = null;
        activeKeys().forEach(function (k) {
            var p = num(row.querySelector('[data-price="' + k + '"]').value);
            if (p !== null && (best === null || p < best)) { best = p; bestKey = k; }
        });
        return bestKey;
    }

    function choose(row, k) {
        var r = row.querySelector('[data-choose="' + k + '"]');
        if (r && !r.disabled) r.checked = true;
    }

    document.getElementById('pickLowest').addEventListener('click', function () {
        form.querySelectorAll('tr[data-line]').forEach(function (row) {
            var k = lowestKey(row);
            if (k !== null) choose(row, k);
        });
        recalc();
    });

    document.getElementById('pickRecommended').addEventListener('click', function () {
        var rec = form.querySelector('input[name="recommended_supplier"]:checked');
        if (!rec) return;
        form.querySelectorAll('tr[data-line]').forEach(function (row) {
            var p = num(row.querySelector('[data-price="' + rec.value + '"]').value);
            if (p !== null) choose(row, rec.value);
        });
        recalc();
    });

    // An item with no supplier chosen yet takes the lowest price as soon as it is typed.
    form.addEventListener('input', function (e) {
        if (e.target.matches('[data-price]')) {
            var row = e.target.closest('tr[data-line]');
            if (!row.querySelector('[data-choose]:checked')) {
                var k = lowestKey(row);
                if (k !== null) choose(row, k);
            }
        }
        if (e.target.matches('[data-price],[data-qty]')) recalc();
    });
    form.addEventListener('change', function (e) { if (e.target.matches('[data-choose]')) recalc(); });

    // The real supplier name once it is typed or picked; "Supplier N" until then.
    function supplierLabel(k) {
        var box = form.querySelector('#supplierSlots [data-slot="' + k + '"]');
        var field = box && box.querySelector('[data-f="name"]');
        var name = field ? field.value.trim() : '';
        return name || ('Supplier ' + (k + 1));
    }
    function refreshHeads() {
        form.querySelectorAll('th[data-head]').forEach(function (th) {
            th.textContent = supplierLabel(parseInt(th.dataset.head, 10));
        });
        if (typeof progress === 'function') progress();
    }
    form.addEventListener('input', function (e) { if (e.target.matches('[data-f="name"]')) refreshHeads(); });

    function setSlot(k, on) {
        form.querySelectorAll('[data-slot="' + k + '"]').forEach(function (el) {
            el.hidden = !on;
            el.querySelectorAll('input,select,textarea').forEach(function (f) { f.disabled = !on; });
        });
        if (!on) {
            form.querySelectorAll('[data-choose="' + k + '"]').forEach(function (r) { r.checked = false; });
            form.querySelectorAll('[data-price="' + k + '"]').forEach(function (p) { p.value = ''; });
            var rec = document.getElementById('rec' + k); if (rec) rec.checked = false;
        }
        refreshHeads();
    }

    document.getElementById('addSupplier').addEventListener('click', function () {
        for (var k = 0; k < maxSlots; k++) { if (!slotOn(k)) { setSlot(k, true); recalc(); return; } }
    });
    form.querySelectorAll('[data-remove]').forEach(function (b) {
        b.addEventListener('click', function () { setSlot(parseInt(b.dataset.remove, 10), false); recalc(); });
    });

    // Take an item off this statement. The row (and its quotes) is not sent when the form is saved.
    form.addEventListener('click', async function (e) {
        var btn = e.target.closest('[data-remove-line]');
        if (!btn) return;

        var tr = btn.closest('tr[data-line]');
        if (form.querySelectorAll('tr[data-line]').length <= 1) {
            appAlert('A statement needs at least one item.');
            return;
        }

        var nameEl = tr.querySelector('.fw-semibold');
        if (!await appConfirm('Remove "' + (nameEl ? nameEl.textContent.trim() : 'this item') + '" from the statement? Press Save to keep the change.')) return;

        var cat = tr.dataset.cat;
        tr.remove();
        rows = rows.filter(function (r) { return r !== tr; });

        // A category heading with no item left under it goes too.
        if (cat) {
            var left = Array.prototype.some.call(form.querySelectorAll('tr[data-line]'), function (r) { return r.dataset.cat === cat; });
            if (!left) form.querySelectorAll('tr[data-cat-row]').forEach(function (h) { if (h.dataset.catRow === cat) h.remove(); });
        }

        recalc();
        applyFilter();
        progress();
    });

    // Picking a saved supplier fills the details; they stay editable.
    form.querySelectorAll('[data-pick]').forEach(function (sel) {
        sel.addEventListener('change', function () {
            var k = sel.dataset.pick, opt = sel.options[sel.selectedIndex];
            var box = form.querySelector('[data-slot="' + k + '"]');
            box.querySelector('[data-f="supplier-id"]').value = sel.value;
            if (!sel.value) return;
            box.querySelector('[data-f="name"]').value = opt.dataset.name || '';
            box.querySelector('[data-f="phone"]').value = opt.dataset.phone || '';
            box.querySelector('[data-f="address"]').value = opt.dataset.address || '';
            refreshHeads();
        });
    });

    // ---------------------------------------------------------------- long lists
    var rows = Array.prototype.slice.call(form.querySelectorAll('tr[data-line]'));
    var search = document.getElementById('rowSearch');
    var catSel = document.getElementById('catFilter');
    var viewSel = document.getElementById('viewFilter');

    function priced(row, k) { return num(row.querySelector('[data-price="' + k + '"]').value) !== null; }

    function applyFilter() {
        var needle = (search.value || '').trim().toLowerCase();
        var cat = catSel ? catSel.value : '';
        var view = viewSel.value;
        var keys = activeKeys();
        var shownCats = {};
        rows.forEach(function (row) {
            var show = true;
            if (needle && row.dataset.name.indexOf(needle) === -1) show = false;
            if (cat && row.dataset.cat !== cat) show = false;
            if (view === 'unpriced' && !keys.some(function (k) { return !priced(row, k); })) show = false;
            if (view === 'nochoice' && row.querySelector('[data-choose]:checked')) show = false;
            row.hidden = !show;
            if (show) shownCats[row.dataset.cat] = true;
        });
        form.querySelectorAll('tr[data-cat-row]').forEach(function (h) { h.hidden = !shownCats[h.dataset.catRow]; });
    }

    // One compact pill per supplier: green once every item has a price.
    function chip(html, done) {
        return '<span class="badge rounded-pill fw-normal border ' + (done ? 'bg-success-subtle text-success-emphasis border-success-subtle' : 'bg-light text-body-secondary') + '">' + html + '</span>';
    }

    function progress() {
        var keys = activeKeys(), n = rows.length, parts = [];
        keys.forEach(function (k) {
            var c = rows.filter(function (r) { return priced(r, k); }).length;
            // The name is typed by a person and this line is set as HTML, so escape it.
            var label = supplierLabel(k).replace(/[&<>"']/g, function (ch) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[ch]; });
            parts.push(chip(label + ' <strong>' + c + '/' + n + '</strong>', c === n));
        });
        var chosen = rows.filter(function (r) { return r.querySelector('[data-choose]:checked'); }).length;
        parts.push(chip('Chosen <strong>' + chosen + '/' + n + '</strong>', chosen === n));
        document.getElementById('progress').innerHTML = parts.join('');
    }

    [search, catSel, viewSel].forEach(function (el) { if (el) el.addEventListener('input', applyFilter); });
    form.addEventListener('input', function (e) { if (e.target.matches('[data-price]')) progress(); });
    form.addEventListener('change', progress);

    function visibleRows() { return rows.filter(function (r) { return !r.hidden; }); }

    // Enter moves down to the same supplier's price on the next item.
    form.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter' || !e.target.matches('[data-price],[data-qty]')) return;
        e.preventDefault();
        var sel = e.target.matches('[data-price]') ? '[data-price="' + e.target.dataset.price + '"]' : '[data-qty]';
        var vis = visibleRows(), at = vis.indexOf(e.target.closest('tr[data-line]'));
        var next = vis[at + 1];
        if (next) { var f = next.querySelector(sel); f.focus(); f.select(); }
    });

    // Item, UoM and quantity of the items shown, tab-separated: pastes into Excel as three columns.
    document.getElementById('copyList').addEventListener('click', function () {
        var lines = visibleRows().map(function (r) {
            var cells = r.querySelectorAll('td');
            return [r.querySelector('.fw-semibold').textContent.trim(), r.querySelector('[name$="[uom]"]').value, r.querySelector('[data-qty]').value].join('\t');
        });
        var text = lines.join('\n'), btn = this;
        function done() { btn.innerHTML = '<i class="bi bi-check2 me-1" aria-hidden="true"></i>Copied ' + lines.length + ' item(s)'; }
        if (navigator.clipboard) { navigator.clipboard.writeText(text).then(done); }
        else { var t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); done(); }
    });

    // Paste a column (or several) straight from Excel.
    form.addEventListener('paste', function (e) {
        if (!e.target.matches('[data-price]')) return;
        var text = (e.clipboardData || window.clipboardData).getData('text');
        if (text.indexOf('\n') === -1 && text.indexOf('\t') === -1) return; // one value: normal paste
        e.preventDefault();
        var grid = text.replace(/\r/g, '').replace(/\n+$/, '').split('\n').map(function (r) { return r.split('\t'); });
        var keys = activeKeys(), k0 = keys.indexOf(parseInt(e.target.dataset.price, 10));
        var vis = visibleRows(), r0 = vis.indexOf(e.target.closest('tr[data-line]'));
        var filled = 0;
        grid.forEach(function (cells, ri) {
            var row = vis[r0 + ri];
            if (!row) return;
            cells.forEach(function (cell, ci) {
                var k = keys[k0 + ci];
                if (k === undefined) return;
                var v = cell.replace(/[^0-9.\-]/g, '');
                if (v === '' || isNaN(parseFloat(v))) return;
                row.querySelector('[data-price="' + k + '"]').value = v;
                filled++;
            });
            if (!row.querySelector('[data-choose]:checked')) { var lk = lowestKey(row); if (lk !== null) choose(row, lk); }
        });
        recalc(); progress(); applyFilter();
        var note = document.getElementById('progress');
        note.insertAdjacentHTML('beforeend', '<br><span class="text-success">Pasted ' + filled + ' price(s).</span>');
    });

    // Send the grid as one field: 500+ items would overrun PHP's input-variable limit as ordinary fields.
    form.addEventListener('submit', function () {
        var out = [];
        rows.forEach(function (row) {
            var o = {};
            row.querySelectorAll('input').forEach(function (inp) {
                if (!inp.name || inp.name.indexOf('lines[') !== 0 || inp.disabled) return;
                if (inp.type === 'radio' && !inp.checked) return;
                if (inp.value === '') return;
                var path = inp.name.match(/\[([^\]]*)\]/g).map(function (x) { return x.slice(1, -1); });
                path.shift();
                var t = o;
                path.forEach(function (key, idx) {
                    if (idx === path.length - 1) { t[key] = inp.value; }
                    else { t[key] = t[key] || {}; t = t[key]; }
                });
            });
            out.push(o);
        });
        document.getElementById('linesJson').value = JSON.stringify(out);
        form.querySelectorAll('tbody input').forEach(function (inp) { inp.disabled = true; });
    });

    recalc(); progress();
})();
</script>
<script>
// Freeze columns: the headings always stay on top while scrolling down the items, and
// the user picks how many left-hand columns stay put while scrolling sideways to the
// later suppliers. The choice is remembered on this browser.
(function () {
    var table = document.getElementById('csTable');
    var sel = document.getElementById('freezeCols');
    if (!table || !sel) return;
    var storeKey = 'cs_freeze_cols_user_{{ (int) auth()->id() }}';
    var styleEl = document.createElement('style');
    document.head.appendChild(styleEl);

    try { var saved = localStorage.getItem(storeKey); if (saved !== null && sel.querySelector('option[value="' + saved + '"]')) sel.value = saved; else sel.value = '2'; } catch (e) { sel.value = '2'; }

    function apply() {
        var rows = table.tHead.rows;
        var heads = Array.prototype.slice.call(rows[0].children);
        // Second heading row sits under the first one (supplier names).
        var css = '#csTable thead tr:nth-child(2) > th{top:' + rows[0].getBoundingClientRect().height + 'px}';
        var n = parseInt(sel.value, 10) || 0, left = 0;
        for (var i = 0; i < n && i < heads.length; i++) {
            var edge = i === n - 1 ? 'box-shadow:inset -2px 0 0 #cbd5e1;' : '';
            css += '#csTable thead tr:first-child > th:nth-child(' + (i + 1) + '){left:' + left + 'px;z-index:4;' + edge + '}'
                + '#csTable tbody tr[data-line] > td:nth-child(' + (i + 1) + '){position:sticky;left:' + left + 'px;z-index:1;background:#fff;' + edge + '}';
            left += heads[i].getBoundingClientRect().width;
        }
        styleEl.textContent = css;
    }

    sel.addEventListener('change', function () {
        try { localStorage.setItem(storeKey, sel.value); } catch (e) {}
        apply();
    });
    window.addEventListener('resize', apply);
    document.getElementById('addSupplier')?.addEventListener('click', function () { setTimeout(apply, 0); });
    apply();
    // Column widths settle once fonts and inputs have rendered.
    setTimeout(apply, 400);
})();
</script>
@endsection
