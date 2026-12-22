{{-- One filter bar for every Production Reports screen: month, up-to date, floor (and data source where it matters). --}}
@php
    $mStart = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $filters['month']);
    $showSource = $showSource ?? false;
    $showUpTo = $showUpTo ?? true;
    $showFloor = $showFloor ?? true;
    $upLabel = $upLabel ?? 'Up to date';
@endphp
<form method="GET" action="{{ route($route) }}" class="prd-filter prd-toolbar mb-3">
    <div class="prd-f-month"><x-month-picker :value="$filters['month']" :all="false" :small="true" /></div>
    @if($showUpTo)
        <div>
            <label for="fUpTo" class="form-label small fw-semibold mb-1">{{ $upLabel }}</label>
            <input id="fUpTo" type="date" name="up_to" value="{{ $filters['up_to'] }}" min="{{ $mStart->toDateString() }}" max="{{ $mStart->copy()->endOfMonth()->toDateString() }}" class="form-control" style="width:160px">
        </div>
    @endif
    @if($showFloor)
        <div>
            <label for="fFloor" class="form-label small fw-semibold mb-1">Floor</label>
            <select id="fFloor" name="floor" class="form-select" style="width:150px">
                <option value="">All floors</option>
                @foreach(\App\Support\ProductionFloors::options() as $k => $label)<option value="{{ $k }}" @selected(($filters['floor'] ?? null) === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
    @endif
    @if($showSource)
        <div>
            <label for="fSource" class="form-label small fw-semibold mb-1">Data source</label>
            <select id="fSource" name="source" class="form-select">
                @foreach($sources as $key => $label)<option value="{{ $key }}" @selected(($filters['source'] ?? 'any') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
    @endif
    <div class="prd-f-actions">
        <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
        <a href="{{ route($route) }}" class="btn btn-light border"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Latest</a>
    </div>
    @if(! empty($note))<span class="small text-muted ms-auto">{{ $note }}</span>@endif
</form>
@once
<style>
    .prd-toolbar { display:flex; flex-wrap:wrap; align-items:flex-end; gap:12px 16px; background:#fff; border:1px solid #e3e8f4; border-radius:12px; padding:10px 14px; }
    .prd-toolbar .form-label { font-size:11.5px; color:#5d6a89; text-transform:uppercase; letter-spacing:.04em; }
    .prd-toolbar .form-control, .prd-toolbar .form-select, .prd-toolbar .gx-mp-open, .prd-toolbar .gx-mp-step, .prd-toolbar .btn { height:38px; min-height:38px; font-size:13.5px; border-radius:9px; }
    .prd-toolbar .gx-mp-open { min-width:170px; padding-top:0; padding-bottom:0; }
    .prd-toolbar .btn { display:inline-flex; align-items:center; padding:0 14px; font-weight:600; }
    .prd-f-actions { display:flex; gap:8px; }
</style>
@endonce
