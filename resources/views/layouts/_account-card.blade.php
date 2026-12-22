{{-- Account card: who is signed in, Profile settings and Logout. Used by the
     top bar's profile menu (small screens) and the sidebar's account menu. --}}
@php
    $navAvatarUrl = auth()->user()->avatarUrl();
    // Role drives what this user can see, so it is worth surfacing.
    $navRole = auth()->user()->getRoleNames()->map(
        fn ($role) => \App\Support\DepartmentRoles::roleLabel($role)
    )->implode(', ');
@endphp
<div class="d-flex align-items-center gap-3 border-bottom pb-3 mb-2">
    @if($navAvatarUrl)
        <img src="{{ $navAvatarUrl }}" class="rounded-4" style="width:44px;height:44px;object-fit:cover;" alt="{{ auth()->user()->name }}">
    @else
        <span class="rounded-4 d-inline-flex align-items-center justify-content-center bg-primary text-white fw-bold" style="width:44px;height:44px;font-size:16px;">{{ auth()->user()->initials() }}</span>
    @endif
    <div class="min-w-0">
        <strong class="d-block text-truncate">{{ auth()->user()->name }}</strong>
        <p class="mb-0 text-muted small text-truncate">{{ auth()->user()->email }}</p>
        @if($navRole !== '')
            <span class="badge bg-primary-subtle text-primary mt-1">{{ $navRole }}</span>
        @endif
    </div>
</div>

<a href="{{ route('profile.edit') }}" class="dropdown-item">
    <i class="bi bi-person me-2 text-primary" aria-hidden="true"></i> Profile settings
</a>

<form method="POST" action="{{ route('logout') }}">
    @csrf
    <button type="submit" class="dropdown-item text-danger w-100 text-start">
        <i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i> Logout
    </button>
</form>

<div class="sidebar-account-version d-none d-lg-block">
    HAPL Threadloop &middot; v{{ config('app.version', '1.0.0') }}<br>
    &copy; {{ date('Y') }} Humana Apparels Pvt. Ltd.
</div>
