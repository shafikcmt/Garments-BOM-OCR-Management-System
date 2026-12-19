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
                    <i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit
                </a>
            @endif
        </x-slot:actions>
    </x-page-header>

    <x-flash />

    {{-- At a glance: who it is for, how much, and who has signed it so far. --}}
    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body">
            <div class="row g-3 align-items-center">
                <div class="col-12 col-md-4">
                    <div class="small text-muted text-uppercase fw-semibold">Supplier</div>
                    <div class="fw-semibold fs-6">{{ $order->supplier_name }}</div>
                    <div class="small text-muted">PO date {{ $order->po_date?->dmy() }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="small text-muted text-uppercase fw-semibold">Items</div>
                    <div class="fw-semibold fs-5">{{ $order->items->count() }}</div>
                </div>
                <div class="col-6 col-md-2">
                    <div class="small text-muted text-uppercase fw-semibold">Amount</div>
                    <div class="fw-semibold fs-5">{{ rtrim(rtrim(number_format((float) $order->total_amount, 2), '0'), '.') }}</div>
                </div>
                <div class="col-12 col-md-4">
                    <div class="small"><span class="text-muted">Made by</span> <strong>{{ $order->creator?->name ?: '—' }}</strong></div>
                    <div class="small"><span class="text-muted">Checked by</span> <strong>{{ $order->checkedBy?->name ?: 'Waiting' }}</strong></div>
                    <div class="small"><span class="text-muted">Authorised by</span> <strong>{{ $order->authorisedBy?->name ?: 'Waiting' }}</strong></div>
                </div>
            </div>
        </div>
    </div>

    {{-- One compact row: status, Reference No., and the Cancel / Delete controls. --}}
    <div class="d-flex flex-wrap align-items-end gap-3 mb-3">
        <div class="d-flex align-items-center gap-3 pb-1">
        @include('store.purchasing._badge', ['status' => $order->status, 'label' => $order->statusLabel()])
        @if($order->statement)
            <span class="small text-muted">From
                @can('store.purchase_cs.view')
                    <a href="{{ route('store.purchasing.cs.show', $order->statement) }}">{{ $order->statement->cs_no }}</a>
                @else
                    {{ $order->statement->cs_no }}
                @endcan
            </span>
        @endif
        </div>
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
                    <input type="text" name="reason" class="form-control @error('reason') is-invalid @enderror" style="min-width:240px;" maxlength="1000" placeholder="Why cancel?" aria-label="Reason for cancelling">
                    <button class="btn btn-outline-danger"><i class="bi bi-x-circle me-1" aria-hidden="true"></i>Cancel PO</button>
                </form>
            @endif
        </div>
    </div>

    @if($order->status === 'cancelled')
        <div class="alert alert-danger"><strong>Cancelled:</strong> {{ $order->cancel_reason }}</div>
    @endif

    @if(isset($allowed['check']) || isset($allowed['authorise']) || isset($allowed['send_back']) || $order->isDraft() || $order->status === 'checked')
    <div class="card gx-stock-card mb-3">
        <div class="gx-stock-card-body d-flex flex-wrap align-items-start gap-3">
            @if(isset($allowed['check']))
                <form method="POST" action="{{ route('store.purchasing.po.check', $order) }}">@csrf
                    <button class="btn btn-primary"><i class="bi bi-check2-square me-1" aria-hidden="true"></i>Check PO</button>
                </form>
            @endif
            @if(isset($allowed['authorise']))
                <form method="POST" action="{{ route('store.purchasing.po.authorise', $order) }}">@csrf
                    <button class="btn btn-success"><i class="bi bi-patch-check me-1" aria-hidden="true"></i>Authorise PO</button>
                </form>
            @endif
            @if(isset($allowed['send_back']))
                <form method="POST" action="{{ route('store.purchasing.po.send-back', $order) }}">@csrf
                    <button class="btn btn-outline-secondary"><i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>Send back</button>
                </form>
            @endif
            @if($order->isDraft() && ! isset($allowed['check']))
                <span class="small text-muted">Approval 1 of 2: this PO stays Draft until a checker (not the person who made it) presses Check PO. Then the {{ \App\Support\PurchasingSettings::poSignLabels()['authorised'] }} authorises it and it becomes Issued.</span>
            @elseif($order->status === 'checked' && ! isset($allowed['authorise']))
                <span class="small text-muted">Approval 2 of 2: the {{ \App\Support\PurchasingSettings::poSignLabels()['authorised'] }}, who is neither the maker nor the checker, has to authorise it before Store can receive goods.</span>
            @endif

        </div>
    </div>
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
