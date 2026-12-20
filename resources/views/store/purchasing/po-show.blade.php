@extends('layouts.app')

@section('title', 'General Stock — '.$order->po_no)

@section('content')
<div class="container-fluid gx-stock-scope">
    <x-breadcrumb :items="[
        ['label' => 'General Stock'],
        ['label' => 'Purchasing'],
        ['label' => 'Internal POs', 'url' => route('store.purchasing.po.index')],
        ['label' => $order->po_no],
    ]" />

    @include('store.stock._stock-ui')

    <x-page-header icon="file-earmark-text" eyebrow="General Stock Purchasing" :title="$order->po_no">
        <x-slot:actions>
            <a href="{{ route('store.purchasing.po.index') }}" class="btn btn-outline-secondary">
                <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Back to Internal POs
            </a>
            <a href="{{ route('store.purchasing.po.pdf', $order) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Print / PDF
            </a>
            <a href="{{ route('store.purchasing.po.excel', $order) }}" class="btn btn-outline-secondary">
                <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Excel Download
            </a>
            @if(isset($allowed['edit']))
                <a href="{{ route('store.purchasing.po.edit', $order) }}" class="btn btn-outline-primary">
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>{{ $order->isDraft() ? 'Edit' : 'Edit PO' }}
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    @php
        $st = $order->status;
        $cancelled = $st === 'cancelled';
        $fmtQty = fn ($n) => rtrim(rtrim(number_format((float) $n, 4), '0'), '.') ?: '0';
        $orderedQty = (float) $order->items->sum('qty');
        $gotQty = (float) collect($received ?? [])->sum();
        $pct = $orderedQty > 0 ? min(100, (int) round($gotQty / $orderedQty * 100)) : 0;
        $isIssuedOn = in_array($st, ['issued', 'partially_received', 'received'], true);
        // The four steps of a PO and where this one stands. done / current / todo.
        $steps = [
            ['label' => 'Made', 'who' => $order->creator?->name, 'at' => $order->created_at, 'state' => 'done'],
            ['label' => 'Checked', 'who' => $order->checkedBy?->name, 'at' => $order->checked_at,
                'state' => $order->checked_at ? 'done' : ($st === 'draft' && ! $cancelled ? 'current' : 'todo')],
            ['label' => 'Authorised', 'who' => $order->authorisedBy?->name, 'at' => $order->authorised_at,
                'state' => $order->authorised_at ? 'done' : ($st === 'checked' ? 'current' : 'todo')],
            ['label' => 'Goods received', 'who' => null, 'at' => null,
                'state' => $st === 'received' ? 'done' : (in_array($st, ['issued', 'partially_received'], true) ? 'current' : 'todo')],
        ];
    @endphp
    <style>
        .po-hero { border: 1px solid #e2e8f0; border-radius: 1rem; background: #fff; overflow: hidden; margin-bottom: 1rem; }
        .po-hero-top { display: flex; flex-wrap: wrap; align-items: flex-start; gap: 1.25rem; padding: 1.25rem 1.5rem; }
        .po-hero-supplier { flex: 1 1 260px; min-width: 0; }
        .po-hero-supplier .po-k { font-size: .7rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
        .po-hero-supplier .po-name { font-size: 1.25rem; font-weight: 700; color: #0f172a; line-height: 1.25; margin: .15rem 0 .3rem; }
        .po-tiles { display: flex; flex-wrap: wrap; gap: .75rem; }
        .po-tile { min-width: 120px; padding: .65rem .9rem; border: 1px solid #e2e8f0; border-radius: .75rem; background: #f8fafc; }
        .po-tile .po-k { font-size: .68rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: #64748b; }
        .po-tile .po-v { font-size: 1.2rem; font-weight: 700; color: #0f172a; }
        .po-tile.accent { background: #eff6ff; border-color: #bfdbfe; } .po-tile.accent .po-v { color: #1d4ed8; }
        .po-steps { display: flex; flex-wrap: wrap; border-top: 1px solid #e2e8f0; background: #f8fafc; }
        .po-step { flex: 1 1 180px; display: flex; gap: .65rem; align-items: flex-start; padding: .85rem 1.25rem; position: relative; }
        .po-step + .po-step { border-left: 1px solid #e2e8f0; }
        .po-dot { flex: 0 0 auto; width: 1.7rem; height: 1.7rem; border-radius: 50%; display: inline-flex; align-items: center; justify-content: center; font-size: .85rem; font-weight: 700; background: #e2e8f0; color: #64748b; }
        .po-step.done .po-dot { background: #16a34a; color: #fff; }
        .po-step.current .po-dot { background: #f59e0b; color: #fff; box-shadow: 0 0 0 4px rgba(245, 158, 11, .2); }
        .po-step .po-s-label { font-weight: 700; font-size: .85rem; color: #0f172a; }
        .po-step.todo .po-s-label { color: #94a3b8; }
        .po-step .po-s-sub { font-size: .76rem; color: #64748b; }
        .po-step.current .po-s-sub { color: #b45309; font-weight: 600; }
        .po-bar { display: flex; flex-wrap: wrap; align-items: center; gap: .75rem; padding: .85rem 1.25rem; border: 1px solid #e2e8f0; border-radius: 1rem; background: #fff; margin-bottom: 1rem; }
        .po-bar .po-note { flex: 1 1 280px; font-size: .84rem; color: #475569; }
    </style>

    <div class="po-hero">
        <div class="po-hero-top">
            <div class="po-hero-supplier">
                <div class="po-k">Supplier</div>
                <div class="po-name">{{ $order->supplier_name }}</div>
                <div class="d-flex flex-wrap align-items-center gap-2 small text-muted">
                    @include('store.purchasing._badge', ['status' => $order->status, 'label' => $order->statusLabel()])
                    <span><i class="bi bi-calendar3 me-1" aria-hidden="true"></i>{{ $order->po_date?->dmy() }}</span>
                    @if($order->statement)
                        <span>·
                            @can('store.purchase_cs.view')
                                From <a href="{{ route('store.purchasing.cs.show', $order->statement) }}">{{ $order->statement->cs_no }}</a>
                            @else
                                From {{ $order->statement->cs_no }}
                            @endcan
                        </span>
                    @else
                        <span>· Direct PO</span>
                    @endif
                    @if(filled($order->reference_no))<span>· Ref {{ $order->reference_no }}</span>@endif
                </div>
            </div>
            <div class="po-tiles">
                <div class="po-tile"><div class="po-k">Items</div><div class="po-v">{{ $order->items->count() }}</div></div>
                <div class="po-tile accent"><div class="po-k">Amount</div><div class="po-v">{{ rtrim(rtrim(number_format((float) $order->total_amount, 2), '0'), '.') }}</div></div>
                @if($isIssuedOn)
                    <div class="po-tile"><div class="po-k">Received</div><div class="po-v">{{ $pct }}%</div></div>
                @endif
            </div>
        </div>
        @if(! $cancelled)
            <div class="po-steps">
                @foreach($steps as $s)
                    <div class="po-step {{ $s['state'] }}">
                        <span class="po-dot">@if($s['state'] === 'done')<i class="bi bi-check-lg" aria-hidden="true"></i>@else{{ $loop->iteration }}@endif</span>
                        <div>
                            <div class="po-s-label">{{ $s['label'] }}</div>
                            <div class="po-s-sub">
                                @if($s['who']){{ $s['who'] }}@if($s['at']) · {{ $s['at']->format('d-M-Y') }}@endif
                                @elseif($s['state'] === 'current'){{ $s['label'] === 'Goods received' ? 'Waiting for Store' : 'Waiting now' }}
                                @elseif($s['state'] === 'done'){{ $s['label'] === 'Goods received' ? 'Fully received' : '' }}
                                @else Not yet @endif
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    @if($cancelled)
        <div class="alert alert-danger"><strong>Cancelled:</strong> {{ $order->cancel_reason }}</div>
    @endif

    @if(isset($allowed['check']) || isset($allowed['authorise']) || isset($allowed['undo_authorise']) || isset($allowed['send_back']) || $order->isDraft() || $order->status === 'checked')
        <div class="po-bar">
            @if(isset($allowed['check']))
                <form method="POST" action="{{ route('store.purchasing.po.check', $order) }}">@csrf
                    <button class="btn btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Check PO</button>
                </form>
            @endif
            @if(isset($allowed['edit']) && (isset($allowed['check']) || isset($allowed['authorise'])))
                {{-- Before approving: change a quantity, rate or term first. --}}
                <a href="{{ route('store.purchasing.po.edit', $order) }}" class="btn btn-outline-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit PO</a>
            @endif
            @if(isset($allowed['authorise']))
                <form method="POST" action="{{ route('store.purchasing.po.authorise', $order) }}"
                      data-confirm-title="Authorise {{ $order->po_no }}?" data-confirm-message="Authorising makes the PO Issued and Store can receive goods against it. You can still take it back until goods are received."
                      data-confirm-label="Authorise PO" data-confirm-tone="primary">@csrf
                    <button class="btn btn-success"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Authorise PO</button>
                </form>
            @endif
            @if(isset($allowed['undo_authorise']))
                <form method="POST" action="{{ route('store.purchasing.po.unauthorise', $order) }}"
                      data-confirm-title="Take back authorisation?" data-confirm-message="{{ $order->po_no }} goes back to Checked and Store can no longer receive against it until it is authorised again."
                      data-confirm-label="Undo Authorise" data-confirm-tone="danger">@csrf
                    <button class="btn btn-outline-danger"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Undo Authorise</button>
                </form>
            @endif
            @if(isset($allowed['send_back']))
                <form method="POST" action="{{ route('store.purchasing.po.send-back', $order) }}">@csrf
                    <button class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Send back</button>
                </form>
            @endif
            @if($order->isDraft() && ! isset($allowed['check']))
                <span class="po-note">Step 2 of 4: a checker (not the person who made it) has to press Check PO. Then the {{ \App\Support\PurchasingSettings::poSignLabels()['authorised'] }} authorises it and it becomes Issued.</span>
            @elseif($order->status === 'checked' && ! isset($allowed['authorise']))
                <span class="po-note">Step 3 of 4: the {{ \App\Support\PurchasingSettings::poSignLabels()['authorised'] }}, who is neither the maker nor the checker, has to authorise it before Store can receive goods.</span>
            @endif
        </div>
    @endif

    @if(isset($allowed['edit']) && ! $order->isDraft() && ! isset($allowed['authorise']) && ! isset($allowed['check']))
        <div class="po-bar">
            <i class="bi bi-pencil-square text-primary fs-5" aria-hidden="true"></i>
            <span class="po-note mb-0"><strong>Need to change a quantity, rate or term?</strong> Press <strong>Edit PO</strong>, change it, and give a short reason. The PO keeps its approvals and the change is saved in its history.</span>
            <a href="{{ route('store.purchasing.po.edit', $order) }}" class="btn btn-primary"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit PO</a>
        </div>
    @endif

    {{-- Reference No. and the Cancel / Delete controls. --}}
    @if(isset($allowed['reference']) || isset($allowed['cancel']) || auth()->user()?->hasRole('admin'))
        <div class="po-bar">
            @if(isset($allowed['reference']))
                <form method="POST" action="{{ route('store.purchasing.po.reference', $order) }}" class="d-flex flex-wrap align-items-end gap-2">
                    @csrf
                    <div>
                        <label class="form-label small mb-1" for="poReference">Reference No.</label>
                        <input type="text" id="poReference" name="reference_no" maxlength="100" value="{{ old('reference_no', $order->reference_no) }}"
                               class="form-control form-control-sm @error('reference_no') is-invalid @enderror" style="min-width:220px;">
                    </div>
                    <button type="submit" class="btn btn-sm btn-outline-primary"><i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save Reference</button>
                    @error('reference_no')<div class="text-danger small w-100">{{ $message }}</div>@enderror
                </form>
            @endif
            <div class="ms-auto d-flex flex-wrap gap-2 align-items-start">
                @if(auth()->user()?->hasRole('admin'))
                    <div>
                        @include('store.purchasing._delete-modal', [
                            'id' => 'deletePoShow',
                            'action' => route('store.purchasing.po.destroy', $order),
                            'title' => 'Delete '.$order->po_no,
                            'what' => 'This permanently removes '.$order->po_no.'. Its Comparative Statement stays, and the requisition items it covered are counted again.',
                        ])
                    </div>
                @endif
                @if(isset($allowed['cancel']))
                    <form method="POST" action="{{ route('store.purchasing.po.cancel', $order) }}" class="d-flex flex-wrap gap-2 align-items-start">@csrf
                        <input type="text" name="reason" class="form-control form-control-sm @error('reason') is-invalid @enderror" style="min-width:220px;" maxlength="1000" placeholder="Why cancel?" aria-label="Reason for cancelling">
                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel PO</button>
                    </form>
                @endif
            </div>
        </div>
    @endif

    @if(($amendments ?? collect())->isNotEmpty())
        @include('store.purchasing._po-amendments', ['amendments' => $amendments])
    @endif

    @if(! $order->isPending() && $order->status !== 'cancelled')
        <div class="card gx-stock-card mb-3">
            <div class="gx-stock-card-body">
                <h6 class="mb-2">Receiving progress</h6>
                <div class="table-responsive">
                    <table class="table gx-table table-sm align-middle mb-0">
                        <thead><tr><th>Item</th><th class="text-end">Ordered</th><th class="text-end">Received</th><th class="text-end">Still to come</th></tr></thead>
                        <tbody>
                            @foreach($order->items as $line)
                                @php($got = $received[$line->id] ?? 0)
                                <tr>
                                    <td>{{ $line->item_name }}</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format((float) $line->qty, 4), '0'), '.') }}</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format((float) $got, 4), '0'), '.') ?: '0' }}</td>
                                    <td class="text-end">{{ rtrim(rtrim(number_format(max(0, (float) $line->qty - $got), 4), '0'), '.') ?: '0' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif

    {{-- The printed form stays hidden until asked for, so the page opens short. --}}
    <div class="mb-3">
        <button type="button" id="poPreviewBtn" class="btn btn-outline-primary" aria-expanded="false" aria-controls="poPreviewCard">
            <i class="bi bi-eye me-1" aria-hidden="true"></i><span>Preview PO</span>
        </button>
    </div>
    <div class="card gx-stock-card mb-5" id="poPreviewCard" hidden>
        <div class="gx-stock-card-body">
            <div class="table-responsive">
                <div style="min-width:720px;max-width:820px;margin:0 auto;">
                    @include('store.purchasing._po-sheet', ['order' => $order])
                </div>
            </div>
        </div>
    </div>
</div>
<script>
(function () {
    var btn = document.getElementById('poPreviewBtn'), card = document.getElementById('poPreviewCard');
    if (!btn || !card) return;
    btn.addEventListener('click', function () {
        var open = card.hidden;
        card.hidden = !open;
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        btn.querySelector('span').textContent = open ? 'Hide Preview' : 'Preview PO';
        btn.querySelector('i').className = 'bi ' + (open ? 'bi-eye-slash' : 'bi-eye') + ' me-1';
        if (open) card.scrollIntoView({behavior: 'smooth', block: 'start'});
    });
})();
</script>
@endsection
