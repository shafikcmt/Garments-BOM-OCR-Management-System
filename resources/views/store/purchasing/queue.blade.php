@extends('layouts.app')

@section('title', 'General Stock — To Purchase')

@section('content')
@php
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4), '0'), '.');
    $rate = fn ($n) => $n !== null ? rtrim(rtrim(number_format((float) $n, 2), '0'), '.') : '—';
    $filtered = array_filter(array_diff_key($filters, ['group' => 1]));
@endphp
<style>
    /* To Purchase: a toolbar, a "Selected items" card, then one clean block per category / requisition. */
    .tp-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: .5rem; padding: .65rem .9rem; margin-bottom: 1rem;
        background: var(--bs-tertiary-bg, #f4f6f9); border: 1px solid var(--bs-border-color, #dfe3e8); border-radius: .75rem; }
    .tp-toolbar .tp-summary { font-size: .875rem; margin-right: auto; }
    .tp-selected { border: 1px solid #b7e1c4; border-radius: .75rem; background: var(--bs-body-bg, #fff); margin-bottom: 1rem; overflow: hidden; }
    .tp-selected-head { display: flex; align-items: center; gap: .6rem; padding: .6rem .9rem; background: #e8f6ed; border-bottom: 1px solid #b7e1c4; }
    .tp-selected-scroll { max-height: 300px; overflow: auto; }
    .tp-selected-scroll thead th { position: sticky; top: 0; z-index: 1; }
    .tp-group { border: 1px solid var(--bs-border-color, #dfe3e8); border-radius: .75rem; margin-bottom: .75rem; background: var(--bs-body-bg, #fff); overflow: hidden; }
    .tp-group-head { display: flex; align-items: center; gap: .6rem; padding: .65rem .9rem; background: var(--bs-tertiary-bg, #f4f6f9); }
    .tp-group-title { flex: 1 1 auto; min-width: 0; display: flex; align-items: center; gap: .5rem; }
    .tp-group-name { flex: 0 0 280px; width: 280px; font-weight: 700; text-transform: uppercase; letter-spacing: .02em; font-size: .8rem; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; min-width: 0; }
    .tp-group-meta { font-size: .78rem; color: var(--bs-secondary-color, #6c757d); white-space: nowrap; }
    .tp-group-actions .btn { width: 130px; justify-content: center; white-space: nowrap; }
    .tp-group-title .badge.tp-count { min-width: 80px; text-align: center; }
    .tp-group-actions { display: flex; align-items: center; gap: .4rem; flex: 0 0 auto; }
    .tp-group-body { border-top: 1px solid var(--bs-border-color, #dfe3e8); }
    .tp-table { margin: 0; font-size: .85rem; }
    .tp-table th { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: var(--bs-secondary-color, #6c757d); white-space: nowrap; }
    .tp-table td, .tp-table th { vertical-align: middle; }
    .tp-table tr[data-row] { cursor: pointer; }
    .tp-table tr[data-row]:hover td { background: #f3f7ff; }
    .tp-cta { position: sticky; bottom: 0; z-index: 20; display: flex; flex-wrap: wrap; align-items: center; gap: .6rem; padding: .7rem 1rem; margin-top: 1rem;
        background: var(--bs-body-bg, #fff); border: 1px solid var(--bs-border-color, #dfe3e8); border-radius: .75rem; box-shadow: 0 -4px 18px rgba(15, 23, 42, .08); }
    .tp-cta .tp-cta-count { font-weight: 600; margin-right: auto; }
    @media (max-width: 991px) { .tp-group-name { flex-basis: 180px; width: 180px; } }
    @media (max-width: 767px) { .tp-group-head { flex-wrap: wrap; } .tp-group-actions { width: 100%; justify-content: flex-end; } }
</style>
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'To Purchase']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="cart-plus" eyebrow="General Stock Purchasing" title="To Purchase"
                   copy="Items from approved requisitions that are not on a Comparative Statement yet. Tick the items, review them, then make a Comparative Statement." />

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
                    @if($filtered)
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

                    {{-- Toolbar: what is waiting, and the list-wide actions. --}}
                    <div class="tp-toolbar">
                        <span class="tp-summary">
                            <strong>{{ number_format($total) }}</strong> item(s) in
                            <strong>{{ $groups->count() }}</strong> {{ $group === 'requisition' ? 'requisition'.($groups->count() === 1 ? '' : 's') : 'categor'.($groups->count() === 1 ? 'y' : 'ies') }} waiting
                        </span>
                        @if($canCreate)
                            <button type="button" class="btn btn-sm btn-outline-secondary" data-all="1"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Select all shown</button>
                        @endif
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-fold="open"><i class="bi bi-arrows-expand me-1" aria-hidden="true"></i>Open all</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" data-fold="close"><i class="bi bi-arrows-collapse me-1" aria-hidden="true"></i>Close all</button>
                    </div>
                    @error('lines')<div class="alert alert-danger py-2 small">{{ $message }}</div>@enderror

                    @if($canCreate)
                        {{-- Everything ticked so far, kept across filters and searches. A ticked item leaves the list below and sits here; Remove sends it back. --}}
                        <div class="tp-selected" data-tray hidden>
                            <div class="tp-selected-head">
                                <i class="bi bi-check2-square text-success" aria-hidden="true"></i>
                                <strong class="small">Selected items <span data-tray-count></span></strong>
                                <span class="small text-muted d-none d-md-inline">Kept while you search or filter.</span>
                                <button type="button" class="btn btn-sm btn-outline-secondary ms-auto" data-all="0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear selection</button>
                                @if($canMakeCs)
                                    <button type="submit" class="btn btn-sm btn-primary" data-submit><i class="bi bi-columns-gap me-1" aria-hidden="true"></i>Make CS</button>
                                @endif
                                @if($canMakePo)
                                    <button type="submit" class="btn btn-sm btn-success" data-submit formaction="{{ route('store.purchasing.po.direct.start') }}"><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Make PO</button>
                                @endif
                            </div>
                            <div class="tp-selected-scroll">
                                <table class="table table-sm tp-table mb-0">
                                    <thead class="table-light">
                                        <tr>
                                            <th style="width:48px;">SL</th><th>Item</th><th>Specification</th><th>UoM</th>
                                            <th class="text-end">Qty to buy</th><th class="text-end">Last rate</th><th>Category</th><th>Requisition</th><th style="width:110px;"></th>
                                        </tr>
                                    </thead>
                                    <tbody data-tray-list></tbody>
                                </table>
                            </div>
                        </div>
                    @endif

                    @foreach($groups as $groupKey => $items)
                        @php
                            $gid = $loop->index;
                            $first = $items->first();
                            $groupReq = $group === 'requisition' ? $first->requisition : null;
                            $category = $group === 'requisition' ? $groupReq->requisition_no : $groupKey;
                        @endphp
                        <section class="tp-group">
                            <div class="tp-group-head">
                                <div class="tp-group-title">
                                    @if($canCreate)
                                        <input type="checkbox" class="form-check-input flex-shrink-0 mt-0" data-group="{{ $gid }}" aria-label="Select every item of {{ $category }}">
                                    @endif
                                    @if($groupReq)
                                        <i class="bi bi-file-earmark-text text-primary flex-shrink-0" aria-hidden="true"></i>
                                        <a href="{{ route('store.stock.requisitions.show', $groupReq) }}" class="tp-group-name text-decoration-none text-primary" title="{{ $groupReq->requisition_no }}">{{ $groupReq->requisition_no }}</a>
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis flex-shrink-0">{{ $groupReq->isIndividual() ? 'Individual' : 'Final' }}</span>
                                        <span class="tp-group-meta d-none d-xl-inline">
                                            {{ $groupReq->indentSection?->name ?: ($groupReq->department_role ? ucfirst(str_replace('_', ' ', $groupReq->department_role)) : 'Store') }}
                                            @if($groupReq->isDepartmentLevel() && ($by = $groupReq->requestedByName())) · Requested by {{ $by }}@endif
                                            · {{ optional($groupReq->requisition_date)->format('d-M-Y') }}
                                        </span>
                                    @else
                                        <i class="bi bi-tags text-primary flex-shrink-0" aria-hidden="true"></i>
                                        <span class="tp-group-name" title="{{ $category }}">{{ $category }}</span>
                                    @endif
                                    <span class="badge tp-count bg-primary-subtle text-primary flex-shrink-0">{{ $items->count() }} item(s)</span>
                                    <span class="badge bg-success-subtle text-success-emphasis flex-shrink-0" data-group-count="{{ $gid }}" hidden></span>
                                </div>
                                <div class="tp-group-actions">
                                    <button type="button" class="btn btn-sm btn-outline-secondary" data-toggle-group="{{ $gid }}" aria-expanded="true"><i class="bi bi-chevron-up me-1" aria-hidden="true"></i><span>Hide items</span></button>
                                    @if($canMakeCs)
                                        <button type="button" class="btn btn-sm btn-outline-primary" data-only="{{ $gid }}" title="Make CS for {{ $groupReq ? 'this requisition' : $category }} only">
                                            <i class="bi bi-columns-gap me-1" aria-hidden="true"></i>Make CS
                                        </button>
                                    @endif
                                    @if($canMakePo)
                                        <button type="button" class="btn btn-sm btn-outline-success" data-only-po="{{ $gid }}" title="Make a PO for {{ $groupReq ? 'this requisition' : $category }} only">
                                            <i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Make PO
                                        </button>
                                    @endif
                                </div>
                            </div>
                            <div class="tp-group-body table-responsive" data-body="{{ $gid }}">
                                <table class="table align-middle tp-table">
                                    <thead class="table-light">
                                        <tr>
                                            @if($canCreate)<th style="width:40px;"></th>@endif
                                            <th style="min-width:240px;">Item</th>
                                            <th style="min-width:160px;">Specification</th>
                                            <th style="min-width:70px;">UoM</th>
                                            <th class="text-end" style="min-width:110px;">Qty to buy</th>
                                            <th class="text-end" style="min-width:110px;">Last rate</th>
                                            <th style="min-width:200px;">{{ $group === 'requisition' ? 'Category' : 'Requisition' }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($items as $line)
                                            @php($req = $line->requisition)
                                            <tr @if($canCreate) data-row @endif>
                                                @if($canCreate)
                                                    <td><input type="checkbox" class="form-check-input" name="lines[]" value="{{ $line->id }}" data-line data-group-id="{{ $gid }}" data-name="{{ $line->displayName() }}" aria-label="Select {{ $line->displayName() }}"></td>
                                                @endif
                                                <td class="fw-semibold">{{ $line->displayName() }}
                                                    @if($line->isCustomItem())<span class="badge bg-warning-subtle text-warning-emphasis ms-1">Not in Item Master</span>@endif
                                                </td>
                                                <td>{{ $line->specification }}</td>
                                                <td>{{ $line->uom_snapshot ?: $line->stockItem?->uom }}</td>
                                                <td class="text-end">{{ $qty($line->outstanding_qty) }}</td>
                                                <td class="text-end">{{ $rate($line->last_purchase_rate_snapshot) }}</td>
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
                        </section>
                    @endforeach

                    @if($canCreate)
                        {{-- Always in reach while scrolling a long list. --}}
                        <div class="tp-cta">
                            <span class="tp-cta-count" data-count>0 selected</span>
                            <button type="button" class="btn btn-outline-secondary" data-all="0"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear selection</button>
                            @if($canMakePo)
                                <button type="submit" class="btn btn-success" data-submit formaction="{{ route('store.purchasing.po.direct.start') }}" disabled><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Make PO</button>
                            @endif
                            @if($canMakeCs)
                                <button type="submit" class="btn btn-primary" data-submit disabled><i class="bi bi-card-checklist me-1" aria-hidden="true"></i>Review &amp; Make CS</button>
                            @endif
                        </div>
                    @else
                        <span class="d-none" data-count></span>
                    @endif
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
    var groups = Array.prototype.slice.call(form.querySelectorAll('[data-toggle-group]'));
    var countEl = form.querySelector('[data-count]');
    var submits = Array.prototype.slice.call(form.querySelectorAll('[data-submit]'));
    var tray = form.querySelector('[data-tray]');
    var trayList = form.querySelector('[data-tray-list]');
    var trayCount = form.querySelector('[data-tray-count]');
    var valid = @json($everything);   // id => {name, spec, uom, qty, rate, cat, req, kind}: everything still waiting
    var chosen = @json($chosen);      // ids picked before (coming back from the review page), or null
    var key = 'gsq_selection_{{ auth()->id() }}';
    var sel = {};                     // id => true

    // The selection is kept in this browser so a search or filter does not lose it.
    try {
        (chosen !== null ? chosen : JSON.parse(localStorage.getItem(key) || '[]') || []).forEach(function (id) {
            if (valid[id] !== undefined) sel[id] = true;
        });
    } catch (e) { /* storage may be blocked: the ticks still work for this page */ }

    function persist() {
        try { localStorage.setItem(key, JSON.stringify(Object.keys(sel).map(Number))); } catch (e) { /* ignore */ }
    }

    function setBox(box, on) { if (on) sel[box.value] = true; else delete sel[box.value]; }

    function cell(text, cls) {
        var td = document.createElement('td');
        td.textContent = text;
        if (cls) td.className = cls;
        return td;
    }

    function renderTray(ids) {
        if (!trayList) return;
        trayList.innerHTML = '';
        ids.forEach(function (id, i) {
            var d = valid[id];
            var tr = document.createElement('tr');
            tr.appendChild(cell(i + 1, 'text-muted'));
            tr.appendChild(cell(d.name, 'fw-semibold'));
            tr.appendChild(cell(d.spec));
            tr.appendChild(cell(d.uom));
            tr.appendChild(cell(d.qty, 'text-end'));
            tr.appendChild(cell(d.rate === '' ? '—' : d.rate, 'text-end'));
            tr.appendChild(cell(d.cat, 'small'));
            tr.appendChild(cell(d.req + ' (' + d.kind + ')', 'small'));
            var act = document.createElement('td');
            act.className = 'text-end';
            var rm = document.createElement('button');
            rm.type = 'button';
            rm.className = 'btn btn-sm btn-outline-danger';
            rm.innerHTML = '<i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove';
            rm.addEventListener('click', function () { delete sel[id]; persist(); refresh(); });
            act.appendChild(rm);
            tr.appendChild(act);
            trayList.appendChild(tr);
        });
        tray.hidden = ids.length === 0;
        if (trayCount) trayCount.textContent = '(' + ids.length + ')';
    }

    function refresh() {
        var ids = Object.keys(sel);
        if (countEl) countEl.textContent = ids.length === 0 ? 'Tick items to start' : ids.length + ' item' + (ids.length === 1 ? '' : 's') + ' selected';
        submits.forEach(function (b) { b.disabled = ids.length === 0; });

        // A ticked item leaves the list and shows in the Selected items table; unticking brings it back.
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

        renderTray(ids);
    }

    // Tick a box; Shift-click ticks (or unticks) every item between the last click and this one.
    var last = null;
    boxes.forEach(function (b) {
        b.addEventListener('click', function (e) {
            if (e.shiftKey && last && last !== b) {
                var a = boxes.indexOf(last), z = boxes.indexOf(b);
                boxes.slice(Math.min(a, z), Math.max(a, z) + 1).forEach(function (x) { if (x.offsetParent !== null) setBox(x, b.checked); });
            } else {
                setBox(b, b.checked);
            }
            last = b;
            persist(); refresh();
        });
    });

    // A click anywhere on the row ticks it.
    form.querySelectorAll('[data-row]').forEach(function (row) {
        row.addEventListener('click', function (e) {
            if (e.target.closest('a, button, input, label, select')) return;
            var box = row.querySelector('[data-line]');
            if (box) box.click();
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
            persist(); refresh();
            form.requestSubmit();
        });
    });

    // One category, one purchase order: only that category, then on to the PO form.
    form.querySelectorAll('[data-only-po]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            sel = {};
            boxes.forEach(function (b) { if (b.dataset.groupId === btn.dataset.onlyPo) setBox(b, true); });
            persist(); refresh();
            form.requestSubmit(form.querySelector('[formaction*="po/direct/start"]'));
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

    // Folding a category hides its items. A long list starts folded so the categories are easy to see.
    function fold(gid, open) {
        var body = form.querySelector('[data-body="' + gid + '"]');
        if (body) body.hidden = !open;
        var btn = form.querySelector('[data-toggle-group="' + gid + '"]');
        if (!btn) return;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.querySelector('span').textContent = open ? 'Hide items' : 'Show items';
        btn.querySelector('i').className = 'bi ' + (open ? 'bi-chevron-up' : 'bi-chevron-down') + ' me-1';
    }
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
