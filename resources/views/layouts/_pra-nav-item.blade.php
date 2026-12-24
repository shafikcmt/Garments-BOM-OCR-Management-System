{{-- $praEntry comes from App\Support\PraTabs::menuEntry(), set at the top of the sidebar. --}}
@if($praEntry)
    <li class="sidebar-item">
        <a href="{{ $praEntry['url'] }}" class="sidebar-nav-link {{ $praEntry['active'] ? 'is-active' : '' }}">
            <span class="sidebar-link-main">
                <span class="sidebar-icon"><i class="bi {{ $praEntry['icon'] }}" aria-hidden="true"></i></span>
                <span class="sidebar-link-text">{{ $praEntry['label'] }}</span>
            </span>
            @if($praEntry['badge'] > 0)
                <span class="badge rounded-pill bg-danger">{{ $praEntry['badge'] > 99 ? '99+' : $praEntry['badge'] }}</span>
            @endif
        </a>
    </li>
@endif
