{{-- The shared top of every Payment Requests screen: one title, one tab bar.
     Pass 'active' (a key of App\Support\PraTabs). A tab with a matching
     [data-pra-pane] on the same page switches without a reload. --}}
@php $praTabs = \App\Support\PraTabs::for(auth()->user()); @endphp
@role('admin')
    <x-breadcrumb :items="[
        ['label' => 'Admin', 'url' => route('admin.dashboard')],
        ['label' => 'Payment Requests'],
        ['label' => $praTabs[$active]['label'] ?? 'Payment Requests'],
    ]" />
@endrole
<div class="pra-head">
    <h1 class="pra-head-title">Payment Requests</h1>
    @if(count($praTabs) > 1)
        <nav class="pra-tabs" aria-label="Payment request sections">
            @foreach($praTabs as $key => $tab)
                <a href="{{ $tab['url'] }}" data-pra-tab="{{ $key }}" class="pra-tab" @if($key === $active) aria-current="page" @endif>
                    <i class="bi {{ $tab['icon'] }}" aria-hidden="true"></i>{{ $tab['label'] }}
                    @if($tab['badge'] > 0)<span class="pra-tab-badge">{{ $tab['badge'] > 99 ? '99+' : $tab['badge'] }}<span class="visually-hidden"> waiting</span></span>@endif
                </a>
            @endforeach
        </nav>
    @endif
</div>
