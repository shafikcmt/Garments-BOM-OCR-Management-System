{{-- A small bar with its percentage, coloured by status. $v: % of plan or null. --}}
@if($v === null)<span class="dy-m">—</span>@else<span class="dy-bar mx-tone {{ \App\Services\ProductionOverviewService::status($v)[1] }}"><span><i style="width:{{ min(100, $v) }}%"></i></span><b>{{ $p($v) }}</b></span>@endif
