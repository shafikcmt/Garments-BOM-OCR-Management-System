{{--
    The views inside Requisition Approvals: what needs action, what this user
    has already approved, and (Admin and Management) everything pending. The Store
    also has Ready to Merge, always there: 0 means nothing is received yet.

    Expects: $current ('mine' | 'ready' | 'done' | 'all'), $overview.
--}}
@php
    $viewer = auth()->user();
    $storeDesk = \App\Models\PurchaseRequisition::worksStoreDesk($viewer)
        && \App\Models\PurchaseRequisition::readsEveryReachedSheet($viewer);
    $pills = ['mine' => $storeDesk ? 'Needs action' : 'Waiting for me']
        + ($storeDesk ? ['ready' => 'Ready to Merge'] : [])
        + ['done' => 'Approved by me']
        + ($overview ? ['all' => 'All Pending'] : []);
    $pillQuery = ['mine' => [], 'ready' => ['ready' => 1]];
@endphp
<ul class="nav nav-pills gap-1 mb-3" aria-label="Requisition Approvals views">
    @foreach($pills as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $current === $key ? 'active' : '' }}"
               href="{{ route('store.stock.requisitions.my-approvals', $pillQuery[$key] ?? ['tab' => $key]) }}">
                @if($key === 'ready')<i class="bi bi-intersect me-1" aria-hidden="true"></i>@endif{{ $label }}
                @if($key === 'ready')
                    <span class="badge bg-info-subtle text-info-emphasis ms-1">{{ number_format($readyCount ?? app(\App\Services\RequisitionWorkflow::class)->readyToMergeCount($viewer)) }}</span>
                @endif
            </a>
        </li>
    @endforeach
</ul>
