@extends('layouts.app')

@section('title', 'Match PDFs to POs')

@section('back_url', route('po_tracking.index'))

@section('content')
@include('po-tracking._ui')
@php $ready = collect($rows)->flatMap(fn ($r) => $r['pos'])->where('extra', false)->count(); @endphp
<div class="container-fluid pt pt-form">
    <x-page-header icon="link-45deg" eyebrow="PO Tracking" title="Match PDFs to POs">
        <x-slot:actions><a href="{{ route('po_tracking.files.index') }}" class="btn btn-outline-secondary"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>PO PDFs</a></x-slot:actions>
    </x-page-header>
    <x-flash />

    <div class="pt-card pt-pad d-flex flex-wrap align-items-center gap-3">
        <span class="me-auto"><a href="{{ route('po_tracking.index', array_filter(['status' => 'nopdf', 'buyer_id' => $buyerId])) }}" class="fw-bold">{{ number_format($missing) }} POs</a> have no PDF. The PDFs below show the number of a PO that is already entered.</span>
        <form method="GET" class="pt-filter">
            <select name="buyer_id" class="form-select" aria-label="Buyer" onchange="this.form.submit()"><option value="">All buyers</option>@foreach($buyers as $b)<option value="{{ $b->id }}" @selected($buyerId === $b->id)>{{ $b->buyer_name }}</option>@endforeach</select>
        </form>
    </div>

    @if($rows === [])
        <div class="pt-card"><div class="pt-empty">
            <span class="pt-ico muted"><i class="bi bi-link-45deg" aria-hidden="true"></i></span>
            <strong>No PDF to match</strong>
            <a href="{{ route('po_tracking.files.index') }}" class="btn btn-primary btn-sm"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload PDFs</a>
        </div></div>
    @else
        <form method="POST" action="{{ route('po_tracking.files.match.save') }}" id="matchForm">
            @csrf
            @if($buyerId)<input type="hidden" name="buyer_id" value="{{ $buyerId }}">@endif
            <div class="pt-card">
                <div class="table-responsive">
                    <table class="table gx-table align-middle mb-0" style="min-width:0">
                        <thead><tr><th>PDF</th><th>PO</th><th>Found</th><th>PDF compared with the PO</th></tr></thead>
                        <tbody>
                        @foreach($rows as $row)
                            @foreach($row['pos'] as $m)
                                @php $id = 'm' . $row['file']->id . '-' . $m['po']->id; @endphp
                                <tr>
                                    @if($loop->first)
                                        <td rowspan="{{ count($row['pos']) }}" class="align-top"><div class="fw-semibold text-break">{{ $row['file']->original_name }}</div><div class="pt-sub mb-2">{{ $row['file']->buyer?->buyer_name }}</div>
                                            <a href="{{ route('po_tracking.files.open', ['file' => $row['file'], 'find' => $m['po']->po_no]) }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Open PDF</a></td>
                                    @endif
                                    <td class="text-nowrap"><div class="form-check mb-0"><input type="checkbox" class="form-check-input" name="pairs[]" value="{{ $row['file']->id }}-{{ $m['po']->id }}" id="{{ $id }}" @checked(! $m['extra'])><label class="form-check-label fw-bold" for="{{ $id }}">{{ $m['po']->po_no }}</label></div>
                                        <div class="pt-sub">{{ $m['po']->lines->first()?->style_no }}, {{ number_format($m['po']->totalQty()) }} pcs</div></td>
                                    <td>{{ $m['page'] ? 'Page ' . $m['page'] : 'File name' }}@if($m['extra'])<div><span class="pt-pill warning">Has another PDF. Revised?</span></div>@endif</td>
                                    <td>@if($m['differences'] !== null)@if($m['differences'])@include('po-tracking._differences', ['differences' => $m['differences']])@else<span class="pt-pill success">Same</span>@endif @else<span class="pt-sub">Not read. Check it yourself.</span>@endif</td>
                                </tr>
                            @endforeach
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="pt-save">
                <button class="btn btn-primary px-4" id="matchSave"><i class="bi bi-link-45deg me-1" aria-hidden="true"></i>Link <span id="matchCount">{{ $ready }}</span> ticked</button>
                <span class="pt-sub">Untick a wrong one. Linking does not change the PO details.@if($more) More PDFs come after you link these.@endif</span>
            </div>
        </form>
    @endif
</div>
@endsection

@section('scripts')
<script>
(() => {
    const form = document.getElementById('matchForm');
    if (!form) return;
    const count = () => {
        const n = form.querySelectorAll('[name="pairs[]"]:checked').length;
        document.getElementById('matchCount').textContent = n;
        document.getElementById('matchSave').disabled = n === 0;
    };
    form.addEventListener('change', count);
    count();
})();
</script>
@endsection
