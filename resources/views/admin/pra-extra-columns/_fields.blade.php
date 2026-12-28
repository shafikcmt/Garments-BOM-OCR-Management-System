<div class="col-md-3">
    <label class="form-label">Column name <span class="text-danger">*</span></label>
    <input type="text" name="label" value="{{ $column?->label }}" maxlength="60" class="form-control" placeholder="e.g. Consolidator PI" required>
</div>
<div class="col-md-3">
    <label class="form-label">Buyer</label>
    <select name="buyer_id" class="form-select" @required(! $canManageAllBuyers)>
        <option value="">{{ $canManageAllBuyers ? 'All buyers' : 'Select buyer' }}</option>
        @foreach($buyers as $buyer)
            <option value="{{ $buyer->id }}" @selected((string) $column?->buyer_id === (string) $buyer->id)>{{ $buyer->buyer_name }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-3">
    <label class="form-label">Take the value from Workspace column <span class="text-danger">*</span></label>
    <select name="header_id" class="form-select" required>
        <option value="">Select a Workspace column</option>
        @foreach($headers as $header)
            <option value="{{ $header->id }}" @selected((string) $column?->header_id === (string) $header->id)>{{ $header->header_name }}</option>
        @endforeach
    </select>
</div>
<div class="col-md-1">
    <label class="form-label">Order</label>
    <input type="number" name="sort_order" value="{{ $column?->sort_order ?? 50 }}" min="0" max="999" class="form-control">
</div>
<div class="col-md-2 d-flex align-items-end">
    <div class="form-check mb-2"><input class="form-check-input" type="checkbox" name="is_active" value="1" id="pcact{{ $column?->id ?? 'new' }}" @checked($column ? $column->is_active : true)><label class="form-check-label" for="pcact{{ $column?->id ?? 'new' }}">Active</label></div>
</div>
