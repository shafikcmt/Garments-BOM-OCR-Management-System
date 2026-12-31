{{-- Shared look of the Overview and Machine Efficiency pages, and the hover box of their charts. --}}
<style>
    .mx-date { display:inline-flex; align-items:center; gap:6px; font-weight:700; color:#0f1b4d; margin-right:10px; } .mx-date i { color:#2563eb; }
    .mx-meta { color:#5d6a89; margin-right:8px; }
    .mx-flag { display:inline-block; font-size:12px; font-weight:600; padding:1px 9px; border-radius:999px; background:#fff4dd; color:#7a4d00; border:1px solid #f3d28c; margin-right:4px; }
    .mx-tone { --c:#94a3b8; --t:#475569; --s:#f1f4f9; }
    .mx-tone.success { --c:#16a34a; --t:#0b6b4a; --s:#e8f6ee; } .mx-tone.warning { --c:#f59e0b; --t:#8a5a00; --s:#fff4dd; } .mx-tone.danger { --c:#dc2626; --t:#b42318; --s:#fdecec; }
    .mx-dot { display:inline-block; width:9px; height:9px; border-radius:50%; background:var(--c); margin-right:6px; }
    .mx-card { border-radius:16px; background:#fff; padding:16px 18px; height:100%; border:1px solid #e8edf6; box-shadow:0 1px 2px rgba(15,27,77,.05), 0 6px 18px rgba(15,27,77,.04); }
    .mx-hd { display:flex; flex-wrap:wrap; justify-content:space-between; align-items:center; gap:4px 12px; margin-bottom:10px; } .mx-hd h2 { font-size:15px; font-weight:700; color:#0f1b4d; margin:0; }
    .mx-tile { padding:15px 14px; } .mx-tile .mx-hd { flex-wrap:nowrap; gap:4px; } .mx-tile .mx-lb { gap:6px; font-size:13px; } .mx-tile .mx-pill { font-size:11.5px; padding:2px 7px; }
    .mx-sub { color:#5d6a89; font-size:13px; } .mx-say { margin:-6px 0 10px; font-size:13.5px; color:#34456b; }
    .mx-lb { display:flex; align-items:center; gap:8px; font-weight:700; color:#334155; font-size:13.5px; } .mx-lb i { color:var(--t); font-size:16px; }
    .mx-pill { font-size:12px; font-weight:700; padding:2px 9px; border-radius:999px; color:var(--t); background:var(--s); white-space:nowrap; }
    .mx-kv { display:flex; justify-content:space-between; align-items:center; gap:8px; }
    .mx-v { font-size:24px; font-weight:800; color:#0f1b4d; line-height:1.15; letter-spacing:-.02em; font-variant-numeric:tabular-nums; }
    .mx-v-sm { font-size:20px; min-height:30px; display:flex; align-items:center; }
    .mx-neg { color:#b42318; font-weight:600; } .mx-pos { color:#0b6b4a; font-weight:600; }
    .mx-person { display:flex; align-items:center; gap:10px; margin-bottom:10px; font-size:14px; line-height:1.3; } .mx-person b { font-size:16px; color:#0f1b4d; } .mx-av { flex:none; width:40px; height:40px; border-radius:50%; display:grid; place-items:center; background:#0f1b4d; color:#fff; font-weight:700; font-size:17px; } .mx-chip { font-size:12.5px; font-weight:700; padding:3px 9px; border-radius:8px; background:#eaf0fb; color:#1f4fa3; white-space:nowrap; }
    .mx-card.mx-head { background:#f5f8ff; border-color:#d5e0f5; } .mx-head .mx-av { background:#1f5fa8; } .mx-head .mx-track { background:#dde6f5; }
    .mx-facts { display:flex; justify-content:space-between; gap:8px; margin-top:10px; padding-top:9px; border-top:1px solid #eef1f7; font-size:12.5px; color:#5d6a89; } .mx-facts b { display:block; font-size:15px; color:#0f1b4d; } .mx-facts b.mx-tone { color:var(--t); }
    .mx-bl { margin-top:8px; font-size:13px; line-height:1.3; } .mx-bl b { font-size:18px; color:#0f1b4d; } .mx-bl.second b { font-size:16px; }
    .mx-track { position:relative; height:8px; border-radius:9px; background:#e8edf7; margin-top:5px; } .mx-track i { display:block; height:100%; border-radius:9px; } .mx-track u { position:absolute; top:-3px; bottom:-3px; width:2px; background:#0f1b4d; } .mx-track.lg { height:12px; margin:6px 0; }
    .mx-item { padding:9px 0; border-bottom:1px solid #eef1f7; font-size:13.5px; } .mx-item:last-child { border:0; }
    .mx-leg { display:flex; flex-wrap:wrap; gap:4px 14px; font-size:13px; color:#4b5778; } .mx-leg i, .mx-sq { display:inline-block; width:10px; height:10px; border-radius:3px; margin-right:6px; }
    .mx-plot { overflow-x:auto; } .mx-plot svg { display:block; min-width:400px; height:auto; } .mx-plot svg .pc-hit { pointer-events:all; } .mx-plot svg .pc-hit:hover { fill:rgba(31,95,168,.09); }
    .mx-donut { display:flex; flex-wrap:wrap; gap:18px; align-items:center; } .mx-donut > svg { margin:auto; flex:none; } .mx-donut > div { flex:1 1 220px; }
    .mx-list { list-style:none; margin:0; padding:0; font-size:13.5px; } .mx-list li { display:flex; gap:9px; padding:7px 0; border-bottom:1px solid #eef1f7; } .mx-list li > i { width:8px; height:8px; border-radius:50%; background:#f59e0b; margin-top:7px; flex:none; } .mx-list li.danger > i { background:#dc2626; }
    table.mx-t { width:100%; font-size:13px; font-variant-numeric:tabular-nums; } table.mx-t th { font-size:12px; font-weight:600; color:#5d6a89; padding:6px 8px; border-bottom:1px solid #e3e8f4; white-space:nowrap; } table.mx-t td { padding:7px 8px; border-bottom:1px solid #f0f3f9; } table.mx-t tr:last-child td { border-bottom:0; }
    .mx-more { margin-top:10px; font-size:13px; } .mx-more summary { cursor:pointer; color:#1d4ed8; font-weight:600; padding:6px 0; }
    .mx-heat { border-collapse:separate; border-spacing:3px; width:100%; min-width:900px; font-size:13px; font-variant-numeric:tabular-nums; } .mx-heat th, .mx-heat td { padding:5px 2px; text-align:center; border-radius:6px; } .mx-heat th { font-size:12px; font-weight:600; color:#5d6a89; } .mx-heat .n { text-align:left; font-weight:600; white-space:nowrap; padding-right:8px; color:#1b2b4f; } .mx-heat .z { background:#fdecec; color:#b42318; font-weight:700; }
    #mxTip { position:fixed; z-index:1080; background:#0f1b4d; color:#fff; padding:7px 11px; border-radius:9px; font-size:13px; pointer-events:none; white-space:pre-line; max-width:270px; }
</style>
<div id="mxTip" hidden></div>
<script>
    (function () {
        const box = document.getElementById('mxTip');
        document.addEventListener('pointermove', function (e) {
            const el = e.target.closest ? e.target.closest('[data-tip]') : null;
            box.hidden = ! el;
            if (! el) return;
            box.textContent = el.dataset.tip;
            box.style.left = Math.min(e.clientX + 12, innerWidth - box.offsetWidth - 8) + 'px';
            box.style.top = Math.min(e.clientY + 14, innerHeight - box.offsetHeight - 8) + 'px';
        });
    })();
</script>
