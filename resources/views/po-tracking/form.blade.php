@extends('layouts.app')

@section('title', $po->exists ? 'Edit PO ' . $po->po_no : 'Enter PO')

@section('content')
@php
    // What the table opens with: the last attempt, then the saved PO, then empty rows.
    $sizeNames = array_values(old('sizes', $sizes ?: ['']));
    $rows = old('lines') !== null ? array_values((array) old('lines')) : $po->lines->map(fn ($l) => [
        'item_no' => $l->item_no, 'style_no' => $l->style_no, 'style_name' => $l->style_name, 'color' => $l->color, 'destination' => $l->destination,
        'ship_mode' => $l->ship_mode, 'ihod' => $l->ihod?->toDateString(), 'qty' => $l->qty,
        'unit_price' => $l->unit_price === null ? null : rtrim(rtrim((string) $l->unit_price, '0'), '.'),
        'size_qty' => array_map(fn ($s) => $l->sizeQty((string) $s), $sizeNames),
    ])->all();
    $page = $file ? $file->pageOf($po->po_no) : null;
@endphp
<div class="container-fluid">
    <x-page-header icon="pencil-square" eyebrow="PO Tracking" title="{{ $po->exists ? 'Edit PO ' . $po->po_no : 'Enter PO' }}" copy="{{ $file?->original_name }}">
        <x-slot:actions>
            @if($file)<a href="{{ route('po_tracking.files.open', $file) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Open PDF in a new tab</a>@endif
            <a href="{{ $po->exists ? route('po_tracking.show', $po) : route('po_tracking.files.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back</a>
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    @if($draft)
        @php($sum = array_sum(array_column($draft['lines'], 'qty')))
        <div class="alert alert-info" role="status">Filled from the PDF. Check every field against the PDF, correct what is wrong, then press Save PO. Nothing is saved before that.</div>
        @if($draft['stated_qty'] !== null && $draft['stated_qty'] !== $sum)
            <div class="alert alert-warning" role="alert">The PDF prints a total of {{ number_format($draft['stated_qty']) }}, but the lines read from it add up to {{ number_format($sum) }}. Correct the lines before you save.</div>
        @endif
    @elseif($file && $drafts->isNotEmpty())
        <div class="alert alert-info" role="status">Every PO on this PDF is already entered.</div>
    @elseif($file && (! $po->exists || request()->boolean('fill')))
        <div class="alert alert-secondary" role="status">The system could not read {{ $po->exists ? 'this PO on the PDF' : 'the PO details from this PDF' }}. Enter them by hand.</div>
    @endif

    @if($drafts->count() > 1)
        <x-card class="mb-3" body-class="p-3" title="POs on this PDF">
            <div class="d-flex flex-wrap gap-2">
                @foreach($drafts as $key => $d)
                    @if($id = $entered->get($key))
                        <a href="{{ route('po_tracking.show', $id) }}" class="btn btn-outline-success btn-sm"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>{{ $d['po_no'] }}: entered</a>
                    @else
                        <a href="{{ route('po_tracking.create', array_filter(['file' => $file->id, 'like' => request()->integer('like'), 'po' => $d['po_no']])) }}" class="btn btn-sm {{ $d === $draft ? 'btn-primary' : 'btn-outline-primary' }}" @if($d === $draft) aria-current="true" @endif><i class="bi bi-file-earmark-text me-1" aria-hidden="true"></i>{{ $d['po_no'] }}: {{ number_format($d['stated_qty'] ?? array_sum(array_column($d['lines'], 'qty'))) }} pcs</a>
                    @endif
                @endforeach
            </div>
        </x-card>
    @endif

    @if($file && $po->exists && ! $draft)
        <x-card class="mb-3" body-class="p-3">
            <a href="{{ route('po_tracking.edit', ['po' => $po, 'file' => $file->id, 'fill' => 1]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>Fill from PDF</a>
            <span class="small text-muted ms-2">For a revised PDF: replaces the details and lines below with those on the PDF. You check them before saving.</span>
        </x-card>
    @endif

    @if($known->isNotEmpty())
        <div class="alert alert-warning" role="alert">This PDF shows PO {{ $known->implode(', ') }}, already entered. If it is a revised PDF, link it to that PO below instead of entering it again.</div>
    @endif

    @if($file && ! $po->exists)
        @can('po_tracking.edit')
            <x-card class="mb-3" body-class="p-3">
                <form method="POST" action="{{ route('po_tracking.files.link', $file) }}" class="row g-2 align-items-end">
                    @csrf
                    <div class="col-12 col-md-auto"><label class="form-label mb-1" for="linkPo">Revised PDF? Link to a PO already entered</label>
                        <input name="link_po_no" id="linkPo" value="{{ old('link_po_no', $known->count() === 1 ? $known->first() : '') }}" class="form-control form-control-sm" placeholder="PO number"></div>
                    <div class="col-auto"><button class="btn btn-outline-primary btn-sm"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Link PDF</button></div>
                </form>
            </x-card>
        @endcan
    @endif

    <form method="POST" action="{{ $po->exists ? route('po_tracking.update', $po) : route('po_tracking.store') }}" id="poForm">
        @csrf
        @if($po->exists) @method('PUT') @endif
        @if($file)<input type="hidden" name="file_id" value="{{ $file->id }}">@endif

        <div class="row g-3 mb-3">
            @if($file)
                <div class="col-12 col-xl-7">
                    <iframe src="{{ route('po_tracking.files.open', $file) }}{{ $page ? '#page=' . $page : '' }}" title="PO PDF" class="w-100 border rounded" style="height:62vh;min-height:420px"></iframe>
                </div>
            @endif
            <div class="col-12 {{ $file ? 'col-xl-5' : '' }}">
                <x-card class="h-100" body-class="p-3" title="PO details">
                    <div class="row g-2">
                        <div class="col-6"><label class="form-label mb-1" for="buyer_id">Buyer</label>
                            @if($file || $po->exists)<input id="buyer_id" class="form-control form-control-sm" value="{{ $file?->buyer?->buyer_name ?? $po->buyer?->buyer_name }}" disabled>
                            @else<select name="buyer_id" id="buyer_id" class="form-select form-select-sm" required><option value="">Choose the buyer</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected((int) old('buyer_id') === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select>@endif</div>
                        @foreach([['po_no', 'PO no', $po->po_no, 'text', true], ['contract_no', 'Contract no', $po->contract_no, 'text', false], ['season', 'Season', $po->season, 'text', false],
                            ['po_date', 'PO date', $po->po_date?->toDateString(), 'date', false], ['buyer_version', 'Buyer version', $po->buyer_version, 'text', false], ['currency', 'Currency', $po->currency, 'text', true]] as [$name, $label, $value, $type, $required])
                            <div class="col-6"><label class="form-label mb-1" for="{{ $name }}">{{ $label }}</label>
                                <input type="{{ $type }}" name="{{ $name }}" id="{{ $name }}" value="{{ old($name, $value) }}" class="form-control form-control-sm @error($name) is-invalid @enderror" @required($required) @if($name === 'currency') maxlength="3" @endif @if($name === 'season') list="poSeasons" placeholder="Pick or type" @endif>
                                @if($name === 'season' && $seasonFrom && old('season', $value) === $value)<div class="form-text text-warning-emphasis" id="seasonFrom">Not on this PDF. Taken from PO {{ $seasonFrom->po_no }} (same style). Check it.</div>@endif</div>
                        @endforeach
                        <div class="col-6"><label class="form-label mb-1" for="status">Status</label>
                            <select name="status" id="status" class="form-select form-select-sm">@foreach($statuses as $k => $label)<option value="{{ $k }}" @selected(old('status', $po->status) === $k)>{{ $label }}</option>@endforeach</select></div>
                        <div class="col-6"><label class="form-label mb-1" for="stated_qty">Total qty on the PDF</label>
                            <input type="number" min="0" name="stated_qty" id="stated_qty" value="{{ old('stated_qty', $draft['stated_qty'] ?? null) }}" class="form-control form-control-sm @error('stated_qty') is-invalid @enderror" placeholder="To check your entry"></div>
                        <div class="col-12"><label class="form-label mb-1" for="remarks">Remarks</label><textarea name="remarks" id="remarks" rows="2" class="form-control form-control-sm">{{ old('remarks', $po->remarks) }}</textarea></div>
                        @if($po->exists)<div class="col-12"><label class="form-label mb-1" for="reason">Reason for the change</label><input name="reason" id="reason" maxlength="255" value="{{ old('reason') }}" class="form-control form-control-sm" placeholder="For example: buyer moved the IHOD by email"></div>@endif
                    </div>
                </x-card>
            </div>
        </div>

        <x-card class="mb-3" body-class="p-0" title="Lines">
            <x-slot:actions>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="addSize"><i class="bi bi-layout-three-columns me-1" aria-hidden="true"></i>Add size</button>
                <button type="button" class="btn btn-outline-primary btn-sm" id="addLine"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add line</button>
            </x-slot:actions>
            <p class="small text-muted px-3 mb-2">One line per style, colour and destination. You can paste cells from Excel. Leave the sizes empty if you only have the total.</p>
            <div class="alert alert-warning mx-3 mb-2 py-2 d-none" id="pasteNote" role="alert"></div>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0" id="poLines" style="min-width:0">
                    <thead><tr></tr></thead>
                    <tbody></tbody>
                    <tfoot><tr></tr></tfoot>
                </table>
            </div>
            <datalist id="poSeasons">@foreach($seasons as $s)<option value="{{ $s }}"></option>@endforeach</datalist>
            <datalist id="poPlaces">@foreach($destinations as $d)<option value="{{ $d }}"></option>@endforeach</datalist>
        </x-card>

        <div class="d-flex flex-wrap gap-2 mb-4">
            <button class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save PO</button>
            @if($file && ! $po->exists)<button name="next" value="another" class="btn btn-outline-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Save and add another PO from this PDF</button>@endif
        </div>
    </form>
</div>
@endsection

@section('scripts')
<script>
(() => {
    const fields = [
        ['item_no', 'Item', 70], ['style_no', 'Style', 120], ['style_name', 'Style name', 130], ['color', 'Colour', 120],
        ['destination', 'Destination', 120], ['ship_mode', 'Ship mode', 100], ['ihod', 'IHOD', 135], ['unit_price', 'Price', 80],
    ];
    const modes = @json(\App\Models\ExportPoLine::SHIP_MODES);
    let sizes = @json($sizeNames);
    let lines = @json($rows);
    if (!lines.length) lines = [{}];

    const table = document.getElementById('poLines');
    const [head] = table.tHead.rows, body = table.tBodies[0], [foot] = table.tFoot.rows;
    const note = document.getElementById('pasteNote');
    const el = (tag, props = {}, ...kids) => { const n = Object.assign(document.createElement(tag), props); n.append(...kids); return n; };
    const num = (v) => { const n = parseInt(String(v ?? '').replace(/[,\s]/g, ''), 10); return Number.isFinite(n) ? n : 0; };

    // Read the table back, so adding a line or a size never loses what was typed.
    const read = () => {
        sizes = [...head.querySelectorAll('[data-size]')].map((i) => i.value);
        lines = [...body.rows].map((tr) => {
            const line = { size_qty: [] };
            tr.querySelectorAll('[data-key]').forEach((i) => { line[i.dataset.key] = i.value; });
            tr.querySelectorAll('[data-s]').forEach((i) => line.size_qty.push(i.value));
            return line;
        });
    };

    const totals = () => {
        let all = 0;
        [...body.rows].forEach((tr) => {
            const cells = [...tr.querySelectorAll('[data-s]')];
            const qty = tr.querySelector('[data-key=qty]');
            const typed = cells.some((i) => i.value.trim() !== '');
            qty.readOnly = typed;
            if (typed) qty.value = cells.reduce((sum, i) => sum + num(i.value), 0);
            all += num(qty.value);
        });
        foot.replaceChildren(el('td', { colSpan: fields.length + sizes.length, className: 'text-end fw-semibold', textContent: 'Total' }),
            el('td', { className: 'fw-semibold ps-3', id: 'poTotal', textContent: all.toLocaleString('en-US') }), el('td'));
    };

    const input = (name, value, label, width, extra = {}) => {
        const i = el('input', { name, value: value ?? '', className: 'form-control form-control-sm', autocomplete: 'off', ...extra });
        i.style.minWidth = `${width}px`;
        i.setAttribute('aria-label', label);
        return i;
    };

    const draw = () => {
        head.replaceChildren(...fields.map(([, label]) => el('th', { textContent: label })),
            ...sizes.map((size, s) => {
                const i = input(`sizes[${s}]`, size, `Size ${s + 1} name`, 62, { placeholder: 'Size' });
                i.dataset.size = s;
                return el('th', {}, i);
            }), el('th', { textContent: 'Qty' }), el('th'));

        body.replaceChildren(...lines.map((line, r) => {
            const tr = el('tr');
            fields.forEach(([key, label, width]) => {
                const name = `lines[${r}][${key}]`, aria = `Line ${r + 1} ${label}`;
                let field;
                if (key === 'ship_mode') {
                    field = el('select', { name, className: 'form-select form-select-sm' }, el('option', { value: '', textContent: '' }),
                        ...Object.entries(modes).map(([value, textContent]) => el('option', { value, textContent })));
                    field.value = line[key] ?? '';
                    field.style.minWidth = `${width}px`;
                    field.setAttribute('aria-label', aria);
                } else {
                    field = input(name, line[key], aria, width, key === 'ihod' ? { type: 'date' } : {});
                    if (key === 'destination') field.setAttribute('list', 'poPlaces');
                    if (key === 'unit_price') field.inputMode = 'decimal';
                }
                field.dataset.key = key;
                tr.append(el('td', {}, field));
            });
            sizes.forEach((size, s) => {
                const i = input(`lines[${r}][size_qty][${s}]`, line.size_qty?.[s], `Line ${r + 1} size ${size || s + 1}`, 62, { inputMode: 'numeric' });
                i.dataset.s = s;
                tr.append(el('td', {}, i));
            });
            const qty = input(`lines[${r}][qty]`, line.qty, `Line ${r + 1} qty`, 80, { inputMode: 'numeric' });
            qty.dataset.key = 'qty';
            const button = (act, icon, text, tone) => {
                const b = el('button', { type: 'button', className: `btn btn-outline-${tone} btn-sm me-1` }, el('i', { className: `bi bi-${icon} me-1` }), text);
                b.dataset.act = act;
                return b;
            };
            tr.append(el('td', {}, qty), el('td', { className: 'text-nowrap' }, button('copy', 'copy', 'Copy', 'secondary'), button('remove', 'trash', 'Remove', 'danger')));
            return tr;
        }));
        totals();
    };

    document.getElementById('addLine').addEventListener('click', () => { read(); lines.push({}); draw(); body.lastElementChild.querySelector('input').focus(); });
    document.getElementById('addSize').addEventListener('click', () => { read(); sizes.push(''); draw(); [...head.querySelectorAll('[data-size]')].at(-1).focus(); });
    body.addEventListener('click', (event) => {
        const b = event.target.closest('[data-act]');
        if (!b) return;
        const r = b.closest('tr').sectionRowIndex;
        read();
        if (b.dataset.act === 'copy') lines.splice(r + 1, 0, { ...lines[r], size_qty: lines[r].size_qty.map(() => ''), qty: '' });
        else { lines.splice(r, 1); if (!lines.length) lines = [{}]; }
        draw();
    });
    table.addEventListener('input', totals);

    // 03.11.2026, 03-Nov-2026 and 2026-11-03 are read; 03/11/2026 could be two dates, so it is left empty.
    const months = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];
    const toDate = (text) => {
        let m = text.match(/^(\d{4})-(\d{1,2})-(\d{1,2})/);
        if (m) return `${m[1]}-${m[2].padStart(2, '0')}-${m[3].padStart(2, '0')}`;
        m = text.match(/^(\d{1,2})\.(\d{1,2})\.(\d{4})$/);
        if (m) return `${m[3]}-${m[2].padStart(2, '0')}-${m[1].padStart(2, '0')}`;
        m = text.match(/^(\d{1,2})[-\s]([a-z]{3})[a-z]*[-\s](\d{2}|\d{4})$/i);
        const month = m ? months.indexOf(m[2].toLowerCase()) + 1 : 0;
        return month ? `${m[3].length === 2 ? '20' + m[3] : m[3]}-${String(month).padStart(2, '0')}-${m[1].padStart(2, '0')}` : '';
    };

    // Paste a block of cells from Excel: it fills right and down from the cell that was clicked.
    table.addEventListener('paste', (event) => {
        const text = event.clipboardData.getData('text/plain').replace(/\r/g, '').replace(/\n+$/, '');
        if (!/[\t\n]/.test(text) || !event.target.matches('input, select')) return;
        event.preventDefault();
        const block = text.split('\n').map((row) => row.split('\t').map((c) => c.trim()));
        const cell = event.target.closest('td, th'), row = cell.parentElement, inHead = row === head;
        const startRow = inHead ? 0 : row.sectionRowIndex, startCol = cell.cellIndex;
        read();

        if (inHead) {
            const first = startCol - fields.length;
            block.shift().forEach((name, i) => { sizes[first + i] = name; });
        }
        // Cells right of the price are sizes. The last one is the Qty only when it is the total of the
        // others, or when it stands alone and no size is named.
        const extra = startCol + Math.max(0, ...block.map((r) => r.length)) - fields.length;
        const before = Math.max(0, fields.length - startCol);
        const isTotal = extra >= 2 && block.every((r) => { const c = r.slice(before).map(num); return c.pop() === c.reduce((x, y) => x + y, 0); });
        const alone = extra === 1 && startCol < fields.length && sizes.every((name) => !name.trim());
        if (alone) sizes = [];
        while (startCol < fields.length + sizes.length && sizes.length < extra - (isTotal || alone ? 1 : 0)) sizes.push('');
        while (lines.length < startRow + block.length) lines.push({});
        draw();
        const pastedQty = {};
        block.forEach((cells, r) => cells.forEach((value, c) => {
            const field = body.rows[startRow + r]?.cells[startCol + c]?.querySelector('input, select');
            if (!field) return;
            const key = field.dataset.key;
            if (key === 'ship_mode') {
                const v = value.toLowerCase();
                field.value = /sea.*air/.test(v) ? 'sea_air' : /courier|dhl/.test(v) ? 'courier' : /air/.test(v) ? 'air' : /sea/.test(v) ? 'sea' : '';
            } else if (key === 'ihod') field.value = toDate(value);
            else if (field.dataset.s !== undefined || key === 'qty') {
                field.value = num(value) || '';
                if (key === 'qty') pastedQty[startRow + r] = num(value);
            }
            else if (key === 'unit_price') field.value = value.replace(/[^0-9.]/g, '');
            else field.value = value;
        }));
        totals();

        const wrong = Object.entries(pastedQty).filter(([r, qty]) => num(body.rows[r].querySelector('[data-key=qty]').value) !== qty)
            .map(([r, qty]) => `Line ${Number(r) + 1}: the pasted qty is ${qty}, but the sizes add up to ${body.rows[r].querySelector('[data-key=qty]').value}.`);
        note.textContent = wrong.join(' ');
        note.classList.toggle('d-none', !wrong.length);
    });

    // The note is about the filled season, not one the person types.
    document.getElementById('season').addEventListener('input', () => document.getElementById('seasonFrom')?.remove());

    draw();
})();
</script>
@endsection
