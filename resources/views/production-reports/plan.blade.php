@extends('layouts.app')

@section('title', 'Line Plan')

@section('content')
<div class="container-fluid">
    <x-page-header icon="calendar3" eyebrow="Production" title="Line Plan" copy="Which style each sewing line is planned to run, and how many pieces, day by day." />
    <x-flash />
    @include('production-reports._nav')

    <form method="GET" class="d-flex align-items-end gap-3 mb-3">
        <x-month-picker :value="$month" :all="false" />
        <button class="btn btn-primary btn-sm"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
    </form>

    @if($canCreate)
    <div class="card mb-3"><div class="card-body">
        <h2 class="h6 mb-3">Add a plan row</h2>
        <form method="POST" action="{{ route('production_reports.plan.store') }}" class="row g-2 align-items-end">
            @csrf
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="pDate">Date</label><input id="pDate" type="date" name="plan_date" class="form-control form-control-sm" value="{{ old('plan_date') }}" required></div>
            <div class="col-6 col-md-1"><label class="form-label small mb-1" for="pLine">Line</label><input id="pLine" type="number" min="1" max="99" name="line_no" class="form-control form-control-sm" value="{{ old('line_no') }}" required></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pBuyer">Buyer</label><input id="pBuyer" name="buyer" class="form-control form-control-sm" value="{{ old('buyer') }}" maxlength="255"></div>
            <div class="col-6 col-md-3"><label class="form-label small mb-1" for="pStyle">Style</label><input id="pStyle" name="style" class="form-control form-control-sm" value="{{ old('style') }}" maxlength="255" required></div>
            <div class="col-6 col-md-2"><label class="form-label small mb-1" for="pQty">Plan qty</label><input id="pQty" type="number" min="0" name="plan_qty" class="form-control form-control-sm" value="{{ old('plan_qty') }}" required></div>
            <div class="col-6 col-md-1"><button class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Add</button></div>
        </form>
        @if($errors->any())<div class="text-danger small mt-2">{{ $errors->first() }}</div>@endif
    </div></div>
    @endif

    <div class="card"><div class="table-responsive"><table class="table table-sm table-hover align-middle mb-0">
        <thead><tr><th>Date</th><th>Line</th><th>Buyer</th><th>Style</th><th class="text-end">Plan qty</th><th>Source</th>@if($canCreate)<th>Action</th>@endif</tr></thead>
        <tbody>
        @forelse($rows as $r)
            <tr>
                <td>{{ $r->plan_date->format('d M Y') }}</td><td>Line {{ str_pad($r->line_no, 2, '0', STR_PAD_LEFT) }}</td>
                <td>{{ $r->buyer ?: '—' }}</td><td>{{ $r->style }}</td><td class="text-end">{{ number_format($r->plan_qty) }}</td>
                <td><span class="badge text-bg-{{ $r->source === 'upload' ? 'info' : 'secondary' }}">{{ $r->source === 'upload' ? 'Excel upload' : 'Entered' }}</span></td>
                @if($canCreate)
                <td>@if($r->source === 'entry')
                    <form method="POST" action="{{ route('production_reports.plan.destroy', $r) }}" onsubmit="return confirm('Remove this plan row?')">@csrf @method('DELETE')
                        <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button></form>
                @else<span class="text-muted small">Replace by upload</span>@endif</td>
                @endif
            </tr>
        @empty
            <tr><td colspan="7" class="text-center text-muted py-4">No plan rows for {{ $monthLabel }}.</td></tr>
        @endforelse
        </tbody></table></div></div>
</div>
@endsection
