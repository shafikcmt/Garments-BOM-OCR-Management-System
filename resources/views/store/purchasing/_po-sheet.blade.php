{{--
    The Internal PO as printed: A4 portrait. Table markup only, so DomPDF and the
    screen draw the same page. The status (draft, checked, cancelled) is shown on
    the PO screen, not printed (owner, 2026-11-19). The BIN is the company's
    fixed number (config), printed whatever an older PO has stored.
--}}
@php
    $fmt = fn ($n) => number_format((float) $n, 2);
    $qty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4), '0'), '.');
    // The items table always shows at least 10 rows: the items, then blank rows.
    $rows = max(0, 10 - $order->items->count());
    $bin = \App\Support\PurchasingSettings::poDefaults()['bin_number'] ?: $order->bin_number;
    $status = $order->status;
@endphp
<style>
    .po-sheet { font-family: DejaVu Sans, Arial, sans-serif; font-size: 9.5px; color: #1f2937; }
    /* The whole order inside one frame, square, drawn tight on the body:
       no space between the frame and the content. */
    .po-sheet { border: 1px solid #6b7280; padding: 0; }
    .po-sheet table { border-collapse: collapse; width: 100%; }
    .po-sheet td, .po-sheet th { vertical-align: top; }
    .po-sheet .k { color: #6b7280; font-size: 7.5px; text-transform: uppercase; letter-spacing: .5px; display: block; margin-bottom: 2px; }
    .po-sheet .v { font-weight: bold; color: #111827; }
    .po-sheet .title { font-size: 20px; font-weight: bold; letter-spacing: 3px; color: #374151; text-align: right; }
    .po-sheet .company { font-size: 12px; font-weight: bold; color: #111827; }
    .po-sheet .rule { border-top: 1px solid #9ca3af; margin: 8px 0 10px; }
    .po-sheet .box { border: 1px solid #d1d5db; padding: 6px 8px; }
    .po-sheet .box-h { background: #f3f4f6; border: 1px solid #d1d5db; border-bottom: 0; padding: 3px 8px; font-weight: bold; font-size: 8px; text-transform: uppercase; letter-spacing: .6px; color: #374151; }
    .po-sheet .items { margin-top: 10px; }
    .po-sheet .items th { background: #e5e7eb; color: #111827; border: 1px solid #d1d5db; padding: 5px 5px; font-size: 8.5px; text-align: center; vertical-align: middle; }
    .po-sheet .items td { border: 1px solid #d1d5db; padding: 3px 5px; height: 14px; vertical-align: middle; }
    .po-sheet .items tr.alt td { background: #f9fafb; }
    .po-sheet .num { text-align: right; white-space: nowrap; }
    .po-sheet .c { text-align: center; }
    .po-sheet .totals td { padding: 4px 6px; }
    .po-sheet .items tr.total-row td.blank { border: 0; background: #fff; }
    .po-sheet .items tr.total-row td { height: 18px; padding: 4px 5px; }
    .po-sheet .grand { background: #e5e7eb; color: #111827; border: 1px solid #d1d5db; font-weight: bold; font-size: 10.5px; }
    .po-sheet .words { margin-top: 8px; padding: 6px 8px; background: #f3f4f6; border-left: 3px solid #9ca3af; }
    .po-sheet .sig td { width: 50%; padding-top: 40px; }
    .po-sheet .sig { page-break-inside: avoid; }
    /* A long PO (many items) is drawn a little tighter so the signature boxes stay on the same
       page as the items instead of moving alone to a second page. The signing space stays. */
    .po-sheet.compact .items td { padding: 2px 5px; height: 12px; }
    .po-sheet.compact .items th { padding: 3px 5px; }
    .po-sheet.compact .words { margin-top: 5px; padding: 4px 8px; }
    .po-sheet.compact .sig td { padding-top: 30px; }
    /* The signing line is only as long as its caption. */
    .po-sheet .sig .line { display: inline-block; border-top: 1px solid #111827; padding: 3px 2px 0; font-weight: bold; }
    .po-sheet .sig small { display: block; font-weight: normal; color: #6b7280; font-size: 8px; }
    .po-sheet .lh td.lbox { border: 1px solid #d1d5db; padding: 4px 8px; line-height: 1.45; vertical-align: middle; }
    .po-sheet .lh td.mbox { width: 25%; border: 1px solid #d1d5db; padding: 4px 6px; vertical-align: middle; }
    .po-sheet .lh td.gap { width: 10px; border: 0; padding: 0; }
    .po-sheet .pair td.ph { width: 50%; background: #f3f4f6; border: 1px solid #d1d5db; padding: 3px 8px; font-weight: bold; font-size: 8px; text-transform: uppercase; letter-spacing: .6px; color: #374151; }
    .po-sheet .pair td.pc { border: 1px solid #d1d5db; padding: 5px 8px; line-height: 1.45; }
    .po-sheet .pair td.gap { width: 10px; border: 0; padding: 0; }
    /* Delivery: one full-width label / value table. */
    .po-sheet .terms-pair td.cell { border: 1px solid #d1d5db; padding: 3px 8px; line-height: 1.4; vertical-align: top; }
    .po-sheet .terms-pair td.head { width: 24%; background: #f3f4f6; font-weight: bold; font-size: 8px; text-transform: uppercase; letter-spacing: .6px; color: #374151; vertical-align: middle; }
</style>
<div class="po-sheet {{ $order->items->count() > 14 ? 'compact' : '' }}">
    {{-- The title, centred. The PO's status is shown on the screen, not printed. --}}
    <div class="title" style="text-align:center;line-height:1;margin:6px 0 10px;">PURCHASE ORDER</div>

    {{-- Letterhead as ONE table so the left and right boxes always line up:
         the logo box spans the first two PO rows, the Consignee sits beside
         the third. Same 50% | 10px | 50% split as the boxes below. --}}
    <table class="lh">
        <tr>
            <td rowspan="2" class="lbox" style="width:50%;padding:0;">
                <table>
                    <tr>
                        <td style="width:118px;padding:5px 8px;vertical-align:middle;">@include('store.purchasing._logo', ['width' => 110])</td>
                        <td style="border-left:1px solid #d1d5db;padding:5px 8px;line-height:1.45;vertical-align:middle;">
                            <div class="company">Humana Apparels Pvt. Ltd</div>
                            <div>{!! nl2br(e($order->invoice_to)) !!}</div>
                        </td>
                    </tr>
                </table>
            </td>
            <td rowspan="3" class="gap"></td>
            <td class="mbox"><span class="k">PO No.</span><span class="v">{{ $order->po_no }}</span></td>
            <td class="mbox"><span class="k">Date</span><span class="v">{{ $order->po_date?->format('d-M-Y') }}</span></td>
        </tr>
        <tr>
            <td class="mbox"><span class="k">Reference No.</span><span class="v">{{ $order->reference_no ?: '-' }}</span></td>
            <td class="mbox"><span class="k">BIN</span><span class="v">{{ $bin }}</span></td>
        </tr>
        <tr>
            <td class="lbox"><span class="k">Consignee (Ship to)</span>{!! nl2br(e($order->consignee)) !!}</td>
            <td class="mbox"><span class="k">Dispatched through</span><span class="v">{{ $order->dispatched_through ?: '-' }}</span></td>
            <td class="mbox"><span class="k">Destination</span><span class="v">{{ $order->destination ?: '-' }}</span></td>
        </tr>
    </table>

    <div class="rule"></div>

    {{-- Who we buy from, and on what payment terms, side by side and always
         the same height (the Consignee is in the letterhead, under the logo). --}}
    <table class="pair">
        <tr>
            <td class="ph">Supplier (Bill from)</td><td class="gap"></td><td class="ph">Mode / Terms of Payment</td>
        </tr>
        <tr>
            <td class="pc">
                <span class="v">{{ $order->supplier_name }}</span>
                @if(filled($order->supplier_address))<br>{!! nl2br(e($order->supplier_address)) !!}@endif
                @if(filled($order->supplier_phone))<br>Call: {{ $order->supplier_phone }}@endif
            </td>
            <td class="gap"></td>
            <td class="pc">{!! nl2br(e($order->payment_terms)) !!}</td>
        </tr>
    </table>

    {{-- Terms of Delivery, full width, label on the left: a five-line
         Terms of Delivery leaves no empty box. --}}
    <table class="terms-pair" style="margin-top:8px;">
        <tr>
            <td class="cell head">Terms of Delivery</td>
            <td class="cell">
                @foreach(array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) $order->delivery_terms), fn ($l) => trim($l) !== '')) as $line)
                    {{ $line }}<br>
                @endforeach
            </td>
        </tr>
    </table>

    {{-- Items, as approved on the Comparative Statement. --}}
    <table class="items">
        <thead>
            <tr>
                <th style="width:5%;">SL</th><th>Item Description of Goods</th><th style="width:9%;">Due on</th>
                <th style="width:9%;">Qty</th><th style="width:10%;">Rate</th><th style="width:7%;">Per</th>
                <th style="width:12%;">Amount</th><th style="width:12%;">Remarks</th>
            </tr>
        </thead>
        <tbody>
            @foreach($order->items as $i => $line)
                <tr class="{{ $i % 2 ? 'alt' : '' }}">
                    <td class="c">{{ $i + 1 }}</td>
                    <td>{{ $line->item_name }}</td>
                    <td class="c">{{ $line->due_on }}</td>
                    <td class="num">{{ $qty($line->qty) }}</td>
                    <td class="num">{{ $fmt($line->rate) }}</td>
                    <td class="c">{{ strtoupper((string) $line->uom) }}</td>
                    <td class="num">{{ $fmt($line->amount) }}</td>
                    <td>{{ $line->remarks }}</td>
                </tr>
            @endforeach
            @for($r = 0; $r < $rows; $r++)
                <tr class="{{ ($order->items->count() + $r) % 2 ? 'alt' : '' }}"><td>&nbsp;</td><td></td><td></td><td></td><td></td><td></td><td></td><td></td></tr>
            @endfor
            {{-- The total in the items table itself, so it sits under Amount. --}}
            <tr class="total-row">
                <td colspan="4" class="blank"></td>
                <td colspan="2" class="grand" style="text-align:right;">TOTAL (Tk)</td>
                <td class="grand num">{{ $fmt($order->total_amount) }}</td>
                <td></td>
            </tr>
        </tbody>
    </table>

    <div class="words"><span class="k">Amount Chargeable (in words)</span><span class="v">{{ \App\Support\AmountInWords::taka($order->total_amount) }}</span></div>

    {{-- Remarks in a box of their own, numbered; an empty box still prints so
         a remark can be written in by hand. --}}
    @php($remarks = array_values(array_filter(preg_split('/\r\n|\r|\n/', (string) $order->remarks), fn ($l) => trim($l) !== '')))
    <div style="margin-top:8px;">
        <div class="box-h">Remarks</div>
        <div class="box" style="min-height:34px;line-height:1.5;">
            @foreach($remarks as $n => $remark){{ $n + 1 }}. {{ $remark }}<br>@endforeach
        </div>
    </div>

    <table class="sig">
        <tr>
            <td>
                <div style="font-size:8px;margin-bottom:2px;">{{ $order->signerName('check') }} {{ $order->checked_at?->format('d-m-Y') }}</div>
                <div class="line">{{ \App\Support\PurchasingSettings::poSignLabels()['checked'] }}</div>
                <small>For Humana Apparels Pvt Ltd.</small>
            </td>
            <td style="text-align:right;">
                <div style="font-size:8px;margin-bottom:2px;">{{ $order->signerName('authorise') }} {{ $order->authorised_at?->format('d-m-Y') }}</div>
                <div class="line">{{ \App\Support\PurchasingSettings::poSignLabels()['authorised'] }}</div>
                <small>For Humana Apparels Pvt Ltd.</small>
            </td>
        </tr>
    </table>
</div>
