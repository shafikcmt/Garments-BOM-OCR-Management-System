{{--
    The tabs over the requisition screens — one list, three questions:
    "what has been raised", "what is waiting on the Store", and "what is
    waiting on me as a department head".

    The Requested tab shows only to whoever works the Store's side
    (PurchaseRequisition::worksStoreDesk()); the Department Review tab only
    to someone who heads a department — $departmentReviewCount is null for
    everyone else, which is what hides it.

    Expects: $active ('index' | 'requested' | 'requirement' | 'department'), $awaitingCount,
    $departmentReviewCount.
--}}
@php
    $user = auth()->user();
    $seesQueue = \App\Models\PurchaseRequisition::worksStoreDesk($user)
        && \App\Models\PurchaseRequisition::readsEveryReachedSheet($user);
@endphp
<style>
    /* One row of segmented tabs: a soft track, the open tab raised on it. */
    .gx-req-tabs { display: inline-flex; flex-wrap: wrap; gap: .25rem; padding: .25rem; margin-bottom: 1.25rem; background: #f1f5f9; border: 1px solid #e2e8f0; border-radius: .85rem; }
    .gx-req-tabs .nav-link { display: inline-flex; align-items: center; gap: .4rem; padding: .4rem .9rem; border: 0; border-radius: .65rem; font-size: .82rem; font-weight: 600; color: #475569; background: transparent; }
    .gx-req-tabs .nav-link:hover { color: #1d4ed8; background: rgba(255, 255, 255, .6); }
    .gx-req-tabs .nav-link.active { color: #1d4ed8; background: #fff; box-shadow: 0 1px 3px rgba(15, 23, 42, .12); }
    .gx-req-tabs .badge { font-size: .68rem; border-radius: 999px; }
</style>
<ul class="nav gx-req-tabs">
    <li class="nav-item">
        <a class="nav-link {{ $active === 'index' && request('level') !== 'final' ? 'active' : '' }}" href="{{ route('store.stock.requisitions.index') }}">{{ \App\Models\PurchaseRequisition::listLabelFor($user) }}</a>
    </li>
    <li class="nav-item">
        @php($approvalsCount = app(\App\Services\RequisitionWorkflow::class)->waitingForOnce($user)->count())
        <a class="nav-link {{ $active === 'approvals' ? 'active' : '' }}" href="{{ route('store.stock.requisitions.my-approvals') }}">
            Requisition Approvals
            @if($approvalsCount > 0)
                <span class="badge bg-danger-subtle text-danger ms-1">{{ number_format($approvalsCount) }}</span>
            @endif
        </a>
    </li>
    @if($seesQueue)
        {{-- Final requisitions are a view of the list, so they have a button in
             the page header rather than a tab of their own. The tab shows only
             while that view is open, so it is clear where you are. --}}
        @if($active === 'index' && request('level') === 'final')
            <li class="nav-item">
                <a class="nav-link active" href="{{ route('store.stock.requisitions.index', ['level' => 'final']) }}">Final Requisitions</a>
            </li>
        @endif
        <li class="nav-item">
            <a class="nav-link {{ $active === 'requested' ? 'active' : '' }}" href="{{ route('store.stock.requisitions.requested') }}">
                Requested
                @if(($awaitingCount ?? 0) > 0)
                    <span class="badge bg-primary-subtle text-primary ms-1">{{ number_format($awaitingCount) }}</span>
                @endif
            </a>
        </li>
    @endif
    {{-- store.requirement_issue.view (and Admin) only. The controller refuses everyone else
         too; hiding the tab is presentation, not the guard. --}}
    @if(\App\Services\RequirementVsIssueService::canView($user))
        <li class="nav-item">
            <a class="nav-link {{ $active === 'requirement' ? 'active' : '' }}" href="{{ route('store.stock.requisitions.requirement-vs-issue') }}">
                Requirement vs Issue
            </a>
        </li>
    @endif
    {{-- Shown only when something is waiting for this department head. --}}
    @if(($departmentReviewCount ?? null) !== null && ($departmentReviewCount > 0 || $active === 'department'))
        <li class="nav-item">
            <a class="nav-link {{ $active === 'department' ? 'active' : '' }}" href="{{ route('store.stock.requisitions.department-review') }}">
                Department Review
                @if($departmentReviewCount > 0)
                    <span class="badge bg-warning-subtle text-warning-emphasis ms-1">{{ number_format($departmentReviewCount) }}</span>
                @endif
            </a>
        </li>
    @endif
</ul>
