{{--
    Search / filter and reading options for the Items table of a requisition.
    The table rows carry data-gx-row (and data-search, data-cat); the table is
    inside #gxItemsCard. Nothing is saved on the server: the reading options
    (text size, bold, font) are remembered in this browser only.
--}}
@php($categories = $requisition->items->map(fn ($l) => optional($l->itemCategory)->name)->filter()->unique()->sort()->values())
<style>
    #gxItemsCard .gx-line-tools { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; margin: .25rem 0 1rem; padding: .75rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: .75rem; }
    #gxItemsCard .gx-line-tools label { font-size: .75rem; font-weight: 600; color: #475569; margin-bottom: .2rem; display: block; }
    #gxItemsCard .gx-line-tools .gx-grow { flex: 1 1 260px; }
    #gxItemsCard .gx-line-tools .gx-sep { border-left: 1px solid #cbd5e1; align-self: stretch; margin: 0 .25rem; }
    #gxItemsCard .gx-line-table { font-family: var(--gx-ff, inherit); }
    #gxItemsCard .gx-line-table th,
    #gxItemsCard .gx-line-table td,
    #gxItemsCard .gx-line-table .small { font-size: var(--gx-fs, 13px); }
    #gxItemsCard .gx-line-table thead th { font-size: calc(var(--gx-fs, 13px) - 1px); }
    #gxItemsCard .gx-line-table td { color: #0f172a; }
    #gxItemsCard .gx-line-table.gx-bold td { font-weight: 700; }
    #gxItemsCard .gx-line-table .text-muted { color: #475569 !important; }
    #gxItemsCard .gx-line-table .badge { font-size: .85em; }
    #gxItemsCard [data-gx-row][hidden] { display: none; }
</style>
<div class="gx-line-tools" data-gx-tools>
    <div class="gx-grow">
        <label for="gxItemSearch">Search items</label>
        <input type="search" id="gxItemSearch" class="form-control form-control-sm" placeholder="SKU, item name, specification, section" autocomplete="off">
    </div>
    <div style="min-width:180px;">
        <label for="gxItemCat">Category</label>
        <select id="gxItemCat" class="form-select form-select-sm">
            <option value="">All categories</option>
            @foreach($categories as $c)<option value="{{ $c }}">{{ $c }}</option>@endforeach
        </select>
    </div>
    <div class="d-flex align-items-end gap-2">
        <span class="small text-muted" data-gx-count aria-live="polite"></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-gx-clear><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</button>
    </div>
    <span class="gx-sep d-none d-lg-block" aria-hidden="true"></span>
    <div style="min-width:120px;">
        <label for="gxFs">Text size</label>
        <select id="gxFs" class="form-select form-select-sm">
            <option value="12">Small (12)</option>
            <option value="13">Normal (13)</option>
            <option value="14">Medium (14)</option>
            <option value="15">Large (15)</option>
            <option value="16">Larger (16)</option>
            <option value="18">Extra large (18)</option>
        </select>
    </div>
    <div style="min-width:150px;">
        <label for="gxFf">Font</label>
        <select id="gxFf" class="form-select form-select-sm">
            <option value="">Default</option>
            <option value="Arial, Helvetica, sans-serif">Arial</option>
            <option value="Verdana, Geneva, sans-serif">Verdana</option>
            <option value="Tahoma, Geneva, sans-serif">Tahoma</option>
            <option value="'Segoe UI', Roboto, sans-serif">Segoe UI</option>
            <option value="'Times New Roman', Times, serif">Times New Roman</option>
            <option value="'Courier New', monospace">Courier New</option>
        </select>
    </div>
    <div class="form-check mb-1">
        <input class="form-check-input" type="checkbox" id="gxBold">
        <label class="form-check-label" for="gxBold" style="font-size:.85rem;font-weight:600;">Bold text</label>
    </div>
    <button type="button" class="btn btn-sm btn-outline-secondary" data-gx-reset><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset view</button>
</div>
<script>
(function () {
    var card = document.getElementById('gxItemsCard');
    if (!card) return;
    var table = card.querySelector('.gx-line-table');
    var rows = Array.prototype.slice.call(card.querySelectorAll('[data-gx-row]'));
    var sums = Array.prototype.slice.call(card.querySelectorAll('.gx-cat-sum'));
    var q = document.getElementById('gxItemSearch'), cat = document.getElementById('gxItemCat');
    var fs = document.getElementById('gxFs'), ff = document.getElementById('gxFf'), bold = document.getElementById('gxBold');
    var count = card.querySelector('[data-gx-count]');
    var KEY = 'gx_items_view';

    function filter() {
        var needle = q.value.trim().toLowerCase(), c = cat.value, shown = 0;
        var words = needle.split(',').map(function (w) { return w.trim(); }).filter(Boolean);
        rows.forEach(function (r) {
            var ok = (c === '' || r.dataset.cat === c) &&
                (words.length === 0 || words.some(function (w) { return r.dataset.search.indexOf(w) !== -1; }));
            r.hidden = !ok;
            if (ok) shown++;
        });
        var on = needle !== '' || c !== '';
        // Category sums add up the whole category, so they are hidden while a filter is on.
        sums.forEach(function (s) { s.hidden = on; });
        count.textContent = on ? shown + ' of ' + rows.length + ' items' : rows.length + ' items';
    }

    function view() {
        card.style.setProperty('--gx-fs', fs.value + 'px');
        if (ff.value) card.style.setProperty('--gx-ff', ff.value); else card.style.removeProperty('--gx-ff');
        table.classList.toggle('gx-bold', bold.checked);
        try { localStorage.setItem(KEY, JSON.stringify({fs: fs.value, ff: ff.value, bold: bold.checked})); } catch (e) { /* storage blocked: the view still applies for this page */ }
    }

    try {
        var saved = JSON.parse(localStorage.getItem(KEY) || 'null');
        if (saved) { fs.value = saved.fs || '13'; ff.value = saved.ff || ''; bold.checked = !!saved.bold; }
    } catch (e) { /* ignore */ }
    if (!fs.value) fs.value = '13';

    q.addEventListener('input', filter);
    cat.addEventListener('change', filter);
    [fs, ff, bold].forEach(function (el) { el.addEventListener('change', view); });
    card.querySelector('[data-gx-clear]').addEventListener('click', function () { q.value = ''; cat.value = ''; filter(); q.focus(); });
    card.querySelector('[data-gx-reset]').addEventListener('click', function () { fs.value = '13'; ff.value = ''; bold.checked = false; view(); });
    filter(); view();
})();
</script>
