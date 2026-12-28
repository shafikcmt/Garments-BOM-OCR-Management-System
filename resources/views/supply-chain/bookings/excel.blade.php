@php
    $items = $bookingData['items'] ?? [];
    $notes = $bookingData['notes'] ?? [];
    $qtyNumber = function ($value) { return (float) str_replace([',', ' '], '', (string) ($value ?? 0)); };
    $fmt = \App\Support\BookingFormat::forBooking($bookingData ?? []);
    $subTotals = \App\Support\BookingFormat::colourSubtotals((array) ($items ?? []));
    $lineTotalQty = function ($item) use ($qtyNumber) { return $qtyNumber($item['booking_qty'] ?? 0) + $qtyNumber($item['pp_qty'] ?? 0); };
    $totalQty = collect($items)->sum(fn ($item) => $lineTotalQty($item));
    $revisionNo = max(0, (int) ($bookingData['revision_no'] ?? 0));
    $revisionLabel = $revisionNo > 0 ? 'R-' . $revisionNo : '';
    $deliveryDestinationName = trim((string) ($bookingData['delivery_destination_name'] ?? ''));
    $deliveryDestinationDetails = trim((string) ($bookingData['delivery_destination_details'] ?? ''));
    $hasDeliveryDestination = $deliveryDestinationName !== '' || $deliveryDestinationDetails !== '';
@endphp
<html>
<head>
    <meta charset="UTF-8">
    <style>
        table { border-collapse: collapse; width: 100%; font-family: Arial, sans-serif; font-size: 10pt; }
        td.blank { border: 0; background: #fff; }
        th, td { border: 1px solid #4b5563; padding: 5px; vertical-align: top; }
        th { background: #006C9D; color: #ffffff; font-weight: bold; }
        .remarks-col { min-width: 90px; width: 11%; }
        .title { font-size: 18pt; font-weight: bold; color: #004b70; }
        .sub { font-size: 12pt; font-weight: bold; color: #006C9D; }
        .label { background: #e0f2fe; font-weight: bold; color: #004b70; }
        .total { background: #e0f2fe; font-weight: bold; }
    </style>
</head>
<body>
<table>
    <colgroup>
        <col style="width:3%;">
        <col style="width:10%;">
        <col style="width:9%;">
        <col style="width:20%;">
        <col style="width:6%;">
        <col style="width:5%;">
        <col style="width:5%;">
        <col style="width:10%;">
        <col style="width:7%;">
        <col style="width:5%;">
        <col style="width:6%;">
        <col style="width:4%;">
        <col class="remarks-col" style="width:10%;">
    </colgroup>
    <tr><td colspan="13" class="title">HUMANA APPARELS PVT. LTD.</td></tr>
    <tr><td colspan="13" class="sub">PO/WO/ BOOKING - {{ $bookingPo->po_no }} @if($revisionLabel)({{ $revisionLabel }})@endif</td></tr>
    <tr>
        <td class="label">{{ $fmt->head('to') }}</td><td colspan="5">{{ $bookingData['to'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('po_number') }}</td><td colspan="6">{{ $bookingData['po_number'] ?? $bookingPo->po_no }} @if($revisionLabel){{ $revisionLabel }}@endif</td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('attn') }}</td><td colspan="5">{{ $bookingData['attn'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('date') }}</td><td colspan="6">{{ $bookingData['date'] ?? '' }}</td>
    </tr>
    <tr>
        {{-- Blank half of the REQUIRED EX-MILL row. Not "label", which
             paints the header fill and made an empty cell look like a field
             whose name had gone missing. --}}
        <td class="blank"></td><td colspan="5" class="blank"></td>
        <td class="label">{{ $fmt->head('required_ex_mill') }}</td><td colspan="6">{{ $bookingData['required_ex_mill'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('email') }}</td><td colspan="5">{{ $bookingData['email'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('buyer') }}</td><td colspan="6">{{ $bookingData['buyer'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('address') }}</td><td colspan="5">{!! nl2br(e($bookingData['address'] ?? '')) !!}</td>
        <td class="label">{{ $fmt->head('season') }}</td><td colspan="6">{{ $bookingData['season'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('from') }}</td><td colspan="5">{{ $bookingData['from'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('style_no') }}</td><td colspan="6"><strong>{{ $bookingData['order_style_no'] ?? '' }}</strong></td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('incoterm') }}</td><td colspan="5">{{ $bookingData['incoterm'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('item_type') }}</td><td colspan="6">{{ $bookingData['item_type'] ?? '' }}</td>
    </tr>
    <tr>
        <td class="label">{{ $fmt->head('ship_mode') }}</td><td colspan="5">{{ $bookingData['ship_mode'] ?? '' }}</td>
        <td class="label">{{ $fmt->head('tolerance') }}</td><td colspan="6">{{ $bookingData['tolerance'] ?? '' }}</td>
    </tr>
    @foreach($fmt->extraHeaders() as $xh)<tr><td class="label">{{ $xh['label'] }}</td><td colspan="12">{{ $xh['value'] }}</td></tr>@endforeach
    <tr>
        <td class="label">Consignee / Bill To</td>
        @if($hasDeliveryDestination)
            <td colspan="5">{!! nl2br(e($bookingData['consignee'] ?? '')) !!}</td>
            <td class="label">Delivery / Ship To</td>
            <td colspan="6">@if($deliveryDestinationName)<strong>{{ $deliveryDestinationName }}</strong><br>@endif{!! nl2br(e(\App\Support\BookingFormat::shipToDetails($deliveryDestinationName, $deliveryDestinationDetails))) !!}</td>
        @else
            <td colspan="12">{!! nl2br(e($bookingData['consignee'] ?? '')) !!}</td>
        @endif
    </tr>
    <tr>
        <th>{{ $fmt->column('sl') }}</th>
        <th>{{ $fmt->column('style') }}</th>
        <th>{{ $fmt->column('item') }}</th>
        <th>{{ $fmt->column('description') }}</th>
        <th>{{ $fmt->column('color') }}</th>
        <th>{{ $fmt->column('size') }}</th>
        <th>{{ $fmt->splits() ? $fmt->column('length') : 'Width' }}</th>
        <th>{{ $fmt->column('article') }}</th>
        <th>{{ $fmt->column('booking_qty') }}</th>
        <th>{{ $fmt->column('pp_qty') }}</th>
        <th>{{ $fmt->column('total_qty') }}</th>
        <th>{{ $fmt->column('uom') }}</th>
        @foreach($fmt->extraColumns() as $xc)<th>{{ $xc['label'] }}</th>@endforeach
        <th class="remarks-col">{{ $fmt->column('remarks') }}</th>
    </tr>
    @foreach($items as $index => $item)
        <tr @if(! empty($item['highlight'])) style="background:#fff3b0;" @endif>
            <td>{{ $index + 1 }}</td>
            <td>{{ $item['style_order'] ?? '' }}</td>
            <td>{{ $item['item_name'] ?? '' }}</td>
            <td>{{ $fmt->lineText($item)['description'] }}</td>
            <td>{{ $item['color'] ?? '' }}</td>
            <td>{{ $fmt->splits() ? $fmt->lineText($item)['size'] : ($item['size'] ?? 'N/A') }}</td>
            <td>{{ $fmt->splits() ? $fmt->lineText($item)['length'] : ($item['width'] ?? 'N/A') }}</td>
            <td>{{ $item['supplier_article'] ?? '' }}</td>
            <td>{{ $item['booking_qty'] ?? '' }}</td>
            <td>{{ $item['pp_qty'] ?? '' }}</td>
            <td>{{ number_format($lineTotalQty($item), 2) }}</td>
            <td>{{ $item['uom'] ?? '' }}</td>
            @foreach($fmt->extraColumns() as $xc)<td>{{ $xc['value'] }}</td>@endforeach
            <td class="remarks-col">{{ $item['remarks'] ?? '' }}</td>
        </tr>
        @if(isset($subTotals[$loop->index]))
            @php $st = $subTotals[$loop->index]; @endphp
            <tr style="background:#eef3f8;font-weight:bold;">
                <td colspan="{{ 8 + ($fmt->splits() ? 0 : 0) }}">Sub Total - {{ $st['label'] }}</td>
                <td>{{ number_format($st['booking'], 2) }}</td>
                <td>{{ $st['pp'] ? number_format($st['pp'], 2) : '' }}</td>
                <td>{{ number_format($st['total'], 2) }}</td>
                <td colspan="{{ 1 + count($fmt->extraColumns()) + 1 }}"></td>
            </tr>
        @endif
    @endforeach
    <tr class="total">
        <td colspan="10">Grand Total</td>
        <td>{{ number_format($totalQty, 2) }}</td>
        <td colspan="{{ 2 + count($fmt->extraColumns()) }}"></td>
    </tr>
    <tr><td class="label" colspan="13">Notes / Instructions</td></tr>
    @foreach($notes as $index => $note)
        @if(trim((string) $note) !== '')
            <tr><td>{{ $index + 1 }}</td><td colspan="12">{{ $note }}</td></tr>
        @endif
    @endforeach
</table>
</body>
</html>
