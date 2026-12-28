<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label">Buyer</label>
        <select name="buyer_id" class="form-select @error('buyer_id') is-invalid @enderror">
            <option value="">All buyers</option>
            @foreach($buyers as $buyer)
                <option value="{{ $buyer->id }}" @selected((string) old('buyer_id', $destination->buyer_id ?? '') === (string) $buyer->id)>{{ $buyer->buyer_name }}</option>
            @endforeach
        </select>
        <div class="form-text">A new PO starts with the buyer's own Bill To. If the buyer has none, it uses the first Bill To for all buyers.</div>
        @error('buyer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
    </div>
    <div class="col-md-6">
        <label class="form-label">Used as</label>
        <select name="kind" class="form-select">
            <option value="ship_to" @selected(old('kind', $destination->kind ?? 'ship_to') === 'ship_to')>Ship To (Delivery)</option>
            <option value="bill_to" @selected(old('kind', $destination->kind ?? 'ship_to') === 'bill_to')>Bill To (Consignee)</option>
        </select>
    </div>
    <div class="col-md-8">
        <label class="form-label">Title <span class="text-danger">*</span></label>
        <input type="text" name="title" class="form-control @error('title') is-invalid @enderror"
               value="{{ old('title', $destination->title ?? '') }}"
               placeholder="Factory / warehouse / buyer nominated delivery place">
        @error('title')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4">
        <label class="form-label">Sort Order</label>
        <input type="number" min="0" name="sort_order" class="form-control @error('sort_order') is-invalid @enderror"
               value="{{ old('sort_order', $destination->sort_order ?? 0) }}">
        @error('sort_order')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-12">
        <label class="form-label">Address / Details <span class="text-danger">*</span></label>
        <textarea name="details" rows="6" class="form-control @error('details') is-invalid @enderror"
                  placeholder="Full delivery address, contact person, phone, BIN/TIN or applicable condition">{{ old('details', $destination->details ?? '') }}</textarea>
        @error('details')
            <div class="invalid-feedback">{{ $message }}</div>
        @enderror
    </div>

    <div class="col-md-4 d-flex align-items-end">
        <div class="form-check form-switch mb-2">
            <input type="hidden" name="is_active" value="0">
            <input class="form-check-input" type="checkbox" name="is_active" value="1" id="is_active"
                   {{ old('is_active', $destination->is_active ?? true) ? 'checked' : '' }}>
            <label class="form-check-label" for="is_active">Active</label>
        </div>
    </div>
</div>
