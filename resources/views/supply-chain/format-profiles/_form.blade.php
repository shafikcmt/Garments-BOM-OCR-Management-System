@php
    $p = $profile ?? null;
    $extraCols = array_pad($p?->extra_columns ?? [], 2, []);
    $extraHeads = array_pad($p?->extra_headers ?? [], 2, []);
@endphp
<div class="row g-3">
    <div class="col-md-4">
        <label class="form-label">Format name <span class="text-danger">*</span></label>
        <input type="text" name="name" value="{{ $p?->name }}" maxlength="255" class="form-control" placeholder="e.g. Wilson drawcord" required>
    </div>
    <div class="col-md-2">
        <label class="form-label">Item <span class="text-muted small">(main)</span></label>
        <input type="text" name="item_name" list="fpItems" value="{{ $p?->item_name }}" maxlength="255" class="form-control" placeholder="e.g. Drawcord">
    </div>
    <div class="col-md-2">
        <label class="form-label">Supplier <span class="text-muted small">(optional)</span></label>
        <input type="text" name="vendor_name" list="fpSuppliers" value="{{ $p?->vendor_name }}" maxlength="255" class="form-control" placeholder="e.g. Wilson">
    </div>
    <div class="col-md-4 d-flex flex-column justify-content-end gap-1">
        <div class="form-check"><input class="form-check-input" type="checkbox" name="split_size_length" value="1" id="split{{ $p?->id ?? 'new' }}" @checked($p?->split_size_length)><label class="form-check-label" for="split{{ $p?->id ?? 'new' }}">Separate Size and Length columns <span class="text-muted small">(reads "102-154cm" from the description)</span></label></div>
        <div class="form-check"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="act{{ $p?->id ?? 'new' }}" @checked($p ? $p->is_active : true)><label class="form-check-label" for="act{{ $p?->id ?? 'new' }}">Active</label></div>
    </div>

    <div class="col-12"><h6 class="fw-bold mb-0">Rename table columns <span class="text-muted fw-normal small">(leave blank to keep the standard name)</span></h6></div>
    @foreach($columns as $key => $standard)
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label small mb-0">{{ $standard }}</label>
            <input type="text" name="column_labels[{{ $key }}]" value="{{ $p?->column_labels[$key] ?? '' }}" maxlength="40" class="form-control form-control-sm" placeholder="{{ $standard }}">
        </div>
    @endforeach

    <div class="col-12"><h6 class="fw-bold mb-0">Rename top-of-sheet labels</h6></div>
    @foreach($headers as $key => $standard)
        <div class="col-6 col-md-3 col-lg-2">
            <label class="form-label small mb-0">{{ $standard }}</label>
            <input type="text" name="header_labels[{{ $key }}]" value="{{ $p?->header_labels[$key] ?? '' }}" maxlength="40" class="form-control form-control-sm" placeholder="{{ $standard }}">
        </div>
    @endforeach

    <div class="col-12"><h6 class="fw-bold mb-0">Extra columns <span class="text-muted fw-normal small">(same text on every line, shown before Remarks; max 4)</span></h6></div>
    @foreach($extraCols as $i => $col)
        <div class="col-md-3"><input type="text" name="extra_columns[{{ $i }}][label]" value="{{ $col['label'] ?? '' }}" maxlength="30" class="form-control form-control-sm" placeholder="Column name, e.g. HS Code"></div>
        <div class="col-md-3"><input type="text" name="extra_columns[{{ $i }}][value]" value="{{ $col['value'] ?? '' }}" maxlength="100" class="form-control form-control-sm" placeholder="Text on every line"></div>
    @endforeach

    <div class="col-12"><h6 class="fw-bold mb-0">Extra header rows <span class="text-muted fw-normal small">(shown under SHIP MODE; max 6)</span></h6></div>
    @foreach($extraHeads as $i => $head)
        <div class="col-md-3"><input type="text" name="extra_headers[{{ $i }}][label]" value="{{ $head['label'] ?? '' }}" maxlength="40" class="form-control form-control-sm" placeholder="Label, e.g. PI NO"></div>
        <div class="col-md-3"><input type="text" name="extra_headers[{{ $i }}][value]" value="{{ $head['value'] ?? '' }}" maxlength="255" class="form-control form-control-sm" placeholder="Value"></div>
    @endforeach

    <div class="col-12">
        <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>{{ $p ? 'Update format' : 'Save format' }}</button>
    </div>
</div>
