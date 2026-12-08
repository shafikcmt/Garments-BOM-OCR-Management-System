{{--
    The wide items table of a requisition / the monthly report, made easy to
    move around:
      - it scrolls inside its own box (up to 75% of the screen height), so its
        horizontal scrollbar is always on screen and never at the bottom of a
        56-row table you have to scroll down to reach;
      - the column headings and the Total row stay in view while it scrolls;
      - click and drag anywhere on the table to move it left, right, up or down
        (Shift + mouse wheel also moves it sideways).
    Include once per page: the style where the other styles are, the script
    in the scripts section.
--}}
<style>
    .gx-line-scroll { overflow: auto !important; max-height: 75vh; cursor: grab; overscroll-behavior: contain; }
    .gx-line-scroll.is-dragging { cursor: grabbing; user-select: none; }
    .gx-line-table thead { position: sticky; top: 0; z-index: 3; }
    .gx-line-table tfoot td { position: sticky; bottom: 0; z-index: 2; background: #f8fafc; border-top: 1px solid #e2e8f0; }
</style>
<script>
    (function () {
        document.querySelectorAll('.gx-line-scroll').forEach(function (box) {
            var down = false, x = 0, y = 0, left = 0, top = 0, moved = false;

            box.addEventListener('mousedown', function (e) {
                // Leave links, buttons and form fields alone.
                if (e.button !== 0 || e.target.closest('a, button, input, select, textarea, label')) { return; }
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
                box.scrollTop = top - dy;
                e.preventDefault();
            });
        });
    })();
</script>
