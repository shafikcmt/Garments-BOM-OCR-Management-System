{{-- Step 1 of the Excel import: buyer, season and file. Used on the Import page and inside the Workspace upload window.
     Needs: $buyers, $seasons, $existingFiles, $preselect (optional), $compact (optional, stacked layout for the window). --}}
@php($compact = $compact ?? false)
@php($preselect = $preselect ?? null)
<style>
    .gx-import-form { font-family: Inter, ui-sans-serif, system-ui, -apple-system, "Segoe UI", sans-serif; --gx-field-h: 44px; }
    .gx-import-form .form-label { margin-bottom: 6px; font-size: 13px; font-weight: 600; letter-spacing: 0; color: #334155; }
    .gx-import-form .form-control,
    .gx-import-form .form-select { height: var(--gx-field-h); min-height: var(--gx-field-h); padding: 0 14px; font-family: inherit; font-size: 14px; line-height: 1.5; border-radius: 12px !important; color: #0f172a; }
    .gx-import-form .form-select { padding-right: 38px; background-position: right 14px center; }
    .gx-import-form .form-control::placeholder { color: #94a3b8; font-weight: 400; }
    .gx-import-form .form-text { font-size: 12px; }
    .gx-import-form .btn { height: 42px; padding: 0 20px; font-family: inherit; font-size: 14px; font-weight: 600; display: inline-flex; align-items: center; justify-content: center; }
</style>
<style>
    .gx-drop { position: relative; border: 2px dashed var(--bs-border-color, #cbd5e1); border-radius: 14px; background: var(--bs-tertiary-bg, #f8fafc); transition: border-color .15s, background .15s; }
    .gx-drop:hover, .gx-drop.is-over { border-color: var(--bs-primary, #2563eb); background: var(--bs-primary-bg-subtle, #eef4ff); }
    .gx-drop.is-invalid { border-color: var(--bs-danger, #dc3545); }
    .gx-drop-input { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; z-index: 1; }
    .gx-drop.has-file .gx-drop-input { pointer-events: none; }
    .gx-drop-empty { text-align: center; padding: 26px 16px; }
    .gx-import-form.is-compact .gx-drop { border-radius: 18px; background: #fff; border-color: #cbd5e1; }
    .gx-import-form.is-compact .gx-drop-empty { padding: 44px 20px; }
    .gx-import-form.is-compact .gx-drop-icon { width: 60px; height: 60px; font-size: 30px; margin-bottom: 14px; }
    .gx-import-form.is-compact .gx-drop-title { font-size: 15px; }
    .gx-drop-icon { display: inline-flex; align-items: center; justify-content: center; width: 52px; height: 52px; border-radius: 50%; background: var(--bs-primary-bg-subtle, #dbeafe); color: var(--bs-primary, #2563eb); font-size: 26px; margin-bottom: 10px; }
    .gx-drop-title { font-weight: 600; }
    .gx-drop-link { color: var(--bs-primary, #2563eb); text-decoration: underline; }
    .gx-drop-hint { color: var(--bs-secondary-color, #64748b); font-size: .8rem; margin-top: 4px; }
    .gx-drop-file { display: flex; align-items: center; gap: 12px; padding: 14px 16px; position: relative; z-index: 2; }
    .gx-drop-fileicon { display: inline-flex; align-items: center; justify-content: center; flex: 0 0 44px; height: 44px; border-radius: 10px; background: #dcfce7; color: #15803d; font-size: 22px; }
    .gx-drop-meta { flex: 1 1 auto; min-width: 0; }
    .gx-drop-name { font-weight: 600; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
    .gx-drop-size { color: var(--bs-secondary-color, #64748b); font-size: .8rem; }
    .gx-drop.has-file { border-style: solid; border-color: #86efac; background: var(--bs-body-bg, #fff); }
</style>
<form method="POST" action="{{ route('merchant.import.upload') }}" enctype="multipart/form-data" class="row g-3 gx-import-form {{ $compact ? 'is-compact' : '' }}" id="importForm">
            @csrf
            <div class="col-12 {{ $compact ? 'col-sm-7' : 'col-md-4' }}">
                <label class="form-label" for="importBuyer">Buyer <span class="text-danger">*</span></label>
                <select name="buyer_id" id="importBuyer" class="form-select @error('buyer_id') is-invalid @enderror" required>
                    <option value="">Select buyer</option>
                    @foreach($buyers as $buyer)
                        <option value="{{ $buyer->id }}" {{ (int) old('buyer_id', $buyers->count() === 1 ? $buyer->id : 0) === $buyer->id ? 'selected' : '' }}>{{ $buyer->buyer_name }}</option>
                    @endforeach
                </select>
                @error('buyer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 {{ $compact ? 'col-sm-5' : 'col-md-3' }}">
                <label class="form-label" for="importSeason">Season <span class="text-danger">*</span></label>
                <input type="text" name="season_code" id="importSeason" list="importSeasons" maxlength="50"
                       class="form-control @error('season_code') is-invalid @enderror" placeholder="e.g. SP27" value="{{ old('season_code') }}" required>
                <datalist id="importSeasons">@foreach($seasons as $code)<option value="{{ $code }}">@endforeach</datalist>
                @error('season_code')<div class="invalid-feedback">{{ $message }}</div>@enderror
            </div>
            <div class="col-12 {{ $compact ? 'order-first' : 'col-md-5' }}">
                <label class="form-label visually-hidden" for="importFile">Excel or CSV file <span class="text-danger">*</span></label>
                <div class="gx-drop @error('file') is-invalid @enderror" id="importDrop">
                    {{-- The real input sits invisibly over the box, so a click opens the picker and a drop works without extra code. --}}
                    <input type="file" name="file" id="importFile" accept=".xlsx,.xls,.csv" required class="gx-drop-input">
                    <div class="gx-drop-empty" id="importDropEmpty">
                        <span class="gx-drop-icon"><i class="bi bi-cloud-arrow-up" aria-hidden="true"></i></span>
                        <div class="gx-drop-title">Drag and drop your file here, or <span class="gx-drop-link">choose a file</span></div>
                        <div class="gx-drop-hint">XLSX, XLS or CSV &middot; up to {{ (int) min((int) filter_var(ini_get('upload_max_filesize'), FILTER_SANITIZE_NUMBER_INT), (int) filter_var(ini_get('post_max_size'), FILTER_SANITIZE_NUMBER_INT)) }} MB</div>
                    </div>
                    <div class="gx-drop-file d-none" id="importDropFile">
                        <span class="gx-drop-fileicon"><i class="bi bi-file-earmark-spreadsheet" aria-hidden="true"></i></span>
                        <div class="gx-drop-meta">
                            <div class="gx-drop-name" id="importDropName"></div>
                            <div class="gx-drop-size" id="importDropSize"></div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger gx-drop-remove" id="importDropRemove"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Remove</button>
                    </div>
                </div>
                @error('file')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
            </div>
            {{-- Shown only when this buyer already has a file for the chosen season. --}}
            <div class="col-12 d-none" id="targetBox">
                <div class="border rounded-3 p-3" style="background:#f8fafc;">
                    <div class="fw-semibold mb-2"><i class="bi bi-files me-1" aria-hidden="true"></i>Where should the rows go?</div>
                    <div class="form-check mb-1">
                        <input class="form-check-input" type="radio" name="target_choice" id="targetNew" value="new" checked>
                        <label class="form-check-label" for="targetNew">Create a new file</label>
                    </div>
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="radio" name="target_choice" id="targetExisting" value="existing">
                        <label class="form-check-label" for="targetExisting">Add to the end of an existing file <span class="text-muted">(same buyer and season)</span></label>
                    </div>
                    <div id="targetPick" class="d-none">
                        <select name="target_file_id" id="targetFile" class="form-select @error('target_file_id') is-invalid @enderror" disabled></select>
                        @error('target_file_id')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        <div class="form-text">The new rows are added after the last row. You can undo the import from Existing Files, as long as nobody has worked on those rows.</div>
                    </div>
                </div>
            </div>
            <div class="col-12 {{ $compact ? 'd-flex justify-content-end gap-2 mt-4' : '' }}">
                @if($compact)
                    @if(! empty($cancelUrl))
                        <a href="{{ $cancelUrl }}" class="btn btn-outline-secondary">Cancel</a>
                    @else
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    @endif
                    <button class="btn btn-primary">Continue<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                @else
                    <button class="btn btn-primary">Continue<i class="bi bi-arrow-right ms-2" aria-hidden="true"></i></button>
                    <a href="{{ route('merchant.workspace') }}" class="btn btn-outline-secondary ms-1">Cancel</a>
                @endif
            </div>
        </form>

<script>
(function () {
    const files = @json($existingFiles->values());
    const preselect = @json($preselect);
    const buyer = document.getElementById('importBuyer');
    const season = document.getElementById('importSeason');
    const box = document.getElementById('targetBox');
    const pick = document.getElementById('targetPick');
    const select = document.getElementById('targetFile');
    const radios = document.querySelectorAll('input[name="target_choice"]');
    if (!buyer || !season || !box) return;

    function chosen() { return document.querySelector('input[name="target_choice"]:checked')?.value; }

    function refresh(keep) {
        const code = (season.value || '').trim().toUpperCase();
        const matches = files.filter(f => String(f.buyer_id) === buyer.value && f.season === code);
        box.classList.toggle('d-none', matches.length === 0);
        select.innerHTML = matches.map(f => '<option value="' + f.id + '">' + f.name.replace(/</g, '&lt;') + ' \u2014 ' + f.rows + ' rows, updated ' + f.updated + '</option>').join('');
        if (keep && matches.some(f => f.id === keep)) select.value = String(keep);
        if (matches.length === 0) document.getElementById('targetNew').checked = true;
        const existing = chosen() === 'existing' && matches.length > 0;
        pick.classList.toggle('d-none', !existing);
        select.disabled = !existing;
    }

    [buyer, season].forEach(el => el.addEventListener('input', () => refresh()));
    radios.forEach(r => r.addEventListener('change', () => refresh()));

    if (preselect) {
        buyer.value = String(preselect.buyer_id);
        season.value = preselect.season;
        document.getElementById('targetExisting').checked = true;
        refresh(preselect.id);
    } else {
        refresh();
    }
})();
</script>
<script>
(function () {
    const drop = document.getElementById('importDrop');
    const input = document.getElementById('importFile');
    if (!drop || !input) return;
    const empty = document.getElementById('importDropEmpty');
    const card = document.getElementById('importDropFile');
    const name = document.getElementById('importDropName');
    const size = document.getElementById('importDropSize');

    function human(bytes) {
        if (bytes >= 1048576) return (bytes / 1048576).toFixed(1) + ' MB';
        return Math.max(1, Math.round(bytes / 1024)) + ' KB';
    }
    function show() {
        const f = input.files && input.files[0];
        drop.classList.toggle('has-file', !!f);
        empty.classList.toggle('d-none', !!f);
        card.classList.toggle('d-none', !f);
        if (f) { name.textContent = f.name; size.textContent = human(f.size); }
    }
    input.addEventListener('change', show);
    ['dragenter', 'dragover'].forEach(e => drop.addEventListener(e, () => drop.classList.add('is-over')));
    ['dragleave', 'drop'].forEach(e => drop.addEventListener(e, () => drop.classList.remove('is-over')));
    document.getElementById('importDropRemove').addEventListener('click', function () { input.value = ''; show(); });
    show();
})();
</script>
