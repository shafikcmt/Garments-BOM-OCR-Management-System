@php($qty = fn ($v) => $v > 0 ? \App\Support\Quantity::format($v) : '-')
<!DOCTYPE html>
<html><head><meta charset="utf-8">@include('store.stock.purchase-progress._pdf-styles')</head>
<body>
<h1>Humana Apparels Pvt. Ltd.</h1>
<h2>Purchase History - {{ $requisition->requisition_no }} - {{ $requisition->requisition_date?->dmy() }} - {{ $requisition->statusLabel() }} - Printed {{ \App\Support\LocalTime::show(now()) }}</h2>
<table class="kpi"><tr>
    @foreach([['Items requested', 'items'], ['Items to buy', 'to_buy'], ['Items CS approved', 'cs_approved'], ['Items on PO', 'po_made'], ['Items received', 'received'], ['Items pending PO', 'pending_po'], ['Items pending goods', 'pending_goods']] as [$label, $key])
        <td><span>{{ $label }}</span><b>{{ number_format($summary[$key]) }}</b></td>
    @endforeach
</tr></table>
<table>
    <thead><tr>
        <th>#</th><th>Item</th><th>Department</th><th>Unit</th><th class="num">Requested</th><th class="num">To Buy</th><th class="num">CS Approved</th><th class="num">PO Made</th>
        <th class="num">Pending PO</th><th class="num">Received</th><th class="num">Pending Goods</th><th>CS No</th><th>PO No</th><th>Stage</th>
    </tr></thead>
    <tbody>
    @foreach($lines as $l)
        <tr>
            <td>{{ $loop->iteration }}</td><td>{{ $l['item'] }}</td><td>{{ $l['department'] }}</td><td>{{ $l['uom'] }}</td>
            <td class="num">{{ $qty($l['requested']) }}</td><td class="num">{{ $qty($l['to_buy']) }}</td><td class="num">{{ $qty($l['cs_approved']) }}</td><td class="num">{{ $qty($l['ordered']) }}</td>
            <td class="num {{ $l['pending_po'] > 0 ? 'red' : '' }}">{{ $qty($l['pending_po']) }}</td><td class="num">{{ $qty($l['received']) }}</td><td class="num">{{ $qty($l['pending_goods']) }}</td>
            <td>{{ $l['cs']->implode('no', ', ') ?: '-' }}</td><td>{{ $l['po']->pluck('no')->unique()->implode(', ') ?: '-' }}</td><td>{{ \App\Services\PurchaseProgress::STAGES[$l['stage']][0] }}</td>
        </tr>
    @endforeach
    </tbody>
</table>
<h3>History</h3>
<table>
    <thead><tr><th>Date &amp; Time</th><th>Step</th><th>What happened</th><th>Number</th><th>By</th><th>Note</th></tr></thead>
    <tbody>
    @forelse($history as $e)
        <tr><td style="white-space:nowrap">{{ \App\Support\LocalTime::show($e['at']) }}</td><td>{{ $e['step'] }}</td><td>{{ $e['what'] }}</td><td>{{ $e['no'] ?: '-' }}</td><td>{{ $e['by'] ?: '-' }}</td><td>{{ $e['note'] }}</td></tr>
    @empty
        <tr><td colspan="6">No history recorded yet.</td></tr>
    @endforelse
    </tbody>
</table>
</body></html>
