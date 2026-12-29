@extends('layouts.app')

@section('title', 'General Stock — Requisition Approvals')

@php
    $hasFilters = collect($filters)->except(['type', 'scope', 'ready'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty() || ($filters['scope'] ?? 'open') === 'all';

    // Same badge set as the main list, so one status never reads two ways.
    $badges = [
        'draft' => ['bg-secondary-subtle text-secondary-emphasis', 'bi-pencil'],
        'submitted' => ['bg-primary-subtle text-primary', 'bi-send'],
        'store_reviewed' => ['bg-info-subtle text-info-emphasis', 'bi-clipboard-check'],
        'approved' => ['bg-success-subtle text-success', 'bi-check2-circle'],
        'purchase_action_taken' => ['bg-dark-subtle text-dark', 'bi-cart-check'],
        'cancelled' => ['bg-danger-subtle text-danger', 'bi-x-circle'],
    ];
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'Store', 'url' => \App\Models\PurchaseRequisition::seesEveryRequisition(auth()->user()) ? route('store.dashboard') : null],
        ['label' => 'General Stock'],
        ['label' => 'Purchase Requisition', 'url' => route('store.stock.requisitions.index')],
        ['label' => 'Requisition Approvals'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="inbox" eyebrow="General Stock" title="Requisition Approvals"
                   copy="Receive each requisition, then merge the month.">
        <x-slot:actions>
            @include('store.stock.requisitions._page-links', ['current' => 'approvals'])
        </x-slot:actions>
    </x-page-header>

    @include('store._flash')

    @include('store.stock.requisitions._tabs', ['active' => 'approvals'])
    @include('store.stock.requisitions._approval-tabs', ['current' => ($filters['ready'] ?? false) ? 'ready' : 'mine'])

    @include('store.stock.requisitions._returned-to-you')

    {{-- Waiting for this person by name, outside the Store's own queue. --}}
    @if($personal->isNotEmpty())
        <div class="card gx-stock-card mb-4">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Waiting for your approval <span class="badge bg-danger-subtle text-danger ms-1">{{ $personal->count() }}</span></h5>
                    <span class="text-muted small">Oldest first.</span>
                </div>
                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table">
                        <thead>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th>Requisition No</th>
                                <th>Month</th>
                                <th>Level</th>
                                <th>Raised by</th>
                                <th>Your stage</th>
                                <th>Waiting since</th>
                                <th class="text-end">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($personal as $r)
                                @php([$sinceText, $sinceClass] = \App\Models\PurchaseRequisition::waitingSinceBadge($details[$r->id]['days'] ?? null))
                                <tr>
                                    <td class="text-muted small">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</td>
                                    <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                    <td>{{ $r->levelLabel() }}</td>
                                    <td>{{ $r->createdBy?->name ?: '—' }}</td>
                                    <td>{{ $r->waitingStage->displayLabel() }}</td>
                                    <td><span class="{{ $sinceClass }}">{{ $sinceText }}</span></td>
                                    <td class="text-end">
                                        <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Review</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    <div class="card gx-stock-card" id="reqRegion">
        <div class="gx-stock-card-body">
            <div class="gx-stock-card-head">
                <h5 class="mb-0">
                    {{ ($filters['ready'] ?? false) ? 'Ready to Merge' : 'From the departments' }}
                    <span class="badge bg-primary-subtle text-primary ms-1">{{ $requisitions->total() }}</span>
                </h5>
            </div>

            @include('store.stock.requisitions._type-tabs', ['route' => 'store.stock.requisitions.my-approvals', 'current' => $filters['type'] ?? '', 'counts' => $typeCounts])

            <form method="GET" class="row g-3 gx-stock-filter mb-4">
                <div class="col-12 col-md-6 col-xl-3">
                    <x-month-picker :value="$filters['month'] ?? ''" ajax="#reqRegion" />
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="scopeFilter">Show</label>
                    <select name="scope" id="scopeFilter" class="form-select">
                        <option value="open" @selected(($filters['scope'] ?? 'open') === 'open')>Needs Store action</option>
                        <option value="all" @selected(($filters['scope'] ?? 'open') === 'all')>Everything sent to Store</option>
                    </select>
                </div>
                {{-- Status only makes sense across everything; the Store's open
                     queue is all "waiting for Received" already. --}}
                <div class="col-6 col-md-3 col-xl-2" id="statusFilterWrap" @if(($filters['scope'] ?? 'open') === 'open') hidden @endif>
                    <label class="form-label" for="statusFilter">Status</label>
                    <select name="status" id="statusFilter" class="form-select">
                        <option value="">All</option>
                        @foreach($statusLabels as $value => $label)
                            <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-6 col-md-3 col-xl-2">
                    <label class="form-label" for="sectionFilter">Section</label>
                    <select name="section" id="sectionFilter" class="form-select js-searchable">
                        <option value="">All</option>
                        @foreach($sections as $s)
                            <option value="{{ $s->id }}" @selected(($filters['section'] ?? null) == $s->id)>{{ $s->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6 col-xl">
                    <label class="form-label" for="search">Search</label>
                    <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Requisition no, requester, SKU or item">
                </div>
                <div class="col-12 col-md-auto gx-stock-filter-actions">
                    @if($filters['ready'] ?? false)
                        <input type="hidden" name="ready" value="1">
                    @endif
                    @if($filters['type'] ?? false)
                        <input type="hidden" name="type" value="{{ $filters['type'] }}">
                    @endif
                    <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                    @if($hasFilters)
                        <a href="{{ route('store.stock.requisitions.my-approvals', ($filters['ready'] ?? false) ? ['ready' => 1] : []) }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </div>
            </form>

            {{-- Step 4: tick received sheets of ONE month and merge them into
                 the final requisition (a draft the Store checks, then
                 submits for Store Head → Finance → Operation Head).
                 The checkboxes sit in the table and post this form through
                 their form="" attribute — the rows already hold forms of
                 their own, and forms cannot nest. --}}
            @php($mergeable = $canMerge ? $requisitions->filter(fn ($r) => $r->isReadyToMerge()) : collect())
            @if($mergeable->isNotEmpty())
                <form id="mergeForm" method="GET" action="{{ route('store.stock.requisitions.merge-review') }}"
                      class="d-flex flex-wrap align-items-center gap-2 mb-3 px-3 py-2 border rounded bg-info-subtle">
                    <i class="bi bi-intersect text-info-emphasis" aria-hidden="true"></i>
                    <span class="small"><strong>Merge:</strong> tick the received requisitions of one month, then review them before the final requisition is made.</span>
                    <span class="small text-muted ms-auto" data-merge-count>0 selected</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-merge-pick>
                        <i class="bi bi-check2-all me-1" aria-hidden="true"></i><span>Select all</span>
                    </button>
                    <button type="submit" class="btn btn-sm btn-info" data-merge-submit disabled>
                        <i class="bi bi-intersect me-1" aria-hidden="true"></i>Merge into Final Requisition
                    </button>
                </form>
            @endif
            {{-- Individual sheets waiting at the Store: whoever may
                 merge joins two or more into one (the oldest is kept). --}}
            @php($individualPick = $individualAtStore->count() > 1 ? $individualAtStore : collect())
            @if($individualPick->isNotEmpty())
                <form id="mergeIndividualForm" method="POST" action="{{ route('store.stock.requisitions.merge-individual') }}"
                      class="d-flex flex-wrap align-items-center gap-2 mb-3 px-3 py-2 border rounded bg-primary-subtle">
                    @csrf
                    <i class="bi bi-person-lines-fill text-primary" aria-hidden="true"></i>
                    <span class="small"><strong>Merge Individual:</strong> tick two or more individual requisitions waiting at the Store to merge them into one.</span>
                    <span class="small text-muted ms-auto" data-ind-count>0 selected</span>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-ind-pick>
                        <i class="bi bi-check2-all me-1" aria-hidden="true"></i><span>Select all</span>
                    </button>
                    <button type="submit" class="btn btn-sm btn-primary" data-ind-submit disabled>
                        <i class="bi bi-intersect me-1" aria-hidden="true"></i>Merge Individual
                    </button>
                </form>
            @endif
            @php($pickColumn = $mergeable->isNotEmpty() || $individualPick->isNotEmpty())
            @error('ids')
                <div class="alert alert-danger py-2 small"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $message }}</div>
            @enderror

            <div class="table-responsive">
                <table class="table align-middle gx-stock-table">
                    <thead>
                        <tr>
                            @if($pickColumn)
                                <th style="width:40px;">@if($mergeable->isNotEmpty())<input type="checkbox" class="form-check-input" data-merge-all aria-label="Select all requisitions ready to merge">@endif</th>
                            @endif
                            <th style="width:48px;">SL</th>
                            <th style="min-width:240px;">Requisition No</th>
                            <th style="min-width:85px;">Month</th>
                            <th style="min-width:100px;">Date</th>
                            <th style="min-width:100px;">Section</th>
                            <th style="min-width:110px;">Raised By</th>
                            <th class="text-end" style="min-width:60px;">Items</th>
                            <th class="text-end" style="min-width:110px;">Total Amount</th>
                            <th style="min-width:110px;">Status</th>
                            <th class="text-end gx-stock-actions" style="min-width:280px;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php($group = null)
                        @forelse($requisitions as $r)
                            {{-- The queue holds two kinds of work. A heading over each says why a
                                 sheet is here: one already received stays until it is merged. --}}
                            @if(($filters['scope'] ?? 'open') === 'open')
                                @php($rowGroup = $r->isReadyToMerge() ? 'merge' : 'receive')
                                @if($rowGroup !== $group)
                                    @php($group = $rowGroup)
                                    <tr class="table-light">
                                        <td colspan="{{ $pickColumn ? 11 : 10 }}" class="small">
                                            @if($group === 'merge')
                                                <strong>Received, waiting to be merged</strong>
                                                <span class="text-muted ms-1">Already received. Each one stays here until it is merged into a Final Requisition.</span>
                                            @else
                                                <strong>Waiting for Received</strong>
                                                <span class="text-muted ms-1">{{ ($filters['ready'] ?? false) ? 'Individual requisitions. Merge two or more into one before they are received, or receive each one on its own.' : 'Check the requisition, then press Received or Return.' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endif
                            @endif
                            <tr>
                                @if($pickColumn)
                                    <td>
                                        @if($individualPick->contains($r->id))
                                            <input type="checkbox" class="form-check-input" name="ids[]" value="{{ $r->id }}" form="mergeIndividualForm"
                                                   data-ind-row aria-label="Select {{ $r->requisition_no }} to merge">
                                        @elseif($mergeable->isNotEmpty() && $r->isReadyToMerge())
                                            <input type="checkbox" class="form-check-input" name="ids[]" value="{{ $r->id }}" form="mergeForm"
                                                   data-merge-row data-month="{{ optional($r->requisition_date)->format('Y-m') }}"
                                                   aria-label="Select {{ $r->requisition_no }} to merge">
                                        @endif
                                    </td>
                                @endif
                                <td class="text-muted small">{{ $requisitions->firstItem() + $loop->index }}</td>
                                <td>
                                    <div class="fw-bold text-slate-900">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</div>
                                    @if($r->store_ack_at)
                                        <div class="gx-stock-spec">received {{ $r->store_ack_at->local()->dmy() }}</div>
                                    @endif
                                    @if($r->mergedInto)
                                        <div class="gx-stock-spec">merged into
                                            <a href="{{ route('store.stock.requisitions.show', $r->mergedInto) }}">{{ $r->mergedInto->requisition_no }}</a>
                                        </div>
                                    @endif
                                </td>
                                <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                <td class="small text-nowrap">{{ optional($r->requisition_date)->dmy() ?? '—' }}</td>
                                <td class="small">{{ $r->sectionLabel() }}</td>
                                <td class="small">
                                    {{ optional($r->createdBy)->name ?: '—' }}
                                    @if($r->department_role)
                                        <div class="gx-stock-spec">{{ $r->departmentLabel() }}@if($r->department_checked_at) · head checked {{ $r->department_checked_at->local()->dmy() }}@endif</div>
                                    @endif
                                </td>
                                <td class="text-end fw-semibold">{{ $r->items_count }}</td>
                                <td class="text-end fw-semibold">@include('store.stock.requisitions._amount', ['amount' => $r->items_sum_amount])</td>
                                <td>
                                    @php([$class, $icon] = $badges[$r->status] ?? ['bg-light text-dark', 'bi-dot'])
                                    <span class="badge {{ $class }}"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $r->progressLabel() }}</span>
                                    @if(($filters['scope'] ?? 'open') === 'open')
                                        @php([$sinceText, $sinceClass] = \App\Models\PurchaseRequisition::waitingSinceBadge($details[$r->id]['days'] ?? null))
                                        <div class="gx-stock-spec">Waiting: <span class="{{ $sinceClass }}">{{ $sinceText }}</span></div>
                                    @endif
                                </td>
                                <td class="text-end gx-stock-actions">
                                    <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>View
                                    </a>
                                    {{-- Print and download are the existing
                                         single-requisition routes, reachable
                                         from the queue as well as the list. --}}
                                    <a href="{{ route('store.stock.requisitions.pdf', $r) }}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-secondary">
                                        <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF
                                    </a>
                                    {{-- Correct the sheet before it goes any
                                         further. Opens the ordinary requisition
                                         edit form — there is no second edit UI —
                                         and is offered only while the Store's
                                         correction window is open and only to
                                         someone holding the correction
                                         permission, which is the same pair the
                                         controller checks on the way in. --}}
                                    @if($canEdit && $r->isOpenToStoreCorrection())
                                        <a href="{{ route('store.stock.requisitions.edit', $r) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                                        </a>
                                    @endif
                                    @include('store.stock.requisitions._review-actions', ['requisition' => $r, 'small' => true])
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="{{ $pickColumn ? 11 : 10 }}" class="gx-stock-empty">
                                <span class="gx-stock-empty-icon"><i class="bi bi-inbox" aria-hidden="true"></i></span>
                                <div class="gx-stock-empty-title">{{ $hasFilters ? 'Nothing matches this filter' : (($filters['ready'] ?? false) ? 'Nothing is ready to merge' : 'Nothing waiting for the Store') }}</div>
                                <div class="gx-stock-empty-hint">{{ $hasFilters ? 'Try a different month or status.' : (($filters['ready'] ?? false) ? 'A Monthly requisition comes here by itself when the Store presses Received. Individual requisitions come here when two or more wait for Received.' : 'Nothing is waiting for the Store. Choose Show: Everything sent to Store to see the ones that have moved on.') }}</div>
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $requisitions->links() }}</div>
        </div>
    </div>

    @include('store.stock._searchable')
</div>

<script>
    // The merge selection, the Individual selection and the Show / Status filter. They read the page
    // as it is NOW, so they run again whenever the list is reloaded by the Month picker.
    (function () {
        function setup() {
            // Individual sheets: pick two or more to merge into one.
            const ind = Array.from(document.querySelectorAll('[data-ind-row]'));
            const indCount = document.querySelector('[data-ind-count]');
            const indSubmit = document.querySelector('[data-ind-submit]');
            if (indCount && indSubmit) {
                const indPick = document.querySelector('[data-ind-pick]');
                const refreshInd = () => {
                    const n = ind.filter(r => r.checked).length;
                    indCount.textContent = n + ' selected';
                    indSubmit.disabled = n < 2;
                    if (indPick) indPick.querySelector('span').textContent = n === ind.length ? 'Clear selection' : 'Select all';
                };
                ind.forEach(r => r.addEventListener('change', refreshInd));
                indPick?.addEventListener('click', () => {
                    const on = !ind.every(r => r.checked);
                    ind.forEach(r => { r.checked = on; });
                    refreshInd();
                });
                refreshInd();
            }

            // Merge selection: one month at a time — ticking a sheet greys out the
            // other months' rows, so the server's one-month rule is never a surprise.
            const rows = Array.from(document.querySelectorAll('[data-merge-row]'));
            const all = document.querySelector('[data-merge-all]');
            const count = document.querySelector('[data-merge-count]');
            const submit = document.querySelector('[data-merge-submit]');
            if (count && submit) {
                const pick = document.querySelector('[data-merge-pick]');
                const refresh = () => {
                    const ticked = rows.filter(r => r.checked);
                    const month = ticked.length ? ticked[0].dataset.month : null;
                    rows.forEach(r => { r.disabled = month !== null && r.dataset.month !== month; });
                    count.textContent = ticked.length + ' selected';
                    submit.disabled = ticked.length === 0;
                    const full = ticked.length > 0 && ticked.length === rows.filter(r => !r.disabled).length;
                    if (all) all.checked = full;
                    if (pick) pick.querySelector('span').textContent = full ? 'Clear selection' : 'Select all';
                };
                rows.forEach(r => r.addEventListener('change', refresh));
                // One month: the month already ticked, else the oldest on the list.
                const tickMonth = (on) => {
                    const month = (rows.find(r => r.checked) || rows[0])?.dataset.month;
                    rows.forEach(r => { if (r.dataset.month === month) r.checked = on; });
                    refresh();
                };
                all?.addEventListener('change', () => tickMonth(all.checked));
                pick?.addEventListener('click', () => tickMonth(rows.some(r => !r.disabled && !r.checked
                    && r.dataset.month === (rows.find(x => x.checked) || rows[0]).dataset.month)));
                refresh();
            }

            // Status only makes sense across everything (see "Show").
            const scope = document.getElementById('scopeFilter');
            const wrap = document.getElementById('statusFilterWrap');
            if (scope && wrap) {
                scope.addEventListener('change', function () {
                    wrap.hidden = scope.value === 'open';
                    if (scope.value === 'open') { document.getElementById('statusFilter').value = ''; }
                });
            }
        }

        setup();
        document.addEventListener('gx:list-swapped', setup);
    })();
</script>
@endsection
