{{-- Production Reports section links. Each one appears only if the user holds its permission. --}}
@php
    $u = auth()->user();
    $items = [
        ['production_reports.index', 'Overview', 'speedometer2', 'production_reports.view'],
        ['production_reports.production', 'Sewing', 'scissors', 'production_reports.view'],
        ['production_reports.dhu', 'DHU Quality', 'shield-check', 'production_reports.dhu.view'],
        ['production_reports.shipment', 'Shipment', 'truck', 'production_reports.shipment.view'],
        ['production_reports.days', 'Day Details', 'calendar-day', 'production_reports.view'],
        ['production_reports.plan', 'Line Plan', 'calendar3', 'production_reports.line_plan.view'],
        ['production_reports.entry', 'Daily Entry', 'pencil-square', 'production_reports.dpr.view'],
        ['production_reports.upload', 'Upload Excel', 'upload', 'production_reports.upload.any'],
        ['production_reports.mail.index', 'Mail Recipients', 'envelope-at', 'production_reports.mail.manage'],
    ];
@endphp
<ul class="nav nav-pills gap-2 mb-3">
    @foreach($items as [$route, $label, $icon, $perm])
        @if($u->can($perm))
            <li class="nav-item">
                <a class="nav-link py-1 px-3 {{ request()->routeIs($route) ? 'active' : 'border bg-white text-body' }}" href="{{ route($route) }}">
                    <i class="bi bi-{{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}
                </a>
            </li>
        @endif
    @endforeach
</ul>
@include('production-reports._gaps')
