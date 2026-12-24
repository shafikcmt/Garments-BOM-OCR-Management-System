@extends('layouts.app')

@section('content')
@php
    $approvalRows = collect($approvalRows ?? []);
    $isPreview = (bool) ($isPreview ?? false);
    // A read-only print view of several existing PRAs as one sheet: laid out like
    // the create preview, but nothing can be created from it.
    $isCombined = (bool) ($isCombined ?? false);
    // Taking lines (e.g. one vendor's) off a saved PRA, or cancelling it. Any Supply
    // Chain user who can see the PRA may; the PRA must still be changeable.
    $canChangeLines = ! $isPreview && ! $isCombined && $paymentRequest->exists
        && auth()->user()?->hasRole('supply_chain')
        && $paymentRequest->linesCannotChangeReason() === null;
    $budgetCheck = $budgetCheck ?? ['exceeded' => false, 'lines' => []];
    $canOverrideBudget = (bool) ($canOverrideBudget ?? false);
    $bookingPoIds = collect($bookingPoIds ?? [])->filter()->unique()->values();
    $list = fn ($values, $fallback = '-') => collect($values ?? [])->map(fn ($v) => trim((string) $v))->filter()->take(5)->implode(', ') ?: $fallback;
    $money = fn ($value) => number_format((float) $value, 2);
    $paymentRequiredDate = $summary['earliest_payment_required_date'] ?? null;
    if (! $paymentRequiredDate) {
        $snapshotRequiredDate = data_get($paymentRequest->data ?? [], 'payment_required_date');
        $paymentRequiredDate = $snapshotRequiredDate ? \Illuminate\Support\Carbon::parse($snapshotRequiredDate) : null;
    }
    $paymentRequiredInput = $paymentRequiredInput ?? ($paymentRequiredDate ? optional($paymentRequiredDate)->format('Y-m-d') : \App\Support\PaymentRequestSettings::defaultPaymentRequiredDate()->toDateString());
    $budgetBlock = collect($budgetBlock ?? []);
    // A departmental PRA is signed by whoever actually acted, so the screen must
    // read the same per-PRA blocks the PDF does. A legacy PRA keeps the STATIC
    // configured officers it has always shown here, untouched — note that this
    // differs from what its own PDF renders, a pre-existing screen/PDF mismatch
    // that predates this work and is deliberately not changed under a
    // departmental-flow task.
    // BY FLOW, NOT BY exists. The create preview is an unsaved model that
    // preview() stamps with the flow the PRA will be born into, so it prints
    // the same four blocks the saved PRA will — an `exists` guard here sent a
    // departmental preview to the three fixed legacy officers.
    $signatureBlocks = $paymentRequest->isDepartmentalFlow()
        ? \App\Support\PaymentRequestSettings::signatureBlocksFor($paymentRequest, false)
        : \App\Support\PaymentRequestSettings::signatureBlocks(false);
    $completionLine = $paymentRequest->exists
        ? \App\Support\PaymentRequestSettings::completionLineFor($paymentRequest)
        : null;
    // Null until the Accounts Team check (step 4), and always null on a legacy
    // PRA — which then prints the blank box exactly as it always has.
    $ocrCheck = $paymentRequest->exists
        ? \App\Support\PaymentRequestSettings::ocrCheckFor($paymentRequest)
        : null;
    $logoPath = public_path('images/humana-logo.png');
    $logoData = null;
    if (file_exists($logoPath)) {
        $logoData = 'data:image/png;base64,' . base64_encode(file_get_contents($logoPath));
    }
@endphp

<style>
    .pra-wrap { background:#f3f6fb; }
    .pra-toolbar { position:sticky; top:0; z-index:5; background:rgba(243,246,251,.94); backdrop-filter:blur(6px); padding-top:.75rem; }
    .pra-toolbar-card { background:#fff; border:1px solid #e4ebf7; border-radius:18px; padding:12px 14px; box-shadow:0 10px 28px rgba(15,23,42,.08); }
    .pra-back-btn { height:36px; display:inline-flex; align-items:center; gap:6px; border-radius:10px; padding:0 13px; font-weight:700; color:#0f172a; background:#fff; border:1px solid #d8e1ef; text-decoration:none; }
    .pra-back-btn:hover { color:#0b1d5b; background:#f8fbff; border-color:#b9c8df; }
    .pra-preview-badge { display:inline-flex; align-items:center; gap:6px; border-radius:999px; padding:8px 12px; background:#fff3cd; color:#7a4b00; font-size:12px; font-weight:800; }
    .pra-preview-help { color:#64748b; font-size:13px; font-weight:600; }
    .pra-date-panel { display:flex; align-items:flex-end; justify-content:flex-end; flex-wrap:wrap; gap:10px; }
    .pra-date-panel label { font-size:11px; font-weight:800; color:#0b1d5b; margin-bottom:5px; letter-spacing:.03em; }
    .pra-date-panel .form-control { height:36px; min-width:154px; border-radius:10px; border-color:#d4deef; font-size:13px; font-weight:600; }
    .pra-toolbar-btn { height:36px; display:inline-flex; align-items:center; justify-content:center; gap:6px; border-radius:10px; padding:0 14px; font-size:12px; font-weight:800; white-space:nowrap; transition:transform .12s ease, box-shadow .12s ease; }
    .pra-toolbar-btn:not(:disabled):hover { transform:translateY(-1px); box-shadow:0 6px 14px rgba(15,23,42,.14); }
    .pra-toolbar-btn:disabled { opacity:.6; cursor:not-allowed; box-shadow:none; transform:none; }
    .pra-toolbar-btn i { font-size:14px; line-height:1; }
    .pra-toolbar-btn-update { min-width:120px; }
    .pra-toolbar-btn-create { min-width:120px; }
    @media (max-width: 991.98px) { .pra-date-panel { justify-content:flex-start; } .pra-toolbar-card { align-items:flex-start !important; } }
    .pra-sheet { background:#fff; color:#000b6f; padding:26px 28px 34px; min-width:1120px; box-shadow:0 12px 36px rgba(15,23,42,.12); border:1px solid #e6ebf4; }
    .pra-logo-text { font-size:30px; line-height:.95; letter-spacing:.08em; font-weight:600; color:#000b6f; }
    .pra-logo-small { font-size:9px; letter-spacing:.06em; font-weight:700; margin-left:58px; }
    .pra-company { font-size:11px; letter-spacing:.08em; font-weight:700; margin-top:16px; }
    .pra-title { font-size:32px; line-height:1; font-weight:800; letter-spacing:.02em; color:#000b6f; text-align:center; }
    .pra-request-no { font-size:15px; margin-top:8px; text-align:center; color:#000b6f; letter-spacing:.04em; }
    .pra-date { font-size:13px; font-weight:700; text-align:right; color:#000b6f; }
    .pra-date-value { font-weight:800; white-space:nowrap; margin-left:6px; }
    .pra-check-box { border:1px solid #4a5cb2; border-radius:3px; min-height:102px; padding:15px 16px; font-size:13px; color:#000b6f; }
    .pra-mini-box { display:inline-block; width:16px; height:16px; text-align:center; font-size:14px; line-height:15px; font-weight:700; color:#000b6f; border:1px solid #91a1d0; vertical-align:middle; margin:0 7px 0 18px; }
    .pra-info-card { padding-top:1rem; }
    .pra-info { font-size:13px; line-height:2.05; font-weight:700; color:#000b6f; }
    .pra-note { font-size:12px; line-height:1.45; font-weight:700; color:#000b6f; }
    .pra-total { font-size:18px; font-weight:800; text-align:right; color:#000b6f; margin-bottom:10px; }
    .pra-table { color:#101828; border-color:#e5e7eb; table-layout:fixed; width:100%; }
    {{-- The explicit line-height on tbody td matters: without it the cell
         inherits Bootstrap's body 1.5, which at 11px is ~16.5px of text in a
         row that only ever holds one line. That, more than the padding, is what
         made a 12-row PRA look airy on screen and spill over one page in print. --}}
    .pra-table thead th { background:#000b6f; color:#fff; border-color:#33439e; font-size:10px; line-height:1.2; padding:6px 5px; text-align:center; vertical-align:middle; word-break:break-word; overflow-wrap:break-word; }
    .pra-table tbody td { font-size:11px; line-height:1.35; padding:5px 6px; border-color:#e7eaf1; vertical-align:top; word-break:break-word; overflow-wrap:break-word; }
    .pra-table tfoot td { background:#eaf0fb; color:#000b6f; font-size:14px; font-weight:800; padding:7px 6px; border-color:#e7eaf1; }
    .pra-table td.text-end, .pra-table th.text-end, .pra-table tfoot td.text-end { white-space:nowrap; }
    {{-- The merged Style cell centres against the block it spans; every other
         body cell stays top-aligned. --}}
    .pra-table tbody td.pra-style-cell { vertical-align:middle; font-weight:600; }
    {{-- 11 columns summing to 100, mirrored by .w-* in approval_pdf.blade.php -
         the two tables are compared side by side and must not drift.

         Room for Budget came from the three DATE columns (IHOD, PCD, Ex Mill),
         which hold exactly "01-Aug-26" and can never wrap, rather than from a
         flat 1% off everything: the free-text columns wrap when squeezed, and a
         wrapped cell makes the whole row taller, which is what costs pages in
         print. See the fuller note in approval_pdf.blade.php. --}}
    .c-vendor { width:12%; } .c-style { width:8%; } .c-pcd { width:7%; } .c-term { width:9%; } .c-po { width:9%; }
    .c-pi { width:9%; } .c-type { width:8%; } .c-cship { width:7%; } .c-exmill { width:7%; }
    .c-budget { width:7%; } .c-amount { width:9%; } .c-saving { width:8%; }
    .pra-sign-area { margin-top:52px; color:#000b6f; }
    .pra-sign-title { font-size:13px; font-weight:800; margin-bottom:10px; }
    .pra-sign-text { font-size:13px; height:64px; margin-bottom:0; display:flex; align-items:flex-end; padding-bottom:6px; }
    .pra-sign-space { height:64px; display:flex; align-items:flex-end; }
    .pra-sign-line { border-bottom:1px solid #000b6f; height:1px; }
    .pra-sign-sep { border-left:1px solid #8d9bd3; }
    .pra-sign-img { max-height:54px; max-width:100%; object-fit:contain; display:block; margin-bottom:6px; }
    .pra-sign-meta { font-size:12px; line-height:1.35; margin-top:6px; color:#000b6f; }
    .pra-sign-meta .pra-sign-name { font-weight:800; }
    {{-- ON-SCREEN LOOK ONLY (@media screen): square aligned boxes, grouped info, a clear total.
         Print and the PDF keep their own fixed format, so nothing here touches them. --}}
    @media screen {
        /* Square, aligned boxes: every box shares the same border, no rounded shapes. */
        .pra-sheet { border-radius:0; border:1px solid #d9e0ee; border-top:4px solid #000b6f; box-shadow:0 4px 18px rgba(15,23,42,.06); padding:28px 32px 36px; }
        .pra-title { font-size:28px; letter-spacing:.01em; }
        .pra-request-no { display:block; margin:8px 0 0; padding:0; border-radius:0; background:none; font-size:12px; font-weight:600; letter-spacing:.02em; }
        .pra-company { margin-top:10px; color:#475569; }
        .pra-date { color:#334155; font-weight:600; }
        .pra-date-value { color:#000b6f; font-weight:800; }
        .pra-info-card, .pra-check-box { height:100%; border:1px solid #cfd8ec; border-radius:0; background:#fafbfe; padding:14px 18px; min-height:0; }
        .pra-info { background:none; border:0; padding:0; margin:0 !important; line-height:1.95; }
        .pra-note { background:none; border:0; border-top:1px dashed #cfd8ec; border-radius:0; padding:8px 0 0; color:#475569; font-weight:600; display:block; }
        .pra-mini-box { border-radius:0; border-color:#9fb0dd; }
        .pra-total { display:block; margin:0 0 10px 0; padding:9px 16px; border-radius:0; background:#eef3ff; border:1px solid #cfd8ec; font-size:17px; text-align:right; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table th, .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table td, .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tr { border-radius:0 !important; box-shadow:none !important; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table { border-collapse:collapse !important; border-spacing:0 !important; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table thead th { white-space:normal !important; letter-spacing:0 !important; overflow-wrap:normal !important; word-break:normal !important; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tbody td { background:#fff !important; border:1px solid #e3e9f5 !important; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tbody tr:hover > td { background:#f3f6fd !important; }
        .pra-table thead th { font-weight:700; letter-spacing:.04em; padding:9px 6px; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tbody td { padding:8px 7px !important; font-size:12px !important; font-variant-numeric:tabular-nums; }
        .pra-sign-area { margin-top:44px; padding-top:6px; }
        .pra-sign-title { text-transform:uppercase; letter-spacing:.05em; font-size:11px; color:#475569; }
    }
    @media print {
        body { background:#fff !important; }
        .pra-toolbar, .sidebar, nav, header, .pra-no-print { display:none !important; }
        .content-wrapper, main, .pra-wrap { margin:0 !important; padding:0 !important; background:#fff !important; }
        .pra-sheet { min-width:0; width:100%; box-shadow:none; border:0; padding:8px; }
        .table-responsive { overflow:visible !important; }
        .pra-table { width:100% !important; table-layout:fixed; }
        .pra-table thead th { font-size:8.5px; line-height:1.15; padding:3px 3px; }
        .pra-table tbody td { font-size:8.5px; line-height:1.15; padding:2.5px 3px; }
        .pra-table tfoot td { font-size:10px; padding:4px 3px; }

        {{-- THE HEADER AND SIGNATURE CHROME, WHICH THIS BLOCK USED TO IGNORE.
             Only the table was ever shrunk for print, so the Buyer/Season block,
             OCR box, title, Total line and signature area all printed at their
             full on-screen size and together ate most of the page. That is why a
             12-row PRA spilled onto a second sheet even though the table itself
             was already compact. These are print-only overrides — the on-screen
             layout is untouched. Font sizes here shrink only for the CHROME; the
             table's own text is left readable. --}}
        .pra-title { font-size:22px; }
        .pra-request-no { font-size:11px; margin-top:4px; }
        .pra-company { margin-top:8px; }
        .pra-logo-text { font-size:22px; }
        .pra-sheet .row.mb-3 { margin-bottom:.4rem !important; }
        .pra-info { font-size:11px; line-height:1.6; }
        .pra-info.mt-3, .pra-note.mt-3 { margin-top:.4rem !important; }
        .pra-note { font-size:10px; }
        .pra-check-box { min-height:66px; padding:9px 11px; font-size:10.5px; }
        .pra-check-box .mb-3 { margin-bottom:.5rem !important; }
        .pra-total { font-size:13px; margin-bottom:6px; }
        .pra-sign-area { margin-top:22px; }
        .pra-sign-title { font-size:10.5px; margin-bottom:6px; }
        .pra-sign-text { font-size:10.5px; height:44px; margin-bottom:0; padding-bottom:4px; }
        .pra-sign-space { height:44px; }
        .pra-sign-img { max-height:38px; }
        .pra-sign-meta { font-size:9.5px; }

        {{-- A table that does break onto a second page must not tear a row in
             half or lose its header — multi-page is acceptable, cut rows are not. --}}
        .pra-table tr, .pra-sign-area { page-break-inside:avoid; }
        .pra-table thead { display:table-header-group; }

        {{-- PRINT TABLE = THE PDF'S TABLE. The app-wide table style (pill rows, soft
             shadows, nowrap headers) leaked into print: headers collided
             ("CONSOLIDATOR PI" over "ITEM NAME") and rows printed as rounded pills.
             Flat bordered grid, wrapping headers, light-blue header like the PDF. --}}
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table thead th {
            background:#e3ebf8 !important; color:#000b6f !important; border:1px solid #8ea0d4 !important; border-radius:0 !important;
            box-shadow:none !important; text-transform:none !important; letter-spacing:0 !important; white-space:normal !important;
            word-break:normal !important; overflow-wrap:anywhere !important; hyphens:auto; font-weight:700 !important; vertical-align:middle !important;
            -webkit-print-color-adjust:exact; print-color-adjust:exact;
        }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tbody td {
            background:#fff !important; border:1px solid #e2e6ef !important; border-radius:0 !important; box-shadow:none !important;
            text-align:center; vertical-align:middle !important; color:#111827 !important; font-size:8.5px !important; line-height:1.15 !important; padding:2.5px 3px !important;
        }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table thead th { font-size:8.5px !important; line-height:1.15 !important; padding:3px 3px !important; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tbody td.text-end { text-align:right; }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table tfoot td {
            background:#eaf0fb !important; border:1px solid #e2e6ef !important; border-radius:0 !important; box-shadow:none !important;
            -webkit-print-color-adjust:exact; print-color-adjust:exact;
        }
        .content .table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table.pra-table { border-collapse:collapse !important; border-spacing:0 !important; }
        .pra-sheet { border:0 !important; border-radius:0 !important; box-shadow:none !important; }
        .pra-info-card, .pra-check-box { border:1px solid #4a5cb2 !important; border-radius:0 !important; background:#fff !important; padding:8px 11px !important; }
        .pra-info-card { border:0 !important; padding:0 !important; }
        .pra-note, .pra-total { background:none !important; border:0 !important; border-radius:0 !important; padding:0 !important; }
        .pra-request-no { background:none !important; }

        @page { size: A4 landscape; margin:8mm; }
    }
</style>

<div class="pra-wrap py-3">
    <div class="container-fluid">
        <div class="pra-toolbar mb-3">
            <div class="pra-toolbar-card d-flex flex-wrap justify-content-between align-items-center gap-3">
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="{{ route('supply_chain.payment_requests.index', $isPreview && ! $isCombined ? [] : ['tab' => 'requests']) }}" class="pra-back-btn">← Back</a>
                    @if($isCombined)
                        <span class="pra-preview-badge"><i class="bi bi-eye" aria-hidden="true"></i> Combined View</span>
                        <span class="pra-preview-help">Several PRAs on one sheet for printing. Nothing is created or changed.</span>
                    @elseif($isPreview)
                        <span class="pra-preview-badge"><i class="bi bi-eye" aria-hidden="true"></i> Preview Mode</span>
                        <span class="pra-preview-help">Review the Payment Required Date, then click Create PRA to generate the approval.</span>
                        @if(($vendorCount ?? 1) > 1)
                            <span class="badge rounded-pill bg-info-subtle text-info-emphasis border border-info-subtle">Multi Vendor PRA &middot; {{ $vendorCount }} vendors</span>
                        @endif
                    @endif
                </div>

                @if($isCombined)
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" onclick="window.print()" class="btn btn-outline-primary rounded-pill"><i class="bi bi-printer me-1" aria-hidden="true"></i>Print</button>
                        <a href="{{ route('supply_chain.payment_requests.combined_pdf', ['ids' => $combinedIdsList]) }}" target="_blank" rel="noopener" class="btn btn-outline-danger rounded-pill"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF Preview</a>
                        <a href="{{ route('supply_chain.payment_requests.combined_excel', ['ids' => $combinedIdsList]) }}" class="btn btn-success rounded-pill"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel Download</a>
                    </div>
                @elseif($isPreview)
                    <div class="pra-date-panel">
                        <div>
                            <label for="paymentRequiredPreviewDate">Payment Require Date</label>
                            <input type="date" id="paymentRequiredPreviewDate" value="{{ $paymentRequiredInput }}" class="form-control form-control-sm" required>
                        </div>

                        @if($budgetBlock->isNotEmpty())
                            <button type="button" class="btn btn-danger pra-toolbar-btn pra-toolbar-btn-create" data-bs-toggle="modal" data-bs-target="#createPraModal" title="Budget exceeded — see details">
                                <i class="bi bi-slash-circle" aria-hidden="true"></i> Budget Exceeded
                            </button>
                        @else
                            <button type="button" class="btn btn-success pra-toolbar-btn pra-toolbar-btn-create" data-bs-toggle="modal" data-bs-target="#createPraModal" title="Create the Payment Request Approval">
                                <i class="bi bi-check2-circle" aria-hidden="true"></i> Create PRA
                            </button>
                        @endif
                    </div>
                @else
                    @php
                        // The Booking PO(s) this PRA pays for, linked only where this
                        // viewer could open the screen — see BookingPoLink. Nothing
                        // for a PRA whose lines carry no booking_po_id.
                        $bookingPoLinks = \App\Support\BookingPoLink::forPaymentRequest($paymentRequest, auth()->user())
                            ->filter(fn (array $entry) => $entry['url'] !== null);
                    @endphp
                    <div class="d-flex flex-wrap gap-2">
                        @foreach($bookingPoLinks as $entry)
                            <a href="{{ $entry['url'] }}" target="_blank" rel="noopener" class="btn btn-outline-secondary rounded-pill">
                                <i class="bi bi-file-earmark-ruled me-1" aria-hidden="true"></i>Booking PO {{ $entry['po']->po_no }}
                            </a>
                        @endforeach
                        <button type="button" onclick="window.print()" class="btn btn-outline-primary rounded-pill">Print</button>
                        <a href="{{ route('supply_chain.payment_requests.download_pdf', $paymentRequest) }}" target="_blank" rel="noopener" class="btn btn-outline-danger rounded-pill">PDF Preview</a>
                        <a href="{{ route('supply_chain.payment_requests.download_excel', $paymentRequest) }}" class="btn btn-success rounded-pill">Excel Download</a>
                        @if($canChangeLines)
                            <button type="button" class="btn btn-outline-warning rounded-pill" data-bs-toggle="modal" data-bs-target="#manageLinesModal">
                                <i class="bi bi-scissors me-1" aria-hidden="true"></i>Manage Lines
                            </button>
                            <button type="button" class="btn btn-outline-danger rounded-pill" data-bs-toggle="modal" data-bs-target="#cancelPraModal">
                                <i class="bi bi-x-octagon me-1" aria-hidden="true"></i>Cancel PRA
                            </button>
                        @endif
                        <button type="button" class="btn btn-primary rounded-pill" data-bs-toggle="modal" data-bs-target="#sendEmailModal" title="Email this PRA as a PDF attachment">
                            <i class="bi bi-envelope me-1" aria-hidden="true"></i> Send Email
                        </button>
                    </div>
                @endif
            </div>
        </div>

        @if($isPreview && ($ppLines ?? collect())->isNotEmpty())
            {{-- PP QTY BILLING. PP Qty is free unless billed. The creator decides
                 per line here, the preview re-prices, and Create PRA saves the
                 choice on the PRA and in the Workspace's PP Qty Free column. --}}
            <div class="mx-auto mb-3 pra-no-print" style="max-width:1120px;">
                <form method="GET" action="{{ route('supply_chain.payment_requests.preview') }}" id="ppChoiceForm" class="card border-0 shadow-sm rounded-3">
                    @foreach($bookingPoIds as $bookingPoId)
                        <input type="hidden" name="booking_po_ids[]" value="{{ $bookingPoId }}">
                    @endforeach
                    <input type="hidden" name="payment_required_date" id="ppChoiceDate" value="{{ $paymentRequiredInput }}">
                    @if(! empty($praMode))<input type="hidden" name="pra_mode" value="{{ $praMode }}">@endif
                    <div class="card-body p-3">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="fw-bold"><i class="bi bi-calculator me-1" aria-hidden="true"></i> PP Qty billing</div>
                            <button type="submit" class="btn btn-sm btn-primary"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Update amount</button>
                        </div>
                        <div class="small text-muted mb-2">PI Amount is PI Rate &times; Materials Ordered, the same as the Workspace. PP Qty is <strong>Free</strong> (not added) unless you choose <strong>Billed</strong> for a line. When you create the PRA, your choice is saved to the Workspace and its PI Amount updates to match.</div>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead>
                                    <tr><th>PO No.</th><th>Style</th><th>Item</th><th class="text-end">Booking Qty</th><th class="text-end">PP Qty</th><th class="text-end">PI Rate</th><th>PP billing</th><th class="text-end">PI Amt (USD)</th></tr>
                                </thead>
                                <tbody>
                                    @foreach($ppLines as $pp)
                                        <tr>
                                            <td>{{ $pp['po_no'] ?: '-' }}</td>
                                            <td>{{ $pp['style'] ?: '-' }}</td>
                                            <td>{{ \Illuminate\Support\Str::limit($pp['item'] ?: '-', 40) }}</td>
                                            <td class="text-end">{{ number_format($pp['qty'], 2) }}</td>
                                            <td class="text-end">{{ number_format($pp['pp_qty'], 2) }}</td>
                                            <td class="text-end">{{ number_format($pp['rate'], 4) }}</td>
                                            <td>
                                                <select name="pp_free[{{ $pp['key'] }}]" class="form-select form-select-sm" style="min-width:110px;" aria-label="PP Qty billing">
                                                    <option value="0" {{ ! $pp['free'] ? 'selected' : '' }}>Billed</option>
                                                    <option value="1" {{ $pp['free'] ? 'selected' : '' }}>Free</option>
                                                </select>
                                            </td>
                                            <td class="text-end fw-semibold">$ {{ number_format($pp['amount'], 2) }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </form>
            </div>
        @endif

        @if($isPreview && !empty($budgetCheck['lines']))
            @php $money2 = fn ($v) => number_format((float) $v, 2); @endphp
            <div class="mx-auto mb-3" style="max-width:1120px;">
                @if($budgetCheck['exceeded'])
                    <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-0">
                        <div class="d-flex align-items-start gap-2">
                            <i class="bi bi-exclamation-octagon-fill fs-5" aria-hidden="true"></i>
                            <div class="flex-grow-1">
                                <div class="fw-bold mb-1">Style budget exceeded — creating this PRA is blocked.</div>
                                <ul class="mb-0 ps-3 small">
                                    @foreach(collect($budgetCheck['lines'])->where('over', true) as $line)
                                        <li>
                                            <strong>{{ $line['style'] }}</strong>: budget ${{ $money2($line['budget']) }},
                                            already committed ${{ $money2($line['consumed']) }},
                                            this PRA adds ${{ $money2($line['new']) }}
                                            → total ${{ $money2($line['projected']) }}
                                            (<span class="fw-bold">over by ${{ $money2($line['over_by']) }}</span>).
                                        </li>
                                    @endforeach
                                </ul>
                                @unless($canOverrideBudget)
                                    <div class="small mt-1">Ask an authorised user to override, or update the style budget.</div>
                                @endunless
                            </div>
                        </div>
                    </div>
                @else
                    <div class="alert alert-success border-0 shadow-sm rounded-3 mb-0 py-2 small">
                        <i class="bi bi-check-circle me-1" aria-hidden="true"></i> Within style budget for all
                        {{ collect($budgetCheck['lines'])->count() }} budgeted style(s).
                    </div>
                @endif
            </div>
        @endif

        <div class="pra-sheet mx-auto">
            <div class="row g-0 align-items-start mb-3">
                <div class="col-3">
                    @if($logoData)
                        <img src="{{ $logoData }}" alt="Humana" style="height:62px;max-width:190px;object-fit:contain;">
                    @else
                        <div class="pra-logo-text">HUMANA</div>
                        <div class="pra-logo-small">APPARELS PVT. LTD.</div>
                    @endif
                    <div class="pra-company">HUMANA APPARELS PVT. LTD.</div>
                </div>
                <div class="col-6 pt-1">
                    <div class="pra-title">Payment Request Approval</div>
                    <div class="pra-request-no">{{ $isCombined ? 'Combined: ' . implode(' + ', data_get($paymentRequest->data, 'combined_from', [])) : ($isPreview ? 'Preview - PR number will generate after Create' : $paymentRequest->request_no) }}</div>
                </div>
                <div class="col-3">
                    <div class="pra-date mb-3">Date:&nbsp;&nbsp; {{ optional($paymentRequest->created_at)->dmy() }}</div>
                    <div class="pra-date">
                        Payment Require Date:<span class="pra-date-value">{{ $paymentRequiredDate ? optional($paymentRequiredDate)->dmy() : '-' }}</span>
                    </div>
                </div>
            </div>

            <div class="row g-3 align-items-stretch mb-3">
                <div class="col-7">
                    <div class="pra-info-card">
                        <div class="pra-info">
                            <div>Buyer <span class="d-inline-block mx-4">:</span> {{ $list($summary['buyers'] ?? [], $paymentRequest->buyer_name ?: '-') }}</div>
                            <div>Season <span class="d-inline-block mx-3">:</span> {{ $list($summary['seasons'] ?? [], $paymentRequest->season_name ?: '-') }}</div>
                            <div>Sales Contract <span class="d-inline-block mx-2">:</span> {{ $list($summary['sales_contracts'] ?? [], '-') }}</div>
                        </div>
                        <div class="pra-note mt-3">
                            * Buyer nominated supplier.<br>
                            &nbsp;&nbsp;No excess quantity has been booked.
                        </div>
                    </div>
                </div>
                <div class="col-5">
                    <div class="pra-check-box">
                        <div class="fw-bold mb-3">
                            OCR Checked:
                            <span class="pra-mini-box">{{ $ocrCheck ? '✓' : '' }}</span> Yes
                            <span class="pra-mini-box"></span> No
                        </div>
                        <div class="mb-3">Checker Name <span class="mx-3">:</span>
                            <span class="d-inline-block border-bottom fw-semibold" style="width:170px;">{{ $ocrCheck['name'] ?? '' }}</span>
                        </div>
                        <div>Date <span class="mx-5">:</span>
                            <span class="d-inline-block border-bottom fw-semibold" style="width:170px;">{{ $ocrCheck['date'] ?? '' }}</span>
                        </div>
                    </div>
                </div>
            </div>

            @if(auth()->user()?->hasAnyRole(['admin', 'supply_chain']))
                <div class="d-print-none text-end mb-1">
                    <a href="{{ route('admin.pra-extra-columns.index') }}" class="btn btn-link btn-sm text-decoration-none p-0 small">
                        <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Add column
                    </a>
                </div>
            @endif

            <div class="pra-total">Total PI Amount: $ {{ $money($summary['total_pi_amount'] ?? 0) }}</div>

@php $praExtra = \App\Support\PraExtraColumns::forRows($approvalRows); @endphp
@if($praExtra->count() > 0)
@php
    // Extra columns get their share of the width and every other column gives up a
    // proportional part, so the fixed-layout table still adds up to 100%.
    $xcW = 9; $xcTotal = 100 + $xcW * $praExtra->count();
    $baseW = ['vendor'=>12,'style'=>8,'pcd'=>7,'term'=>9,'po'=>9,'pi'=>9,'type'=>8,'cship'=>7,'exmill'=>7,'budget'=>7,'amount'=>9,'saving'=>8];
@endphp
<style>
@foreach($baseW as $k => $w) .pra-table th.c-{{ $k }} { width: {{ round($w * 100 / $xcTotal, 2) }}%; }
@endforeach
.pra-table th.c-extra { width: {{ round($xcW * 100 / $xcTotal, 2) }}%; }
</style>
@endif
            <div class="table-responsive">
                <table class="table table-bordered align-middle pra-table mb-0">
                    <thead>
                        <tr>
                            {{-- Column order is business-defined: IHOD leads,
                                 then Style / PCD / Vendor, with Pay Term moved next
                                 to Ex Mill. The width classes are semantic, so each
                                 column keeps its own width as it moves. --}}
                            {{-- Headers follow the body: centred, with the amount
                                 right-aligned. Left-aligned headers over centred
                                 values read as a misalignment. --}}
                            {{-- IHOD is this app's name for the contract shipment
                                 date everywhere else (the Booking Preview filter
                                 reads the same contract_shipment_date column), so
                                 the PRA uses it too. Same field, same value - only
                                 the label changed. --}}
                            <th class="c-cship text-center">IHOD</th>
                            <th class="c-style text-center">Style</th>
                            <th class="c-pcd text-center">PCD Date</th>
                            <th class="c-vendor text-center">Vendor</th>
                            <th class="c-po text-center">PO No.</th>
                            <th class="c-pi text-center">PI No.</th>
                            @foreach($praExtra as $xc)<th class="c-extra text-center">{{ $xc->label }}</th>@endforeach
                            {{-- Renamed from "Type". Same value: material_type, which
                                 falls back to the material description. --}}
                            <th class="c-type text-center">Item Name</th>
                            <th class="c-term text-center">Pay Term</th>
                            <th class="c-exmill text-center">Ex Mill</th>
                            {{-- The line's allocated budget, right-aligned beside
                                 PI Amt so the two money columns read down their
                                 decimal points together. --}}
                            {{-- PI Amt, then the line's Budget, then the Saving
                                 (Budget - PI Amt). The money columns sit together
                                 at the right so they read down their decimal
                                 points as one block. --}}
                            <th class="c-amount text-end">PI Amt (USD)</th>
                            <th class="c-budget text-end">Budget</th>
                            <th class="c-saving text-end">Saving</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($approvalRows as $row)
                            <tr>
                                {{-- Every body cell is centred except the amount,
                                     which stays right-aligned: a money column
                                     reads down its decimal point, and centring it
                                     would break that. --}}
                                <td class="text-center">{{ $row['contract_shipment'] ?: '-' }}</td>
                                {{-- Style prints ONCE per run of consecutive rows
                                     sharing it, as a spanning cell. A row the span
                                     already covers emits no cell at all - emitting
                                     an empty one would push every later column of
                                     that row one place right. --}}
                                @if(($row['style_rowspan'] ?? 1) > 0)
                                    <td class="text-center pra-style-cell" rowspan="{{ $row['style_rowspan'] ?? 1 }}">{{ $row['style'] ?: '-' }}</td>
                                @endif
                                <td class="text-center">{{ $row['pcd_required'] ?: '-' }}</td>
                                <td class="text-center">{{ $row['vendor_name'] ?: '-' }}</td>
                                <td class="text-center">{{ $row['material_po_number'] ?: '-' }}</td>
                                <td class="text-center">{{ $row['material_pi_number'] ?: '-' }}</td>
                                @foreach($praExtra as $xc)<td class="text-center">{{ ($row['extra'][$xc->id] ?? '') ?: '-' }}</td>@endforeach
                                {{-- Item Name prints once per run of rows sharing it (like Style). --}}
                                @if(($row['item_rowspan'] ?? 1) > 0)
                                    <td class="text-center pra-style-cell" style="font-weight:400;" rowspan="{{ $row['item_rowspan'] ?? 1 }}">{{ $row['material_type'] ?: '-' }}</td>
                                @endif
                                <td class="text-center">{{ $row['payment_term'] ?: '-' }}</td>
                                <td class="text-center">{{ $row['committed_ex_mill'] ?: '-' }}</td>
                                {{-- null means the sheet recorded no budget for
                                     this line, which prints "-" like any other
                                     empty cell. It must not become $0.00. --}}
                                <td class="text-end fw-bold">$ {{ $money($row['pi_amount'] ?? 0) }}</td>
                                <td class="text-end">{{ isset($row['budget']) ? '$ ' . $money($row['budget']) : '-' }}</td>
                                @php $rowSaving = isset($row['budget']) ? (float) $row['budget'] - (float) ($row['pi_amount'] ?? 0) : null; @endphp
                                <td class="text-end fw-semibold {{ $rowSaving !== null && $rowSaving < 0 ? 'text-danger' : '' }}">{{ $rowSaving === null ? '-' : ($rowSaving < 0 ? '-$ ' . $money(abs($rowSaving)) : '$ ' . $money($rowSaving)) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ 12 + $praExtra->count() }}" class="text-center py-5 text-muted">No payment request item found.</td></tr>
                        @endforelse
                    </tbody>
                    <tfoot>
                        {{-- Budget and Saving totals only when EVERY line has a
                             budget: the column is filled on only some rows, so a
                             partial sum would read as a real ceiling and make a
                             normal PRA look wildly over budget. Otherwise blank. --}}
                        @php $budgetDone = (bool) ($summary['budget_complete'] ?? false); $savingSum = (float) ($summary['saving_sum'] ?? 0); @endphp
                        <tr>
                            <td colspan="{{ 9 + $praExtra->count() }}">Grand Total</td>
                            <td class="text-end">$ {{ $money($summary['total_pi_amount'] ?? 0) }}</td>
                            <td class="text-end">{{ $budgetDone ? '$ ' . $money($summary['budget_sum'] ?? 0) : '' }}</td>
                            <td class="text-end {{ $budgetDone && $savingSum < 0 ? 'text-danger' : '' }}">{{ $budgetDone ? ($savingSum < 0 ? '-$ ' . $money(abs($savingSum)) : '$ ' . $money($savingSum)) : '' }}</td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            {{-- As many boxes as Admin set up, equal width (a grid, not fixed columns). --}}
            <div class="pra-sign-area" style="display:grid;grid-template-columns:repeat({{ max(1, count($signatureBlocks)) }}, minmax(0, 1fr));">
                @foreach($signatureBlocks as $i => $sign)
                    <div class="{{ $i === 0 ? 'pe-3' : ($loop->last ? 'ps-3 pra-sign-sep' : 'px-3 pra-sign-sep') }}">
                        <div class="pra-sign-title">{{ $sign['title'] }}</div>
                        @if($sign['src'])
                            <div class="pra-sign-space"><img src="{{ $sign['src'] }}" alt="{{ $sign['title'] }} signature" class="pra-sign-img"></div>
                            <div class="pra-sign-line"></div>
                            <div class="pra-sign-meta">
                                @if($sign['designation'])<div>{{ $sign['designation'] }}</div>@endif
                                <div>Signature &amp; Date</div>
                            </div>
                        @elseif(!empty($sign['pending']))
                            {{-- Named but unsigned. The caption is what keeps a
                                 name on a signature line from reading as one. --}}
                            <div class="pra-sign-text">&nbsp;</div>
                            <div class="pra-sign-line"></div>
                            <div class="pra-sign-meta">
                                @if($sign['designation'])<div>{{ $sign['designation'] }}</div>@endif
                                <div>Signature &amp; Date</div>
                            </div>
                        @elseif(!empty($sign['dynamic']) && ($sign['name'] || $sign['date']))
                            <div class="pra-sign-text">&nbsp;</div>
                            <div class="pra-sign-line"></div>
                            <div class="pra-sign-meta">
                                @if($sign['designation'])<div>{{ $sign['designation'] }}</div>@endif
                                <div>Signature &amp; Date</div>
                            </div>
                        @else
                            <div class="pra-sign-text">Signature &amp; Date</div>
                            <div class="pra-sign-line"></div>
                        @endif
                    </div>
                @endforeach
            </div>

            @if($completionLine)
                <div class="mt-3 small fw-semibold" style="color:#000b6f;">
                    Paid / Completed by: {{ $completionLine['name'] ?: '—' }}@if($completionLine['date']) on {{ $completionLine['date'] }}@endif
                </div>
            @endif
        </div>

        @if($isPreview && ! $isCombined)
            {{-- Create PRA + send for approval --}}
            <div class="modal fade" id="createPraModal" tabindex="-1" aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <div class="modal-content" style="border-radius:var(--gx-radius);">
                        <form method="POST" action="{{ route('supply_chain.payment_requests.store') }}" enctype="multipart/form-data">
                            @csrf
                            @foreach($bookingPoIds as $bookingPoId)
                                <input type="hidden" name="booking_po_ids[]" value="{{ $bookingPoId }}">
                            @endforeach
                            <input type="hidden" name="payment_required_date" id="paymentRequiredCreateDate" value="{{ $paymentRequiredInput }}">
                            @if(! empty($praMode))<input type="hidden" name="pra_mode" value="{{ $praMode }}">@endif
                            @foreach(($ppLines ?? collect()) as $pp)
                                <input type="hidden" name="pp_free[{{ $pp['key'] }}]" value="{{ $pp['free'] ? '1' : '0' }}">
                            @endforeach
                            <div class="modal-header">
                                <h5 class="modal-title"><i class="bi bi-check2-circle text-success me-1" aria-hidden="true"></i> Create Payment Request Approval</h5>
                                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                            </div>
                            <div class="modal-body">
                                @if($budgetCheck['exceeded'])
                                    <div class="alert alert-danger small">
                                        <div class="fw-bold mb-1"><i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i> Style budget exceeded</div>
                                        <div>Over budget for: {{ collect($budgetCheck['lines'])->where('over', true)->pluck('style')->implode(', ') }}.</div>
                                    </div>
                                    @if($canOverrideBudget)
                                        <div class="form-check mb-2">
                                            <input class="form-check-input" type="checkbox" name="budget_override" value="1" id="budgetOverrideChk">
                                            <label class="form-check-label fw-semibold" for="budgetOverrideChk">Override the budget block (authorised)</label>
                                        </div>
                                        <label class="form-label fw-semibold small">Override reason <span class="text-danger">*</span></label>
                                        <textarea name="budget_override_reason" rows="2" class="form-control mb-3" maxlength="1000" placeholder="Why is exceeding the budget justified?">{{ old('budget_override_reason') }}</textarea>
                                    @else
                                        <p class="small text-danger mb-3">You are not authorised to override. Ask an authorised user or update the style budget.</p>
                                    @endif
                                @endif
                                {{-- ROUTING IS AUTOMATIC ON THE DEPARTMENTAL FLOW.
                                     The checker/approver pickers below belong to
                                     the legacy flow and are not read when a PRA
                                     is created on the 6-step chain. They are
                                     removed rather than disabled: a control that
                                     posts a value nothing reads is worse than no
                                     control, and a greyed-out picker still
                                     invites the question "why can't I choose?" --}}
                                @if($createOnDepartmentalFlow ?? false)
                                    <div class="alert alert-info small mb-3">
                                        <div class="fw-semibold mb-1">Reviewers are assigned automatically</div>
                                        @php
                                            $chainResolver = app(\App\Services\PraStageResolver::class);
                                            $chainLabels = collect($chainResolver->sequences())->map(fn ($seq) => $chainResolver->definitionFor($seq)['label'])->all();
                                            $firstStepLabel = $chainLabels[0] ?? 'the first step';
                                        @endphp
                                        This PRA follows the approval chain:
                                        {{ implode(' → ', $chainLabels) }}.
                                        Each step is routed to the right people for you.
                                    </div>

                                    {{-- THE OPTIONAL PRIMARY ASSIGNEE for the first step.
                                         The options are the resolver's eligible set for
                                         this PRA's buyers and nothing else — a person who
                                         could not act on the step cannot be picked here,
                                         and store() re-checks the id against the same set.
                                         Blank means automatic, exactly as before: the whole
                                         Merchant team sees it and any of them can act.
                                         Naming someone never narrows that; it puts them
                                         first and tells them personally. --}}
                                    @php $assignees = $stepTwoAssignees ?? null; @endphp
                                    <label for="assigneeStep2" class="form-label fw-semibold mb-1">
                                        Assign {{ $firstStepLabel ?? 'the first step' }} to
                                        <span class="text-muted small fw-normal">(optional)</span>
                                    </label>
                                    @if($assignees && $assignees->isActionable())
                                        <select name="assignee_step2" id="assigneeStep2" class="form-select js-searchable">
                                            <option value="">— Automatic (anyone eligible for this step) —</option>
                                            @foreach($assignees->users as $person)
                                                <option value="{{ $person->id }}" {{ (string) old('assignee_step2') === (string) $person->id ? 'selected' : '' }}>{{ $person->name }}</option>
                                            @endforeach
                                        </select>
                                        <div class="form-text">
                                            Everyone eligible for this step can still see and act on this PRA. The person you name is
                                            shown as the primary assignee and notified directly.
                                        </div>
                                    @elseif($assignees)
                                        <div class="alert alert-warning small mb-0">{{ $assignees->problem() }}</div>
                                    @endif
                                @else
                                <p class="small text-muted mb-3">Optionally route this PRA for checking and approval. If nothing is selected, the PRA is saved without an approval request.</p>
                                @if(($approverPool ?? collect())->isEmpty())
                                    <div class="alert alert-info small mb-0">No active approvers configured. The PRA will be created without an approval request.</div>
                                @else
                                    @if(($checkerPool ?? collect())->isNotEmpty())
                                        <label class="form-label fw-semibold">Send for check to <span class="text-muted small fw-normal">(optional)</span></label>
                                        <select name="checker_id" class="form-select mb-1">
                                            <option value="">— No checker (send straight to approvers) —</option>
                                            @foreach($checkerPool as $checker)
                                                <option value="{{ $checker->id }}">{{ $checker->name }} ({{ $checker->email }})</option>
                                            @endforeach
                                        </select>
                                        <div class="form-text mb-3">The checker reviews first. Approvers are notified only after the check is complete.</div>
                                    @endif

                                    <label class="form-label fw-semibold">Send for approval to</label>
                                    <div class="d-flex flex-column gap-2" style="max-height:200px;overflow-y:auto;">
                                        @foreach($approverPool as $approver)
                                            <label class="d-flex align-items-center gap-2 border rounded-3 px-3 py-2 mb-0" style="cursor:pointer;">
                                                <input type="checkbox" class="form-check-input mt-0" name="approver_ids[]" value="{{ $approver->id }}">
                                                <span>{{ $approver->name }} <span class="text-muted small">({{ $approver->email }})</span></span>
                                            </label>
                                        @endforeach
                                    </div>
                                    <div class="form-text">All selected approvers must approve before the PRA is marked as Approved.</div>
                                @endif
                                @endif

                                <hr class="my-3">
                                <label for="praDocuments" class="form-label fw-semibold mb-1">
                                    Supporting documents <span class="text-muted small fw-normal">(optional)</span>
                                </label>
                                <input type="file" name="documents[]" id="praDocuments" class="form-control @error('documents.*') is-invalid @enderror" multiple
                                       accept=".pdf,.jpg,.jpeg,.png,.xls,.xlsx,.csv,.doc,.docx">
                                <div class="form-text">PI copy and other related files. PDF, image, Excel or Word, up to 10 files, 10 MB each.</div>
                                @error('documents') <div class="text-danger small">{{ $message }}</div> @enderror
                                @error('documents.*') <div class="text-danger small">{{ $message }}</div> @enderror
                            </div>
                            <div class="modal-footer">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-success" {{ ($budgetCheck['exceeded'] && !$canOverrideBudget) ? 'disabled' : '' }}><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Create PRA</button>
                            </div>
                        </form>
                    </div>
                </div>
            </div>
        @endif

        @unless($isPreview)
            {{-- THE DEPARTMENTAL CHAIN'S OWN STATUS CARD.
                 The legacy card below reads approvalProgress(), which describes a
                 fixed set of chosen approvers holding pending rows. A flow-2 PRA
                 has neither, so that card would tell a creator whose PRA is at
                 step 4 that it was never sent for approval. Separate data,
                 separate card, chosen by flow. --}}
            @if($paymentRequest->isDepartmentalFlow())
                @php
                    // The ACTIVE chain, plus any step switched off since that this PRA
                    // already has a decision at (so its history still shows).
                    $stepResolver = app(\App\Services\PraStageResolver::class);
                    $decisionBySeq = $departmentalDecisions->keyBy('sequence');
                    $steps = collect($stepResolver->sequences())
                        ->merge($decisionBySeq->keys())
                        ->unique()
                        ->filter(fn ($seq) => isset($stepResolver->steps()[$seq]))
                        ->sortBy(fn ($seq) => $stepResolver->steps()[$seq]['position'])
                        ->mapWithKeys(fn ($seq) => [$seq => $stepResolver->steps()[$seq]['label']])
                        ->all();
                    $isCreator = auth()->id() === $paymentRequest->created_by;
                    // Who each step is pointed at right now — the live assignment
                    // for steps still ahead, the snapshot for steps already taken.
                    $assignmentBySeq = $paymentRequest->stageAssignments->keyBy('sequence');
                @endphp
                <div class="mx-auto mt-3 pra-no-print" style="max-width:1120px;">
                    <div class="card border-0 shadow-sm rounded-3">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h6 class="fw-bold mb-0"><i class="bi bi-diagram-3 me-1" aria-hidden="true"></i> Approval Progress</h6>
                                <span class="badge rounded-pill {{ $paymentRequest->status === 'completed' ? 'bg-success-subtle text-success' : ($paymentRequest->status === 'rejected' ? 'bg-danger-subtle text-danger' : 'bg-warning-subtle text-warning-emphasis') }}">
                                    @if($departmentalStage)
                                        Step {{ app(\App\Services\PraStageResolver::class)->ordinal($departmentalStage->sequence) }} — {{ $departmentalStage->label }}
                                    @else
                                        {{ ucfirst(str_replace('_', ' ', $paymentRequest->status)) }}
                                    @endif
                                </span>
                            </div>

                            @if($departmentalStage && ! $departmentalStage->isActionable())
                                <div class="alert alert-warning border-0 small">
                                    {{ $departmentalStage->problem() }}
                                    @if(auth()->user()?->hasRole('admin') && \Illuminate\Support\Facades\Route::has('admin.pra-routing.index'))
                                        <a href="{{ route('admin.pra-routing.index') }}" class="alert-link ms-1">Open PRA Approval Routing</a>
                                    @endif
                                </div>
                            @endif

                            <div class="row g-2">
                                @foreach($steps as $seq => $label)
                                    @php
                                        $decision = $decisionBySeq->get($seq);
                                        // Secondary cue only: the step is still open to the
                                        // whole eligible team whether or not someone is named.
                                        $assignedName = $decision
                                            ? optional($decision->assignedUser)->name
                                            : optional($assignmentBySeq->get($seq)?->user)->name;
                                    @endphp
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <div class="d-flex justify-content-between align-items-start gap-2 border rounded-3 px-3 py-2">
                                            <div class="min-w-0">
                                                <div class="fw-semibold small text-slate-900">{{ $loop->iteration }}. {{ $label }}</div>
                                                <div class="small text-muted">{{ optional($decision?->approver)->name ?? '—' }}</div>
                                                @if($assignedName)
                                                    <div class="small text-muted"><i class="bi bi-person-check me-1" aria-hidden="true"></i>Assigned to {{ $assignedName }}</div>
                                                @endif
                                                @if($decision?->comment)<div class="small text-muted">{{ $decision->comment }}</div>@endif
                                            </div>
                                            @if($decision)
                                                <span class="badge rounded-pill {{ $decision->isApproved() ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger' }}">{{ ucfirst($decision->status) }}</span>
                                            @elseif($departmentalStage && $departmentalStage->sequence === $seq)
                                                <span class="badge rounded-pill bg-warning-subtle text-warning-emphasis">Waiting</span>
                                            @else
                                                <span class="badge rounded-pill bg-light text-muted border">Not yet</span>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            @if($paymentRequest->status === 'rejected' && $isCreator)
                                <div class="mt-3">
                                    <a href="{{ route('supply_chain.payment_requests.my_status') }}" class="btn btn-sm btn-primary rounded-pill px-3">
                                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Resubmit from My PRA Status
                                    </a>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @elseif(($approvalProgress['has_flow'] ?? false))
                @php
                    $stateBadge = [
                        'approved' => 'bg-success-subtle text-success',
                        'rejected' => 'bg-danger-subtle text-danger',
                        'pending_approval' => 'bg-warning-subtle text-warning-emphasis',
                        'pending_check' => 'bg-info-subtle text-info-emphasis',
                    ];
                    $decisionBadge = [
                        'approved' => 'bg-success-subtle text-success',
                        'rejected' => 'bg-danger-subtle text-danger',
                        'pending' => 'bg-warning-subtle text-warning-emphasis',
                    ];
                    $isCreator = auth()->id() === $paymentRequest->created_by;
                @endphp
                <div class="mx-auto mt-3 pra-no-print" style="max-width:1120px;">
                    <div class="card border-0 shadow-sm rounded-3">
                        <div class="card-body p-4">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                                <h6 class="fw-bold mb-0"><i class="bi bi-shield-check me-1" aria-hidden="true"></i> Approval Status</h6>
                                <span class="badge rounded-pill {{ $stateBadge[$approvalProgress['state']] ?? 'bg-secondary-subtle text-secondary' }}">{{ $approvalProgress['label'] }}</span>
                            </div>
                            <div class="row g-2">
                                @foreach($currentApprovals as $approval)
                                    <div class="col-12 col-md-6 col-xl-4">
                                        <div class="d-flex justify-content-between align-items-start gap-2 border rounded-3 px-3 py-2">
                                            <div class="min-w-0">
                                                <div class="fw-semibold small text-slate-900">
                                                    {{ optional($approval->approver)->name ?? '—' }}
                                                    <span class="badge bg-light text-muted border ms-1 fw-normal">{{ $approval->stage === \App\Models\PraApproval::STAGE_CHECK ? 'Checker' : 'Approver' }}</span>
                                                </div>
                                                @if($approval->comment)<div class="small text-muted">{{ $approval->comment }}</div>@endif
                                            </div>
                                            <span class="badge rounded-pill {{ $decisionBadge[$approval->status] ?? 'bg-secondary-subtle text-secondary' }}">{{ ucfirst($approval->status) }}</span>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                            @if($approvalProgress['state'] === 'rejected' && $isCreator)
                                <div class="mt-3">
                                    <a href="{{ route('supply_chain.payment_requests.my_status') }}" class="btn btn-sm btn-primary rounded-pill px-3">
                                        <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i> Resubmit from My PRA Status
                                    </a>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            @endif

            <div class="mx-auto mt-3 pra-no-print" style="max-width:1120px;">
                @include('partials.pra-documents')
                @include('partials.pra-removed-lines')
                @if($emailLogs->isEmpty())
                    <div class="card border-0 shadow-sm rounded-3">
                        <div class="card-body p-4">
                            <h6 class="fw-bold mb-2"><i class="bi bi-clock-history me-1" aria-hidden="true"></i> Sent Emails</h6>
                            <p class="text-muted small mb-0">No emails have been sent for this PRA yet.</p>
                        </div>
                    </div>
                @else
                    @include('partials.email-history', [
                        'emailLogs' => $emailLogs,
                        'composeModalId' => 'sendEmailModal',
                        'composeEditorId' => 'emailBodyEditor',
                        'composeInputId' => 'emailBodyInput',
                        'attachmentName' => 'PAYMENT_REQUEST_APPROVAL_' . $paymentRequest->request_no . '.pdf',
                    ])
                @endif
            </div>
        @endunless
    </div>
</div>

@if($canChangeLines)
    @php
        // Whether removing lines will send the PRA back to step 2: somebody already acted.
        $willRestart = $paymentRequest->current_sequence !== null && ($departmentalDecisions ?? collect())->isNotEmpty();
        $vendorGroups = $paymentRequest->items->groupBy(fn ($item) => $item->supplier_name ?: '-');
    @endphp
    <div class="modal fade" id="manageLinesModal" tabindex="-1" aria-labelledby="manageLinesTitle" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
            <div class="modal-content ml-modal">
                <form method="POST" action="{{ route('supply_chain.payment_requests.remove_lines', $paymentRequest) }}" id="manageLinesForm" class="d-flex flex-column" style="min-height:0;overflow:hidden;">
                    @csrf
                    <div class="modal-header ml-head">
                        <div>
                            <h5 class="modal-title mb-0" id="manageLinesTitle"><i class="bi bi-scissors me-1" aria-hidden="true"></i> Remove lines</h5>
                            <div class="small text-muted">{{ $paymentRequest->request_no }} &middot; {{ $paymentRequest->items->count() }} line(s) &middot; {{ $vendorGroups->count() }} vendor(s) &middot; $ {{ number_format((float) $paymentRequest->total_pi_amount, 2) }}</div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>

                    <div class="modal-body ml-body">
                        <div class="ml-note">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                            Tick a vendor to take all of its lines off this PRA, or open it and tick single lines. Removed lines go back to the
                            <strong>Pending PI Payment</strong> list and can be raised in a new PRA.
                        </div>
                        @if($willRestart)
                            <div class="ml-warn">
                                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                                This PRA has already been checked or approved. Removing lines changes the document, so it
                                <strong>starts again at step 2</strong> and everyone approves it again.
                            </div>
                        @endif

                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <div class="small fw-semibold text-muted text-uppercase" style="letter-spacing:.06em;">Vendors</div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" id="mlSelectAll">Select all</button>
                                <span class="text-muted">&middot;</span>
                                <button type="button" class="btn btn-sm btn-link text-decoration-none p-0" id="mlClear">Clear</button>
                            </div>
                        </div>

                        @foreach($vendorGroups as $vendorName => $vendorItems)
                            @php $vendorKey = md5((string) $vendorName); @endphp
                            <div class="ml-vendor" data-vendor="{{ $vendorKey }}">
                                <div class="ml-vendor-head">
                                    <label class="ml-check mb-0">
                                        <input type="checkbox" class="form-check-input js-vendor-all" data-vendor="{{ $vendorKey }}" aria-label="Select all lines of {{ $vendorName }}">
                                        <span class="ml-vendor-name">{{ $vendorName }}</span>
                                    </label>
                                    <span class="ml-vendor-meta">
                                        <span class="ml-count" data-count-for="{{ $vendorKey }}">0 / {{ $vendorItems->count() }}</span>
                                        <span class="ml-amount">$ {{ number_format((float) $vendorItems->sum('pi_amount'), 2) }}</span>
                                    </span>
                                    <button type="button" class="btn btn-sm btn-light ml-toggle" data-bs-toggle="collapse" data-bs-target="#mlLines{{ $loop->index }}" aria-expanded="false" aria-controls="mlLines{{ $loop->index }}">
                                        <span class="ml-toggle-text">Lines</span> <i class="bi bi-chevron-down" aria-hidden="true"></i>
                                    </button>
                                </div>
                                <div class="collapse" id="mlLines{{ $loop->index }}">
                                    <div class="ml-lines">
                                        @foreach($vendorItems as $item)
                                            <label class="ml-line">
                                                <input type="checkbox" class="form-check-input js-line" name="item_ids[]" value="{{ $item->id }}" data-vendor="{{ $vendorKey }}" data-amount="{{ (float) $item->pi_amount }}">
                                                <span class="ml-line-text">
                                                    <span class="ml-line-title">{{ $item->material_description ?: ($item->material_type ?: '-') }}@if($item->bomItem?->materialItem) <span class="badge bg-primary-subtle text-primary-emphasis">Item {{ $item->bomItem->materialItem->sku }}</span>@endif</span>
                                                    <span class="ml-line-sub">{{ $item->style_name ?: '-' }} &middot; {{ $item->po_no ?: '-' }} / {{ $item->pi_number ?: '-' }}</span>
                                                </span>
                                                <span class="ml-line-amount">$ {{ number_format((float) $item->pi_amount, 2) }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- The reason and the action stay in view while the list scrolls. --}}
                    <div class="modal-footer ml-foot">
                        <div class="w-100">
                            <label for="manageLinesReason" class="form-label small fw-semibold mb-1">Reason <span class="text-danger">*</span></label>
                            <textarea name="reason" id="manageLinesReason" rows="2" class="form-control form-control-sm" maxlength="1000" required placeholder="Why are these lines being removed? (for example: order cancelled by vendor)"></textarea>
                        </div>
                        <div class="w-100 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <div class="ml-summary" id="manageLinesSummary">Nothing ticked.</div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-danger" id="manageLinesSubmit" disabled><i class="bi bi-scissors me-1" aria-hidden="true"></i>Remove selected lines</button>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <style>
        .ml-modal { border-radius: var(--gx-radius); overflow: hidden; }
        .ml-head { background: #f7f9fd; }
        .ml-body { background: #fbfcff; }
        .ml-note { font-size: 12.5px; color: #4b5778; background: #eef3ff; border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; }
        .ml-warn { font-size: 12.5px; color: #7a4b00; background: #fff3cd; border-radius: 12px; padding: 10px 12px; margin-bottom: 10px; }
        .ml-vendor { border: 1px solid #e3e8f4; border-radius: 14px; background: #fff; margin-bottom: 8px; overflow: hidden; }
        .ml-vendor.is-picked { border-color: #f1a9a9; box-shadow: 0 0 0 2px #fde8e8; }
        .ml-vendor-head { display: flex; align-items: center; gap: 12px; padding: 10px 14px; }
        .ml-check { display: flex; align-items: center; gap: 10px; flex: 1 1 auto; min-width: 0; cursor: pointer; }
        .ml-vendor-name { font-weight: 700; color: #0f1b4d; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ml-vendor-meta { display: flex; align-items: center; gap: 10px; flex: 0 0 auto; font-size: 12px; }
        .ml-count { background: #f1f3f8; color: #4b5778; border-radius: 999px; padding: 2px 9px; font-weight: 600; }
        .ml-vendor.is-picked .ml-count { background: #fde8e8; color: #b42318; }
        .ml-amount { font-weight: 700; color: #0f1b4d; min-width: 78px; text-align: right; }
        .ml-toggle { font-size: 12px; padding: 2px 10px; }
        .ml-toggle i { transition: transform .15s ease; }
        .ml-toggle[aria-expanded="true"] i { transform: rotate(180deg); }
        .ml-lines { border-top: 1px solid #eef1f8; max-height: 240px; overflow-y: auto; background: #fbfcff; }
        .ml-line { display: flex; align-items: center; gap: 10px; padding: 8px 14px; margin: 0; cursor: pointer; border-bottom: 1px solid #f0f2f8; }
        .ml-line:last-child { border-bottom: 0; }
        .ml-line:hover { background: #f4f7ff; }
        .ml-line-text { flex: 1 1 auto; min-width: 0; display: flex; flex-direction: column; }
        .ml-line-title { font-size: 13px; color: #1f2a4d; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .ml-line-sub { font-size: 11.5px; color: #6b7691; }
        .ml-line-amount { font-size: 13px; font-weight: 700; color: #0f1b4d; white-space: nowrap; }
        .ml-foot { flex-direction: column; align-items: stretch; gap: 10px; background: #fff; border-top: 1px solid #e3e8f4; }
        .ml-summary { font-size: 12.5px; color: #4b5778; font-weight: 600; }
        .ml-summary.is-active { color: #b42318; }
    </style>

    <div class="modal fade" id="cancelPraModal" tabindex="-1" aria-labelledby="cancelPraTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content" style="border-radius:var(--gx-radius);">
                <form method="POST" action="{{ route('supply_chain.payment_requests.cancel', $paymentRequest) }}">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="cancelPraTitle"><i class="bi bi-x-octagon text-danger me-1" aria-hidden="true"></i> Cancel {{ $paymentRequest->request_no }}</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">All {{ $paymentRequest->items->count() }} line(s) come off this PRA, which is then closed as <strong>Cancelled</strong>. The lines go back to the Pending PI Payment list and can be raised again.</p>
                        <label for="cancelPraReason" class="form-label fw-semibold mb-1">Reason <span class="text-danger">*</span></label>
                        <textarea name="reason" id="cancelPraReason" rows="2" class="form-control" maxlength="1000" required></textarea>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Keep PRA</button>
                        <button type="submit" class="btn btn-danger"><i class="bi bi-x-octagon me-1" aria-hidden="true"></i>Cancel PRA</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endif

@unless($isPreview)
<div class="modal fade" id="sendEmailModal" tabindex="-1" aria-labelledby="sendEmailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content" style="border-radius:var(--gx-radius);overflow:hidden;">
            <form method="POST" action="{{ route('supply_chain.payment_requests.email', $paymentRequest) }}"
                  style="display:flex;flex-direction:column;min-height:0;overflow:hidden;">
                @csrf
                <div class="modal-header">
                    <h5 class="modal-title" id="sendEmailModalLabel"><i class="bi bi-envelope me-1" aria-hidden="true"></i> Send Payment Request Approval</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" style="flex:1 1 auto;overflow-y:auto;min-height:0;">
                    <div class="alert alert-info border-0 small py-2">
                        <i class="bi bi-paperclip me-1" aria-hidden="true"></i> The official PRA PDF (<strong>{{ $paymentRequest->request_no }}</strong>) will be attached automatically.
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">From</label>
                        <input type="email" name="from" class="form-control" maxlength="255"
                               value="{{ old('from', $emailDefaults['from']) }}"
                               placeholder="your@email.com">
                        <div class="form-text">Used as the Reply-To address. Pre-filled with your email; you can change it.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">To <span class="text-danger">*</span></label>
                        <input type="text" name="to" class="form-control" required value="{{ old('to', $emailDefaults['to']) }}"
                               placeholder="name@example.com, another@example.com">
                        <div class="form-text">Separate multiple recipients with commas.</div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Cc</label>
                        <input type="text" name="cc" class="form-control" value="{{ old('cc', $emailDefaults['cc']) }}"
                               placeholder="optional, comma separated">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">Subject <span class="text-danger">*</span></label>
                        <input type="text" name="subject" class="form-control" maxlength="255" required
                               value="{{ old('subject', $emailDefaults['subject']) }}">
                    </div>

                    <div class="mb-1">
                        <label class="form-label fw-semibold">Message <span class="text-danger">*</span></label>
                        <div class="btn-toolbar mb-2" role="toolbar" aria-label="Formatting">
                            <div class="btn-group btn-group-sm" role="group">
                                <button type="button" class="btn btn-light border" data-rt-cmd="bold"><i class="bi bi-type-bold me-1" aria-hidden="true"></i>Bold</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="italic"><i class="bi bi-type-italic me-1" aria-hidden="true"></i>Italic</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="underline"><i class="bi bi-type-underline me-1" aria-hidden="true"></i>Underline</button>
                                <button type="button" class="btn btn-light border" data-rt-cmd="insertUnorderedList"><i class="bi bi-list-ul me-1" aria-hidden="true"></i>List</button>
                            </div>
                        </div>
                        <div id="emailBodyEditor" class="form-control" contenteditable="true"
                             style="height:220px;max-height:40vh;overflow-y:auto;font-size:14px;line-height:1.6;">{!! old('body', $emailDefaults['body']) !!}</div>
                        <textarea name="body" id="emailBodyInput" class="d-none" required>{{ old('body', $emailDefaults['body']) }}</textarea>
                        <div class="form-text">Pre-filled from the admin template. Edit the text directly — formatting is kept in the email.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i> Send</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endunless
@endsection

@section('scripts')
@if($canChangeLines ?? false)
<script>
    // Manage Lines: ticking a vendor ticks its lines; each vendor shows "picked / total";
    // the footer summary says what would be removed and the new total.
    document.addEventListener('DOMContentLoaded', function () {
        const form = document.getElementById('manageLinesForm');
        if (!form) return;

        const lines = Array.from(form.querySelectorAll('.js-line'));
        const vendors = Array.from(form.querySelectorAll('.js-vendor-all'));
        const summary = document.getElementById('manageLinesSummary');
        const submit = document.getElementById('manageLinesSubmit');
        const total = lines.reduce(function (sum, c) { return sum + Number(c.dataset.amount || 0); }, 0);
        const money = function (n) { return '$' + Number(n || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };

        const refresh = function () {
            const picked = lines.filter(function (c) { return c.checked; });
            const removed = picked.reduce(function (sum, c) { return sum + Number(c.dataset.amount || 0); }, 0);

            vendors.forEach(function (box) {
                const mine = lines.filter(function (c) { return c.dataset.vendor === box.dataset.vendor; });
                const mineOn = mine.filter(function (c) { return c.checked; }).length;
                box.checked = mine.length > 0 && mineOn === mine.length;
                box.indeterminate = mineOn > 0 && mineOn < mine.length;

                const counter = form.querySelector('[data-count-for="' + box.dataset.vendor + '"]');
                if (counter) counter.textContent = mineOn + ' / ' + mine.length;
                const card = form.querySelector('.ml-vendor[data-vendor="' + box.dataset.vendor + '"]');
                if (card) card.classList.toggle('is-picked', mineOn > 0);
            });

            submit.disabled = picked.length === 0;
            summary.classList.toggle('is-active', picked.length > 0);
            summary.textContent = picked.length === 0
                ? 'Nothing ticked.'
                : (picked.length === lines.length
                    ? 'All ' + picked.length + ' lines ticked: the PRA will be cancelled.'
                    : picked.length + ' line(s) · ' + money(removed) + ' removed · new total ' + money(total - removed));
        };

        vendors.forEach(function (box) {
            box.addEventListener('change', function () {
                lines.filter(function (c) { return c.dataset.vendor === box.dataset.vendor; })
                    .forEach(function (c) { c.checked = box.checked; });
                refresh();
            });
        });
        lines.forEach(function (c) { c.addEventListener('change', refresh); });
        document.getElementById('mlSelectAll').addEventListener('click', function () { lines.forEach(function (c) { c.checked = true; }); refresh(); });
        document.getElementById('mlClear').addEventListener('click', function () { lines.forEach(function (c) { c.checked = false; }); refresh(); });
        refresh();
    });
</script>
@endif
@if($isPreview && ($createOnDepartmentalFlow ?? false))
    {{-- The searchable dropdown used across the app (Bookings, Store forms).
         Loaded only on the departmental create preview: the legacy modal has no
         .js-searchable control and must not pick up a library it never used. --}}
    @include('store.stock._searchable')
@endif
@if($isPreview)
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const previewDate = document.getElementById('paymentRequiredPreviewDate');
        const createDate = document.getElementById('paymentRequiredCreateDate');

        if (previewDate && createDate) {
            // Keep the Create form's date in sync with the picker so whatever
            // date the user selects is used directly on "Create PRA" — no
            // separate apply/update step needed.
            const syncDate = function () { createDate.value = previewDate.value; };
            previewDate.addEventListener('change', syncDate);
            previewDate.addEventListener('input', syncDate);
            syncDate();

            // The PP Qty form reloads the preview, so it must carry the picked date.
            const ppDate = document.getElementById('ppChoiceDate');
            if (ppDate) {
                previewDate.addEventListener('change', function () { ppDate.value = previewDate.value; });
                previewDate.addEventListener('input', function () { ppDate.value = previewDate.value; });
                ppDate.value = previewDate.value;
            }

            // Final safety: re-sync when the Create modal opens.
            const createModal = document.getElementById('createPraModal');
            if (createModal) {
                createModal.addEventListener('show.bs.modal', syncDate);
            }
        }
    });
</script>
@endif

@unless($isPreview)
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const editor = document.getElementById('emailBodyEditor');
        const input = document.getElementById('emailBodyInput');

        if (editor && input) {
            const sync = function () { input.value = editor.innerHTML.trim(); };
            editor.addEventListener('input', sync);
            sync();

            document.querySelectorAll('[data-rt-cmd]').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    editor.focus();
                    document.execCommand(btn.dataset.rtCmd, false, null);
                    sync();
                });
            });

            const form = input.closest('form');
            if (form) {
                form.addEventListener('submit', sync);

                // Enter inside single-line fields (From/To/Cc/Subject) must not
                // submit the form — only an explicit Send click submits. The
                // Message editor is contenteditable, so Enter keeps inserting
                // newlines there as normal.
                form.querySelectorAll('input[type="email"], input[type="text"]').forEach(function (field) {
                    field.addEventListener('keydown', function (e) {
                        if (e.key === 'Enter') {
                            e.preventDefault();
                        }
                    });
                });
            }
        }
    });
</script>
@endunless

@if(! $isPreview && $errors->any() && old('to') !== null)
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const modalEl = document.getElementById('sendEmailModal');
        if (modalEl && window.bootstrap) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    });
</script>
@endif
@endsection
