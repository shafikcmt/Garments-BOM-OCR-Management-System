{{--
    Department Stock, under General Stock in the sidebar, next to Purchase
    Requisition. Shown to whoever the page itself opens for (a department
    person, the Store side, Admin, Management), so the link is never offered
    to somebody who would be refused.
--}}
@if(\App\Http\Controllers\Store\DepartmentStockController::canOpen(auth()->user()))
    <li class="sidebar-item">
        <a href="{{ route('store.stock.department-stock') }}" class="sidebar-nav-link {{ request()->routeIs('store.stock.department-stock') ? 'is-active' : '' }}">
            <span class="sidebar-link-main">
                <span class="sidebar-icon"><i class="bi bi-diagram-3" aria-hidden="true"></i></span>
                <span class="sidebar-link-text">Department Stock</span>
            </span>
        </a>
    </li>
@endif
