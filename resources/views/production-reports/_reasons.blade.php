{{-- Donut of the zero-output reasons with the count and estimated loss of each. Needs $m (ProductionMachineService::build) --}}
<div class="mx-donut">
    {!! \App\Support\ProductionCharts::donut($m) !!}
    <div>
        @foreach($m['reasons'] as $r)
            <div class="mx-item mx-kv"><span><span class="mx-sq" style="background:{{ $r['color'] }}"></span>{{ $r['name'] }}<br><span class="mx-sub ms-3">about {{ number_format($r['loss']) }} pcs lost, {{ $r['lines'] }} {{ $r['lines'] === 1 ? 'line' : 'lines' }}</span></span><span class="text-nowrap"><b>{{ $r['count'] }}</b> <span class="mx-sub">({{ $r['share'] }}%)</span></span></div>
        @endforeach
        <div class="mx-sub mt-2">Total estimated loss {{ number_format($m['kpi']['loss']) }} pcs, at {{ number_format($m['kpi']['avg']) }} pcs per running line a day.</div>
    </div>
</div>
