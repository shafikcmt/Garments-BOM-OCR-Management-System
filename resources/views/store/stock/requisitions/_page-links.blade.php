{{--
    The buttons at the top right of every requisition page: jump to another
    requisition page, or raise a requisition. The same row everywhere, without the
    page you are on. A button shows only to someone its page would open for; the
    routes and controllers are the guard.

    Expects: $current ('index' | 'final' | 'approvals' | 'department' | 'requirement' | 'report' | 'category').
    Optional: $tabs (default true) - false on a page without the tab row, which then
    gets All Requisitions and Requisition Approvals here; $raise (default true) - the two New buttons;
    $monthQuery - ['month' => 'Y-m'] to carry between Monthly Report and Category Summary.
--}}
@php
    $linkUser = auth()->user();
    $R = \App\Models\PurchaseRequisition::class;
    $storeDesk = $R::worksStoreDesk($linkUser);
    $pageLinks = array_filter([
        'index' => ! ($tabs ?? true) ? [route('store.stock.requisitions.index'), 'bi-list-ul', $R::listLabelFor($linkUser)] : null,
        'approvals' => ! ($tabs ?? true) ? [route('store.stock.requisitions.my-approvals'), 'bi-inbox', 'Requisition Approvals'] : null,
        'report' => $storeDesk ? [route('store.stock.requisitions.report', $monthQuery ?? []), 'bi-calendar3', 'Monthly Report'] : null,
        'category' => $R::canViewCategorySummary($linkUser) ? [route('store.stock.requisitions.category-summary', $monthQuery ?? []), 'bi-pie-chart', 'Category Summary'] : null,
        'progress' => $storeDesk ? [route('store.purchase-progress.index', $monthQuery ?? []), 'bi-signpost-split', 'Requisition to PO Report'] : null,
        'window' => $storeDesk && \App\Http\Controllers\Store\RequisitionWindowController::canManage($linkUser)
            ? [route('store.stock.requisitions.window.edit'), 'bi-calendar-check', 'Monthly Window'] : null,
        'final' => $storeDesk ? [route('store.stock.requisitions.index', ['level' => 'final']), 'bi-files', 'Final Requisitions'] : null,
        'stock' => \App\Http\Controllers\Store\DepartmentStockController::canOpen($linkUser)
            ? [route('store.stock.department-stock'), 'bi-diagram-3', 'Department Stock'] : null,
    ]);
    unset($pageLinks[$current]);
@endphp
@foreach($pageLinks as [$url, $icon, $label])
    <a href="{{ $url }}" class="btn btn-outline-secondary"><i class="bi {{ $icon }} me-1" aria-hidden="true"></i>{{ $label }}</a>
@endforeach
{{-- Everyone raises the same two kinds, the Store included: Monthly is merged by the
     Store with the month's others; Individual is a one-off that is not merged. A Final
     Requisition is only made by merging. One form covers one item or many. --}}
@if(($raise ?? true) && $R::canRaise($linkUser))
    <a href="{{ route('store.stock.requisitions.create', ['type' => 'individual']) }}" class="btn btn-outline-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Individual Requisition
    </a>
    <a href="{{ route('store.stock.requisitions.create', ['type' => 'monthly']) }}" class="btn btn-primary">
        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>New Monthly Requisition
    </a>
@endif
