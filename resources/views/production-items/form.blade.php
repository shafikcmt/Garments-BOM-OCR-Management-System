@extends('layouts.app')

@section('title', $editing ? 'Edit ' . $item->sku : 'Add Material Item')

@section('styles')
<style>
    .pim-step { border:1px solid #e3e8f4; border-radius:16px; background:#fff; padding:20px 22px; margin-bottom:16px; }
    .pim-step-head { display:flex; align-items:center; gap:12px; margin-bottom:14px; }
    .pim-step-no { width:28px; height:28px; border-radius:50%; background:#2f5fe3; color:#fff; font-weight:700; font-size:14px; display:inline-flex; align-items:center; justify-content:center; flex:none; }
    .pim-step-title { font-weight:700; color:#0f1b4d; font-size:16px; }
    .pim-step-sub { font-size:13px; color:#6b7691; }
    .pim-typecards { display:grid; grid-template-columns:repeat(auto-fit,minmax(170px,1fr)); gap:10px; }
    .pim-typecard { text-align:left; border:2px solid #e3e8f4; border-radius:14px; background:#fff; padding:12px 14px; cursor:pointer; transition:.15s; }
    .pim-typecard:hover { border-color:#9db4f0; }
    .pim-typecard.is-on { border-color:#2f5fe3; background:#f1f5ff; }
    .pim-typecard .t { font-weight:700; color:#0f1b4d; }
    .pim-typecard .d { font-size:12px; color:#6b7691; margin-top:2px; }
    .pim-chip { display:inline-block; padding:6px 14px; border-radius:999px; border:1px solid #d9e0f0; background:#fff; color:#1f2a4d; font-size:14px; cursor:pointer; }
    .pim-chip:hover { border-color:#2f5fe3; color:#2f5fe3; }
    .pim-chip.is-on { background:#2f5fe3; border-color:#2f5fe3; color:#fff; }
    .pim-chip.sm { padding:2px 10px; font-size:12px; background:#f7f9fe; }
    .pim-preview { position:sticky; top:86px; border:1px solid #cfdaf7; border-radius:16px; background:linear-gradient(180deg,#f4f7ff,#fff); padding:20px; }
    .pim-preview .name { font-size:19px; font-weight:700; color:#0f1b4d; word-break:break-word; min-height:28px; }
    .pim-preview .code { font-family:ui-monospace,Menlo,monospace; background:#e8eefc; color:#1d2a52; border-radius:6px; padding:3px 9px; font-size:13px; display:inline-block; }
    .pim-dup { border:1px solid #f1c46b; background:#fff8e6; border-radius:12px; padding:12px 14px; font-size:14px; }
    .pim-hint { font-size:12px; color:#6b7691; }
</style>
@endsection

@section('content')
<div class="container-fluid">
    <x-page-header icon="tags" eyebrow="Buyer / Style Stock" :title="$editing ? 'Edit ' . $item->sku : 'Add Material Item'"
                   copy="Pick the type and category, fill the details. The name and code are made for you.">
        <x-slot:actions>
            <a href="{{ route('production_items.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2"><i class="bi bi-arrow-left" aria-hidden="true"></i>Back to Items</a>
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @if($editing && $item->approval_status === 'returned')
        <div class="alert alert-danger"><b>Returned for correction:</b> {{ $item->approval_note }}<div class="small">Fix it and save. It goes back to the approver.</div></div>
    @elseif($editing && $item->approval_status === 'pending')
        <div class="alert alert-warning mb-3">This item is waiting for approval.</div>
    @elseif(! $editing && $approvalOn && ! $isApprover)
        <div class="alert alert-info py-2"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>A new item is checked by an approver before it can be used in a BOM.</div>
    @endif

    <form method="POST" action="{{ $editing ? route('production_items.update', $item) : route('production_items.store') }}" id="pimForm" autocomplete="off">
        @csrf
        @if($editing) @method('PUT') @endif
        <input type="hidden" name="category_id" id="pimCategory" value="{{ old('category_id', $item->category_id) }}">

        <div class="row g-3">
            <div class="col-lg-8">
                {{-- 1 --}}
                <div class="pim-step">
                    <div class="pim-step-head"><span class="pim-step-no">1</span><div><div class="pim-step-title">What is it?</div><div class="pim-step-sub">{{ $editing ? 'The type and category cannot change after an item is saved.' : 'Choose the type, then the category.' }}</div></div></div>
                    @if($editing)
                        <div class="fs-5 fw-semibold">{{ $item->category?->name }} <span class="text-muted fw-normal">· {{ $item->type?->name }}</span></div>
                    @else
                        <div class="pim-typecards" id="pimTypes" role="radiogroup" aria-label="Item type"></div>
                        <div class="mt-3 d-flex flex-wrap gap-2" id="pimCats" aria-label="Category"></div>
                        <div class="pim-hint mt-2" id="pimCatHint"></div>
                    @endif
                </div>

                {{-- 2 --}}
                <div class="pim-step">
                    <div class="pim-step-head"><span class="pim-step-no">2</span><div><div class="pim-step-title">Details</div><div class="pim-step-sub">Type, or tap a suggestion. New words are remembered for next time.</div></div></div>
                    <div class="row g-3" id="pimFields"><div class="col-12 text-muted" id="pimFieldsEmpty">Choose a category first.</div></div>
                </div>

                {{-- 3 --}}
                <div class="pim-step">
                    <div class="pim-step-head"><span class="pim-step-no">3</span><div><div class="pim-step-title">Codes <span class="text-muted fw-normal fs-6">(optional)</span></div></div></div>
                    <div class="row g-3">
                        <div class="col-md-6"><label class="form-label small mb-1" for="pimArt">Supplier article no</label>
                            <input id="pimArt" type="text" name="supplier_article_no" class="form-control" maxlength="80" value="{{ old('supplier_article_no', $item->supplier_article_no) }}"></div>
                        <div class="col-md-6"><label class="form-label small mb-1" for="pimSap">SAP / ERP code</label>
                            <input id="pimSap" type="text" name="sap_code" class="form-control" maxlength="60" value="{{ old('sap_code', $item->sap_code) }}"></div>
                    </div>
                </div>

                {{-- 4 --}}
                <div class="pim-step">
                    <div class="pim-step-head"><span class="pim-step-no">4</span><div><div class="pim-step-title">Unit and stock control <span class="text-muted fw-normal fs-6">(optional)</span></div></div></div>
                    <div class="row g-3">
                        <div class="col-md-4"><label class="form-label small mb-1" for="pimUom">Stock unit</label>
                            <select id="pimUom" name="stock_uom" class="form-select"><option value="">Choose</option>@foreach($uoms as $u)<option value="{{ $u }}" @selected(old('stock_uom', $item->stock_uom) === $u)>{{ $u }}</option>@endforeach</select></div>
                        <div class="col-md-4"><label class="form-label small mb-1" for="pimPUom">Purchase unit <span class="text-muted">(if different)</span></label>
                            <select id="pimPUom" name="purchase_uom" class="form-select"><option value="">Same as stock unit</option>@foreach($uoms as $u)<option value="{{ $u }}" @selected(old('purchase_uom', $item->purchase_uom) === $u)>{{ $u }}</option>@endforeach</select></div>
                        <div class="col-md-4 d-none" id="pimConvWrap"><label class="form-label small mb-1" for="pimConv" id="pimConvLabel">How many?</label>
                            <input id="pimConv" type="number" step="any" min="0" name="uom_conversion" class="form-control" value="{{ old('uom_conversion', $item->uom_conversion ? (float) $item->uom_conversion : '') }}"></div>
                        <div class="col-md-4"><label class="form-label small mb-1" for="pimWaste">Default wastage %</label>
                            <input id="pimWaste" type="number" step="any" min="0" max="100" name="default_wastage" class="form-control" value="{{ old('default_wastage', $item->default_wastage ? (float) $item->default_wastage : '') }}"></div>
                        <div class="col-md-4"><label class="form-label small mb-1" for="pimSafe">Safety level</label>
                            <input id="pimSafe" type="number" step="any" min="0" name="safety_level" class="form-control" value="{{ old('safety_level', $item->safety_level ? (float) $item->safety_level : '') }}"></div>
                        <div class="col-md-4"><label class="form-label small mb-1" for="pimPrice">Standard price</label>
                            <input id="pimPrice" type="number" step="any" min="0" name="standard_price" class="form-control" value="{{ old('standard_price', $item->standard_price ? (float) $item->standard_price : '') }}"></div>
                        <div class="col-12"><label class="form-label small mb-1" for="pimRem">Remarks</label>
                            <textarea id="pimRem" name="remarks" rows="2" class="form-control" maxlength="1000">{{ old('remarks', $item->remarks) }}</textarea></div>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="pim-preview">
                    <div class="text-uppercase pim-hint mb-1">Item name</div>
                    <div class="name" id="pimName">Choose a category</div>
                    <div class="mt-2"><span class="code" id="pimCode">{{ $editing ? $item->sku : 'Code is given when you save' }}</span></div>

                    <div class="form-check mt-3">
                        <input class="form-check-input" type="checkbox" name="name_is_custom" value="1" id="pimCustom" @checked(old('name_is_custom', $item->name_is_custom))>
                        <label class="form-check-label small" for="pimCustom">I will write the name myself</label>
                    </div>
                    <input type="text" name="name" id="pimNameInput" class="form-control mt-2 d-none" maxlength="255" value="{{ old('name', $item->name_is_custom ? $item->name : '') }}" aria-label="Item name">

                    <div id="pimDup" class="pim-dup mt-3 d-none">
                        <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Looks like an existing item</div>
                        <ul class="mb-2 ps-3" id="pimDupList"></ul>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="allow_duplicate" value="1" id="pimAllow" @checked(old('allow_duplicate'))><label class="form-check-label" for="pimAllow">Save anyway</label></div>
                    </div>

                    <div class="d-grid gap-2 mt-4">
                        <button type="submit" class="btn btn-primary btn-lg"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>{{ $editing ? 'Save Changes' : 'Save Item' }}</button>
                        <a href="{{ route('production_items.index') }}" class="btn btn-outline-secondary">Cancel</a>
                    </div>
                </div>
            </div>
        </div>
    </form>

    @if($editing && ($history ?? collect())->isNotEmpty())
        <x-card class="mt-3" title="History" body-class="p-0">
            <ul class="list-group list-group-flush">
                @foreach($history as $h)
                    <li class="list-group-item small">
                        <div><span class="fw-semibold">{{ ucfirst(str_replace('_', ' ', $h->action)) }}</span>
                            · {{ $h->user?->name ?? 'System' }} · {{ $h->created_at->format('d M Y H:i') }}</div>
                        @foreach($h->changes ?? [] as $label => [$old, $new])
                            <div class="text-muted">{{ $label }}: @if($old !== '')<span class="text-decoration-line-through">{{ $old }}</span> → @endif<span class="text-body">{{ $new !== '' ? $new : '(empty)' }}</span></div>
                        @endforeach
                    </li>
                @endforeach
            </ul>
        </x-card>
    @endif
</div>
@endsection

@section('scripts')
<script>
(function () {
    const CATALOG = @json($catalog);
    const EDITING = @json($editing);
    const EXCEPT = @json($editing ? $item->id : null);
    const OLD_SPECS = @json(old('specs', $item->specs ?? []));
    const CHECK_URL = @json(route('production_items.check'));
    const SERVER_DUPS = @json($duplicates);

    const $ = (id) => document.getElementById(id);
    const catInput = $('pimCategory');
    let current = null;

    const allCats = CATALOG.flatMap(t => t.categories.map(c => Object.assign({}, c, { typeId: t.id })));
    const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };

    function renderTypes(activeTypeId) {
        const box = $('pimTypes'); if (!box) return;
        box.innerHTML = '';
        CATALOG.forEach(t => {
            const b = el('button', 'pim-typecard' + (t.id === activeTypeId ? ' is-on' : '')); b.type = 'button';
            b.setAttribute('role', 'radio'); b.setAttribute('aria-checked', t.id === activeTypeId ? 'true' : 'false');
            b.appendChild(el('div', 't', t.name)); b.appendChild(el('div', 'd', t.description || ''));
            b.addEventListener('click', () => { renderTypes(t.id); renderCats(t.id, null); });
            box.appendChild(b);
        });
    }

    function renderCats(typeId, activeCatId) {
        const box = $('pimCats'); if (!box) return;
        box.innerHTML = '';
        const type = CATALOG.find(t => t.id === typeId);
        if (!type) return;
        type.categories.forEach(c => {
            const b = el('button', 'pim-chip' + (c.id === activeCatId ? ' is-on' : ''), c.name); b.type = 'button';
            b.addEventListener('click', () => pickCategory(c.id));
            box.appendChild(b);
        });
        $('pimCatHint').textContent = activeCatId ? '' : 'Now choose the category.';
    }

    function pickCategory(id, keepValues) {
        const c = allCats.find(x => x.id === id); if (!c) return;
        current = c; catInput.value = c.id;
        if (!EDITING) { renderTypes(c.typeId); renderCats(c.typeId, c.id); $('pimCatHint').textContent = c.examples ? 'For example: ' + c.examples : ''; }
        renderFields(keepValues ? OLD_SPECS : readSpecs());
        if (!keepValues && c.uom && !$('pimUom').value) { $('pimUom').value = c.uom; }
        refreshUnit(); refresh();
    }

    function readSpecs() {
        const out = {}; document.querySelectorAll('#pimFields [data-key]').forEach(i => { out[i.dataset.key] = i.value; }); return out;
    }

    function renderFields(values) {
        const box = $('pimFields'); box.innerHTML = '';
        if (!current) { const e = el('div', 'col-12 text-muted', 'Choose a category first.'); box.appendChild(e); return; }
        current.fields.forEach(f => {
            const col = el('div', 'col-md-6');
            const lab = el('label', 'form-label small mb-1', f.label); lab.htmlFor = 'spec_' + f.key; col.appendChild(lab);
            const inp = el('input', 'form-control'); inp.type = 'text'; inp.id = 'spec_' + f.key; inp.name = 'specs[' + f.key + ']';
            inp.dataset.key = f.key; inp.maxLength = 120; inp.value = (values && values[f.key]) || ''; inp.setAttribute('list', 'dl_' + f.key);
            inp.addEventListener('input', refresh); col.appendChild(inp);
            const sug = (current.suggest && current.suggest[f.key]) || [];
            if (sug.length) {
                const dl = el('datalist'); dl.id = 'dl_' + f.key; sug.forEach(v => { const o = el('option'); o.value = v; dl.appendChild(o); }); col.appendChild(dl);
                const row = el('div', 'd-flex flex-wrap gap-1 mt-1');
                sug.slice(0, 12).forEach(v => { const b = el('button', 'pim-chip sm', v); b.type = 'button'; b.addEventListener('click', () => { inp.value = v; refresh(); }); row.appendChild(b); });
                col.appendChild(row);
            }
            box.appendChild(col);
        });
    }

    function buildName() {
        if (!current) return 'Choose a category';
        const vals = readSpecs(); const parts = []; let color = '';
        current.fields.forEach(f => { const v = (vals[f.key] || '').trim(); if (!v) return; if (f.key === 'color') color = v; else parts.push(v); });
        return current.name + (parts.length ? ' - ' + parts.join(' ') : '') + (color ? ' - ' + color : '');
    }

    function refresh() {
        const custom = $('pimCustom').checked;
        $('pimNameInput').classList.toggle('d-none', !custom);
        const auto = buildName();
        $('pimName').textContent = custom && $('pimNameInput').value.trim() ? $('pimNameInput').value.trim() : auto;
        if (!custom) $('pimNameInput').value = '';
        clearTimeout(refresh.t); refresh.t = setTimeout(checkDup, 350);
    }

    function refreshUnit() {
        const p = $('pimPUom').value, s = $('pimUom').value;
        const show = p && p !== s; $('pimConvWrap').classList.toggle('d-none', !show);
        if (show) $('pimConvLabel').textContent = '1 ' + p + ' = how many ' + (s || 'stock units') + '?';
    }

    function showDups(list) {
        const ul = $('pimDupList'); ul.innerHTML = '';
        list.forEach(d => { const li = el('li'); const a = el('a', '', d.sku + ' - ' + d.name); if (d.url) { a.href = d.url; a.target = '_blank'; } li.appendChild(a); ul.appendChild(li); });
        $('pimDup').classList.toggle('d-none', list.length === 0);
    }

    function checkDup() {
        if (!current) { showDups([]); return; }
        const p = new URLSearchParams(); p.set('category_id', current.id);
        const specs = readSpecs(); Object.keys(specs).forEach(k => { if ((specs[k] || '').trim()) p.set('specs[' + k + ']', specs[k]); });
        p.set('supplier_article_no', $('pimArt').value);
        if (EXCEPT) p.set('except', EXCEPT);
        if ([...p.keys()].every(k => k === 'category_id' || k === 'except' || k === 'supplier_article_no') && !$('pimArt').value.trim()) { showDups([]); return; }
        fetch(CHECK_URL + '?' + p.toString(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(r => r.ok ? r.json() : { duplicates: [] }).then(j => showDups(j.duplicates || [])).catch(() => {});
    }

    $('pimCustom').addEventListener('change', refresh);
    $('pimNameInput').addEventListener('input', refresh);
    $('pimArt').addEventListener('input', refresh);
    $('pimUom').addEventListener('change', refreshUnit);
    $('pimPUom').addEventListener('change', refreshUnit);

    // Start state
    const startId = parseInt(catInput.value || '0', 10);
    if (startId) { pickCategory(startId, true); }
    else if (!EDITING) { renderTypes(null); }
    if (SERVER_DUPS.length) { showDups(SERVER_DUPS.map(d => ({ sku: d.sku, name: d.name }))); }
    refreshUnit();
})();
</script>
@endsection
