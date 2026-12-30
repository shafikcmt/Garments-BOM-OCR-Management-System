@extends('layouts.app')

@section('title', 'General Stock — '.$requisition->requisition_no)

@php
    $qty = fn ($v) => \App\Support\Quantity::whole($v);
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
    $date = fn ($v) => $v ? $v->dmy() : '—';

    $badges = [
        'draft' => 'bg-secondary-subtle text-secondary-emphasis',
        'submitted' => 'bg-primary-subtle text-primary',
        'store_reviewed' => 'bg-info-subtle text-info-emphasis',
        'approved' => 'bg-success-subtle text-success',
        'purchase_action_taken' => 'bg-dark-subtle text-dark',
        'cancelled' => 'bg-danger-subtle text-danger',
    ];

    // The latest Return and the Cancel, for the banners (their reasons live
    // in the history).
    $lastReturn = $requisition->actions->firstWhere('action', \App\Models\PurchaseRequisitionAction::RETURNED);
    $cancelAction = $requisition->actions->firstWhere('action', \App\Models\PurchaseRequisitionAction::CANCELLED);

    // To Be Procured and Amount are worked out from the Store's stock: a viewer
    // who may not see stock gets the requested quantity and its amount instead.
    $showAdjustment = $showAdjustment ?? false;
    $canAdjust = $canAdjust ?? false;
    $adjustMonths = $showAdjustment ? $requisition->planningMonths() : [];
    $total = $requisition->items->sum(fn ($l) => $l->amountFor($showStockFigures));
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'Store', 'url' => \App\Models\PurchaseRequisition::seesEveryRequisition(auth()->user()) ? route('store.dashboard') : null],
        ['label' => 'General Stock'],
        ['label' => 'Purchase Requisition', 'url' => route('store.stock.requisitions.index')],
        ['label' => $requisition->requisition_no],
    ]" />

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3">
            <div class="d-flex align-items-center gap-3">
                <span class="app-stat-icon gx-stock-hero-icon"><i class="bi bi-clipboard-check" aria-hidden="true"></i></span>
                <div>
                    <div class="app-hero-eyebrow">Purchase Requisition</div>
                    <h3 class="app-hero-title mb-0">{{ $requisition->requisition_no }}</h3>
                    <p class="app-hero-copy mb-0">
                        {{-- progressLabel(), not statusLabel(): the internal
                             names describe the Store's workflow, and "Store
                             Reviewed" means nothing to the department that sent
                             the request in. This says "Sent to Store" /
                             "Received by Store" / "Approved". --}}
                        <span class="badge {{ $badges[$requisition->status] ?? 'bg-light text-dark' }}">{{ $requisition->progressLabel() }}</span>
                        @if($requisition->store_ack_at)
                            · received {{ $requisition->store_ack_at->local()->dmy() }}
                        @endif
                        · {{ optional($requisition->requisition_date)->dmy() }}
                        · {{ $requisition->items->count() }} item(s)
                    </p>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                {{-- The Store's two review steps. Each shows only at its own
                     stage and only for whoever holds its permission, so a
                     department user reading their own submission sees the
                     status and no buttons. --}}
                @include('store.stock.requisitions._review-actions', ['requisition' => $requisition])
                {{-- Editable either because it is still the requester's draft,
                     or because the Store is correcting a department's sheet on
                     the way through — the two doors authorizeEditable() opens.
                     $canCorrect carries the correction permission so a viewer
                     who could not save is not offered the button. --}}
                @if($requisition->isEditable() || (($canCorrect ?? false) && $requisition->isOpenToStoreCorrection()))
                    <a href="{{ route('store.stock.requisitions.edit', $requisition) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                    </a>
                @endif
                @if($requisition->canBeCancelledBy(auth()->user()))
                    {{-- Closed for good, with a reason; stays on record. --}}
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#cancelRequisition{{ $requisition->id }}">
                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel Requisition
                    </button>
                    <x-action-modal :id="'cancelRequisition'.$requisition->id"
                                    :action="route('store.stock.requisitions.cancel', $requisition)"
                                    :title="'Cancel '.$requisition->requisition_no"
                                    :required="true"
                                    placeholder="Why is this requisition being cancelled?"
                                    submit-label="Cancel Requisition" submit-icon="bi-x-circle" submit-class="btn-danger">
                        It is closed for good and no longer counted. It stays on record with its history.
                    </x-action-modal>
                @endif
                @if($canDelete)
                    {{-- A draft: its raiser or Admin, reason optional. Once
                         submitted: Admin only, reason required. --}}
                    <button type="button" class="btn btn-outline-danger" data-bs-toggle="modal" data-bs-target="#deleteRequisition{{ $requisition->id }}">
                        <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                    </button>
                    <x-action-modal :id="'deleteRequisition'.$requisition->id"
                                    :action="route('store.stock.requisitions.destroy', $requisition)"
                                    method="DELETE"
                                    :title="'Delete '.$requisition->requisition_no"
                                    :required="$requisition->deleteNeedsReason()"
                                    submit-label="Delete" submit-icon="bi-trash" submit-class="btn-danger"
                                    :placeholder="$requisition->deleteNeedsReason() ? 'Why is this submitted requisition being deleted?' : null">
                        The requisition and all its item lines will be removed. Its history is kept.
                    </x-action-modal>
                @endif
                {{-- Prints the same document as the PDF, without saving a file first. --}}
                <button type="button" class="btn btn-outline-secondary" data-print-pdf="{{ route('store.stock.requisitions.pdf', $requisition) }}">
                    <i class="bi bi-printer me-1" aria-hidden="true"></i>Print
                </button>
                <a href="{{ route('store.stock.requisitions.pdf', $requisition) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF
                </a>
                <a href="{{ route('store.stock.requisitions.excel', $requisition) }}" class="btn btn-outline-secondary">
                    <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Excel
                </a>
                @unless($requisition->isDepartmentLevel())
                    {{-- Like the Monthly Report: the whole sheet, then one per category. --}}
                    <a href="{{ route('store.stock.requisitions.pdf', [$requisition, 'view' => 'category']) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                        <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PDF by Category
                    </a>
                    <a href="{{ route('store.stock.requisitions.excel', [$requisition, 'view' => 'category']) }}" class="btn btn-outline-secondary">
                        <i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Excel by Category
                    </a>
                @endunless
                <a href="{{ route('store.stock.requisitions.index') }}" class="btn btn-outline-secondary">
                    <i class="bi bi-list-ul me-1" aria-hidden="true"></i>{{ \App\Models\PurchaseRequisition::listLabelFor(auth()->user()) }}
                </a>
            </div>
        </div>
    </div>

    @include('store.stock._stock-ui')
    @include('store._flash')

    {{-- Items the department asked for that the Item Master has never
         carried. The Store decides whether they belong in the master, so
         this is offered only to a Store-side viewer who may create items
         ($promotableLines is empty for anyone else). Each button opens the
         Item Master's own Add form, seeded with the typed name, and the save
         links the line back to the new item. --}}
    @if($promotableLines->isNotEmpty())
        <div class="alert alert-warning border-0 shadow-sm rounded-3 mb-4">
            <div class="d-flex align-items-start gap-3 flex-wrap">
                <i class="bi bi-exclamation-triangle-fill fs-5" aria-hidden="true"></i>
                <div class="flex-grow-1">
                    <div class="fw-semibold mb-1">
                        {{ $promotableLines->count() }} {{ $promotableLines->count() === 1 ? 'item on this requisition is' : 'items on this requisition are' }} not in the Item Master.
                    </div>
                    <div class="small mb-2">Add each one to the master so it can be received, issued and reported like any other item. The line is linked to the new item automatically.</div>
                    <ul class="list-unstyled mb-0 d-flex flex-column gap-1">
                        @foreach($promotableLines as $line)
                            <li class="d-flex align-items-center gap-2 flex-wrap">
                                <span class="fw-semibold">{{ $line->custom_item_name }}</span>
                                @if($line->specification)<span class="text-muted small">— {{ $line->specification }}</span>@endif
                                <a href="{{ route('store.stock.items.index', ['requisition_item' => $line->id]) }}" class="btn btn-sm btn-outline-dark">
                                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add to Item Master
                                </a>
                            </li>
                        @endforeach
                    </ul>
                </div>
            </div>
        </div>
    @endif

    {{-- Header block, mirroring rows 3-8 of the reference sheet. --}}
    <div class="card gx-stock-card mb-4">
        <div class="gx-stock-card-body">
            @php($header = app(\App\Services\RequisitionHeaderResolver::class)->forDocument($requisition, $departmentHeadName ?? null))
            {{-- Key facts as tiles; the approval chain as steps below. --}}
            <div class="gx-facts">
                <div class="gx-fact"><span>Requisition Date</span><b>{{ optional($requisition->requisition_date)->dmy() ?? '—' }}</b></div>
                @if($kind = $requisition->kind())
                    <div class="gx-fact"><span>Kind</span><b>{{ \App\Models\PurchaseRequisition::typeLabels()[$kind] }}@if($kind === \App\Models\PurchaseRequisition::TYPE_INDIVIDUAL) <em>· not merged</em>@endif</b></div>
                @endif
                <div class="gx-fact"><span>Type</span><b>{{ \App\Models\PurchaseRequisition::modeLabels()[$requisition->mode] ?? $requisition->mode }}</b></div>
                <div class="gx-fact">
                    <span>Level</span>
                    <b>{{ $requisition->levelLabel() }}@if($requisition->isDepartmentLevel() && $requisition->department_role) <em>· {{ $requisition->departmentLabel() }}</em>@endif</b>
                </div>
                <div class="gx-fact"><span>Submitted</span><b>{{ $requisition->submitted_at?->local()->dmyTime24() ?: 'Not yet' }}</b></div>
                <div class="gx-fact"><span>Unit</span><b>{{ $header['unit_name'] ?: '—' }}</b></div>
                <div class="gx-fact"><span>Section</span><b>{{ $header['section'] ?: $requisition->sectionLabel() }}</b></div>
                <div class="gx-fact"><span>Requested by</span><b>{{ $header['user_name'] ?: '—' }}</b></div>
                <div class="gx-fact"><span>Contact</span><b>{{ $header['contact'] ?: '—' }}</b></div>
            </div>

            {{-- One step per configured signature box, the same boxes the PDF and
                 Excel print (Admin > Settings). --}}
            <div class="gx-sign-steps" aria-label="Approval steps">
                @foreach($signatures as $box)
                    @php($done = (bool) $box['signed_at'])
                    <div class="gx-sign-step {{ $done ? 'is-done' : '' }}">
                        <span class="gx-sign-dot" aria-hidden="true">@if($done)<i class="bi bi-check-lg"></i>@else{{ $loop->iteration }}@endif</span>
                        <div>
                            <div class="gx-sign-label">{{ $box['label'] }}@if($box['title'] !== '') <span>({{ $box['title'] }})</span>@endif</div>
                            <div class="gx-sign-value">
                                @if($done)
                                    {{ $box['name'] }} · {{ $box['signed_at']->dmy() }}
                                @elseif($box['stamped'])
                                    Pending @if($requisition->usesStageEngine() && $box['name'] !== '')· {{ $box['name'] }}@endif
                                @else
                                    {{ $box['name'] !== '' ? $box['name'] : '—' }}
                                @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($requisition->isCancelled())
                <div class="alert alert-danger border-0 mt-3 mb-0 small">
                    <strong>Cancelled</strong>@if($cancelAction) by {{ $cancelAction->actorName() }} on {{ $cancelAction->created_at?->local()->dmy() }}: {{ $cancelAction->comment }}@endif
                    <span class="d-block mt-1">This requisition is closed and is not counted anywhere.</span>
                </div>
            @elseif($requisition->returnedToRaiser() && ! $requisition->rejectedByDepartmentHead() && $lastReturn)
                {{-- A stage-engine sheet sent back to its raiser by a later stage. --}}
                <div class="alert alert-warning border-0 mt-3 mb-0 small">
                    <strong>Returned by {{ $lastReturn->actorName() }}</strong> ({{ $lastReturn->stageLabel() }}) on {{ $lastReturn->created_at?->local()->dmy() }}:
                    {{ $lastReturn->comment }}
                    <span class="d-block mt-1">Amend the requisition and submit it again, or cancel it.</span>
                </div>
            @elseif($requisition->usesStageEngine() && $lastReturn && $requisition->current_stage > 1 && ($lastReturn->meta['stage_sequence'] ?? 0) > $requisition->current_stage)
                {{-- Sent back one stage, to the approver now holding it. --}}
                <div class="alert alert-warning border-0 mt-3 mb-0 small">
                    <strong>Returned by {{ $lastReturn->actorName() }}</strong> ({{ $lastReturn->stageLabel() }}) on {{ $lastReturn->created_at?->local()->dmy() }}:
                    {{ $lastReturn->comment }}
                </div>
            @endif

            @if($requisition->rejectedByDepartmentHead())
                <div class="alert alert-warning border-0 mt-3 mb-0 small">
                    <strong>Returned by {{ optional($requisition->headCheckedBy())->name ?: 'the '.strtolower($requisition->reviewLevelLabel()) }}</strong>
                    on {{ $requisition->headCheckedAt()?->dmy() }}:
                    {{ $requisition->department_review_note ?: 'No reason given.' }}
                    @if($requisition->isEditable())
                        <span class="d-block mt-1">Amend the requisition and submit it again.</span>
                    @endif
                </div>
            @endif

            {{-- Step 4: where a department sheet went, and what a final sheet
                 was made from. A sheet this viewer may not open is named,
                 not linked. --}}
            @if($requisition->mergedInto)
                <div class="alert alert-info border-0 mt-3 mb-0 small">
                    <i class="bi bi-intersect me-1" aria-hidden="true"></i><strong>Merged into {{ $requisition->isIndividual() ? 'individual' : 'final' }} requisition</strong>
                    @if($requisition->mergedInto->isVisibleTo(auth()->user()))
                        <a href="{{ route('store.stock.requisitions.show', $requisition->mergedInto) }}" class="fw-semibold">{{ $requisition->mergedInto->requisition_no }}</a>
                    @else
                        {{ $requisition->mergedInto->requisition_no }}
                    @endif
                    ({{ $requisition->mergedInto->progressLabel() }})@if($requisition->merged_at) on {{ $requisition->merged_at->local()->dmy() }}@endif.
                    <span class="d-block mt-1">{{ $requisition->isIndividual() ? 'That requisition carries these items through the rest of the approval.' : 'The final requisition carries these items through Store Head, Finance & Commercial and Operation Head approval.' }}</span>
                </div>
            @elseif($requisition->isReadyToMerge())
                <div class="alert alert-light border mt-3 mb-0 small">
                    <i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>Received by Store. Waiting to be merged into the final requisition.
                </div>
            @endif
            @if($requisition->mergedSources->isNotEmpty())
                <div class="gx-merged mt-3">
                    <div class="gx-merged-head"><i class="bi bi-intersect me-1" aria-hidden="true"></i>Merged from {{ $requisition->mergedSources->count() }} {{ $requisition->isIndividual() ? 'individual' : 'department' }} requisition{{ $requisition->mergedSources->count() === 1 ? '' : 's' }}</div>
                    <div class="gx-merged-chips">
                        @foreach($requisition->mergedSources as $source)
                            @php($label = $source->indentSection?->name ?: ($source->departmentLabel() ?: ucfirst(strtolower(explode('/', $source->requisition_no)[1] ?? $source->requisition_no))))
                            @if($source->isVisibleTo(auth()->user()))
                                <a href="{{ route('store.stock.requisitions.show', $source) }}" class="gx-mchip" title="{{ $source->requisition_no }}"><b>{{ $label }}</b><span>{{ \Illuminate\Support\Str::afterLast($source->requisition_no, '/') ? '#'.\Illuminate\Support\Str::afterLast($source->requisition_no, '/') : '' }}</span></a>
                            @else
                                <span class="gx-mchip" title="{{ $source->requisition_no }}"><b>{{ $label }}</b></span>
                            @endif
                        @endforeach
                    </div>
                </div>
            @endif

            {{-- A merge writes its source numbers into Remarks; the chips above already show them. --}}
            @if($requisition->remarks && ! ($requisition->mergedSources->isNotEmpty() && \Illuminate\Support\Str::startsWith($requisition->remarks, 'Merged from')))
                <div class="alert alert-light border mt-3 mb-0 small"><strong>Remarks:</strong> {{ $requisition->remarks }}</div>
            @endif
        </div>
    </div>

    @include('store.stock.requisitions._stage-tracker', ['stageTracker' => $stageTracker ?? [], 'requisition' => $requisition])

    {{-- Item table, column for column with the reference sheet. --}}
    <div class="card gx-stock-card" id="gxItemsCard">
        <div class="gx-stock-card-body">
            <div class="gx-stock-card-head">
                <h5 class="mb-0">Items</h5>
                <span class="text-muted small">Total Amount: <strong class="text-slate-900" data-adj-total="1">{{ $money($total) }}</strong></span>
            </div>

            {{-- The planning groups are on the PDF and Excel; the Store picks which. --}}
            @if($requisition->planningMonthsChangeableBy(auth()->user()))
                <form method="POST" action="{{ route('store.stock.requisitions.planning-months', $requisition) }}" class="d-flex flex-wrap align-items-center gap-2 mb-3">
                    @csrf
                    <span class="small fw-semibold">To Be Procured on PDF and Excel for</span>
                    <x-planning-months :value="$requisition->planningMonths()" label="" apply="Save" />
                </form>
            @endif

            @include('store.stock.requisitions._line-tools')

            @if($canAdjust)
                @include('store.stock.requisitions._adjust-bar', ['requisition' => $requisition])
            @endif

            <div class="gx-line-scroll">
                <table class="table align-middle mb-0 gx-line-table">
                    @include('store.stock.requisitions._line-cols', ['withCategory' => true, 'scale' => 1.12, 'adjust' => $showAdjustment, 'groups' => count($adjustMonths)])
                    <thead>
                        <tr>
                            <th class="text-center" rowspan="2" style="width:44px;">SL</th>
                            <th rowspan="2" class="text-nowrap">SKU</th>
                            <th rowspan="2" style="min-width:200px;">Name of Item</th>
                            <th rowspan="2">Uom</th>
                            <th rowspan="2" style="min-width:140px;">Specification / Brand</th>
                            <th rowspan="2">Type</th>
                            <th rowspan="2">Category</th>
                            <th rowspan="2" style="min-width:130px;">User Dept. / Section</th>
                            {{-- Stock in Hand and Safety Stock figures are shown to Store (and Admin / Management) only. --}}
                            @php($showStockFigures = $showStockFigures ?? false)
                            <th colspan="4" class="text-center gx-line-group">Stock Details</th>
                            <th colspan="3" class="text-center gx-line-group">Last Purchase Details</th>
                            @if($showAdjustment)
                                <th colspan="4" class="text-center gx-line-group">To Be Procured{{ $adjustMonths ? ' for 1 month' : '' }}</th>
                                @foreach($adjustMonths as $months)
                                    <th colspan="3" class="text-center gx-line-group">To Be Procured for {{ $months }} months</th>
                                @endforeach
                            @else
                                <th colspan="3" class="text-center gx-line-group">To Be Procured</th>
                            @endif
                            <th rowspan="2" style="min-width:120px;">Remarks</th>
                        </tr>
                        <tr>
                            <th class="text-end">Qty Requested</th>
                            <th class="text-end">Stock in Hand</th>
                            <th class="text-end">Safety Stock</th>
                            <th class="text-end">Cons. (Last Month)</th>
                            <th class="text-end">Qty</th>
                            <th class="text-end">Rate</th>
                            <th class="text-end gx-line-date">Date</th>
                            <th class="text-end">Qty</th>
                            @if($showAdjustment)<th class="text-end">Adj. Qty</th>@endif
                            <th class="text-end">Rate Appx.</th>
                            <th class="text-end">Amount</th>
                            @foreach($adjustMonths as $months)
                                <th class="text-end">Qty</th>
                                <th class="text-end">Rate</th>
                                <th class="text-end">Value</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody>
                        {{-- The Final Requisition reads by category — largest spend first,
                             the Category Summary's order — each closed by its own sum.
                             A department's sheet keeps the order it was written in. --}}
                        @php($entries = $requisition->printEntries())
                        @php($serial = 0)
                        @foreach($entries as $entry)
                            @if(isset($entry['sum']))
                                <tr class="gx-cat-sum">
                                    <td colspan="8" class="text-end">Category Sum: {{ $entry['sum'] }}</td>
                                    <td class="text-end">{{ $qty($entry['qty']) }}</td>
                                    <td colspan="6"></td>
                                    @if($showAdjustment)<td class="text-end">{{ $qty($entry['calculated']) }}</td>@endif
                                    <td class="text-end" @if($showAdjustment) data-adj-sum-qty="1" @endif>{{ $qty($entry['tbp']) }}</td>
                                    <td></td>
                                    <td class="text-end" @if($showAdjustment) data-adj-sum="1" @endif>{{ $money($entry['amount']) }}</td>
                                    @foreach($adjustMonths as $months)
                                        <td colspan="2"></td>
                                        <td class="text-end" data-adj-sum="{{ $months }}">{{ $money($entry['lines']->sum(fn ($l) => $l->planFor($months)['value'] ?? 0)) }}</td>
                                    @endforeach
                                    <td></td>
                                </tr>
                                @continue
                            @endif
                            @php($line = $entry['line'])
                            @php($original = ($originalQty ?? [])[$line->id] ?? null)
                            @php($notApproved = (float) $line->qty_requested <= 0)
                            <tr data-gx-row
                                data-cat="{{ optional($line->itemCategory)->name }}"
                                data-dept="{{ $line->user_dept }}"
                                data-search="{{ mb_strtolower(trim(implode(' ', array_filter([optional($line->stockItem)->sku, $line->displayName(), $line->specification, optional($line->itemCategory)->name, $line->user_dept, $line->remarks])))) }}"
                                @class(['gx-line-not-approved' => $notApproved])>
                                <td class="text-center gx-line-no">{{ ++$serial }}</td>
                                {{-- One row per item: the entry form's per-department
                                     lines were merged on save, so nothing here can
                                     repeat an item or its stock figure. --}}
                                <td class="small fw-semibold text-nowrap">{{ optional($line->stockItem)->sku ?: '—' }}</td>
                                <td class="fw-semibold text-slate-900">
                                    {{ $line->displayName() }}
                                    {{-- Said on the row, so whoever reads this
                                         requisition knows the item still has to
                                         be added to the master before it can be
                                         received against. --}}
                                    @if($line->isCustomItem())
                                        <span class="badge bg-warning-subtle text-warning-emphasis ms-1">
                                            {{ \App\Models\PurchaseRequisitionItem::NOT_IN_MASTER_NOTE }}
                                        </span>
                                    @endif
                                </td>
                                <td class="small">{{ $line->uom_snapshot ?: '—' }}</td>
                                <td class="small">{{ $line->specification ?: '—' }}</td>
                                <td class="small">{{ $line->type ? ($typeLabels[$line->type] ?? $line->type) : '—' }}</td>
                                <td class="small text-muted">{{ optional($line->itemCategory)->name ?: '—' }}</td>
                                <td class="small gx-line-dept">{!! str_replace('/', '/<wbr>', e($line->user_dept ?: '—')) !!}</td>

                                <td class="text-end fw-bold">
                                    {{ $qty($line->qty_requested) }}
                                    {{-- Changed by an approver: the original request stays in view. --}}
                                    @if($original)
                                        <span class="gx-line-original">Requested {{ $qty($original['qty']) }}@if($original['stages']) · changed at {{ $original['stages'] }}@endif</span>
                                    @endif
                                    @if($notApproved)
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis mt-1">Not approved</span>
                                    @endif
                                </td>
                                {{-- Columns stay for everyone; the figures are shown to the Store side only. --}}
                                <td class="text-end">{{ $showStockFigures ? $qty($line->stock_in_hand_snapshot) : '—' }}</td>
                                <td class="text-end">{{ $showStockFigures ? \App\Support\Quantity::safety($line->safety_stock_snapshot) : '—' }}</td>
                                <td class="text-end">{{ $qty($line->consumption_last_month_snapshot) }}</td>

                                <td class="text-end">{{ $qty($line->last_purchase_qty_snapshot) }}</td>
                                <td class="text-end">{{ $money($line->last_purchase_rate_snapshot) }}</td>
                                <td class="text-end small gx-line-date">{{ $date($line->last_purchase_date_snapshot) }}</td>

                                @if($showAdjustment)
                                    <td class="text-end">{{ $qty($line->calculatedProcureQty()) }}</td>
                                    @include('store.stock.requisitions._adjust-cell', ['calculated' => $line->calculatedProcureQty(), 'value' => $line->to_be_procured_qty, 'rate' => $line->rate_appx, 'editable' => $canAdjust && ! $notApproved])
                                @else
                                    <td class="text-end fw-bold">{{ $qty($line->procureQtyFor($showStockFigures)) }}</td>
                                @endif
                                <td class="text-end">{{ $money($line->rate_appx) }}</td>
                                <td class="text-end fw-semibold" @if($showAdjustment) data-adj-amount="1" @endif>{{ $money($line->amountFor($showStockFigures)) }}</td>
                                @foreach($adjustMonths as $months)
                                    @php($plan = $line->planFor($months))
                                    <td class="text-end" data-adj-plan="{{ $months }}" data-formula="{{ \App\Support\PlanningQty::qty($line->consumption_last_month_snapshot === null ? null : (float) $line->consumption_last_month_snapshot, $months) }}">{{ $qty($plan['qty'] ?? null) }}</td>
                                    <td class="text-end">{{ $money($line->rate_appx ?? $line->last_purchase_rate_snapshot) }}</td>
                                    <td class="text-end fw-semibold" data-adj-amount="{{ $months }}" data-rate="{{ (float) ($line->rate_appx ?? $line->last_purchase_rate_snapshot) }}">{{ $plan ? $money($plan['value']) : '—' }}</td>
                                @endforeach

                                <td class="small text-muted">{{ $line->remarks ?: '—' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                    <tfoot>
                        <tr>
                            <td colspan="{{ $showAdjustment ? 18 : 17 }}" class="text-end gx-stock-total-label">Total-</td>
                            <td class="text-end fw-bold" data-adj-total="1">{{ $money($total) }}</td>
                            @foreach($adjustMonths as $months)
                                <td colspan="2"></td>
                                <td class="text-end fw-bold" data-adj-total="{{ $months }}">{{ $money($requisition->items->sum(fn ($l) => $l->planFor($months)['value'] ?? 0)) }}</td>
                            @endforeach
                            <td></td>
                        </tr>
                    </tfoot>
                </table>
            </div>

            <p class="gx-stock-help mt-3 mb-0">
                @if($requisition->isDepartmentLevel() && $requisition->status === \App\Models\PurchaseRequisition::STATUS_SUBMITTED && ! $requisition->merged_into_id)
                    Consumption and last purchase are the figures as at
                    {{ optional($requisition->requisition_date)->dmy() }}, when this requisition was raised.
                    Stock in Hand, Safety Stock and To Be Procured follow the live stock until the Store receives it.
                @else
                    Stock, safety, consumption and last purchase are the figures as at
                    {{ optional($requisition->requisition_date)->dmy() }} — frozen when this requisition was raised,
                    so it still shows the position that justified it.
                    @if($requisition->isDepartmentLevel() && $requisition->store_ack_at)
                        Stock in Hand and Safety Stock were updated on {{ \App\Support\LocalTime::show($requisition->store_ack_at, 'd-M-Y') }}, when the Store received it.
                    @endif
                @endif
            </p>
        </div>
    </div>

    {{-- Step 3d: the person the sheet waits for may change quantities at
         their stage — up or down, 0 for "not approved" — with one reason
         for the save. Approving stays a separate click above. --}}
    @if($canChangeQty ?? false)
        <div class="card gx-stock-card mt-4" id="changeQuantities">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Change Quantities</h5>
                    <span class="text-muted small">Raise or lower a quantity, or enter 0 if a line is not approved. Then approve the requisition.</span>
                </div>

                @if($errors->has('qty') || $errors->has('qty.*') || $errors->has('comment'))
                    <div class="alert alert-warning py-2 small">
                        {{ $errors->first('qty') ?: ($errors->first('qty.*') ?: $errors->first('comment')) }}
                    </div>
                @endif

                <form method="POST" action="{{ route('store.stock.requisitions.stage-quantities', $requisition) }}">
                    @csrf
                    <div class="table-responsive">
                        <table class="table gx-table table-sm align-middle mb-3">
                            <thead>
                                <tr>
                                    <th style="width:44px;">SL</th>
                                    <th>SKU</th>
                                    <th>Name of Item</th>
                                    <th>Uom</th>
                                    <th class="text-end">Requested</th>
                                    <th class="text-end" style="width:160px;">New Qty</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($requisition->items as $i => $line)
                                    @php($original = ($originalQty ?? [])[$line->id] ?? null)
                                    <tr>
                                        <td class="text-muted">{{ $i + 1 }}</td>
                                        <td class="small fw-semibold text-nowrap">{{ optional($line->stockItem)->sku ?: '—' }}</td>
                                        <td class="fw-semibold">{{ $line->displayName() }}</td>
                                        <td class="small">{{ $line->uom_snapshot ?: '—' }}</td>
                                        <td class="text-end">{{ $qty($original['qty'] ?? $line->qty_requested) }}</td>
                                        <td>
                                            <input type="number" step="0.0001" min="0" required
                                                   class="form-control form-control-sm text-end"
                                                   name="qty[{{ $line->id }}]" aria-label="New quantity for {{ $line->displayName() }}"
                                                   value="{{ old('qty.'.$line->id, \App\Support\Quantity::plain($line->qty_requested)) }}">
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <label class="form-label fw-semibold" for="qtyChangeReason">Reason</label>
                    <textarea name="comment" id="qtyChangeReason" class="form-control mb-2" rows="2" maxlength="1000" required
                              placeholder="Why are the quantities being changed?">{{ old('comment') }}</textarea>
                    <div class="form-text mb-3">Saved in the requisition history with every line changed.</div>

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-save me-1" aria-hidden="true"></i>Save Qty Changes
                    </button>
                </form>
            </div>
        </div>
    @endif

    {{-- The Section / Department Head the sheet waits for may also add items
         their staff forgot. Changing a quantity of a line already on the
         sheet stays under Change Quantities above. --}}
    @if($canAddItems ?? false)
        @include('store.stock._searchable')
        <div class="card gx-stock-card mt-4" id="addItems">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Add Items</h5>
                    <span class="text-muted small">Add items that were missed. An item already on the list is changed under Change Quantities.</span>
                </div>

                @if($errors->has('new_items') || $errors->has('new_items.*') || $errors->has('add_comment'))
                    <div class="alert alert-warning py-2 small">
                        {{ $errors->first('new_items') ?: ($errors->first('new_items.*') ?: $errors->first('add_comment')) }}
                    </div>
                @endif

                <form method="POST" action="{{ route('store.stock.requisitions.stage-add-items', $requisition) }}" id="addItemsForm" novalidate>
                    @csrf
                    <div id="addItemsRows" class="d-grid gap-2 mb-2"></div>

                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                        <button type="button" class="btn btn-outline-primary btn-sm" id="addItemsAdd">
                            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Another Item
                        </button>
                        <span class="text-muted small" id="addItemsCount"></span>
                    </div>

                    <div class="row g-3 align-items-end">
                        <div class="col-12 col-lg">
                            <label class="form-label fw-semibold" for="addItemsReason">Reason <span class="text-danger">*</span></label>
                            <textarea name="add_comment" id="addItemsReason" class="form-control" rows="2" maxlength="1000" required
                                      placeholder="Why are these items being added?">{{ old('add_comment') }}</textarea>
                        </div>
                        <div class="col-12 col-lg-auto">
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Add Items to Requisition
                            </button>
                        </div>
                    </div>
                    <div class="form-text mt-2">Saved in the requisition history with every item added. Stock and last purchase are filled in for each item.</div>
                </form>
            </div>
        </div>

        <style>
            #addItems .gx-add-line { border: 1px solid #e2e8f0; border-radius: .75rem; background: #fff; padding: .7rem .8rem; }
            #addItems .gx-add-fields { display: grid; gap: .5rem .6rem; grid-template-columns: repeat(2, minmax(0, 1fr)); align-items: end; }
            @media (min-width: 992px) {
                #addItems .gx-add-fields { grid-template-columns: minmax(0, 3.2fr) minmax(0, 1.1fr) minmax(0, .7fr) minmax(0, .9fr) minmax(0, .9fr) minmax(0, 1.6fr) auto; }
            }
            @media (max-width: 991.98px) { #addItems .gx-add-field.is-item, #addItems .gx-add-field.is-remarks { grid-column: 1 / -1; } }
            #addItems .gx-add-field .form-label { font-size: .66rem; text-transform: uppercase; letter-spacing: .04em; font-weight: 750; color: #64748b; margin-bottom: .2rem; }
            #addItems .gx-add-hint { font-size: .72rem; color: #64748b; margin-top: .35rem; min-height: 1rem; }
            #addItems .gx-add-no { font-size: .72rem; font-weight: 700; color: #1d4ed8; }
        </style>
    @endif

    @include('store.stock.requisitions._history', ['requisition' => $requisition])

    @include('store.stock.requisitions._line-scroll')

    <style>
        .gx-line-table { border-collapse: separate; border-spacing: 0; }

        .gx-line-table thead th {
            font-size: .66rem; text-transform: uppercase; letter-spacing: .04em;
            font-weight: 750; color: #64748b; background: #f8fafc;
            border-bottom: 1px solid #e2e8f0; padding: .5rem; vertical-align: bottom;
        }
        .gx-line-table thead th.gx-line-group {
            background: #eef4ff; color: #1d4ed8; font-weight: 800; text-align: center !important;
        }
        .gx-line-table thead th:first-child { border-top-left-radius: 10px; }
        .gx-line-table thead th:last-child { border-top-right-radius: 10px; }

        .gx-line-table tbody td { padding: .5rem .45rem; border-bottom: 1px solid #eef2f7; vertical-align: top; }
        .gx-line-table tbody tr:nth-child(even) td { background: #fcfdff; }
        .gx-line-no { font-size: .78rem; font-weight: 700; color: #94a3b8; }

        /* Step 3d: the original request under a changed quantity, and a line
           set to 0 by an approver. */
        .gx-line-original { display: block; margin-top: .15rem; font-size: .66rem; font-weight: 600; color: #b45309; white-space: normal; }
        .gx-line-table tr.gx-line-not-approved td { color: #94a3b8; }

        /* Last Purchase → Date. The table lays out on content width, and this
           column's heading is a single short word, so the column collapsed to
           about four characters and "08-Aug-26" broke across two lines into
           its neighbour. It is one atomic value: never wrap it, and reserve
           the width the value actually needs. */
        .gx-line-table th.gx-line-date,
        .gx-line-table td.gx-line-date {
            white-space: nowrap !important;
            min-width: 92px;
        }

        /* Same reasoning for every other figure in the row — a wrapped number
           is unreadable, and these are all short. */
        .gx-line-table tbody td.text-end { white-space: nowrap; }

        /* "Store/Production" — one cell listing every department that asked for
           this item, as the reference workbook writes it. Allowed to wrap; a
           requisition serving several sections would otherwise stretch the
           column past everything else. */
        .gx-line-table td.gx-line-dept { white-space: normal; min-width: 140px; }

        /* components.css centres and pills every cell of a row that holds a
           colspan cell; the tfoot total row triggers it for this table. Scoped
           back so the item rows keep the alignment they were written with. */
        .gx-line-table tbody td { text-align: left !important; }
        .gx-line-table tbody td.text-end { text-align: right !important; }
        .gx-line-table tbody td.text-center { text-align: center !important; }
    </style>
</div>

@endsection

@section('scripts')
@if($canAddItems ?? false)
<script>
    (function () {
        var items = @json($addableItems);
        var snapshotUrl = @json(route('store.stock.requisitions.item-snapshot', ['stockItem' => '__ID__']));
        var body = document.getElementById('addItemsRows');
        var countEl = document.getElementById('addItemsCount');
        var next = 0;
        var old = @json(old('new_items', []));

        function esc(text) { return String(text).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;'); }

        function renumber() {
            var rows = body.querySelectorAll('.gx-add-line');
            rows.forEach(function (row, i) { row.querySelector('.gx-add-no').textContent = i + 1; });
            countEl.textContent = rows.length + (rows.length === 1 ? ' item' : ' items') + ' to add';
        }

        function plain(n) { return String(Math.round(parseFloat(n) * 100) / 100); }

        function showHint(row, data) {
            var parts = [];
            if (data.stock_in_hand !== undefined && data.stock_in_hand !== null) { parts.push('In hand ' + plain(data.stock_in_hand)); }
            if (data.last_purchase_rate) { parts.push('Last rate ' + plain(data.last_purchase_rate)); }
            row.querySelector('.gx-add-hint').textContent = parts.join(' \u00b7 ');
        }

        function addRow(values) {
            values = values || {};
            var i = next++;
            var row = document.createElement('div');
            row.className = 'gx-add-line';
            row.innerHTML =
                '<div class="gx-add-fields">' +
                    '<div class="gx-add-field is-item"><label class="form-label"><span class="gx-add-no"></span>&nbsp; Item Name <span class="text-danger">*</span></label>' +
                        '<select class="form-select form-select-sm js-searchable js-add-item" data-lazy-items data-sku-labels name="new_items[' + i + '][stock_item_id]" aria-required="true"><option value="">Select item\u2026</option></select></div>' +
                    '<div class="gx-add-field"><label class="form-label">SKU</label><input type="text" class="form-control form-control-sm js-add-sku" readonly tabindex="-1" placeholder="\u2014"></div>' +
                    '<div class="gx-add-field"><label class="form-label">Uom</label><input type="text" class="form-control form-control-sm text-center js-add-uom" readonly tabindex="-1" placeholder="\u2014"></div>' +
                    '<div class="gx-add-field"><label class="form-label">Qty <span class="text-danger">*</span></label><input type="number" step="0.0001" min="0.0001" class="form-control form-control-sm text-end" name="new_items[' + i + '][qty_requested]" aria-label="Quantity" placeholder="0"></div>' +
                    '<div class="gx-add-field"><label class="form-label">Rate Appx.</label><input type="number" step="0.01" min="0" class="form-control form-control-sm text-end js-add-rate" name="new_items[' + i + '][rate_appx]" aria-label="Rate" placeholder="0.00"></div>' +
                    '<div class="gx-add-field is-remarks"><label class="form-label">Remarks</label><input type="text" maxlength="1000" class="form-control form-control-sm" name="new_items[' + i + '][remarks]" aria-label="Remarks" placeholder="Optional"></div>' +
                    '<div class="gx-add-field"><button type="button" class="btn btn-outline-danger btn-sm js-add-remove"><i class="bi bi-trash me-1" aria-hidden="true"></i>Remove</button></div>' +
                '</div><div class="gx-add-hint"></div>';

            var select = row.querySelector('.js-add-item');
            items.forEach(function (it) {
                var opt = document.createElement('option');
                opt.value = it.id;
                opt.textContent = it.label;
                if (String(values.stock_item_id) === String(it.id)) { opt.selected = true; }
                select.appendChild(opt);
            });
            row.querySelector('[name$="[qty_requested]"]').value = values.qty_requested || '';
            row.querySelector('[name$="[rate_appx]"]').value = values.rate_appx || '';
            row.querySelector('[name$="[remarks]"]').value = values.remarks || '';

            select.addEventListener('change', function () {
                var id = select.value;
                row.querySelector('.js-add-sku').value = '';
                row.querySelector('.js-add-uom').value = '';
                row.querySelector('.gx-add-hint').textContent = '';
                if (!id) { return; }
                fetch(snapshotUrl.replace('__ID__', encodeURIComponent(id)), { headers: { 'Accept': 'application/json' } })
                    .then(function (r) { return r.ok ? r.json() : null; })
                    .then(function (data) {
                        if (!data) { return; }
                        row.querySelector('.js-add-sku').value = data.sku || '';
                        row.querySelector('.js-add-uom').value = data.uom || '';
                        var rate = row.querySelector('.js-add-rate');
                        if (!rate.value && data.last_purchase_rate) { rate.value = plain(data.last_purchase_rate); }
                        showHint(row, data);
                    })
                    .catch(function () { /* The server fills the figures on save. */ });
            });

            row.querySelector('.js-add-remove').addEventListener('click', function () {
                if (body.children.length > 1) { row.remove(); renumber(); }
            });

            body.appendChild(row);
            if (window.gxBuildSearchable) { window.gxBuildSearchable(select); }
            if (select.value) { select.dispatchEvent(new Event('change')); }
            renumber();
        }

        document.getElementById('addItemsAdd').addEventListener('click', function () {
            addRow();
            var last = body.lastElementChild.querySelector('.ts-control input, select');
            if (last) { last.focus(); }
        });
        (Object.keys(old).length ? Object.values(old) : [{}]).forEach(addRow);
    })();
</script>
@endif
<script>
    document.querySelectorAll('[data-print-pdf]').forEach(function (button) {
        button.addEventListener('click', function () {
            var url = button.getAttribute('data-print-pdf');
            var label = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Preparing';

            var frame = document.createElement('iframe');
            frame.setAttribute('aria-hidden', 'true');
            frame.style.cssText = 'position:fixed;right:0;bottom:0;width:0;height:0;border:0;';
            frame.onload = function () {
                button.disabled = false;
                button.innerHTML = label;
                try {
                    frame.contentWindow.focus();
                    frame.contentWindow.print();
                } catch (e) {
                    window.open(url, '_blank'); // the browser's own PDF viewer has a Print button
                }
            };
            frame.src = url;
            document.body.appendChild(frame);
        });
    });
</script>
@endsection
