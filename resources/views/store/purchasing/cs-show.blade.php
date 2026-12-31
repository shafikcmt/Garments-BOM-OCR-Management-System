@extends('layouts.app')

@section('title', 'General Stock — '.$cs->cs_no)

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchasing'],
        ['label' => 'Comparative Statements', 'url' => route('store.purchasing.cs.index')],
        ['label' => $cs->cs_no],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="columns-gap" eyebrow="General Stock Purchasing" :title="$cs->cs_no">
        <x-slot:actions>
            <a href="{{ route('store.purchasing.cs.pdf', $cs) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Print / PDF
            </a>
            <a href="{{ route('store.purchasing.cs.excel', $cs) }}" class="btn btn-outline-success">
                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel
            </a>
            @if(in_array('edit', $allowed, true))
                <a href="{{ route('store.purchasing.cs.edit', $cs) }}" class="btn btn-outline-primary">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                </a>
            @endif
            @if(in_array('reopen', $allowed, true))
                <form method="POST" action="{{ route('store.purchasing.cs.reopen', $cs) }}" class="d-inline"
                      data-confirm-message="Edit this statement? It goes back to Draft and has to be submitted, checked and approved again." data-confirm-label="Edit statement" data-confirm-tone="warning">@csrf
                    <button class="btn btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit statement</button>
                </form>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @include('store.purchasing._doc-ui')
    @php
        $st = $cs->status;
        $csCancelled = $st === 'cancelled';
        $livePoCount = $cs->purchaseOrders->where('status', '!=', \App\Models\GsPurchaseOrder::STATUS_CANCELLED)->count();
        $preparer = $cs->preparedBy ?? $cs->creator;
        // The four steps of a statement and where this one stands. done / current / todo.
        $csSteps = [
            ['label' => 'Prepared', 'who' => $preparer?->name, 'at' => $cs->prepared_at ?? $cs->created_at,
                'state' => $st === 'draft' ? 'current' : 'done', 'wait' => 'Send for checking'],
            ['label' => 'Checked', 'who' => $cs->checkedBy?->name, 'at' => $cs->checked_at,
                'state' => in_array($st, ['checked', 'approved'], true) ? 'done' : ($st === 'submitted' ? 'current' : 'todo'), 'wait' => 'Waiting now'],
            ['label' => 'Approved', 'who' => $cs->approvedBy?->name, 'at' => $cs->approved_at,
                'state' => $st === 'approved' ? 'done' : ($st === 'checked' ? 'current' : 'todo'), 'wait' => 'Waiting now'],
            ['label' => 'Purchase order', 'who' => $livePoCount ? $livePoCount.' PO'.($livePoCount === 1 ? '' : 's').' made · '.$progress['done'].' of '.$progress['total'].' items ordered' : null, 'at' => null,
                'state' => $st !== 'approved' ? 'todo' : ($livePoCount && $poPlan->where('items', '>', 0)->isEmpty() ? 'done' : 'current'), 'wait' => 'To be made'],
        ];
        $chosenTotal = $comparison['chosen_total'] ?? 0;
    @endphp

    <div class="po-hero">
        <div class="po-hero-top">
            <div class="po-hero-supplier">
                <div class="po-k">Comparative Statement</div>
                <div class="po-name">{{ $cs->suppliers->pluck('name')->filter()->implode(' · ') ?: '—' }}</div>
                <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                    @include('store.purchasing._badge', ['status' => $cs->status, 'label' => $cs->statusLabel()])
                    <span><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $cs->cs_date?->dmy() ?? $cs->created_at?->dmy() }}</span>
                    <span>· Made by {{ $cs->creator?->name ?? '—' }}</span>
                </div>
            </div>
            <div class="po-tiles">
                <div class="po-tile"><div class="po-k">Items</div><div class="po-v">{{ $cs->items->count() }}</div></div>
                <div class="po-tile"><div class="po-k">Suppliers</div><div class="po-v">{{ $cs->suppliers->count() }}</div></div>
                @if($chosenTotal > 0)
                    <div class="po-tile accent"><div class="po-k">Chosen total</div><div class="po-v">{{ number_format((float) $chosenTotal, 2) }}</div></div>
                @endif
            </div>
        </div>
        @unless($csCancelled)
            <div class="po-steps">
                @foreach($csSteps as $s)
                    <div class="po-step {{ $s['state'] }}">
                        <span class="po-dot">@if($s['state'] === 'done')<i class="bi bi-check-lg" aria-hidden="true"></i>@else{{ $loop->iteration }}@endif</span>
                        <div>
                            <div class="po-s-label">{{ $s['label'] }}</div>
                            <div class="po-s-sub">
                                @if($s['state'] === 'current' && ! ($s['label'] === 'Purchase order' && $s['who'])){{ $s['wait'] }}
                                @elseif($s['who']){{ $s['who'] }}@if($s['at']) · {{ $s['at']->format('d-M-Y') }}@endif
                                @elseif($s['state'] === 'done')Done
                                @else Not yet @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endunless
    </div>

    @if($cs->status === 'draft' && $cs->return_note)
        <div class="alert alert-warning">
            <strong>Sent back{{ $cs->returnedBy ? ' by '.$cs->returnedBy->name : '' }}:</strong> {{ $cs->return_note }}
        </div>
    @endif

    @if($csCancelled)
        <div class="alert alert-danger"><strong>Cancelled:</strong> {{ $cs->cancel_reason }}</div>
    @endif

    {{-- One action bar. The buttons are the same answer the routes use, so a button never leads to a 403. --}}
    <div class="po-bar">
        @if(in_array('submit', $allowed, true))
            <form method="POST" action="{{ route('store.purchasing.cs.submit', $cs) }}">@csrf
                <button class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Send for Checking</button>
            </form>
        @endif

        @if(in_array('check', $allowed, true))
            <form method="POST" action="{{ route('store.purchasing.cs.check', $cs) }}">@csrf
                <button class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Mark as Checked</button>
            </form>
        @endif

        @if(in_array('approve', $allowed, true))
            <form method="POST" action="{{ route('store.purchasing.cs.approve', $cs) }}" class="d-flex flex-wrap gap-2 align-items-center">@csrf
                <input type="text" name="approver_note" class="form-control" style="min-width:260px;" maxlength="1000" placeholder="Approver note (optional)" aria-label="Approver note">
                <button class="btn btn-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Approve</button>
            </form>
        @endif

        @if(in_array('make_po', $allowed, true) && $pendingLines->isNotEmpty())
            {{-- Orders only the items ticked in the list below. --}}
            <form method="POST" action="{{ route('store.purchasing.po.preview', $cs) }}" id="csPoForm">@csrf
                <input type="hidden" name="basis" value="{{ $basis }}">
                <input type="hidden" name="selected_only" value="1">
                <button class="btn btn-success"><i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Preview Purchase Order<span id="csPickCount"></span></button>
            </form>
        @endif

        @if(in_array('send_back', $allowed, true))
            <button type="button" class="btn btn-outline-warning" data-reason-toggle="csSendBackBox" aria-expanded="{{ $errors->has('note') ? 'true' : 'false' }}" aria-controls="csSendBackBox">
                <i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Send Back
            </button>
        @endif

        @if(! array_intersect(['submit', 'check', 'approve', 'make_po', 'send_back'], $allowed) && ! $csCancelled && $st !== 'approved')
            <span class="small text-muted"><i class="bi bi-hourglass-split me-1" aria-hidden="true"></i>{{ $cs->statusLabel() }}</span>
        @endif

        <div class="po-bar-end">
            <button type="button" id="csPreviewBtn" class="btn btn-sm btn-outline-primary" aria-expanded="false" aria-controls="csPreviewCard">
                <i class="bi bi-eye me-1" aria-hidden="true"></i><span>Preview Statement</span>
            </button>
            @if(in_array('cancel', $allowed, true))
                <button type="button" class="btn btn-sm btn-outline-danger" data-reason-toggle="csCancelBox" aria-expanded="{{ $errors->has('reason') ? 'true' : 'false' }}" aria-controls="csCancelBox">
                    <i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel Statement
                </button>
            @endif
            @if(auth()->user()?->hasRole('admin'))
                @include('store.purchasing._delete-modal', [
                    'id' => 'deleteCsShow',
                    'action' => route('store.purchasing.cs.destroy', $cs),
                    'title' => 'Delete '.$cs->cs_no,
                    'what' => 'This permanently removes '.$cs->cs_no.'. Its items go back on the To Purchase list. It cannot be deleted while it has a purchase order.',
                ])
            @endif
        </div>

        @if(in_array('send_back', $allowed, true))
            <form method="POST" action="{{ route('store.purchasing.cs.send-back', $cs) }}" class="po-reason" id="csSendBackBox" @unless($errors->has('note')) hidden @endunless>@csrf
                <input type="text" name="note" class="form-control form-control-sm @error('note') is-invalid @enderror" maxlength="1000" placeholder="What needs to be corrected?" aria-label="Reason for sending back">
                <button class="btn btn-sm btn-warning"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Confirm Send Back</button>
                @error('note')<div class="text-danger small w-100">{{ $message }}</div>@enderror
            </form>
        @endif
        @if(in_array('cancel', $allowed, true))
            <form method="POST" action="{{ route('store.purchasing.cs.cancel', $cs) }}" class="po-reason" id="csCancelBox" @unless($errors->has('reason')) hidden @endunless>@csrf
                <input type="text" name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" maxlength="1000" placeholder="Reason for cancelling" aria-label="Reason for cancelling">
                <button class="btn btn-sm btn-danger"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Confirm Cancel</button>
                @error('reason')<div class="text-danger small w-100">{{ $message }}</div>@enderror
            </form>
        @endif
    </div>

    @if(in_array('make_po', $allowed, true) && ($unpricedLines ?? collect())->isNotEmpty())
        <div class="alert alert-warning py-2 small">{{ $unpricedLines->count() }} item(s) have no usable price and cannot be ordered: {{ $unpricedLines->pluck('item_name')->take(4)->implode(', ') }}{{ $unpricedLines->count() > 4 ? '…' : '' }}</div>
    @endif

    {{-- ITEMS TO ORDER. Tick the lines for this PO and change a quantity if needed. What is not
         ticked, and the balance of a reduced line, stays here for a later PO. An unticked line's
         quantity box is disabled, so the browser does not send it. The rate is the approved one. --}}
    @if(in_array('make_po', $allowed, true) && $pendingLines->isNotEmpty())
        @php($num = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.'))
        @php($lineSuppliers = $cs->suppliers->whereIn('id', $pendingLines->pluck('order_supplier_id')->unique()))
        <div class="card gx-stock-card mb-3" id="csPickCard">
            <div class="gx-stock-card-body">
                <div class="po-card-title"><i class="bi bi-list-check text-primary" aria-hidden="true"></i>Items to order<span class="po-count">Select the items for this purchase order</span></div>
                <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                    @if($lineSuppliers->count() > 1)
                        <div>
                            <label class="form-label small mb-1" for="csPickSupplier">Supplier</label>
                            <select id="csPickSupplier" class="form-select form-select-sm" style="min-width:200px;">
                                <option value="">All suppliers</option>
                                @foreach($lineSuppliers as $s)<option value="{{ $s->id }}">{{ $s->name }}</option>@endforeach
                            </select>
                        </div>
                    @endif
                    <div>
                        <label class="form-label small mb-1" for="csPickSearch">Find an item</label>
                        <input type="search" id="csPickSearch" class="form-control form-control-sm" placeholder="Type part of an item name">
                    </div>
                    <button type="button" class="btn btn-sm btn-outline-primary" id="csPickAll"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Select All</button>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="csPickNone"><i class="bi bi-square me-1" aria-hidden="true"></i>Clear Selection</button>
                    <div class="small text-muted ms-auto pb-1" id="csPickInfo" aria-live="polite"></div>
                </div>
                <div class="table-responsive">
                    <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                        <thead><tr><th style="width:70px;">Select</th><th>Item</th><th>Supplier</th><th class="text-end">Approved qty</th><th class="text-end">Already ordered</th><th class="text-end">Rate</th><th class="text-end" style="width:140px;">Order qty</th><th class="text-end">Amount</th></tr></thead>
                        <tbody>
                        @foreach($pendingLines as $line)
                            @php($rate = (float) $line->order_rate)
                            @php($on = array_key_exists($line->id, $picked))
                            @php($done = $progress['lines']->get($line->id))
                            <tr data-pick-row data-supplier="{{ $line->order_supplier_id }}" data-name="{{ mb_strtolower($line->item_name) }}">
                                <td><input type="checkbox" class="form-check-input" id="pick{{ $line->id }}" data-pick autocomplete="off" @checked($on)></td>
                                <td><label for="pick{{ $line->id }}" class="mb-0" style="cursor:pointer;">{{ $line->item_name }}</label> <span class="text-muted small">{{ $line->uom }}</span></td>
                                <td class="small">{{ $cs->suppliers->firstWhere('id', $line->order_supplier_id)?->name }}</td>
                                <td class="text-end">{{ $num($line->qty) }}</td>
                                <td class="text-end">@if($done){{ $num($done['ordered']) }}<div class="small text-muted">{{ $done['orders']->pluck('po_no')->implode(', ') }}</div>@else<span class="text-muted">—</span>@endif</td>
                                <td class="text-end">{{ number_format($rate, 2) }}</td>
                                <td class="text-end">
                                    <input type="number" step="any" min="0" form="csPoForm" name="qty[{{ $line->id }}]" autocomplete="off" class="form-control form-control-sm text-end" value="{{ $on ? $picked[$line->id] : $num($line->remaining_qty) }}"
                                           data-order-qty data-rate="{{ $rate }}" data-left="{{ (float) $line->remaining_qty }}" @disabled(! $on) aria-label="Quantity to order for {{ $line->item_name }}">
                                    <div class="small text-muted" data-stays hidden></div>
                                </td>
                                <td class="text-end" data-line-amount></td>
                            </tr>
                        @endforeach
                        </tbody>
                        <tfoot><tr><th colspan="7" class="text-end">Total of selected items</th><th class="text-end" id="orderQtyTotal"></th></tr></tfoot>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- Order by supplier: one PO per chosen supplier; the button ticks that supplier's items above. --}}
    @if($poPlan->count() > 1)
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="po-card-title"><i class="bi bi-shop text-primary" aria-hidden="true"></i>Purchase orders by supplier<span class="po-count">One PO per supplier</span></div>
                <div class="table-responsive">
                    <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                        <thead><tr><th>Supplier</th><th class="text-end">Items to order</th><th class="text-end">Amount</th><th>Purchase orders made</th><th></th></tr></thead>
                        <tbody>
                        @foreach($poPlan as $row)
                            <tr>
                                <td class="fw-semibold">{{ $row['supplier']->name }}</td>
                                <td class="text-end">{{ $row['items'] }}</td>
                                <td class="text-end">{{ number_format($row['amount'], 2) }}</td>
                                <td>{{ $row['orders'] ? implode(', ', $row['orders']) : '—' }}</td>
                                <td class="text-end">
                                    @if(in_array('make_po', $allowed, true) && $row['items'] > 0)
                                        <button type="button" class="btn btn-outline-success btn-sm" data-pick-supplier="{{ $row['supplier']->id }}"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Select items of {{ $row['supplier']->name }}</button>
                                    @elseif($row['items'] === 0)
                                        <span class="text-muted small">All ordered</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- Purchase orders made from this statement: live ones in a table, cancelled ones kept out of
         the way (history only, nothing is deleted). --}}
    <?php
        $livePos = $cs->purchaseOrders->where('status', '!=', \App\Models\GsPurchaseOrder::STATUS_CANCELLED)->values();
        $cancelledPos = $cs->purchaseOrders->where('status', \App\Models\GsPurchaseOrder::STATUS_CANCELLED)->values();
        $poBadge = fn ($status) => match ($status) {
            'draft' => 'text-bg-secondary',
            'checked' => 'text-bg-info',
            'issued', 'received' => 'text-bg-success',
            'partially_received' => 'text-bg-warning',
            default => 'text-bg-light border',
        };
    ?>
    @if($cs->purchaseOrders->isNotEmpty())
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="po-card-title"><i class="bi bi-file-earmark-text text-primary" aria-hidden="true"></i>Purchase orders<span class="po-count">{{ $livePos->count() }} active</span></div>

                @if($livePos->isNotEmpty())
                    <div class="table-responsive">
                        <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                            <thead><tr><th>PO No.</th><th>Supplier</th><th>Status</th><th class="text-end">Amount (Tk)</th><th></th></tr></thead>
                            <tbody>
                            @foreach($livePos as $po)
                                <tr>
                                    <td class="fw-semibold">{{ $po->po_no }}</td>
                                    <td>{{ $po->supplier_name }}</td>
                                    <td>
                                        <span class="badge {{ $poBadge($po->status) }}">{{ $po->statusLabel() }}</span>
                                        @if(isset($notLowest[$po->id]))
                                            <div class="small text-warning mt-1">{{ $notLowest[$po->id]['supplier'] }} has a lower price on {{ $notLowest[$po->id]['lines'] }} of these item{{ $notLowest[$po->id]['lines'] === 1 ? '' : 's' }}.</div>
                                        @endif
                                    </td>
                                    <td class="text-end">{{ number_format((float) $po->total_amount, 2) }}</td>
                                    <td class="text-end">
                                        @can('store.purchase_po.view')
                                            <a href="{{ route('store.purchasing.po.show', $po) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-eye me-1" aria-hidden="true"></i>Open</a>
                                        @endcan
                                        @if(isset($notLowest[$po->id]) && in_array('make_po', $allowed, true))
                                            <form method="POST" action="{{ route('store.purchasing.po.replace', $po) }}" class="d-inline"
                                                  data-confirm-message="Cancel {{ $po->po_no }}? Its items go back to the order list so they can be ordered from the lowest price." data-confirm-label="Yes, cancel PO" data-confirm-tone="danger">@csrf
                                                <button class="btn btn-outline-warning btn-sm"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Cancel &amp; remake</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="small text-muted">No active purchase order. Everything made from this statement was cancelled.</div>
                @endif

                @if($cancelledPos->isNotEmpty())
                    <details class="mt-3">
                        <summary class="small text-muted" style="cursor:pointer;">{{ $cancelledPos->count() }} cancelled purchase order{{ $cancelledPos->count() === 1 ? '' : 's' }} (history)</summary>
                        <div class="small text-muted mt-2">
                            @foreach($cancelledPos as $po)
                                <div>
                                    @can('store.purchase_po.view')<a href="{{ route('store.purchasing.po.show', $po) }}">{{ $po->po_no }}</a>@else{{ $po->po_no }}@endcan
                                    &middot; {{ $po->supplier_name }} &middot; cancelled
                                </div>
                            @endforeach
                        </div>
                    </details>
                @endif
            </div>
        </div>
    @endif

    {{-- Which purchase order each ordered item is on. --}}
    @if($progress['lines']->isNotEmpty())
        <?php $num = fn ($n) => rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.') ?: '0'; ?>
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <details>
                    <summary class="fw-semibold" style="cursor:pointer;">Items ordered: {{ $progress['done'] }} of {{ $progress['total'] }}</summary>
                    <div class="table-responsive mt-2">
                        <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                            <thead><tr><th>Item</th><th class="text-end">Approved qty</th><th class="text-end">Ordered</th><th class="text-end">Left to order</th><th>PO No.</th></tr></thead>
                            <tbody>
                            @foreach($progress['lines'] as $row)
                                <tr>
                                    <td>{{ $row['item']->item_name }} <span class="text-muted small">{{ $row['item']->uom }}</span></td>
                                    <td class="text-end">{{ $num($row['item']->qty) }}</td>
                                    <td class="text-end">{{ $num($row['ordered']) }}</td>
                                    <td class="text-end">{{ $num($row['left']) }}</td>
                                    <td>@foreach($row['orders'] as $po)@can('store.purchase_po.view')<a href="{{ route('store.purchasing.po.show', $po) }}">{{ $po->po_no }}</a>@else{{ $po->po_no }}@endcan{{ $loop->last ? '' : ', ' }}@endforeach</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </div>
        </div>
    @endif

    {{-- Price comparison: screen only, never on the printed form. --}}
    @if($comparison['has_quotes'])
        @php($money = fn ($n) => number_format((float) $n, 2))
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <div class="po-card-title"><i class="bi bi-bar-chart text-primary" aria-hidden="true"></i>Price comparison</div>
                <div class="table-responsive">
                    <table class="table gx-table table-sm align-middle mb-2" style="min-width:0">
                        <thead><tr><th>Supplier</th><th class="text-end">Items quoted</th><th class="text-end">Total of its quote</th><th class="text-end">Lowest on</th><th class="text-end">Chosen on</th><th class="text-end">Chosen amount</th></tr></thead>
                        <tbody>
                        @foreach($comparison['suppliers'] as $row)
                            @php($isBest = $comparison['best_single'] && $comparison['best_single']['supplier']->id === $row['supplier']->id)
                            <tr>
                                <td class="fw-semibold">{{ $row['supplier']->name }}@if($row['supplier']->is_recommended) <span class="badge bg-light text-dark border">recommended</span>@endif</td>
                                <td class="text-end">{{ $row['quoted'] }} of {{ $cs->items->count() }}</td>
                                <td class="text-end {{ $isBest ? 'text-success fw-semibold' : '' }}">{{ $money($row['total']) }}@if($isBest)<div class="small">lowest full quote</div>@endif</td>
                                <td class="text-end">{{ $row['lowest_on'] }} item(s)</td>
                                <td class="text-end">{{ $row['chosen_on'] }} item(s)</td>
                                <td class="text-end">{{ $money($row['chosen_amount']) }}</td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
                @if($comparison['extra'] > 0)
                    <div class="alert alert-warning py-2 mb-2">
                        The suppliers chosen come to <strong>{{ $money($comparison['chosen_total']) }}</strong>. Taking the lowest price on every line would be <strong>{{ $money($comparison['lowest_total']) }}</strong>:
                        <strong>{{ $money($comparison['extra']) }}</strong>@if($comparison['extra_pct'] !== null) ({{ $comparison['extra_pct'] }}%)@endif more.
                    </div>
                    <div class="table-responsive">
                        <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                            <thead><tr><th>Item where the chosen supplier is not the lowest</th><th class="text-end">Qty</th><th>Chosen</th><th class="text-end">Price</th><th>Lowest</th><th class="text-end">Price</th><th class="text-end">Extra cost</th></tr></thead>
                            <tbody>
                            @foreach($comparison['not_lowest'] as $r)
                                <tr>
                                    <td>{{ $r['item']->item_name }}@if(filled($r['item']->remarks))<div class="small text-muted">Remark: {{ $r['item']->remarks }}</div>@endif</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format($r['qty'], 4), '0'), '.') }}</td>
                                    <td>{{ $r['chosen_name'] }}</td><td class="text-end">{{ $money($r['chosen_price']) }}</td>
                                    <td class="text-success">{{ $r['lowest_name'] }}</td><td class="text-end text-success">{{ $money($r['lowest_price']) }}</td>
                                    <td class="text-end text-danger">+{{ $money($r['extra']) }}</td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                @elseif($comparison['chosen_total'] > 0)
                    <div class="alert alert-success py-2 mb-0">The chosen supplier is the lowest price on every line chosen ({{ $money($comparison['chosen_total']) }}).</div>
                @endif
                @if($comparison['unchosen'] > 0)
                    <p class="small text-muted mt-2 mb-0">{{ $comparison['unchosen'] }} line(s) have quotes but no supplier chosen yet.</p>
                @endif
            </div>
        </div>
    @endif

    {{-- The printed form stays hidden until Preview Statement is pressed, so the page opens short. --}}
    <div class="card gx-stock-card mb-5" id="csPreviewCard" hidden>
        <div class="gx-stock-card-body">
            <div class="table-responsive" style="min-width:0;">
                <div style="min-width:1000px;">
                    @include('store.purchasing._cs-sheet', ['cs' => $cs])
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
<script>
(function () {
    var form = document.getElementById('csPoForm');
    var rows = Array.prototype.slice.call(document.querySelectorAll('[data-pick-row]'));
    if (!form || !rows.length) return;

    var supplier = document.getElementById('csPickSupplier'), search = document.getElementById('csPickSearch');
    var money = function (n) { return n.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); };
    var box = function (row) { return row.querySelector('[data-pick]'); };
    var qtyOf = function (row) { return row.querySelector('[data-order-qty]'); };

    function recalc() {
        var total = 0, picked = 0;
        rows.forEach(function (row) {
            var on = box(row).checked, input = qtyOf(row), qty = parseFloat(input.value), left = parseFloat(input.dataset.left);
            input.disabled = !on;   // a disabled box is not sent, so the item is not ordered
            var amount = (on && isFinite(qty) && qty > 0 ? qty : 0) * parseFloat(input.dataset.rate);
            total += amount;
            if (on) picked++;
            row.querySelector('[data-line-amount]').textContent = on ? money(amount) : '—';
            input.classList.toggle('border-warning', on && isFinite(qty) && qty !== left);
            var stays = row.querySelector('[data-stays]'), rest = Math.round((left - qty) * 10000) / 10000;
            stays.hidden = !(on && isFinite(qty) && qty >= 0 && rest > 0);
            stays.textContent = stays.hidden ? '' : rest + ' stays to order';
        });
        document.getElementById('orderQtyTotal').textContent = money(total);
        document.getElementById('csPickInfo').textContent = picked + ' of ' + rows.length + ' items selected';
        document.getElementById('csPickCount').textContent = picked ? ' (' + picked + (picked === 1 ? ' item)' : ' items)') : '';
    }
    function filter() {
        var id = supplier ? supplier.value : '', needle = search.value.trim().toLowerCase();
        rows.forEach(function (row) {
            row.hidden = (id && row.dataset.supplier !== id) || (needle && row.dataset.name.indexOf(needle) === -1);
        });
    }
    // Select All and Clear Selection act on the rows shown, so they follow the filters.
    function tick(on) { rows.forEach(function (row) { if (!row.hidden) box(row).checked = on; }); recalc(); }

    rows.forEach(function (row) {
        box(row).addEventListener('change', recalc);
        qtyOf(row).addEventListener('input', recalc);
    });
    if (supplier) supplier.addEventListener('change', filter);
    search.addEventListener('input', filter);
    document.getElementById('csPickAll').addEventListener('click', function () { tick(true); });
    document.getElementById('csPickNone').addEventListener('click', function () { tick(false); });
    document.querySelectorAll('[data-pick-supplier]').forEach(function (btn) {
        btn.addEventListener('click', function () {
            search.value = '';
            if (supplier) supplier.value = btn.dataset.pickSupplier;
            filter();
            tick(true);
            document.getElementById('csPickCard').scrollIntoView({ behavior: 'smooth', block: 'start' });
        });
    });
    recalc();

    form.addEventListener('submit', function (event) {
        var picked = rows.filter(function (row) { return box(row).checked; });
        var bad = picked.some(function (row) { var q = parseFloat(qtyOf(row).value); return !isFinite(q) || q <= 0; });
        if (!picked.length || bad) {
            event.preventDefault();
            appAlert(bad ? 'Enter a quantity more than 0 for every selected item.' : 'Select at least one item to order.');
        }
    });
})();
</script>

{{-- A long statement: the print buttons follow the user down the page, so there is no need to scroll back up. --}}
<div id="cs-float" class="d-print-none" style="position:fixed;right:22px;bottom:22px;z-index:1030;display:none;">
    <div class="d-flex gap-2 p-2 bg-white border rounded shadow">
        <a href="{{ route('store.purchasing.cs.pdf', $cs) }}" target="_blank" rel="noopener" class="btn btn-sm btn-primary">
            <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Print / PDF
        </a>
        <a href="{{ route('store.purchasing.cs.excel', $cs) }}" class="btn btn-sm btn-outline-success">
            <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel
        </a>
        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="window.scrollTo({top: 0, behavior: 'smooth'})">
            <i class="bi bi-arrow-up me-1" aria-hidden="true"></i>Top
        </button>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('csPreviewBtn'), card = document.getElementById('csPreviewCard');
    if (!btn || !card) return;
    btn.addEventListener('click', function () {
        var open = card.hidden;
        card.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.querySelector('span').textContent = open ? 'Hide Preview' : 'Preview Statement';
        btn.querySelector('i').className = 'bi ' + (open ? 'bi-eye-slash' : 'bi-eye') + ' me-1';
        if (open) card.scrollIntoView({behavior: 'smooth', block: 'start'});
    });
})();
</script>
<script>
(function () {
    var bar = document.getElementById('cs-float');
    if (!bar) return;
    function sync() { bar.style.display = window.scrollY > 300 ? 'block' : 'none'; }
    window.addEventListener('scroll', sync, {passive: true});
    sync();
})();
</script>
@endsection
