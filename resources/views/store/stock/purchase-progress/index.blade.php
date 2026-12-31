@extends('layouts.app')

@section('title', 'Requisition to PO Report')

@php
    $show = $filters['show'] ?? null;
    // The cards: what to count, and the Show choice pressing it makes (press again to clear).
    $cards = [
        ['Requisitions', $counts['requisitions'], number_format($counts['requisitions_approved']).' approved', null, ''],
        ['Items to buy', $counts['to_buy'], 'of '.number_format($counts['items']).' requested', null, ''],
        ['Items CS approved', $counts['cs_approved'], number_format($counts['cs']).' CS', 'cs_approved', ''],
        ['Items on PO', $counts['po_made'], number_format($counts['po']).' PO', 'po_made', ''],
        ['Items received', $counts['received'], 'fully received', 'received', 'text-success'],
        ['Items pending PO', $counts['pending_po'], $counts['part_ordered'] ? number_format($counts['part_ordered']).' part ordered' : 'not ordered yet', 'pending_po', 'text-danger'],
        ['Items pending goods', $counts['pending_goods'], 'ordered, not all received', 'pending_goods', 'text-primary'],
    ];
    $url = fn (array $change) => route('store.purchase-progress.index', array_filter(array_merge($filters, $change)));
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Requisition to PO Report']]" />

    <x-page-header icon="signpost-split" eyebrow="General Stock" title="Requisition to PO Report"
                   copy="What was requested, approved on a CS, ordered and received, and what is still pending.">
        <x-slot:actions>
            <a href="{{ route('store.purchase-progress.pdf', $filters) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
            <a href="{{ route('store.purchase-progress.excel', $filters) }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-spreadsheet me-1" aria-hidden="true"></i>Download Excel</a>
        </x-slot:actions>
    </x-page-header>

    @include('store.stock._stock-ui')
    @include('store.stock.purchase-progress._styles')
    @include('store._flash')

    <div class="pp-cards mb-3">
        @foreach($cards as [$label, $n, $note, $key, $tone])
                <{{ $key ? 'a' : 'div' }} class="pp-card {{ $key && $show === $key ? 'is-active' : '' }}" @if($key) href="{{ $url(['show' => $show === $key ? null : $key]) }}" @endif>
                    <div class="l">{{ $label }}</div>
                    <div class="n {{ $tone }}">{{ number_format($n) }}</div>
                    <div class="s">{{ $note }}</div>
                </{{ $key ? 'a' : 'div' }}>
        @endforeach
    </div>

    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <form method="GET" class="row g-2 align-items-end mb-3">
                <input type="hidden" name="view" value="{{ $view }}">
                <div class="col-12 col-md-auto"><x-month-picker :value="$filters['month'] ?? ''" small /></div>
                <div class="col-12 col-md">
                    <label class="form-label small fw-semibold mb-1" for="ppQ">Search</label>
                    <input type="search" id="ppQ" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Requisition, CS, PO, item or supplier">
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1" for="ppD">Department</label>
                    <select id="ppD" name="department" class="form-select form-select-sm"><option value="">All</option>@foreach($departments as $d)<option value="{{ $d }}" @selected(($filters['department'] ?? '') === $d)>{{ $d }}</option>@endforeach</select>
                </div>
                <div class="col-6 col-md-2">
                    <label class="form-label small fw-semibold mb-1" for="ppS">Show</label>
                    <select id="ppS" name="show" class="form-select form-select-sm"><option value="">All</option>@foreach(\App\Services\PurchaseProgress::SHOW as $key => $label)<option value="{{ $key }}" @selected($show === $key)>{{ $label }}</option>@endforeach</select>
                </div>
                <div class="col-auto d-flex gap-2">
                    <button class="btn btn-sm btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
                    @if(\Illuminate\Support\Arr::except($filters, 'view'))<a href="{{ route('store.purchase-progress.index', ['view' => $view]) }}" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>@endif
                </div>
            </form>

            <ul class="nav nav-pills gap-2 mb-3">
                <li class="nav-item"><a class="nav-link py-1 {{ $view === 'requisitions' ? 'active' : '' }}" href="{{ $url(['view' => 'requisitions']) }}">By Requisition ({{ number_format($requisitions->count()) }})</a></li>
                <li class="nav-item"><a class="nav-link py-1 {{ $view === 'items' ? 'active' : '' }}" href="{{ $url(['view' => 'items']) }}">By Item ({{ number_format($lines->count()) }})</a></li>
            </ul>

            @if($view === 'items')
                @include('store.stock.purchase-progress._lines', ['lines' => $rows, 'withRequisition' => true])
            @else
                <div class="table-responsive">
                    <table class="table gx-table align-middle mb-0 pp-table">
                        <thead><tr>
                            <th>Requisition</th><th>Status</th><th>Department</th>
                            <th class="text-end">Items</th><th class="text-end">To Buy</th><th class="text-end">CS Approved</th><th class="text-end">On PO</th>
                            <th class="text-end">Pending PO</th><th class="text-end">Received</th><th class="text-end">Pending Goods</th>
                            <th>CS No</th><th>PO No</th><th>Action</th>
                        </tr></thead>
                        <tbody>
                        @forelse($rows as $r)
                            <tr>
                                <td class="text-nowrap fw-semibold">{{ $r['requisition']->requisition_no }}<div class="small text-muted fw-normal">{{ $r['requisition']->requisition_date?->dmy() }}, {{ $r['requisition']->isIndividual() ? 'Individual' : 'Final' }}</div></td>
                                <td><span class="badge text-bg-{{ $r['status'][1] }} border">{{ $r['status'][0] }}</span></td>
                                <td class="small" title="{{ $r['departments']->implode(', ') }}">{{ $r['departments']->count() > 2 ? $r['departments']->count().' departments' : $r['departments']->implode(', ') }}</td>
                                <td class="text-end">{{ $r['items'] }}</td>
                                <td class="text-end">{{ $r['requisitions_approved'] ? $r['to_buy'] : '—' }}</td>
                                <td class="text-end">{{ $r['cs_approved'] ?: '—' }}</td>
                                <td class="text-end">{{ $r['po_made'] ?: '—' }}</td>
                                <td class="text-end"><span class="{{ $r['pending_po'] ? 'fw-bold text-danger' : 'text-muted' }}">{{ $r['pending_po'] ?: '—' }}</span></td>
                                <td class="text-end">{{ $r['received'] ?: '—' }}</td>
                                <td class="text-end"><span class="{{ $r['pending_goods'] ? 'fw-bold text-primary' : 'text-muted' }}">{{ $r['pending_goods'] ?: '—' }}</span></td>
                                <td class="small">
                                    @foreach($r['cs_list']->take(3) as $c)<div class="text-nowrap">@if($to = $link['cs']($c))<a href="{{ $to }}">{{ $c['no'] }}</a>@else{{ $c['no'] }}@endif</div>@endforeach
                                    @if($r['cs_list']->count() > 3)<div class="text-muted">and {{ $r['cs_list']->count() - 3 }} more</div>@endif
                                </td>
                                <td class="small">
                                    @foreach($r['po_list']->take(3) as $p)<div class="text-nowrap">@if($to = $link['po']($p))<a href="{{ $to }}">{{ $p['no'] }}</a>@else{{ $p['no'] }}@endif <span class="text-muted">({{ $p['label'] }})</span></div>@endforeach
                                    @if($r['po_list']->count() > 3)<div class="text-muted">and {{ $r['po_list']->count() - 3 }} more</div>@endif
                                </td>
                                <td><a href="{{ route('store.purchase-progress.show', $r['requisition']) }}" class="btn btn-sm btn-outline-primary text-nowrap"><i class="bi bi-clock-history me-1" aria-hidden="true"></i>History</a></td>
                            </tr>
                        @empty
                            <tr><td colspan="13" class="text-center text-muted py-4">No requisitions match.</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
            @endif
            <div class="mt-3">{{ $rows->links() }}</div>
            <p class="small text-muted mb-0 mt-2">Figures count items. A department's monthly requisition is counted after the Store merges it into a Final Requisition. A draft PO counts as ordered; a cancelled PO does not.</p>
        </div>
    </div>
</div>
@endsection
