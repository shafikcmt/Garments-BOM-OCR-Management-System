{{-- Copy a table to Excel. Buttons carry data-copy-table="<table selector>" and data-heads="1" (with the
     heading row) or "0" (rows only, to append under an existing Excel). Cells are read as they are on screen,
     except that a cell may carry data-copy with the raw figure (no thousands commas) and inputs / selects give
     their value. Tabs and line breaks inside a cell are turned into spaces so the columns stay in line. --}}
<style>
    .acc-copy-msg { font-size: 12px; color: #15803d; font-weight: 700; }
</style>
<script>
(function () {
    function cellText(cell) {
        var field = cell.querySelector('input, select, textarea');
        var raw = cell.dataset.copy !== undefined ? cell.dataset.copy : (field ? field.value : cell.textContent);
        return String(raw === null || raw === undefined ? '' : raw).replace(/[\t\r\n]+/g, ' ').trim();
    }

    // A column marked class="no-copy" (the action buttons) is left out of the copy.
    function keep(cell) { return !cell.classList.contains('no-copy'); }

    function tableText(table, withHeads) {
        var lines = [];
        if (withHeads) {
            var head = table.querySelector('thead tr:last-child');
            if (head) lines.push(Array.prototype.filter.call(head.children, keep).map(function (th) { return th.textContent.replace(/\s+/g, ' ').trim(); }).join('\t'));
        }
        table.querySelectorAll('tbody tr').forEach(function (tr) {
            lines.push(Array.prototype.filter.call(tr.children, keep).map(cellText).join('\t'));
        });
        return { text: lines.join('\n'), rows: table.querySelectorAll('tbody tr').length };
    }

    function legacyCopy(text) {
        var area = document.createElement('textarea');
        area.value = text;
        area.setAttribute('readonly', '');
        area.style.cssText = 'position:fixed;top:0;left:-9999px;opacity:0;';
        document.body.appendChild(area);
        area.select();
        try { document.execCommand('copy'); } catch (e) { /* nothing more to try */ }
        document.body.removeChild(area);
    }

    function copyText(text) {
        // The site is often served over plain http, where navigator.clipboard does not exist.
        if (window.isSecureContext && navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).catch(function () { legacyCopy(text); });
        } else {
            legacyCopy(text);
        }
    }

    document.addEventListener('click', function (event) {
        var btn = event.target.closest('[data-copy-table]');
        if (!btn) return;
        var table = document.querySelector(btn.dataset.copyTable);
        if (!table) return;
        var out = tableText(table, btn.dataset.heads === '1');
        copyText(out.text);
        var msg = document.querySelector('[data-copy-msg]');
        if (msg) {
            msg.textContent = 'Copied ' + out.rows + ' row' + (out.rows === 1 ? '' : 's') + '. Paste into Excel with Ctrl+V.';
            clearTimeout(msg._t);
            msg._t = setTimeout(function () { msg.textContent = ''; }, 6000);
        }
    });
})();
</script>
