{{-- Top bar, on every screen size: Menu opens the slide-out sidebar, Back
     returns to the page before, the product name sits in the middle, Alerts and the account on the right.
     Styles: resources/css/shell.css. --}}
<header class="header">
    <div class="header-start">
        <button class="app-icon-btn app-icon-btn-labelled" id="sidebarToggle" type="button"
                aria-label="Menu, open main menu" aria-controls="appSidebar" aria-expanded="false">
            <i class="bi bi-list fs-5" aria-hidden="true"></i><span class="app-icon-btn-text">Menu</span>
        </button>
        @include('layouts._back-button')
    </div>

    <a href="{{ url('/dashboard') }}" class="header-title-link text-truncate">HAPL Threadloop</a>

    <div class="header-actions">
        @include('layouts._alerts-menu')

        @php
            $navAvatarUrl = auth()->user()->avatarUrl();
        @endphp
        <div class="profile-wrapper">
            {{-- Opens on hover for pointer users and on focus for keyboard
                 users (see .profile-wrapper:focus-within) — Logout lives in
                 here, so it must be reachable without a mouse. --}}
            <button type="button" class="d-flex align-items-center gap-2 border-0 bg-transparent p-0"
                    aria-haspopup="menu" aria-label="Account menu for {{ auth()->user()->name }}">
                @if($navAvatarUrl)
                    <img src="{{ $navAvatarUrl }}" class="profile-img" alt="{{ auth()->user()->name }}">
                @else
                    <span class="profile-img d-inline-flex align-items-center justify-content-center bg-primary text-white fw-bold" style="font-size:13px;">{{ auth()->user()->initials() }}</span>
                @endif
                {{-- Visible at every width. Where the header is tight the text
                     truncates instead of disappearing — a narrow label is still
                     a label, an avatar on its own is not. --}}
                <span class="d-block text-start min-w-0 app-account-text">
                    {{-- On a narrow phone the full name would squeeze the title
                         out of the header, so the first token stands in. Still a
                         readable label at every width — one of the two is always
                         on screen, never neither. --}}
                    <span class="d-block fw-bold text-slate-900 text-truncate" style="font-size:13px;">
                        <span class="app-account-name-full">{{ auth()->user()->name }}</span>
                        <span class="app-account-name-short">{{ \Illuminate\Support\Str::before(auth()->user()->name, ' ') }}</span>
                    </span>
                    <span class="d-block text-muted text-truncate" style="font-size:11px;">{{ auth()->user()->email }}</span>
                </span>
            </button>

            <div class="profile-card">
                @include('layouts._account-card')
            </div>
        </div>
    </div>
</header>
