<!DOCTYPE html>
<html><head><meta charset="utf-8">@include('store.stock.purchase-progress._pdf-styles')</head>
<body>
<h1>Humana Apparels Pvt. Ltd.</h1>
<h2>Requisition to PO Report - {{ $monthLabel }}{{ isset($filters['department']) ? ' - '.$filters['department'] : '' }}{{ isset($filters['show']) ? ' - '.\App\Services\PurchaseProgress::SHOW[$filters['show']].' only' : '' }}{{ isset($filters['q']) ? ' - Search: '.$filters['q'] : '' }} - Printed {{ \App\Support\LocalTime::show(now()) }}</h2>
<table class="kpi"><tr>
    @foreach([['Requisitions', 'requisitions'], ['Items to buy', 'to_buy'], ['Items CS approved', 'cs_approved'], ['Items on PO', 'po_made'], ['Items received', 'received'], ['Items pending PO', 'pending_po'], ['Items pending goods', 'pending_goods']] as [$label, $key])
        <td><span>{{ $label }}</span><b>{{ number_format($counts[$key]) }}</b></td>
    @endforeach
</tr></table>
<table>
    <thead><tr>
        <th>#</th><th>Requisition</th><th>Date</th><th>Department</th><th class="num">Items</th><th class="num">To Buy</th><th class="num">CS Approved</th><th class="num">On PO</th>
        <th class="num">Pending PO</th><th class="num">Received</th><th class="num">Pending Goods</th><th>CS No</th><th>PO No</th><th>Status</th>
    </tr></thead>
    <tbody>
    @forelse($requisitions as $r)
        <tr>
            <td>{{ $loop->iteration }}</td><td>{{ $r['requisition']->requisition_no }}</td><td style="white-space:nowrap">{{ $r['requisition']->requisition_date?->dmy() }}</td>
            <td>{{ $r['departments']->count() > 2 ? $r['departments']->count().' departments' : $r['departments']->implode(', ') }}</td>
            <td class="num">{{ $r['items'] }}</td><td class="num">{{ $r['requisitions_approved'] ? $r['to_buy'] : '-' }}</td><td class="num">{{ $r['cs_approved'] ?: '-' }}</td><td class="num">{{ $r['po_made'] ?: '-' }}</td>
            <td class="num {{ $r['pending_po'] ? 'red' : '' }}">{{ $r['pending_po'] ?: '-' }}</td><td class="num">{{ $r['received'] ?: '-' }}</td><td class="num">{{ $r['pending_goods'] ?: '-' }}</td>
            <td>{{ $r['cs_list']->implode('no', ', ') ?: '-' }}</td><td>{{ $r['po_list']->implode('no', ', ') ?: '-' }}</td><td>{{ $r['status'][0] }}</td>
        </tr>
    @empty
        <tr><td colspan="14">No requisitions match.</td></tr>
    @endforelse
    </tbody>
</table>
<p class="note">Figures count items. A department's monthly requisition is counted after the Store merges it into a Final Requisition. A draft PO counts as ordered; a cancelled PO does not.</p>
</body></html>
