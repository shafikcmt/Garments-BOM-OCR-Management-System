@extends('layouts.app')

@section('title', 'General Stock — Department Stock')

@php
    $qty = fn ($v) => \App\Support\Quantity::whole($v);
    $money = fn ($v) => $v === null ? '—' : number_format((float) $v, 2);
    $RVI = \App\Services\RequirementVsIssueService::class;
    $tone = [
        $RVI::STATUS_FULL => 'bg-success-subtle text-success',
        $RVI::STATUS_PARTIAL => 'bg-warning-subtle text-warning-emphasis',
        $RVI::STATUS_NOT_ISSUED => 'bg-secondary-subtle text-secondary-emphasis',
        $RVI::STATUS_OVER => 'bg-danger-subtle text-danger',
        $RVI::STATUS_NOT_REQUESTED => 'bg-info-subtle text-info-emphasis',
    ];
    $period = $filters['from']->equalTo($filters['to'])
        ? $filters['from']->format('F Y')
        : $filters['from']->format('M Y').' – '.$filters['to']->format('M Y');
    $pct = $summary['pct'];
@endphp

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchase Requisition', 'url' => route('store.stock.requisitions.index')],
        ['label' => 'Department Stock'],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="diagram-3" eyebrow="General Stock" title="Department Stock"
                   :copy="$departmentLabel.' · '.$period.' · what the department asked for and what the Store issued to it.'" />

    {{-- Filters --}}
    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body">
            <form method="GET" action="{{ route('store.stock.department-stock') }}" class="row g-2 gx-stock-filter align-items-end">
                @if($departments->count() > 1)
                    <div class="col-12 col-md-4 col-xl-3">
                        <label class="form-label small fw-semibold mb-1" for="dsDepartment">Department</label>
                        <select name="department" id="dsDepartment" class="form-select form-select-sm" onchange="this.form.submit()">
                            @foreach($departments as $key => $label)
                                <option value="{{ $key }}" @selected($key === $departmentKey)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                @else
                    <input type="hidden" name="department" value="{{ $departmentKey }}">
                @endif
                <div class="col-6 col-md-4 col-xl-2">
                    <x-month-picker name="from" label="From" :value="$filters['from']->format('Y-m')" :all="false" :steps="false" :small="true" />
                </div>
                <div class="col-6 col-md-4 col-xl-2">
                    <x-month-picker name="to" label="To" :value="$filters['to']->format('Y-m')" :all="false" :steps="false" :small="true" />
                </div>
                <div class="col-auto">
                    <a href="{{ route('store.stock.department-stock', ['department' => $departmentKey]) }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Reset
                    </a>
                </div>
                @if($department?->head)
                    <div class="col-12 col-xl text-xl-end small text-muted">Department Head: <strong class="text-body">{{ $department->head->name }}</strong></div>
                @endif
            </form>
        </div>
    </div>

    {{-- Totals --}}
    <div class="row g-3 mb-3">
        @foreach([
            ['Requested', $money($summary['requested_value']), 'clipboard-check', 'primary', 'value of requested items'],
            ['Issued', $money($summary['issued_value']), 'box-arrow-up', 'success', 'value of those items issued'],
            ['Pending', $money($summary['balance_value']), 'hourglass-split', 'warning', 'requested, not yet issued'],
            ['Issued %', $pct === null ? '—' : number_format((float) $pct, 1).'%', 'percent', 'info', 'by value'],
        ] as [$title, $value, $icon, $color, $hint])
            <div class="col-6 col-xl-3">
                <div class="card gx-stock-card h-100">
                    <div class="gx-stock-card-body d-flex align-items-center gap-3">
                        <span class="app-stat-icon bg-{{ $color }}-subtle text-{{ $color }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                        <div>
                            <div class="small text-muted text-uppercase fw-semibold">{{ $title }}</div>
                            <div class="fs-4 fw-bold lh-sm">{{ $value }}</div>
                            <div class="small text-muted">{{ $hint }}</div>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- By section --}}
    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-head">
            <h5 class="mb-0">By section <span class="badge bg-primary-subtle text-primary ms-1">{{ $sections->count() }}</span></h5>
        </div>
        <div class="gx-stock-card-body pt-0">
            @if($sections->isEmpty())
                <div class="text-muted small py-3">Nothing requested or issued for {{ $departmentLabel }} in {{ $period }}.
                    If this department should have sections, file them under it in Admin, Settings, Departments.</div>
            @else
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Section</th>
                                <th class="text-end">Items</th>
                                <th class="text-end">Requested</th>
                                <th class="text-end">Issued</th>
                                <th style="min-width:160px;">Issued %</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($sections as $s)
                                <tr>
                                    <td class="fw-semibold">{{ $s['section_name'] }}</td>
                                    <td class="text-end">{{ number_format($s['items']) }}</td>
                                    <td class="text-end">{{ $money($s['requested_value']) }}</td>
                                    <td class="text-end">{{ $money($s['issued_value']) }}</td>
                                    <td>
                                        @if($s['pct'] === null)
                                            —
                                        @else
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress flex-grow-1" style="height:6px;"><div class="progress-bar" style="width: {{ min(100, max(0, (float) $s['pct'])) }}%"></div></div>
                                                <span class="small">{{ number_format((float) $s['pct'], 1) }}%</span>
                                            </div>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    {{-- Items: only what this department asked for or was issued, with the General Stock position of each. --}}
    @php
        $stockTone = [
            'out' => 'bg-danger-subtle text-danger',
            'place_order' => 'bg-danger-subtle text-danger',
            'low' => 'bg-warning-subtle text-warning-emphasis',
            'ok' => 'bg-success-subtle text-success',
            'not_counted' => 'bg-secondary-subtle text-secondary-emphasis',
        ];
    @endphp
    <div class="card gx-stock-card mb-4">
        <div class="gx-stock-card-head d-flex flex-wrap align-items-center justify-content-between gap-2">
            <h5 class="mb-0">Item stock <span class="badge bg-primary-subtle text-primary ms-1">{{ number_format($stockSummary['items']) }}</span></h5>
            <div class="d-flex flex-wrap gap-2 small">
                <span class="badge bg-body-secondary text-body fw-semibold">Stock value: {{ number_format($stockSummary['value'], 2) }}</span>
                <span class="badge {{ $stockSummary['attention'] > 0 ? 'bg-danger-subtle text-danger' : 'bg-success-subtle text-success' }} fw-semibold">Need purchase: {{ number_format($stockSummary['attention']) }}</span>
            </div>
        </div>
        <div class="gx-stock-card-body pt-0">
            <p class="small text-muted mb-2">The items {{ $departmentLabel }} has asked for or been issued, in any month. <strong>Requested</strong> and <strong>Issued</strong> are this department's, for {{ $period }}; <strong>Opening</strong>, <strong>Received</strong>, <strong>Store Issued</strong> and <strong>In Stock</strong> are the whole store's, as in the Stock Report.</p>
            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:48px;">SL</th>
                            <th style="min-width:200px;">Item</th>
                            <th style="min-width:130px;">Section</th>
                            <th>Unit</th>
                            <th class="text-end">Requested</th>
                            <th class="text-end">Issued</th>
                            <th class="text-end">Opening</th>
                            <th class="text-end">Received</th>
                            <th class="text-end">Store Issued</th>
                            <th class="text-end">In Stock</th>
                            <th class="text-end">Value</th>
                            <th>Stock</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $i => $row)
                            <tr>
                                <td class="text-muted">{{ $rows->firstItem() + $i }}</td>
                                <td class="fw-semibold">{{ $row['item_name'] }}@if($row['sku'])<div class="small text-muted fw-normal">{{ $row['sku'] }}</div>@endif</td>
                                <td class="small">{{ $row['sections'] }}</td>
                                <td class="text-muted">{{ $row['uom'] ?? '—' }}</td>
                                <td class="text-end">{{ $qty($row['requested_qty']) }}</td>
                                <td class="text-end fw-semibold">{{ $qty($row['issued_qty']) }}</td>
                                @if($row['has_stock'])
                                    <td class="text-end text-muted">{{ $qty($row['balance_bf']) }}</td>
                                    <td class="text-end">{{ $qty($row['addition']) }}</td>
                                    <td class="text-end">{{ $qty($row['consumption']) }}</td>
                                    <td class="text-end fw-bold {{ ($row['stock_as_on'] ?? 0) <= 0 ? 'text-danger' : '' }}">{{ $qty($row['stock_as_on']) }}</td>
                                    <td class="text-end">{{ $money($row['closing_value']) }}</td>
                                    <td><span class="badge {{ $stockTone[$row['stock_status']] ?? 'bg-light text-dark' }}">{{ $stockLabels[$row['stock_status']] ?? '—' }}</span></td>
                                @else
                                    <td colspan="6" class="text-muted small">Not an item in the store master.</td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="12" class="text-center text-muted py-4">No items have been requested for or issued to {{ $departmentLabel }} yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())
                <div class="mt-3">{{ $rows->links() }}</div>
            @endif
        </div>
    </div>
</div>
@endsection
