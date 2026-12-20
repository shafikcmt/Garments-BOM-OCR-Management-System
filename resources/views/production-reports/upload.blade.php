@extends('layouts.app')

@section('title', 'Upload Production Excel')

@section('content')
<div class="container-fluid">
    <x-page-header icon="upload" eyebrow="Production" title="Upload Excel" copy="Bring in your existing Excel report. You will see a preview before anything is saved." />
    <x-flash />
    @include('production-reports._nav')

    @if($pending && $preview)
        <div class="card mb-3"><div class="card-body">
            <h2 class="h6 mb-1">Check before importing</h2>
            <p class="small text-muted mb-3">{{ $pending->typeLabel() }} · {{ $pending->original_name }} · {{ $preview['total'] }} row(s) · {{ $preview['from'] ?? '—' }} to {{ $preview['to'] ?? '—' }}</p>
            <div class="mb-3">            <div class="d-flex gap-2">
                <form method="POST" action="{{ route('production_reports.upload.confirm', $pending) }}">@csrf<button class="btn btn-primary"><i class="bi bi-check2 me-1" aria-hidden="true"></i>Import {{ $preview['total'] }} rows</button></form>
                <form method="POST" action="{{ route('production_reports.upload.cancel', $pending) }}">@csrf<button class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Cancel</button></form>
            </div></div>
            @if(($preview['buildup_days'] ?? 0) > 0)
                <p class="small text-success mb-3"><i class="bi bi-check-circle me-1" aria-hidden="true"></i>Also found Cutting, Sewing and Finishing totals for {{ $preview['buildup_days'] }} day(s) (Build up sheet). They will be imported too.</p>
            @endif
            @if(count($preview['warnings']))
                <details class="alert alert-warning py-2 small mb-3">
                    <summary>{{ count($preview['warnings']) }} note(s) about rows that were adjusted or left out. Click to read.</summary>
                    <ul class="mb-0 mt-2 ps-3">@foreach($preview['warnings'] as $w)<li>{{ $w }}</li>@endforeach</ul>
                </details>
            @endif
            <div class="table-responsive"><table class="table table-sm mb-3">
                <thead><tr>@foreach(array_keys($preview['rows'][0] ?? []) as $h)<th>{{ str_replace('_', ' ', ucfirst($h)) }}</th>@endforeach</tr></thead>
                <tbody>@foreach($preview['rows'] as $row)<tr>@foreach($row as $v)<td>{{ is_array($v) ? implode(", ", array_map(fn ($n, $c) => "$n $c", array_keys($v), $v)) : $v }}</td>@endforeach</tr>@endforeach</tbody>
            </table></div>
            <p class="small text-muted">Showing the first {{ count($preview['rows']) }} rows. Rows for the same date, line and style are replaced; nothing else is deleted.</p>
        </div></div>
    @else
        <div class="card mb-3"><div class="card-body">
            <form method="POST" action="{{ route('production_reports.upload.store') }}" enctype="multipart/form-data" class="row g-3 align-items-start">
                @csrf
                <div class="col-md-3"><label class="form-label small mb-1" for="uType">Report</label>
                    <select id="uType" name="type" class="form-select form-select-sm">@foreach($types as $k => $label)<option value="{{ $k }}" @selected(old('type', $selectedType) === $k)>{{ $label }}</option>@endforeach</select></div>
                <div class="col-md-6"><label class="form-label small mb-1" for="uFile">Excel file (.xlsx)</label><input id="uFile" type="file" name="file" accept=".xlsx,.xlsm" class="form-control form-control-sm" required data-limit="{{ $limitBytes }}"><div id="uFileMsg" class="small text-danger mt-1" role="alert"></div><div class="form-text">Largest file this server accepts: {{ $limitMb }} MB.</div></div>
                <div class="col-md-3 pt-md-4 mt-md-1"><button class="btn btn-primary btn-sm"><i class="bi bi-eye me-1" aria-hidden="true"></i>Upload and preview</button></div>
                @error('file')<div class="col-12 text-danger small">{{ $message }}</div>@enderror
            </form>
        </div></div>
    @endif

    <div class="card"><div class="card-body">
        <h2 class="h6 mb-2">Recent uploads</h2>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>When</th><th>Report</th><th>File</th><th class="text-end">Rows</th><th>Status</th><th>By</th></tr></thead>
            <tbody>@forelse($recent as $u)
                <tr><td>{{ $u->created_at->format('d M Y H:i') }}</td><td>{{ $u->typeLabel() }}</td><td>{{ $u->original_name }}</td><td class="text-end">{{ $u->row_count }}</td>
                    <td><span class="badge text-bg-{{ ['imported' => 'success', 'pending' => 'warning', 'cancelled' => 'secondary'][$u->status] ?? 'secondary' }}">{{ ucfirst($u->status) }}</span></td><td>{{ $u->uploader?->name ?? '—' }}</td></tr>
            @empty<tr><td colspan="6" class="text-center text-muted py-3">No uploads yet.</td></tr>@endforelse
            </tbody></table></div>
    </div></div>
</div>
@endsection

@section('scripts')
<script>
    document.getElementById('uFile')?.addEventListener('change', function () {
        var f = this.files[0], msg = document.getElementById('uFileMsg');
        if (f && f.size > Number(this.dataset.limit)) {
            msg.textContent = 'This file is ' + (f.size / 1048576).toFixed(1) + ' MB, but the server accepts only ' + (this.dataset.limit / 1048576).toFixed(1) + ' MB. Ask IT to raise upload_max_filesize and post_max_size, or remove old sheets from the workbook.';
            this.value = '';
        } else { msg.textContent = ''; }
    });
</script>
@endsection
