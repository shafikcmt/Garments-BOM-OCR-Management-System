@extends('layouts.app')

@section('title', 'Back-to-Back Limit')

@section('content')
@php
    $money = fn ($n) => number_format((float) $n, 2);
    $raw = fn ($n) => $n === null ? '' : rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.');
    $pct = fn ($n) => $n === null ? '' : number_format($n * 100, 1) . '%';
    $dmy = fn ($d) => $d ? \Illuminate\Support\Carbon::parse($d)->format('d-M-Y') : '';
@endphp
<style>
    .b2b-table { font-size: 12.5px; white-space: nowrap; }
    .b2b-table thead th { background: #eef2f7; text-align: center; vertical-align: middle; white-space: normal; }
    .b2b-table td.num { text-align: right; }
    .b2b-table tfoot td { font-weight: 800; background: #f1f5f9; }
</style>
<div class="container-fluid">
    <x-breadcrumb :items="[['label' => 'Accounts', 'url' => route('account.dashboard')], ['label' => 'Back-to-Back Limit']]" />

    <x-page-header icon="bar-chart-steps" eyebrow="Accounts" title="Back-to-Back Limit Utilization"
                   copy="For each export SC/LC: how much of its back-to-back limit is approved for payment and how much is paid. Figures come from the Payment Tracker." />

    <x-flash />

    <div class="row g-3 mb-3">
        <div class="col-6 col-xl-3"><x-stat-card icon="file-earmark-text" tone="primary" label="SC/LC amount" :value="$money($totals['amount'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="shield-check" tone="primary" label="Eligible B2B" :value="$money($totals['eligible'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="check2-circle" tone="success" label="LC/TT done" :value="$money($totals['done'])" /></div>
        <div class="col-6 col-xl-3"><x-stat-card icon="cash-stack" tone="warning" label="Remaining" :value="$money($totals['remaining'])" /></div>
    </div>

    <x-card body-class="p-3">
        <div class="d-flex flex-wrap align-items-center gap-2 mb-3">
            <div class="btn-group btn-group-sm" role="group" aria-label="Season status">
                <a href="{{ route('account.b2b') }}" class="btn {{ $status === '' ? 'btn-primary' : 'btn-outline-primary' }}">All</a>
                <a href="{{ route('account.b2b', ['status' => 'running']) }}" class="btn {{ $status === 'running' ? 'btn-primary' : 'btn-outline-primary' }}">Running</a>
                <a href="{{ route('account.b2b', ['status' => 'closed']) }}" class="btn {{ $status === 'closed' ? 'btn-primary' : 'btn-outline-primary' }}">Closed</a>
            </div>
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#b2bTable" data-heads="1"><i class="bi bi-clipboard me-1" aria-hidden="true"></i>Copy with headings</button>
            <button type="button" class="btn btn-outline-primary btn-sm" data-copy-table="#b2bTable" data-heads="0"><i class="bi bi-clipboard-plus me-1" aria-hidden="true"></i>Copy rows only</button>
            <a href="{{ route('account.b2b.export', ['status' => $status]) }}" class="btn btn-outline-secondary btn-sm"><i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Download Excel</a>
            <a href="{{ route('account.contracts.index') }}" class="btn btn-outline-secondary btn-sm ms-auto"><i class="bi bi-journal-text me-1" aria-hidden="true"></i>{{ $canEdit ? 'Edit SC/LC list' : 'SC/LC list' }}</a>
            <span class="acc-copy-msg w-100" data-copy-msg role="status"></span>
        </div>

        <div class="table-responsive">
            <table class="table table-sm table-bordered align-middle mb-0 b2b-table" id="b2bTable">
                <thead>
                    <tr>
                        <th>SL</th><th>Export LC/SC Number</th><th>LC Date</th><th>Last Shipment Date</th><th>SC/LC Amount</th><th>Importer</th><th>Buyer</th><th>Season</th><th>BTB %</th>
                        <th>Eligible B2B</th><th>Approved for Payment</th><th>LC/TT Pending</th><th>LC/TT Done</th><th>Opened %</th><th>Remaining</th><th>Remain %</th><th>Status</th>
                        <th>Total B2B Approved %</th><th>Lien Bank</th><th>Season Status</th><th>Total Shipped Qty</th><th>Total Shipped Value</th>
                    </tr>
                </thead>
                <tbody>
                @forelse($lines as $i => $l)
                    <tr>
                        <td>{{ $i + 1 }}</td>
                        <td class="fw-semibold">{{ $l['sc_no'] }}</td>
                        <td>{{ $dmy($l['lc_date']) }}</td>
                        <td>{{ $dmy($l['last_shipment_date']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['amount']) }}">{{ $money($l['amount']) }}</td>
                        <td>{{ $l['importer'] }}</td>
                        <td>{{ $l['buyer'] }}</td>
                        <td>{{ $l['season'] }}</td>
                        <td class="num" data-copy="{{ $raw($l['btb_percent'] / 100) }}">{{ $raw($l['btb_percent']) }}%</td>
                        <td class="num" data-copy="{{ $raw($l['eligible']) }}">{{ $money($l['eligible']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['approved']) }}">{{ $money($l['approved']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['pending']) }}">{{ $money($l['pending']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['done']) }}">{{ $money($l['done']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['opened_pct']) }}">{{ $pct($l['opened_pct']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['remaining']) }}">{{ $money($l['remaining']) }}</td>
                        <td class="num" data-copy="{{ $raw($l['remain_pct']) }}">{{ $pct($l['remain_pct']) }}</td>
                        <td data-copy="{{ $l['status'] }}"><span class="badge {{ $l['status'] === 'Exceeded' ? 'text-bg-danger' : ($l['status'] === 'Full Utilized' ? 'text-bg-secondary' : 'text-bg-success') }}">{{ $l['status'] }}</span></td>
                        <td class="num" data-copy="{{ $raw($l['approved_pct']) }}">{{ $pct($l['approved_pct']) }}</td>
                        <td>{{ $l['lien_bank'] }}</td>
                        <td>{{ $l['season_status'] }}</td>
                        <td class="num" data-copy="{{ $raw($l['shipped_qty']) }}">{{ $l['shipped_qty'] !== null ? number_format($l['shipped_qty']) : '' }}</td>
                        <td class="num" data-copy="{{ $raw($l['shipped_value']) }}">{{ $l['shipped_value'] !== null ? $money($l['shipped_value']) : '' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="22" class="text-center text-muted py-5">No SC/LC in the list yet. Add them, or paste them from Excel, on the SC/LC list.</td></tr>
                @endforelse
                </tbody>
                @if(count($lines))
                    <tfoot>
                        <tr>
                            <td colspan="4" class="text-end">TOTAL</td>
                            <td class="num">{{ $money($totals['amount']) }}</td><td></td><td></td><td></td><td></td>
                            <td class="num">{{ $money($totals['eligible']) }}</td><td class="num">{{ $money($totals['approved']) }}</td><td class="num">{{ $money($totals['pending']) }}</td><td class="num">{{ $money($totals['done']) }}</td>
                            <td class="num">{{ $pct($totals['opened_pct']) }}</td><td class="num">{{ $money($totals['remaining']) }}</td><td class="num">{{ $pct($totals['remain_pct']) }}</td>
                            <td></td><td></td><td></td><td></td><td class="num">{{ number_format($totals['shipped_qty']) }}</td><td class="num">{{ $money($totals['shipped_value']) }}</td>
                        </tr>
                    </tfoot>
                @endif
            </table>
        </div>
        <div class="small text-muted mt-2">
            Eligible B2B = SC/LC amount x BTB %. <strong>Approved for Payment</strong> = PI value of every prepared payment request for that SC/LC. <strong>LC/TT Done</strong> = the part whose payment reference is recorded.
            Remaining = Eligible B2B - LC/TT Done.
        </div>
    </x-card>

    @if(count($unmatched))
        <x-card body-class="p-3" class="mt-3">
            <h6 class="fw-bold mb-1 text-warning"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>PI lines whose SC/LC is not in the list</h6>
            <div class="small text-muted mb-2">These are prepared payment requests that carry an SC/LC number (or none) that is not in the SC/LC list above, so they are not counted in any limit. Add the SC/LC to the list.</div>
            <div class="table-responsive">
                <table class="table gx-table table-sm mb-0" style="min-width:0">
                    <thead><tr><th>SC/LC No.</th><th class="text-end">PI lines</th><th class="text-end">Approved for payment</th><th class="text-end">Done</th></tr></thead>
                    <tbody>@foreach($unmatched as $u)<tr><td>{{ $u['sc_no'] }}</td><td class="text-end">{{ $u['lines'] }}</td><td class="text-end">{{ $money($u['approved']) }}</td><td class="text-end">{{ $money($u['done']) }}</td></tr>@endforeach</tbody>
                </table>
            </div>
        </x-card>
    @endif
</div>
@include('account._copy-tools')
@endsection
