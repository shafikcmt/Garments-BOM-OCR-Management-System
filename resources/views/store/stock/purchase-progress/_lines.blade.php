{{-- The item table of the Requisition to PO Report. Expects: $lines, $link; $withRequisition on the all-items list. --}}
@php
    $withRequisition = $withRequisition ?? false;
    $qty = fn ($v) => \App\Support\Quantity::format($v);
    $dash = fn ($v) => $v > 0 ? \App\Support\Quantity::format($v) : '—';
@endphp
<div class="table-responsive">
    <table class="table gx-table align-middle mb-0 pp-table">
        <thead><tr>
            @if($withRequisition)<th>Requisition</th>@endif
            <th>Item</th><th>Stage</th><th>Department</th>
            <th class="text-end">Requested</th><th class="text-end">To Buy</th><th class="text-end">CS Approved</th><th class="text-end">PO Made</th>
            <th class="text-end">Pending PO</th><th class="text-end">Received</th><th class="text-end">Pending Goods</th>
            <th>CS No</th><th>PO No</th>
        </tr></thead>
        <tbody>
        @forelse($lines as $l)
            <tr>
                @if($withRequisition)
                    <td class="text-nowrap"><a href="{{ route('store.purchase-progress.show', $l['requisition']) }}" class="fw-semibold">{{ $l['requisition']->requisition_no }}</a><div class="small text-muted">{{ $l['requisition']->requisition_date?->dmy() }}</div></td>
                @endif
                <td class="pp-item"><span class="fw-semibold">{{ $l['item'] }}</span>@if($l['spec'])<div class="small text-muted">{{ $l['spec'] }}</div>@endif</td>
                @php([$stage, $tone] = \App\Services\PurchaseProgress::STAGES[$l['stage']])
                <td><span class="badge text-bg-{{ $tone }} border">{{ $stage }}</span></td>
                <td class="small">{{ $l['department'] }}</td>
                <td class="text-end text-nowrap">{{ $qty($l['requested']) }} <span class="small text-muted">{{ $l['uom'] }}</span></td>
                <td class="text-end">{{ $l['approved'] ? $qty($l['to_buy']) : '—' }}</td>
                <td class="text-end">{{ $dash($l['cs_approved']) }}</td>
                <td class="text-end">{{ $dash($l['ordered']) }}</td>
                <td class="text-end"><span class="{{ $l['pending_po'] > 0 ? 'fw-bold text-danger' : 'text-muted' }}">{{ $dash($l['pending_po']) }}</span></td>
                <td class="text-end">{{ $dash($l['received']) }}</td>
                <td class="text-end"><span class="{{ $l['pending_goods'] > 0 ? 'fw-bold text-primary' : 'text-muted' }}">{{ $dash($l['pending_goods']) }}</span></td>
                <td class="small text-nowrap">
                    @forelse($l['cs'] as $c)
                        <div>@if($url = $link['cs']($c))<a href="{{ $url }}">{{ $c['no'] }}</a>@else{{ $c['no'] }}@endif @if($c['status'] !== 'Approved')<div class="text-muted">{{ $c['status'] }}</div>@endif</div>
                    @empty
                        <span class="text-muted">{{ $l['po']->isNotEmpty() ? 'Direct PO' : '—' }}</span>
                    @endforelse
                </td>
                <td class="small text-nowrap">
                    @forelse($l['po'] as $p)
                        <div>@if($url = $link['po']($p))<a href="{{ $url }}">{{ $p['no'] }}</a>@else{{ $p['no'] }}@endif: {{ $qty($p['qty']) }}<div class="text-muted">{{ $p['label'] }}</div></div>
                    @empty
                        <span class="text-muted">—</span>
                    @endforelse
                    @if($l['grn'])<div class="text-muted">Received: {{ $l['grn'] }}</div>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="{{ $withRequisition ? 13 : 12 }}" class="text-center text-muted py-4">No items match.</td></tr>
        @endforelse
        </tbody>
    </table>
</div>
