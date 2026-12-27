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
        request()->routeIs('production_reports.machine') => ['machine'],
        request()->routeIs('production_reports.upload') => \App\Models\ProductionReportUpload::allowedTypes(auth()->user()),
        request()->routeIs('production_reports.index', 'production_reports.production', 'production_reports.days') => null,
        default => [],
    };
    $gaps = $gapScope === [] ? [] : app(\App\Services\ProductionDataGaps::class)->forUser(auth()->user(), $gapScope);
@endphp
@if($gaps)
    <div class="prd-gaps mb-3" role="status">
        <div class="prd-gaps-h"><i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>Missing data</div>
        <div class="prd-gaps-list">
            @foreach($gaps as $type => $g)
                <div class="prd-gap">
                    <span class="prd-gap-l">{{ $g['label'] }}</span>
                    <span class="prd-gap-m">{{ $g['message'] }}</span>
                    @if($g['days'])
                        <span class="prd-gap-days">@foreach(array_slice($g['days'], 0, 6) as $day)<span>{{ $day }}</span>@endforeach @if(count($g['days']) > 6)<span>+{{ count($g['days']) - 6 }} more</span>@endif</span>
                    @endif
                    @php $gapUrl = in_array($type, ['dpr', 'dhu'], true) && $g['raw_days'] ? route($g['route'], ['date' => $g['raw_days'][0]]) : route($g['route']); @endphp
                    @if($type === 'machine' || ! config('production.manual_entry'))
                        @if(\App\Models\ProductionReportUpload::mayUpload(auth()->user(), $type) && ! request()->routeIs('production_reports.upload'))
                            <a href="{{ route('production_reports.upload', ['type' => $type]) }}" class="btn btn-sm prd-gap-btn"><i class="bi bi-upload me-1" aria-hidden="true"></i>Upload Excel</a>
                        @endif
                    @elseif(! (request()->url() === strtok($gapUrl, '?') && ! $g['raw_days']))
                        <a href="{{ $gapUrl }}" class="btn btn-sm prd-gap-btn"><i class="bi bi-pencil-square me-1" aria-hidden="true"></i>{{ $g['raw_days'] ? 'Enter '.$g['days'][0] : 'Open' }}</a>
                    @endif
                    @if(in_array($type, ['dpr', 'dhu'], true) && $g['raw_days'] && auth()->user()->can('production_reports.line_plan.create'))
                        <a href="{{ route('production_reports.plan', ['month' => substr($g['raw_days'][0], 0, 7), 'off_date' => $g['raw_days'][0]]) }}#off-days" class="btn btn-sm prd-gap-btn"><i class="bi bi-calendar-x me-1" aria-hidden="true"></i>{{ $g['days'][0] }} was an off day</a>
                    @endif
                </div>
            @endforeach
        </div>
    </div>
    @once
    <style>
        .prd-gaps { display:flex; gap:14px; align-items:flex-start; background:#fffaf0; border:1px solid #f6dfa8; border-left:4px solid #f59e0b; border-radius:12px; padding:10px 14px; }
        .prd-gaps-h { display:flex; align-items:center; gap:7px; font-size:13px; font-weight:700; color:#8a5a00; white-space:nowrap; padding-top:3px; }
        .prd-gaps-list { flex:1; display:flex; flex-direction:column; gap:6px; min-width:0; }
        .prd-gap { display:flex; flex-wrap:wrap; align-items:center; gap:6px 10px; font-size:13px; color:#5b4310; }
        .prd-gap-l { font-weight:700; color:#3d2c05; }
        .prd-gap-days { display:inline-flex; flex-wrap:wrap; gap:4px; }
        .prd-gap-days span { font-size:12px; font-weight:600; background:#fff; border:1px solid #f1d79a; color:#7a4d00; border-radius:999px; padding:1px 8px; }
        .prd-gap-btn { font-size:12px; font-weight:600; padding:2px 10px; border-radius:8px; background:#fff; border:1px solid #d9b25c; color:#5b4310; }
        .prd-gap-btn:hover { background:#f59e0b; border-color:#f59e0b; color:#fff; }
        @media (max-width: 767px) { .prd-gaps { flex-direction:column; gap:6px; } }
    </style>
    @endonce
@endif
