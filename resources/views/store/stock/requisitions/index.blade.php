@extends('layouts.app')

@section('title', 'General Stock — Purchase Requisition')

@php
    // Drives the Clear button only — the filtering itself is the controller's.
    $isFinal = ($filters['level'] ?? null) === \App\Models\PurchaseRequisition::LEVEL_FINAL;
    $hasFilters = collect($filters)->except(['type', 'level', 'origin'])->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty();

    // One badge style per status, worst-to-best left to right in the flow.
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
        ['label' => 'Purchase Requisition'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="clipboard-check" eyebrow="General Stock" :title="$isFinal ? 'Final Requisitions' : 'Purchase Requisition'"
                   :copy="$isFinal ? 'The Store\'s sheets that go for approval and purchase: merged from the departments, or raised directly by the Store.' : 'Purchase requests and where each one stands.'">
        <x-slot:actions>
            {{-- The month compiled across the whole company — the Store's
                 view, offered only to whoever works the Store's side
                 (worksStoreDesk). The controller refuses everyone else. --}}
            @if(\App\Models\PurchaseRequisition::worksStoreDesk(auth()->user()))
            <a href="{{ route('store.stock.requisitions.report') }}" class="btn btn-outline-secondary">
                <i class="bi bi-calendar3 me-1" aria-hidden="true"></i>Monthly Report
            </a>
            @endif
            @if(\App\Models\PurchaseRequisition::canViewCategorySummary(auth()->user()))
            <a href="{{ route('store.stock.requisitions.category-summary') }}" class="btn btn-outline-secondary">
                <i class="bi bi-pie-chart me-1" aria-hidden="true"></i>Category Summary
            </a>
            @endif
            @if(\App\Models\PurchaseRequisition::worksStoreDesk(auth()->user()))
            @if(\App\Http\Controllers\Store\RequisitionWindowController::canManage(auth()->user()))
            <a href="{{ route('store.stock.requisitions.window.edit') }}" class="btn btn-outline-secondary">
                <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Monthly Window
            </a>
            @endif
            @if(request('level') !== 'final')
            <a href="{{ route('store.stock.requisitions.index', ['level' => 'final']) }}" class="btn btn-outline-secondary">
                <i class="bi bi-files me-1" aria-hidden="true"></i>Final Requisitions
            </a>
            @endif
            @endif
            @if(\App\Http\Controllers\Store\DepartmentStockController::canOpen(auth()->user()))
                <a href="{{ route('store.stock.department-stock') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-diagram-3 me-1" aria-hidden="true"></i>Department Stock
                </a>
            @endif
            {{-- One entry form covers both cases: a one-item requisition is
                 simply this form with a single line, so there is nothing for
                 a separate "Single Item" button to open. --}}
            @if(\App\Models\PurchaseRequisition::levelFor(auth()->user()) === \App\Models\PurchaseRequisition::LEVEL_DEPARTMENT)
                {{-- A department raises either kind: Monthly is merged by the Store
                     with the month's others; Individual is a one-off that is not merged. --}}
                <a href="{{ route('store.stock.requisitions.create', ['type' => 'individual']) }}" class="btn btn-outline-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Individual Requisition
                </a>
                <a href="{{ route('store.stock.requisitions.create', ['type' => 'monthly']) }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Monthly Requisition
                </a>
            @else
                @if(\App\Models\RequisitionDepartmentHead::departmentOf(auth()->user()))
                    {{-- The Store's own monthly needs, raised like any department's:
                         head step, Received, then merged into the Final Requisition. --}}
                    <a href="{{ route('store.stock.requisitions.create', ['type' => 'monthly', 'raise_as' => 'department']) }}" class="btn btn-outline-primary">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Monthly Requisition
                    </a>
                @endif
                <a href="{{ route('store.stock.requisitions.create') }}" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Requisition
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    @include('store._flash')

    {{-- The Store's queue is Store-only and Department Review is for a
         department head, so the tab strip shows only to someone who has at
         least one of those queues, or who holds the Requirement vs Issue
         permission — a plain department user sees this screen with no tabs at
         all, exactly as before. --}}
    @if(\App\Models\PurchaseRequisition::worksStoreDesk(auth()->user())
        || ($departmentReviewCount ?? null) !== null
        || \App\Services\RequirementVsIssueService::canView(auth()->user()))
        @include('store.stock.requisitions._tabs', ['active' => 'index'])
    @endif

    {{-- The Stock Summary — Purchase View and Issue View. Store Head (and
         Admin) only: the controller builds it for nobody else, so for every
         other user this card is not in the page at all. --}}
    @if($stockSummary)
        <div class="card gx-stock-card mb-4" id="stock-summary">
            <div class="gx-stock-card-body">
                @include('store.stock.requisitions._stock-summary', [
                    'stockSummary' => $stockSummary,
                    'stockSummaryPage' => $stockSummaryPage,
                    // The list below is what this page is for; the items are in the downloads.
                    'showTable' => false,
                ])
            </div>
        </div>
    @endif

    <div class="card gx-stock-card" id="reqRegion">
        <div class="gx-stock-card-body">
            <div class="gx-stock-card-head">
                <h5 class="mb-0">{{ $isFinal ? 'Final Requisitions' : 'Requisitions' }} <span class="badge bg-primary-subtle text-primary ms-1">{{ $requisitions->total() }}</span></h5>
            </div>

            @if($isFinal)
                @php($origins = [
                    '' => ['All', 'bi-list-ul', array_sum($originCounts)],
                    'merged' => ['Merged from departments', 'bi-intersect', $originCounts['merged']],
                    'direct' => ['Raised directly by Store', 'bi-pencil-square', $originCounts['direct']],
                ])
                <ul class="nav nav-pills gap-1 mb-3" aria-label="How the Final Requisition was made">
                    @foreach($origins as $value => [$label, $icon, $count])
                        <li class="nav-item">
                            <a class="nav-link py-1 px-3 {{ ($filters['origin'] ?? '') === (string) $value ? 'active' : '' }}"
                               href="{{ route('store.stock.requisitions.index', array_filter(request()->except(['origin', 'page']) + ['origin' => $value], fn ($v) => $v !== null && $v !== '')) }}">
                                <i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                                <span class="badge bg-white text-body ms-1">{{ number_format($count) }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @else
                @include('store.stock.requisitions._type-tabs', ['route' => 'store.stock.requisitions.index', 'current' => $filters['type'] ?? '', 'counts' => $typeCounts])
            @endif

            <form method="GET" class="row g-3 gx-stock-filter mb-4">
                <div class="col-12 col-md-6 col-xl-3">
                    <x-month-picker :value="$filters['month'] ?? ''" ajax="#reqRegion" />
                </div>
                <div class="col-6 col-md-3 col-xl-2">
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
                <div class="col-12 col-md-6 col-xl-3">
                    <label class="form-label" for="search">Search</label>
                    <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Requisition no, requester, SKU or item">
                </div>
                <div class="col-12 col-xl-2 gx-stock-filter-actions">
                    {{-- Filter and Clear stay on the Final Requisitions list. --}}
                    @if($isFinal)
                        <input type="hidden" name="level" value="final">
                    @endif
                    @if($filters['origin'] ?? false)
                        <input type="hidden" name="origin" value="{{ $filters['origin'] }}">
                    @endif
                    @if($filters['type'] ?? false)
                        <input type="hidden" name="type" value="{{ $filters['type'] }}">
                    @endif
                    <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                    @if($hasFilters)
                        <a href="{{ route('store.stock.requisitions.index', $isFinal ? ['level' => 'final'] : []) }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </div>
            </form>

            <div class="table-responsive">
                <table class="table align-middle gx-stock-table">
                    <thead>
                        <tr>
                            {{-- No "Type" column: every requisition now comes
                                 from the one entry form, so it read "Multiple
                                 Items" on every row and only cost width. The
                                 mode is still stored and still shown on the
                                 requisition itself. --}}
                            <th style="width:48px;">SL</th>
                            <th style="min-width:240px;">Requisition No</th>
                            @if($isFinal)<th style="min-width:190px;">Made From</th>@endif
                            <th style="min-width:110px;">Date</th>
                            {{-- Made From already says whose needs a final sheet holds. --}}
                            @unless($isFinal)<th style="min-width:140px;">Section</th>@endunless
                            {{-- In the order it happens: Raised By is the account that
                                 typed the sheet, Requested By the head it then goes to. --}}
                            <th style="min-width:150px;">Raised By</th>
                            <th style="min-width:150px;">Requested By</th>
                            <th class="text-end" style="min-width:80px;">Items</th>
                            <th class="text-end" style="min-width:130px;">Total Amount</th>
                            <th style="min-width:150px;">Status</th>
                            <th class="text-end gx-stock-actions">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($requisitions as $r)
                            <tr>
                                <td class="text-muted small">{{ $requisitions->firstItem() + $loop->index }}</td>
                                <td>
                                    <div class="fw-bold text-slate-900">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</div>
                                </td>
                                @if($isFinal)
                                    <td class="small">
                                        @if($r->mergedSources->isNotEmpty())
                                            <span class="badge bg-info-subtle text-info-emphasis"><i class="bi bi-intersect me-1" aria-hidden="true"></i>Merged</span>
                                            <div class="gx-stock-spec">{{ $r->mergedSources->count() }} {{ \Illuminate\Support\Str::plural('requisition', $r->mergedSources->count()) }}: {{ $r->mergedSources->map(fn ($s) => $s->sectionLabel())->unique()->implode(', ') }}</div>
                                        @elseif($r->was_merged)
                                            <span class="badge bg-info-subtle text-info-emphasis"><i class="bi bi-intersect me-1" aria-hidden="true"></i>Merged</span>
                                            <div class="gx-stock-spec">Its requisitions were released</div>
                                        @else
                                            <span class="badge bg-secondary-subtle text-secondary-emphasis"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Raised directly</span>
                                            <div class="gx-stock-spec">By the Store, not merged</div>
                                        @endif
                                    </td>
                                @endif
                                <td class="small text-nowrap">{{ optional($r->requisition_date)->dmy() ?? '—' }}</td>
                                @unless($isFinal)<td class="small">{{ $r->sectionLabel() }}</td>@endunless
                                <td class="small text-muted">{{ optional($r->createdBy)->name ?: '—' }}</td>
                                <td class="small">{{ $r->requestedByName() ?: '—' }}</td>
                                <td class="text-end fw-semibold">{{ $r->items_count }}</td>
                                <td class="text-end fw-semibold">@include('store.stock.requisitions._amount', ['amount' => $r->listAmountFor(auth()->user())])</td>
                                <td>
                                    @php([$class, $icon] = $badges[$r->status] ?? ['bg-light text-dark', 'bi-dot'])
                                    <span class="badge {{ $class }}"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $statusLabels[$r->status] ?? $r->status }}</span>
                                </td>
                                <td class="text-end gx-stock-actions">
                                    <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>View
                                    </a>
                                    {{-- The raiser's own draft, or — for the Store — any department sheet still open to its correction (Edit also adds items). --}}
                                    @if($r->isEditable() || (($canEdit ?? false) && $r->isOpenToStoreCorrection()))
                                        <a href="{{ route('store.stock.requisitions.edit', $r) }}" class="btn btn-sm btn-outline-secondary">
                                            <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                                        </a>
                                    @endif
                                    @if($r->canBeDeletedBy(auth()->user()) && auth()->user()->hasRole('admin'))
                                        <button type="button" class="btn btn-sm btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteRequisition{{ $r->id }}">
                                            <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                                        </button>
                                        <x-action-modal :id="'deleteRequisition'.$r->id"
                                                        :action="route('store.stock.requisitions.destroy', $r)"
                                                        method="DELETE"
                                                        :title="'Delete '.$r->requisition_no"
                                                        :required="$r->deleteNeedsReason()"
                                                        submit-label="Delete" submit-icon="bi-trash" submit-class="btn-danger"
                                                        :placeholder="$r->deleteNeedsReason() ? 'Why is this requisition being deleted?' : null">
                                            The requisition and all its item lines will be removed. Its history is kept.
                                        </x-action-modal>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="gx-stock-empty">
                                <span class="gx-stock-empty-icon"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
                                <div class="gx-stock-empty-title">{{ $hasFilters ? 'No requisitions match this filter' : 'No requisitions raised yet' }}</div>
                                <div class="gx-stock-empty-hint">{{ $hasFilters ? 'Try a different month or status.' : 'Raise one with New Requisition above.' }}</div>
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
@endsection
