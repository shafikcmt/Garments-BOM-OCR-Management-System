@extends('layouts.app')

@section('title', 'Upload old Excel')

@section('back_url', route('po_tracking.index'))

@section('content')
@include('po-tracking._ui')
@php $rowsText = fn (array $rows) => (count($rows) === 1 ? 'Row ' : 'Rows ') . implode(', ', array_slice($rows, 0, 8)) . (count($rows) > 8 ? ' and ' . (count($rows) - 8) . ' more' : ''); @endphp
<div class="container-fluid pt pt-form">
    <x-page-header icon="file-earmark-arrow-up" eyebrow="PO Tracking" title="Upload old Excel">
        <x-slot:actions><a href="{{ route('po_tracking.index') }}" class="btn btn-outline-secondary"><i class="bi bi-list-check me-1" aria-hidden="true"></i>Buyer POs</a></x-slot:actions>
    </x-page-header>
    <x-flash />

    @if($data === null)
        <div class="pt-card pt-pad">
            <form method="POST" action="{{ route('po_tracking.import.upload') }}" enctype="multipart/form-data" class="pt-upload" style="grid-template-columns:minmax(0,1fr) auto" id="xlUpload">
                @csrf
                <label class="pt-drop" id="xlDrop"><i class="bi bi-file-earmark-excel" aria-hidden="true"></i><span id="xlChosen">Choose the Excel file</span>
                    <input type="file" name="file" id="xlFile" accept=".xlsx,.xlsm,.xls" required></label>
                <button class="btn btn-primary px-4" id="xlButton"><i class="bi bi-search me-2" aria-hidden="true"></i>Read and check</button>
            </form>
            <p class="pt-sub mb-0 mt-2">The sheet needs the headings Buyer, Style, PO Number and Total Qty. You see what was read before anything is added.</p>
        </div>

        @if($batches->isNotEmpty())
            <div class="pt-card">
                <h2 class="pt-h">Earlier uploads</h2>
                <div class="table-responsive">
                    <table class="table gx-table align-middle mb-0" style="min-width:0">
                        <thead><tr><th>Added</th><th>By</th><th class="text-end">POs</th><th></th></tr></thead>
                        <tbody>
                        @foreach($batches as $b)
                            <tr>
                                <td>{{ \Illuminate\Support\Carbon::parse($b->imported_at)->local()->dmyTime() }}</td>
                                <td>{{ $b->creator?->name ?? 'a deleted user' }}</td>
                                <td class="text-end">{{ number_format($b->pos) }}</td>
                                <td><div class="pt-acts"><form method="POST" action="{{ route('po_tracking.import.undo', $b->import_batch) }}" data-confirm-message="Delete the POs of this upload? POs changed since then are kept.">@csrf @method('DELETE')<button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete these POs</button></form></div></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @endif
    @else
        @php
            $add = collect($plan['add']);
            $qty = $add->sum(fn ($po) => array_sum(array_column($po['lines'], 'qty')));
            $bad = count($plan['problems']) + count($data['skipped']);
        @endphp
        <div class="pt-tiles">
            @foreach([
                ['plus-circle', 'success', 'POs to add', $add->count(), number_format($qty) . ' pcs'],
                ['check2-circle', 'muted', 'Already entered', count($plan['entered']), 'not changed'],
                ['exclamation-triangle', $bad ? 'danger' : 'success', 'Not added: problems', $bad, ''],
                ['people', $plan['unmatched'] ? 'warning' : 'success', 'Buyer not chosen', $plan['unmatched'], 'POs'],
            ] as [$icon, $tone, $label, $n, $small])
                <div class="pt-tile"><span class="pt-ico {{ $tone }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>
                    <span><span class="l d-block">{{ $label }}</span><span class="n d-block">{{ number_format($n) }} <small>{{ $small }}</small></span></span></div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('po_tracking.import.save') }}" id="xlSave">
            @csrf
            <input type="hidden" name="batch" value="{{ $data['batch'] }}">
            <div class="pt-card">
                <h2 class="pt-h">1. Choose the buyers <span class="pt-sub end text-break">{{ $data['name'] }}, sheet '{{ $data['sheet'] }}'</span></h2>
                <div class="table-responsive">
                    <table class="table gx-table align-middle mb-0" style="min-width:0">
                        <thead><tr><th>Buyer in Excel</th><th class="text-end">POs</th><th>Buyer in the system</th><th>Currency of the prices</th></tr></thead>
                        <tbody>
                        @foreach($data['buyers'] as $i => $b)
                            <tr>
                                <td class="fw-semibold">{{ $b['name'] }}</td>
                                <td class="text-end">{{ number_format($perBuyer[$b['key']] ?? 0) }}</td>
                                <td><select name="buyer[{{ $i }}]" class="form-select form-select-sm" data-check aria-label="Buyer in the system for {{ $b['name'] }}"><option value="">Choose the buyer, or leave out</option>@foreach($buyers as $s)<option value="{{ $s->id }}" @selected(($chosen[$b['key']] ?? null) === $s->id)>{{ $s->buyer_name }}</option>@endforeach</select></td>
                                <td><select name="currency[{{ $i }}]" class="form-select form-select-sm" style="max-width:110px" aria-label="Currency for {{ $b['name'] }}">@foreach(\App\Http\Controllers\PoTracking\ExportPoImportController::CURRENCIES as $c)<option @selected($currencies[$b['key']] === $c)>{{ $c }}</option>@endforeach</select></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            </div>

            @if($bad)
                <div class="pt-card">
                    <h2 class="pt-h">2. Not added: correct these in Excel <span class="pt-sub end">Then upload the file again. POs already added are skipped.</span></h2>
                    <div class="table-responsive" style="max-height:340px">
                        <table class="table gx-table align-middle mb-0" style="min-width:0">
                            <thead><tr><th>PO</th><th>Excel row</th><th>Problem</th></tr></thead>
                            <tbody>
                            @foreach($plan['problems'] as $po)@foreach($po['problems'] as $p)
                                <tr><td class="fw-semibold">{{ $po['po_no'] }}</td><td>{{ $rowsText($p['rows']) }}</td><td>{{ $p['text'] }}@if(count($po['rows']) > count($p['rows'])) <span class="pt-sub">The whole PO ({{ count($po['rows']) }} rows) waits.</span>@endif</td></tr>
                            @endforeach @endforeach
                            @foreach($data['skipped'] as $p)
                                <tr><td class="fw-semibold">{{ $p['po_no'] ?? '-' }}</td><td>{{ $rowsText($p['rows']) }}</td><td>{{ $p['text'] }}</td></tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if($notes->isNotEmpty())
                <div class="pt-card">
                    <h2 class="pt-h">{{ $bad ? 3 : 2 }}. Added, but look at these <span class="pt-pill warning">{{ number_format($notes->count()) }} POs</span></h2>
                    <div class="table-responsive" style="max-height:340px">
                        <table class="table gx-table align-middle mb-0" style="min-width:0">
                            <thead><tr><th>PO</th><th>Excel row</th><th>What to look at</th></tr></thead>
                            <tbody>
                            @foreach($notes as $po)@foreach($po['notes'] as $p)
                                <tr><td class="fw-semibold">{{ $po['po_no'] }}</td><td>{{ $rowsText($p['rows']) }}</td><td>{{ $p['text'] }}</td></tr>
                            @endforeach @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            @if($preview->isNotEmpty())
                <div class="pt-card">
                    <h2 class="pt-h">How the POs will look <span class="pt-sub end">{{ $add->count() > 10 ? 'The 10 with the latest IHOD' : '' }}</span></h2>
                    <div class="table-responsive">
                        <table class="table gx-table align-middle mb-0" style="min-width:0">
                            <thead><tr><th>PO</th><th>Buyer</th><th>Season</th><th>Style</th><th class="text-end">Lines</th><th class="text-end">Qty</th><th>IHOD</th><th>Status</th></tr></thead>
                            <tbody>
                            @foreach($preview as $po)
                                @php $ihod = $import->firstIhod($po); @endphp
                                <tr>
                                    <td class="fw-semibold">{{ $po['po_no'] }}</td><td>{{ $buyers->firstWhere('id', $po['buyer_id'])?->buyer_name }}</td><td>{{ $po['season'] }}</td>
                                    <td class="text-break">{{ collect($po['lines'])->pluck('style_no')->unique()->take(3)->implode(', ') }}</td>
                                    <td class="text-end">{{ count($po['lines']) }}</td><td class="text-end">{{ number_format(array_sum(array_column($po['lines'], 'qty'))) }}</td>
                                    <td>{{ $ihod ? \Illuminate\Support\Carbon::parse($ihod)->dmy() : '-' }}</td>
                                    <td><span class="pt-pill {{ \App\Models\ExportPo::TONES[$po['status']] ?? '' }}">{{ \App\Models\ExportPo::STATUSES[$po['status']] }}</span></td>
                                </tr>
                            @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <div class="pt-save">
                <button class="btn btn-primary px-4" id="xlAdd" @disabled($add->isEmpty())><i class="bi bi-check2 me-1" aria-hidden="true"></i>Add {{ number_format($add->count()) }} {{ $add->count() === 1 ? 'PO' : 'POs' }}</button>
                <button class="btn btn-light border" form="xlCancel"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel upload</button>
                <span class="pt-sub">Nothing is added before you press the blue button.</span>
            </div>
        </form>
        <form method="POST" action="{{ route('po_tracking.import.cancel') }}" id="xlCancel">@csrf @method('DELETE')</form>
    @endif
</div>
@endsection

@section('scripts')
<script>
(() => {
    const $ = (id) => document.getElementById(id);
    const wait = (button, text) => { button.disabled = true; button.textContent = text; };

    if ($('xlUpload')) {
        const chosen = () => {
            const file = $('xlFile').files[0];
            $('xlChosen').textContent = file ? file.name : 'Drop the Excel file here, or click to choose';
            $('xlDrop').classList.toggle('has', !!file);
        };
        $('xlFile').addEventListener('change', chosen);
        ['dragover', 'dragleave', 'drop'].forEach((name) => $('xlDrop').addEventListener(name, (event) => {
            event.preventDefault();
            $('xlDrop').classList.toggle('over', name === 'dragover');
            if (name !== 'drop' || !event.dataTransfer.files.length) return;
            $('xlFile').files = event.dataTransfer.files;
            chosen();
        }));
        chosen();
        $('xlUpload').addEventListener('submit', () => wait($('xlButton'), 'Reading...'));
    }

    if ($('xlSave')) {
        // Another buyer changes what is new and what is already entered: work it out again.
        document.querySelectorAll('[data-check]').forEach((select) => select.addEventListener('change', () => {
            const url = new URL(@json(route('po_tracking.import.index')));
            new FormData($('xlSave')).forEach((value, key) => { if (/^(buyer|currency)\[/.test(key)) url.searchParams.set(key, value); });
            $('xlAdd').disabled = true;
            window.location = url;
        }));
        $('xlSave').addEventListener('submit', () => wait($('xlAdd'), 'Adding...'));
    }
})();
</script>
@endsection
