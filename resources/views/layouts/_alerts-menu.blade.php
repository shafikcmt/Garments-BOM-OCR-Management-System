{{-- Alerts (notifications) button and its menu. variant: 'header' for the
     top bar (small screens), 'sidebar' for the bottom of the desktop sidebar. --}}
@php
    /* Read once per request: this partial is drawn twice (the top bar on
       small screens, the sidebar on desktop) and once() keeps that to one
       pair of queries. */
    [$navNotifications, $unreadNotificationCount] = once(fn () => [
        \App\Models\AppNotification::with('actor')
                ->where('user_id', auth()->id())
                ->visibleTo(auth()->user())
                ->latest()
                ->limit(8)
                ->get(),
        \App\Models\AppNotification::where('user_id', auth()->id())
                ->visibleTo(auth()->user())
                ->whereNull('read_at')
                ->count(),
    ]);

    $alertsVariant = $variant ?? 'header';
@endphp

<div class="{{ $alertsVariant === 'sidebar' ? 'dropend sidebar-account-item' : 'dropdown' }}">
    @if($alertsVariant === 'sidebar')
    <button class="sidebar-account-btn" type="button" data-bs-toggle="dropdown" aria-expanded="false"
            data-bs-popper-config='{"strategy":"fixed"}' data-tip="Alerts"
            aria-label="Alerts{{ $unreadNotificationCount > 0 ? ', '.$unreadNotificationCount.' unread' : '' }}">
        <span class="sidebar-icon position-relative">
            <i class="bi bi-bell" aria-hidden="true"></i>
            @if($unreadNotificationCount > 0)
                <span class="sidebar-alert-count">{{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}</span>
            @endif
        </span>
        <span class="sidebar-link-text">Alerts</span>
    </button>
    @else
    {{-- The visible word is "Alerts", so the accessible name starts with
         it too: a speech-input user can only say what they can read.
         The count stays in that label as well, which tells a
         screen-reader user how many are waiting without opening the
         menu. The old title="" is gone — it is not announced reliably,
         is invisible on touch, and the visible label now does its job. --}}
    <button class="app-icon-btn app-icon-btn-labelled" type="button" data-bs-toggle="dropdown" aria-expanded="false"
            aria-label="Alerts{{ $unreadNotificationCount > 0 ? ', '.$unreadNotificationCount.' unread' : '' }}">
        {{-- The badge is anchored to the bell rather than to the button
             so it stays on the icon now that the button is a wide pill. --}}
        <span class="position-relative d-inline-flex">
            <i class="bi bi-bell fs-6" aria-hidden="true"></i>
            @if($unreadNotificationCount > 0)
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger shadow-sm">
                    {{ $unreadNotificationCount > 99 ? '99+' : $unreadNotificationCount }}
                </span>
            @endif
        </span>
        <span class="app-icon-btn-text">Alerts</span>
    </button>
    @endif

    <div class="dropdown-menu {{ $alertsVariant === 'sidebar' ? 'sidebar-alerts-menu' : 'dropdown-menu-end' }} p-0 border-0 shadow-lg" style="width:min(380px, calc(100vw - 32px)); border-radius:20px; max-height:min(460px, calc(100vh - 90px)); overflow-x:hidden; overflow-y:auto; overscroll-behavior:contain;">
        <div class="px-3 py-3 border-bottom bg-light d-flex justify-content-between align-items-center gap-2" style="position:sticky; top:0; z-index:1;">
            <div>
                <strong class="text-slate-900">Notifications</strong>
                <div class="small text-muted">Latest system updates</div>
            </div>

            @if($unreadNotificationCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <button class="btn btn-sm btn-link text-decoration-none fw-bold">Mark all read</button>
                </form>
            @endif
        </div>

        @forelse($navNotifications as $notification)
            @php
                $isPiMissingAlert = $notification->type === 'pi_missing_alert';
                $notificationBg = $notification->read_at
                    ? ''
                    : ($isPiMissingAlert ? 'bg-danger-subtle' : 'bg-sky-50');
                $notificationIconClass = $isPiMissingAlert ? 'bg-danger text-white' : 'bg-primary text-white';
                $notificationIcon = $isPiMissingAlert ? 'bi-exclamation-octagon-fill' : 'bi-info-lg';

                // Requisition notices: an icon and colour per kind. The
                // heading and the sentence beside it are what say it.
                [$notificationIconClass, $notificationIcon] = [
                    'requisition_waiting' => ['bg-primary text-white', 'bi-hourglass-split'],
                    'requisition_returned' => ['bg-warning text-dark', 'bi-arrow-return-left'],
                    'requisition_approved' => ['bg-success text-white', 'bi-check-lg'],
                    'requisition_cancelled' => ['bg-danger text-white', 'bi-x-lg'],
                    'requisition_merged' => ['bg-info text-dark', 'bi-intersect'],
                ][$notification->type] ?? [$notificationIconClass, $notificationIcon];
            @endphp
            <a href="{{ route('notifications.open', $notification->id) }}"
               class="dropdown-item py-3 px-3 {{ $notificationBg }}">
                <div class="d-flex gap-2">
                    <span class="flex-shrink-0 d-inline-flex align-items-center justify-content-center rounded-4 {{ $notificationIconClass }}" style="width:32px;height:32px;">
                        <i class="bi {{ $notificationIcon }}"></i>
                    </span>
                    <span class="min-w-0">
                        <span class="d-block fw-bold {{ $isPiMissingAlert ? 'text-danger' : 'text-slate-900' }} text-truncate">{{ $notification->title }}</span>
                        <span class="d-block small {{ $isPiMissingAlert ? 'text-danger-emphasis' : 'text-muted' }} text-wrap">{{ $notification->message }}</span>
                        <span class="d-block small text-muted mt-1">{{ $notification->created_at->diffForHumans() }}</span>
                    </span>
                </div>
            </a>
        @empty
            <div class="p-4 text-center text-muted small">
                <i class="bi bi-bell-slash fs-3 d-block mb-2 text-slate-400" aria-hidden="true"></i>
                No notifications
            </div>
        @endforelse
    </div>
</div>
