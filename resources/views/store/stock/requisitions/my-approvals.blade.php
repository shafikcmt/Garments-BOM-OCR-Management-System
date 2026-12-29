@extends('layouts.app')

@section('title', 'General Stock — Requisition Approvals')

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchase Requisition', 'url' => route('store.stock.requisitions.index')],
        ['label' => 'Requisition Approvals'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="inbox" eyebrow="General Stock" title="Requisition Approvals"
                   copy="{{ $tab === 'all' ? 'Every requisition waiting at any stage. View only.' : ($tab === 'done' ? 'Requisitions you have already approved.' : 'Waiting for you personally, at the step Admin gave you.') }}">
        <x-slot:actions>
            @include('store.stock.requisitions._page-links', ['current' => 'approvals'])
        </x-slot:actions>
    </x-page-header>

    @include('store._flash')

    @include('store.stock.requisitions._tabs', ['active' => 'approvals'])

    @include('store.stock.requisitions._approval-tabs', ['current' => $tab])

    @if($tab === 'done')
        <div class="card gx-stock-card" id="reqRegion">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Approved by me <span class="badge bg-primary-subtle text-primary ms-1">{{ $done->total() }}</span></h5>
                    <span class="text-muted small">Newest first.</span>
                </div>
                @include('store.stock.requisitions._approval-filters')
                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table">
                        <thead>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th>Requisition No</th>
                                <th>Month</th>
                                <th>Department</th>
                                <th>Raised by</th>
                                <th>My stage</th>
                                <th>Approved on</th>
                                <th>Now</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($done as $s)
                                @php $r = $s->requisition; @endphp
                                <tr>
                                    <td class="text-muted small">{{ $done->firstItem() + $loop->index }}</td>
                                    <td class="fw-semibold">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</td>
                                    <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                    <td>{{ $r->isDepartmentLevel() ? ($r->indentSection?->name ?: $r->departmentLabel()) : 'Store' }}</td>
                                    <td>{{ $r->createdBy?->name ?: '—' }}</td>
                                    <td>{{ $s->displayLabel() }}</td>
                                    <td class="text-muted">{{ $s->acted_at?->format('d-M-Y') ?: '—' }}</td>
                                    <td>{{ $r->statusLabel() }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">{{ $hasFilters ? 'No requisitions match this filter.' : 'You have not approved any requisition yet.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $done->links() }}
            </div>
        </div>
    @elseif($tab === 'all')
        <div class="card gx-stock-card" id="reqRegion">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">All Pending <span class="badge bg-primary-subtle text-primary ms-1">{{ $all->total() }}</span></h5>
                    <span class="text-muted small">Oldest first. Open a requisition to see its progress.</span>
                </div>
                @include('store.stock.requisitions._approval-filters')
                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table">
                        <thead>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th>Requisition No</th>
                                <th>Month</th>
                                <th>Level</th>
                                <th>Department</th>
                                <th>Waiting at</th>
                                <th>Waiting since</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($all as $r)
                                @php
                                    $d = $details[$r->id] ?? ['stage' => null, 'days' => null];
                                    [$sinceText, $sinceClass] = \App\Models\PurchaseRequisition::waitingSinceBadge($d['days']);
                                @endphp
                                <tr>
                                    <td class="text-muted small">{{ $all->firstItem() + $loop->index }}</td>
                                    <td class="fw-semibold">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</td>
                                    <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                    <td>{{ $r->levelLabel() }}</td>
                                    <td>{{ $r->isDepartmentLevel() ? ($r->indentSection?->name ?: $r->departmentLabel()) : 'Store' }}</td>
                                    <td>
                                        @if((int) $r->current_stage === 1)
                                            Requester <span class="text-muted">· {{ $r->createdBy?->name ?: '—' }} (returned)</span>
                                        @else
                                            {{ $d['stage']?->displayLabel() ?: '—' }}
                                            <span class="text-muted">· {{ $d['stage']?->assignee_name ?: '—' }}</span>
                                        @endif
                                    </td>
                                    <td><span class="{{ $sinceClass }}">{{ $sinceText }}</span></td>
                                    <td class="text-end">
                                        <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-eye me-1" aria-hidden="true"></i>View</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted py-4">{{ $hasFilters ? 'No requisitions match this filter.' : 'Nothing is waiting.' }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                {{ $all->links() }}
            </div>
        </div>
    @else
        @include('store.stock.requisitions._returned-to-you')

        <div class="card gx-stock-card" id="reqRegion">
            <div class="gx-stock-card-body">
                <div class="gx-stock-card-head">
                    <h5 class="mb-0">Waiting for you <span class="badge bg-primary-subtle text-primary ms-1">{{ $waiting->count() }}</span></h5>
                    <span class="text-muted small">Oldest first.</span>
                </div>
                @if($waitingTotal > 0)
                    @include('store.stock.requisitions._approval-filters')
                @endif
                <div class="table-responsive">
                    <table class="table align-middle gx-stock-table">
                        <thead>
                            <tr>
                                <th style="width:48px;">SL</th>
                                <th>Requisition No</th>
                                <th>Month</th>
                                <th>Level</th>
                                <th>Department</th>
                                <th>Raised by</th>
                                <th>Your stage</th>
                                <th>Waiting since</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($waiting as $r)
                                @php
                                    [$sinceText, $sinceClass] = \App\Models\PurchaseRequisition::waitingSinceBadge($details[$r->id]['days'] ?? null);
                                @endphp
                                <tr>
                                    <td class="text-muted small">{{ $loop->iteration }}</td>
                                    <td class="fw-semibold">{{ $r->requisition_no }} @include('store.stock.requisitions._type-badge', ['r' => $r])</td>
                                    <td class="small text-nowrap">{{ $r->monthLabel() }}</td>
                                    <td>{{ $r->levelLabel() }}</td>
                                    <td>{{ $r->isDepartmentLevel() ? ($r->indentSection?->name ?: $r->departmentLabel()) : 'Store' }}</td>
                                    <td>{{ $r->createdBy?->name ?: '—' }}</td>
                                    <td>{{ $r->waitingStage->displayLabel() }}</td>
                                    <td><span class="{{ $sinceClass }}">{{ $sinceText }}</span></td>
                                    <td class="text-end">
                                        <a href="{{ route('store.stock.requisitions.show', $r) }}" class="btn btn-sm btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Review</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="9" class="text-center text-muted py-4">@if($waitingTotal > 0) No requisitions match this filter. @else Nothing is waiting for you. <a href="{{ route('store.stock.requisitions.my-approvals', ['tab' => 'done']) }}">See requisitions you approved earlier</a>.@endif</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
