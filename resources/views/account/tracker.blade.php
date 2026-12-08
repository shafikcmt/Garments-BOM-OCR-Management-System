@extends('layouts.app')

@section('title', 'Payment Tracker')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $raw = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');
    $dmy = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
    $filtered = array_filter($filters ?? []);
@endphp
<style>
    .trk-table { font-size: 12px; white-space: nowrap; }
    .trk-table thead th { position: sticky; top: 0; background: #eef2f7; z-index: 2; text-align: center; vertical-align: middle; font-weight: 700; white-space: normal; min-width: 70px; }
    .trk-table td { vertical-align: middle; }
    .trk-table .trk-in { min-width: 92px; height: 26px; font-size: 12px; padding: 0 6px; }
    .trk-table .trk-in.is-wide { min-width: 160px; }
    .trk-table tr.is-continued td { color: #6b7280; }
    .trk-table tr.is-first td { border-top: 2px solid #cbd5e1; }
    .trk-table td.num { text-align: right; }
    .trk-table .is-dirty { background: #fef9c3; }
    .trk-wrap { max-height: 70vh; overflow: auto; }
</style>
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Accounts', 'url' => route('account.dashboard')], ['label' => 'Payment Tracker']]" />

    <x-page-header icon="table" eyebrow="Accounts" title="Payment Tracker"
                   copy="Every PI line of every payment request that has been prepared, filled in from the PRA and the Workspace. Copy it into your Excel, or type payment details here." />

    <x-flash />

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="list-ul" tone="primary" label="PI lines" :value="$totals['lines']" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="cash-stack" tone="primary" label="Total PI value" :value="$money($totals['value'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="check2-circle" tone="success" label="Payment done" :value="$money($totals['done'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="hourglass-split" tone="warning" label="Payment pending" :value="$money($totals['pending'])" /></div>
    </div>

    <x-card body-class="p-3">
        <form method="GET" class="row g-2 align-items-end mb-3">
            <div class="col-12 col-md-3">
                <label class="form-label small mb-1" for="fq">Search</label>
                <input type="search" id="fq" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="PRA, supplier, PO, PI, style, SC/LC">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="fb">Buyer</label>
                <select id="fb" name="buyer" class="form-select form-select-sm"><option value="">All</option>@foreach($buyers as $b)<option value="{{ $b }}" @selected(($filters['buyer'] ?? '') === $b)>{{ $b }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="fs">Season</label>
                <select id="fs" name="season" class="form-select form-select-sm"><option value="">All</option>@foreach($seasons as $s)<option value="{{ $s }}" @selected(($filters['season'] ?? '') === $s)>{{ $s }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small mb-1" for="fc">SC/LC No.</label>
                <select id="fc" name="sc" class="form-select form-select-sm"><option value="">All</option>@foreach($scNos as $n)<option value="{{ $n }}" @selected(\App\Models\SalesContract::keyFor($filters['sc'] ?? '') === \App\Models\SalesContract::keyFor($n))>{{ $n }}</option>@endforeach</select>
            </div>
            <div class="col-6 col-md-1">
                <label class="form-label small mb-1" for="fst">Payment</label>
                <select id="fst" name="state" class="form-select form-select-sm">
                    <option value="">All</option>
                    <option value="pending" @selected(($filters['state'] ?? '') === 'pending')>Pending</option>
                    <option value="done" @selected(($filters['state'] ?? '') === 'done')>Done</option>
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                @if($filtered)<a href="{{ route('account.tracker') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
            </div>
        </form>

        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#trkTable" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy with headings</button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#trkTable" data-heads="0"><i class="bi bi-clipboard-plus me-1" aria-hidden="true"></i>Copy rows only</button>
            <a href="{{ route('account.tracker.export', $filters) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>
            @if($canEdit)
                <button type="submit" form="detailsForm" class="btn btn-success btn-sm ms-auto" id="trkSave"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save payment details</button>
            @endif
            <span class="acc-copy-msg w-100" data-copy-msg role="status"></span>
        </div>
        @if($canEdit)
            <div class="small text-muted mb-2">Payment type, LC open date, charges and remarks can be typed, or pasted from Excel: click the first box and press Ctrl+V; a block of cells fills the boxes below and to the right. Then press <strong>Save payment details</strong>.</div>
        @endif

        <form method="POST" action="{{ route('account.tracker.details') }}" id="detailsForm">
            @csrf
            <div class="trk-wrap">
                <table class="table table-sm table-bordered align-middle mb-0 trk-table" id="trkTable">
                    <thead>
                        <tr>
                            <th>SL NO</th><th>PI Summary Serial No</th><th>Buyer</th><th>Season</th><th>Supplier Name</th><th>Style</th><th>PO Number</th><th>PI No.</th>
                            <th>Item</th><th>Qty</th><th>PI Value</th><th>Delivery Term</th><th>Payment Terms</th><th>SC/LC NO.</th>
                            <th>Payment Type</th><th>LC Open Date</th><th>Payment Ref No.</th><th>Submitted to AC</th><th>Payment Summary Approved Date</th>
                            <th>LC Opening Commission</th><th>Swift Charge</th><th>Stamp Duty</th><th>Acceptance Commission</th><th>Total Cost</th><th>Remarks</th><th>Payment Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    @forelse($rows as $r)
                        @php
                            $a = $r['account'];
                            $first = $r['first_of_pra'];
                            $editable = $canEdit && $first;
                            $charges = [(float) ($a['lc_commission'] ?? 0), (float) ($a['swift_charge'] ?? 0), (float) ($a['stamp_duty'] ?? 0), (float) ($a['acceptance_commission'] ?? 0)];
                        @endphp
                        <tr class="{{ $first ? 'is-first' : 'is-continued' }}" @if($editable) data-edit-row @endif>
                            <td>{{ $r['sl'] }}</td>
                            <td class="fw-semibold">{{ $r['pra_no'] }}</td>
                            <td>{{ $r['buyer'] }}</td>
                            <td>{{ $r['season'] }}</td>
                            <td>{{ $r['supplier'] }}</td>
                            <td>{{ $r['style'] }}</td>
                            <td>{{ $r['po_no'] }}</td>
                            <td>{{ $r['pi_no'] }}</td>
                            <td>{{ \Illuminate\Support\Str::limit($r['item'], 40) }}</td>
                            <td class="num" data-copy="{{ $raw($r['qty']) }}">{{ $r['qty'] !== null ? $raw($r['qty']) : '' }}</td>
                            <td class="num fw-semibold" data-copy="{{ $raw($r['pi_value']) }}">{{ $money($r['pi_value']) }}</td>
                            <td>{{ $r['delivery_term'] }}</td>
                            <td>{{ $r['payment_term'] }}</td>
                            <td>{{ $r['sc_no'] }}</td>
                            @if($editable)
                                <td data-copy="{{ $a['payment_type'] ?? '' }}"><select name="details[{{ $r['pra_id'] }}][payment_type]" data-col="payment_type" class="form-select form-select-sm trk-in"><option value=""></option>@foreach($types as $t)<option value="{{ $t }}" @selected(($a['payment_type'] ?? '') === $t)>{{ $t }}</option>@endforeach</select></td>
                                <td data-copy="{{ $a['lc_open_date'] ?? '' }}"><input type="date" name="details[{{ $r['pra_id'] }}][lc_open_date]" data-col="lc_open_date" value="{{ $a['lc_open_date'] ?? '' }}" class="form-control form-control-sm trk-in"></td>
                            @else
                                <td>{{ $a['payment_type'] ?? '' }}</td>
                                <td>{{ $dmy($a['lc_open_date'] ?? null) }}</td>
                            @endif
                            <td>{{ $r['payment_ref'] }}</td>
                            <td>{{ $dmy($r['submitted']) }}</td>
                            <td>{{ $dmy($r['approved']) }}</td>
                            @foreach(['lc_commission', 'swift_charge', 'stamp_duty', 'acceptance_commission'] as $f)
                                @if($editable)
                                    <td data-copy="{{ $a[$f] ?? '' }}"><input type="number" step="any" min="0" name="details[{{ $r['pra_id'] }}][{{ $f }}]" data-col="{{ $f }}" value="{{ $a[$f] ?? '' }}" class="form-control form-control-sm trk-in text-end"></td>
                                @else
                                    <td class="num" data-copy="{{ $a[$f] ?? '' }}">{{ isset($a[$f]) ? $money($a[$f]) : '' }}</td>
                                @endif
                            @endforeach
                            <td class="num" data-copy="{{ array_sum($charges) ? $raw(array_sum($charges)) : '' }}">{{ array_sum($charges) ? $money(array_sum($charges)) : '' }}</td>
                            @if($editable)
                                <td data-copy="{{ $a['remarks'] ?? '' }}"><input type="text" name="details[{{ $r['pra_id'] }}][remarks]" data-col="remarks" value="{{ $a['remarks'] ?? '' }}" maxlength="500" class="form-control form-control-sm trk-in is-wide"></td>
                            @else
                                <td>{{ $a['remarks'] ?? '' }}</td>
                            @endif
                            <td><span class="badge {{ $r['done'] ? 'text-bg-success' : 'text-bg-warning' }}">{{ $r['status'] }}</span></td>
                        </tr>
                    @empty
                        <tr><td colspan="26" class="text-center text-muted py-5">No prepared payment request matches. A payment request appears here as soon as it is prepared.</td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </form>
        <div class="small text-muted mt-2">A line is <strong>Payment Done</strong> once its payment reference is recorded (Payments screen, or Pmt Doc No in the Workspace). The payment details are kept once per payment request, on its first line.</div>
    </x-card>
</div>
@include('account._copy-tools')
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('detailsForm');
    if (!form) return;
    var cols = ['payment_type', 'lc_open_date', 'lc_commission', 'swift_charge', 'stamp_duty', 'acceptance_commission', 'remarks'];
    var MONTHS = { jan: 1, feb: 2, mar: 3, apr: 4, may: 5, jun: 6, jul: 7, aug: 8, sep: 9, oct: 10, nov: 11, dec: 12 };

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function toIso(v) {
        v = String(v).trim();
        if (/^\d{4}-\d{2}-\d{2}/.test(v)) return v.slice(0, 10);
        var m = v.match(/^(\d{1,2})[-\/ ]([A-Za-z]{3,9}|\d{1,2})[-\/ ,]*(\d{2,4})$/);
        if (!m) return '';
        var day = parseInt(m[1], 10), month = isNaN(m[2]) ? MONTHS[m[2].slice(0, 3).toLowerCase()] : parseInt(m[2], 10);
        var year = parseInt(m[3], 10); if (year < 100) year += 2000;
        return month ? year + '-' + pad(month) + '-' + pad(day) : '';
    }

    function setVal(el, value) {
        value = String(value).trim();
        if (el.tagName === 'SELECT') {
            var hit = Array.prototype.find.call(el.options, function (o) { return o.value.toLowerCase() === value.toLowerCase() || o.text.toLowerCase() === value.toLowerCase(); });
            el.value = hit ? hit.value : '';
        } else if (el.type === 'date') {
            el.value = toIso(value);
        } else if (el.type === 'number') {
            var n = value.replace(/[^0-9.\-]/g, '');
            el.value = n;
        } else {
            el.value = value;
        }
        el.classList.add('is-dirty');
    }

    function parse(text) {
        return text.replace(/\r/g, '').replace(/\n+$/, '').split('\n').map(function (line) { return line.split('\t').map(function (c) { return c.replace(/^"|"$/g, ''); }); });
    }

    form.addEventListener('input', function (e) { if (e.target.matches('[data-col]')) e.target.classList.add('is-dirty'); });
    form.addEventListener('change', function (e) { if (e.target.matches('[data-col]')) e.target.classList.add('is-dirty'); });

    // Paste from Excel: a block fills the boxes down and to the right of the one that was clicked.
    form.addEventListener('paste', function (e) {
        var t = e.target;
        if (!t.matches || !t.matches('[data-col]')) return;
        var text = (e.clipboardData || window.clipboardData).getData('text');
        if (!text) return;
        e.preventDefault();

        var grid = parse(text);
        var rows = Array.prototype.slice.call(form.querySelectorAll('tr[data-edit-row]'));
        var r0 = rows.indexOf(t.closest('tr'));
        var c0 = cols.indexOf(t.dataset.col);
        var filled = 0;

        grid.forEach(function (cells, ri) {
            var tr = rows[r0 + ri];
            if (!tr) return;
            cells.forEach(function (val, ci) {
                var col = cols[c0 + ci];
                var el = col ? tr.querySelector('[data-col="' + col + '"]') : null;
                if (el) { setVal(el, val); filled++; }
            });
        });

        var msg = document.querySelector('[data-copy-msg]');
        if (msg) msg.textContent = filled + ' box' + (filled === 1 ? '' : 'es') + ' filled from Excel. Press Save payment details to keep them.';
    });

    // Leaving with typed details unsaved asks first.
    var dirty = function () { return form.querySelector('.is-dirty') !== null; };
    window.addEventListener('beforeunload', function (e) { if (dirty() && !form._saving) { e.preventDefault(); e.returnValue = ''; } });
    form.addEventListener('submit', function () { form._saving = true; });
})();
</script>
@endsection
