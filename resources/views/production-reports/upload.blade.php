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
            <p class="small text-muted">Showing the first {{ count($preview['rows']) }} rows. {{ ['shipment' => 'This file replaces the shipment plan uploaded before for the same month. Rows added by hand stay.', 'machine' => 'This file replaces the Machine Efficiency rows of every date it contains. Other dates stay.'][$pending->type] ?? 'Rows for the same date, line and style are replaced; nothing else is deleted.' }}</p>
        </div></div>
    @else
        <div class="card mb-3"><div class="card-body">
            <form method="POST" action="{{ route('production_reports.upload.store') }}" enctype="multipart/form-data" class="gx-upload-row" id="uForm">
                @csrf
                <div>
                    <label class="form-label" for="uType">Report</label>
                    <select id="uType" name="type" class="form-select">@foreach($types as $k => $label)<option value="{{ $k }}" @selected(old('type', $selectedType) === $k)>{{ $label }}</option>@endforeach</select>
                </div>
                <div>
                    <label class="form-label" for="uFile">Excel file</label>
                    {{-- The real input lies invisibly over the box, so a click opens the picker and a dropped file lands on it. --}}
                    <div class="gx-dropzone" id="uDrop">
                        <input type="file" name="file" id="uFile" accept=".xlsx,.xlsm" required aria-describedby="uFileMsg" data-limit="{{ $limitBytes }}">
                        <i class="bi bi-cloud-arrow-up" id="uIcon" aria-hidden="true"></i>
                        <span class="gx-upload-row-name" id="uName">Drag your Excel file here, or <span class="gx-upload-row-link">choose a file</span></span>
                        <span class="gx-dropzone-hint" id="uHint">.xlsx or .xlsm, up to {{ $limitMb }} MB</span>
                        <button type="button" class="btn btn-sm btn-outline-danger" id="uRemove" hidden><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove</button>
                    </div>
                </div>
                <button class="btn btn-primary" id="uSubmit"><i class="bi bi-eye me-2" aria-hidden="true"></i>Upload and preview</button>
                <div id="uFileMsg" class="gx-upload-row-msg" role="alert">{{ $errors->first('file') ?: $errors->first('type') }}</div>
            </form>
        </div></div>
    @endif

    <div class="card"><div class="card-body">
        <h2 class="h6 mb-2">Recent uploads</h2>
        <div class="table-responsive"><table class="table table-sm mb-0">
            <thead><tr><th>When</th><th>Report</th><th>File</th><th class="text-end">Rows</th><th>Status</th><th>By</th></tr></thead>
            <tbody>@forelse($recent as $u)
                <tr><td>{{ $u->created_at->local()->dmyTime() }}</td><td>{{ $u->typeLabel() }}</td><td>{{ $u->original_name }}</td><td class="text-end">{{ $u->row_count }}</td>
                    <td><span class="badge text-bg-{{ ['imported' => 'success', 'pending' => 'warning', 'cancelled' => 'secondary'][$u->status] ?? 'secondary' }}">{{ ucfirst($u->status) }}</span></td><td>{{ $u->uploader?->name ?? '—' }}</td></tr>
            @empty<tr><td colspan="6" class="text-center text-muted py-3">No uploads yet.</td></tr>@endforelse
            </tbody></table></div>
    </div></div>
</div>
@endsection

@section('scripts')
<script>
    (function () {
        const form = document.getElementById('uForm');
        if (!form) return;
        const [input, drop, icon, name, hint, remove, submit, msg] = ['uFile', 'uDrop', 'uIcon', 'uName', 'uHint', 'uRemove', 'uSubmit', 'uFileMsg'].map(id => document.getElementById(id));
        const emptyName = name.innerHTML, emptyHint = hint.textContent, submitLabel = submit.innerHTML;
        const mb = bytes => (bytes / 1048576).toFixed(1) + ' MB';

        function show() {
            const f = input.files[0];
            drop.classList.toggle('has-file', !!f);
            icon.className = 'bi ' + (f ? 'bi-file-earmark-excel' : 'bi-cloud-arrow-up');
            if (f) { name.textContent = f.name; } else { name.innerHTML = emptyName; }
            hint.textContent = !f ? emptyHint : (f.size >= 1048576 ? mb(f.size) : Math.max(1, Math.round(f.size / 1024)) + ' KB');
            remove.hidden = !f;
        }
        input.addEventListener('change', function () {
            const f = input.files[0], limit = Number(input.dataset.limit);
            msg.textContent = '';
            if (f && !/\.(xlsx|xlsm)$/i.test(f.name)) {
                msg.textContent = 'Choose an Excel file (.xlsx or .xlsm).';
            } else if (f && f.size > limit) {
                msg.textContent = 'This file is ' + mb(f.size) + '. The largest file accepted is ' + mb(limit) + '. Remove old sheets from the workbook and try again.';
            }
            if (msg.textContent) input.value = '';
            show();
        });
        remove.addEventListener('click', function () { input.value = ''; msg.textContent = ''; show(); input.focus(); });
        ['dragenter', 'dragover'].forEach(e => drop.addEventListener(e, () => drop.classList.add('is-dragging')));
        ['dragleave', 'drop'].forEach(e => drop.addEventListener(e, () => drop.classList.remove('is-dragging')));
        form.addEventListener('submit', function () {
            submit.disabled = true;
            submit.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Reading file…';
        });
        // Back button: the browser may bring the page back with the file still chosen.
        window.addEventListener('pageshow', function () { submit.disabled = false; submit.innerHTML = submitLabel; show(); });
    })();
</script>
@endsection
