{{--
    Search / filter for the Items table of a requisition, and the clearer
    reading style of that table. The table rows carry data-gx-row (and
    data-search, data-cat); the table is inside #gxItemsCard.
--}}
@php($categories = $requisition->items->map(fn ($l) => optional($l->itemCategory)->name)->filter()->unique()->sort()->values())
{{-- One item can be asked for by several sections ("Quality/Production/Cutting"), so each section is listed once. --}}
@php($sections = $requisition->items->flatMap(fn ($l) => preg_split('#\s*/\s*#', (string) $l->user_dept))->map(fn ($v) => trim($v))->filter()->unique()->sort()->values())
<style>
    #gxItemsCard .gx-line-tools { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; margin: .25rem 0 1rem; padding: .75rem; background: #f8fafc; border: 1px solid #e2e8f0; border-radius: .75rem; }
    #gxItemsCard .gx-line-tools label { font-size: .75rem; font-weight: 600; color: #475569; margin-bottom: .2rem; display: block; }
    #gxItemsCard .gx-line-tools .gx-grow { flex: 1 1 260px; }
    #gxItemsCard .gx-line-tools .gx-sep { border-left: 1px solid #cbd5e1; align-self: stretch; margin: 0 .25rem; }
    /* A clear, fixed reading style for the table: larger type, dark text, firmer headings. */
    #gxItemsCard .gx-line-table { font-family: "Segoe UI", Roboto, Arial, sans-serif; }
    #gxItemsCard .gx-line-table th,
    #gxItemsCard .gx-line-table td,
    #gxItemsCard .gx-line-table .small { font-size: 14px; line-height: 1.35; }
    #gxItemsCard .gx-line-table thead th { font-size: 12.5px; font-weight: 700; color: #1e293b; letter-spacing: .02em; }
    #gxItemsCard .gx-line-table tbody td { color: #0f172a; font-weight: 500; padding-top: .6rem; padding-bottom: .6rem; }
    #gxItemsCard .gx-line-table tbody td.fw-bold,
    #gxItemsCard .gx-line-table tbody td .fw-bold { font-weight: 700; }
    #gxItemsCard .gx-line-table .text-muted { color: #475569 !important; }
    #gxItemsCard .gx-line-table .badge { font-size: .8em; }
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
    <div style="min-width:180px;">
        <label for="gxItemSec">Section</label>
        <select id="gxItemSec" class="form-select form-select-sm">
            <option value="">All sections</option>
            @foreach($sections as $sec)<option value="{{ $sec }}">{{ $sec }}</option>@endforeach
        </select>
    </div>
    <div class="d-flex align-items-end gap-2">
        <span class="small text-muted" data-gx-count aria-live="polite"></span>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-gx-clear><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</button>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    // The rows are written after this bar, so they are read once the page has loaded.
    var card = document.getElementById('gxItemsCard');
    if (!card) return;
    var rows = Array.prototype.slice.call(card.querySelectorAll('[data-gx-row]'));
    var sums = Array.prototype.slice.call(card.querySelectorAll('.gx-cat-sum'));
    var q = document.getElementById('gxItemSearch'), cat = document.getElementById('gxItemCat'), sec = document.getElementById('gxItemSec');
    var count = card.querySelector('[data-gx-count]');

    function filter() {
        var needle = q.value.trim().toLowerCase(), c = cat.value, sc = sec.value, shown = 0;
        // Several words separated by a comma find any of them: "tape, oil".
        var words = needle.split(',').map(function (w) { return w.trim(); }).filter(Boolean);
        rows.forEach(function (r) {
            // A row's section text can list several ("Quality/Production"): it matches when one of them is the chosen section.
            var inSection = sc === '' || (r.dataset.dept || '').split('/').some(function (d) { return d.trim() === sc; });
            var ok = (c === '' || r.dataset.cat === c) && inSection &&
                (words.length === 0 || words.some(function (w) { return r.dataset.search.indexOf(w) !== -1; }));
            r.hidden = !ok;
            if (ok) shown++;
        });
        var on = needle !== '' || c !== '' || sc !== '';
        // Category sums add up the whole category, so they are hidden while a filter is on.
        sums.forEach(function (s) { s.hidden = on; });
        count.textContent = on ? shown + ' of ' + rows.length + ' items' : rows.length + ' items';
    }

    q.addEventListener('input', filter);
    cat.addEventListener('change', filter);
    sec.addEventListener('change', filter);
    card.querySelector('[data-gx-clear]').addEventListener('click', function () { q.value = ''; cat.value = ''; sec.value = ''; filter(); q.focus(); });
    filter();
});
</script>
