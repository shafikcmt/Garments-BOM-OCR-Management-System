@php
    $items = $bookingData['items'] ?? [];
    $notes = $bookingData['notes'] ?? [];
    $qtyNumber = function ($value) { return (float) str_replace([',', ' '], '', (string) ($value ?? 0)); };
    $fmt = \App\Support\BookingFormat::forBooking($bookingData ?? []);
    $colW = $fmt->columnWidths((array) ($items ?? []));
    $subTotals = \App\Support\BookingFormat::colourSubtotals((array) ($items ?? []));
    $lineTotalQty = function ($item) use ($qtyNumber) { return $qtyNumber($item['booking_qty'] ?? 0) + $qtyNumber($item['pp_qty'] ?? 0); };
    $totalQty = collect($items)->sum(fn ($item) => $lineTotalQty($item));
    $previewMode = $previewMode ?? false;
    $regenerateMode = $regenerateMode ?? false;
    $adminEditMode = $adminEditMode ?? false;
    $batchMode = $batchMode ?? false;
    $batchRowIds = $batchRowIds ?? [];
    $selectedOrderCount = $selectedOrderCount ?? null;
    $editPanelOpen = $editPanelOpen ?? false;
    $generateUrl = $generateUrl ?? null;
    $poNo = $bookingData['po_number'] ?? ($bookingPo->po_no ?? '');
    $revisionNo = max(0, (int) ($bookingData['revision_no'] ?? 0));
    $revisionLabel = $revisionNo > 0 ? 'R-' . $revisionNo : '';
    $instructionOptions = $instructionOptions ?? collect();
    $deliveryDestinationOptions = $deliveryDestinationOptions ?? collect();
    $bookingRoutePrefix = $bookingRoutePrefix ?? 'supply_chain.bookings';
    $canControlPo = $canControlPo ?? (auth()->user()?->hasRole('admin') ?? false);
    $canEditThisPreview = $previewMode && $generateUrl && (! $regenerateMode || $canControlPo);
    $deliveryDestinationName = trim((string) ($bookingData['delivery_destination_name'] ?? ''));
    $deliveryDestinationDetails = trim((string) ($bookingData['delivery_destination_details'] ?? ''));
    $hasDeliveryDestination = $deliveryDestinationName !== '' || $deliveryDestinationDetails !== '';
    // Destinations for this buyer, plus the ones open to every buyer.
    $destBuyerId = ($bookingPo->excelFile?->buyer_id ?? null) ?: \App\Models\Buyer::idForName($bookingData['buyer'] ?? null);
    // A place saved here belongs to this buyer; with no matching buyer it is open to all.
    $destBuyerName = $destBuyerId ? (\App\Models\Buyer::withTrashed()->whereKey($destBuyerId)->value('buyer_name') ?? '') : 'all buyers';
    $deliveryDestinationOptions = collect($deliveryDestinationOptions ?? [])->filter(
        fn ($d) => empty($d->buyer_id) || (int) $d->buyer_id === (int) $destBuyerId
            || (string) ($bookingData['delivery_destination_id'] ?? '') === (string) $d->id
    )->values();
    $billToOptions = $deliveryDestinationOptions->where('kind', 'bill_to')->values();
    // Show which saved Bill To the box holds now (textareas post CRLF line ends).
    $plainAddress = fn ($text) => trim(str_replace("\r\n", "\n", (string) $text));
    $currentBillTo = $plainAddress($bookingData['consignee'] ?? '');
    $selectedBillToId = $currentBillTo === '' ? null
        : ($billToOptions->sortBy(fn ($d) => $d->buyer_id ? 0 : 1)->first(fn ($d) => $plainAddress($d->details) === $currentBillTo)?->id);
    $deliveryDestinationOptions = $deliveryDestinationOptions->where('kind', '!=', 'bill_to')->values();
    $incotermOptions = \App\Models\SupplierOption::names('incoterm');
    $shipModeOptions = \App\Models\SupplierOption::names('ship_mode');
    $selectedIncoterm = trim((string) ($bookingData['incoterm'] ?? ''));
    $selectedShipMode = trim((string) ($bookingData['ship_mode'] ?? ''));
    $previewFormUid = uniqid('bookingPreviewEdit');
    // Admin switch (PO Generate Control): the user may type their own PO number in the PO number box.
    $manualPoEnabled = $canEditThisPreview && ! $regenerateMode && ! $adminEditMode
        && (int) \App\Models\AppSetting::get('booking_manual_po_enabled', 0) === 1;
    // In a preview with several lines, the user may take a line off this PO (it stays pending).
    $canRemoveLines = $canEditThisPreview && ! $regenerateMode && ! $adminEditMode && (count($items) > 1 || count($bookingData['source_lines'] ?? []) > 1);
    // Each line can open its source rows in the Work Sheet, to fix Materials Ordered there.
    $wsFileId = $bookingPo->excel_file_id ?? null;
    $showWsLinks = (bool) $wsFileId && \Illuminate\Support\Facades\Route::has('uploaded-files.show')
        && (auth()->user()?->hasAnyRole(['supply_chain', 'admin', 'management']) ?? false);
    $showActions = $canRemoveLines || $showWsLinks;
    $wsLinkFor = function ($item) use ($wsFileId, $bookingPo) {
        $ids = array_values(array_filter((array) ($item['row_ids'] ?? [$item['row_id'] ?? null])));
        if (! empty($ids)) {
            return route('uploaded-files.show', ['excelFile' => $wsFileId, 'row_ids' => implode(',', $ids)]);
        }
        if ($bookingPo->exists && filled($bookingPo->po_no)) {
            return route('uploaded-files.show', ['excelFile' => $wsFileId, 'search' => $bookingPo->po_no]);
        }

        return null;
    };
    $zeroSkipped = (int) ($bookingData['zero_qty_skipped'] ?? 0);
    $sourceChanges = collect($bookingData['source_change_log'] ?? []);
    $generationHistory = collect($bookingData['generation_history'] ?? [])->reverse()->values();
@endphp

<style>
    .booking-format-preview-box {
        --hapl-blue: #006C9D;
        --hapl-blue-dark: #004b70;
        --hapl-border: #94a3b8;

        /* THE SHEET'S RENDERED WIDTH, derived rather than measured.
         *
         * .bf-sheet is `width: 198mm` scaled by CSS `zoom` — and zoom scales
         * layout, so the sheet occupies exactly 198mm x zoom on screen. That is
         * computable in CSS, which is why the chrome panels that must line up
         * with the paper need no JS resize listener: they read the same
         * --booking-preview-zoom the sheet does, off a shared ancestor
         * (#bookingPreviewContent, where the zoom buttons set it), so they
         * re-sync on their own the moment the zoom changes.
         *
         * Had the sheet used `transform: scale()` this would not work — a
         * transform paints at a different size than it lays out at, so the
         * rendered width could only be read back from the DOM.
         *
         * The 1.35 fallback matches the sheet's own default, which keeps the
         * Generated PO and Admin screens correct: they render this partial with
         * no zoom control, so the variable is never set there.
         */
        --po-sheet-rendered-width: calc(198mm * var(--booking-preview-zoom, 1.35));

        background: linear-gradient(180deg, #eef6fb 0%, #ffffff 100%);
        padding: 8px;
        border-radius: 12px;
        overflow: visible;
    }
    .booking-format-preview-box .bf-sheet {
        width: 198mm;
        /* DEFAULT 1.35, not 1. The sheet is a true-to-paper A4 rendering — 198mm
           wide with 7px body text — so at 1 it is the size the text would be on
           paper, which nobody can read on a screen. Users were reaching for the
           Zoom In button and stopping at 140% every single time, so that is now
           where it starts. Nothing about the design changes; only the scale it
           is first painted at. The zoom control still overrides this, and the
           print/PDF output never reads this variable at all. */
        zoom: var(--booking-preview-zoom, 1.35);
        max-width: 100%;
        min-height: 285mm;
        margin: 0 auto;
        background: #ffffff;
        border: 1px solid #d1d5db;
        box-shadow: 0 20px 55px rgba(15, 23, 42, .16);
        color: #111827;
        font-family: Arial, Helvetica, sans-serif;
        font-size: 7.2px;
        line-height: 1.2;
        overflow: hidden;
    }
    .booking-format-preview-box .bf-pad { padding: 0; }
    .booking-format-preview-box table { width: 100%; border-collapse: collapse; table-layout: fixed; }
    .booking-format-preview-box .bf-top-table { margin-bottom: 3mm; border-bottom: 1.4px solid var(--hapl-blue); }
    .booking-format-preview-box .bf-top-table td { border: 0; padding: 2.6mm 1.5mm 3mm; vertical-align: middle; }
    .booking-format-preview-box .bf-logo { width: 34mm; height: auto; display: block; }
    .booking-format-preview-box .bf-company-title {
        margin: 0;
        color: var(--hapl-blue-dark);
        font-size: 13.5px;
        line-height: 1.05;
        letter-spacing: 1.1px;
        font-weight: 900;
        text-transform: uppercase;
    }
    .booking-format-preview-box .bf-company-small { margin: 1.2px 0 0; color: #0f172a; font-size: 6.5px; line-height: 1.18; }
    .booking-format-preview-box .bf-badge {
        border: 1.5px solid var(--hapl-blue);
        border-radius: 7px;
        color: var(--hapl-blue);
        font-size: 10.5px;
        letter-spacing: .6px;
        font-weight: 900;
        text-align: center;
        padding: 4mm 2mm;
        text-transform: uppercase;
    }
    .booking-format-preview-box .bf-sub-title {
        margin: 0 0 1.5mm;
        color: #0f172a;
        font-size: 7px;
        font-weight: 800;
        text-align: center;
    }
    .booking-format-preview-box .bf-info-table { border: 1px solid var(--hapl-border); margin-bottom: 2mm; }
    .booking-format-preview-box .bf-info-table th,
    .booking-format-preview-box .bf-info-table td {
        border: 1px solid #d4dce7;
        padding: 1mm 1.1mm;
        height: 4.8mm;
        vertical-align: middle;
        overflow-wrap: anywhere;
    }
    .booking-format-preview-box .bf-info-table th {
        width: 20mm;
        background: #e0f2fe;
        color: var(--hapl-blue-dark);
        font-size: 7px;
        font-weight: 900;
        text-align: left;
        text-transform: uppercase;
    }
    .booking-format-preview-box .bf-info-table td { font-size: 7px; }
    /* The Required Ex-mill row only. The table is table-layout:fixed, so the
       label column is locked to the 20mm set by the first row and "REQUIRED
       EX-MILL" broke across two lines inside it. nowrap plus a slightly tighter
       size and tracking fits it on one line without touching the column width,
       which every other row depends on. */
    .booking-format-preview-box .bf-info-table th.bf-info-tight {
        white-space: nowrap;
        font-size: 6px;
        letter-spacing: -.01em;
    }
    /* The left half of the REQUIRED EX-MILL row. Fifteen fields in a
       two-per-row table always leave one half-cell empty, so this cannot be
       removed — REQUIRED EX-MILL lives in the other half of this very row.
       What it can stop doing is looking like a cell: without its top and
       bottom edges it reads as continuous space between the ATTN row and the
       E-MAIL row, rather than an empty box someone forgot to fill. The right
       edge stays, so REQUIRED EX-MILL keeps its own left border. */
    .booking-format-preview-box .bf-info-table td.bf-info-blank {
        background: #fff;
        border-top: 0;
        border-bottom: 0;
        border-left: 0;
    }
    .booking-format-preview-box .bf-style-value { font-size: 8px; font-weight: 900; color: var(--hapl-blue-dark); letter-spacing: .2px; }
    .booking-format-preview-box .bf-revision-pill {
        display: inline-block;
        margin-left: 2mm;
        padding: .7mm 1.7mm;
        border-radius: 999px;
        background: #fff7ed;
        border: 1px solid #fdba74;
        color: #9a3412;
        font-weight: 900;
        font-size: 5.8px;
        line-height: 1;
        white-space: nowrap;
        text-transform: uppercase;
    }
    .booking-format-preview-box .bf-line-style { font-weight: 900; color: var(--hapl-blue-dark); }
    .booking-format-preview-box .bf-consignee-table { border: 1px solid var(--hapl-border); margin-bottom: 2mm; }
    .booking-format-preview-box .bf-consignee-table th,
    .booking-format-preview-box .bf-consignee-table td { border: 1px solid var(--hapl-border); padding: 1.4mm; vertical-align: middle; }
    .booking-format-preview-box .bf-consignee-table th {
        width: 32mm;
        background: var(--hapl-blue);
        color: #fff;
        font-size: 7px;
        line-height: 1.15;
        text-align: left;
    }
    .booking-format-preview-box .bf-consignee-table td { white-space: pre-line; font-size: 7px; font-weight: 700; }
    .booking-format-preview-box .bf-table { table-layout: fixed; width: 100%; max-width: 100%; }
    .booking-format-preview-box .bf-table th,
    .booking-format-preview-box .bf-table td {
        box-sizing: border-box;
        border: 1px solid #8aa2b8;
        padding: .75mm .45mm;
        vertical-align: top;
        overflow-wrap: anywhere;
        word-break: break-word;
    }
    .booking-format-preview-box .bf-table th {
        background: var(--hapl-blue);
        color: #fff;
        border-color: var(--hapl-blue-dark);
        font-size: 5.7px;
        line-height: 1.08;
        font-weight: 900;
        text-align: center;
    }
    .booking-format-preview-box .bf-table td { font-size: 5.8px; line-height: 1.12; }
    .booking-format-preview-box .text-right { text-align: right; }
    .booking-format-preview-box .text-center { text-align: center; }
    .booking-format-preview-box .bf-line-removed td { opacity: .45; text-decoration: line-through; }
    .booking-format-preview-box .bf-line-removed td.no-print { opacity: 1; text-decoration: none; }
    .booking-format-preview-box .bf-lines-panel { margin: 8px 0; border: 1px solid var(--po-line, #D7E3ED); border-radius: 12px; background: #fff; overflow: hidden; }
    .booking-format-preview-box .bf-lines-panel > summary { cursor: pointer; padding: 10px 14px; font-size: 13px; font-weight: 700; color: #004B70; background: #f2f9fd; list-style: none; }
    .booking-format-preview-box .bf-act-hl.is-on { background: #fff3b0; border-color: #e6c84a; color: #7a5a00; }
    .booking-format-preview-box .bf-hl td { background: #fff3b0 !important; }
    .booking-format-preview-box .bf-panel-line.bf-hl td { background: #fffbe0 !important; }
    .booking-format-preview-box .bf-lines-table th { z-index: 3; }
    .booking-format-preview-box .bf-draft-banner { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin: 6px 0; padding: 8px 12px; border-radius: 10px; background: #eefaf3; border: 1px solid #bfe8cf; color: #166534; font-size: 12.5px; font-weight: 600; }
    .booking-format-preview-box .bf-lines-toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; padding: 8px 14px; border-bottom: 1px solid #eef3f8; background: #fbfdff; }
    .booking-format-preview-box .bf-colour-chip, .booking-format-preview-box .bf-colour-clear { border: 1px solid #b8c7d9; background: #fff; border-radius: 999px; padding: 2px 10px; font-size: 12px; font-weight: 700; color: #234; cursor: pointer; }
    .booking-format-preview-box .bf-colour-chip b { background: #e8eef5; border-radius: 999px; padding: 0 6px; margin-left: 4px; }
    .booking-format-preview-box .bf-colour-chip.is-on { background: #0d6e9a; border-color: #0d6e9a; color: #fff; }
    .booking-format-preview-box .bf-colour-chip.is-on b { background: rgba(255,255,255,.25); }
    .booking-format-preview-box .bf-pick-all { display: inline-flex; align-items: center; gap: 6px; font-size: 12.5px; font-weight: 700; margin: 0; cursor: pointer; }
    .booking-format-preview-box .bf-open-selected[disabled] { opacity: .5; cursor: not-allowed; }
    .booking-format-preview-box .bf-lines-scroll { max-height: 280px; overflow: auto; }
    .booking-format-preview-box .bf-lines-table { width: 100%; font-size: 12.5px; border-collapse: collapse; }
    .booking-format-preview-box .bf-lines-table th { position: sticky; top: 0; background: #fff; padding: 7px 12px; font-size: 11px; text-transform: uppercase; letter-spacing: .05em; color: #5B7383; border-bottom: 1px solid var(--po-line, #D7E3ED); }
    .booking-format-preview-box .bf-lines-table td { padding: 7px 12px; border-bottom: 1px solid #eef3f8; vertical-align: middle; font-size: 12.5px; line-height: 1.3; }
    .booking-format-preview-box .bf-lines-table .bf-act-group { flex-direction: row; flex-wrap: wrap; }
    .booking-format-preview-box .bf-panel-line.bf-line-removed td:not(.no-print) { opacity: .45; text-decoration: line-through; }
    .booking-format-preview-box .bf-act-btn { padding: 5px 11px; font-size: 12px; }
    /* Line actions: two compact pills, never clipped, never icon-only. */
    .booking-format-preview-box .bf-action-cell { padding: 3px 4px !important; }
    .booking-format-preview-box .bf-act-group { display: flex; flex-direction: column; gap: 4px; align-items: stretch; }
    .booking-format-preview-box .bf-act-btn {
        display: inline-flex; align-items: center; justify-content: center; gap: 5px;
        padding: 4px 9px; border-radius: 999px; border: 1px solid var(--po-line, #D7E3ED);
        background: #fff; color: #334e5f; font-size: 10.5px; font-weight: 700; line-height: 1.2;
        white-space: nowrap; text-decoration: none; cursor: pointer; transition: background .15s, color .15s, border-color .15s;
    }
    .booking-format-preview-box .bf-act-btn i { font-size: 10px; }
    .booking-format-preview-box .bf-act-open { color: #006C9D; border-color: #bfe0f1; background: #f2f9fd; }
    .booking-format-preview-box .bf-act-open:hover { background: #006C9D; color: #fff; border-color: #006C9D; }
    .booking-format-preview-box .bf-act-remove:hover { background: #FEF2F2; color: #B91C1C; border-color: #FECACA; }
    .booking-format-preview-box .bf-line-removed .bf-act-remove { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
    .booking-format-preview-box .bf-grand-row td { background: #e0f2fe; color: #003f5f; font-weight: 900; }
    .booking-format-preview-box .bf-notes-box { border: 1px solid var(--hapl-border); margin-top: 2mm; }
    .booking-format-preview-box .bf-notes-box h3 {
        margin: 0;
        padding: 1.2mm 1.6mm;
        background: var(--hapl-blue);
        color: #fff;
        font-size: 8px;
        line-height: 1;
    }
    .booking-format-preview-box .bf-notes-box ol { margin: 1.5mm 3.5mm 2mm 5.5mm; padding: 0; }
    .booking-format-preview-box .bf-notes-box li { margin: 0 0 .7mm; font-size: 6.8px; }
    .booking-format-preview-box .bf-footer-note { margin-top: 2mm; font-size: 5.7px; color: #64748b; text-align: center; }
    .booking-format-preview-box .bf-action-bar {
        display: flex;
        justify-content: flex-end;
        gap: 8px;
        flex-wrap: wrap;
        margin-bottom: 12px;
    }
    .booking-format-preview-box .bf-batch-banner {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        flex-wrap: wrap;
        margin-bottom: 12px;
        padding: 10px 14px;
        border-radius: 12px;
        border: 1px solid #c7d2fe;
        background: linear-gradient(135deg, #eef2ff 0%, #faf5ff 100%);
        box-shadow: 0 8px 20px rgba(67, 56, 202, .08);
    }
    .booking-format-preview-box .bf-batch-count {
        display: inline-flex;
        align-items: center;
        font-size: 13px;
        font-weight: 900;
        color: #312e81;
    }
    .booking-format-preview-box .bf-batch-note {
        display: inline-flex;
        align-items: center;
        font-size: 12.5px;
        font-weight: 700;
        color: #4338ca;
    }
    .booking-format-preview-box .bf-action-footer {
        position: sticky;
        bottom: 0;
        z-index: 6;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        margin: 14px -8px -8px;
        padding: 12px 16px;
        background: rgba(255, 255, 255, .97);
        backdrop-filter: blur(8px);
        border-top: 1px solid #d7e1ec;
        border-radius: 0 0 12px 12px;
        box-shadow: 0 -12px 26px rgba(15, 23, 42, .09);
    }
    .booking-format-preview-box .bf-action-footer-help {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        color: #475569;
        font-size: 12.5px;
        font-weight: 600;
        line-height: 1.3;
    }
    .booking-format-preview-box .bf-action-footer-help i { color: var(--hapl-blue); font-size: 15px; flex: 0 0 auto; }
    .booking-format-preview-box .bf-action-footer-buttons { display: inline-flex; align-items: center; gap: 10px; flex-wrap: wrap; }
    .booking-format-preview-box .bf-btn-cancel {
        border: 1px solid #d6deea;
        background: #ffffff;
        color: #475569;
        font-weight: 700;
        border-radius: 11px;
        padding: 9px 18px;
        display: inline-flex;
        align-items: center;
    }
    .booking-format-preview-box .bf-btn-cancel:hover { background: #f1f5f9; color: #1e293b; border-color: #c3cfde; }
    .booking-format-preview-box .bf-btn-cancel:focus-visible { outline: 3px solid rgba(100, 116, 139, .3); outline-offset: 2px; }
    .booking-format-preview-box .bf-btn-generate {
        border: 0;
        border-radius: 11px;
        padding: 9px 22px;
        font-weight: 800;
        color: #ffffff;
        background: linear-gradient(135deg, #4f46e5, #312e81);
        box-shadow: 0 12px 24px rgba(79, 70, 229, .26);
        display: inline-flex;
        align-items: center;
        transition: transform .15s ease, filter .15s ease, box-shadow .15s ease;
    }
    .booking-format-preview-box .bf-btn-generate:hover { color: #fff; filter: brightness(1.06); transform: translateY(-1px); }
    .booking-format-preview-box .bf-btn-generate:focus-visible { outline: 3px solid rgba(79, 70, 229, .4); outline-offset: 2px; }
    .booking-format-preview-box .bf-btn-generate:disabled { opacity: .8; cursor: progress; transform: none; box-shadow: none; filter: none; }
    @media (max-width: 575px) {
        .booking-format-preview-box .bf-action-footer { flex-direction: column; align-items: stretch; text-align: center; }
        .booking-format-preview-box .bf-action-footer-help { justify-content: center; }
        .booking-format-preview-box .bf-action-footer-buttons { justify-content: stretch; }
        .booking-format-preview-box .bf-action-footer-buttons .btn { flex: 1; justify-content: center; }
    }
    /* THE EDIT PANEL — application chrome, not the printed sheet.
     *
     * It sits inside .booking-format-preview-box but is `no-print` and is never
     * part of the document the vendor receives. Everything below therefore uses
     * the module's shared tokens (--po-*), the same ones the filter card, KPI
     * cards and tables use, so the one screen a merchant actually types into
     * stops looking like a raw dev form bolted onto a polished module.
     *
     * NOTHING here touches .bf-* — the sheet's own styles are untouched.
     */
    .booking-format-preview-box .booking-preview-edit-panel {
        /* EXACTLY THE SHEET'S RENDERED WIDTH — see --po-sheet-rendered-width
         * above. Not 198mm (that ignores the zoom and left the panel narrower
         * than the document), and not 100% (that made it wider than the
         * document). Both edges now line up with the paper below it, at every
         * zoom level, with no JS.
         */
        width: var(--po-sheet-rendered-width);
        max-width: 100%;
        margin: 0 auto 12px;
        border: 1px solid var(--po-line, #D7E3ED);
        border-radius: var(--po-r-surface, 14px);
        background: var(--po-surface, #fff);
        padding: 18px;
        box-shadow: var(--po-shadow, 0 14px 34px rgba(11, 43, 60, .06));
    }
    /* Section heads carry the module's docket rail, so the panel reads as three
       groups — Vendor, Booking details, Instructions — instead of one flat run
       of fifteen fields. */
    .booking-format-preview-box .bp-section + .bp-section {
        margin-top: 18px;
        padding-top: 18px;
        border-top: 1px solid var(--po-line-soft, #EEF3F8);
    }
    .booking-format-preview-box .bp-section-head {
        position: relative;
        padding-left: 10px;
        margin-bottom: 12px;
        font-size: 10px;
        font-weight: 800;
        letter-spacing: .09em;
        text-transform: uppercase;
        color: var(--po-blue-deep, #004B70);
    }
    .booking-format-preview-box .bp-section-head::before {
        content: "";
        position: absolute;
        left: 0;
        top: 1px;
        bottom: 1px;
        width: 3px;
        border-radius: 2px;
        background: var(--po-blue, #006C9D);
    }
    /* Sub-cards for the two instruction columns, so each is a contained list
       rather than loose controls floating on the panel. */
    .booking-format-preview-box .bp-subcard {
        border: 1px solid var(--po-line, #D7E3ED);
        border-radius: var(--po-r-control, 10px);
        background: var(--po-paper, #F6F9FC);
        padding: 10px;
    }
    .booking-format-preview-box .bp-scroll { max-height: 232px; overflow-y: auto; }
    /* Suggested instructions: a real checkbox list. It replaces a
       <select multiple size="7"> whose options were clipped mid-word and which
       needed a "hold Ctrl/Cmd" instruction to operate. Same field name, so the
       POST is byte-identical. */
    .booking-format-preview-box .bp-check {
        display: flex;
        gap: 8px;
        align-items: flex-start;
        padding: 7px 8px;
        border-radius: 8px;
        cursor: pointer;
    }
    .booking-format-preview-box .bp-check + .bp-check { border-top: 1px solid var(--po-line-soft, #EEF3F8); }
    .booking-format-preview-box .bp-check:hover { background: var(--po-tint, #E0F2FE); }
    .booking-format-preview-box .bp-check input { margin-top: 2px; flex: 0 0 auto; }
    .booking-format-preview-box .bp-check span {
        font-size: 11.5px;
        line-height: 1.4;
        font-weight: 500;
        text-transform: none;
        letter-spacing: 0;
        color: var(--po-ink, #0B2B3C);
    }
    /* Current instructions: numbered rows. */
    .booking-format-preview-box .bp-note-index {
        flex: 0 0 auto;
        width: 20px;
        height: 20px;
        margin-top: 6px;
        border-radius: 999px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        background: var(--po-tint, #E0F2FE);
        color: var(--po-blue-deep, #004B70);
        font-size: 10px;
        font-weight: 900;
        font-variant-numeric: tabular-nums;
    }
    /* Remove is QUIET until you reach for it. Seven permanent red outline
       buttons down the panel made deletion the loudest thing on a screen whose
       job is editing text. */
    .booking-format-preview-box .bp-remove {
        flex: 0 0 auto;
        margin-top: 4px;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        padding: 5px 10px;
        border-radius: var(--po-r-pill, 999px);
        border: 1px solid var(--po-line, #D7E3ED);
        background: var(--po-surface, #fff);
        color: var(--po-muted, #5B7383);
        font-size: 11px;
        font-weight: 800;
        line-height: 1;
        white-space: nowrap;
    }
    .booking-format-preview-box .bp-remove:hover,
    .booking-format-preview-box .bp-remove:focus {
        border-color: var(--po-danger-border, #FECACA);
        background: var(--po-danger-bg, #FEF2F2);
        color: var(--po-danger, #B91C1C);
    }
    .booking-format-preview-box .booking-preview-edit-panel label {
        font-size: 10px;
        font-weight: 800;
        color: var(--po-muted, #5B7383);
        letter-spacing: .09em;
        text-transform: uppercase;
        margin-bottom: 5px;
    }
    /* 40px controls on the module radius — the same height and shape as every
       field in the filter card, instead of the 34px default this panel had. */
    .booking-format-preview-box .booking-preview-edit-panel .form-control,
    .booking-format-preview-box .booking-preview-edit-panel .form-select {
        min-height: 40px;
        border-radius: var(--po-r-control, 10px);
        border-color: var(--po-line, #D7E3ED);
        color: var(--po-ink, #0B2B3C);
        font-size: 12px;
        font-weight: 600;
    }
    .booking-format-preview-box .booking-preview-edit-panel textarea.form-control { min-height: 0; }
    .booking-format-preview-box .booking-preview-edit-panel .form-control:focus,
    .booking-format-preview-box .booking-preview-edit-panel .form-select:focus {
        border-color: var(--po-blue, #006C9D);
        box-shadow: 0 0 0 3px rgba(0, 108, 157, .14);
    }
    .booking-format-preview-box .booking-preview-edit-panel .form-text {
        font-size: 10.5px;
        color: var(--po-muted, #5B7383);
    }
    .booking-format-preview-box .booking-preview-edit-panel .form-check-label { text-transform: none; letter-spacing: 0; font-size: 12px; font-weight: 600; }
    .booking-format-preview-box .booking-preview-note-row { display: flex; gap: 8px; align-items: flex-start; margin-bottom: 8px; }
    .booking-format-preview-box .booking-preview-note-row textarea { flex: 1; width: 100%; }
    .booking-format-preview-box .bp-note-body { flex: 1; min-width: 0; }
    /* Opt-in on a NEW line only: keep this wording in the shared library so the
       next booking can tick it from the suggestion list. Overrides the panel's
       uppercase micro-label rule, which is for field captions, not a sentence
       the user has to read. */
    .booking-format-preview-box .booking-preview-edit-panel label.bp-note-save {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        margin: 6px 0 0;
        font-size: 11px;
        font-weight: 600;
        letter-spacing: 0;
        text-transform: none;
        color: var(--po-muted, #5B7383);
        cursor: pointer;
    }
    .booking-format-preview-box .bp-note-save input { margin: 0; flex: 0 0 auto; }

    /* Tracks the sheet, same as the edit panel, so the whole column shares one
       pair of edges. */
    .booking-format-preview-box .booking-change-control-panel {
        width: var(--po-sheet-rendered-width);
        max-width: 100%;
        margin: 0 auto 12px;
        border: 1px solid #fecaca;
        border-radius:var(--gx-radius);
        background: linear-gradient(135deg, #fff7f7 0%, #ffffff 100%);
        padding: 12px;
        box-shadow: 0 14px 30px rgba(185, 28, 28, .08);
    }
    .booking-format-preview-box .booking-change-control-panel h6 { font-size: 13px; font-weight: 900; color: #991b1b; }
    .booking-format-preview-box .booking-change-table { margin-bottom: 0; }
    .booking-format-preview-box .booking-change-table th { font-size: 10px; color: #7f1d1d; text-transform: uppercase; letter-spacing: .05em; }
    .booking-format-preview-box .booking-change-table td { font-size: 11px; color: #334155; vertical-align: top; }
    .booking-format-preview-box .booking-history-mini { width: var(--po-sheet-rendered-width); max-width:100%; margin: 0 auto 12px; border: 1px solid var(--po-line, #D7E3ED); border-radius:var(--po-r-surface, 14px); background:#fff; padding: 10px 12px; }
    .booking-format-preview-box .booking-history-mini .history-line { color:#64748b; font-size:11px; }
    @media (max-width: 767px) {
        .booking-format-preview-box { padding: 6px; }
        .booking-format-preview-box .bf-sheet { max-width: none; }
    }
.bf-sub-row td{background:#eef3f8;border-top:1px solid #8aa1b8;white-space:nowrap;}

    /* ===== Preview chrome modernization (UI only; the .bf-sheet paper is untouched) ===== */
    /* B. Banners: one calm, compact style. Amber = needs attention, green = draft. */
    .booking-format-preview-box .bf-batch-banner {
        margin-bottom: 10px; padding: 8px 12px; border-radius: 10px;
        border: 1px solid #F5D9A6; background: #FFF8EB; box-shadow: none;
    }
    .booking-format-preview-box .bf-batch-note, .booking-format-preview-box .bf-batch-count { color: #8A5A00; font-size: 12.5px; font-weight: 700; line-height: 1.35; }
    .booking-format-preview-box .bf-draft-banner { margin: 0 0 10px; padding: 8px 12px; border-radius: 10px; font-size: 12.5px; }

    /* C. Edit panel: even field height, labels and rhythm. */
    .booking-format-preview-box .booking-preview-edit-panel .form-control:not(textarea),
    .booking-format-preview-box .booking-preview-edit-panel .form-select { min-height: 38px; height: 38px; }
    .booking-format-preview-box .booking-preview-edit-panel .form-control-sm.bf-uom-input { height: 32px; min-height: 32px; }
    .booking-format-preview-box .booking-preview-edit-panel label.form-label { margin-bottom: 4px; }
    .booking-format-preview-box .booking-preview-edit-panel .row { --bs-gutter-y: .75rem; --bs-gutter-x: .75rem; }
    .booking-format-preview-box .booking-preview-save-btn { min-height: 38px; padding: 0 20px; font-weight: 800; }
    .booking-format-preview-box .booking-preview-add-note { min-height: 34px; font-weight: 700; }
    .booking-format-preview-box .booking-preview-note-row { align-items: flex-start; }
    .booking-format-preview-box .bp-remove { min-height: 32px; white-space: nowrap; }
    .booking-format-preview-box .bp-note-index { flex: 0 0 auto; }

    /* D. PO lines panel: one control height, toolbar that wraps on purpose. */
    .booking-format-preview-box .bf-lines-toolbar { gap: 8px 10px; padding: 8px 12px; align-items: center; }
    .booking-format-preview-box .bf-lines-toolbar .bf-act-btn { min-height: 32px; padding: 0 12px; font-size: 12px; flex: 0 0 auto; }
    .booking-format-preview-box .bf-lines-toolbar .bf-act-btn i { font-size: 12px; }
    .booking-format-preview-box .bf-lines-toolbar .bf-pick-all { min-height: 32px; margin-right: 4px; }
    .booking-format-preview-box .bf-lines-toolbar .form-select.bf-style-filter { height: 32px; min-height: 32px; padding: 0 28px 0 10px; font-size: 12px; width: auto; max-width: 220px; display: inline-block; vertical-align: middle; }
    .booking-format-preview-box .bf-act-btn[disabled] { opacity: .5; cursor: not-allowed; }
    .booking-format-preview-box .bf-lines-table td.no-print { white-space: nowrap; width: 1%; }
    .booking-format-preview-box .bf-lines-table .bf-act-group { flex-direction: row; flex-wrap: nowrap; gap: 6px; }
    .booking-format-preview-box .bf-lines-table .bf-act-btn { min-height: 28px; padding: 0 10px; font-size: 11.5px; }
    .booking-format-preview-box .bf-lines-scroll { overflow: auto; -webkit-overflow-scrolling: touch; }
    .booking-format-preview-box .bf-lines-table { min-width: 640px; table-layout: auto; }
    .booking-format-preview-box .bf-lines-table .bf-col-fit { width: 1%; white-space: nowrap; }

    /* E. Colour chips: one height, clear on/off, scrolls sideways instead of wrapping into a wall. */
    .booking-format-preview-box .bf-colour-bar { flex-wrap: nowrap; overflow-x: auto; white-space: nowrap; scrollbar-width: thin; }
    .booking-format-preview-box .bf-colour-bar > * { flex: 0 0 auto; }
    .booking-format-preview-box .bf-colour-chip, .booking-format-preview-box .bf-colour-clear {
        display: inline-flex; align-items: center; height: 30px; padding: 0 12px; font-size: 12px; line-height: 1;
        transition: background .15s, border-color .15s, color .15s;
    }
    .booking-format-preview-box .bf-colour-chip:hover { border-color: #0d6e9a; background: #F2F9FD; }
    .booking-format-preview-box .bf-colour-chip.is-on { box-shadow: 0 0 0 2px rgba(13,110,154,.22); }
    .booking-format-preview-box .bf-colour-chip.is-on:hover { background: #0b5f86; }
    .booking-format-preview-box .bf-colour-clear { color: #5B7383; }
    .booking-format-preview-box .bf-colour-clear:hover { color: #B91C1C; border-color: #FECACA; background: #FEF2F2; }
    .booking-format-preview-box .bf-colour-chip:focus-visible, .booking-format-preview-box .bf-colour-clear:focus-visible,
    .booking-format-preview-box .bf-act-btn:focus-visible { outline: 2px solid #0284C7; outline-offset: 2px; }

    /* F/G. UOM rows and instruction cards. */
    .booking-format-preview-box .bf-uom-input { max-width: 120px; }
    .booking-format-preview-box .bp-subcard { border-radius: 10px; }

    /* H. Sheet surround: contained, scrolls sideways on narrow screens. */
    .booking-format-preview-box .bf-sheet-scroll, .booking-format-preview-box .bf-zoom-wrap { max-width: 100%; }

    /* I. Footer: sits at the bottom of the scroll area, never over content. */
    .booking-format-preview-box .bf-action-footer { bottom: -14px; margin: 14px -14px -14px; padding: 10px 16px; border-radius: 0; }
    .booking-format-preview-box .bf-action-footer-buttons .btn { min-height: 40px; display: inline-flex; align-items: center; justify-content: center; }
    .booking-format-preview-box .bf-action-footer-buttons .preview-save-draft-btn { order: 1; }
    .booking-format-preview-box .bf-action-footer-buttons .booking-preview-cancel { order: 2; }
    .booking-format-preview-box .bf-action-footer-buttons .preview-generate-po-btn { order: 3; }
    @media (max-width: 767px) {
        .booking-format-preview-box .booking-preview-edit-panel .col-md-3,
        .booking-format-preview-box .booking-preview-edit-panel .col-md-4,
        .booking-format-preview-box .booking-preview-edit-panel .col-md-5,
        .booking-format-preview-box .booking-preview-edit-panel .col-md-6,
        .booking-format-preview-box .booking-preview-edit-panel .col-md-7 { flex: 0 0 100%; max-width: 100%; }
        .booking-format-preview-box .booking-preview-note-row { flex-wrap: wrap; }
    }
    @media (max-width: 575px) {
        .booking-format-preview-box .bf-action-footer { bottom: -8px; margin: 12px -8px -8px; padding: 8px 10px; }
        .booking-format-preview-box .bf-action-footer-help { display: none; }
        .booking-format-preview-box .bf-action-footer-buttons { width: 100%; }
        .booking-format-preview-box .bf-action-footer-buttons { display: flex; flex-wrap: wrap; gap: 8px; }
        .booking-format-preview-box .bf-action-footer-buttons .btn { flex: 1 1 calc(50% - 4px); }
        .booking-format-preview-box .bf-action-footer-buttons .preview-generate-po-btn { order: 0; flex-basis: 100%; }
        .booking-format-preview-box .bf-lines-toolbar .bf-act-btn { flex: 1 1 auto; }
    }

    /* ===== WEB VIEW (while a PO is being prepared): the same data as a readable web page and
       table list, not the A4 paper. The paper format is what the PO print / PDF / Excel and
       the Generated PO page show once the PO is created. Display only - fields, names and
       the edit form are unchanged. ===== */
    .booking-format-preview-box.bf-web .bf-sheet { width:auto; zoom:1; min-height:0; box-shadow:none; border:1px solid #d9e0ee; border-radius:0; font-family:inherit; font-size:13px; line-height:1.4; color:#1e293b; overflow:visible; }
    .booking-format-preview-box.bf-web .bf-pad { padding:16px 18px 18px; }
    .booking-format-preview-box.bf-web table { table-layout:auto; }
    .booking-format-preview-box.bf-web .bf-top-table { margin-bottom:14px; border-bottom:2px solid var(--hapl-blue); }
    .booking-format-preview-box.bf-web .bf-top-table td { padding:6px 4px 10px; width:auto !important; }
    .booking-format-preview-box.bf-web .bf-logo { width:120px; }
    .booking-format-preview-box.bf-web .bf-company-title { font-size:19px; letter-spacing:.5px; }
    .booking-format-preview-box.bf-web .bf-company-small { font-size:12px; margin:2px 0 0; color:#475569; }
    .booking-format-preview-box.bf-web .bf-badge { font-size:13px; padding:8px 12px; white-space:nowrap; }
    /* Order details: label / value pairs in a two-column grid. */
    .booking-format-preview-box.bf-web .bf-info-table, .booking-format-preview-box.bf-web .bf-consignee-table { display:block; border:1px solid #d9e0ee; margin-bottom:14px; }
    .booking-format-preview-box.bf-web .bf-info-table tbody, .booking-format-preview-box.bf-web .bf-consignee-table tbody { display:block; }
    .booking-format-preview-box.bf-web .bf-info-table tr, .booking-format-preview-box.bf-web .bf-consignee-table tr { display:grid; grid-template-columns:150px minmax(0,1fr) 150px minmax(0,1fr); border-top:1px solid #e3e9f5; }
    .booking-format-preview-box.bf-web .bf-info-table tr:first-child, .booking-format-preview-box.bf-web .bf-consignee-table tr:first-child { border-top:0; }
    .booking-format-preview-box.bf-web .bf-info-table th, .booking-format-preview-box.bf-web .bf-consignee-table th { display:block; background:#f1f5fb; color:#334155; font-size:11px; font-weight:800; letter-spacing:.04em; text-transform:uppercase; padding:8px 10px; border:0; border-right:1px solid #e3e9f5; width:auto !important; }
    .booking-format-preview-box.bf-web .bf-info-table td, .booking-format-preview-box.bf-web .bf-consignee-table td { display:block; font-size:13px; padding:8px 10px; border:0; border-right:1px solid #e3e9f5; min-height:34px; overflow-wrap:anywhere; background:#fff; }
    .booking-format-preview-box.bf-web .bf-info-table td:last-child, .booking-format-preview-box.bf-web .bf-consignee-table td:last-child { border-right:0; }
    .booking-format-preview-box.bf-web .bf-info-table td.bf-info-blank { grid-column:span 2; background:#fafbfe; }
    .booking-format-preview-box.bf-web .bf-consignee-table td[colspan="3"] { grid-column:span 3; }
    .booking-format-preview-box.bf-web .bf-style-value { font-weight:700; }
    /* PO lines: a clean table list with a sticky header, aligned numbers and a total bar. */
    .booking-format-preview-box.bf-web .bf-pad { overflow-x:auto; }
    .booking-format-preview-box.bf-web .bf-table { width:100%; min-width:900px; border:1px solid #d9e0ee; }
    .booking-format-preview-box.bf-web .bf-table th { width:auto !important; background:#e8eef8; color:#0f2a5c; font-size:11px; font-weight:800; letter-spacing:.03em; text-transform:uppercase; padding:9px 8px; border:1px solid #d3dcee; white-space:normal; position:sticky; top:0; z-index:1; }
    .booking-format-preview-box.bf-web .bf-table td { font-size:13px; line-height:1.35; padding:8px; border:1px solid #e6ebf4; vertical-align:middle; overflow-wrap:anywhere; }
    .booking-format-preview-box.bf-web .bf-table tbody tr:nth-child(even):not(.bf-sub-row):not(.bf-grand-row):not(.bf-hl) td { background:#fafbfe; }
    .booking-format-preview-box.bf-web .bf-table tbody tr:hover:not(.bf-grand-row) td { background:#f1f6fd; }
    .booking-format-preview-box.bf-web .bf-table td.text-right, .booking-format-preview-box.bf-web .bf-table td.text-end { text-align:right; font-variant-numeric:tabular-nums; white-space:nowrap; }
    .booking-format-preview-box.bf-web .bf-table td.text-center { white-space:nowrap; }
    .booking-format-preview-box.bf-web .bf-table .bf-line-style { font-weight:700; }
    .booking-format-preview-box.bf-web .bf-sub-row td { background:#eef3f8; font-weight:700; }
    .booking-format-preview-box.bf-web .bf-grand-row td { font-size:14px; padding:10px 8px; }
    .booking-format-preview-box.bf-web .bf-notes-box { border:1px solid #d9e0ee; margin-top:14px; }
    .booking-format-preview-box.bf-web .bf-notes-box h3 { font-size:12px; padding:8px 12px; letter-spacing:.04em; text-transform:uppercase; }
    .booking-format-preview-box.bf-web .bf-notes-box ol { margin:10px 16px 10px 32px; }
    .booking-format-preview-box.bf-web .bf-notes-box li { font-size:13px; margin:0 0 4px; }
    .booking-format-preview-box.bf-web .bf-footer-note { display:none; }

    .booking-format-preview-box .bf-web-summary { display:none; }
    .booking-format-preview-box.bf-web .bf-web-summary { display:flex; flex-wrap:wrap; align-items:center; gap:8px; margin:0 0 8px; }
    .booking-format-preview-box.bf-web .bf-web-summary-title { font-size:14px; font-weight:800; color:#0f2a5c; margin-right:4px; }
    .booking-format-preview-box.bf-web .bf-web-chip { font-size:12px; font-weight:700; padding:3px 10px; background:#eef3ff; border:1px solid #cfd8ec; color:#334155; }
    .booking-format-preview-box.bf-web .bf-web-chip-strong { background:#0f2a5c; border-color:#0f2a5c; color:#fff; }
    .booking-format-preview-box.bf-web .bf-web-summary-hint { margin-left:auto; font-size:12px; color:#64748b; }
    .booking-format-preview-box.bf-web .bf-info-table th, .booking-format-preview-box.bf-web .bf-consignee-table th { display:flex; align-items:center; }
    .booking-format-preview-box.bf-web .bf-info-table td, .booking-format-preview-box.bf-web .bf-consignee-table td { display:flex; align-items:center; height:auto; min-height:36px; }
    .booking-format-preview-box.bf-web .bf-consignee-table td { display:block; }
    .booking-format-preview-box.bf-web .bf-info-table td:empty::before { content:'-'; color:#94a3b8; }
    .booking-format-preview-box.bf-web .bf-info-table td.bf-info-blank::before { content:none; }
    .booking-format-preview-box.bf-web .bf-info-table th, .booking-format-preview-box.bf-web .bf-consignee-table th { align-self:stretch; height:auto !important; min-height:36px; box-sizing:border-box; }
    .booking-format-preview-box.bf-web .bf-info-table tr:hover td { background:#f8fbff; }
    @media (max-width: 767.98px) {
        .booking-format-preview-box.bf-web .bf-info-table tr, .booking-format-preview-box.bf-web .bf-consignee-table tr { grid-template-columns:120px minmax(0,1fr); }
        .booking-format-preview-box.bf-web .bf-info-table td.bf-info-blank { display:none; }
        .booking-format-preview-box.bf-web .bf-consignee-table td[colspan="3"] { grid-column:auto; }
    }
</style>

<div class="booking-format-preview-box @if($canEditThisPreview) bf-web @endif">
@if($canEditThisPreview)
    <form class="booking-preview-edit-form">
@endif
    @if($canEditThisPreview && $zeroSkipped > 0)
        <div class="bf-batch-banner no-print" role="status">
            <span class="bf-batch-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>{{ $zeroSkipped }} line(s) with Materials to be Ordered = 0 are not on this PO and stay pending.</span>
        </div>
    @endif
    @if($batchMode)
        <div class="bf-batch-banner no-print" role="status">
            <span class="bf-batch-count"><i class="bi bi-collection me-1" aria-hidden="true"></i>Selected Orders: {{ $selectedOrderCount ?? count($batchRowIds) }}</span>
            <span class="bf-batch-note"><i class="bi bi-info-circle me-1" aria-hidden="true"></i>One PO number will be generated for all selected orders.</span>
        </div>
    @endif
    @if(! empty($draft ?? null) && $canEditThisPreview)
        <div class="bf-draft-banner no-print">
            <span><i class="bi bi-bookmark-check me-1" aria-hidden="true"></i>Your saved draft is loaded ({{ $draft->updated_at?->dmyTime() }}). Edits, removed lines and highlights are as you left them.</span>
            <button type="button" class="btn btn-sm btn-outline-secondary bf-draft-discard"
                    data-discard-url="{{ route($bookingRoutePrefix.'.draft.discard') }}" data-rows="{{ implode(',', $draftRows ?? []) }}"
                    data-preview-url="{{ ! empty($batchMode) ? route($bookingRoutePrefix.'.batch_preview') : route($bookingRoutePrefix.'.preview', ($draftRows[0] ?? $bookingPo->excel_row_id)) }}"><i class="bi bi-trash me-1" aria-hidden="true"></i>Discard draft</button>
        </div>
    @endif

    @if($canEditThisPreview)
        <div class="bf-action-bar no-print">
            <button type="button" class="btn btn-outline-primary btn-sm booking-preview-edit-toggle">
                @if($editPanelOpen)
                    <i class="bi bi-eye me-1" aria-hidden="true"></i>Hide Edit
                @else
                    <i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit Preview
                @endif
            </button>
            @if(! $regenerateMode && ! $adminEditMode)
                <button type="button" class="btn btn-primary btn-sm booking-preview-save-btn {{ $editPanelOpen ? '' : 'd-none' }}"
                        data-preview-url="{{ ! empty($batchMode) ? route($bookingRoutePrefix.'.batch_preview') : route($bookingRoutePrefix.'.preview', $bookingPo->excel_row_id) }}"
                        @if(! empty($batchMode)) data-rows="{{ implode(',', $batchRowIds) }}" @endif>
                    <i class="bi bi-save me-1" aria-hidden="true"></i>Save &amp; Preview
                </button>
            @endif
            <span class="bf-prev-excluded d-none" data-ids="{{ implode(',', $bookingData['excluded_rows'] ?? []) }}"></span>
        </div>
    @endif

    @if($canControlPo && $sourceChanges->isNotEmpty())
        <div class="booking-change-control-panel no-print">
            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-2">
                <div>
                    <h6 class="mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Source data changed after PO generation</h6>
                    <div class="small text-muted">Check before/after values, then re-generate PO if the latest data should update this booking.</div>
                </div>
                <span class="badge rounded-pill text-bg-danger">{{ $sourceChanges->count() }} field(s)</span>
            </div>
            <div class="table-responsive">
                <table class="table table-sm booking-change-table">
                    <thead><tr><th>Field</th><th>Before</th><th>After</th></tr></thead>
                    <tbody>
                        @foreach($sourceChanges->take(10) as $change)
                            <tr>
                                <td class="fw-bold">{{ $change['label'] ?? '-' }}</td>
                                <td>{{ ($change['before'] ?? '') !== '' ? $change['before'] : 'Blank' }}</td>
                                <td>{{ ($change['after'] ?? '') !== '' ? $change['after'] : 'Blank' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    @if($canControlPo && ! $previewMode && $generationHistory->isNotEmpty())
        <div class="booking-history-mini no-print">
            <div class="fw-bold text-slate-900"><i class="bi bi-clock-history me-1 text-primary" aria-hidden="true"></i>PO control history</div>
            @foreach($generationHistory->take(3) as $entry)
                <div class="history-line">{{ ucfirst(str_replace('_', ' ', $entry['action'] ?? 'generated')) }} @if(($entry['revision_no'] ?? 0) > 0) · R-{{ $entry['revision_no'] }}@endif · {{ $entry['changed_by_name'] ?? 'System' }} · {{ $entry['changed_at'] ?? '-' }} @if(! empty($entry['changes'])) · {{ count($entry['changes']) }} edited field(s) @endif</div>
            @endforeach
        </div>
    @endif

    @if($canEditThisPreview)
        <div class="booking-preview-edit-panel no-print {{ $editPanelOpen ? '' : 'd-none' }}">
            <div class="d-flex justify-content-between align-items-center gap-2 flex-wrap mb-3">
                <div>
                    <h6 class="mb-1 fw-bold"><i class="bi bi-pencil-square me-1 text-primary" aria-hidden="true"></i>{{ $adminEditMode ? 'Edit PO Control Data' : ($regenerateMode ? 'Edit Before PO Re-generate' : 'Edit Vendor Details & Instructions') }}</h6>
                    <div class="small text-muted">
                        @if($adminEditMode)
                            Admin edit mode: update PO data, delivery details, item values, and instructions without changing the PO number.
                        @elseif($regenerateMode)
                            Review latest supply-chain data first. Change anything needed, then click Re-generate PO to confirm. The PO number will remain unchanged.
                        @else
                            Edited vendor name, contact, email, address, incoterm and ship mode will update the vendor database after PO generation.
                        @endif
                    </div>
                </div>
            </div>

            <input type="hidden" name="booking[supplier]" value="{{ $bookingData['supplier'] ?? '' }}">

            {{-- Section 1 of 3. The fields below are unchanged — only grouped,
                 so the panel reads as Vendor / Booking details / Instructions
                 rather than one undifferentiated run of inputs. --}}
            <div class="bp-section">
            <div class="bp-section-head">Vendor</div>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">TO / Vendor Name</label>
                    <input type="text" name="booking[to]" value="{{ $bookingData['to'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">ATTN</label>
                    <input type="text" name="booking[attn]" value="{{ $bookingData['attn'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">E-MAIL</label>
                    <input type="email" name="booking[email]" value="{{ $bookingData['email'] ?? '' }}" class="form-control">
                </div>
                <div class="col-12">
                    <label class="form-label">Supplier Address</label>
                    <textarea name="booking[address]" rows="2" class="form-control" placeholder="Supplier address">{{ $bookingData['address'] ?? '' }}</textarea>
                </div>
            </div>
            </div>

            {{-- Section 2 of 3. --}}
            <div class="bp-section">
            <div class="bp-section-head">Booking details</div>
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Date</label>
                    <input type="text" name="booking[date]" value="{{ $bookingData['date'] ?? '' }}"
                           class="form-control js-booking-date">
                </div>
                {{-- Required Ex-mill defaults to Date + 1 month. The two hooks
                     below are read by the delegated script the host page loads
                     (_ex-mill-autofill.blade.php): js-booking-ex-mill marks the
                     field, and data-ex-mill-touched records whether the user
                     has typed in it, so re-dating the PO never overwrites a
                     date somebody set on purpose. --}}
                <div class="col-md-3">
                    <label class="form-label">Required Ex-mill</label>
                    <input type="text" name="booking[required_ex_mill]"
                           value="{{ $bookingData['required_ex_mill'] ?? '' }}"
                           class="form-control js-booking-ex-mill"
                           data-ex-mill-touched="0"
                           placeholder="dd/mm/yyyy">
                    <div class="form-text">Defaults to Date + 1 month. Edit if the vendor deadline differs.</div>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Buyer</label>
                    <input type="text" name="booking[buyer]" value="{{ $bookingData['buyer'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Season</label>
                    <input type="text" name="booking[season]" value="{{ $bookingData['season'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">From</label>
                    <input type="text" name="booking[from]" value="{{ $bookingData['from'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Item Type</label>
                    <input type="text" name="booking[item_type]" value="{{ $bookingData['item_type'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Incoterm</label>
                    <select name="booking[incoterm]" class="form-select">
                        <option value="">Select incoterm if required</option>
                        @foreach($incotermOptions as $incotermOption)
                            <option value="{{ $incotermOption }}" @selected($selectedIncoterm === $incotermOption)>{{ $incotermOption }}</option>
                        @endforeach
                        @if($selectedIncoterm !== '' && ! in_array($selectedIncoterm, $incotermOptions, true))
                            <option value="{{ $selectedIncoterm }}" selected>{{ $selectedIncoterm }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Ship Mode</label>
                    <select name="booking[ship_mode]" class="form-select">
                        <option value="">Select ship mode if required</option>
                        @foreach($shipModeOptions as $shipModeOption)
                            <option value="{{ $shipModeOption }}" @selected($selectedShipMode === $shipModeOption)>{{ $shipModeOption }}</option>
                        @endforeach
                        @if($selectedShipMode !== '' && ! in_array($selectedShipMode, $shipModeOptions, true))
                            <option value="{{ $selectedShipMode }}" selected>{{ $selectedShipMode }}</option>
                        @endif
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Style No</label>
                    <input type="text" name="booking[order_style_no]" value="{{ $bookingData['order_style_no'] ?? '' }}" class="form-control fw-bold">
                </div>
                @if($manualPoEnabled)
                    <div class="col-md-6">
                        <label class="form-label">Manual PO No. <span class="text-muted fw-normal">(optional)</span></label>
                        <input type="text" class="form-control fw-bold bf-manual-po-input" maxlength="60" placeholder="Leave blank for automatic PO number" autocomplete="off" value="{{ $bookingData['manual_po_no'] ?? '' }}">
                        <div class="form-text">Your number replaces the automatic one when you press Generate PO.</div>
                    </div>
                @endif
                <div class="col-md-6">
                    <label class="form-label">Tolerance %</label>
                    <input type="text" name="booking[tolerance]" value="{{ $bookingData['tolerance'] ?? '' }}" class="form-control">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Consignee / Bill To</label>
                    @if(! $regenerateMode && ! $adminEditMode)
                        <select class="form-select mb-2 bf-bill-select" aria-label="Choose a saved Bill To">
                            <option value="">Choose a saved Bill To (optional)</option>
                            @foreach($billToOptions as $bill)
                                <option value="{{ $bill->id }}" data-details="{{ $bill->details }}" @selected($bill->id === $selectedBillToId)>{{ $bill->title }}</option>
                            @endforeach
                        </select>
                    @endif
                    <textarea name="booking[consignee]" rows="4" class="form-control booking-consignee-text">{{ $bookingData['consignee'] ?? '' }}</textarea>
                    @if(! $regenerateMode && ! $adminEditMode)
                        <details class="mt-2 bf-new-destination" data-kind="bill_to" data-url="{{ route($bookingRoutePrefix.'.destinations.store') }}" data-buyer-id="{{ $destBuyerId }}">
                            <summary class="small fw-semibold text-primary" style="cursor:pointer;"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Save this as a new Bill To{{ $destBuyerName !== '' ? ' for '.$destBuyerName : '' }}</summary>
                            <div class="mt-2">
                                <input type="text" class="form-control form-control-sm mb-2 bf-nd-title" maxlength="255" placeholder="Title (e.g. Buyer HQ)">
                                <button type="button" class="btn btn-outline-primary btn-sm bf-nd-save"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Bill To</button>
                                <div class="form-text">The address above is saved under this title.</div>
                            </div>
                        </details>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label">Delivery / Ship To Dropdown</label>
                    <select name="booking[delivery_destination_id]" class="form-select booking-delivery-destination-select">
                        <option value="">Not applicable / use consignee only</option>
                        @foreach($deliveryDestinationOptions as $destination)
                            <option value="{{ $destination->id }}"
                                    data-title="{{ $destination->title }}"
                                    data-details="{{ $destination->details }}"
                                    @selected((string)($bookingData['delivery_destination_id'] ?? '') === (string)$destination->id)>
                                {{ $destination->title }}
                            </option>
                        @endforeach
                    </select>
                    <input type="hidden" name="booking[delivery_destination_name]" value="{{ $deliveryDestinationName }}" class="booking-delivery-destination-name">
                    <textarea name="booking[delivery_destination_details]" rows="4" class="form-control mt-2 booking-delivery-destination-details" placeholder="Select or write delivery / ship to details here.">{{ $deliveryDestinationDetails }}</textarea>
                    @if(! $regenerateMode && ! $adminEditMode)
                        <details class="mt-2 bf-new-destination" data-kind="ship_to" data-url="{{ route($bookingRoutePrefix.'.destinations.store') }}" data-buyer-id="{{ $destBuyerId }}">
                            <summary class="small fw-semibold text-primary" style="cursor:pointer;"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add new Bill To / Ship To{{ $destBuyerName !== '' ? ' for '.$destBuyerName : '' }}</summary>
                            <div class="mt-2">
                                <input type="text" class="form-control form-control-sm mb-2 bf-nd-title" maxlength="255" placeholder="Title (e.g. Buyer nominated warehouse)">
                                <textarea class="form-control form-control-sm mb-2 bf-nd-details" rows="3" maxlength="2000" placeholder="Full address, contact, BIN / TIN"></textarea>
                                <button type="button" class="btn btn-outline-primary btn-sm bf-nd-save"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Destination</button>
                            </div>
                        </details>
                    @endif
                </div>
                <div class="col-md-6">
                    <label class="form-label">Best Regards Name</label>
                    <input type="text" name="booking[best_regards]" value="{{ $bookingData['best_regards'] ?? '' }}" class="form-control">
                </div>
            </div>{{-- /.row --}}
            </div>{{-- /.bp-section Booking details --}}

            @if(! $regenerateMode && ! $adminEditMode)
                @php
                    $uomChoices = collect(\App\Models\SupplierOption::names('uom', collect($items)->pluck('uom')))->values();
                @endphp
                <div class="bp-section">
                    <div class="bp-section-head">Line UOM</div>
                    <datalist id="{{ $previewFormUid }}-uoms">
                        @foreach($uomChoices as $u)<option value="{{ $u }}"></option>@endforeach
                    </datalist>
                    <div class="bf-uom-bulk d-flex flex-wrap align-items-center gap-2 mb-3 p-2 rounded-3" style="background:#f2f9fd;border:1px solid #d7e8f3;">
                        <span class="small fw-bold" style="color:#004B70;">Same unit for all {{ count($items) }} lines</span>
                        <input type="text" list="{{ $previewFormUid }}-uoms" class="form-control form-control-sm bf-uom-all" style="max-width:140px;" maxlength="20" placeholder="e.g. Mtr" autocomplete="off" aria-label="UOM for all lines">
                        <button type="button" class="btn btn-primary btn-sm bf-uom-apply-all"><i class="bi bi-check2-all me-1" aria-hidden="true"></i>Apply to all</button>
                        <span class="small text-muted">You can still change a single line below.</span>
                    </div>
                    <div class="row g-2">
                        @foreach($items as $index => $item)
                            <div class="col-md-6 d-flex align-items-center gap-2">
                                <div class="small flex-grow-1 text-truncate" title="{{ ($item['item_name'] ?? '') }} {{ ($item['color'] ?? '') }}">
                                    <span class="text-muted">{{ $index + 1 }}.</span> {{ $item['item_name'] ?? '' }} {{ $item['color'] ?? '' }}
                                </div>
                                <input type="text" list="{{ $previewFormUid }}-uoms" class="form-control form-control-sm bf-uom-input" style="max-width:120px;"
                                       maxlength="20" placeholder="UOM" autocomplete="off"
                                       data-line-key="{{ ! empty($item['row_id']) ? $item['row_id'] : 'i'.$index }}"
                                       value="{{ $item['uom'] ?? '' }}" aria-label="UOM for line {{ $index + 1 }}">
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text">Pick a unit from the list or type a new one. A new unit is remembered and offered next time.</div>
                </div>
            @endif

            {{-- Section 3 of 3. --}}
            <div class="bp-section">
            <div class="bp-section-head">Instructions</div>
            @php
                // The tick list is filtered to this PO's buyer AND to instructions
                // not already on the PO, so on a fresh preview it is usually empty
                // — every default is already under Current Instructions. An empty
                // box with a paragraph explaining why it is empty is clutter on a
                // panel that is already dense, so the whole column is dropped and
                // Current Instructions takes the full width instead.
                $hasSuggestions = count($instructionOptions) > 0;
            @endphp
            <div class="row g-3">
                @if($hasSuggestions)
                <div class="col-md-5">
                    <label class="form-label">Add extra suggested instructions</label>
                    {{-- A TICK LIST, not a <select multiple>. The old control clipped
                         every option mid-word and needed a "hold Ctrl/Cmd" note to
                         operate, which is a support call waiting to happen for
                         non-technical staff. Same field name and same values, so
                         the submitted payload is identical. --}}
                    <div class="bp-subcard bp-scroll">
                        @foreach($instructionOptions as $instruction)
                            <label class="bp-check">
                                <input type="checkbox" class="form-check-input" name="common_instruction_ids[]" value="{{ $instruction->id }}">
                                <span>{{ $instruction->instruction }}</span>
                            </label>
                        @endforeach
                    </div>
                    <div class="form-text">Tick any suggestion to add it to this booking. Shows global instructions plus this buyer's own. Admin manages this list.</div>
                </div>
                @endif
                <div class="{{ $hasSuggestions ? 'col-md-7' : 'col-12' }}">
                    <label class="form-label">Current instructions</label>
                    {{-- ONE way to add a line. There used to be a second "New
                         Instruction" box below with its own save-as-suggestion
                         checkbox; it did exactly what a blank row here does, minus
                         being able to add more than one, so the checkbox moved onto
                         the row and the duplicate box is gone. --}}
                    <div class="bp-subcard">
                        <div class="booking-preview-notes-list" data-next-index="{{ max(count($notes), 1) }}">
                            @forelse($notes as $note)
                                <div class="booking-preview-note-row">
                                    <span class="bp-note-index" aria-hidden="true">{{ $loop->iteration }}</span>
                                    <div class="bp-note-body">
                                        <textarea name="notes[{{ $loop->index }}]" rows="2" class="form-control" placeholder="Instruction text">{{ $note }}</textarea>
                                    </div>
                                    <button type="button" class="bp-remove booking-preview-remove-note"><i class="bi bi-x-lg" aria-hidden="true"></i>Remove</button>
                                </div>
                            @empty
                                <div class="booking-preview-note-row">
                                    <span class="bp-note-index" aria-hidden="true">1</span>
                                    <div class="bp-note-body">
                                        <textarea name="notes[0]" rows="2" class="form-control" placeholder="Instruction text"></textarea>
                                    </div>
                                    <button type="button" class="bp-remove booking-preview-remove-note"><i class="bi bi-x-lg" aria-hidden="true"></i>Remove</button>
                                </div>
                            @endforelse
                        </div>
                        <button type="button" class="btn btn-outline-primary btn-sm booking-preview-add-note mt-1"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Instruction Line</button>
                    </div>
                    <div class="form-text">Edit any line, or add one. Tick <strong>Save as suggestion</strong> on a new line to keep it in the list Admin manages for future bookings.</div>
                </div>
            </div>{{-- /.row --}}
            </div>{{-- /.bp-section Instructions --}}
            @if(! $regenerateMode && ! $adminEditMode)
                <div class="text-end pt-2">
                    <button type="button" class="btn btn-primary btn-sm booking-preview-save-btn"
                            data-preview-url="{{ ! empty($batchMode) ? route($bookingRoutePrefix.'.batch_preview') : route($bookingRoutePrefix.'.preview', $bookingPo->excel_row_id) }}"
                            @if(! empty($batchMode)) data-rows="{{ implode(',', $batchRowIds) }}" @endif>
                        <i class="bi bi-save me-1" aria-hidden="true"></i>Save &amp; Preview
                    </button>
                </div>
            @endif
        </div>{{-- /.booking-preview-edit-panel --}}
    @endif

    @if($showActions)
        {{-- Web-view line controls: kept OUT of the paper sheet, so the sheet stays exactly the
             final PO and the buttons are never clipped by its fixed width. --}}
        @php
            // The panel lists the Work Sheet's own lines (one per sheet row) while the PO sheet stays
            // merged. Removing a sheet line re-draws the preview, so the merged line's quantity drops.
            $srcMode = ! empty($bookingData['source_lines']) && $canRemoveLines;
            $panelItems = $srcMode ? array_merge($bookingData['source_lines'], $bookingData['removed_lines'] ?? []) : $items;
            $livePanelItems = array_values(array_filter($panelItems, fn ($it) => empty($it['removed'])));
            $pickableLines = collect($livePanelItems)->filter(fn ($it) => ! empty($it['row_id']) || ! empty($it['row_ids']))->count();
        @endphp
        <details class="bf-lines-panel no-print" @if($previewMode) open @endif @if($srcMode) data-src-mode="1" @endif data-ws-url="{{ $showWsLinks ? route('uploaded-files.show', ['excelFile' => $wsFileId]) : '' }}">
            <summary><i class="bi bi-list-check me-1" aria-hidden="true"></i>PO lines ({{ count($livePanelItems) }}){{ $canRemoveLines ? ': remove a line, or fix its quantity in the Workspace' : ': open a line in the Workspace' }}</summary>
            @if($showWsLinks && $pickableLines > 1)
                <div class="bf-lines-toolbar">
                    <label class="bf-pick-all"><input type="checkbox" class="form-check-input bf-line-pick-all"> Select all lines</label>
                    <button type="button" class="bf-act-btn bf-act-open bf-open-selected" disabled><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>Edit selected in Workspace (<b class="bf-pick-count">0</b>)</span></button>
                    <span class="small text-muted">Tick lines, then open them together.</span>
                    @if($canRemoveLines)
                        <button type="button" class="bf-act-btn bf-act-remove bf-remove-selected" disabled><i class="bi bi-x-lg" aria-hidden="true"></i><span>Remove selected (<b class="bf-remove-count">0</b>)</span></button>
                        <button type="button" class="bf-act-btn bf-act-open bf-keep-selected" disabled><i class="bi bi-check2-square" aria-hidden="true"></i><span>Keep only selected</span></button>
                        <button type="button" class="bf-act-btn bf-restore-all"><i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i><span>Restore all removed</span></button>
                    @endif
                </div>
                @php
                    $colourCounts = collect($livePanelItems)->filter(fn ($it) => ! empty($it['row_id']) || ! empty($it['row_ids']))
                        ->groupBy(fn ($it) => trim((string) ($it['color'] ?? '')))->map->count();
                @endphp
                @php
                    $styleCounts = collect($livePanelItems)->filter(fn ($it) => ! empty($it['row_id']) || ! empty($it['row_ids']))
                        ->groupBy(fn ($it) => trim((string) ($it['style_order'] ?? '')))->map->count();
                @endphp
                @if($colourCounts->count() > 1 || $styleCounts->count() > 1)
                    <div class="bf-lines-toolbar bf-colour-bar">
                        @if($styleCounts->count() > 1)
                            <label class="small fw-bold text-muted mb-0"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Style:
                                <select class="form-select form-select-sm d-inline-block w-auto bf-style-filter">
                                    <option value="">All styles</option>
                                    @foreach($styleCounts as $styleName => $count)
                                        <option value="{{ $styleName }}">{{ $styleName !== '' ? $styleName : '(no style)' }} ({{ $count }})</option>
                                    @endforeach
                                </select>
                            </label>
                        @endif
                        <span class="small fw-bold text-muted"><i class="bi bi-palette me-1" aria-hidden="true"></i>Select by colour:</span>
                        @foreach($colourCounts as $colour => $count)
                            <button type="button" class="bf-colour-chip" data-color="{{ $colour }}" aria-pressed="false">{{ $colour !== '' ? $colour : '(no colour)' }} <b>{{ $count }}</b></button>
                        @endforeach
                        <button type="button" class="bf-colour-clear"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Clear</button>
                    </div>
                @endif
            @endif
            <div class="bf-lines-scroll">
                <table class="bf-lines-table">
                    <thead><tr>@if($showWsLinks && $pickableLines > 1)<th class="bf-col-fit" style="width:34px;"></th>@endif<th class="bf-col-fit">#</th><th>Item / Description</th><th class="bf-col-fit">Color</th><th class="text-end bf-col-fit">Qty</th><th>Action</th></tr></thead>
                    <tbody>
                        @foreach($panelItems as $index => $item)
                            @php $wsLink = $showWsLinks ? $wsLinkFor($item) : null; @endphp
                            @php $pickIds = array_values(array_filter((array) ($item['row_ids'] ?? [$item['row_id'] ?? null]))); @endphp
                            @php
                                $isRemovedSrc = $srcMode && ! empty($item['removed']);
                                $sheetLine = $srcMode ? ($item['merged_index'] ?? null) : $index;
                                $lineHighlighted = $srcMode ? ! empty($items[$item['merged_index'] ?? -1]['highlight'] ?? null) : ! empty($item['highlight']);
                            @endphp
                            <tr class="bf-panel-line {{ $isRemovedSrc ? 'bf-line-removed' : '' }}" data-panel-line="{{ $index }}" @if($srcMode) data-src-row="{{ $pickIds[0] ?? '' }}" @endif data-style="{{ trim((string) ($item['style_order'] ?? '')) }}">
                                @if($showWsLinks && $pickableLines > 1)
                                    <td class="bf-col-fit">@if(! empty($pickIds) && ! $isRemovedSrc)<input type="checkbox" class="form-check-input bf-line-pick" data-style="{{ trim((string) ($item['style_order'] ?? '')) }}" data-color="{{ trim((string) ($item['color'] ?? '')) }}" data-row-ids="{{ implode(',', $pickIds) }}" aria-label="Select line {{ $index + 1 }}">@endif</td>
                                @endif
                                <td class="bf-col-fit">{{ $index + 1 }}</td>
                                <td><strong>{{ $item['item_name'] ?? '' }}</strong> <span class="text-muted">{{ \Illuminate\Support\Str::limit((string) ($item['description'] ?? ''), 70) }}</span></td>
                                <td class="bf-col-fit">{{ $item['color'] ?? '' }}</td>
                                <td class="text-end bf-col-fit">{{ number_format($lineTotalQty($item), 2) }}</td>
                                <td class="no-print">
                                    <div class="bf-act-group">
                                        @if($wsLink)
                                            <a href="{{ $wsLink }}" target="_blank" rel="noopener" class="bf-act-btn bf-act-open"><i class="bi bi-box-arrow-up-right" aria-hidden="true"></i><span>Edit in Workspace</span></a>
                                        @endif
                                        @if($canEditThisPreview && ! empty($pickIds) && ! $isRemovedSrc && $sheetLine !== null)
                                            <button type="button" class="bf-act-btn bf-act-hl bf-line-highlight {{ $lineHighlighted ? 'is-on' : '' }}" data-line="{{ $sheetLine }}" data-row-ids="{{ implode(',', $pickIds) }}" aria-pressed="{{ $lineHighlighted ? 'true' : 'false' }}"><i class="bi bi-highlighter" aria-hidden="true"></i><span>{{ $lineHighlighted ? 'Highlighted' : 'Highlight' }}</span></button>
                                        @endif
                                        @if($srcMode && ! empty($pickIds))
                                            <button type="button" class="bf-act-btn bf-act-remove bf-src-remove" data-src-row="{{ $pickIds[0] }}"><i class="bi {{ $isRemovedSrc ? 'bi-arrow-counterclockwise' : 'bi-x-lg' }}" aria-hidden="true"></i><span>{{ $isRemovedSrc ? 'Undo' : 'Remove' }}</span></button>
                                        @elseif($canRemoveLines && ! empty($item['row_id']))
                                            <button type="button" class="bf-act-btn bf-act-remove bf-line-remove" data-line="{{ $index }}"><i class="bi bi-x-lg" aria-hidden="true"></i><span>Remove</span></button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </details>
    @endif

    <div class="bf-sheet">
        <div class="bf-pad">
            <table class="bf-top-table">
                <tr>
                    <td style="width:38mm;"><img class="bf-logo" src="{{ asset('images/humana-logo.png') }}" alt="Humana Apparels Logo"></td>
                    <td>
                        <h1 class="bf-company-title">HUMANA APPARELS PVT. LTD.</h1>
                        <p class="bf-company-small">Bill &amp; Ship To - Humana Apparels Private Limited</p>
                        <p class="bf-company-small">Momin Nagar, Gorai, Mirzapur, Tangail - 1941, Bangladesh</p>
                    </td>
                    <td style="width:44mm;"><div class="bf-badge">PO/WO/ Booking</div></td>
                </tr>
            </table>

            <table class="bf-info-table">
                <tr><th>{{ $fmt->head('to') }}</th><td>{{ $bookingData['to'] ?? '' }}</td><th>{{ $fmt->head('po_number') }}</th><td>{{ $poNo }} @if($revisionLabel)<span class="bf-revision-pill">{{ $revisionLabel }}</span>@endif</td></tr>
                <tr><th>{{ $fmt->head('attn') }}</th><td>{{ $bookingData['attn'] ?? '' }}</td><th>{{ $fmt->head('date') }}</th><td>{{ $bookingData['date'] ?? '' }}</td></tr>
                {{-- RIGHT COLUMN, directly under DATE, which it is derived from.
                     The left half is one blank spacer cell (colspan=2) rather
                     than an empty th+td pair: the empty th was painting the
                     header tint, so it read as a stray leftover box instead of
                     dead space. Still four columns wide, so no other row's
                     structure changes. --}}
                <tr>
                    <td class="bf-info-blank" colspan="2"></td>
                    <th class="bf-info-tight">{{ $fmt->head('required_ex_mill') }}</th>
                    <td>{{ $bookingData['required_ex_mill'] ?? '' }}</td>
                </tr>
                <tr><th>{{ $fmt->head('email') }}</th><td>{{ $bookingData['email'] ?? '' }}</td><th>{{ $fmt->head('buyer') }}</th><td>{{ $bookingData['buyer'] ?? '' }}</td></tr>
                <tr><th>{{ $fmt->head('address') }}</th><td>{{ $bookingData['address'] ?? '' }}</td><th>{{ $fmt->head('season') }}</th><td>{{ $bookingData['season'] ?? '' }}</td></tr>
                <tr><th>{{ $fmt->head('from') }}</th><td>{{ $bookingData['from'] ?? '' }}</td><th>{{ $fmt->head('style_no') }}</th><td class="bf-style-value">{{ $bookingData['order_style_no'] ?? '' }}</td></tr>
                <tr><th>{{ $fmt->head('incoterm') }}</th><td>{{ $bookingData['incoterm'] ?? '' }}</td><th>{{ $fmt->head('item_type') }}</th><td>{{ $bookingData['item_type'] ?? '' }}</td></tr>
                <tr><th>{{ $fmt->head('ship_mode') }}</th><td>{{ $bookingData['ship_mode'] ?? '' }}</td><th>{{ $fmt->head('tolerance') }}</th><td>{{ $bookingData['tolerance'] ?? '' }}</td></tr>
            @foreach($fmt->extraHeaders() as $xh)<tr><th>{{ $xh['label'] }}</th><td colspan="3">{{ $xh['value'] }}</td></tr>@endforeach
            </table>

            <table class="bf-consignee-table">
                <tr>
                    <th>Consignee / Bill To</th>
                    @if($hasDeliveryDestination)
                        <td>{{ $bookingData['consignee'] ?? '' }}</td>
                        <th>Delivery / Ship To</th>
                        <td>@if($deliveryDestinationName)<strong>{{ $deliveryDestinationName }}</strong>
@endif{{ \App\Support\BookingFormat::shipToDetails($deliveryDestinationName, $deliveryDestinationDetails) }}</td>
                    @else
                        <td colspan="3">{{ $bookingData['consignee'] ?? '' }}</td>
                    @endif
                </tr>
            </table>

            <div class="bf-web-summary no-print">
                <span class="bf-web-summary-title">PO lines</span>
                <span class="bf-web-chip">{{ count($items) }} line(s)</span>
                <span class="bf-web-chip bf-web-chip-strong">Total qty {{ $totalQty ? number_format($totalQty, 2) : '0' }}</span>
                <span class="bf-web-summary-hint">The PO print / PDF format is shown after the PO is created.</span>
            </div>

            <table class="bf-table">
                <thead>
                    <tr>
                        <th style="width:{{ $colW['sl'] }}%;">{{ $fmt->column('sl') }}</th>
                        <th style="width:{{ $colW['style'] }}%;">{{ $fmt->column('style') }}</th>
                        <th style="width:{{ $colW['item'] }}%;">{{ $fmt->column('item') }}</th>
                        <th style="width:{{ $colW['description'] }}%;">{{ $fmt->column('description') }}</th>
                        <th style="width:{{ $colW['color'] }}%;">{{ $fmt->column('color') }}</th>
                        <th style="width:{{ $colW['size'] }}%;">{{ $fmt->column('size') }}</th>
                        @if($fmt->splits())<th style="width:{{ $colW['length'] }}%;">{{ $fmt->column('length') }}</th>@endif
                        <th style="width:{{ $colW['fabric_cw'] }}%;">{{ $fmt->column('fabric_cw') }}</th>
                        <th style="width:{{ $colW['article'] }}%;">{{ $fmt->column('article') }}</th>
                        <th style="width:{{ $colW['booking_qty'] }}%;">{{ $fmt->column('booking_qty') }}</th>
                        <th style="width:{{ $colW['pp_qty'] }}%;">{{ $fmt->column('pp_qty') }}</th>
                        <th style="width:{{ $colW['total_qty'] }}%;">{{ $fmt->column('total_qty') }}</th>
                        <th style="width:{{ $colW['uom'] }}%;">{{ $fmt->column('uom') }}</th>
                        @foreach($fmt->extraColumns() as $xi => $xc)<th style="width:{{ $colW['x'.$xi] }}%;">{{ $xc['label'] }}</th>@endforeach
                        <th style="width:{{ $colW['remarks'] }}%;">{{ $fmt->column('remarks') }}</th>
                        
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $index => $item)
                        <tr data-line="{{ $index }}" class="{{ ! empty($item['highlight']) ? 'bf-hl' : '' }}" @if($canRemoveLines && ! empty($item['row_id'])) data-row-id="{{ implode(',', (array) ($item['row_ids'] ?? [$item['row_id']])) }}" @endif>
                            <td class="text-center">{{ $index + 1 }}</td>
                            <td class="bf-line-style">{{ $item['style_order'] ?? '' }}</td>
                            <td>{{ $item['item_name'] ?? '' }}</td>
                            <td>{{ $fmt->lineText($item)['description'] }}</td>
                            <td>{{ $item['color'] ?? '' }}</td>
                            {{-- Material Size, else the Width from the workspace. --}}
                            <td>{{ $fmt->lineText($item)['size'] }}</td>
                            @if($fmt->splits())<td>{{ $fmt->lineText($item)['length'] }}</td>@endif
                            <td>{{ $item['fabric_cw'] ?? 'N/A' }}</td>
                            <td>{{ $item['supplier_article'] ?? '' }}</td>
                            <td class="text-right">{{ $item['booking_qty'] ?? '' }}</td>
                            <td class="text-right">{{ $item['pp_qty'] ?? '' }}</td>
                            <td class="text-right bf-line-total" data-total="{{ $lineTotalQty($item) }}">{{ number_format($lineTotalQty($item), 2) }}</td>
                            <td class="text-center">{{ $item['uom'] ?? '' }}</td>
                        @foreach($fmt->extraColumns() as $xc)<td>{{ $xc['value'] }}</td>@endforeach
                            <td>{{ $item['remarks'] ?? '' }}</td>
                        </tr>
                    @if(isset($subTotals[$loop->index]))
                        @php $st = $subTotals[$loop->index]; @endphp
                        <tr class="bf-sub-row">
                            <td colspan="{{ 8 + ($fmt->splits() ? 1 : 0) }}" class="text-right"><strong>Sub Total - {{ $st['label'] }}</strong></td>
                            <td class="text-right"><strong>{{ number_format($st['booking'], 2) }}</strong></td>
                            <td class="text-right"><strong>{{ $st['pp'] ? number_format($st['pp'], 2) : '' }}</strong></td>
                            <td class="text-right"><strong>{{ number_format($st['total'], 2) }}</strong></td>
                            <td colspan="{{ 1 + count($fmt->extraColumns()) + 1 }}"></td>
                        </tr>
                    @endif
                    @empty
                        <tr>
                            <td class="text-center" colspan="{{ 13 + $fmt->addedColumns() }}">No item found.</td>
                        </tr>
                    @endforelse
                    <tr class="bf-grand-row">
                        <td colspan="{{ 10 + ($fmt->splits() ? 1 : 0) }}" class="text-right">Grand Total</td>
                        <td class="text-right bf-grand-total">{{ $totalQty ? number_format($totalQty, 2) : '' }}</td>
                        <td colspan="{{ 2 + count($fmt->extraColumns()) }}"></td>
                    </tr>
                </tbody>
            </table>

            <div class="bf-notes-box">
                <h3>Notes / Instructions</h3>
                <ol>
                    @foreach($notes as $note)
                        @if(trim((string) $note) !== '')
                            <li>{{ $note }}</li>
                        @endif
                    @endforeach
                </ol>
            </div>

            <div class="bf-footer-note">Generated from HAPL Threadloop Supply Chain Booking Generate module - PO {{ $poNo }}</div>
        </div>
    </div>

    @if($canEditThisPreview)
        @php
            $generateLabel = $adminEditMode
                ? 'Save PO Edit'
                : ($regenerateMode ? 'Re-generate PO' : ($batchMode ? 'Generate PO for Selected Orders' : 'Generate PO'));
            $generateIcon = $regenerateMode ? 'bi-arrow-repeat' : 'bi-check2-circle';
            $loadingLabel = $adminEditMode ? 'Saving PO...' : ($regenerateMode ? 'Re-generating PO...' : 'Generating PO...');
            $footerHelp = $batchMode
                ? 'One PO number will be generated for all selected orders.'
                : 'Please review all booking details before generating PO.';
        @endphp
        <div class="bf-action-footer no-print">
            <div class="bf-action-footer-help">
                <i class="bi bi-info-circle" aria-hidden="true"></i>
                <span>{{ $footerHelp }}</span>
            </div>
            <div class="bf-action-footer-buttons">
                @if(! $regenerateMode && ! $adminEditMode && ! empty($draftRows ?? []))
                    <button type="button" class="btn btn-outline-primary preview-save-draft-btn"
                            data-url="{{ route($bookingRoutePrefix.'.draft.save') }}" data-rows="{{ implode(',', $draftRows) }}">
                        <i class="bi bi-bookmark-check me-1" aria-hidden="true"></i>Save Draft
                    </button>
                @endif
                <button type="button" class="btn bf-btn-cancel booking-preview-cancel" data-bs-dismiss="modal" aria-label="Close preview">
                    <i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel
                </button>
                <button type="button"
                        class="btn bf-btn-generate preview-generate-po-btn"
                        data-url="{{ $generateUrl }}"
                        data-regenerate="{{ $regenerateMode ? '1' : '0' }}"
                        data-edit="{{ $adminEditMode ? '1' : '0' }}"
                        data-batch="{{ $batchMode ? '1' : '0' }}"
                        @if($batchMode) data-rows="{{ implode(',', $batchRowIds) }}" @endif
                        data-loading-label="{{ $loadingLabel }}"
                        aria-label="{{ $generateLabel }}">
                    <span class="bf-btn-generate-content"><i class="bi {{ $generateIcon }} me-1"></i>{{ $generateLabel }}</span>
                </button>
            </div>
        </div>
    @endif
@if($canEditThisPreview)
    </form>
@endif
</div>
