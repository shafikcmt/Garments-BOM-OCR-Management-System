{{--
    The views inside Requisition Approvals: what needs action, what this user
    has already approved, and (Admin and Management) everything pending.

    Expects: $current ('mine' | 'done' | 'all'), $overview.
--}}
@php
    $viewer = auth()->user();
    $storeDesk = \App\Models\PurchaseRequisition::worksStoreDesk($viewer)
        && \App\Models\PurchaseRequisition::readsEveryReachedSheet($viewer);
    $pills = ['mine' => $storeDesk ? 'Needs action' : 'Waiting for me', 'done' => 'Approved by me']
        + ($overview ? ['all' => 'All Pending'] : []);
@endphp
<ul class="nav nav-pills gap-1 mb-3" aria-label="Requisition Approvals views">
    @foreach($pills as $key => $label)
        <li class="nav-item">
            <a class="nav-link {{ $current === $key ? 'active' : '' }}"
               href="{{ route('store.stock.requisitions.my-approvals', $key === 'mine' ? [] : ['tab' => $key]) }}">{{ $label }}</a>
        </li>
    @endforeach
</ul>
