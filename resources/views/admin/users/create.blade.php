@extends('layouts.app')

@section('title', 'Create User')

@section('content')
<div class="container-fluid uf">
    <x-breadcrumb :items="[
        $rootCrumb,
        ['label' => 'Users'],
        ['label' => 'Create User'],
    ]" />

    <div class="app-hero-card p-4">
        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <div class="d-flex align-items-center gap-3">
                <span class="app-stat-icon" style="width:46px;height:46px;border-radius:15px;font-size:20px;"><i class="bi bi-person-plus" aria-hidden="true"></i></span>
                <div>
                    <div class="app-hero-eyebrow">Admin / Users</div>
                    <h1 class="app-hero-title mb-0">Create User</h1>
                </div>
            </div>
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Users
            </a>
        </div>
    </div>

    <div class="uf-grid">
        <form method="POST" action="{{ route('admin.users.store') }}" class="uf-main" id="userForm" data-mode="create">
            @csrf
            @include('admin.users._form-errors')
            @include('admin.users.form')

            <div class="uf-save">
                <span class="uf-save-state" id="ufSaveState" role="status"></span>
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save User
                </button>
            </div>
        </form>

        <aside class="uf-rail">
            @include('admin.users._form-summary')
        </aside>
    </div>
</div>

@include('admin.users._form-ui')
@endsection
