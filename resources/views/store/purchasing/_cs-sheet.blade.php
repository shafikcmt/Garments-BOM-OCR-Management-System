{{--
    The Comparative Statement as printed: control box top right, one column group
    per supplier, the lowest unit price of each item highlighted, terms under each supplier,
    recommendation, and the three sign-off boxes. Table markup only so DomPDF
    (landscape A4) and the screen draw the same sheet.
--}}
@php
    $fmt = fn ($n) => rtrim(rtrim(number_format((float) $n, 2), '0'), '.');
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4), '0'), '.');
    $suppliers = $cs->suppliers;
    $categories = collect($cs->items)->pluck('category')->filter(fn ($c) => filled($c))->unique()->values();

    // Column widths (percent of the sheet). Numbers need little room; a supplier's name and the
    // "current supplier" text need more, so they stay on one line and the rows stay low.
    $nSup = max(1, $suppliers->count());
    // PDF only: $breakAt = index of the item that starts a fresh page (so the last few items travel with the
    // closing block); $itemsOnly = leave the closing block out (used by the controller to measure page counts).
    $compact = $compact ?? false;
    $breakAt = $breakAt ?? null;
    $itemsOnly = $itemsOnly ?? false;
    // $compact (the PDF only): smaller type and tighter cells, so fewer pages are used and a name
    // wraps less often; the screen keeps the larger type.
    // The text columns are sized from what THIS statement holds: the longest item name, unit, specification and
    // supplier text decide how wide each column is (within a minimum and maximum), and the supplier price
    // columns share whatever is left. A statement with short names gets narrow name columns; a long name
    // gets a wider column (and wraps only beyond the maximum).
    $cpp = $compact ? 0.46 : 0.52;   // percent of the sheet width taken by one character
    $pad = $compact ? 1.3 : 1.6;     // cell padding + border, in the same unit
    $longest = fn (callable $get) => (int) $cs->items->map(fn ($it) => mb_strlen(trim((string) $get($it))))->max();
    $need = fn (int $chars, float $min, float $max) => round(min($max, max($min, $chars * $cpp + $pad)), 2);
    $fixed = [
        'sl' => $need(strlen((string) $cs->items->count()), $compact ? 2.2 : 2.6, 4),
        'item' => $need($longest(fn ($it) => $it->item_name), $compact ? 9 : 10, $compact ? 20 : 19),
        'uom' => $need(max(3, $longest(fn ($it) => $it->uom)), $compact ? 3.2 : 3.8, 7),
        'qty' => $need(max(3, $longest(fn ($it) => rtrim(rtrim(number_format((float) $it->qty, 2), '0'), '.'))), $compact ? 3.2 : 3.8, 8),
        'spec' => $need($longest(fn ($it) => $it->specification), $compact ? 7 : 8, 12),
        'current' => $need($longest(fn ($it) => $it->current_supplier), $compact ? 8 : 9, $compact ? 14 : 15),
        'remarks' => $need(max(7, $longest(fn ($it) => $it->remarks)), $compact ? 4.8 : 5.5, 9),
    ];
    // Keep at least ~13% of the sheet for each supplier's three columns; shrink the text columns if needed.
    $room = 100 - 13 * $nSup;
    if (array_sum($fixed) > $room) {
        $k = $room / array_sum($fixed);
        $fixed = array_map(fn ($w) => round($w * $k, 2), $fixed);
    }
    $group = (100 - array_sum($fixed)) / $nSup;
    $wPrice = max($compact ? 3.8 : 4.4, round($group * 0.22, 1));
    $wTotal = max($compact ? 4.6 : 5.4, round($group * 0.30, 1));
    $wSpec = max(4, round($group - $wPrice - $wTotal, 1));
    // PDF only: the main table and the block holding the last items use exactly these widths, so they line up.
    $colWidths = [$fixed['sl'], $fixed['item'], $fixed['uom'], $fixed['qty'], $fixed['spec'], $fixed['current']];
    for ($k = 0; $k < $nSup; $k++) {
        array_push($colWidths, $wSpec, $wPrice, $wTotal);
    }
    $colWidths[] = $fixed['remarks'];
    $sum = array_sum($colWidths);
    $colWidths = array_map(fn ($w) => round($w * 100 / $sum, 3), $colWidths);
@endphp
<style>
    .cs-sheet { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #111; width: 100%; }
    .cs-sheet table { border-collapse: collapse; width: 100%; }
    /* The closing block (chosen total, recommendation, sign-off boxes) is never split from itself,
       so the sign-off boxes cannot land alone on a page of their own. */
    .cs-sheet table.grid { table-layout: fixed; }
    .cs-sheet tr.pb { page-break-before: always; }
    .cs-sheet tr.sigrow { page-break-inside: avoid; }
    .cs-sheet tr.sigrow td { border: 0; padding: 0; }
    .cs-sheet tr.nt td { border-top: 0; }
    .cs-sheet .join tr:first-child td { border-top: 0; }
    .cs-sheet td, .cs-sheet th { border: 1px solid #555; padding: 3px 4px; vertical-align: middle; }
    .cs-sheet th { background: #eceff3; font-weight: bold; text-align: center; }
    .cs-sheet .nb, .cs-sheet .nb td { border: 0; }
    .cs-sheet .num { text-align: right; white-space: nowrap; }
    .cs-sheet .c { text-align: center; }
    .cs-sheet .chosen { background: #d9f0df; font-weight: bold; }
    /* The lowest unit price of each item — that one cell, not the column. */
    .cs-sheet .lowest { background: #d9f0df; font-weight: bold; }
    /* The optional comment above a supplier's details. */
    .cs-sheet td.note { background: #fff4b8; font-weight: bold; }
    .cs-sheet .tot td { background: #dde3ec; font-weight: bold; }
    .cs-sheet .terms { vertical-align: top; font-size: 8px; line-height: 1.45; }
    .cs-sheet .co { font-size: 12px; font-weight: bold; }
    .cs-sheet .form { font-size: 10px; font-weight: bold; }
    .cs-sheet .logo { font-size: 20px; font-weight: bold; letter-spacing: 3px; }
    .cs-sheet .logo small { display: block; font-size: 7px; letter-spacing: 2px; font-weight: normal; }
    .cs-sheet .ctrl td { font-size: 8px; padding: 2px 5px; white-space: nowrap; }
    .cs-sheet .box { border: 1px solid #555; padding: 6px 8px; min-height: 46px; }
    .cs-sheet .sig td { border: 0; text-align: center; vertical-align: bottom; width: 33%; padding-top: 22px; }
    .cs-sheet .sig .line { display: inline-block; border-top: 1px solid #111; padding: 3px 2px 0; font-weight: bold; }
    .cs-sheet .sig .who { font-size: 8px; min-height: 22px; }
    .cs-sheet .muted { color: #666; }
    @if($compact)
    /* PDF: 7px body type (6.5px for the supplier terms), tight cells, one line per row where it fits. */
    .cs-sheet { font-size: 7px; }
    .cs-sheet td, .cs-sheet th { padding: 1.5px 3px; line-height: 1.15; }
    .cs-sheet .terms { font-size: 6.5px; line-height: 1.3; }
    .cs-sheet .ctrl td { font-size: 7px; padding: 1px 4px; }
    .cs-sheet .sig .who { font-size: 7px; }
    @endif
</style>
<div class="cs-sheet">
    <table class="nb" style="margin-bottom:6px;">
        <tr>
            <td style="width:24%;">@include('store.purchasing._logo', ['width' => 120])</td>
            <td class="c">
                <div class="co">Humana Apparels Pvt. Ltd.</div>
                <div>Gorai, Mirzapur, Tangail, Bangladesh</div>
                <div class="form">Comparative Statement &amp; PO Approval Form</div>
            </td>
            <td style="width:24%;vertical-align:top;text-align:right;">
                <table class="ctrl" align="right" style="width:auto;margin-left:auto;">
                    <tr><td>Code: {{ $cs->form_code }}</td></tr>
                    <tr><td>Issue Date: {{ $cs->form_issue_date }}</td></tr>
                    <tr><td>Version No: {{ $cs->form_version_no }}</td></tr>
                    <tr><td>Revision No: {{ $cs->form_revision_no }}</td></tr>
                    <tr><td>Date: {{ $cs->cs_date?->format('d-m-Y') }}</td></tr>
                </table>
            </td>
        </tr>
    </table>

    {{-- Two stacked lines on each side, nothing in the middle: CS No and Category on the
         left; "Prepared from ..." and Status on the top right, directly above the table. --}}
    <table style="margin-bottom:4px;" class="nb">
        <tr>
            <td style="width:40%;vertical-align:top;">
                <div>CS No: <strong>{{ $cs->cs_no }}</strong></div>
                @if($categories->isNotEmpty())
                    <div style="padding-top:2px;">Category: <strong>{{ $categories->implode(', ') }}</strong></div>
                @endif
            </td>
            <td style="width:20%;"></td>
            <td class="num" style="width:40%;vertical-align:top;text-align:right;">
                <div>Prepared from approved purchase requisition lines</div>
                <div style="padding-top:2px;">Status: <strong>{{ $cs->statusLabel() }}</strong></div>
            </td>
        </tr>
    </table>

    <table @if($compact) class="grid" @endif>
        @if($compact)<colgroup>@foreach($colWidths as $w)<col style="width:{{ $w }}%;">@endforeach</colgroup>@endif
        <thead>
            <tr>
                <th rowspan="2" style="width:{{ $fixed['sl'] }}%;">Sl. No.</th>
                <th rowspan="2" style="width:{{ $fixed['item'] }}%;">Item Name</th>
                <th rowspan="2" style="width:{{ $fixed['uom'] }}%;">UoM</th>
                <th rowspan="2" style="width:{{ $fixed['qty'] }}%;">Qty</th>
                <th rowspan="2" style="width:{{ $fixed['spec'] }}%;">Specification / Brand &amp; Model</th>
                <th rowspan="2" style="width:{{ $fixed['current'] }}%;">Current Supplier Details</th>
                @foreach($suppliers as $s)
                    <th colspan="3">{{ $s->name }}@if($s->is_recommended) *@endif</th>
                @endforeach
                <th rowspan="2" style="width:{{ $fixed['remarks'] }}%;">Remarks</th>
            </tr>
            <tr>
                @foreach($suppliers as $s)
                    <th style="width:{{ $wSpec }}%;">{{ $compact ? 'Spec / Model' : 'Specification / Model' }}</th><th style="width:{{ $wPrice }}%;">Unit Price</th><th style="width:{{ $wTotal }}%;">Total Amount</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($cs->items->values() as $i => $item)
                @include('store.purchasing._cs-item-row', ['item' => $item, 'i' => $i, 'noTop' => false, 'pageBreak' => $breakAt !== null && $i === $breakAt])
            @endforeach
        </tbody>
        @unless($itemsOnly)
        <tbody>
            @include('store.purchasing._cs-closing-rows')
            <tr class="sigrow">
                <td colspan="{{ 6 + 3 * $nSup + 1 }}">
                    @include('store.purchasing._cs-sign-block')
                </td>
            </tr>
        </tbody>
        @endunless
    </table>
</div>
