@extends('layouts.app')

@section('title', 'PO ' . $po->po_no)

@section('content')
@php $sizes = $po->sizeNames(); @endphp
<div class="container-fluid">
    <x-page-header icon="file-earmark-text" eyebrow="PO Tracking" title="PO {{ $po->po_no }}" copy="{{ $po->buyer?->buyer_name }}">
        <x-slot:actions>
            <a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary"><i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Buyer POs</a>
            @can('po_tracking.delete')
                <form method="POST" action="{{ route('po_tracking.destroy', $po) }}" onsubmit="return confirm('Delete this PO and its change history?')">@csrf @method('DELETE')<button class="btn btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>
            @endcan
            @can('po_tracking.edit')<a href="{{ route('po_tracking.edit', $po) }}" class="btn btn-primary"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit</a>@endcan
        </x-slot:actions>
    </x-page-header>
    <x-flash />

    <x-card class="mb-3" body-class="p-3">
        <dl class="row mb-0 g-2">
            @foreach([
                'Status' => $po->statusLabel() . ($po->isLate() ? ' (IHOD passed)' : ''), 'Season' => $po->season, 'Contract no' => $po->contract_no,
                'PO date' => $po->po_date?->dmy(), 'Buyer version' => $po->buyer_version, 'Total qty' => number_format($po->totalQty()),
                'Total value' => $po->currency . ' ' . number_format($po->totalValue(), 2), 'Remarks' => $po->remarks,
            ] as $label => $value)
                <div class="col-6 col-md-3"><dt class="small text-muted fw-normal">{{ $label }}</dt><dd class="mb-0 fw-semibold">{{ $value ?: '—' }}</dd></div>
            @endforeach
        </dl>
    </x-card>

    <x-card class="mb-3" body-class="p-0" title="Lines">
        <div class="table-responsive">
            <table class="table gx-table table-sm align-middle mb-0" style="min-width:0">
                <thead><tr><th>Item</th><th>Style</th><th>Colour</th><th>Destination</th><th>Ship mode</th><th>IHOD</th>@foreach($sizes as $s)<th class="text-end">{{ $s }}</th>@endforeach<th class="text-end">Qty</th><th class="text-end">Price</th><th class="text-end">Value</th></tr></thead>
                <tbody>
                @foreach($po->lines as $l)
                    <tr>
                        <td>{{ $l->item_no ?: '—' }}</td><td>{{ $l->style_no }}@if($l->style_name)<div class="small text-muted">{{ $l->style_name }}</div>@endif</td>
                        <td>{{ $l->color ?: '—' }}</td><td>{{ $l->destination ?: '—' }}</td><td>{{ $l->shipModeLabel() ?: '—' }}</td><td class="text-nowrap">{{ $l->ihod?->dmy() ?? '—' }}</td>
                        @foreach($sizes as $s)<td class="text-end">{{ ($q = $l->sizeQty((string) $s)) === null ? '' : number_format($q) }}</td>@endforeach
                        <td class="text-end fw-semibold">{{ number_format($l->qty) }}</td>
                        <td class="text-end">{{ $l->unit_price === null ? '—' : preg_replace('/(\.\d\d\d*?)0+$/', '$1', number_format((float) $l->unit_price, 4)) }}</td>
                        <td class="text-end">{{ $l->unit_price === null ? '—' : number_format($l->qty * (float) $l->unit_price, 2) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </x-card>

    <div class="row g-3">
        <div class="col-12 col-lg-5">
            <x-card class="h-100" body-class="p-3" title="PDFs">
                @forelse($po->files as $f)
                    <div class="d-flex flex-wrap align-items-center gap-2 py-1">
                        <span class="me-auto text-break">{{ $f->original_name }}<span class="d-block small text-muted">{{ $f->created_at->local()->dmy() }} {{ $f->uploader?->name }}@if($loop->first && ! $loop->last), newest @endif</span></span>
                        <a href="{{ route('po_tracking.files.open', ['file' => $f, 'find' => $po->po_no]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a>
                    </div>
                @empty
                    <p class="text-muted mb-0">No PDF on this PO.</p>
                @endforelse
            </x-card>
        </div>
        <div class="col-12 col-lg-7">
            <x-card class="h-100" body-class="p-3" title="Change history">
                @foreach($po->logs as $log)
                    <div class="{{ $loop->last ? '' : 'border-bottom mb-2 pb-2' }}">
                        <div class="small"><span class="fw-semibold">{{ \App\Models\ExportPoLog::ACTIONS[$log->action] ?? $log->action }}</span> by {{ $log->user?->name ?? 'a deleted user' }}, {{ $log->created_at->local()->dmyTime() }}@if($log->reason). Reason: {{ $log->reason }}@endif</div>
                        @if($log->changes)
                            <ul class="small mb-0 ps-3">
                                @foreach($log->changes as $c)<li>{{ $c['field'] }}: @if($c['old'] !== null)<span class="text-muted text-decoration-line-through">{{ $c['old'] }}</span> <span aria-hidden="true">&rarr;</span><span class="visually-hidden">changed to</span> @endif<span class="fw-semibold">{{ $c['new'] ?? 'removed' }}</span></li>@endforeach
                            </ul>
                        @endif
                    </div>
                @endforeach
            </x-card>
        </div>
    </div>
</div>
@endsection
