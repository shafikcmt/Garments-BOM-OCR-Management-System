@extends('layouts.app')

@section('title', 'General Stock — Review Before Merge')

@php
    $qty = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, '.', ','), '0'), '.');
    $coveredCount = $rows->where('covered', true)->count();
@endphp

@section('styles')
<style>
    .gx-merge-row.is-covered > td { background: #ecfdf3; }
    .gx-merge-row.is-covered > td:first-child { box-shadow: inset 3px 0 0 #16a34a; }
    .gx-merge-row.is-hidden > td { opacity: .5; }
    .gx-merge-row.is-hidden .js-name { text-decoration: line-through; }
    .gx-merge-row .js-adj { width: 92px; text-align: right; }
    .gx-merge-row td.is-adjusted { background: #fef3c7; }
    .gx-merge-table th { white-space: nowrap; }
    .gx-merge-chip { font-size: .72rem; font-weight: 600; }
    @media (prefers-color-scheme: dark) {
        :root:not([data-theme="light"]) .gx-merge-row.is-covered > td { background: rgba(22,163,74,.14); }
    }
    :root[data-theme="dark"] .gx-merge-row.is-covered > td { background: rgba(22,163,74,.14); }
</style>
@endsection

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'Store', 'url' => route('store.dashboard')],
        ['label' => 'General Stock'],
        ['label' => 'Purchase Requisition', 'url' => route('store.stock.requisitions.index')],
        ['label' => 'Requisition Approvals', 'url' => route('store.stock.requisitions.my-approvals')],
        ['label' => 'Review before merge'],
    ]" />

    @include('store.stock._stock-ui')

    @section('back_url', route('store.stock.requisitions.my-approvals'))
    <x-page-header icon="intersect" eyebrow="General Stock" title="Review Before Merge"
                   copy="Items already in stock are highlighted. Keep each one, change its Adj. Qty, or hide it from the Final requisition.">
    </x-page-header>

    @include('store._flash')

    <form method="POST" action="{{ route('store.stock.requisitions.merge') }}" id="mergeReviewForm">
        @csrf
        @foreach($sources as $source)
            <input type="hidden" name="ids[]" value="{{ $source->id }}">
        @endforeach
        {{-- One JSON field: a month's merge has more items than PHP takes as single fields. --}}
        <input type="hidden" name="lines_json" value="">

        <div class="card gx-stock-card mb-4">
            <div class="gx-stock-card-body">
                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <div class="small text-muted">
                        Merging {{ $sources->count() }} requisition{{ $sources->count() === 1 ? '' : 's' }}:
                        <strong>{{ $sources->pluck('requisition_no')->implode(', ') }}</strong>
                    </div>
                    <div class="ms-auto d-flex flex-wrap gap-2">
                        @if($coveredCount > 0)
                            <button type="button" class="btn btn-sm btn-outline-success" data-bulk="hide-covered">
                                <i class="bi bi-eye-slash me-1" aria-hidden="true"></i>Hide items in stock ({{ $coveredCount }})
                            </button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-bulk="reset">
                            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset
                        </button>
                    </div>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    <span class="small fw-semibold">To Be Procured for</span>
                    <x-planning-months :value="$planningMonths" label="" />
                    <span class="small text-muted"><strong>Adj. Qty</strong>: type a quantity to buy more or less than calculated. The Amount follows, and the extra months become Adj. Qty x the number of months.</span>
                </div>

                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table gx-merge-table mb-0">
                        <thead>
                            <tr>
                                <th rowspan="2">Item</th>
                                <th rowspan="2">Sections</th>
                                <th rowspan="2" class="text-end">Requested</th>
                                <th rowspan="2" class="text-end">In stock</th>
                                <th rowspan="2" class="text-end">Rate Appx.</th>
                                <th colspan="3" class="text-center">To Be Procured for 1 month</th>
                                <th rowspan="2" class="text-end" id="mergeActionHead">Action</th>
                            </tr>
                            <tr id="mergeSubHead">
                                <th class="text-end">Qty</th>
                                <th class="text-end">Adj. Qty</th>
                                <th class="text-end">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($rows as $row)
                                <tr class="gx-merge-row {{ $row['covered'] ? 'is-covered' : '' }}"
                                    data-key="{{ $row['key'] }}" data-name="{{ $row['name'] }}" data-needed="{{ $row['needed'] }}" data-rate="{{ $row['rate'] }}"
                                    data-plans="{{ json_encode($row['plans']) }}" data-covered="{{ $row['covered'] ? 1 : 0 }}">
                                    <td>
                                        <div class="fw-semibold js-name">{{ $row['name'] }}</div>
                                        <div class="small text-muted">
                                            @if($row['sku']){{ $row['sku'] }} · @endif{{ $row['uom'] }}
                                        </div>
                                    </td>
                                    <td class="small">{{ $row['sections'] ?: '—' }}</td>
                                    <td class="text-end">{{ $qty($row['requested']) }}</td>
                                    <td class="text-end">
                                        @if($row['stock'] === null)
                                            <span class="text-muted">—</span>
                                        @else
                                            {{ $qty($row['stock']) }}
                                        @endif
                                        @if($row['covered'])
                                            <div><span class="badge bg-success-subtle text-success gx-merge-chip">In stock</span></div>
                                        @elseif($row['partial'])
                                            <div><span class="badge bg-warning-subtle text-warning-emphasis gx-merge-chip">Partly in stock</span></div>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ $row['rate'] === null ? '—' : number_format($row['rate'], 2) }}</td>
                                    {{-- The To Be Procured cells, 1 month and each extra one, are added here by the script. --}}
                                    <td class="text-end text-nowrap js-action">
                                        <button type="button" class="btn btn-sm btn-outline-danger js-toggle">
                                            <i class="bi bi-eye-slash me-1" aria-hidden="true"></i><span>Hide</span>
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot><tr id="mergeTotals"></tr></tfoot>
                    </table>
                </div>

                <div class="d-flex flex-wrap align-items-center gap-3 mt-3 pt-3 border-top">
                    <span class="small text-muted" id="mergeSummary"></span>
                    <button type="submit" class="btn btn-primary ms-auto" id="mergeCreate">
                        <i class="bi bi-intersect me-1" aria-hidden="true"></i>Create Final Requisition
                    </button>
                </div>
                <p class="gx-stock-help mt-2 mb-0">
                    Hidden items stay on the department requisitions; they are only left off the Final one.
                    The Final requisition is a draft: you can still change Adj. Qty on it before submitting.
                </p>
            </div>
        </div>
    </form>
</div>

<script>
    (function () {
        var form = document.getElementById('mergeReviewForm');
        var rows = Array.prototype.slice.call(form.querySelectorAll('.gx-merge-row'));
        var summary = document.getElementById('mergeSummary');
        var create = document.getElementById('mergeCreate');
        var subHead = document.getElementById('mergeSubHead');
        var typed = {};   // row => the Adj. Qty the user typed
        var hidden = {};  // row => true
        var months = [];

        function money(v) { return v.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); }
        function plain(v) { return v === null || v === undefined || v === '' ? '' : String(Math.round(parseFloat(v))); }
        function shown(v) { return v === '' ? '—' : parseInt(v, 10).toLocaleString('en-US'); }

        rows.forEach(function (row, i) {
            var plans = JSON.parse(row.dataset.plans) || {};
            row.calculated = { 1: plain(row.dataset.needed) };
            Object.keys(plans).forEach(function (m) { row.calculated[m] = plain(plans[m]); });
            row.index = i;
            row.rate = parseFloat(row.dataset.rate) || 0;
        });

        function adjusted(row) {
            var v = typed[row.index];
            return v !== undefined && v !== '' && v !== row.calculated[1];
        }

        /* The server's rule (PlanningQty): an adjusted item is Adj. Qty x months, else last month's consumption. */
        function valueOf(row, m) {
            return adjusted(row) ? String(parseInt(typed[row.index], 10) * m) : row.calculated[m];
        }

        /* The groups of cells: 1 month, then each month ticked. */
        function draw() {
            months = [1].concat(Array.prototype.slice.call(form.querySelectorAll('input[name="months[]"]:checked'))
                .map(function (b) { return parseInt(b.value, 10); }).filter(function (m) { return m > 1; }).sort(function (a, b) { return a - b; }));

            form.querySelectorAll('.js-plan').forEach(function (cell) { cell.remove(); });

            var action = document.getElementById('mergeActionHead');
            months.slice(1).forEach(function (m) {
                var th = document.createElement('th');
                th.colSpan = 2; th.className = 'text-center js-plan'; th.textContent = 'To Be Procured for ' + m + ' months';
                action.parentNode.insertBefore(th, action);
                ['Qty', 'Amount'].forEach(function (label) {
                    var sub = document.createElement('th');
                    sub.className = 'text-end js-plan'; sub.textContent = label;
                    subHead.appendChild(sub);
                });
            });

            rows.forEach(function (row) {
                var before = row.querySelector('.js-action'), adj, box, cells = {};
                var cell = function (className) {
                    var td = document.createElement('td');
                    td.className = 'text-end js-plan ' + className;
                    row.insertBefore(td, before);
                    return td;
                };

                months.forEach(function (m) {
                    var qty = cell('');
                    if (m === 1) { qty.textContent = shown(row.calculated[1]); adj = cell(''); }
                    cells[m] = { qty: qty, amount: cell('fw-semibold') };
                });

                box = document.createElement('input');
                box.type = 'text'; box.inputMode = 'numeric'; box.maxLength = 10; box.autocomplete = 'off';
                box.className = 'form-control form-control-sm d-inline-block js-adj';
                box.setAttribute('aria-label', 'Adj. Qty for ' + row.dataset.name);
                box.value = valueOf(row, 1);
                box.disabled = !! hidden[row.index];

                function show() {
                    months.forEach(function (m) {
                        var v = valueOf(row, m);
                        if (m > 1) { cells[m].qty.textContent = shown(v); }
                        cells[m].amount.textContent = v === '' ? '—' : money(parseInt(v, 10) * row.rate);
                    });
                    adj.classList.toggle('is-adjusted', adjusted(row));
                }
                box.addEventListener('input', function () {
                    box.value = box.value.replace(/\D/g, '').replace(/^0+(?=\d)/, '');
                    typed[row.index] = box.value;
                    show(); refresh();
                });
                box.addEventListener('change', function () { box.value = valueOf(row, 1); });
                box.addEventListener('focus', function () { box.select(); });
                box.addEventListener('keydown', function (event) {
                    // Enter goes down the column, never creates the requisition.
                    if (event.key !== 'Enter') { return; }
                    event.preventDefault();
                    var column = Array.prototype.slice.call(form.querySelectorAll('.js-adj:not(:disabled)'));
                    var next = column[column.indexOf(box) + 1];
                    if (next) { next.focus(); }
                });
                adj.appendChild(box);
                show();
            });
            refresh();
        }

        function setHidden(row, hide) {
            hidden[row.index] = hide;
            row.classList.toggle('is-hidden', hide);
            row.querySelectorAll('.js-adj').forEach(function (box) { box.disabled = hide; });
            var btn = row.querySelector('.js-toggle');
            btn.querySelector('span').textContent = hide ? 'Show' : 'Hide';
            btn.querySelector('i').className = 'bi me-1 ' + (hide ? 'bi-eye' : 'bi-eye-slash');
        }

        function refresh() {
            var on = rows.filter(function (row) { return ! hidden[row.index]; });
            summary.textContent = on.length + ' of ' + rows.length + ' items will be on the Final requisition.';
            create.disabled = on.length === 0;

            var html = '<td colspan="5" class="text-end fw-bold">Total</td>';
            months.forEach(function (m) {
                var total = on.reduce(function (sum, row) { return sum + (parseInt(valueOf(row, m), 10) || 0) * row.rate; }, 0);
                html += '<td' + (m === 1 ? ' colspan="2"' : '') + '></td><td class="text-end fw-bold" data-total="' + m + '">' + money(total) + '</td>';
            });
            document.getElementById('mergeTotals').innerHTML = html + '<td></td>';
        }

        rows.forEach(function (row) {
            row.querySelector('.js-toggle').addEventListener('click', function () { setHidden(row, ! hidden[row.index]); refresh(); });
        });

        form.querySelectorAll('[data-bulk]').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (btn.dataset.bulk === 'hide-covered') {
                    rows.forEach(function (row) { if (row.dataset.covered === '1') { setHidden(row, true); } });
                    refresh();
                }
                if (btn.dataset.bulk === 'reset') {
                    typed = {};
                    rows.forEach(function (row) { setHidden(row, false); });
                    draw();
                }
            });
        });

        form.addEventListener('change', function (event) { if (event.target.name === 'months[]') { draw(); } });

        form.addEventListener('submit', function () {
            var lines = {};
            rows.forEach(function (row) {
                var line = {};
                if (adjusted(row)) { line.adjustment = typed[row.index]; }
                if (hidden[row.index]) { line.include = '0'; }
                if (Object.keys(line).length) { lines[row.dataset.key] = line; }
            });
            form.elements.lines_json.value = JSON.stringify(lines);
        });

        draw();
    })();
</script>
@endsection
