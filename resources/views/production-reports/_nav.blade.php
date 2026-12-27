{{-- Production Reports section links. Each one appears only if the user holds its permission. --}}
@php
    $u = auth()->user();
    $items = [
        ['production_reports.index', 'Overview', 'speedometer2', 'production_reports.view'],
        ['production_reports.production', 'Sewing', 'scissors', 'production_reports.view'],
        ['production_reports.dhu', 'DHU Quality', 'shield-check', 'production_reports.dhu.view'],
        ['production_reports.shipment', 'Shipment', 'truck', 'production_reports.shipment.view'],
        ['production_reports.machine', 'Machine Efficiency', 'grid-3x3-gap', 'production_reports.machine.view'],
        ['production_reports.days', 'Day Details', 'calendar-day', 'production_reports.view'],
        ['production_reports.plan', 'Line Plan', 'calendar3', 'production_reports.line_plan.view'],
        ['production_reports.entry', 'Daily Entry', 'pencil-square', 'production_reports.dpr.view'],
        ['production_reports.upload', 'Upload Excel', 'upload', 'production_reports.upload.any'],
        ['production_reports.mail.index', 'Mail Recipients', 'envelope-at', 'production_reports.mail.manage'],
    ];
    if (! config('production.manual_entry')) {
        $items = array_filter($items, fn ($i) => $i[0] !== 'production_reports.entry');
    }
@endphp
<nav class="prd-tabs mb-3" aria-label="Production Reports">
    @foreach($items as [$route, $label, $icon, $perm])
        @if($u->can($perm))
            <a class="prd-tab {{ request()->routeIs($route) ? 'active' : '' }}" href="{{ route($route) }}" @if(request()->routeIs($route)) aria-current="page" @endif>
                <i class="bi bi-{{ $icon }}" aria-hidden="true"></i>{{ $label }}
            </a>
        @endif
    @endforeach
</nav>
@once
<style>
    .prd-tabs { display:flex; gap:4px; padding:4px; background:#fff; border:1px solid #e3e8f4; border-radius:12px; overflow-x:auto; scrollbar-width:thin; }
    .prd-tab { display:inline-flex; align-items:center; gap:7px; padding:7px 14px; border-radius:9px; font-size:13.5px; font-weight:600; color:#475569; text-decoration:none; white-space:nowrap; transition:background .15s, color .15s; }
    .prd-tab i { font-size:14px; color:#94a3b8; }
    .prd-tab:hover { background:#f1f5fb; color:#0f1b4d; }
    .prd-tab:hover i { color:#1f4e79; }
    .prd-tab.active { background:#eaf1ff; color:#1d4ed8; }
    .prd-tab.active i { color:#1d4ed8; }
    .prd-tab:focus-visible { outline:2px solid #2563eb; outline-offset:1px; }
</style>
@endonce
@include('production-reports._gaps')
