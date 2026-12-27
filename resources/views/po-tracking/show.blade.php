@extends('layouts.app')

@section('title', 'PO ' . $po->po_no)

@section('content')
@php
    $sizes = $po->sizeNames();
    $days = $po->daysToShip();
    $hasItem = $po->lines->contains(fn ($l) => (string) $l->item_no !== '');
    $steps = array_diff_key(\App\Models\ExportPo::STATUSES, [\App\Models\ExportPo::CANCELLED => true]);
    $at = array_search($po->status, array_keys($steps), true);
@endphp
@include('po-tracking._ui')
<div class="container-fluid pt">
    <x-page-header icon="file-earmark-text" eyebrow="PO Tracking" title="PO {{ $po->po_no }}" copy="{{ $po->buyer?->buyer_name }}">
        <x-slot:actions>
            <a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Buyer POs</a>
            @can('po_tracking.delete')
                <form method="POST" action="{{ route('po_tracking.destroy', $po) }}" data-confirm-message="Delete this PO and its change history?">@csrf @method('DELETE')<button class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>
            @endcan
            @can('po_tracking.edit')<a href="{{ route('po_tracking.edit', $po) }}" class="btn btn-primary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit</a>@endcan
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    <div class="pt-tiles">
        <div class="pt-tile"><span class="pt-ico"><i class="bi bi-box-seam" aria-hidden="true"></i></span><div><div class="l">Total qty</div><div class="n">{{ number_format($po->totalQty()) }} <small>pcs</small></div></div></div>
        <div class="pt-tile"><span class="pt-ico success"><i class="bi bi-cash-stack" aria-hidden="true"></i></span><div><div class="l">Total value</div><div class="n"><small>{{ $po->currency }}</small> {{ number_format($po->totalValue(), 2) }}</div></div></div>
        <div class="pt-tile"><span class="pt-ico {{ $days === null ? 'muted' : ($days < 0 ? 'danger' : ($days <= 14 ? 'warning' : '')) }}"><i class="bi bi-calendar-event" aria-hidden="true"></i></span><div><div class="l">IHOD</div><div class="n">{{ $po->firstIhod()?->dmy() ?? '—' }}@if($days !== null) <small class="{{ $days < 0 ? 'text-danger' : '' }}">{{ $po->shipHint() }}</small>@endif</div></div></div>
    </div>

    <div class="pt-card">
        <dl class="pt-facts">
            @foreach(array_filter([
                'Buyer' => $po->buyer?->buyer_name, 'Season' => $po->season, 'Contract no' => $po->contract_no,
                'PO date' => $po->po_date?->dmy(), 'Buyer version' => $po->buyer_version, 'Remarks' => $po->remarks,
            ]) as $label => $value)<div><dt>{{ $label }}</dt><dd>{{ $value }}</dd></div>@endforeach
            @if($at === false)<div><dt>Status</dt><dd><span class="pt-pill danger">{{ $po->statusLabel() }}</span></dd></div>@endif
        </dl>
        @if($at !== false)
            <div class="pt-steps" role="list" aria-label="Status: {{ $po->statusLabel() }}">
                @foreach(array_values($steps) as $i => $label)
                    <div role="listitem" class="pt-step {{ $i < $at ? 'done' : ($i === $at ? 'now' : '') }}" @if($i === $at) aria-current="step" @endif><span>@if($i < $at)<i class="bi bi-check-lg" aria-hidden="true"></i>@else{{ $i + 1 }}@endif</span>{{ $label }}</div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="pt-card">
        <h2 class="pt-h">Lines</h2>
        <div class="table-responsive">
            <table class="table gx-table align-middle mb-0" style="min-width:0">
                <thead><tr>@if($hasItem)<th>Item</th>@endif<th>Style</th><th>Colour</th><th>Destination</th><th>Ship mode</th><th>IHOD</th>@foreach($sizes as $s)<th class="text-end">{{ $s }}</th>@endforeach<th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                @foreach($po->lines as $l)
                    <tr>
                        @if($hasItem)<td>{{ $l->item_no ?: '—' }}</td>@endif<td>{{ $l->style_no }}@if($l->style_name)<div class="pt-sub">{{ $l->style_name }}</div>@endif</td>
                        <td>{{ $l->color ?: '—' }}</td><td>{{ $l->destination ?: '—' }}</td><td>{{ $l->shipModeLabel() ?: '—' }}</td><td class="text-nowrap">{{ $l->ihod?->dmy() ?? '—' }}</td>
                        @foreach($sizes as $s)<td class="text-end">{{ ($q = $l->sizeQty((string) $s)) === null ? '' : number_format($q) }}</td>@endforeach
                        <td class="text-end fw-bold">{{ number_format($l->qty) }}</td>
                        <td class="text-end">{{ $l->unit_price === null ? '—' : preg_replace('/(\.\d\d\d*?)0+$/', '$1', number_format((float) $l->unit_price, 4)) }}</td>
                        <td class="text-end">{{ $l->unit_price === null ? '—' : number_format($l->qty * (float) $l->unit_price, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
                @if($po->lines->count() > 1)
                    <tfoot><tr><td colspan="{{ $hasItem ? 6 : 5 }}">Total</td>
                        @foreach($sizes as $s)<td class="text-end">{{ number_format($po->lines->sum(fn ($l) => $l->sizeQty((string) $s) ?? 0)) }}</td>@endforeach
                        <td class="text-end">{{ number_format($po->totalQty()) }}</td><td></td><td class="text-end">{{ number_format($po->totalValue(), 2) }}</td></tr></tfoot>
                @endif
            </table>
        </div>
    </div>

    <div class="pt-two">
        <div class="pt-card" id="pdfs">
            <h2 class="pt-h">PDFs</h2>
            <div class="px-3 pb-3 d-grid gap-3">
                @if($differences)
                    <div class="pt-note warning mb-0"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i><div class="flex-grow-1"><b>The newest PDF says something else than this PO:</b>
                        @include('po-tracking._differences', ['differences' => $differences])
                        @can('po_tracking.edit')<a href="{{ route('po_tracking.edit', ['po' => $po, 'file' => $po->files->first()->id, 'fill' => 1]) }}" class="btn btn-outline-primary btn-sm mt-2"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Fill from PDF and check</a>@endcan</div></div>
                @endif
                @forelse($po->files as $f)
                    <div class="pt-file">
                        <span class="pt-ico"><i class="bi bi-file-earmark-pdf" aria-hidden="true"></i></span>
                        <div class="flex-grow-1" style="min-width:0">
                            <div class="fw-semibold text-break">{{ $f->original_name }} @if($loop->first && ! $loop->last)<span class="pt-pill success">Newest</span>@endif</div>
                            <div class="pt-sub mb-2">{{ $f->created_at->local()->dmy() }}, {{ $f->uploader?->name }}</div>
                            <div class="d-flex flex-wrap gap-2">
                                @include('po-tracking._pdf_buttons', ['file' => $f, 'find' => $po->po_no])
                                @can('po_tracking.edit')<form method="POST" action="{{ route('po_tracking.files.detach', [$po, $f]) }}" data-confirm-message="Take this PDF off the PO? The file is kept under PO PDFs." data-confirm-label="Take off PO" data-confirm-tone="danger">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Take off PO</button></form>@endcan
                            </div>
                        </div>
                    </div>
                @empty
                    <p class="text-muted mb-0">No PDF on this PO.</p>
                @endforelse
                @if(auth()->user()->can('po_tracking.create') && auth()->user()->can('po_tracking.edit'))
                    <form method="POST" action="{{ route('po_tracking.files.attach', $po) }}" enctype="multipart/form-data" class="pt-filter">@csrf
                        <input type="file" name="pdf" accept="application/pdf,.pdf" class="form-control grow" aria-label="PDF of this PO" required>
                        <button class="btn btn-primary"><i class="bi bi-upload me-1" aria-hidden="true"></i>Add PDF</button>
                    </form>
                @endif
            </div>
        </div>
        <div class="pt-card">
            <h2 class="pt-h">Change history</h2>
            <ul class="pt-log">
                @foreach($po->logs as $log)
                    <li>
                        <span class="fw-semibold">{{ \App\Models\ExportPoLog::ACTIONS[$log->action] ?? $log->action }}</span> by {{ $log->user?->name ?? 'a deleted user' }}
                        <div class="pt-sub">{{ $log->created_at->local()->dmyTime() }}@if($log->reason). Reason: {{ $log->reason }}@endif</div>
                        @if($log->changes)
                            <ul class="small mb-0 mt-1 ps-3">
                                @foreach($log->changes as $c)<li>{{ $c['field'] }}: @if($c['old'] !== null)<span class="text-muted text-decoration-line-through">{{ $c['old'] }}</span> <span aria-hidden="true">&rarr;</span><span class="visually-hidden">changed to</span> @endif<span class="fw-semibold">{{ $c['new'] ?? 'removed' }}</span></li>@endforeach
                            </ul>
                        @endif
                    </li>
                @endforeach
            </ul>
        </div>
    </div>
</div>
@endsection
