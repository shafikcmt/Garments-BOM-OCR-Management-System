@extends('layouts.app')

@section('title', 'Daily Entry')

@section('content')
<div class="container-fluid">
    <x-page-header icon="pencil-square" eyebrow="Production" title="Daily Entry" copy="Enter each line's output for the day. Lines come from the Line Plan. Leave Output blank if not ready; type 0 if the line made nothing." />
    <x-flash />
    @include('production-reports._nav')

    <form method="GET" class="d-flex align-items-end gap-2 mb-3">
        <div><label class="form-label small mb-1" for="eDate">Date</label><input id="eDate" type="date" name="date" value="{{ $date }}" class="form-control form-control-sm"></div>
        <button class="btn btn-outline-secondary btn-sm"><i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Load day</button>
        @if($approved)<span class="badge text-bg-success ms-2">{{ $approved }} approved</span>@endif
        @if($submitted)<span class="badge text-bg-warning ms-1">{{ $submitted }} waiting for approval</span>@endif
    </form>

    @error('rows')<div class="alert alert-danger py-2">{{ $message }}</div>@enderror

    <form method="POST" action="{{ route('production_reports.entry.store') }}">
        @csrf
        <input type="hidden" name="report_date" value="{{ $date }}">
        <div class="card"><div class="table-responsive"><table class="table table-sm align-middle mb-0">
            <thead><tr><th>Line</th><th>Buyer</th><th>Style</th><th style="width:100px">Plan</th><th style="width:90px">Operators</th><th style="width:80px">Hours</th><th style="width:80px">SMV</th><th style="width:110px">Output</th><th>Remarks</th><th>Status</th></tr></thead>
            <tbody>
            @forelse($rows as $i => $r)
                @php $locked = ! $canCreate || $r['status'] === 'approved'; @endphp
                <tr>
                    <td><input type="hidden" name="rows[{{ $i }}][line_no]" value="{{ $r['line_no'] }}">Line {{ str_pad($r['line_no'], 2, '0', STR_PAD_LEFT) }}</td>
                    <td><input type="hidden" name="rows[{{ $i }}][buyer]" value="{{ $r['buyer'] }}">{{ $r['buyer'] ?: '—' }}</td>
                    <td><input type="hidden" name="rows[{{ $i }}][style]" value="{{ $r['style'] }}">{{ $r['style'] }}</td>
                    <td><input type="number" min="0" name="rows[{{ $i }}][plan_qty]" value="{{ $r['plan_qty'] }}" class="form-control form-control-sm" @disabled($locked) aria-label="Plan for line {{ $r['line_no'] }}"></td>
                    <td><input type="number" min="0" name="rows[{{ $i }}][operators]" value="{{ $r['operators'] }}" class="form-control form-control-sm" @disabled($locked) aria-label="Operators for line {{ $r['line_no'] }}"></td>
                    <td><input type="number" step="0.1" min="0" name="rows[{{ $i }}][work_hours]" value="{{ $r['work_hours'] }}" class="form-control form-control-sm" @disabled($locked) aria-label="Work hours for line {{ $r['line_no'] }}"></td>
                    <td><input type="number" step="0.01" min="0" name="rows[{{ $i }}][smv]" value="{{ $r['smv'] }}" class="form-control form-control-sm" @disabled($locked) aria-label="SMV for line {{ $r['line_no'] }}"></td>
                    <td><input type="number" min="0" name="rows[{{ $i }}][output_qty]" value="{{ $r['output_qty'] }}" class="form-control form-control-sm fw-semibold" @disabled($locked) aria-label="Output for line {{ $r['line_no'] }}"></td>
                    <td><input name="rows[{{ $i }}][remarks]" value="{{ $r['remarks'] }}" maxlength="255" class="form-control form-control-sm" @disabled($locked) aria-label="Remarks for line {{ $r['line_no'] }}"></td>
                    <td>@if($r['status'])<span class="badge text-bg-{{ ['draft' => 'secondary', 'submitted' => 'warning', 'approved' => 'success'][$r['status']] }}">{{ ucfirst($r['status']) }}</span>@else<span class="text-muted small">Not entered</span>@endif</td>
                </tr>
            @empty
                <tr><td colspan="10" class="text-center text-muted py-4">No lines are planned for this day. Add them in Line Plan, or upload the Line Plan Excel.</td></tr>
            @endforelse
            </tbody></table></div></div>

        @if($canCreate && count($rows))
            <div class="d-flex gap-2 mt-3">
                <button name="action" value="save" class="btn btn-outline-secondary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save draft</button>
                <button name="action" value="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i>Submit for approval</button>
            </div>
        @endif
    </form>

    @if($canApprove && $submitted)
        <form method="POST" action="{{ route('production_reports.entry.approve') }}" class="mt-3">@csrf
            <input type="hidden" name="report_date" value="{{ $date }}">
            <button class="btn btn-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Approve {{ $submitted }} submitted line(s)</button>
        </form>
    @endif
</div>
@endsection
