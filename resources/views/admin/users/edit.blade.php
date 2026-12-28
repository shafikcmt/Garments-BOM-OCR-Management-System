@extends('layouts.app')

@section('title', 'Edit User')

@section('content')
@php
    $avatarUrl = $user->avatarUrl();
    $isSelf = $user->id === auth()->id();
@endphp

<div class="container-fluid uf">
    <x-breadcrumb :items="[
        $rootCrumb,
        ['label' => 'Users'],
        ['label' => 'Edit User'],
    ]" />

    <div class="app-hero-card p-4">
        <div class="d-flex align-items-center justify-content-between gap-3 flex-wrap">
            <div class="d-flex align-items-center gap-3">
                <span class="uf-avatar" data-uf-avatar aria-hidden="true">
                    @if($avatarUrl)<img src="{{ $avatarUrl }}" alt="">@else{{ $user->initials() }}@endif
                </span>
                <div>
                    <div class="app-hero-eyebrow">Admin / Users / Edit</div>
                    <h1 class="app-hero-title mb-0">{{ $user->name }}</h1>
                </div>
            </div>
            <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary d-inline-flex align-items-center gap-2">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Back to Users
            </a>
        </div>
    </div>

    @if($isSelf)
        <div class="uf-note">
            <i class="bi bi-info-circle" aria-hidden="true"></i>
            <span>You are editing your own account. Your role and status are locked to prevent accidental self-lockout.</span>
        </div>
    @endif

    <div class="uf-grid">
        <div class="uf-main">
        <form method="POST" action="{{ route('admin.users.update', $user) }}" enctype="multipart/form-data" class="uf-main" id="userForm" data-mode="edit"
              data-confirm-message="Set this user as INACTIVE? They will not be able to log in." data-confirm-label="Set inactive" data-confirm-tone="danger" data-confirm-unless="#statusSwitch">
            @csrf
            @method('PUT')
            @include('admin.users._form-errors')
            @include('admin.users.form', ['isSelf' => $isSelf])

            <div class="uf-save">
                <span class="uf-save-state" id="ufSaveState" role="status"></span>
                <a href="{{ route('admin.users.index') }}" class="btn btn-outline-secondary">Cancel</a>
                <button type="submit" class="btn btn-primary px-4">
                    <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Save Changes
                </button>
            </div>
        </form>

        {{-- Its own two forms: a password is never saved with the profile. --}}
        <section class="uf-card" id="uf-password" aria-labelledby="ufPasswordTitle">
            <header class="uf-head">
                <span class="uf-ico is-rose" aria-hidden="true"><i class="bi bi-key"></i></span>
                <div>
                    <h2 class="uf-title" id="ufPasswordTitle">Password</h2>
                    <p class="uf-sub">Choose one way. It is saved on its own, not with Save Changes.</p>
                </div>
            </header>
            <div class="uf-body uf-split">
                <form method="POST" action="{{ route('admin.users.reset-password', $user) }}" class="uf-pane" id="passwordForm">
                    @csrf
                    @method('PUT')
                    <h3 class="uf-pane-title">Set a new password yourself</h3>
                    <div class="uf-fields">
                        <div>
                            <label class="form-label" for="newPassword">New Password</label>
                            <input type="password" name="new_password" id="newPassword" autocomplete="new-password" class="form-control @error('new_password') is-invalid @enderror">
                            @error('new_password')<div class="invalid-feedback d-block">{{ $message }}</div>@enderror
                        </div>
                        <div>
                            <label class="form-label" for="newPasswordConfirm">Confirm New Password</label>
                            <input type="password" name="new_password_confirmation" id="newPasswordConfirm" autocomplete="new-password" class="form-control">
                        </div>
                    </div>
                    <ul class="uf-checks" aria-live="polite">
                        <li data-check="length">At least 8 characters</li>
                        <li data-check="match">Both boxes are the same</li>
                    </ul>
                    <div class="uf-actions">
                        <button type="submit" class="btn btn-primary"><i class="bi bi-key me-1" aria-hidden="true"></i>Set Password</button>
                        <button type="button" class="btn btn-outline-primary" data-suggest-password="#newPassword,#newPasswordConfirm">
                            <i class="bi bi-magic me-1" aria-hidden="true"></i>Suggest a password
                        </button>
                    </div>
                </form>

                <form method="POST" action="{{ route('admin.users.send-reset-link', $user) }}" class="uf-pane uf-side"
                      data-confirm-message="Send a password reset email to {{ $user->email }}?">
                    @csrf
                    <h3 class="uf-pane-title">Or let them choose it</h3>
                    <p class="uf-sub">We email a reset link to <strong>{{ $user->email }}</strong>. The old password works until they change it.</p>
                    <button type="submit" class="btn btn-outline-primary"><i class="bi bi-envelope me-1" aria-hidden="true"></i>Send Password Reset Email</button>
                </form>
            </div>
        </section>
        </div>

        <aside class="uf-rail">
            @include('admin.users._form-summary')
        </aside>
    </div>
</div>

@include('admin.users._form-ui')
@endsection
