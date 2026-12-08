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
    // $compact (the PDF only): smaller type and tighter cells, so fewer pages are used and a name
    // wraps less often; the screen keeps the larger type.
    $compact = $compact ?? false;
    $fixed = $compact
        ? ['sl' => 2.5, 'item' => 17, 'uom' => 3.5, 'qty' => 3.5, 'spec' => 6.5, 'current' => 13, 'remarks' => 5.5]
        : ['sl' => 3, 'item' => 15, 'uom' => 4, 'qty' => 4, 'spec' => 7, 'current' => 12, 'remarks' => 6];
    $group = (100 - array_sum($fixed)) / $nSup;
    $wPrice = max($compact ? 3.8 : 4.4, round($group * 0.22, 1));
    $wTotal = max($compact ? 4.6 : 5.4, round($group * 0.30, 1));
    $wSpec = max(4, round($group - $wPrice - $wTotal, 1));
@endphp
<style>
    .cs-sheet { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9px; color: #111; width: 100%; }
    .cs-sheet table { border-collapse: collapse; width: 100%; }
    /* The closing block (chosen total, recommendation, sign-off boxes) is never split from itself,
       so the sign-off boxes cannot land alone on a page of their own. */
    .cs-sheet .keep { page-break-inside: avoid; }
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

    <table>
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
                    <th style="width:{{ $wSpec }}%;">Specification / Model</th><th style="width:{{ $wPrice }}%;">Unit Price</th><th style="width:{{ $wTotal }}%;">Total Amount</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($cs->items as $i => $item)
                <tr>
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $item->item_name }}</td>
                    <td class="c">{{ $item->uom }}</td>
                    <td class="num">{{ $qty($item->qty) }}</td>
                    <td>{{ $item->specification }}</td>
                    <td>{{ $item->current_supplier }}</td>
                    @php
                        // The cell that is highlighted is the supplier CHOSEN for this item (the lowest
                        // price by default, or the one the committee picked by hand). An item with no
                        // choice saved yet falls back to the lowest price.
                        $prices = $suppliers->map(fn ($s) => $item->quoteFor($s->id)?->unit_price)->filter(fn ($p) => $p !== null && (float) $p > 0);
                        $lowest = $prices->isNotEmpty() ? (float) $prices->min() : null;
                        $chosenId = $item->selected_supplier_id && $suppliers->contains('id', (int) $item->selected_supplier_id) ? (int) $item->selected_supplier_id : null;
                        $chosenPrice = $chosenId ? $item->quoteFor($chosenId)?->unit_price : null;
                        $manualPick = $chosenId && $lowest !== null && $chosenPrice !== null && (float) $chosenPrice - $lowest > 0.00001;
                    @endphp
                    @foreach($suppliers as $s)
                        @php
                            $quote = $item->quoteFor($s->id);
                            $isLowest = $chosenId
                                ? $chosenId === (int) $s->id && $quote?->unit_price !== null
                                : ($lowest !== null && $quote?->unit_price !== null && abs((float) $quote->unit_price - $lowest) < 0.00001);
                        @endphp
                        <td>{{ $quote?->specification }}</td>
                        <td class="num {{ $isLowest ? 'lowest' : '' }}">{{ $quote?->unit_price !== null ? $fmt($quote->unit_price) : '' }}</td>
                        <td class="num">{{ $quote?->unit_price !== null ? $fmt($item->qty * $quote->unit_price) : '' }}</td>
                    @endforeach
                    <td>{{ $item->remarks }}@if($manualPick)<div class="muted" style="font-size:{{ $compact ? 6.5 : 8 }}px;">Chosen manually, not the lowest price.</div>@endif</td>
                </tr>
            @endforeach
            <tr class="tot">
                <td colspan="6" style="background:#fff;"></td>
                @foreach($suppliers as $s)
                    <td colspan="2" class="c">Total</td>
                    <td class="num">{{ $fmt($cs->totalFor($s)) }}</td>
                @endforeach
                <td style="background:#fff;"></td>
            </tr>
            {{-- The optional supplier comments, in a row of their own above
                 the details. Drawn only when at least one supplier has one. --}}
            @if($suppliers->contains(fn ($s) => filled($s->comment)))
                <tr>
                    <td colspan="6"></td>
                    @foreach($suppliers as $s)
                        <td colspan="3" class="terms {{ filled($s->comment) ? 'note' : '' }}">{!! nl2br(e($s->comment)) !!}</td>
                    @endforeach
                    <td></td>
                </tr>
            @endif
            <tr>
                <td colspan="6"></td>
                @foreach($suppliers as $s)
                    <td colspan="3" class="terms">
                        @if(filled($s->terms)){!! nl2br(e($s->terms)) !!}<br>@endif
                        <strong>{{ $s->name }}</strong><br>
                        @if(filled($s->address)){!! nl2br(e($s->address)) !!}<br>@endif
                        @if(filled($s->phone))Call: {{ $s->phone }}@endif
                    </td>
                @endforeach
                <td></td>
            </tr>
        </tbody>
    </table>

    {{-- The closing block: chosen total, recommendation and sign-off boxes stay together on one page. --}}
    <div class="keep">
    <table class="join">
        <tbody>
            <tr>
                <td colspan="{{ 6 + 3 * $suppliers->count() + 1 }}" class="num">Total of the suppliers chosen: <strong>{{ $fmt($cs->chosenTotal()) }}</strong>
                    <span class="muted">(highlighted = chosen supplier, the lowest price unless picked by hand; * = recommended supplier)</span></td>
            </tr>
            <tr>
                <td colspan="{{ 6 + 3 * $suppliers->count() + 1 }}" style="vertical-align:top;height:46px;padding:6px 8px;">
                    <strong><em>Recommendation From Committee Members:</em></strong><br>
                    {!! nl2br(e($cs->recommendation)) !!}
                </td>
            </tr>
        </tbody>
    </table>


    @php
        $boxes = $cs->signBoxes();
        $width = floor(100 / max(1, count($boxes)));
        $whoFor = fn ($role) => match ($role) {
            'prepared' => $cs->preparerShown() ? [$cs->preparerShown()->name, $cs->prepared_at, $cs->signatureSrc($cs->preparerShown(), $embedSignature ?? false)] : null,
            'checked' => $cs->checkerShown() ? [$cs->checkerShown()->name, $cs->checked_at, $cs->signatureSrc($cs->checkerShown(), $embedSignature ?? false)] : null,
            'approved' => $cs->approvedBy ? [$cs->approvedBy->name, $cs->approved_at, $cs->signatureSrc($cs->approvedBy, $embedSignature ?? false)] : null,
            default => null,
        };
    @endphp
    <table class="sig">
        <tr>
            @foreach($boxes as $box)
                @php $who = $whoFor($box['role']); @endphp
                <td style="width:{{ $width }}%;">
                    <div class="who">@if($who)@if($who[2])<img src="{{ $who[2] }}" alt="" style="max-height:34px;max-width:120px;display:block;margin:0 auto 1px;">@endif{{ $who[0] }}<br>{{ $who[1]?->format('d-m-Y') }}@endif</div>
                    <div class="line">{{ $box['label'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    @if(filled($cs->approver_note))
        <div class="box" style="margin-top:8px;"><strong>Approver note:</strong> {!! nl2br(e($cs->approver_note)) !!}</div>
    @endif
    </div>
</div>
