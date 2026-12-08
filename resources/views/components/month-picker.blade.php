{{--
    Month filter: one button that opens a 12-month grid, with Prev / Next for
    the month beside it, a year switch, and This month / Last month / All months.
    It replaces a 24-line <select>.

    <x-month-picker :value="$filters['month'] ?? ''" ajax="#reqRegion" />

    value   'Y-m', or '' for all months. Posted as <input name="month">.
    ajax    a selector. When given, choosing a month reloads just that region
            of the page (with every other filter of the form, and the address
            bar updated) so nobody has to press Filter. Without it the form is
            submitted.
    all     whether "All months" is offered (default yes).
    steps   whether the Prev / Next buttons sit beside it (default yes); a From / To
            pair leaves them out to save width.
    name    the posted field, e.g. "from" or "sum[from]".

    The page keeps working without JavaScript: the hidden input still posts
    the value it was rendered with.
--}}
@props(['value' => '', 'name' => 'month', 'label' => 'Month', 'ajax' => null, 'all' => true, 'steps' => true, 'small' => false])

@php
    $tz = config('app.timezone');
    $today = \App\Support\LocalTime::now();
    $selected = preg_match('/^\d{4}-\d{2}$/', (string) $value) ? $value : '';
    $selectedText = $selected ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $selected)->format('F Y') : 'All months';
@endphp

<div class="gx-mp" data-month-picker data-current="{{ $today->format('Y-m') }}" data-all="{{ $all ? '1' : '0' }}" @if($ajax) data-ajax="{{ $ajax }}" @endif>
    <label class="form-label @if($small) small fw-semibold mb-1 @endif">{{ $label }}</label>
    <input type="hidden" name="{{ $name }}" value="{{ $selected }}" data-mp-value>
    <div class="gx-mp-bar">
        @if($steps)<button type="button" class="gx-mp-step" data-mp-prev>‹ Prev</button>@endif
        <button type="button" class="gx-mp-open form-select @if($small) form-select-sm @endif" data-mp-open aria-haspopup="true" aria-expanded="false">
            <i class="bi bi-calendar3 me-2" aria-hidden="true"></i><span data-mp-text>{{ $selectedText }}</span>
        </button>
        @if($steps)<button type="button" class="gx-mp-step" data-mp-next>Next ›</button>@endif
    </div>
    <div class="gx-mp-pop" data-mp-pop hidden role="dialog" aria-label="Choose a month">
        <div class="gx-mp-year">
            <button type="button" data-mp-year="-1">‹ <span data-mp-yprev></span></button>
            <strong data-mp-ytext></strong>
            <button type="button" data-mp-year="1"><span data-mp-ynext></span> ›</button>
        </div>
        <div class="gx-mp-grid" data-mp-grid></div>
        <div class="gx-mp-quick">
            <button type="button" data-mp-pick="this">This month</button>
            <button type="button" data-mp-pick="last">Last month</button>
            @if($all)<button type="button" data-mp-pick="all">All months</button>@endif
        </div>
    </div>
</div>

@once
<style>
    .gx-mp { position: relative; }
    .gx-mp-bar { display: flex; gap: .35rem; align-items: stretch; }
    .gx-mp-open { flex: 1 1 auto; min-width: 150px; text-align: left; display: flex; align-items: center; cursor: pointer; }
    .gx-mp-step { border: 1px solid var(--bs-border-color, #dee2e6); background: #fff; border-radius: .55rem; padding: 0 .55rem; font-size: .72rem; font-weight: 600; color: #475569; white-space: nowrap; }
    .gx-mp-step:hover { background: #f1f5f9; color: #1d4ed8; }
    .gx-mp-pop { position: absolute; z-index: 1060; top: calc(100% + .35rem); left: 0; width: 280px; padding: .75rem; background: #fff; border: 1px solid #e2e8f0; border-radius: .9rem; box-shadow: 0 12px 32px rgba(15, 23, 42, .18); }
    .gx-mp-pop[hidden] { display: none; }
    .gx-mp-year { display: flex; align-items: center; justify-content: space-between; margin-bottom: .5rem; }
    .gx-mp-year button, .gx-mp-quick button { border: 0; background: transparent; color: #1d4ed8; font-size: .78rem; font-weight: 600; padding: .2rem .45rem; border-radius: .5rem; }
    .gx-mp-year button:disabled { color: #cbd5e1; cursor: default; background: transparent; }
    .gx-mp-year button:hover:not(:disabled), .gx-mp-quick button:hover { background: #eff6ff; }
    .gx-mp-grid { display: grid; grid-template-columns: repeat(4, 1fr); gap: .3rem; }
    .gx-mp-cell { position: relative; border: 1px solid transparent; background: #f8fafc; border-radius: .6rem; padding: .5rem 0; font-size: .82rem; font-weight: 600; color: #334155; }
    .gx-mp-cell:hover:not(:disabled) { background: #eff6ff; border-color: #bfdbfe; }
    .gx-mp-cell.is-selected { background: #2563eb; color: #fff; }
    .gx-mp-cell.is-current::after { content: ''; position: absolute; top: 4px; right: 5px; width: 5px; height: 5px; border-radius: 50%; background: #f59e0b; }
    .gx-mp-cell:disabled { color: #cbd5e1; background: transparent; cursor: default; }
    .gx-mp-quick { display: flex; flex-wrap: wrap; gap: .25rem; margin-top: .6rem; padding-top: .55rem; border-top: 1px solid #f1f5f9; }
    @media (max-width: 575.98px) {
        .gx-mp-pop { position: fixed; left: .75rem; right: .75rem; top: auto; bottom: .75rem; width: auto; }
        .gx-mp-cell { padding: .8rem 0; }
    }
</style>
<script>
(function () {
    var MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
    var FULL = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    function pad(n) { return (n < 10 ? '0' : '') + n; }
    function parse(v) { var m = /^(\d{4})-(\d{2})$/.exec(v || ''); return m ? { y: +m[1], m: +m[2] } : null; }

    /* Reload one region of the page with the form's current filters, keep the
       address bar in step, and bring the swapped-in parts to life. */
    window.gxAjaxFilter = async function (form, selector) {
        var region = document.querySelector(selector);
        if (!region) { form.submit(); return; }

        var url = new URL(form.getAttribute('action') || location.href, location.href);
        url.search = new URLSearchParams(new FormData(form)).toString();
        region.style.opacity = '.55';
        region.style.pointerEvents = 'none';

        try {
            var res = await fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'text/html' }, credentials: 'same-origin' });
            if (!res.ok) { throw new Error('status ' + res.status); }
            var doc = new DOMParser().parseFromString(await res.text(), 'text/html');
            var fresh = doc.querySelector(selector);
            if (!fresh) { throw new Error('region missing'); }

            // Dialogs of the old list were moved to <body>; drop them before the new ones arrive.
            fresh.querySelectorAll('[data-body-modal]').forEach(function (modal) {
                var old = modal.id && document.getElementById(modal.id);
                if (old && !region.contains(old)) { old.remove(); }
            });

            region.replaceWith(fresh);
            fresh.querySelectorAll('[data-body-modal]').forEach(function (modal) { document.body.appendChild(modal); });
            history.replaceState(null, '', url);
            if (window.gxInitSearchable) { window.gxInitSearchable(fresh); }
            initPickers(fresh);
            document.dispatchEvent(new CustomEvent('gx:list-swapped', { detail: { region: fresh } }));
        } catch (e) {
            location.href = url.toString();   // never leave the page half updated
        }
    };

    function init(root) {
        root.querySelectorAll('[data-month-picker]:not([data-mp-ready])').forEach(function (box) {
            box.setAttribute('data-mp-ready', '1');
            var hidden = box.querySelector('[data-mp-value]');
            var text = box.querySelector('[data-mp-text]');
            var pop = box.querySelector('[data-mp-pop]');
            var grid = box.querySelector('[data-mp-grid]');
            var opener = box.querySelector('[data-mp-open]');
            var current = parse(box.dataset.current);
            var allowAll = box.dataset.all === '1';
            var viewYear = (parse(hidden.value) || current).y;

            function label(v) { var p = parse(v); return p ? FULL[p.m - 1] + ' ' + p.y : 'All months'; }

            function draw() {
                var sel = parse(hidden.value);
                box.querySelector('[data-mp-ytext]').textContent = viewYear;
                box.querySelector('[data-mp-yprev]').textContent = viewYear - 1;
                box.querySelector('[data-mp-ynext]').textContent = viewYear + 1;
                box.querySelector('[data-mp-year="1"]').disabled = viewYear >= current.y;
                grid.innerHTML = '';
                MONTHS.forEach(function (name, i) {
                    var b = document.createElement('button');
                    b.type = 'button';
                    b.className = 'gx-mp-cell';
                    b.textContent = name;
                    b.dataset.value = viewYear + '-' + pad(i + 1);
                    if (viewYear > current.y || (viewYear === current.y && i + 1 > current.m)) { b.disabled = true; }
                    if (sel && sel.y === viewYear && sel.m === i + 1) { b.classList.add('is-selected'); }
                    if (current.y === viewYear && current.m === i + 1) { b.classList.add('is-current'); }
                    grid.appendChild(b);
                });
            }

            function close() { pop.hidden = true; opener.setAttribute('aria-expanded', 'false'); }
            function open() { viewYear = (parse(hidden.value) || current).y; draw(); pop.hidden = false; opener.setAttribute('aria-expanded', 'true'); var s = grid.querySelector('.is-selected') || grid.querySelector('.is-current'); if (s) { s.focus(); } }

            function choose(value) {
                hidden.value = value;
                text.textContent = label(value);
                close();
                var form = box.closest('form');
                if (!form) { return; }
                if (box.dataset.ajax) { window.gxAjaxFilter(form, box.dataset.ajax); } else { form.requestSubmit ? form.requestSubmit() : form.submit(); }
            }

            function shift(by) {
                var p = parse(hidden.value) || current;
                var d = new Date(p.y, p.m - 1 + by, 1);
                var v = d.getFullYear() + '-' + pad(d.getMonth() + 1);
                var cur = current.y * 12 + current.m, tgt = d.getFullYear() * 12 + d.getMonth() + 1;
                if (tgt > cur) { return; }          // no months in the future
                choose(v);
            }

            opener.addEventListener('click', function () { pop.hidden ? open() : close(); });
            var prevBtn = box.querySelector('[data-mp-prev]'), nextBtn = box.querySelector('[data-mp-next]');
            if (prevBtn) { prevBtn.addEventListener('click', function () { shift(-1); }); }
            if (nextBtn) { nextBtn.addEventListener('click', function () { shift(1); }); }
            box.querySelectorAll('[data-mp-year]').forEach(function (b) {
                b.addEventListener('click', function () { viewYear += +b.dataset.mpYear; draw(); });
            });
            grid.addEventListener('click', function (e) { var c = e.target.closest('.gx-mp-cell'); if (c && !c.disabled) { choose(c.dataset.value); } });
            box.querySelectorAll('[data-mp-pick]').forEach(function (b) {
                b.addEventListener('click', function () {
                    var k = b.dataset.mpPick;
                    if (k === 'all' && allowAll) { choose(''); return; }
                    var d = new Date(current.y, current.m - 1 - (k === 'last' ? 1 : 0), 1);
                    choose(d.getFullYear() + '-' + pad(d.getMonth() + 1));
                });
            });
            box.addEventListener('keydown', function (e) {
                if (e.key === 'Escape' && !pop.hidden) { close(); opener.focus(); e.preventDefault(); return; }
                if (pop.hidden || !e.target.classList.contains('gx-mp-cell')) { return; }
                var cells = Array.prototype.slice.call(grid.querySelectorAll('.gx-mp-cell:not(:disabled)'));
                var i = cells.indexOf(e.target), step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -4, ArrowDown: 4 }[e.key];
                if (step !== undefined && cells[i + step]) { cells[i + step].focus(); e.preventDefault(); }
            });
        });
    }

    // One listener for every picker: a click outside an open grid closes it.
    document.addEventListener('click', function (e) {
        document.querySelectorAll('[data-month-picker]').forEach(function (box) {
            var pop = box.querySelector('[data-mp-pop]');
            if (pop && !pop.hidden && !box.contains(e.target)) {
                pop.hidden = true;
                box.querySelector('[data-mp-open]').setAttribute('aria-expanded', 'false');
            }
        });
    });

    function initPickers(root) { init(root || document); }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { initPickers(); }); } else { initPickers(); }
})();
</script>
@endonce
