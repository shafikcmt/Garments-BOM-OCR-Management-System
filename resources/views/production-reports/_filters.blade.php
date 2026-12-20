{{-- One filter bar for every Production Reports screen: month, up-to date, floor (and data source where it matters). --}}
@php
    $mStart = \Illuminate\Support\Carbon::createFromFormat('!Y-m', $filters['month']);
    $showSource = $showSource ?? false;
    $showUpTo = $showUpTo ?? true;
    $showFloor = $showFloor ?? true;
    $upLabel = $upLabel ?? 'Up to date';
@endphp
<form method="GET" action="{{ route($route) }}" class="prd-filter d-flex flex-wrap align-items-end gap-3 mb-3">
    <div><x-month-picker :value="$filters['month']" :all="false" /></div>
    @if($showUpTo)
        <div>
            <label for="fUpTo" class="form-label small mb-1">{{ $upLabel }}</label>
            <input id="fUpTo" type="date" name="up_to" value="{{ $filters['up_to'] }}" min="{{ $mStart->toDateString() }}" max="{{ $mStart->copy()->endOfMonth()->toDateString() }}" class="form-control" style="min-height:42px;width:170px">
        </div>
    @endif
    @if($showFloor)
        <div>
            <label for="fFloor" class="form-label small mb-1">Floor</label>
            <select id="fFloor" name="floor" class="form-select" style="min-height:42px;width:150px">
                <option value="">All floors</option>
                @foreach(\App\Support\ProductionFloors::options() as $k => $label)<option value="{{ $k }}" @selected(($filters['floor'] ?? null) === $k)>{{ $label }}</option>@endforeach
            </select>
        </div>
    @endif
    @if($showSource)
        <div>
            <label for="fSource" class="form-label small mb-1">Data source</label>
            <select id="fSource" name="source" class="form-select" style="min-height:42px">
                @foreach($sources as $key => $label)<option value="{{ $key }}" @selected(($filters['source'] ?? 'any') === $key)>{{ $label }}</option>@endforeach
            </select>
        </div>
    @endif
    <button class="btn btn-primary" style="min-height:42px"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Apply</button>
    <a href="{{ route($route) }}" class="btn btn-outline-secondary" style="min-height:42px"><i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Latest</a>
    @if(! empty($note))<span class="small text-muted ms-auto">{{ $note }}</span>@endif
</form>
