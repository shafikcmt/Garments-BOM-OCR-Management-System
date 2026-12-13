{{-- Shared look of the Merchandising and Supply Chain dashboards (KPI tiles, chips, charts, lists). --}}
<style>
    .md-dash { --md-primary:var(--gx-secondary,#2563eb); --md-info:var(--gx-info,#0284c7); --md-warning:var(--gx-warning,#d97706); --md-purple:#7c3aed; --md-danger:var(--gx-danger,#dc2626); --md-success:var(--gx-accent,#16a34a); }
    /* KPI tile: label row (icon at the far end), then the figure, then one line of context. */
    .md-kpi {
        display:flex; flex-direction:column; gap:.2rem; padding:.85rem 1rem; border-radius:12px;
        background:var(--gx-card,#fff); border:1px solid var(--gx-border,#e2e8f0);
        box-shadow:0 1px 2px rgba(15,23,42,.04); text-decoration:none; color:inherit; position:relative;
        transition:border-color var(--gx-transition,.15s ease), box-shadow var(--gx-transition,.15s ease);
    }
    a.md-kpi:hover { border-color:var(--md-tone); box-shadow:0 4px 14px rgba(15,23,42,.07); color:inherit; }
    .md-kpi--primary { --md-tone:var(--md-primary); } .md-kpi--info { --md-tone:var(--md-info); }
    .md-kpi--warning { --md-tone:var(--md-warning); } .md-kpi--purple { --md-tone:var(--md-purple); }
    .md-kpi--danger { --md-tone:var(--md-danger); } .md-kpi--success { --md-tone:var(--md-success); }
    .md-kpi-head { display:flex; flex-direction:row-reverse; justify-content:space-between; align-items:flex-start; gap:.5rem; }
    .md-kpi-icon {
        flex:0 0 30px; width:30px; height:30px; border-radius:9px; display:inline-flex; align-items:center; justify-content:center;
        color:var(--md-tone); background:color-mix(in srgb, var(--md-tone) 12%, transparent); font-size:.95rem;
    }
    .md-kpi-label { font-size:var(--gx-meta-fs,11.5px); font-weight:700; color:var(--gx-th-color,#64748b); text-transform:uppercase; letter-spacing:.04em; line-height:1.3; padding-top:2px; }
    .md-kpi-value { font-size:1.65rem; font-weight:700; line-height:1.15; color:var(--gx-text,#172033); font-variant-numeric:tabular-nums; }
    .md-kpi-sub { font-size:12px; line-height:1.35; color:var(--gx-text-muted,#64748b); }

    .md-chip {
        display:flex; align-items:center; gap:.5rem; padding:.55rem .8rem; border-radius:10px; text-decoration:none;
        background:var(--gx-card,#fff); border:1px solid var(--gx-border,#e2e8f0); color:var(--gx-text-muted,#64748b); height:100%;
        transition:border-color var(--gx-transition,.15s ease);
    }
    .md-chip i { color:var(--md-tone); font-size:1rem; }
    .md-chip-value { font-weight:700; font-size:1.05rem; color:var(--gx-text,#172033); font-variant-numeric:tabular-nums; }
    .md-chip-label { font-size:12.5px; line-height:1.2; }
    .md-chip.is-hot { background:color-mix(in srgb, var(--md-tone) 7%, #fff); border-color:color-mix(in srgb, var(--md-tone) 35%, transparent); }
    a.md-chip:hover { border-color:var(--md-tone); }
    .md-chip--danger { --md-tone:var(--md-danger); } .md-chip--warning { --md-tone:var(--md-warning); }
    .md-chip--purple { --md-tone:var(--md-purple); } .md-chip--info { --md-tone:var(--md-info); } .md-chip--primary { --md-tone:var(--md-primary); }

    .md-chart { position:relative; }
    .md-chart--pipeline { height:240px; }
    .md-chart--doughnut { height:300px; }
    .md-chart--bars { height:260px; }
    .md-doughnut-center { position:absolute; left:0; right:0; top:38%; text-align:center; pointer-events:none; }
    .md-doughnut-value { font-size:1.4rem; font-weight:700; color:var(--bs-emphasis-color, #0f172a); }
    .md-doughnut-label { font-size:.75rem; color:var(--bs-secondary-color, #64748b); }
    .md-progress-row { display:grid; grid-template-columns:repeat(3, 1fr); gap:1rem; margin-top:1rem; }
    .md-bar--primary { background:var(--md-primary); } .md-bar--purple { background:var(--md-purple); } .md-bar--success { background:var(--md-success); }

    /* The app's tables keep a 760px minimum for wide lists; this one sits in a half-width card. */
    .md-dash .md-table { min-width: 0 !important; }

    .md-attention li { display:flex; justify-content:space-between; align-items:center; gap:.75rem; padding:.6rem 1rem; border-bottom:1px solid var(--gx-row-line,#eef2f7); font-size:13px; }
    .md-attention li:last-child { border-bottom:0; }
    .md-dash .badge { font-size:11.5px; font-weight:700; padding:.3em .6em; }
    .md-empty { display:flex; flex-direction:column; align-items:center; gap:.4rem; padding:2.5rem 1rem; color:var(--bs-secondary-color, #64748b); font-size:.9rem; }
    .md-empty i { font-size:1.6rem; }
    @media (max-width: 575.98px) { .md-progress-row { grid-template-columns:1fr; } }
</style>
