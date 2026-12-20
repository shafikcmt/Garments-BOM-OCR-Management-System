{{--
    Missing-data alert. Each person sees only the data they work with: on an
    entry page its own type, on the Overview every type they can open.
    Built by App\Services\ProductionDataGaps.
--}}
@php
    $gapScope = match (true) {
        request()->routeIs('production_reports.entry') => ['dpr'],
        request()->routeIs('production_reports.dhu', 'production_reports.dhu.*') => ['dhu'],
        request()->routeIs('production_reports.plan') => ['line_plan'],
        request()->routeIs('production_reports.shipment') => ['shipment'],
        request()->routeIs('production_reports.upload') => \App\Models\ProductionReportUpload::allowedTypes(auth()->user()),
        request()->routeIs('production_reports.index', 'production_reports.production', 'production_reports.days') => null,
        default => [],
    };
    $gaps = $gapScope === [] ? [] : app(\App\Services\ProductionDataGaps::class)->forUser(auth()->user(), $gapScope);
@endphp
@if($gaps)
    <div class="alert alert-warning py-2 px-3 mb-3" role="status">
        <div class="fw-semibold small mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Missing data</div>
        <ul class="list-unstyled small mb-0">
            @foreach($gaps as $type => $g)
                <li class="d-flex flex-wrap align-items-center gap-2 py-1">
                    <span class="fw-semibold">{{ $g['label'] }}:</span>
                    <span>{{ $g['message'] }}</span>
                    @if($g['days'])
                        <span class="text-muted">{{ implode(', ', array_slice($g['days'], 0, 6)) }}{{ count($g['days']) > 6 ? ' +'.(count($g['days']) - 6).' more' : '' }}</span>
                    @endif
                    @php $gapUrl = in_array($type, ['dpr', 'dhu'], true) && $g['raw_days'] ? route($g['route'], ['date' => $g['raw_days'][0]]) : route($g['route']); @endphp
                    @unless(request()->url() === strtok($gapUrl, '?') && ! $g['raw_days'])
                        <a href="{{ $gapUrl }}" class="btn btn-sm btn-outline-dark py-0 px-2"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>{{ $g['raw_days'] ? 'Enter '.$g['days'][0] : 'Open' }}</a>
                    @endunless
                </li>
            @endforeach
        </ul>
    </div>
@endif
