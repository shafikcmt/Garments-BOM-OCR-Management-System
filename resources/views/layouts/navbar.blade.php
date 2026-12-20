{{--
    Two label fixes live here rather than in components.css because this file is
    the only one in scope for them.

    .app-icon-btn is a fixed 42x42 square, which fits an icon and nothing else.
    The labelled variant relaxes it into a pill. Scoped to the modifier class so
    the sidebar toggle, which is not part of this change, keeps its current look.
--}}
<style>
    .app-icon-btn.app-icon-btn-labelled {
        width: auto;
        min-width: 42px;
        padding: 0 12px;
        gap: 8px;
        font-size: 12.5px;
        font-weight: 650;
        white-space: nowrap;
    }
    .app-icon-btn-text { line-height: 1; }

    /* The account name and email stay on screen at every width. Where the
       header runs out of room they narrow and ellipsis rather than vanish —
       clamp() does that without a breakpoint that could hide them outright. */
    .app-account-text > span { max-width: clamp(78px, 17vw, 150px); }

    /* One of these two is always rendered, so the account is never unlabelled.
       Below 390px the full name is swapped for its first token to give the
       company name back the room it needs. */
    .app-account-name-short { display: none; }
    @media (max-width: 390px) {
        .app-account-name-full { display: none; }
        .app-account-name-short { display: inline; }
    }
</style>

{{-- Desktop (lg and up) hides this bar: Alerts and the account menu live at
     the bottom of the sidebar instead, so pages get the full screen height.
     Small screens keep it, because it holds the Menu button. --}}
<header class="header">
    <div class="d-flex align-items-center gap-3 min-w-0">
        {{-- Carries a visible label, so it needs the pill variant — the plain
             42px square is sized for an icon alone and the text spilled past
             its border. aria-label starts with the visible word for the same
             reason as the Alerts button below; the title repeated it, so it is
             gone. --}}
        <button class="app-icon-btn app-icon-btn-labelled d-lg-none" id="sidebarToggle" type="button"
                aria-label="Menu, open sidebar">
            <i class="bi bi-list fs-5" aria-hidden="true"></i><span class="app-icon-btn-text">Menu</span>
        </button>

        <div class="min-w-0">
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="inline-flex items-center rounded-full bg-blue-50 px-2.5 py-1 text-[10px] font-extrabold uppercase tracking-[.14em] text-blue-700 border border-blue-100">Threadloop</span>
                <span class="text-muted small d-none d-sm-inline">Operations Workspace</span>
            </div>
            <h5 class="mb-0 fw-bold text-slate-900 text-truncate" style="font-size:1rem;letter-spacing:-.025em;">
                Humana Apparels Pvt. Ltd
            </h5>
        </div>
    </div>

    <div class="d-flex align-items-center gap-2 gap-sm-3">
        @include('layouts._alerts-menu', ['variant' => 'header'])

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
                    {{-- Below 390px the full name would squeeze the company name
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
