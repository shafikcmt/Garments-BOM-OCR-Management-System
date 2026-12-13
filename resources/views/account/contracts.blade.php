@extends('layouts.app')

@section('title', 'SC/LC List')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $dmy = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
    $e = $editing;
@endphp
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Accounts', 'url' => route('account.dashboard')], ['label' => 'Back-to-Back Limit', 'url' => route('account.b2b')], ['label' => 'SC/LC list']]" />

    <x-page-header icon="journal-text" eyebrow="Accounts" title="Export SC/LC list"
                   copy="The export sales contracts / LCs the back-to-back limit is worked out on. A PI line is matched to its SC/LC by the SC/LC number." />

    <x-flash />
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    @if($canEdit)
        <div class="row g-3 mb-3">
            <div class="col-12 col-xl-7">
                <x-card body-class="p-3">
                    <h6 class="fw-bold mb-3">{{ $e ? 'Edit ' . $e->sc_no : 'Add an SC/LC' }}</h6>
                    <form method="POST" action="{{ route('account.contracts.save') }}" class="row g-2">
                        @csrf
                        <input type="hidden" name="id" value="{{ $e?->id }}">
                        <div class="col-12 col-md-6"><label class="form-label small mb-1" for="c_sc">SC/LC number</label><input id="c_sc" type="text" name="sc_no" value="{{ old('sc_no', $e?->sc_no) }}" class="form-control form-control-sm" required maxlength="120"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_amt">SC/LC amount</label><input id="c_amt" type="number" step="any" min="0" name="amount" value="{{ old('amount', $e?->amount) }}" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_btb">BTB %</label><input id="c_btb" type="number" step="any" min="0" max="100" name="btb_percent" value="{{ old('btb_percent', $e?->btb_percent ?? 55) }}" class="form-control form-control-sm" required></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_lcd">LC date</label><input id="c_lcd" type="date" name="lc_date" value="{{ old('lc_date', $e?->lc_date?->format('Y-m-d')) }}" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_lsd">Last shipment date</label><input id="c_lsd" type="date" name="last_shipment_date" value="{{ old('last_shipment_date', $e?->last_shipment_date?->format('Y-m-d')) }}" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_imp">Importer</label><input id="c_imp" type="text" name="importer" value="{{ old('importer', $e?->importer) }}" class="form-control form-control-sm" maxlength="120"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_buy">Buyer</label><input id="c_buy" type="text" name="buyer_name" value="{{ old('buyer_name', $e?->buyer_name) }}" class="form-control form-control-sm" maxlength="120"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_sea">Season</label><input id="c_sea" type="text" name="season_name" value="{{ old('season_name', $e?->season_name) }}" class="form-control form-control-sm" maxlength="60"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_bank">Lien bank</label><input id="c_bank" type="text" name="lien_bank" value="{{ old('lien_bank', $e?->lien_bank) }}" class="form-control form-control-sm" maxlength="80"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_st">Season status</label><select id="c_st" name="status" class="form-select form-select-sm"><option value="running" @selected(old('status', $e?->status ?? 'running') === 'running')>Running</option><option value="closed" @selected(old('status', $e?->status) === 'closed')>Closed</option></select></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_sq">Total shipped qty</label><input id="c_sq" type="number" step="any" min="0" name="shipped_qty" value="{{ old('shipped_qty', $e?->shipped_qty) }}" class="form-control form-control-sm"></div>
                        <div class="col-6 col-md-3"><label class="form-label small mb-1" for="c_sv">Total shipped value</label><input id="c_sv" type="number" step="any" min="0" name="shipped_value" value="{{ old('shipped_value', $e?->shipped_value) }}" class="form-control form-control-sm"></div>
                        <div class="col-12 d-flex gap-2 mt-2">
                            <button class="btn btn-primary btn-sm"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Save</button>
                            @if($e)<a href="{{ route('account.contracts.index') }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</a>@endif
                        </div>
                    </form>
                </x-card>
            </div>
            <div class="col-12 col-xl-5">
                <x-card body-class="p-3">
                    <h6 class="fw-bold mb-1">Paste from Excel</h6>
                    <div class="small text-muted mb-2">Copy the rows in Excel and paste them here. Column order:
                        <strong>SC/LC No, LC Date, Last Shipment Date, SC/LC Amount, Importer, Buyer, Season, BTB %</strong>, then (optional) <strong>Lien Bank, Season Status, Total Shipped Qty, Total Shipped Value</strong>.
                        A heading row is skipped; an SC/LC already in the list is updated.</div>
                    <form method="POST" action="{{ route('account.contracts.import') }}">
                        @csrf
                        <textarea name="pasted" rows="7" class="form-control form-control-sm" style="font-family:monospace;white-space:pre;" placeholder="Paste here (Ctrl+V)" required></textarea>
                        <button class="btn btn-success btn-sm mt-2"><i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i>Import pasted rows</button>
                    </form>
                </x-card>
            </div>
        </div>
    @endif

    <x-card body-class="p-3">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#scTable" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy with headings</button>
            <a href="{{ route('account.b2b') }}" class="btn btn-outline-secondary btn-sm ms-auto"><i class="bi bi-bar-chart-steps me-1" aria-hidden="true"></i>Back-to-Back Limit</a>
            <span class="acc-copy-msg w-100" data-copy-msg role="status"></span>
        </div>
        <div class="table-responsive">
            <table class="table gx-table table-sm align-middle mb-0" id="scTable" style="min-width:0">
                <thead><tr><th>SC/LC No.</th><th>LC Date</th><th>Last Shipment</th><th class="text-end">Amount</th><th>Importer</th><th>Buyer</th><th>Season</th><th class="text-end">BTB %</th><th>Lien Bank</th><th>Status</th>@if($canEdit)<th></th>@endif</tr></thead>
                <tbody>
                @forelse($contracts as $c)
                    <tr>
                        <td class="fw-semibold">{{ $c->sc_no }}</td><td>{{ $dmy($c->lc_date) }}</td><td>{{ $dmy($c->last_shipment_date) }}</td>
                        <td class="text-end" data-copy="{{ (float) $c->amount }}">{{ $money($c->amount) }}</td><td>{{ $c->importer }}</td><td>{{ $c->buyer_name }}</td><td>{{ $c->season_name }}</td>
                        <td class="text-end" data-copy="{{ (float) $c->btb_percent / 100 }}">{{ rtrim(rtrim(number_format((float) $c->btb_percent, 2), '0'), '.') }}%</td><td>{{ $c->lien_bank }}</td><td>{{ ucfirst($c->status) }}</td>
                        @if($canEdit)
                            <td class="text-end text-nowrap">
                                <a href="{{ route('account.contracts.index', ['edit' => $c->id]) }}" class="btn btn-outline-primary btn-sm"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</a>
                                <form method="POST" action="{{ route('account.contracts.destroy', $c) }}" class="d-inline" onsubmit="return confirm('Remove {{ $c->sc_no }} from the list? Payment requests are not changed.');">@csrf @method('DELETE')
                                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                                </form>
                            </td>
                        @endif
                    </tr>
                @empty
                    <tr><td colspan="{{ $canEdit ? 11 : 10 }}" class="text-center text-muted py-4">No SC/LC yet.</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </x-card>
</div>
@include('account._copy-tools')
@endsection
