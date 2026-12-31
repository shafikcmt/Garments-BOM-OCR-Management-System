{{--
    The production report as an A4 landscape PDF, attached to the daily mail: cards and charts on every page.
    Page 1 and 2 are the whole factory for the month so far, page 3 the lines this month, page 4 the day itself,
    page 5 the full tables. Plain tables only: the PDF writer has no flex or grid.
--}}
@php
    $chart = \App\Support\ProductionCharts::class;
    $o = $s['overview']; $m = $o['machine']; $says = $o['says']; $cards = $s['cards']; $t = $s['today']; $sew = $o['sewing']; $dhu = $o['dhu'];
    $n = fn ($v) => number_format((float) $v);
    $p = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $statusOf = fn ($pct) => \App\Services\ProductionOverviewService::status($pct)[1];
    $color = $chart::STATUS;
    $ink = ['success' => '#0b6b4a', 'warning' => '#8a5a00', 'danger' => '#b42318', 'secondary' => '#475569'];
    $soft = ['success' => '#e8f6ee', 'warning' => '#fff4dd', 'danger' => '#fdecec', 'secondary' => '#f1f4f9'];
    $img = fn (string $svg, int $w, int $h) => $chart::image($svg, $w, $h);
    $short = fn ($v, $len) => \Illuminate\Support\Str::limit((string) $v, $len);
    $day = \Carbon\Carbon::parse($s['date'])->format('d M Y');
    $bar = fn ($pct, $c, $height = 6) => '<table class="bar"><tr>'.($pct > 0 ? '<td style="width:'.max(1, round(min(100, $pct))).'%;height:'.$height.'px;background:'.$c.'"></td>' : '').($pct < 100 ? '<td style="height:'.$height.'px;background:#e8edf7"></td>' : '').'</tr></table>';
    $legend = fn (array $items) => '<div class="leg">'.collect($items)->map(fn ($c, $l) => '<span class="sq" style="background:'.$c.'">&nbsp;&nbsp;&nbsp;</span> '.e($l))->implode('&nbsp;&nbsp;&nbsp;&nbsp;').'</div>';
    $pill = fn ($text, $tone) => '<span class="pill" style="color:'.$ink[$tone].';background:'.$soft[$tone].'">'.e($text).'</span>';
    // A percentage of plan in a table: the number on its status colour.
    $pctCell = fn ($pct) => '<td class="r" style="font-weight:bold;color:'.$ink[$statusOf($pct)].';background:'.$soft[$statusOf($pct)].'">'.$p($pct).'</td>';
    $statusLegend = ['On track, 95%+' => $color['success'], 'Watch, 85–95%' => $color['warning'], 'Behind' => $color['danger']];
    $effLegend = ['Efficiency' => $chart::BLUE, 'Target '.$p($m['target']).' (dashed)' => $color['danger']];
    $hasStops = $m['has_data'] && $m['kpi']['zero'] > 0;
    $one = fn ($v, string $c, string $label) => ['value' => $v, 'color' => $c, 'label' => $label];
    $lineHalves = collect($s['all_lines'])->chunk(max(1, (int) ceil(count($s['all_lines']) / 2)));
    $todayDhu = $s['dhu_today']['dhu'] ?? null;
    $pages = [
        'month' => 'Whole Factory, '.$o['month_label'], 'stops' => $hasStops ? 'Stoppages, Floors and Shipments' : 'Floors and Shipments',
        'lines' => 'Line Performance This Month', 'day' => 'Production of the Day, '.$day, 'tables' => 'Daily and Line Details',
    ];
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"><title>Daily Production Report</title><style>
    @page { margin:0; }
    body { font-family:Helvetica, Arial, sans-serif; font-size:11px; color:#1b2b4f; margin:0; }
    table { border-collapse:collapse; width:100%; } td, th { vertical-align:top; padding:0; text-align:left; font-weight:normal; }
    .page { page-break-after:always; } .page.last { page-break-after:auto; } .body { padding:12px 28px 0; }
    .head { background:#0f1b4d; color:#c9d3ee; } .head td { padding:12px 28px 11px; vertical-align:bottom; } .head h1 { font-size:20px; margin:2px 0 0; color:#ffffff; } .head b { color:#ffffff; }
    .strip td { height:4px; font-size:0; line-height:0; }
    h2 { font-size:13px; margin:0 0 1px; color:#0f1b4d; } h3 { font-size:14px; margin:0 0 6px; color:#0f1b4d; } .sub { color:#5d6a89; } .say { color:#34456b; margin:0 0 5px; } .r { text-align:right; } b { color:#0f1b4d; }
    .foot { position:fixed; bottom:10px; left:28px; right:28px; font-size:9.5px; color:#5d6a89; border-top:1px solid #e3e8f4; padding-top:5px; }
    .gap { width:10px; } .row { margin-bottom:10px; }
    .card { border:1px solid #dfe5f2; border-radius:8px; padding:9px 12px; }
    .kpi { border:1px solid #dfe5f2; border-top-width:4px; border-radius:6px; padding:7px 10px; } .kpi td { vertical-align:middle; }
    .v { font-size:18px; font-weight:bold; color:#0f1b4d; } .l { font-size:9.5px; font-weight:bold; color:#5d6a89; text-transform:uppercase; }
    .pill { font-size:9.5px; font-weight:bold; border-radius:8px; padding:1px 6px; }
    .bar { table-layout:auto; margin:4px 0; } .bar td { padding:0; line-height:0; font-size:0; }
    .leg { font-size:10.5px; color:#4b5778; margin-bottom:3px; } .sq { font-size:7px; }
    .item { border-bottom:1px solid #eef1f7; padding:5px 0; }
    .num td, .num th { padding:3.4px 6px; white-space:nowrap; font-size:10.6px; } .num th { background:#0f1b4d; color:#ffffff; font-weight:bold; font-size:9.6px; padding:5px 6px; } .num td { border-bottom:1px solid #edf0f7; } .num .alt td { background:#f7f9fd; } .num .tot td { font-weight:bold; border-top:2px solid #0f1b4d; color:#0f1b4d; background:#eef3fc; }
</style></head><body>
<div class="foot"><table><tr><td>On track: 95% of plan or more. Watch: 85–95%. Behind: below 85%.</td><td class="r">Sent automatically by HAPL Threadloop</td></tr></table></div>

@foreach($pages as $page => $title)
<div class="page {{ $loop->last ? 'last' : '' }}">
<table class="head"><tr><td><span style="font-size:9.5px">HUMANA APPARELS · DAILY PRODUCTION REPORT</span><h1>{{ $title }}</h1></td>
    <td class="r"><b>{{ $s['date_label'] }}</b><br>{{ $o['mtd_label'] }}@if($m['has_data']) · Efficiency up to {{ $m['last_label'] }}@endif · Page {{ $loop->iteration }} of {{ count($pages) }}</td></tr></table>
<table class="strip"><tr><td style="background:{{ $chart::BLUE }}" width="70%"></td><td style="background:{{ $chart::ORANGE }}"></td></tr></table>
<div class="body">

@if($page === 'month')
    <table class="row"><tr>
        @foreach($cards['tiles'] as $k)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="15.8%"><div class="kpi" style="height:92px;border-top-color:{{ $color[$k['tone']] }}">
                <table><tr><td class="l">{{ $k['label'] }}</td><td class="r">@if($k['has']){!! $pill($k['status'], $k['tone']) !!}@endif</td></tr></table>
                @if(! $k['has'])
                    <div class="v" style="color:#94a3b8;margin-top:8px">No data</div>
                @elseif($k['pct'])
                    <table style="margin-top:5px"><tr><td><div class="v">{{ $k['value'] }}</div><div class="sub">{{ $k['of'] }}</div></td><td width="46">{!! $img($chart::ring((float) $k['pct'], $color[$k['tone']]), 46, 46) !!}</td></tr></table>
                    <div style="margin-top:3px;color:{{ $k['delta_tone'] === 'neg' ? '#b42318' : '#0b6b4a' }}">{{ $k['delta'] }}</div>
                @else
                    <table style="margin-top:4px"><tr><td class="v">{{ $k['value'] }}</td><td class="r sub">{{ $k['of'] }}</td></tr></table>
                    {!! $bar($k['bar'], $color[$k['tone']]) !!}
                    <div class="sub">{{ $k['delta'] }}@if($k['note'] ?? null)<br>{{ $k['note'] }}@endif</div>
                @endif
            </div></td>
        @endforeach
    </tr></table>

    <table class="row"><tr>
        @foreach($cards['stats'] as $st)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="15.8%"><div class="card" style="height:62px;padding:8px 10px"><div class="l">@isset($st['dot'])<span style="color:{{ $color[$st['dot']] }}">●</span> @endisset{{ $st['label'] }}</div>
                <div class="v" style="font-size:{{ mb_strlen($st['value']) > 20 ? 12 : 16 }}px;margin:2px 0;white-space:nowrap">{{ $short($st['value'], 26) }}</div><div style="font-size:10px;color:{{ ['neg' => '#b42318', 'pos' => '#0b6b4a'][$st['sub_tone']] ?? '#5d6a89' }}">{{ $st['sub'] }}</div></div></td>
        @endforeach
    </tr></table>

    {{-- PM cards four in a row, then the Head cards: one or two Heads get wide, lower cards, three or four look like the PM cards --}}
    @php
        $wide = count($cards['heads']) <= 2;
        $personRows = array_merge(array_chunk($cards['people'], 4), array_chunk($cards['heads'], $wide ? 2 : 4));
        $plotH = max(76, min(340, 385 - 100 * count(array_chunk($cards['people'], 4)) - ($cards['heads'] ? ($wide ? 70 : 100) : 0)));
        $dayShort = \Carbon\Carbon::parse($s['date'])->format('j M');
    @endphp
    @foreach($personRows as $personRow)
        @php $big = $wide && $personRow[0]['role'] === 'Head'; $perRow = $big ? 2 : 4; $w = $big ? '49.5%' : '24.1%'; @endphp
        <table class="row"><tr>
            @foreach($personRow as $x)
                @php $facts = 'Efficiency <b>'.e($x['eff']).'</b> · Zero days <b>'.$x['zero'].'</b> · '.$dayShort.' <b style="color:'.$ink[$x['last_tone']].'">'.e($x['last_pct']).'</b>'; @endphp
                @unless($loop->first)<td class="gap"></td>@endunless
                <td width="{{ $w }}"><div class="card" style="height:{{ $big ? 48 : 80 }}px;padding:8px 11px;{{ $x['role'] === 'Head' ? 'background:#f5f8ff;border-color:#d5e0f5' : '' }}">
                    <table><tr><td><b style="font-size:13px">{{ $short($x['name'], $big ? 24 : 14) }}</b> <span class="sub">{{ $x['role'] }}@if($big) &nbsp;·&nbsp; {{ $short($x['sub'], 48) }}@endif</span></td><td class="r"><span class="pill" style="color:#1f4fa3;background:#e3ecfb;white-space:nowrap">{{ $x['range'] }}</span></td></tr></table>
                    @unless($big)<div class="sub">@if($x['sub']){{ $short($x['sub'], 30) }}@else&nbsp;@endif</div>@endunless
                    <table style="margin-top:2px"><tr><td><span class="v" style="font-size:15px;color:{{ $ink[$x['tone']] }}">{{ $x['pct'] }}</span> <span class="sub">{{ $x['output'] }} of {{ $x['plan'] }}</span></td>@if($big)<td class="r sub" style="vertical-align:middle;font-size:10px;white-space:nowrap">{!! $facts !!}</td>@endif<td class="r" @if($big) width="70" @endif style="vertical-align:middle">{!! $pill($x['status'], $x['tone']) !!}</td></tr></table>
                    {!! $bar($x['bar'], $color[$x['tone']], 5) !!}
                    @unless($big)<div class="sub" style="font-size:9.5px;white-space:nowrap">{!! $facts !!}</div>@endunless
                </div></td>
            @endforeach
            @for($i = count($personRow); $i < $perRow; $i++)<td class="gap"></td><td width="{{ $w }}"></td>@endfor
        </tr></table>
    @endforeach

    <table><tr>
        <td width="49.5%"><div class="card"><h2>Daily Sewing Output, pcs</h2><p class="say">{{ $says['output'] }}</p>{!! $legend($statusLegend + ['Plan (dashed)' => '#0f1b4d']) !!}{!! $img($chart::outputColumns($o['daily'], 500, $plotH), 500, $plotH) !!}</div></td>
        <td class="gap"></td>
        <td><div class="card"><h2>Daily Efficiency</h2><p class="say">{{ $says['efficiency'] }}</p>{!! $legend($effLegend) !!}{!! $img($chart::efficiency($o['daily'], $m, 500, $plotH), 500, $plotH) !!}</div></td>
    </tr></table>
@elseif($page === 'stops')
    @if($hasStops)
        <table class="row"><tr>
            <td width="49.5%"><div class="card" style="height:262px"><h2>Zero-output Reasons, {{ $m['range_label'] }}</h2><p class="say">{{ $says['reasons'] }}</p>
                <table><tr><td width="180" style="vertical-align:middle">{!! $img($chart::donut($m, 165), 165, 165) !!}</td><td style="vertical-align:middle">
                    @foreach(collect($m['reasons'])->take(5) as $r)
                        <div class="item"><table><tr><td><span class="sq" style="background:{{ $r['color'] }}">&nbsp;&nbsp;&nbsp;</span> <b>{{ $short($r['name'], 32) }}</b><br><span class="sub">about {{ $n($r['loss']) }} pcs lost, {{ $r['lines'] }} {{ $r['lines'] === 1 ? 'line' : 'lines' }}</span></td><td class="r" width="70"><b>{{ $r['count'] }}</b> <span class="sub">({{ $r['share'] }}%)</span></td></tr></table></div>
                    @endforeach
                </td></tr></table><div class="sub" style="margin-top:4px">Total estimated loss {{ $n($m['kpi']['loss']) }} pcs, about {{ $n($m['kpi']['loss_day']) }} a day.</div></div></td>
            <td class="gap"></td>
            <td><div class="card" style="height:262px"><h2>Zero-output Days per Line, {{ $m['range_label'] }}</h2><p class="say">{{ $says['stopped'] }}</p>{!! $legend(collect($m['reasons'])->take(4)->mapWithKeys(fn ($r) => [$r['name'] => $r['color']])->all()) !!}{!! $img($chart::stopped($m, 500, 200), 500, 200) !!}</div></td>
        </tr></table>
    @endif
    <table><tr>
        <td width="32.6%"><div class="card" style="height:330px"><h2>Floor-wise Performance</h2><p class="say">{{ $says['floors'] }}</p>{!! $legend(['Plan' => $chart::GREY, 'Output' => $chart::BLUE]) !!}
            {!! $img($chart::rows(collect($cards['floors'])->zip(array_values($o['floors']))->map(fn ($x) => ['name' => $x[0]['label'], 'bars' => [$one($x[1]['plan'], $chart::GREY, $x[0]['plan']), $one($x[1]['output'], $chart::BLUE, $x[0]['output'])]])->all(), 'Floor-wise plan and output', 320, 118, 62), 320, 118) !!}
            @foreach($cards['floors'] as $f)
                <div class="item"><table><tr><td><b>{{ $f['label'] }}</b> <span class="sub">{{ $f['range'] }}</span></td><td class="r"><b>{{ $f['pct'] }}</b> {!! $pill($f['status'], $f['tone']) !!}</td></tr></table>
                    <span class="sub">Efficiency {{ $f['eff'] }} · {{ $f['zero'] }} zero days @if($f['reason'])<br>Main stop reason: {{ $short($f['reason'], 40) }}@endif</span></div>
            @endforeach</div></td>
        <td class="gap"></td>
        <td width="32.6%"><div class="card" style="height:330px"><h2>Upcoming Shipments</h2>
            @if($o['ship']['by_date']->isEmpty())
                <p class="say">{{ $o['ship']['has'] ? 'No more ex-factory dates this month.' : 'Shipment Plan is not uploaded.' }}</p>
            @else
                @php $coming = $o['ship']['by_date']->take(6); @endphp
                <p class="say">{{ $says['shipment'] }}</p>{!! $legend(['Order' => $chart::GREY, 'Packed' => $chart::BLUE]) !!}
                {!! $img($chart::rows($coming->map(fn ($d) => ['name' => \Carbon\Carbon::parse($d['date'])->format('j M'), 'bars' => [$one($d['order'], $chart::GREY, $n($d['order'])), $one($d['pack'], $chart::BLUE, $n($d['pack']))]])->all(), 'Order and packed by ex-factory date', 320, 118, 62), 320, 118) !!}
                @foreach($coming as $sd)
                    <div class="item" style="padding:4px 0"><table><tr><td><b>{{ $sd['label'] }}</b> <span class="sub">{{ $n($sd['left']) }} pcs left to pack</span></td><td class="r">{!! $pill($p($sd['pack_pct']).' packed', $statusOf($sd['pack_pct'])) !!}</td></tr></table></div>
                @endforeach
            @endif</div></td>
        <td class="gap"></td>
        <td><div class="card" style="height:330px"><h2>Needs Attention</h2><p class="say">Most urgent first.</p>
            @forelse($o['attention'] as $a)<div class="item"><span style="color:{{ $a['level'] === 'danger' ? '#dc2626' : '#f59e0b' }}">●</span> {{ $a['text'] }}</div>@empty<p class="say">Nothing urgent.</p>@endforelse</div></td>
    </tr></table>
@elseif($page === 'lines')
    <div class="card row"><h2>Line Achievement, % of plan</h2><p class="say">{{ $says['lines'] }}</p>{!! $legend($statusLegend) !!}{!! $img($chart::achievement($o['lines'], 1040, 225), 1040, 225) !!}</div>
    <table><tr>
        <td width="49.5%"><div class="card">
            @if($m['has_data'])
                <h2>Efficiency by Line, {{ $m['range_label'] }}</h2><p class="say">{{ $m['lines']->filter(fn ($l) => ($l['eff'] ?? 0) >= $m['target'])->count() }} of {{ $m['lines']->count() }} lines are at the {{ $p($m['target']) }} target or more.</p>{!! $legend(['On target' => '#0f1b4d', 'Below target' => '#6f9bd1']) !!}{!! $img($chart::runningByLine($m, 500, 225), 500, 225) !!}
            @else
                <h2>Plan and Output by Line, pcs</h2><p class="say">Month to date.</p>{!! $legend(['Output' => $chart::BLUE, 'Plan' => '#a9b9d3']) !!}{!! $img($chart::lineDay(collect($o['lines'])->map(fn ($l) => $l + ['style' => null, 'reason' => null]), 500, 225), 500, 225) !!}
            @endif
        </div></td>
        <td class="gap"></td>
        <td><div class="card">
            @if($dhu['has_data'])
                <h2>DHU by Day, %</h2><p class="say">{{ $dhu['kpi']['days_over'] }} of {{ $dhu['kpi']['days'] }} days are above the {{ $p($dhu['target']) }} target (dashed line).</p>{!! $legend(['Within target' => $color['success'], 'Watch' => $color['warning'], 'High' => $color['danger']]) !!}
                {!! $img($chart::dhu($dhu['daily']->map(fn ($r) => ['x' => (string) (int) substr($r['date'], 8), 'name' => $r['label'], 'dhu' => $r['dhu'], 'check' => $r['check'], 'defects' => $r['defects']]), $dhu['target'], 'DHU by day', 500, 225), 500, 225) !!}
            @else
                <h2>DHU by Day, %</h2><p class="say">The DHU report is not uploaded for this month.</p><div style="height:241px"></div>
            @endif
        </div></td>
    </tr></table>
@elseif($page === 'day')
    <table class="row"><tr>
        @foreach([
            ['Output', $n($t['output']), 'of '.$n($t['dpr_plan']).' pcs', $statusOf($t['pct']), $p($t['pct'])],
            ['Running lines', $t['running'], 'of '.($t['running'] + $t['zero']), 'success', ''],
            ['Zero-output lines', $t['zero'], '', $t['zero'] > 0 ? 'danger' : 'success', ''],
            ['DHU', $p($todayDhu), 'target '.$p($s['dhu_target']), \App\Services\ProductionQualityShipmentService::dhuTone($todayDhu), ''],
        ] as [$label, $value, $note, $tone, $right])
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="24%"><div class="kpi" style="border-top-color:{{ $color[$tone] }}"><span class="l">{{ $label }}</span><table><tr><td><span class="v">{{ $value }}</span> <span class="sub">{{ $note }}</span></td><td class="r">@if($right){!! $pill($right, $tone) !!}@endif</td></tr></table></div></td>
        @endforeach
    </tr></table>
    <div class="card row"><h2>Plan and Output by Line, pcs</h2><p class="say">{{ $says['last_day'] }}</p>{!! $legend(['Output' => $chart::BLUE, 'Plan' => '#a9b9d3']) !!}{!! $img($chart::lineDay($o['last_day'], 1040, 170), 1040, 170) !!}</div>
    <table><tr>
        @foreach($lineHalves as $half)
            @unless($loop->first)<td class="gap"></td>@endunless
            <td width="49.5%"><table class="num"><tr><th>Line</th><th>PM</th><th>Style</th><th class="r">Plan</th><th class="r">Output</th><th class="r">Achieved</th><th>Zero-output reason</th></tr>
                @foreach($half as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td><b>{{ $l['line'] }}</b></td><td>{{ $short($l['pm'] ?? '—', 10) }}</td><td>{{ $short($l['style'], 20) }}</td><td class="r">{{ $n($l['plan']) }}</td><td class="r" @if(! $l['output']) style="color:#b42318;font-weight:bold" @endif>{{ $n($l['output']) }}</td>{!! $pctCell($l['pct']) !!}<td class="sub">{{ $short($l['reason'], 24) }}</td></tr>@endforeach
            </table></td>
        @endforeach
    </tr></table>
@else
    <table><tr>
        <td width="46%"><h3>Daily Production This Month</h3>
            <table class="num"><tr><th>Date</th><th class="r">Plan</th><th class="r">Output</th><th class="r">Achieved</th><th class="r">Running</th><th class="r">Zero</th><th class="r">Eff.</th></tr>
                @foreach($o['daily'] as $r)<tr class="{{ $loop->even ? 'alt' : '' }}"><td>{{ $r['label'] }}</td><td class="r">{{ $n($r['dpr_plan']) }}</td><td class="r">{{ $n($r['output']) }}</td>{!! $pctCell($r['pct']) !!}<td class="r">{{ $r['running'] }}</td><td class="r">{{ $r['zero'] }}</td><td class="r">{{ $p($r['eff']) }}</td></tr>@endforeach
                <tr class="tot"><td>Total</td><td class="r">{{ $n($sew['plan']) }}</td><td class="r">{{ $n($sew['output']) }}</td><td class="r">{{ $p($sew['pct']) }}</td><td></td><td class="r">{{ $sew['zero'] }}</td><td class="r">{{ $p($sew['eff']) }}</td></tr>
            </table></td>
        <td class="gap"></td>
        <td><h3>Line-wise Production This Month</h3>
            <table class="num"><tr><th>Line</th><th>PM</th><th class="r">Plan</th><th class="r">Output</th><th class="r">Achieved</th><th class="r">Run days</th><th class="r">Zero</th><th class="r">Changes</th><th class="r">Avg / day</th><th class="r">Eff.</th></tr>
                @foreach($o['lines'] as $l)<tr class="{{ $loop->even ? 'alt' : '' }}"><td><b>{{ $l['line'] }}</b></td><td>{{ $short($l['pm'] ?? '—', 12) }}</td><td class="r">{{ $n($l['plan']) }}</td><td class="r">{{ $n($l['output']) }}</td>{!! $pctCell($l['pct']) !!}<td class="r">{{ $l['run'] }}</td><td class="r">{{ $l['zero'] }}</td><td class="r">{{ $l['changes'] }}</td><td class="r">{{ $n($l['avg']) }}</td><td class="r">{{ $p($l['eff']) }}</td></tr>@endforeach
                <tr class="tot"><td colspan="2">Total</td><td class="r">{{ $n($sew['plan']) }}</td><td class="r">{{ $n($sew['output']) }}</td><td class="r">{{ $p($sew['pct']) }}</td><td></td><td class="r">{{ $sew['zero'] }}</td><td class="r">{{ $sew['changes'] }}</td><td class="r">{{ $n($sew['avg_line']) }}</td><td class="r">{{ $p($sew['eff']) }}</td></tr>
            </table></td>
    </tr></table>
@endif
</div>
</div>
@endforeach
</body></html>
