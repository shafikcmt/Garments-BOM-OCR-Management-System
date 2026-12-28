@extends('layouts.app')

@section('title', 'Bill To / Ship To')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Supply Chain', 'url' => route('supply_chain.dashboard')],
        ['label' => 'PO Generate'],
        ['label' => 'Bill To / Ship To'],
    ]" />

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="app-stat-icon" style="width:46px;height:46px;border-radius:15px;font-size:20px;"><i class="bi bi-geo-alt" aria-hidden="true"></i></span>
            <div>
                <div class="app-hero-eyebrow">Supply Chain / PO Generate</div>
                <h3 class="app-hero-title mb-0">Bill To / Ship To</h3>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Add Bill To / Ship To</h6>
            <form method="POST" action="{{ route('supply_chain.destinations.store') }}" class="row g-3">
                @csrf
                <div class="col-md-3">
                    <label class="form-label">Buyer</label>
                    <select name="buyer_id" class="form-select @error('buyer_id') is-invalid @enderror" @required(! $canManageAllBuyers)>
                        <option value="">{{ $canManageAllBuyers ? 'All buyers' : 'Select buyer' }}</option>
                        @foreach($buyers as $buyer)
                            <option value="{{ $buyer->id }}" @selected((string) old('buyer_id') === (string) $buyer->id)>{{ $buyer->buyer_name }}</option>
                        @endforeach
                    </select>
                    @error('buyer_id')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-md-2">
                    <label class="form-label">Type</label>
                    <select name="kind" class="form-select">
                        <option value="bill_to" @selected(old('kind') === 'bill_to')>Bill To</option>
                        <option value="ship_to" @selected(old('kind', 'ship_to') === 'ship_to')>Ship To</option>
                    </select>
                </div>
                <div class="col-md-7">
                    <label class="form-label">Title <span class="text-danger">*</span></label>
                    <input type="text" name="title" value="{{ old('title') }}" maxlength="255" class="form-control @error('title') is-invalid @enderror" placeholder="e.g. Buyer nominated warehouse">
                    @error('title')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <label class="form-label">Address / Details <span class="text-danger">*</span></label>
                    <textarea name="details" rows="4" maxlength="2000" class="form-control @error('details') is-invalid @enderror" placeholder="Full address, contact person, phone, BIN / TIN">{{ old('details') }}</textarea>
                    @error('details')<div class="invalid-feedback">{{ $message }}</div>@enderror
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <form method="GET" class="row g-2 mb-3">
                <div class="col-md-3">
                    <select name="buyer_id" class="form-select form-select-sm">
                        <option value="">All buyers</option>
                        @foreach($buyers as $buyer)
                            <option value="{{ $buyer->id }}" @selected((string) request('buyer_id') === (string) $buyer->id)>{{ $buyer->buyer_name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="kind" class="form-select form-select-sm">
                        <option value="">Bill To and Ship To</option>
                        <option value="bill_to" @selected(request('kind') === 'bill_to')>Bill To</option>
                        <option value="ship_to" @selected(request('kind') === 'ship_to')>Ship To</option>
                    </select>
                </div>
                <div class="col-auto"><button class="btn btn-outline-primary btn-sm" type="submit"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button></div>
            </form>

            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0">
                    <thead>
                        <tr><th>Buyer</th><th style="width:90px;">Type</th><th>Title</th><th>Details</th><th style="width:170px;">Action</th></tr>
                    </thead>
                    <tbody>
                        @forelse($destinations as $d)
                            <tr>
                                <td>{{ $d->buyer?->buyer_name ?? 'All buyers' }}</td>
                                <td>{{ $d->kind === 'bill_to' ? 'Bill To' : 'Ship To' }}</td>
                                <td class="fw-semibold">{{ $d->title }}</td>
                                <td class="small text-muted">{!! nl2br(e(\Illuminate\Support\Str::limit($d->details, 200))) !!}</td>
                                <td>
                                    @if($d->buyer_id || $canManageAllBuyers)
                                    <div class="d-flex gap-2">
                                        <button type="button" class="btn btn-sm btn-outline-warning" data-bs-toggle="collapse" data-bs-target="#dest-edit-{{ $d->id }}"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>Edit</button>
                                        <form method="POST" action="{{ route('supply_chain.destinations.destroy', $d) }}" data-confirm-message="Delete this destination?">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                                        </form>
                                    </div>
                                    @else
                                        <span class="text-muted small">View only</span>
                                    @endif
                                </td>
                            </tr>
                            @if($d->buyer_id || $canManageAllBuyers)
                            <tr class="collapse" id="dest-edit-{{ $d->id }}">
                                <td colspan="5">
                                    <form method="POST" action="{{ route('supply_chain.destinations.update', $d) }}" class="row g-2">
                                        @csrf @method('PUT')
                                        <div class="col-md-3">
                                            <select name="buyer_id" class="form-select form-select-sm">
                                                @if($canManageAllBuyers)<option value="">All buyers</option>@endif
                                                @foreach($buyers as $buyer)
                                                    <option value="{{ $buyer->id }}" @selected($d->buyer_id === $buyer->id)>{{ $buyer->buyer_name }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-md-2">
                                            <select name="kind" class="form-select form-select-sm">
                                                <option value="bill_to" @selected($d->kind === 'bill_to')>Bill To</option>
                                                <option value="ship_to" @selected($d->kind !== 'bill_to')>Ship To</option>
                                            </select>
                                        </div>
                                        <div class="col-md-7"><input type="text" name="title" value="{{ $d->title }}" maxlength="255" class="form-control form-control-sm" required></div>
                                        <div class="col-12"><textarea name="details" rows="3" maxlength="2000" class="form-control form-control-sm" required>{{ $d->details }}</textarea></div>
                                        <div class="col-12"><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1" aria-hidden="true"></i>Save Changes</button></div>
                                    </form>
                                </td>
                            </tr>
                            @endif
                        @empty
                            <tr><td colspan="5" class="text-center text-muted py-4">No Bill To / Ship To saved yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <div class="mt-3">{{ $destinations->links() }}</div>
        </div>
    </div>
</div>
@endsection
