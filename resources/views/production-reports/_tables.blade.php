{{-- Shared tables of the Production Reports pages (Day Details, Sewing, DHU, Shipment): look, status buttons, search box and row click. They do not use Bootstrap's .table class, because the global table style there overrides the status colours. --}}
<style>
    .mx-tone.info { --c:#1f5fa8; --t:#1b4a83; --s:#e6effa; } .mx-tone.dark { --c:#475569; --t:#334155; --s:#e6eaf1; }
    .dy-of { font-size:14px; font-weight:500; color:#5d6a89; letter-spacing:0; }
    .dy-split { display:flex; gap:3px; height:8px; margin:7px 0 6px; } .dy-split i { background:var(--c); border-radius:9px; }
    a.dy-link { text-decoration:none; color:inherit; } a.dy-link:hover { border-color:#9db7ea; } a.dy-link:focus-visible { outline:2px solid #2563eb; outline-offset:2px; }
    .dy-panel { padding:0; overflow:hidden; } .dy-pad { padding:13px 18px; margin:0; } .dy-foot { border-top:1px solid #e8edf6; padding-block:10px; }
    .dy-seg { display:flex; flex-wrap:wrap; gap:4px; background:#f1f4fa; border-radius:10px; padding:3px; }
    .dy-seg button, .dy-seg a { border:0; background:none; border-radius:8px; padding:6px 12px; font-size:13px; font-weight:600; color:#4b5778; display:inline-flex; align-items:center; gap:6px; } .dy-seg a { text-decoration:none; } .dy-seg button b { color:#0f1b4d; } .dy-seg button i { width:8px; height:8px; border-radius:50%; background:var(--c); }
    .dy-seg button[aria-pressed="true"], .dy-seg a[aria-current] { background:#fff; color:#0f1b4d; box-shadow:0 1px 3px rgba(15,27,77,.16); } .dy-seg button:focus-visible { outline:2px solid #2563eb; }
    .dy-tabs { display:inline-flex; } .dy-tabs a { padding:8px 16px; }
    .dy-scroll { overflow:auto; max-height:min(68vh, 640px); position:relative; } .dy-scroll-x { overflow-x:auto; }
    .dy-t { width:100%; border-collapse:separate; border-spacing:0; font-size:13px; color:#1b2b4f; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .dy-t th, .dy-t td { padding:8px 12px; text-align:right; border-bottom:1px solid #eef1f7; } .dy-t tbody td, .dy-t tbody th { background:#fff; }
    .dy-t thead th { font-size:12px; font-weight:600; color:#4b5778; background:#f6f8fc; border-bottom:1px solid #e3e8f4; }
    .dy-t .dy-l, .dy-t .dy-first { text-align:left; } .dy-t .dy-c { text-align:center; } .dy-t .dy-s { border-left:1px solid #e8edf6; }
    .dy-t .dy-first { padding-left:18px; font-weight:600; position:sticky; left:0; z-index:1; } .dy-t tr > :last-child { padding-right:18px; }
    .dy-t .dy-m { color:#5d6a89; } .dy-t .dy-b { font-weight:700; color:#0f1b4d; }
    .dy-days th, .dy-days td { padding-inline:9px; } .dy-days .dy-bar > span { width:58px; }
    .dy-days thead th { position:sticky; top:30px; z-index:2; } .dy-days .dy-g th { top:0; height:30px; padding-block:5px; text-align:left; color:#0f1b4d; } .dy-days thead .dy-first { z-index:3; vertical-align:bottom; padding-bottom:8px; }
    .dy-days tbody tr { cursor:pointer; } 
    .dy-t tbody tr:hover > * { background:#f5f8fe; } .dy-days tbody tr.on > * { background:#e9f0fe; } .dy-days tbody tr.on > .dy-first { box-shadow:inset 4px 0 0 #2563eb; }
    .dy-t tfoot th, .dy-t tfoot td { background:#f1f4fa; font-weight:700; color:#0f1b4d; border-bottom:0; border-top:1px solid #d5ddec; } .dy-t tfoot .mx-neg { color:#b42318; } .dy-t tfoot .mx-pos { color:#0b6b4a; }
    .dy-days tfoot th, .dy-days tfoot td { position:sticky; bottom:0; z-index:2; } .dy-days tfoot .dy-first { z-index:3; }
    .dy-one thead th { position:sticky; top:0; z-index:2; } .dy-one thead .dy-first { z-index:3; } .dy-one tfoot th, .dy-one tfoot td { position:sticky; bottom:0; z-index:2; } .dy-one tfoot .dy-first { z-index:3; }
    .dy-t a { color:#1d4ed8; text-decoration:none; } .dy-t a:hover { text-decoration:underline; } .dy-find { max-width:260px; height:36px; font-size:13px; border-radius:9px; }
    .dy-ink.success { color:#0b6b4a; } .dy-ink.warning { color:#8a5a00; font-weight:600; } .dy-ink.danger { color:#b42318; font-weight:600; }
    .dy-chip { display:inline-block; min-width:58px; text-align:center; padding:2px 8px; border-radius:7px; font-weight:600; color:var(--t); background:var(--s); } .dy-chip.lg { font-size:15px; font-weight:700; padding:5px 11px; }
    .dy-bar { display:inline-flex; align-items:center; gap:9px; } .dy-bar > span { width:72px; height:7px; border-radius:9px; background:#e3e9f4; overflow:hidden; } .dy-bar i { display:block; height:100%; border-radius:9px; background:var(--c); } .dy-bar b { color:var(--t); }
    .dy-t .dy-empty { text-align:center; padding:26px; color:#5d6a89; cursor:default; }
    .dy-day { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:8px 16px; margin:22px 0 12px; scroll-margin-top:84px; } .dy-day h2 { font-size:19px; font-weight:700; color:#0f1b4d; margin:0; }
    .dy-tiles { display:grid; grid-template-columns:repeat(auto-fit, minmax(150px, 1fr)); gap:10px; }
    .dy-tile { background:#fff; border:1px solid #e8edf6; border-radius:13px; padding:11px 14px; } .dy-tile span { display:flex; align-items:center; gap:7px; font-size:13px; color:#4b5778; } .dy-tile i { width:8px; height:8px; border-radius:50%; background:var(--c); }
    .dy-tile b { display:block; font-size:20px; color:#0f1b4d; line-height:1.3; font-variant-numeric:tabular-nums; } .dy-tile small { font-size:12.5px; color:#5d6a89; }
</style>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('[data-dy-panel]').forEach(function (panel) {
            const box = panel.querySelector('.dy-scroll');
            const rows = panel.querySelectorAll('tbody tr[data-tone]');
            const buttons = panel.querySelectorAll('[data-dy-show]');
            const find = panel.querySelector('[data-dy-find]');
            const none = panel.querySelector('.dy-none');
            let tone = '';

            // Bring the open row into view inside the table, without moving the page.
            const on = box ? box.querySelector('tr.on') : null;
            if (on) box.scrollTop = on.offsetTop - box.clientHeight / 2;

            function show() {
                const text = find ? find.value.trim().toLowerCase() : '';
                let shown = 0;
                rows.forEach(function (r) {
                    r.hidden = (tone !== '' && r.dataset.tone !== tone) || (text !== '' && ! r.textContent.toLowerCase().includes(text));
                    shown += r.hidden ? 0 : 1;
                });
                if (none) none.hidden = shown > 0;
            }
            buttons.forEach(function (b) {
                b.addEventListener('click', function () {
                    tone = b.dataset.dyShow;
                    buttons.forEach(function (x) { x.setAttribute('aria-pressed', x === b ? 'true' : 'false'); });
                    show();
                });
            });
            if (find) find.addEventListener('input', show);

            // The whole row opens its page; the link in it stays a normal link. Selecting text does not.
            panel.addEventListener('click', function (e) {
                const row = e.target.closest('tr[data-href]');
                if (row && ! e.target.closest('a') && ! String(getSelection())) location.href = row.dataset.href;
            });
        });
    });
</script>
