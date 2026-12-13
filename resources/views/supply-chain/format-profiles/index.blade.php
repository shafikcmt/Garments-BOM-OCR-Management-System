@extends('layouts.app')

@section('title', 'PO Format')

@section('content')
<div class="container-fluid">
    <x-breadcrumb :items="[
        ['label' => 'Supply Chain', 'url' => route('supply_chain.dashboard')],
        ['label' => 'PO Generate'],
        ['label' => 'PO Format'],
    ]" />

    <div class="app-hero-card p-4 mb-4">
        <div class="d-flex align-items-center gap-3">
            <span class="app-stat-icon" style="width:46px;height:46px;border-radius:15px;font-size:20px;"><i class="bi bi-layout-text-window" aria-hidden="true"></i></span>
            <div>
                <div class="app-hero-eyebrow">Supply Chain / PO Generate</div>
                <h3 class="app-hero-title mb-0">PO Format by Item</h3>
                <div class="text-muted small">Set a format for an item (e.g. Drawcord), and optionally one supplier. A PO with no matching format gets the standard PO sheet.</div>
            </div>
        </div>
    </div>

    <datalist id="fpItems">@foreach($itemNames as $n)<option value="{{ $n }}"></option>@endforeach</datalist>
    <datalist id="fpSuppliers">@foreach($supplierNames as $n)<option value="{{ $n }}"></option>@endforeach</datalist>

    @if($errors->any())<div class="alert alert-danger">{{ $errors->first() }}</div>@endif

    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Add a PO format</h6>
            <form method="POST" action="{{ route('supply_chain.format_profiles.store') }}">
                @csrf
                @include('supply-chain.format-profiles._form', ['profile' => null])
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body">
            <h6 class="fw-bold mb-3">Saved formats</h6>
            @forelse($profiles as $profile)
                <div class="border rounded p-3 mb-3">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <strong>{{ $profile->name }}</strong>
                            <span class="text-muted">- {{ collect([$profile->item_name ? 'Item: '.$profile->item_name : null, $profile->vendor_name ? 'Supplier: '.$profile->vendor_name : null])->filter()->implode(' | ') }}</span>
                            @if($profile->split_size_length)<span class="badge text-bg-info ms-2">Size + Length</span>@endif
                            @unless($profile->is_active)<span class="badge text-bg-secondary ms-2">Inactive</span>@endunless
                        </div>
                        <div class="d-flex gap-2">
                            <button class="btn btn-outline-primary btn-sm" type="button" data-bs-toggle="collapse" data-bs-target="#fp{{ $profile->id }}"><i class="bi bi-pencil me-1" aria-hidden="true"></i>Edit</button>
                            <form method="POST" action="{{ route('supply_chain.format_profiles.destroy', $profile) }}" onsubmit="return confirm('Delete this PO format?');">
                                @csrf @method('DELETE')
                                <button class="btn btn-outline-danger btn-sm" type="submit"><i class="bi bi-trash me-1" aria-hidden="true"></i>Delete</button>
                            </form>
                        </div>
                    </div>
                    <div class="collapse mt-3" id="fp{{ $profile->id }}">
                        <form method="POST" action="{{ route('supply_chain.format_profiles.update', $profile) }}">
                            @csrf @method('PUT')
                            @include('supply-chain.format-profiles._form', ['profile' => $profile])
                        </form>
                    </div>
                </div>
            @empty
                <div class="text-muted">No format saved yet.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
