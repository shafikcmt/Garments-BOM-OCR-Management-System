@php
    $items = $bookingData['items'] ?? [];
    $notes = $bookingData['notes'] ?? [];
    $qtyNumber = function ($value) { return (float) str_replace([',', ' '], '', (string) ($value ?? 0)); };
    $fmt = \App\Support\BookingFormat::forBooking($bookingData ?? []);
    $colW = $fmt->columnWidths((array) ($items ?? []));
    $subTotals = \App\Support\BookingFormat::colourSubtotals((array) ($items ?? []));
    $lineTotalQty = function ($item) use ($qtyNumber) { return $qtyNumber($item['booking_qty'] ?? 0) + $qtyNumber($item['pp_qty'] ?? 0); };
    $totalQty = collect($items)->sum(fn ($item) => $lineTotalQty($item));
    $revisionNo = max(0, (int) ($bookingData['revision_no'] ?? 0));
    $revisionLabel = $revisionNo > 0 ? 'R-' . $revisionNo : '';
    $logoSrc = ($isPdf ?? false) ? public_path('images/humana-logo.png') : asset('images/humana-logo.png');
    $deliveryDestinationName = trim((string) ($bookingData['delivery_destination_name'] ?? ''));
    $deliveryDestinationDetails = trim((string) ($bookingData['delivery_destination_details'] ?? ''));
    $hasDeliveryDestination = $deliveryDestinationName !== '' || $deliveryDestinationDetails !== '';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PO/WO/ Booking - {{ $bookingPo->po_no }}</title>
    <style>
        tr.line-hl td { background: #fff3b0; }
        @page { size: A4 portrait; margin: 6mm; }
        * { box-sizing: border-box; }
        html, body {
            margin: 0;
            padding: 0;
            color: #111827;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.2px;
            line-height: 1.2;
        }
        body { background: #e5e7eb; }
        .print-toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            flex-wrap: wrap;
            padding: 10px 18px;
            background: #fff;
            border-bottom: 1px solid #e2e8f0;
            box-shadow: 0 2px 10px rgba(15, 23, 42, .06);
            font-family: Arial, Helvetica, sans-serif;
        }
        .print-toolbar .tb-title { font-size: 13px; font-weight: 700; color: #0f172a; }
        .print-toolbar .tb-title small { display: block; font-size: 11px; font-weight: 500; color: #64748b; }
        .print-toolbar .tb-actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .print-toolbar button,
        .print-toolbar a {
            display: inline-block;
            border: 1px solid #cbd5e1;
            border-radius: 8px;
            padding: 8px 14px;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
            background: #fff;
            text-decoration: none;
            cursor: pointer;
        }
        .print-toolbar a:hover { background: #f1f5f9; }
        .print-toolbar button.is-primary { background: #006C9D; border-color: #006C9D; color: #fff; }
        .print-toolbar button.is-primary:hover { background: #005a84; }
        .sheet {
            width: 198mm;
            min-height: 285mm;
            margin: 10px auto;
            background: #fff;
            border: 1px solid #d1d5db;
            box-shadow: 0 18px 40px rgba(15, 23, 42, .16);
            overflow: hidden;
        }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .top-table { margin-bottom: 3mm; border-bottom: 1.4px solid #006C9D; }
        .top-table td { border: 0; padding: 2.6mm 1.5mm 3mm; vertical-align: middle; }
        .logo { width: 34mm; height: auto; display: block; }
        .company-title {
            margin: 0;
            color: #004b70;
            font-size: 13.5px;
            line-height: 1.05;
            letter-spacing: 1.1px;
            font-weight: 900;
            text-transform: uppercase;
        }
        .company-small { margin: 1.2px 0 0; color: #0f172a; font-size: 6.5px; line-height: 1.18; }
        .format-badge {
            border: 1.5px solid #006C9D;
            border-radius: 7px;
            color: #006C9D;
            font-size: 10.5px;
            letter-spacing: .6px;
            font-weight: 900;
            text-align: center;
            padding: 4mm 2mm;
            text-transform: uppercase;
        }
        .sub-title {
            margin: 0 0 1.5mm;
            color: #0f172a;
            font-size: 7px;
            font-weight: 800;
            text-align: center;
        }
        .info-table { border: 1px solid #94a3b8; margin-bottom: 2mm; }
        .info-table th,
        .info-table td {
            border: 1px solid #d4dce7;
            padding: 1mm 1.1mm;
            height: 4.8mm;
            vertical-align: middle;
            overflow-wrap: anywhere;
        }
        .info-table th {
            width: 20mm;
            background: #e0f2fe;
            color: #004b70;
            font-size: 7px;
            font-weight: 900;
            text-align: left;
            text-transform: uppercase;
        }
        .info-table td { font-size: 7px; }
        /* Required Ex-mill row only — same treatment as the on-screen preview,
           so the printed sheet and the PDF cannot drift from what was reviewed.
           nowrap keeps "REQUIRED EX-MILL" on one line inside the fixed 20mm
           label column; the blank left half carries no header tint. */
        .info-table th.info-tight { white-space: nowrap; font-size: 6px; letter-spacing: -.01em; }
        /* Same treatment as the on-screen preview: the blank half of the
           REQUIRED EX-MILL row loses its top and bottom edges so it reads as
           space rather than as an empty cell. */
        .info-table td.info-blank {
            background: #fff;
            border-top: 0;
            border-bottom: 0;
            border-left: 0;
        }
        .style-value { font-size: 8px; font-weight: 900; color: #004b70; letter-spacing: .2px; }
        .revision-pill { display: inline-block; margin-left: 3mm; padding: .7mm 1.8mm; border-radius: 999px; background: #fff7ed; border: 1px solid #fdba74; color: #9a3412; font-weight: 900; font-size: 6px; line-height: 1; white-space: nowrap; text-transform: uppercase; }
        .line-style { font-weight: 900; color: #004b70; }
        .consignee-table { border: 1px solid #94a3b8; margin-bottom: 2mm; }
        .consignee-table th,
        .consignee-table td { border: 1px solid #94a3b8; padding: 1.4mm; vertical-align: middle; }
        .consignee-table th {
            width: 32mm;
            background: #006C9D;
            color: #fff;
            font-size: 7px;
            line-height: 1.15;
            text-align: left;
        }
        .consignee-table td { white-space: pre-line; font-size: 7px; font-weight: 700; }
        .booking-table { margin-top: 0; table-layout: fixed; width: 100%; max-width: 100%; }
        .booking-table th,
        .booking-table td {
            box-sizing: border-box;
            border: 1px solid #8aa2b8;
            padding: .75mm .45mm;
            vertical-align: top;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .booking-table th {
            background: #006C9D;
            color: #fff;
            border-color: #004b70;
            font-size: 5.7px;
            line-height: 1.08;
            font-weight: 900;
            text-align: center;
        }
        .booking-table td { font-size: 5.8px; line-height: 1.12; }
        .text-right { text-align: right; }
        .text-center { text-align: center; }
        .grand-row td { background: #e0f2fe; color: #003f5f; font-weight: 900; }
        .notes-box { border: 1px solid #94a3b8; margin-top: 2mm; }
        .notes-box h3 {
            margin: 0;
            padding: 1.2mm 1.6mm;
            background: #006C9D;
            color: #fff;
            font-size: 8px;
            line-height: 1;
        }
        .notes-box ol {
            margin: 1.5mm 3.5mm 2mm 5.5mm;
            padding: 0;
        }
        .notes-box li { margin: 0 0 .7mm; font-size: 6.8px; }
        .footer-note { margin-top: 2mm; font-size: 5.7px; color: #64748b; text-align: center; }
        .page-pad { padding: 0; }
        @media print {
            body { background: #fff; }
            .print-toolbar { display: none !important; }
            .sheet {
                width: 198mm;
                min-height: auto;
                margin: 0;
                border: 0;
                box-shadow: none;
            }
            .page-pad { padding: 0; }
        }
    .sub-row td{background:#eef3f8;border-top:1px solid #8aa1b8;white-space:nowrap;}
</style>
@if(!($isPdf ?? false))
    <style>
        /* On screen the A4 sheet is shown larger so it reads without squinting.
           Print and the PDF keep the exact A4 layout. */
        @media screen {
            .sheet { zoom: 1.55; margin: 14px auto 28px; }
        }
        @media screen and (max-width: 1100px) {
            .sheet { zoom: 1.15; }
        }
    </style>
@endif
</head>
<body>
@if(!($isPdf ?? false))
    @php $viaPra = request()->routeIs('pra_departmental.*') ? request()->route('paymentRequest') : null; @endphp
    <div class="print-toolbar">
        <div class="tb-title">PO {{ $bookingPo->po_no }}<small>{{ $viaPra ? 'Read-only copy for PRA ' . $viaPra->request_no : 'Booking format' }}</small></div>
        <div class="tb-actions">
            @if($viaPra)
                {{-- An approver has no Booking List or Excel download: those are Supply Chain screens. --}}
                <a href="{{ route('pra_departmental.show', $viaPra) }}">Back to PRA</a>
                <a href="{{ route('pra_departmental.po_pdf', [$viaPra, $bookingPo]) }}" target="_blank" rel="noopener">Open PDF</a>
            @else
                <a href="{{ route('supply_chain.bookings.index') }}">Back to Booking List</a>
                <a href="{{ route('supply_chain.bookings.download_excel', $bookingPo) }}">Download Excel</a>
                <a href="{{ route('supply_chain.bookings.download', $bookingPo) }}" target="_blank" rel="noopener">Open PDF</a>
            @endif
            <button type="button" class="is-primary" onclick="window.print()">Print</button>
        </div>
    </div>
@endif

<div class="sheet">
    <div class="page-pad">
        <table class="top-table">
            <tr>
                <td style="width:38mm;"><img class="logo" src="{{ $logoSrc }}" alt="Humana Apparels Logo"></td>
                <td>
                    <h1 class="company-title">HUMANA APPARELS PVT. LTD.</h1>
                    <p class="company-small">Bill &amp; Ship To - Humana Apparels Private Limited</p>
                    <p class="company-small">Momin Nagar, Gorai, Mirzapur, Tangail - 1941, Bangladesh</p>
                </td>
                <td style="width:44mm;"><div class="format-badge">PO/WO/ Booking</div></td>
            </tr>
        </table>

        <table class="info-table">
            <tr><th>{{ $fmt->head('to') }}</th><td>{{ $bookingData['to'] ?? '' }}</td><th>{{ $fmt->head('po_number') }}</th><td>{{ $bookingData['po_number'] ?? $bookingPo->po_no }} @if($revisionLabel)<span class="revision-pill">{{ $revisionLabel }}</span>@endif</td></tr>
            <tr><th>{{ $fmt->head('attn') }}</th><td>{{ $bookingData['attn'] ?? '' }}</td><th>{{ $fmt->head('date') }}</th><td>{{ $bookingData['date'] ?? '' }}</td></tr>
            {{-- Right column under DATE, with the left half as one blank spacer
                 cell — same position and same shape as the on-screen preview. --}}
            <tr>
                <td class="info-blank" colspan="2"></td>
                <th class="info-tight">{{ $fmt->head('required_ex_mill') }}</th>
                <td>{{ $bookingData['required_ex_mill'] ?? '' }}</td>
            </tr>
            <tr><th>{{ $fmt->head('email') }}</th><td>{{ $bookingData['email'] ?? '' }}</td><th>{{ $fmt->head('buyer') }}</th><td>{{ $bookingData['buyer'] ?? '' }}</td></tr>
            <tr><th>{{ $fmt->head('address') }}</th><td>{{ $bookingData['address'] ?? '' }}</td><th>{{ $fmt->head('season') }}</th><td>{{ $bookingData['season'] ?? '' }}</td></tr>
            <tr><th>{{ $fmt->head('from') }}</th><td>{{ $bookingData['from'] ?? '' }}</td><th>{{ $fmt->head('style_no') }}</th><td class="style-value">{{ $bookingData['order_style_no'] ?? '' }}</td></tr>
            <tr><th>{{ $fmt->head('incoterm') }}</th><td>{{ $bookingData['incoterm'] ?? '' }}</td><th>{{ $fmt->head('item_type') }}</th><td>{{ $bookingData['item_type'] ?? '' }}</td></tr>
            <tr><th>{{ $fmt->head('ship_mode') }}</th><td>{{ $bookingData['ship_mode'] ?? '' }}</td><th>{{ $fmt->head('tolerance') }}</th><td>{{ $bookingData['tolerance'] ?? '' }}</td></tr>
            @foreach($fmt->extraHeaders() as $xh)<tr><th>{{ $xh['label'] }}</th><td colspan="3">{{ $xh['value'] }}</td></tr>@endforeach
        </table>

        <table class="consignee-table">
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

        <table class="booking-table">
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
                    <tr @if(! empty($item['highlight'])) class="line-hl" style="background:#fff3b0;" @endif>
                        <td class="text-center">{{ $index + 1 }}</td>
                        <td class="line-style">{{ $item['style_order'] ?? '' }}</td>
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
                        <td class="text-right">{{ number_format($lineTotalQty($item), 2) }}</td>
                        <td class="text-center">{{ $item['uom'] ?? '' }}</td>
                        @foreach($fmt->extraColumns() as $xc)<td>{{ $xc['value'] }}</td>@endforeach
                        <td>{{ $item['remarks'] ?? '' }}</td>
                    </tr>
                    @if(isset($subTotals[$loop->index]))
                        @php $st = $subTotals[$loop->index]; @endphp
                        <tr class="sub-row">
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
                <tr class="grand-row">
                    <td colspan="{{ 10 + ($fmt->splits() ? 1 : 0) }}" class="text-right">Grand Total</td>
                    <td class="text-right">{{ $totalQty ? number_format($totalQty, 2) : '' }}</td>
                    <td colspan="{{ 2 + count($fmt->extraColumns()) }}"></td>
                </tr>
            </tbody>
        </table>

        <div class="notes-box">
            <h3>Notes / Instructions</h3>
            <ol>
                @foreach($notes as $note)
                    @if(trim((string) $note) !== '')
                        <li>{{ $note }}</li>
                    @endif
                @endforeach
            </ol>
        </div>

        <div class="footer-note">Generated from HAPL Threadloop Supply Chain Booking Generate module - PO {{ $bookingPo->po_no }}</div>
    </div>
</div>

@if(($autoPrint ?? false) && !($isPdf ?? false))
<script>
    window.addEventListener('load', function () {
        setTimeout(function () { window.print(); }, 400);
    });
</script>
@endif
</body>
</html>
