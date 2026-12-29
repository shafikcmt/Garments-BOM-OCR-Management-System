{{--
    Search and filters over Waiting for me, Approved by me and All Pending - the
    same row as the other requisition lists.

    Expects: $tab, $filters, $hasFilters, $typeCounts, $typeTotal, $sections, $statusLabels.
--}}
@php($tabQuery = $tab === 'mine' ? [] : ['tab' => $tab])
@include('store.stock.requisitions._type-tabs', ['route' => 'store.stock.requisitions.my-approvals', 'current' => $filters['type'] ?? '', 'counts' => $typeCounts, 'total' => $typeTotal])

<form method="GET" action="{{ route('store.stock.requisitions.my-approvals') }}" class="row g-3 gx-stock-filter mb-4">
    @foreach($tabQuery + array_filter(['type' => $filters['type'] ?? null]) as $name => $value)
        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
    @endforeach
    <div class="col-12 col-md-6 col-xl-3">
        <x-month-picker :value="$filters['month'] ?? ''" ajax="#reqRegion" />
    </div>
    @if($tab === 'done')
        <div class="col-6 col-md-3 col-xl-2">
            <label class="form-label" for="statusFilter">Status now</label>
            <select name="status" id="statusFilter" class="form-select">
                <option value="">All</option>
                @foreach($statusLabels as $value => $label)
                    <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
    @endif
    <div class="col-6 col-md-3 col-xl-2">
        <label class="form-label" for="sectionFilter">Section</label>
        <select name="section" id="sectionFilter" class="form-select js-searchable">
            <option value="">All</option>
            @foreach($sections as $s)
                <option value="{{ $s->id }}" @selected(($filters['section'] ?? null) == $s->id)>{{ $s->name }}</option>
            @endforeach
        </select>
    </div>
    <div class="col-12 col-md-6 col-xl">
        <label class="form-label" for="search">Search</label>
        <input type="text" name="search" id="search" value="{{ $filters['search'] ?? '' }}" class="form-control" placeholder="Requisition no, raised by, SKU or item">
    </div>
    <div class="col-12 col-md-auto gx-stock-filter-actions">
        <button class="btn btn-primary"><i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter</button>
        @if($hasFilters)
            <a href="{{ route('store.stock.requisitions.my-approvals', $tabQuery) }}" class="btn btn-outline-secondary"><i class="bi bi-x-lg me-1" aria-hidden="true"></i>Clear</a>
        @endif
    </div>
</form>
