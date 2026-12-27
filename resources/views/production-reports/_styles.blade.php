<style>
    .prd-card { border:1px solid #e3e8f4; border-radius:12px; background:#fff; padding:14px 16px; height:100%; }
    .prd-card .l { font-size:12px; color:#5d6a89; text-transform:uppercase; letter-spacing:.04em; }
    .prd-card .n { font-size:24px; font-weight:700; color:#0f1b4d; line-height:1.15; }
    .prd-card .s { font-size:12.5px; color:#4b5778; }
    .prd-neg { color:#b42318; font-weight:600; } .prd-pos { color:#0b6b4a; font-weight:600; }
    table.prd-t th { font-size:12px; text-transform:uppercase; letter-spacing:.03em; color:#4b5778; white-space:nowrap; }
    table.prd-t td { font-variant-numeric:tabular-nums; }
    .prd-hbar { height:10px; border-radius:5px; background:#e8edf7; overflow:hidden; } .prd-hbar i { display:block; height:100%; background:#1f4e79; }
</style>
<style>
    .ov-banner { border:1px solid #dbe4f3; border-radius:14px; background:linear-gradient(180deg,#fff,#f5f8fe); padding:14px 18px; }
    .ov-chip { display:inline-flex; gap:6px; align-items:center; font-size:12px; padding:3px 10px; border-radius:999px; background:#eef3fb; color:#34456b; border:1px solid #dbe4f3; white-space:nowrap; }
    .ov-chip.warn { background:#fff4dd; color:#7a4d00; border-color:#f3d28c; }
    .ov-sentence { border-left:4px solid #1f4e79; background:#f1f6fd; border-radius:8px; padding:10px 14px; font-size:14px; color:#1b2b4f; }
    .ov-card { position:relative; border:1px solid #e3e8f4; border-radius:14px; background:#fff; padding:15px 16px 13px; height:100%; overflow:hidden; --c:#94a3b8; --t:#475569; }
    .ov-card::before { content:""; position:absolute; left:0; top:0; right:0; height:5px; background:var(--c); }
    .ov-card.success { --c:#16a34a; --t:#0b6b4a; } .ov-card.warning { --c:#f59e0b; --t:#8a5a00; } .ov-card.danger { --c:#dc2626; --t:#b42318; } .ov-card.dark { --c:#475569; --t:#334155; }
    .ov-card .t { font-size:13px; font-weight:700; color:#1b2b4f; display:flex; justify-content:space-between; align-items:center; gap:8px; margin-bottom:4px; }
    .ov-card .big { font-size:30px; font-weight:800; color:#0f1b4d; line-height:1.1; font-variant-numeric:tabular-nums; }
    .ov-card .big.sm { font-size:26px; }
    .ov-card .of { font-size:13px; color:#5d6a89; font-weight:500; }
    .ov-card .pct { font-size:20px; font-weight:800; color:var(--t); }
    .ov-bar { height:8px; border-radius:5px; background:#e8edf7; overflow:hidden; margin:8px 0 6px; } .ov-bar i { display:block; height:100%; background:var(--c); border-radius:5px; }
    .ov-sub { font-size:12.5px; color:#4b5778; line-height:1.45; } .ov-sub b { color:#1b2b4f; }
    .ov-neg { color:#b42318; font-weight:700; } .ov-pos { color:#0b6b4a; font-weight:700; }
    .ov-tag { font-size:10.5px; font-weight:600; color:#5d6a89; background:#eef2f9; border-radius:999px; padding:1px 8px; }
    .ov-kv { display:grid; grid-template-columns:repeat(3,1fr); gap:6px; margin:10px 0 8px; } .ov-kv div { background:#f6f8fc; border-radius:8px; padding:6px 9px; } .ov-kv span { display:block; font-size:11px; color:#5d6a89; text-transform:uppercase; letter-spacing:.03em; } .ov-kv b { font-size:15px; color:#0f1b4d; font-variant-numeric:tabular-nums; }
    .ov-pill { display:inline-block; font-size:11.5px; font-weight:700; padding:2px 9px; border-radius:999px; color:#fff; background:var(--c,#64748b); }
    .ov-pill.success { --c:#16a34a; } .ov-pill.warning { --c:#d97706; } .ov-pill.danger { --c:#dc2626; } .ov-pill.dark { --c:#475569; } .ov-pill.secondary { --c:#94a3b8; }
    .prd-sticky th { position:sticky; top:0; background:#f4f7fc; z-index:1; }
</style>
