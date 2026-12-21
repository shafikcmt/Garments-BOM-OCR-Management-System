@extends('layouts.app')

@section('title', 'Store Workspace')

@section('content')
<div class="container-fluid">
    @if(session('success'))
        <div class="alert alert-success rounded-4 border-0 shadow-sm">{{ session('success') }}</div>
    @endif

    @if(session('warning'))
        <div class="alert alert-warning rounded-4 border-0 shadow-sm">{{ session('warning') }}</div>
    @endif

    {{-- The resolver rather than store.dashboard: that screen is General Stock's
         now, and a Buyer / Style user with Workspace access would be refused by
         the crumb that was meant to take them home. --}}
    <x-breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Workspace'],
    ]" />

    @include('partials.workspace-list-head', ['icon' => 'shop', 'title' => 'Store Workspace', 'note' => 'Open uploaded files and update store related fields.'])

    {{-- The "Your share of the BOM" card was removed from this list at the
         owner's request; the same figures stay on the Admin Dashboard. --}}

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            @include('partials.excel-files-table', ['files' => $files])
        </div>
    </div>
</div>
@endsection
