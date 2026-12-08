{{--
    Wide tables, easy to move around — on every screen.

    A table that is wider than its box (anything in .table-responsive, or a box
    marked data-easy-scroll) gets:
      - click and drag on the table to move it left and right (and up / down
        inside a box that scrolls vertically too). Links, buttons and fields keep
        working as usual;
      - a slim scroll bar pinned to the bottom of the screen while the table's own
        bar is further down the page, so nobody scrolls to the end of a long list
        just to find it. It follows the page and disappears when not needed.

    Opt out on a box with data-no-easy-scroll. Boxes that already do this by
    themselves (.gx-line-scroll) are left alone. Added to the page once, here,
    so every present and future table gets it; tables loaded later by Ajax too.
--}}
<style>
    .gx-es-drag { cursor: grab; }
    .gx-es-drag.is-dragging { cursor: grabbing; user-select: none; }
    .gx-es-bar { position: fixed; bottom: 0; z-index: 1035; height: 16px; overflow-x: auto; overflow-y: hidden; background: rgba(241, 245, 249, .95); border-top: 1px solid #cbd5e1; display: none; }
    .gx-es-bar.is-on { display: block; }
    .gx-es-bar > div { height: 1px; }
    @media print { .gx-es-bar { display: none !important; } }
</style>
<script>
(function () {
    var SELECTOR = '.table-responsive, [data-easy-scroll]';
    var boxes = [];

    function wide(box) { return box.scrollWidth - box.clientWidth > 4; }

    function setup(box) {
        if (box.dataset.esReady || box.hasAttribute('data-no-easy-scroll') || box.classList.contains('gx-line-scroll')) { return; }
        box.dataset.esReady = '1';

        // ---- click and drag ------------------------------------------------
        var down = false, moved = false, x = 0, y = 0, left = 0, top = 0;
        box.addEventListener('mousedown', function (e) {
            if (e.button !== 0 || !wide(box) || e.target.closest('a, button, input, select, textarea, label, [contenteditable], .dropdown-menu')) { return; }
            down = true; moved = false;
            x = e.pageX; y = e.pageY; left = box.scrollLeft; top = box.scrollTop;
        });
        window.addEventListener('mouseup', function () {
            if (!down) { return; }
            down = false;
            box.classList.remove('is-dragging');
        });
        window.addEventListener('mousemove', function (e) {
            if (!down) { return; }
            var dx = e.pageX - x, dy = e.pageY - y;
            if (!moved && Math.abs(dx) + Math.abs(dy) < 4) { return; }
            moved = true;
            box.classList.add('is-dragging');
            box.scrollLeft = left - dx;
            if (box.scrollHeight > box.clientHeight + 4) { box.scrollTop = top - dy; }
            e.preventDefault();
        });

        // ---- the bar pinned to the bottom of the screen --------------------
        var bar = document.createElement('div');
        bar.className = 'gx-es-bar';
        bar.setAttribute('aria-hidden', 'true');
        bar.appendChild(document.createElement('div'));
        document.body.appendChild(bar);

        var lock = false;
        bar.addEventListener('scroll', function () { if (!lock) { lock = true; box.scrollLeft = bar.scrollLeft; lock = false; } });
        box.addEventListener('scroll', function () { if (!lock) { lock = true; bar.scrollLeft = box.scrollLeft; lock = false; } }, { passive: true });

        boxes.push({ box: box, bar: bar });
    }

    function place() {
        boxes = boxes.filter(function (b) {
            if (!document.body.contains(b.box)) { b.bar.remove(); return false; }
            return true;
        });

        var vh = window.innerHeight || document.documentElement.clientHeight;
        boxes.forEach(function (b) {
            var r = b.box.getBoundingClientRect();
            // Show it only while the table's own bar is below the screen edge but the table is on screen.
            var show = wide(b.box) && r.width > 0 && r.bottom > vh + 2 && r.top < vh - 60;
            b.bar.classList.toggle('is-on', show);
            if (!show) { return; }
            b.bar.style.left = Math.max(0, r.left) + 'px';
            b.bar.style.width = (Math.min(r.right, window.innerWidth) - Math.max(0, r.left)) + 'px';
            b.bar.firstChild.style.width = b.box.scrollWidth + 'px';
            b.bar.scrollLeft = b.box.scrollLeft;
        });
    }

    var queued = false;
    function schedule() {
        if (queued) { return; }
        queued = true;
        requestAnimationFrame(function () { queued = false; place(); });
    }

    function scan() { document.querySelectorAll(SELECTOR).forEach(setup); schedule(); }

    window.addEventListener('scroll', schedule, { passive: true });
    window.addEventListener('resize', schedule);
    // Tables swapped in by Ajax filters, tabs and modals appear after load.
    new MutationObserver(function () { clearTimeout(scan.t); scan.t = setTimeout(scan, 150); })
        .observe(document.body, { childList: true, subtree: true });
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', scan); } else { scan(); }
    window.addEventListener('load', scan);
})();
</script>
