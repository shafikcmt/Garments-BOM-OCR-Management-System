@extends('layouts.app')

@section('title', 'General Stock — Bill Tracker')

@php
    use App\Models\GsBillTracking;

    $fmt = fn ($n) => number_format((float) $n, 2);
    $date = fn ($d) => $d ? $d->format('d-M-y') : '—';
    $stageKeys = array_keys(GsBillTracking::STAGES);
    $hasFilters = collect($filters)->except('status')->filter(fn ($v) => $v !== '')->isNotEmpty() || $filters['status'] !== 'open';
    // Amber from $warnDays, red from $lateDays, on the days a bill has waited at its step.
    $tone = fn (?int $d) => $d === null ? 'text-muted' : ($d >= $lateDays ? 'text-danger fw-bold' : ($d >= $warnDays ? 'text-warning-emphasis fw-bold' : 'text-muted'));
@endphp

@section('content')
<style>
    .gx-bill-bar { display: flex; flex-wrap: wrap; gap: .75rem; align-items: center; margin-bottom: .75rem; }
    .gx-bill-search { position: relative; flex: 1 1 320px; min-width: 240px; }
    .gx-bill-search > .bi { position: absolute; left: .85rem; top: 50%; transform: translateY(-50%); color: var(--bs-secondary-color); pointer-events: none; }
    .gx-bill-search .form-control { padding-left: 2.4rem; border-radius: 999px; min-height: 40px; background: var(--bs-tertiary-bg); }
    .gx-bill-seg .btn { padding: .4rem 1rem; font-weight: 600; font-size: .85rem; }
    .gx-bill-selects { display: flex; flex-wrap: wrap; gap: .75rem; align-items: end; padding: .75rem; border-radius: .75rem; background: var(--bs-tertiary-bg); }
    .gx-bill-selects > div { flex: 1 1 160px; min-width: 150px; }
    .gx-bill-selects .gx-bill-supplier { flex-basis: 240px; }
    .gx-bill-selects .form-label { font-size: .72rem; text-transform: uppercase; letter-spacing: .03em; color: var(--bs-secondary-color); font-weight: 600; margin-bottom: .25rem; }
    .gx-bill-table > :not(caption) > * > * { padding: .55rem .5rem; }
    .gx-bill-table th { white-space: normal; line-height: 1.15; }
    .gx-bill-actions form { display: block; margin: 0; }
    .gx-bill-selects .gx-bill-clear { flex: 0 0 auto; min-height: 36px; }
</style>
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[['label' => 'General Stock'], ['label' => 'Purchasing'], ['label' => 'Bill Tracker']]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="receipt-cutoff" eyebrow="General Stock Purchasing" title="Bill Tracker"
                   copy="Every supplier bill from Receiving to the cheque. Bills appear here by themselves when Store records a receiving; SCM dates each step.">
        <x-slot:actions>
            <a href="{{ route('store.purchasing.bills.export', array_filter($filters)) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel
            </a>
            @if($canEdit)
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addBillModal">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Bill
                </button>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />
    @include('store.purchasing._nav')

    {{-- Where the bills are now. --}}
    <div class="row g-3 mb-3">
        <div class="col-6 col-lg-3">
            <div class="card gx-stock-card h-100"><div class="gx-stock-card-body py-3">
                <div class="small text-muted text-uppercase fw-semibold">Open bills</div>
                <div class="fs-3 fw-bold">{{ number_format($summary['open']) }}</div>
                <div class="small text-muted">{{ $fmt($summary['open_amount']) }} Tk waiting for a cheque</div>
            </div></div>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('store.purchasing.bills.index', ['delay' => 'late']) }}" class="text-decoration-none">
                <div class="card gx-stock-card h-100 {{ $summary['late'] > 0 ? 'border-danger' : '' }}"><div class="gx-stock-card-body py-3">
                    <div class="small text-muted text-uppercase fw-semibold">Late ({{ $lateDays }}+ days at a step)</div>
                    <div class="fs-3 fw-bold {{ $summary['late'] > 0 ? 'text-danger' : 'text-body' }}">{{ number_format($summary['late']) }}</div>
                    <div class="small text-muted">Click to see them</div>
                </div></div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <a href="{{ route('store.purchasing.bills.index', ['delay' => 'warn']) }}" class="text-decoration-none">
                <div class="card gx-stock-card h-100"><div class="gx-stock-card-body py-3">
                    <div class="small text-muted text-uppercase fw-semibold">Slow ({{ $warnDays }}+ days at a step)</div>
                    <div class="fs-3 fw-bold {{ $summary['warn'] > 0 ? 'text-warning-emphasis' : 'text-body' }}">{{ number_format($summary['warn']) }}</div>
                    <div class="small text-muted">Click to see them</div>
                </div></div>
            </a>
        </div>
        <div class="col-6 col-lg-3">
            <div class="card gx-stock-card h-100"><div class="gx-stock-card-body py-3">
                <div class="small text-muted text-uppercase fw-semibold">Average days given</div>
                <div class="fs-3 fw-bold">{{ $summary['avg_total'] ?? '—' }}</div>
                <div class="small text-muted">{{ number_format($summary['closed_count']) }} bills paid in the last 12 months</div>
            </div></div>
        </div>
    </div>

    {{-- Waiting at each step: click a step to list it. --}}
    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body py-3">
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                <div class="fw-semibold">Waiting at each step</div>
                @if($canEdit)
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-toggle="modal" data-bs-target="#alertDaysModal">
                        <i class="bi bi-bell me-1" aria-hidden="true"></i>Alert days: {{ $warnDays }} / {{ $lateDays }}
                    </button>
                @endif
            </div>
            <div class="row g-2">
                @foreach($summary['per_stage'] as $column => $info)
                    <div class="col-6 col-md-3 col-xl">
                        <a href="{{ route('store.purchasing.bills.index', ['stage' => $column]) }}"
                           class="d-block text-decoration-none border rounded-3 px-3 py-2 {{ $filters['stage'] === $column ? 'border-primary bg-primary-subtle' : 'bg-body-tertiary' }}">
                            <div class="small text-muted">{{ $info['label'] }}</div>
                            <div class="fw-bold fs-5 text-body">{{ $info['count'] }}</div>
                            <div class="small text-muted">{{ $fmt($info['amount']) }}
                                @if($summary['avg_steps'][$column] !== null)· avg {{ $summary['avg_steps'][$column] }}d @endif
                            </div>
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    </div>

    <div id="billRegion">
    <div class="card gx-stock-card">
        <div class="gx-stock-card-body">
            <form method="GET" class="gx-bill-filter mb-3" data-bill-filter>
                <div class="gx-bill-bar">
                    <div class="gx-bill-search">
                        <i class="bi bi-search" aria-hidden="true"></i>
                        <input type="search" name="q" id="search" value="{{ $filters['q'] }}" class="form-control" placeholder="Search challan / invoice no, supplier, GRN, PO or remarks" aria-label="Search bills" autocomplete="off">
                    </div>
                    <div class="btn-group gx-bill-seg" role="group" aria-label="Show">
                        @foreach(['open' => 'Open bills', 'closed' => 'Cheque received', 'all' => 'All bills'] as $value => $label)
                            <input type="radio" class="btn-check" name="status" id="status-{{ $value }}" value="{{ $value }}" @checked($filters['status'] === $value)>
                            <label class="btn btn-outline-primary" for="status-{{ $value }}">{{ $label }}</label>
                        @endforeach
                    </div>
                </div>
                <div class="gx-bill-selects">
                    <div class="gx-bill-month">
                        <x-month-picker :value="$filters['month']" label="Challan month" ajax="#billRegion" />
                    </div>
                    <div class="gx-bill-supplier">
                        <label class="form-label" for="supplierFilter">Supplier</label>
                        <select name="supplier" id="supplierFilter" class="form-select">
                            <option value="">All suppliers</option>
                            @foreach($suppliers as $s)
                                <option value="{{ $s->id }}" @selected($filters['supplier'] === (string) $s->id)>{{ $s->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="stageFilter">Waiting at</label>
                        <select name="stage" id="stageFilter" class="form-select">
                            <option value="">Any step</option>
                            @foreach(GsBillTracking::STAGES as $column => $label)
                                <option value="{{ $column }}" @selected($filters['stage'] === $column)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label" for="delayFilter">Delay</label>
                        <select name="delay" id="delayFilter" class="form-select">
                            <option value="">Any</option>
                            <option value="warn" @selected($filters['delay'] === 'warn')>{{ $warnDays }}+ days at a step</option>
                            <option value="late" @selected($filters['delay'] === 'late')>{{ $lateDays }}+ days at a step</option>
                        </select>
                    </div>
                    @if($hasFilters)
                        <a href="{{ route('store.purchasing.bills.index') }}" class="btn btn-outline-secondary gx-bill-clear"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
                    @endif
                </div>
            </form>

            <div class="table-responsive gx-bill-scroll">
                <table class="table align-middle gx-stock-table gx-bill-table mb-0">
                    <thead>
                        <tr>
                            <th style="width:36px;">SL</th>
                            <th style="width:84px;">Challan Date</th>
                            <th>Challan / Invoice No</th>
                            <th>Supplier</th>
                            <th>GRN / PO</th>
                            <th class="text-end">Amount</th>
                            <th class="text-end" style="width:60px;">Days Given</th>
                            <th>Waiting at</th>
                            <th style="width:118px;">Progress</th>
                            <th>Remarks</th>
                            @if($canEdit)<th class="text-end" style="width:190px;"></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($bills as $b)
                            @php($wait = $b->waitingDays())
                            @php($next = $b->currentStage())
                            <tr>
                                <td class="text-muted small">{{ $bills->firstItem() + $loop->index }}</td>
                                <td class="small text-nowrap">{{ $date($b->challan_date) }}</td>
                                <td class="fw-semibold">{{ $b->challan_no ?: '—' }}
                                    @if($b->source === 'manual')<span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Manual</span>@endif
                                </td>
                                <td>{{ $b->supplier_name ?: '—' }}</td>
                                <td class="small text-muted">
                                    @if($b->grn_nos)<div>{{ $b->grn_nos }}</div>@endif
                                    @if($b->po_nos)<div>{{ $b->po_nos }}</div>@endif
                                    @if(! $b->grn_nos && ! $b->po_nos)—@endif
                                </td>
                                <td class="text-end fw-semibold">
                                    {{ $fmt($b->amount()) }}
                                    @if($b->bill_amount !== null && abs((float) $b->bill_amount - (float) $b->auto_amount) > 0.005)
                                        <div class="small text-muted fw-normal" title="Received value">rcv {{ $fmt($b->auto_amount) }}</div>
                                    @endif
                                </td>
                                <td class="text-end">{{ $b->daysGiven() }}</td>
                                <td>
                                    @if($b->isOpen())
                                        <span class="fw-semibold">{{ $b->currentStageLabel() }}</span>
                                        <span class="{{ $tone($wait) }}">· {{ $wait }} {{ \Illuminate\Support\Str::plural('day', $wait) }}</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Cheque {{ $date($b->cheque_received_date) }}</span>
                                    @endif
                                </td>
                                <td>
                                    <div class="d-flex gap-1 flex-nowrap">
                                        @foreach(GsBillTracking::STAGES as $column => $label)
                                            <span title="{{ $label }}: {{ $b->{$column} ? $b->{$column}->format('d-M-Y').' ('.$b->daysAt($column).' d)' : 'not yet' }}"
                                                  class="rounded-circle d-inline-block {{ $b->{$column} ? 'bg-success' : ($next === $column ? ($wait >= $lateDays ? 'bg-danger' : ($wait >= $warnDays ? 'bg-warning' : 'bg-primary')) : 'bg-secondary-subtle') }}"
                                                  style="width:12px;height:12px;"></span>
                                        @endforeach
                                    </div>
                                </td>
                                <td class="small text-muted" style="overflow-wrap:anywhere;">{{ \Illuminate\Support\Str::limit($b->remarks, 60) ?: '—' }}</td>
                                @if($canEdit)
                                    <td class="text-end">
                                      <div class="d-flex flex-column gap-1 gx-bill-actions">
                                        @if($next)
                                            <form method="POST" action="{{ route('store.purchasing.bills.advance', $b) }}" class="d-inline">@csrf
                                                <button class="btn btn-sm btn-outline-success w-100 text-nowrap" title="Date {{ GsBillTracking::STAGES[$next] }} as today">
                                                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>{{ GsBillTracking::STAGES[$next] }} today
                                                </button>
                                            </form>
                                        @endif
                                        <button type="button" class="btn btn-sm btn-outline-primary w-100 text-nowrap" data-bs-toggle="modal" data-bs-target="#editBill{{ $b->id }}">
                                            <i class="bi bi-pencil me-1" aria-hidden="true"></i>Update
                                        </button>
                                      </div>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="{{ $canEdit ? 11 : 10 }}" class="text-center text-muted py-5">
                                {{ $hasFilters ? 'No bill matches this filter.' : 'No bills yet. They appear here when Store records a receiving.' }}
                            </td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $bills->links() }}</div>
        </div>
    </div>

    @if($canEdit)
        {{-- One Update dialog per bill on this page: the eight step dates, the amount on the supplier's bill, the remarks. --}}
        @foreach($bills as $b)
            @php($wasSubmitted = old('form') === 'bill'.$b->id)
            <div class="modal fade" id="editBill{{ $b->id }}" tabindex="-1" aria-labelledby="editBillLabel{{ $b->id }}" aria-hidden="true" data-body-modal>
                <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
                    <form method="POST" action="{{ route('store.purchasing.bills.update', $b) }}" class="modal-content">
                        @csrf @method('PUT')
                        <input type="hidden" name="form" value="bill{{ $b->id }}">
                        <div class="modal-header">
                            <h5 class="modal-title" id="editBillLabel{{ $b->id }}">{{ $b->challan_no ?: 'Bill #'.$b->id }} · {{ $b->supplier_name }}</h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                        </div>
                        <div class="modal-body">
                            @if($wasSubmitted && $errors->any())
                                <div class="alert alert-danger py-2 small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                            @endif
                            <div class="small text-muted mb-3">
                                Challan date {{ $date($b->challan_date) }}
                                @if($b->grn_nos) · GRN {{ $b->grn_nos }}@endif
                                @if($b->po_nos) · PO {{ $b->po_nos }}@endif.
                                Each step is dated on or after the one before it. Clear a date to undo a step (latest first).
                            </div>
                            <div class="row g-3">
                                <div class="col-12 col-md-6">
                                    <label class="form-label" for="challan{{ $b->id }}">Challan / Invoice No</label>
                                    <input type="text" id="challan{{ $b->id }}" name="challan_no" maxlength="100" class="form-control form-control-sm"
                                           value="{{ $wasSubmitted ? old('challan_no') : $b->challan_no }}"
                                           data-challan-check data-supplier-id="{{ $b->general_stock_supplier_id }}" data-supplier-name="{{ $b->supplier_name }}" data-except="{{ $b->id }}" autocomplete="off">
                                    <div data-challan-alert hidden></div>
                                    @if($b->source !== 'manual')<div class="form-text">Also corrected on the receiving lines of this bill.</div>@endif
                                </div>
                                @foreach(GsBillTracking::STAGES as $column => $label)
                                    <div class="col-6 col-md-3">
                                        <label class="form-label" for="{{ $column }}{{ $b->id }}">{{ $label }}</label>
                                        <input type="date" id="{{ $column }}{{ $b->id }}" name="{{ $column }}" class="form-control form-control-sm"
                                               value="{{ $wasSubmitted ? old($column) : $b->{$column}?->toDateString() }}" max="{{ now()->toDateString() }}">
                                    </div>
                                @endforeach
                                <div class="col-6 col-md-4">
                                    <label class="form-label" for="amount{{ $b->id }}">Amount on the bill</label>
                                    <input type="number" step="0.01" min="0" id="amount{{ $b->id }}" name="bill_amount" class="form-control form-control-sm text-end"
                                           value="{{ $wasSubmitted ? old('bill_amount') : $b->bill_amount }}" placeholder="{{ $fmt($b->auto_amount) }}">
                                    <div class="form-text">Received value is {{ $fmt($b->auto_amount) }}. Leave empty to use it.</div>
                                </div>
                                <div class="col-12 col-md-8">
                                    <label class="form-label" for="remarks{{ $b->id }}">Remarks</label>
                                    <textarea id="remarks{{ $b->id }}" name="remarks" rows="2" maxlength="1000" class="form-control form-control-sm">{{ $wasSubmitted ? old('remarks') : $b->remarks }}</textarea>
                                </div>
                            </div>
                        </div>
                        <div class="modal-footer">
                            @if($b->source === 'manual')
                                <button type="submit" form="deleteBill{{ $b->id }}" class="btn btn-outline-danger me-auto" onclick="return confirm('Remove this bill from the tracker?')">
                                    <i class="bi bi-trash me-1" aria-hidden="true"></i>Delete
                                </button>
                            @endif
                            <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save</button>
                        </div>
                    </form>
                    @if($b->source === 'manual')
                        <form id="deleteBill{{ $b->id }}" method="POST" action="{{ route('store.purchasing.bills.destroy', $b) }}" class="d-none">@csrf @method('DELETE')</form>
                    @endif
                </div>
            </div>
        @endforeach
    @endif
    </div>{{-- /billRegion --}}

    @if($canEdit)
        <div class="modal fade" id="addBillModal" tabindex="-1" aria-labelledby="addBillLabel" aria-hidden="true" data-body-modal>
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('store.purchasing.bills.store') }}" class="modal-content">
                    @csrf
                    <input type="hidden" name="form" value="addbill">
                    <div class="modal-header">
                        <h5 class="modal-title" id="addBillLabel">Add a Bill</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">For a bill that has no receiving, such as a service bill. Bills from Receiving are added by themselves.</p>
                        @if(old('form') === 'addbill' && $errors->any())
                            <div class="alert alert-danger py-2 small">@foreach($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>
                        @endif
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="addDate">Bill / Challan Date <span class="text-danger">*</span></label>
                                <input type="date" id="addDate" name="challan_date" class="form-control" max="{{ now()->toDateString() }}" value="{{ old('challan_date') }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="addNo">Challan / Invoice No</label>
                                <input type="text" id="addNo" name="challan_no" class="form-control" maxlength="100" value="{{ old('challan_no') }}" data-challan-check autocomplete="off">
                                <div data-challan-alert hidden></div>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="addSupplier">Supplier <span class="text-danger">*</span></label>
                                <select id="addSupplier" name="general_stock_supplier_id" class="form-select">
                                    <option value="">Not in the list (type below)</option>
                                    @foreach($suppliers as $s)
                                        <option value="{{ $s->id }}" @selected((string) old('general_stock_supplier_id') === (string) $s->id)>{{ $s->name }}</option>
                                    @endforeach
                                </select>
                                <input type="text" name="supplier_name" class="form-control mt-2" maxlength="255" placeholder="Supplier name, if not in the list" value="{{ old('supplier_name') }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="addAmount">Amount <span class="text-danger">*</span></label>
                                <input type="number" step="0.01" min="0" id="addAmount" name="bill_amount" class="form-control text-end" value="{{ old('bill_amount') }}" required>
                            </div>
                            <div class="col-12">
                                <label class="form-label" for="addRemarks">Remarks</label>
                                <textarea id="addRemarks" name="remarks" rows="2" maxlength="1000" class="form-control">{{ old('remarks') }}</textarea>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add Bill</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="modal fade" id="alertDaysModal" tabindex="-1" aria-labelledby="alertDaysLabel" aria-hidden="true" data-body-modal>
            <div class="modal-dialog modal-dialog-centered">
                <form method="POST" action="{{ route('store.purchasing.bills.settings') }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h5 class="modal-title" id="alertDaysLabel">Alert days</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small text-muted">A bill turns amber, then red, once it has waited this many days at one step. At red, SCM gets a notification.</p>
                        <div class="row g-3">
                            <div class="col-6">
                                <label class="form-label" for="warnDays">Amber after (days)</label>
                                <input type="number" min="1" max="365" id="warnDays" name="warn_days" class="form-control" value="{{ $warnDays }}" required>
                            </div>
                            <div class="col-6">
                                <label class="form-label" for="lateDays">Red after (days)</label>
                                <input type="number" min="1" max="365" id="lateDays" name="late_days" class="form-control" value="{{ $lateDays }}" required>
                            </div>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
</div>
@endsection

@section('scripts')
<script>
    // Filters apply by themselves: no Filter button. Search waits for a pause in typing.
    (function () {
        var timer = null;
        function apply(form) { if (window.gxAjaxFilter) { window.gxAjaxFilter(form, '#billRegion'); } else { form.submit(); } }
        document.addEventListener('change', function (e) {
            var form = e.target.closest && e.target.closest('[data-bill-filter]');
            if (form && e.target.name !== 'q') { apply(form); }
        });
        document.addEventListener('input', function (e) {
            var form = e.target.closest && e.target.closest('[data-bill-filter]');
            if (!form || e.target.name !== 'q') { return; }
            clearTimeout(timer);
            window.gxBillTyping = true;
            timer = setTimeout(function () { apply(form); }, 450);
        });
        // The list is swapped in: keep typing where the cursor was.
        document.addEventListener('gx:list-swapped', function (e) {
            var q = e.detail.region.querySelector('input[name="q"]');
            if (q && typeof window.gxBillTyping === 'boolean' && window.gxBillTyping) {
                q.focus(); q.setSelectionRange(q.value.length, q.value.length); window.gxBillTyping = false;
            }
        });
        document.addEventListener('submit', function (e) {
            if (e.target.matches && e.target.matches('[data-bill-filter]')) { e.preventDefault(); apply(e.target); }
        });
    })();
    // Warn while a Challan / Invoice No is typed if it is already in the tracker: the same supplier's number
    // would be a double entry (the save is held back); another supplier's is only a heads-up.
    (function () {
        var url = @json(route('store.purchasing.bills.check-challan'));
        var timers = new WeakMap();
        function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : t; return d.innerHTML; }
        function list(rows) {
            return rows.map(function (r) { return '<li>' + esc(r.supplier) + ' &middot; ' + esc(r.date) + ' &middot; ' + esc(r.amount) + ' Tk (' + esc(r.source) + ')</li>'; }).join('');
        }
        function check(input) {
            var form = input.closest('form');
            var box = input.parentElement.querySelector('[data-challan-alert]');
            var save = form ? form.querySelector('button[type="submit"]:not([form])') : null;
            var supplierSelect = form && form.querySelector('select[name="general_stock_supplier_id"]');
            var supplierText = form && form.querySelector('input[name="supplier_name"]');
            var q = new URLSearchParams({
                challan_no: input.value,
                supplier_id: supplierSelect ? supplierSelect.value : (input.dataset.supplierId || ''),
                supplier_name: supplierText ? supplierText.value : (input.dataset.supplierName || ''),
                except: input.dataset.except || ''
            });
            if (!input.value.trim()) { box.hidden = true; if (save) save.disabled = false; return; }
            fetch(url + '?' + q.toString(), { headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' })
                .then(function (r) { return r.ok ? r.json() : null; })
                .then(function (d) {
                    if (!d) return;
                    var html = '';
                    if (d.same.length) {
                        html += '<div class="alert alert-danger py-2 px-3 mt-2 mb-0 small"><strong>This Challan / Invoice No is already in the tracker for this supplier.</strong>'
                            + '<ul class="mb-1 ps-3">' + list(d.same) + '</ul>Press <strong>Update</strong> on that bill instead of adding another.</div>';
                    }
                    if (d.other.length) {
                        html += '<div class="alert alert-warning py-2 px-3 mt-2 mb-0 small"><strong>The same number is used by another supplier.</strong>'
                            + '<ul class="mb-0 ps-3">' + list(d.other) + '</ul>Check that this is not a double entry.</div>';
                    }
                    box.innerHTML = html;
                    box.hidden = html === '';
                    if (save) save.disabled = d.same.length > 0;
                });
        }
        function schedule(el) {
            var input = el.closest('form') ? el.closest('form').querySelector('[data-challan-check]') : null;
            if (!input) return;
            clearTimeout(timers.get(input));
            timers.set(input, setTimeout(function () { check(input); }, 350));
        }
        document.addEventListener('input', function (e) {
            if (e.target.matches('[data-challan-check], input[name="supplier_name"]')) schedule(e.target);
        });
        document.addEventListener('change', function (e) {
            if (e.target.matches('select[name="general_stock_supplier_id"]')) schedule(e.target);
        });
        // A dialog reopened after an error already holds a number: check it as it opens.
        document.addEventListener('shown.bs.modal', function (e) {
            var input = e.target.querySelector('[data-challan-check]');
            if (input && input.value.trim()) check(input);
        });
    })();
    // Dialogs are moved to <body> so they sit above the page header, as the other stock screens do.
    document.querySelectorAll('[data-body-modal]').forEach(function (modal) { document.body.appendChild(modal); });
    // Re-open the dialog that was just submitted with an error.
    @php($reopen = old('form') && $errors->any() ? (old('form') === 'addbill' ? 'addBillModal' : 'editBill'.substr((string) old('form'), 4)) : null)
    @if($reopen)
        (function () {
            var el = document.getElementById(@json($reopen));
            if (el && window.bootstrap) { new bootstrap.Modal(el).show(); }
        })();
    @endif
</script>
@endsection
