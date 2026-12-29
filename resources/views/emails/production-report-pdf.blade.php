{{--
    The production report as an A4 landscape PDF, attached to the daily mail.
    Page 1 to 3 are the whole factory for the month so far, page 2 comparing the styles; the day itself comes
    after, on page 4. Page 5 holds the full tables. Plain tables only: the PDF writer has no flex or grid.
--}}
@php
    $chart = \App\Support\ProductionCharts::class;
    $o = $s['overview']; $m = $o['machine']; $says = $o['says']; $cards = $s['cards']; $t = $s['today']; $sew = $o['sewing'];
    $n = fn ($v) => number_format((float) $v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $statusOf = fn ($pct) => \App\Services\ProductionOverviewService::status($pct)[1];
    $ink = ['success' => '#0b6b4a', 'warning' => '#8a5a00', 'danger' => '#b42318', 'secondary' => '#475569'];
    $soft = ['success' => '#e8f6ee', 'warning' => '#fff4dd', 'danger' => '#fdecec', 'secondary' => '#f1f4f9'];
    $img = fn (string $svg, int $w, int $h) => $chart::image($svg, $w, $h);
    $short = fn ($v, $len) => \Illuminate\Support\Str::limit((string) $v, $len);
    $day = \Carbon\Carbon::parse($s['date'])->format('d M Y');
    $bar = fn ($pct, $color, $height = 8) => '<table class="bar"><tr>'.($pct > 0 ? '<td style="width:'.max(1, round(min(100, $pct))).'%;height:'.$height.'px;background:'.$color.'"></td>' : '').($pct < 100 ? '<td style="height:'.$height.'px;background:#e8edf7"></td>' : '').'</tr></table>';
    $legend = fn (array $items) => '<div class="leg">'.collect($items)->map(fn ($c, $l) => '<span class="sq" style="background:'.$c.'">&nbsp;&nbsp;&nbsp;</span> '.e($l))->implode('&nbsp;&nbsp;&nbsp;&nbsp;').'</div>';
    $effLegend = ['All lines (DPR)' => $chart::BLUE] + ($m['has_data'] ? ['Running lines (Excel)' => $chart::ORANGE] : ['Plan (dashed)' => $chart::GREY]);
    $statusLegend = ['On track, 95%+' => $chart::STATUS['success'], 'Watch, 85–95%' => $chart::STATUS['warning'], 'Behind' => $chart::STATUS['danger']];
    // Two tables side by side when there are many lines.
    $lineHalves = collect($s['all_lines'])->chunk(max(1, (int) ceil(count($s['all_lines']) / 2)));
    $sty = $o['styles']; $top = 8;
    // One bar per number, the biggest styles by plan or by order first.
    $styleRows = fn (string $by, callable $bars) => $sty['rows']->whereNotNull($by)->sortByDesc($by)->take($top)->map(fn ($r) => ['name' => $r['style'], 'bars' => $bars($r)])->values()->all();
    $one = fn ($v, string $color, string $label) => ['value' => $v, 'color' => $color, 'label' => $label];
    $planRows = $sty['rows']->whereNotNull('plan')->take($top);
    $pages = [
        'month' => 'Humana Apparels, Whole Factory: '.$o['month_label'], 'styles' => 'Style-wise Comparison', 'stops' => $m['has_data'] ? 'Stoppages, Floors and Shipments' : 'Floors and Shipments',
        'lines' => 'Line Performance and Production of the Day', 'tables' => 'Daily and Line Details',
    ];
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Daily Production Report</title><style>
    @page { margin:22px 30px 34px; }
    body { font-family:Helvetica, Arial, sans-serif; font-size:11.5px; color:#1b2b4f; margin:0; }
    table { border-collapse:collapse; width:100%; } td, th { vertical-align:top; padding:0; text-align:left; font-weight:normal; }
    .page { page-break-after:always; } .page.last { page-break-after:auto; }
    .head { border-bottom:3px solid #1f5fa8; margin-bottom:10px; } .head td { vertical-align:bottom; padding-bottom:6px; } .head h1 { font-size:20px; margin:1px 0 0; color:#0f1b4d; }
    h2 { font-size:14px; margin:0 0 2px; color:#0f1b4d; } .sub { color:#5d6a89; } .say { color:#34456b; margin:0 0 5px; } .r { text-align:right; } b { color:#0f1b4d; }
    .foot { position:fixed; bottom:-22px; left:0; right:0; font-size:10.5px; color:#5d6a89; }
    .gap { width:10px; } .wide { width:22px; }
    .glance { background:#eef3fc; border-radius:9px; padding:8px 12px; color:#34456b; font-size:11px; } .glance .v { font-size:16.5px; font-weight:bold; color:#0f1b4d; margin:2px 0; } .dot { font-size:13px; line-height:1; }
    .box { border:1px solid #e3e8f4; border-radius:9px; padding:8px 10px; } .box td { vertical-align:middle; } .box .v { font-size:17px; font-weight:bold; color:#0f1b4d; } .box .l { font-weight:bold; color:#334155; }
    .pill { font-size:9.5px; font-weight:bold; border-radius:8px; padding:1px 6px; }
    .bar { table-layout:auto; margin:4px 0; } .bar td { padding:0; line-height:0; font-size:0; }
    .leg { font-size:11px; color:#4b5778; margin-bottom:3px; } .sq { font-size:7px; }
    .item { border-bottom:1px solid #eef1f7; padding:5px 0; }
    .num td, .num th { padding:3px 5px; border-bottom:1px solid #f0f3f9; white-space:nowrap; font-size:11.2px; } .num th { color:#5d6a89; border-bottom:1px solid #cfd9ec; } .num .tot td { font-weight:bold; border-top:1px solid #cfd9ec; color:#0f1b4d; }
</style></head><body>
<div class="foot"><table><tr><td>On track 95% of plan or more, Watch 85–95%, Behind below 85%. Sent automatically by HAPL Threadloop.</td></tr></table></div>

@foreach($pages as $page => $title)
<div class="page {{ $loop->last ? 'last' : '' }}">
<table class="head"><tr><td><div class="sub">Humana Apparels · Daily Production Report</div><h1>{{ $title }}</h1></td>
    <td class="r sub">{{ $s['date_label'] }} · Month so far: {{ $o['range_label'] }}<br>@if($m['has_data'])Machine Efficiency data to {{ $m['last_label'] }} · @endif Page {{ $loop->iteration }} of {{ count($pages) }}</td></tr></table>

@if($page === 'month')
    <table style="margin-bottom:10px"><tr>
        @foreach($o['glance'] as $g)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="24%"><div class="glance"><span class="dot" style="color:{{ $chart::STATUS[$g['tone']] }}">●</span> <b>{{ $g['label'] }}</b><div class="v">{{ $g['value'] }}</div>{{ $g['sub'] }}</div></td>
        @endforeach
    </tr></table>

    <table style="margin-bottom:10px"><tr>
        @foreach($cards['tiles'] as $k)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="15.8%"><div class="box" style="height:98px">
                <table><tr><td class="l">{{ $k['label'] }}</td><td class="r">@if($k['has'])<span class="pill" style="color:{{ $ink[$k['tone']] }};background:{{ $soft[$k['tone']] }}">{{ $k['status'] }}</span>@endif</td></tr></table>
                @if(! $k['has'])
                    <div class="v" style="color:#94a3b8;margin-top:8px">No data</div>
                @elseif($k['pct'])
                    <table style="margin-top:5px"><tr><td><div class="v">{{ $k['value'] }}</div><div class="sub">{{ $k['of'] }}</div></td><td width="46">{!! $img($chart::ring((float) $k['pct'], $chart::STATUS[$k['tone']]), 46, 46) !!}</td></tr></table>
                    <div style="margin-top:4px;color:{{ $k['delta_tone'] === 'neg' ? '#b42318' : '#0b6b4a' }}">{{ $k['delta'] }}</div>
                @else
                    <table style="margin-top:4px"><tr><td class="v">{{ $k['value'] }}</td><td class="r sub">{{ $k['of'] }}</td></tr></table>
                    {!! $bar($k['bar'], $k['key'] === 'efficiency' ? $chart::BLUE : $chart::STATUS[$k['tone']], 6) !!}
                    @if($k['running'] ?? null)
                        <table><tr><td>Running lines<br><span class="sub">target {{ $k['running']['target'] }}</span></td><td class="r"><b style="font-size:14px">{{ $k['running']['value'] }}</b></td></tr></table>
                        {!! $bar($k['running']['bar'], $chart::ORANGE, 6) !!}
                    @else
                        <div class="sub">{{ $k['delta'] }}</div>
                    @endif
                @endif
            </div></td>
        @endforeach
    </tr></table>

    <table style="margin-bottom:12px"><tr>
        @foreach($cards['stats'] as $st)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="24%"><div class="box"><table><tr><td><span class="sub">{{ $st['label'] }}</span><br><span style="color:{{ ['neg' => '#b42318', 'pos' => '#0b6b4a'][$st['sub_tone']] ?? '#5d6a89' }}">{{ $st['sub'] }}</span></td><td class="r v">{{ $st['value'] }}</td></tr></table></div></td>
        @endforeach
    </tr></table>

    <table><tr>
        <td width="49%"><h2>Daily Sewing Output</h2><p class="say">{{ $says['output'] }}</p>{!! $legend(['Output' => $chart::BLUE, 'Plan (dashed)' => $chart::GREY]) !!}{!! $img($chart::output($o['daily'], 520, 300), 520, 300) !!}</td>
        <td class="wide"></td>
        <td><h2>Daily Efficiency</h2><p class="say">{{ $says['efficiency'] }}</p>{!! $legend($effLegend) !!}{!! $img($chart::efficiency($o['daily'], $m, 520, 300), 520, 300) !!}</td>
    </tr></table>
@elseif($page === 'styles')
    @php
        $light = '#8fb4e0';
        $styleCharts = [
            ['Sewing Plan and Output, pcs', $sty['says']['output'], ['Plan' => $chart::GREY, 'Output' => $chart::BLUE], $styleRows('plan', fn ($r) => [$one($r['plan'], $chart::GREY, $n($r['plan'])), $one($r['output'], $chart::BLUE, $n($r['output']).($r['pct'] === null ? '' : ' ('.round($r['pct']).'%)'))])],
            ['Order, Packed and Shipped, pcs', $sty['says']['ship'], ['Order' => $chart::GREY, 'Packed' => $light, 'Shipped' => $chart::BLUE], $styleRows('order', fn ($r) => [$one($r['order'], $chart::GREY, $n($r['order'])), $one($r['pack'], $light, $n($r['pack'])), $one($r['ship'], $chart::BLUE, $n($r['ship']))])],
            [$m['has_data'] ? 'Efficiency of Running Lines, target '.$p($m['target']) : 'Efficiency', $sty['says']['eff'], [], $planRows->whereNotNull('eff')->map(fn ($r) => ['name' => $r['style'], 'bars' => [$one($r['eff'], $chart::BLUE, $p($r['eff']))]])->values()->all()],
            ['DHU, target '.$p($o['dhu']['target']), $sty['says']['dhu'], ['Within target' => $chart::STATUS['success'], 'Watch' => $chart::STATUS['warning'], 'High' => $chart::STATUS['danger']], $planRows->whereNotNull('dhu')->map(fn ($r) => ['name' => $r['style'], 'bars' => [$one($r['dhu'], $chart::STATUS[\App\Services\ProductionQualityShipmentService::dhuTone($r['dhu'])], $p($r['dhu']))]])->values()->all()],
        ];
        $styleCharts = array_values(array_filter($styleCharts, fn ($c) => $c[3] !== []));
    @endphp
    @foreach(array_chunk($styleCharts, 2) as $pair)
        @php $ch = $loop->first ? 200 : 125; @endphp
        <table style="margin-bottom:8px"><tr>
            @foreach($pair as [$title2, $say, $keys, $data])
                @unless($loop->first)<td class="wide"></td>@endunless
                <td width="49%"><h2>{{ $title2 }}</h2><p class="say">{{ $say }}</p>{!! $keys ? $legend($keys) : '' !!}{!! $img($chart::rows($data, $title2, 520, $ch), 520, $ch) !!}</td>
            @endforeach
            @if(count($pair) === 1)<td class="wide"></td><td></td>@endif
        </tr></table>
    @endforeach
    <table class="num"><tr><th>Style</th><th>Buyer</th><th class="r">Plan</th><th class="r">Output</th><th class="r">%</th><th class="r">Lines</th><th class="r">Zero days</th><th class="r">Eff.</th><th class="r">DHU</th><th class="r">Order</th><th class="r">Packed</th><th class="r">Shipped</th><th class="r">Left to ship</th></tr>
        @foreach($sty['rows']->take($top) as $r)<tr><td><b>{{ $short($r['style'], 34) }}</b></td><td>{{ $short($r['buyer'] ?? '—', 20) }}</td>
            @foreach([$r['plan'], $r['output']] as $v)<td class="r">{{ $v === null ? '—' : $n($v) }}</td>@endforeach
            <td class="r" style="font-weight:bold;color:{{ $ink[$statusOf($r['pct'])] }}">{{ $p($r['pct']) }}</td><td class="r">{{ $r['lines'] ?? '—' }}</td><td class="r">{{ $r['zero'] ?? '—' }}</td><td class="r">{{ $p($r['eff']) }}</td><td class="r">{{ $p($r['dhu']) }}</td>
            @foreach([$r['order'], $r['pack'], $r['ship'], $r['left']] as $v)<td class="r">{{ $v === null ? '—' : $n($v) }}</td>@endforeach</tr>@endforeach
    </table>
    <div class="sub" style="margin-top:4px">The biggest styles by plan are shown (by order in the shipment chart). A dash means that upload has no row for the style.@if($sty['rows']->count() > $top) All {{ $sty['rows']->count() }} styles are in the Excel, sheet Styles.@endif</div>
@elseif($page === 'stops')
    @if($m['has_data'] && $m['kpi']['zero'] > 0)
        <table style="margin-bottom:12px"><tr>
            <td width="49%"><h2>Zero-output Reasons, {{ $m['range_label'] }}</h2><p class="say">{{ $says['reasons'] }}</p>
                <table><tr><td width="180" style="vertical-align:middle">{!! $img($chart::donut($m, 165), 165, 165) !!}</td><td style="vertical-align:middle">
                    @foreach(collect($m['reasons'])->take(6) as $r)
                        <div class="item"><table><tr><td><span class="sq" style="background:{{ $r['color'] }}">&nbsp;&nbsp;&nbsp;</span> <b>{{ $r['name'] }}</b><br><span class="sub">about {{ $n($r['loss']) }} pcs lost, {{ $r['lines'] }} {{ $r['lines'] === 1 ? 'line' : 'lines' }}</span></td><td class="r" width="70"><b>{{ $r['count'] }}</b> <span class="sub">({{ $r['share'] }}%)</span></td></tr></table></div>
                    @endforeach
                    <div class="sub" style="margin-top:5px">Total estimated loss {{ $n($m['kpi']['loss']) }} pcs, about {{ $n($m['kpi']['loss_day']) }} a day.</div>
                </td></tr></table></td>
            <td class="wide"></td>
            <td><h2>Zero-output Lines per Day, {{ $m['range_label'] }}</h2><p class="say">{{ $says['stopped'] }}</p>{!! $img($chart::stopped($m, 520, 195), 520, 195) !!}{!! $legend(collect($m['reasons'])->take(4)->mapWithKeys(fn ($r) => [$r['name'] => $r['color']])->all()) !!}</td>
        </tr></table>
    @endif
    <table><tr>
        <td width="32%"><h2>Floor-wise Performance</h2><p class="say">{{ $says['floors'] }}</p>
            @foreach($cards['floors'] as $f)
                <div class="item"><table><tr><td><b>{{ $f['label'] }}</b> <span class="sub">{{ $f['range'] }}</span></td><td class="r"><b>{{ $f['pct'] }}</b> <span class="pill" style="color:{{ $ink[$f['tone']] }};background:{{ $soft[$f['tone']] }}">{{ $f['status'] }}</span></td></tr></table>
                    {!! $bar($f['bar'], $chart::STATUS[$f['tone']]) !!}<span class="sub">{{ $f['output'] }} of {{ $f['plan'] }} pcs · {{ $f['zero'] }} zero days<br>Efficiency {{ $f['eff'] }}, plan {{ $f['eff_plan'] }}@if($f['run_eff']) · running lines {{ $f['run_eff'] }}@endif @if($f['reason'])<br>Main stop reason: {{ $short($f['reason'], 40) }}@endif</span></div>
            @endforeach</td>
        <td class="wide"></td>
        <td width="32%"><h2>Upcoming Shipments</h2>
            @if($o['ship']['by_date']->isEmpty())
                <p class="say">{{ $o['ship']['has'] ? 'No more ex-factory dates this month.' : 'Shipment Plan is not uploaded.' }}</p>
            @else
                <p class="say">{{ $says['shipment'] }}</p>
                @foreach($o['ship']['by_date']->take(5) as $sd)
                    <div class="item"><table><tr><td><b>{{ $sd['label'] }}</b></td><td class="r"><b>{{ $p($sd['pack_pct']) }}</b> <span class="sub">packed</span></td></tr></table>
                        {!! $bar($sd['pack_pct'] ?? 0, $chart::STATUS[$statusOf($sd['pack_pct'])]) !!}<span class="sub">{{ $n($sd['pack']) }} of {{ $n($sd['order']) }} pcs packed · {{ $n($sd['left']) }} left</span></div>
                @endforeach
            @endif</td>
        <td class="wide"></td>
        <td><h2>Needs Attention</h2>
            @forelse($o['attention'] as $a)<div class="item"><span style="color:{{ $a['level'] === 'danger' ? '#dc2626' : '#f59e0b' }}">●</span> {{ $a['text'] }}</div>@empty<p class="say">Nothing urgent.</p>@endforelse</td>
    </tr></table>
@elseif($page === 'lines')
    <h2>Line Achievement This Month, % of plan</h2><p class="say">{{ $says['lines'] }}</p>{!! $legend($statusLegend) !!}{!! $img($chart::achievement($o['lines'], 1060, 225), 1060, 225) !!}
    <h2 style="margin-top:12px">Line-wise Production Today, {{ $day }}</h2>
    <p class="say">Output <b>{{ $n($t['output']) }}</b> of {{ $n($t['dpr_plan']) }} ({{ $p($t['pct']) }}), {{ $t['running'] }} running lines, {{ $t['zero'] }} zero-output lines, DHU {{ $p($s['dhu_today']['dhu'] ?? null) }}. {{ $says['last_day'] }}</p>
    <table><tr>
        @foreach($lineHalves as $half)
            @unless($loop->first)<td class="wide"></td>@endunless
            <td width="49%"><table class="num"><tr><th>Line</th><th>Style</th><th class="r">Plan</th><th class="r">Output</th><th class="r">%</th><th>Zero-output reason</th></tr>
                @foreach($half as $l)<tr><td>{{ $l['line'] }}</td><td>{{ $short($l['style'], 24) }}</td><td class="r">{{ $n($l['plan']) }}</td><td class="r" @if(! $l['output']) style="color:#b42318;font-weight:bold" @endif>{{ $n($l['output']) }}</td><td class="r" style="color:{{ $ink[$statusOf($l['pct'])] }}">{{ $p($l['pct']) }}</td><td class="sub">{{ $short($l['reason'], 28) }}</td></tr>@endforeach
            </table></td>
        @endforeach
    </tr></table>
@else
    <table><tr>
        <td width="45%"><h2>Daily Production This Month</h2>
            <table class="num"><tr><th>Date</th><th class="r">Plan</th><th class="r">Output</th><th class="r">%</th><th class="r">Running</th><th class="r">Zero</th><th class="r">Eff.</th>@if($m['has_data'])<th class="r">Running eff.</th>@endif</tr>
                @foreach($o['daily'] as $r)<tr><td>{{ $r['label'] }}</td><td class="r">{{ $n($r['dpr_plan']) }}</td><td class="r">{{ $n($r['output']) }}</td><td class="r" style="font-weight:bold;color:{{ $ink[$statusOf($r['pct'])] }}">{{ $p($r['pct']) }}</td><td class="r">{{ $r['running'] }}</td><td class="r">{{ $r['zero'] }}</td><td class="r">{{ $p($r['eff']) }}</td>@if($m['has_data'])<td class="r">{{ $p($m['daily'][$r['date']]['eff'] ?? null) }}</td>@endif</tr>@endforeach
                <tr class="tot"><td>Total</td><td class="r">{{ $n($sew['plan']) }}</td><td class="r">{{ $n($sew['output']) }}</td><td class="r">{{ $p($sew['pct']) }}</td><td></td><td class="r">{{ $sew['zero'] }}</td><td class="r">{{ $p($sew['eff']) }}</td>@if($m['has_data'])<td class="r">{{ $p($m['kpi']['eff']) }}</td>@endif</tr>
            </table></td>
        <td class="wide"></td>
        <td><h2>Line-wise Production This Month</h2>
            <table class="num"><tr><th>Line</th><th class="r">Plan</th><th class="r">Output</th><th class="r">%</th><th class="r">Run days</th><th class="r">Zero</th><th class="r">Changes</th><th class="r">Avg / day</th><th class="r">Eff.</th>@if($m['has_data'])<th class="r">Running eff.</th>@endif</tr>
                @foreach($o['lines'] as $l)<tr><td>{{ $l['line'] }}</td><td class="r">{{ $n($l['plan']) }}</td><td class="r">{{ $n($l['output']) }}</td><td class="r" style="font-weight:bold;color:{{ $ink[$statusOf($l['pct'])] }}">{{ $p($l['pct']) }}</td><td class="r">{{ $l['run'] }}</td><td class="r">{{ $l['zero'] }}</td><td class="r">{{ $l['changes'] }}</td><td class="r">{{ $n($l['avg']) }}</td><td class="r">{{ $p($l['eff']) }}</td>@if($m['has_data'])<td class="r">{{ $p($m['lines'][$l['line']]['eff'] ?? null) }}</td>@endif</tr>@endforeach
                <tr class="tot"><td>Total</td><td class="r">{{ $n($sew['plan']) }}</td><td class="r">{{ $n($sew['output']) }}</td><td class="r">{{ $p($sew['pct']) }}</td><td></td><td class="r">{{ $sew['zero'] }}</td><td class="r">{{ $sew['changes'] }}</td><td class="r">{{ $n($sew['avg_line']) }}</td><td class="r">{{ $p($sew['eff']) }}</td>@if($m['has_data'])<td class="r">{{ $p($m['kpi']['eff']) }}</td>@endif</tr>
            </table></td>
    </tr></table>
@endif
</div>
@endforeach
</body></html>
