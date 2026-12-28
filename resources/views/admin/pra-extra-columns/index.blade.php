@extends('layouts.app')

@section('title', 'PRA Extra Columns')

@section('content')
<div class="container-fluid">
    @include('pra._head', ['active' => 'extra_columns'])
    <p class="text-muted small mt-3">Add a column such as "Consolidator PI" to the PRA sheet for all buyers or one buyer. It appears after PI No. in the preview, PDF and Excel.</p>

    @if(session('success'))<div class="alert alert-success">{{ session('success') }}</div>@endif
    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Add a column</h6>
            <form method="POST" action="{{ route('admin.pra-extra-columns.store') }}" class="row g-3">
                @csrf
                @include('admin.pra-extra-columns._fields', ['column' => null])
                <div class="col-12">
                    <button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Save column</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Saved columns</h6>
            @forelse($columns as $column)
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $column->label }}</strong>
                            <span class="text-muted">- {{ $column->buyer?->buyer_name ?: 'All buyers' }} | Workspace column: {{ $column->header?->header_name ?: '-' }}</span>
                            @unless($column->is_active)<span class="badge text-bg-secondary ms-2">Inactive</span>@endunless
                        </div>
                        @if($column->buyer_id || $canManageAllBuyers)
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#pc{{ $column->id }}"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</button>
                            <form method="POST" action="{{ route('admin.pra-extra-columns.destroy', $column) }}" data-confirm-message="Delete this PRA column?">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                            </form>
                        </div>
                        @else
                            <span class="text-muted small">View only</span>
                        @endif
                    </div>
                    @if($column->buyer_id || $canManageAllBuyers)
                    <div class="collapse mt-3" id="pc{{ $column->id }}">
                        <form method="POST" action="{{ route('admin.pra-extra-columns.update', $column) }}" class="row g-3">
                            @csrf @method('PUT')
                            @include('admin.pra-extra-columns._fields', ['column' => $column])
                            <div class="col-12"><button type="submit" class="btn btn-primary"><i class="bi bi-save me-1" aria-hidden="true"></i>Update column</button></div>
                        </form>
                    </div>
                    @endif
                </div>
            @empty
                <div class="text-muted">No extra column yet. The PRA sheet uses the standard columns.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
