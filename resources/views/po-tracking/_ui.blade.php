{{-- Shared look of the PO Tracking screens, after the Production Overview: tiles, chips, rounded cards. --}}
@once
<style>
    .pt { padding-bottom: 1.5rem; }
    .pt > .app-hero-card + * { margin-top: 1rem; }
    .pt-steps { display: flex; border-top: 1px solid #e3e8f4; background: #f8fafc; border-radius: 0 0 14px 14px; overflow-x: auto; }
    .pt-step { flex: 1 0 auto; display: flex; align-items: center; justify-content: center; gap: 8px; padding: 11px 14px; font-size: 13px; font-weight: 600; color: #64748b; white-space: nowrap; } .pt-step + .pt-step { border-left: 1px solid #e3e8f4; }
    .pt-step span { display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; border-radius: 50%; background: #e2e8f0; color: #64748b; font-size: 12px; font-weight: 700; }
    .pt-step.done { color: #0b6b4a; } .pt-step.done span { background: #16a34a; color: #fff; } .pt-step.now { color: #1d4ed8; background: #eaf1ff; } .pt-step.now span { background: #1d4ed8; color: #fff; }
    .pt-facts { display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 12px 20px; margin: 0; padding: 16px; } .pt-facts dt { font-size: 12px; font-weight: 600; color: #5d6a89; } .pt-facts dd { margin: 1px 0 0; font-size: 14.5px; font-weight: 700; color: #0f1b4d; overflow-wrap: anywhere; }
    .pt-log { list-style: none; margin: 0; padding: 0 16px 14px; } .pt-log > li { position: relative; padding: 0 0 14px 22px; font-size: 13.5px; } .pt-log > li::before { content: ""; position: absolute; left: 3px; top: 6px; width: 9px; height: 9px; border-radius: 50%; background: #2563eb; } .pt-log > li:not(:last-child)::after { content: ""; position: absolute; left: 7px; top: 18px; bottom: -4px; width: 1px; background: #dbe3f1; } .pt-log > li:last-child { padding-bottom: 0; }
    .pt-card { background: #fff; border: 1px solid #e3e8f4; border-radius: 14px; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); margin-bottom: 1rem; }
    .pt-pad { padding: 14px 16px; }
    .pt-h { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; padding: 14px 16px 10px; font-size: 14.5px; font-weight: 700; color: #1b2b4f; }
    .pt-h > .end { margin-left: auto; display: flex; flex-wrap: wrap; gap: 6px; }
    .pt-pad > .pt-h { padding: 0 0 10px; }

    .pt-tiles { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 160px), 1fr)); gap: 12px; margin-bottom: 1rem; }
    .pt-tile { display: flex; align-items: center; gap: 12px; padding: 13px 16px; background: #fff; border: 1px solid #e3e8f4; border-radius: 14px; box-shadow: 0 1px 2px rgba(15, 23, 42, .04); color: inherit; text-decoration: none; transition: box-shadow .15s, transform .15s; }
    a.pt-tile:hover { box-shadow: 0 6px 18px rgba(15, 23, 42, .08); transform: translateY(-1px); }
    .pt-tile.active { border-color: #2563eb; box-shadow: 0 0 0 1px #2563eb; }
    .pt-ico { flex: none; display: inline-flex; align-items: center; justify-content: center; width: 40px; height: 40px; border-radius: 11px; font-size: 18px; background: #eef3ff; color: #1d4ed8; }
    .pt-ico.danger { background: #fdecec; color: #b42318; } .pt-ico.warning { background: #fff4dd; color: #8a5a00; } .pt-ico.success { background: #e8f6ee; color: #0b6b4a; } .pt-ico.muted { background: #f1f4f9; color: #64748b; }
    .pt-tile .l { font-size: 12.5px; font-weight: 600; color: #5d6a89; } .pt-tile .n { font-size: 23px; font-weight: 800; line-height: 1.15; color: #0f1b4d; letter-spacing: -.02em; } .pt-tile .n small { font-size: 12.5px; font-weight: 600; color: #64748b; letter-spacing: 0; }

    .pt-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .pt-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 13px; border-radius: 999px; background: #f1f4f9; color: #475569; font-size: 13px; font-weight: 600; text-decoration: none; white-space: nowrap; transition: background .15s, color .15s; }
    .pt-chip:hover { background: #e3eafc; color: #1d4ed8; }
    .pt-chip.active { background: #1d4ed8; color: #fff; } .pt-chip.done { background: #e8f6ee; color: #0b6b4a; }
    .pt-chip:focus-visible, .pt-tile:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
    .pt-chip b { font-weight: 700; opacity: .75; }
    .pt-filter { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; }
    .pt-filter .form-control, .pt-filter .form-select, .pt-filter .btn { height: 38px; min-height: 38px; font-size: 13.5px; border-radius: 9px; }
    .pt-filter .btn { display: inline-flex; align-items: center; font-weight: 600; }
    .pt-filter .grow { flex: 1 1 260px; } .pt-filter .form-select { flex: 0 1 170px; width: auto; }

    .pt-pill { display: inline-flex; align-items: center; gap: 6px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; white-space: nowrap; background: #f1f4f9; color: #475569; }
    .pt-pill::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
    .pt-pill.info { background: #e0f2fe; color: #075985; } .pt-pill.primary { background: #eaf1ff; color: #1d4ed8; } .pt-pill.success { background: #e8f6ee; color: #0b6b4a; } .pt-pill.danger { background: #fdecec; color: #b42318; } .pt-pill.warning { background: #fff4dd; color: #7a4d00; }
    .pt-sub { font-size: 12.5px; font-weight: 400; color: #5d6a89; } .pt-sub.late { color: #b42318; font-weight: 600; } .pt-sub.soon { color: #8a5a00; font-weight: 600; }

    .pt .table.gx-table tbody td { padding-top: 11px !important; padding-bottom: 11px !important; } .pt .table.gx-table td.text-end { font-variant-numeric: tabular-nums; }
    @media (max-width: 1450px) { .content .pt .table.gx-table thead th, .content .pt .table.gx-table tbody td, .content .pt .table.gx-table tfoot td { padding-left: 8px !important; padding-right: 8px !important; } .content .pt .table.gx-table tr > :is(th, td):first-child { padding-left: 14px !important; } .content .pt .table.gx-table tr > :is(th, td):last-child { padding-right: 14px !important; } }
    .pt .table.gx-table tbody tr:last-child td { border-bottom: 0 !important; }
    .pt .table.gx-table tfoot td { padding: 11px var(--gx-row-pad-x); border-top: 1px solid #e3e8f4; border-bottom: 0; font-size: var(--gx-td-fs); font-weight: 700; background: #f8fafc; }
    .pt-card > .table-responsive { border-radius: 14px; } .pt-h + .table-responsive { border-radius: 0 0 14px 14px; }
    .pt-acts { display: flex; justify-content: flex-end; gap: 6px; white-space: nowrap; } .pt-acts form { margin: 0; }
    .pt-acts .btn, .pt-file .btn { font-weight: 600; }
    .pt .btn-group > .btn { border-color: #cbd5e1; color: #475569; background: #fff; } .pt .btn-group > .btn:hover { background: #eef3ff; color: #1d4ed8; }
    .pt .btn-group > .btn:not(:first-child) { margin-left: -1px; border-top-left-radius: 0 !important; border-bottom-left-radius: 0 !important; } .pt .btn-group > .btn:not(:last-child) { border-top-right-radius: 0 !important; border-bottom-right-radius: 0 !important; }
    .pt-two { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 420px), 1fr)); gap: 1rem; } .pt-two > .pt-card { margin: 0; min-width: 0; }
    .pt-file { display: flex; align-items: flex-start; gap: 12px; min-width: 0; } td > .pt-file { min-width: 230px; } .pt-file .pt-ico { width: 36px; height: 36px; font-size: 16px; }
    .pt-empty { padding: 36px 16px; text-align: center; color: #5d6a89; } .pt-empty .pt-ico { width: 52px; height: 52px; font-size: 24px; margin-bottom: 10px; } .pt-empty strong { display: block; font-size: 15.5px; color: #0f1b4d; margin-bottom: 10px; }

    .pt-note { display: flex; align-items: flex-start; gap: 9px; padding: 10px 14px; margin-bottom: 1rem; border: 1px solid #cfe0ff; border-radius: 12px; background: #f3f7ff; color: #1e3a8a; font-size: 13.5px; }
    .pt-note.warning { border-color: #f3d28c; background: #fffaf0; color: #7a4d00; } .pt-note.muted { border-color: #e3e8f4; background: #f8fafc; color: #475569; }
    .pt-save { position: sticky; bottom: 0; z-index: 5; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; padding: 12px 16px; background: #fff; border: 1px solid #e3e8f4; border-radius: 14px; box-shadow: 0 -4px 18px rgba(15, 23, 42, .07); }
    /* The page area clips sideways; "clip" keeps that and still lets the save bar stick to the screen. */
    .content:has(.pt-form) { overflow-x: clip; }
    @media (max-width: 767.98px) { .pt-form .pt-save { position: static; } }

    .pt-upload { display: grid; grid-template-columns: minmax(180px, 260px) minmax(0, 1fr) auto; gap: 12px; align-items: center; margin: 0; }
    .pt-upload .form-select, .pt-upload .btn { height: 52px; border-radius: 11px; font-weight: 600; }
    .pt-drop { position: relative; display: flex; align-items: center; gap: 10px; height: 52px; margin: 0; padding: 0 16px; border: 1.5px dashed #b9c8e6; border-radius: 11px; background: #f8faff; color: #475569; font-weight: 600; font-size: 14px; cursor: pointer; transition: background .15s, border-color .15s; }
    .pt-drop i { font-size: 20px; color: #2563eb; } .pt-drop span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .pt-drop:hover, .pt-drop.over, .pt-drop:focus-within { border-color: #2563eb; background: #eef3ff; } .pt-drop.has { border-style: solid; border-color: #16a34a; background: #f0faf4; color: #0b6b4a; }
    .pt-drop input { position: absolute; inset: 0; opacity: 0; cursor: pointer; }
    @media (max-width: 767.98px) { .pt-upload { grid-template-columns: 1fr; } }
</style>
@endonce
