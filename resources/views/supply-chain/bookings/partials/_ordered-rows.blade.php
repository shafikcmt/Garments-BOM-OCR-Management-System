{{-- Workspace rows left out of the pending list, with the PO each one is on. --}}
@php $releasable = $orderedRows->where('releasable', true); @endphp
<div class="alert alert-warning py-2 mb-3">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2">
        <span><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $orderedRows->count() }} of these row(s) are not listed because they already have a Material PO Number or PO Date in the Workspace.</span>
        @if($releasable->count() > 1)
            <button type="submit" form="releaseRowsForm" name="rows" value="{{ $releasable->pluck('id')->implode(',') }}" class="btn btn-sm btn-warning"
                    data-confirm-message="Clear the PO number and PO date of {{ $releasable->count() }} row(s) that are not on that PO, and move them back to pending?"
                    data-confirm-label="Move to Pending"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Move {{ $releasable->count() }} rows to Pending</button>
        @endif
    </div>
    <div class="table-responsive mt-2" style="max-height:260px;">
        <table class="table table-sm align-middle mb-0">
            <thead><tr><th>Row</th><th>Style</th><th>Item</th><th>PO No.</th><th>Status</th><th></th></tr></thead>
            <tbody>
                @foreach($orderedRows as $ordered)
                    <tr>
                        <td>{{ $ordered['row_number'] }}</td>
                        <td>{{ $ordered['style'] ?: '-' }}</td>
                        <td>{{ $ordered['item'] ?: '-' }}</td>
                        <td>
                            @if($ordered['po_link_id'])
                                <a href="{{ route('supply_chain.bookings.show', $ordered['po_link_id']) }}" target="_blank" rel="noopener">{{ $ordered['po_no'] }}</a>
                            @else
                                {{ $ordered['po_no'] ?: '-' }}
                            @endif
                        </td>
                        <td>
                            @if($ordered['on_po'] === true) On this PO
                            @elseif($ordered['on_po'] === null) Has this PO number
                            @elseif($ordered['po_exists']) <strong>Not on this PO</strong>
                            @elseif($ordered['po_no']) <strong>No such PO in the system</strong>
                            @else <strong>PO Date only, no PO number</strong>
                            @endif
                        </td>
                        <td class="text-end">
                            @if($ordered['releasable'])
                                <button type="submit" form="releaseRowsForm" name="rows" value="{{ $ordered['id'] }}" class="btn btn-sm btn-outline-secondary"
                                        data-confirm-message="Clear the PO number and PO date of row {{ $ordered['row_number'] }} and move it back to pending?"
                                        data-confirm-label="Move to Pending"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Move to Pending</button>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
