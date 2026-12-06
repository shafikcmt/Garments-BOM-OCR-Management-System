@extends('layouts.app')

@section('title', 'General Stock — To Purchase')

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'To Purchase']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="cart-plus" eyebrow="General Stock Purchasing" title="To Purchase"
                   copy="Items from approved requisitions that are not on a Comparative Statement yet. Tick the items, then make a Comparative Statement." />

    <x-flash />
    @include('store.purchasing._nav')

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <form method="GET" class="row g-3 gx-stock-filter mb-3">
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="typeFilter">Requisition type</label>
                    <select name="type" id="typeFilter" class="form-select">
                        <option value="">All</option>
                        <option value="final" @selected(($filters['type'] ?? '') === 'final')>Final (monthly)</option>
                        <option value="individual" @selected(($filters['type'] ?? '') === 'individual')>Individual</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="groupFilter">Group by</label>
                    <select name="group" id="groupFilter" class="form-select">
                        <option value="category" @selected($group === 'category')>Category</option>
                        <option value="requisition" @selected($group === 'requisition')>Requisition</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="sectionFilter">Section</label>
                    <select name="section" id="sectionFilter" class="form-select">
                        <option value="">All sections</option>
                        @foreach($sections as $section)
                            <option value="{{ $section->id }}" @selected((string) ($filters['section'] ?? '') === (string) $section->id)>{{ $section->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-3">
                    <label class="form-label" for="requisitionFilter">Requisition</label>
                    <select name="requisition" id="requisitionFilter" class="form-select">
                        <option value="">All requisitions</option>
                        @foreach($requisitions as $r)
                            <option value="{{ $r->id }}" @selected((string) ($filters['requisition'] ?? '') === (string) $r->id)>{{ $r->requisition_no }}{{ $r->isIndividual() ? ' (Individual)' : '' }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-3">
                    <label class="form-label" for="categoryFilter">Category</label>
                    <select name="category" id="categoryFilter" class="form-select">
                        <option value="">All categories</option>
                        @foreach($categories as $name => $n)
                            <option value="{{ $name }}" @selected(($filters['category'] ?? '') === $name)>{{ $name }} ({{ $n }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl-4">
                    <label class="form-label" for="search">Search</label>
                    <input type="text" name="q" id="search" value="{{ $filters['q'] ?? '' }}" class="form-control" placeholder="Item, specification or requisition no. Several: chemical, tape">
                </div>
                <div class="col-12 col-xl-auto gx-stock-filter-actions">
                    <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                    @if(array_filter(array_diff_key($filters, ['group' => 1])))
                        <a href="{{ route('store.purchasing.queue') }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </div>
            </form>

            @if($total === 0)
                <div class="gx-stock-empty text-center py-5">
                    <div class="gx-stock-empty-icon"><i class="bi bi-check2-circle" aria-hidden="true"></i></div>
                    <div class="gx-stock-empty-title">Nothing waiting to be purchased</div>
                    <div class="gx-stock-empty-hint">Items appear here once a Final or Individual requisition is fully approved.</div>
                </div>
            @else
                <form method="POST" action="{{ route('store.purchasing.cs.start') }}" id="queueForm">
                    @csrf
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-3 px-3 py-2 border rounded bg-body-tertiary position-sticky" style="top:0;z-index:5;">
                        <span class="small"><strong>{{ number_format($total) }}</strong> item(s) in @if($group === 'requisition')<strong>{{ $groups->count() }}</strong> requisition{{ $groups->count() === 1 ? '' : 's' }}@else<strong>{{ $groups->count() }}</strong> categor{{ $groups->count() === 1 ? 'y' : 'ies' }}@endif waiting.</span>
                        @if($canCreate)
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-all="1"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select all shown</button>
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-all="0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear selection</button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-fold="open"><i class="bi bi-arrows-expand me-1" aria-hidden="true"></i>Open all</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-fold="close"><i class="bi bi-arrows-collapse me-1" aria-hidden="true"></i>Close all</button>
                        @if($canCreate)
                            <span class="small text-muted ms-auto" data-count>0 selected</span>
                            <button type="submit" class="btn btn-sm btn-primary" data-submit disabled>
                                <i class="bi bi-card-checklist me-1" aria-hidden="true"></i>Review &amp; Make CS
                            </button>
                        @else
                            <span class="small text-muted ms-auto" data-count>0 selected</span>
                        @endif
                    </div>
                    @if($canCreate)
                        {{-- Everything ticked so far, kept across filters and searches. A ticked item leaves the list below and sits here; Remove sends it back. --}}
                        <div class="border rounded mb-3 bg-body" data-tray hidden>
                            <div class="d-flex align-items-center px-3 py-2 border-bottom bg-success-subtle">
                                <i class="bi bi-check2-square text-success me-2" aria-hidden="true"></i>
                                <strong class="small">Selected items <span data-tray-count></span></strong>
                                <span class="small text-muted ms-2">Kept while you search or filter.</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-all="0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear selection</button>
                            </div>
                            <div class="table-responsive" style="max-height:340px;overflow:auto;">
                                <table class="table table-sm align-middle mb-0">
                                    <thead class="table-light" style="position:sticky;top:0;z-index:1;">
                                        <tr>
                                            <th style="width:48px;">SL</th>
                                            <th style="min-width:220px;">Item</th>
                                            <th style="min-width:140px;">Specification</th>
                                            <th>UoM</th>
                                            <th class="text-end">Qty to buy</th>
                                            <th class="text-end">Last rate</th>
                                            <th style="min-width:140px;">Category</th>
                                            <th style="min-width:180px;">Requisition</th>
                                            <th style="width:110px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody data-tray-list></tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

                    @foreach($groups as $groupKey => $items)
                        @php($gid = $loop->index)
                        @php($first = $items->first())
                        @php($groupReq = $group === 'requisition' ? $first->requisition : null)
                        @php($category = $group === 'requisition' ? $groupReq->requisition_no : $groupKey)
                        <div class="table-responsive mb-4">
                            <table class="table align-middle gx-stock-table mb-0">
                                <thead>
                                    <tr class="table-light">
                                        <th colspan="7">
                                            <div class="d-flex flex-wrap align-items-center gap-2">
                                                @if($canCreate)
                                                    <input type="checkbox" class="form-check-input" data-group="{{ $gid }}" aria-label="Select every item of {{ $category }}">
                                                @endif
                                                @if($groupReq)
                                                    <i class="bi bi-file-earmark-text text-primary" aria-hidden="true"></i>
                                                    <a href="{{ route('store.stock.requisitions.show', $groupReq) }}" class="fw-semibold text-decoration-none">{{ $groupReq->requisition_no }}</a>
                                                    <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $groupReq->isIndividual() ? 'Individual' : 'Final' }}</span>
                                                    <span class="small text-muted">
                                                        {{ $groupReq->indentSection?->name ?: ($groupReq->department_role ? ucfirst(str_replace('_', ' ', $groupReq->department_role)) : 'Store') }}
                                                        @if($groupReq->isDepartmentLevel() && ($by = $groupReq->requestedByName()))
                                                            · Requested by {{ $by }}
                                                        @endif
                                                        · {{ optional($groupReq->requisition_date)->format('d-M-Y') }}
                                                    </span>
                                                @else
                                                    <i class="bi bi-tags text-primary" aria-hidden="true"></i>
                                                    <span class="fw-semibold">{{ $category }}</span>
                                                @endif
                                                <span class="badge bg-primary-subtle text-primary">{{ $items->count() }} item(s)</span>
                                                <span class="badge bg-success-subtle text-success-emphasis" data-group-count="{{ $gid }}" hidden></span>
                                                <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle-group="{{ $gid }}" aria-expanded="true"><i class="bi bi-chevron-up me-1" aria-hidden="true"></i><span>Hide items</span></button>
                                                @if($canCreate)
                                                    <button type="button" class="btn btn-sm btn-outline-primary ms-auto" data-only="{{ $gid }}">
                                                        <i class="bi bi-columns-gap me-1" aria-hidden="true"></i>Make CS for {{ $groupReq ? 'this requisition' : $category }} only
                                                    </button>
                                                @endif
                                            </div>
                                        </th>
                                    </tr>
                                    <tr data-body="{{ $gid }}">
                                        @if($canCreate)<th style="width:40px;"></th>@endif
                                        <th style="min-width:240px;">Item</th>
                                        <th style="min-width:160px;">Specification</th>
                                        <th style="min-width:70px;">UoM</th>
                                        <th class="text-end" style="min-width:110px;">Qty to buy</th>
                                        <th class="text-end" style="min-width:110px;">Last rate</th>
                                        <th style="min-width:200px;">{{ $group === 'requisition' ? 'Category' : 'Requisition' }}</th>
                                    </tr>
                                </thead>
                                <tbody data-body="{{ $gid }}">
                                    @foreach($items as $line)
                                        @php($req = $line->requisition)
                                        <tr @if($canCreate) data-row style="cursor:pointer;" @endif>
                                            @if($canCreate)
                                                <td><input type="checkbox" class="form-check-input" name="lines[]" value="{{ $line->id }}" data-line data-group-id="{{ $gid }}" data-name="{{ $line->displayName() }}" aria-label="Select {{ $line->displayName() }}"></td>
                                            @endif
                                            <td class="fw-semibold">{{ $line->displayName() }}
                                                @if($line->isCustomItem())<span class="badge bg-warning-subtle text-warning-emphasis ms-1">Not in Item Master</span>@endif
                                            </td>
                                            <td>{{ $line->specification }}</td>
                                            <td>{{ $line->uom_snapshot ?: $line->stockItem?->uom }}</td>
                                            <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->outstanding_qty, 4), '0'), '.') }}</td>
                                            <td class="text-end">{{ $line->last_purchase_rate_snapshot !== null ? rtrim(rtrim(number_format((float) $line->last_purchase_rate_snapshot, 2), '0'), '.') : '—' }}</td>
                                            @if($group === 'requisition')
                                                <td class="small">{{ $line->category_name }}</td>
                                            @else
                                                <td class="small">{{ $req->requisition_no }}
                                                    <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $req->isIndividual() ? 'Individual' : 'Final' }}</span></td>
                                            @endif
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endforeach
                </form>
            @endif
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('queueForm');
    if (!form) return;
    var boxes = Array.prototype.slice.call(form.querySelectorAll('[data-line]'));
    var countEl = form.querySelectorAll('[data-count]');
    var submit = form.querySelector('[data-submit]');
    var tray = form.querySelector('[data-tray]');
    var trayList = form.querySelector('[data-tray-list]');
    var trayCount = form.querySelector('[data-tray-count]');
    var valid = @json($everything);             // id => {name, spec, uom, qty, rate, cat, req, kind}: everything still waiting
    var chosen = @json($chosen);               // ids picked before (coming back from the review page), or null
    var key = 'gsq_selection_{{ auth()->id() }}';
    var sel = {};                              // id => true

    // The selection is kept in this browser so a search or filter does not lose it.
    try {
        var saved = chosen !== null ? chosen : JSON.parse(localStorage.getItem(key) || '[]');
        (saved || []).forEach(function (id) { if (valid[id] !== undefined) sel[id] = true; });
    } catch (e) { /* storage may be blocked: the ticks still work for this page */ }

    function persist() {
        try { localStorage.setItem(key, JSON.stringify(Object.keys(sel).map(Number))); } catch (e) { /* ignore */ }
    }

    function refresh() {
        var ids = Object.keys(sel);
        countEl.forEach(function (c) { c.textContent = ids.length + ' selected'; });
        if (submit) submit.disabled = ids.length === 0;
        // A ticked item leaves the list and shows in the Selected table; unticking brings it back.
        boxes.forEach(function (b) {
            var on = sel[b.value] !== undefined;
            b.checked = on;
            var row = b.closest('tr');
            if (row) row.hidden = on;
        });
        form.querySelectorAll('[data-group]').forEach(function (g) {
            var all = form.querySelectorAll('[data-group-id="' + g.dataset.group + '"]');
            var on = form.querySelectorAll('[data-group-id="' + g.dataset.group + '"]:checked');
            g.checked = all.length > 0 && on.length === all.length;
            g.indeterminate = on.length > 0 && on.length < all.length;
            var badge = form.querySelector('[data-group-count="' + g.dataset.group + '"]');
            if (badge) { badge.hidden = on.length === 0; badge.textContent = on.length + ' selected'; }
        });
        if (trayList) {
            trayList.innerHTML = '';
            ids.forEach(function (id, i) {
                var d = valid[id];
                var tr = document.createElement('tr');
                [String(i + 1), d.name, d.spec, d.uom, d.qty, d.rate === '' ? '\u2014' : d.rate, d.cat, d.req + ' (' + d.kind + ')'].forEach(function (text, c) {
                    var td = document.createElement('td');
                    td.textContent = text;
                    if (c === 1) td.className = 'fw-semibold';
                    if (c === 4 || c === 5) td.className = 'text-end';
                    if (c === 0) td.className = 'text-muted';
                    if (c === 6 || c === 7) td.className = 'small';
                    tr.appendChild(td);
                });
                var act = document.createElement('td');
                act.className = 'text-end';
                var rm = document.createElement('button');
                rm.type = 'button';
                rm.className = 'btn btn-sm btn-outline-danger';
                rm.innerHTML = '<i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove';
                rm.addEventListener('click', function () { delete sel[id]; persist(); refresh(); });
                act.appendChild(rm); tr.appendChild(act);
                trayList.appendChild(tr);
            });
            tray.hidden = ids.length === 0;
            if (trayCount) trayCount.textContent = '(' + ids.length + ')';
        }
    }

    function setBox(box, on) { if (on) sel[box.value] = true; else delete sel[box.value]; }

    var last = null;
    boxes.forEach(function (b) {
        b.addEventListener('click', function (e) {
            // Shift-click ticks (or unticks) every item between the last click and this one.
            if (e.shiftKey && last && last !== b) {
                var a = boxes.indexOf(last), z = boxes.indexOf(b);
                boxes.slice(Math.min(a, z), Math.max(a, z) + 1).forEach(function (x) { if (x.offsetParent !== null) setBox(x, b.checked); });
            } else { setBox(b, b.checked); }
            last = b; persist(); refresh();
        });
    });

    // A click anywhere on the row ticks it.
    form.querySelectorAll('[data-row]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, label, select')) return;
            var box = row.querySelector('[data-line]');
            if (box) { box.click(); }
        });
    });

    form.querySelectorAll('[data-group]').forEach(function (g) {
        g.addEventListener('change', function () {
            form.querySelectorAll('[data-group-id="' + g.dataset.group + '"]').forEach(function (b) { setBox(b, g.checked); });
            persist(); refresh();
        });
    });

    form.querySelectorAll('[data-all]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (btn.dataset.all === '1') boxes.forEach(function (b) { setBox(b, true); }); else sel = {};
            persist(); refresh();
        });
    });

    // One category, one Comparative Statement: only that category, then on to the review.
    form.querySelectorAll('[data-only]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            sel = {};
            boxes.forEach(function (b) { if (b.dataset.groupId === btn.dataset.only) setBox(b, true); });
            persist(); refresh(); form.requestSubmit();
        });
    });

    // Everything picked, including items hidden by the current filter, goes to the review page.
    form.addEventListener('submit', function () {
        boxes.forEach(function (b) { b.disabled = true; });
        Object.keys(sel).forEach(function (id) {
            var h = document.createElement('input');
            h.type = 'hidden'; h.name = 'lines[]'; h.value = id;
            form.appendChild(h);
        });
    });
    window.addEventListener('pageshow', function () { boxes.forEach(function (b) { b.disabled = false; }); refresh(); });

    // Folding a category hides its items; a long list starts folded so the categories are easy to see.
    function fold(gid, open) {
        form.querySelectorAll('[data-body="' + gid + '"]').forEach(function (el) { el.hidden = !open; });
        var btn = form.querySelector('[data-toggle-group="' + gid + '"]');
        if (!btn) return;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.querySelector('span').textContent = open ? 'Hide items' : 'Show items';
        btn.querySelector('i').className = 'bi ' + (open ? 'bi-chevron-up' : 'bi-chevron-down') + ' me-1';
    }
    var groups = form.querySelectorAll('[data-toggle-group]');
    groups.forEach(function (btn) {
        btn.addEventListener('click', function () { fold(btn.dataset.toggleGroup, btn.getAttribute('aria-expanded') !== 'true'); });
    });
    form.querySelectorAll('[data-fold]').forEach(function (btn) {
        btn.addEventListener('click', function () { groups.forEach(function (g) { fold(g.dataset.toggleGroup, btn.dataset.fold === 'open'); }); });
    });
    var searching = {{ filled($filters['q'] ?? null) || filled($filters['category'] ?? null) || filled($filters['requisition'] ?? null) ? 'true' : 'false' }};
    if (!searching && groups.length > 1 && boxes.length > 40) groups.forEach(function (g) { fold(g.dataset.toggleGroup, false); });

    persist();
    refresh();
})();
</script>
@endsection
