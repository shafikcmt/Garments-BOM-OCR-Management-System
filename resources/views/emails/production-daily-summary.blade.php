{{--
    Daily production report mail. The whole factory for the month so far comes first, with the same cards
    and sentences as the Overview page; the day itself and the detail tables follow.
    Plain tables and inline styles only, charts included, so every mail program shows it without loading pictures.
--}}
@php
    $t = $s['today'];
    $n = fn ($v) => number_format((float) $v);
    $p = fn ($v) => $v === null ? '—' : $v.'%';
    $sg = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').number_format((float) $v);
    $ln = fn ($v) => 'Line '.str_pad($v, 2, '0', STR_PAD_LEFT);
    $o = $s['overview'] ?? []; $has = $o['has_data'] ?? false;
    $cards = $s['cards'] ?? ['tiles' => [], 'stats' => [], 'floors' => []];
    $tones = ['success' => ['#16a34a', '#0b6b4a', '#e8f6ee'], 'warning' => ['#f59e0b', '#8a5a00', '#fff4dd'], 'danger' => ['#dc2626', '#b42318', '#fdecec'], 'secondary' => ['#94a3b8', '#64748b', '#f1f4f9']];
    $tc = fn ($tone) => $tones[$tone] ?? $tones['secondary'];
    $verdict = fn ($pct) => $tc(\App\Services\ProductionOverviewService::status($pct)[1])[1];
    $deltaColor = fn ($dt) => $dt === 'neg' ? '#b42318' : ($dt === 'pos' ? '#0b6b4a' : '#5d6a89');
    $th = 'background:#f3f5fa;color:#5d6a89;font-size:11px;text-transform:uppercase;';
    $td = 'border-bottom:1px solid #eef1f8;';
    $h = 'font-size:14px;font-weight:bold;color:#1b2540;margin-bottom:8px;';
    $bar = fn ($w, $color) => '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;"><tr>'
        .($w > 0 ? '<td width="'.round($w).'%" height="6" style="background:'.$color.';font-size:0;line-height:0;height:6px;">&nbsp;</td>' : '')
        .($w < 100 ? '<td height="6" style="background:#edf1f8;font-size:0;line-height:0;height:6px;">&nbsp;</td>' : '').'</tr></table>';
    $m = $o['machine'] ?? ['has_data' => false]; $says = $o['says'] ?? [];
    // A column chart from table cells: pictures are blocked by many mail programs, table cells never are.
    $columns = function ($items, float $max, string $unit = '') {
        $px = fn ($v) => (int) round(min($v, $max) / max(1, $max) * 90);
        $cells = $names = '';
        foreach ($items as [$label, $value, $color]) {
            $cells .= '<td valign="bottom" align="center" style="padding:0 2px;font-size:9px;color:#5d6a89;">'.($value === null ? '—' : ($value >= 1000 ? number_format($value / 1000, 1).'k' : round($value).$unit))
                .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td height="'.max(1, $px($value)).'" style="height:'.max(1, $px($value)).'px;background:'.$color.';font-size:0;line-height:0;">&nbsp;</td></tr></table></td>';
            $names .= '<td align="center" style="font-size:10px;color:#5d6a89;border-top:1px solid #cfd9ec;padding-top:3px;">'.e($label).'</td>';
        }

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="table-layout:fixed;border-collapse:collapse;"><tr>'.$cells.'</tr><tr>'.$names.'</tr></table>';
    };
    $say = 'font-size:12px;color:#34456b;margin:-4px 0 8px;';
    $todayTone = \App\Services\ProductionOverviewService::status($t['pct']);
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8"></head><body style="margin:0;background:#f3f5fa;font-family:Arial,Helvetica,sans-serif;color:#1b2540;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5fa;"><tr><td align="center" style="padding:20px 10px;">
<table role="presentation" width="760" cellpadding="0" cellspacing="0" style="max-width:760px;width:100%;background:#ffffff;border-radius:8px;">
<tr><td style="padding:20px 26px;background:#0f1b4d;border-radius:8px 8px 0 0;color:#ffffff;">
    <div style="font-size:11px;letter-spacing:1px;opacity:.8;">HUMANA APPARELS · PRODUCTION</div>
    <div style="font-size:20px;font-weight:bold;margin-top:4px;">Daily Production Report</div>
    <div style="font-size:13px;opacity:.85;margin-top:2px;">{{ $s['date_label'] }}@if($has) · {{ $o['mtd_label'] }}@if($m['has_data']) · Efficiency up to {{ $m['last_label'] }}@endif @endif</div>
</td></tr>
@if(! empty($s['off_note']))
<tr><td style="padding:16px 26px 0;"><div style="background:#fff7e6;border-left:4px solid #f59e0b;border-radius:6px;padding:10px 13px;font-size:13px;color:#5b4310;">{{ $s['off_note'] }}</div></td></tr>
@endif

@if($has)
{{-- Month to date: the same six cards as the Overview page --}}
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Whole Factory, Month to Date ({{ $o['range_label'] }})</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:separate;border-spacing:0 0;">
@foreach(array_chunk($cards['tiles'], 3) as $row)
<tr>
    @foreach($row as $i => $k)
        @php [$c1, $c2, $c3] = $tc($k['tone']); @endphp
        <td width="33%" valign="top" style="padding:{{ $i ? '0 0 10px 10px' : '0 0 10px 0' }};">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8f4;border-top:3px solid {{ $c1 }};border-radius:8px;border-collapse:separate;"><tr><td style="padding:10px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td style="font-size:11px;font-weight:bold;color:#5d6a89;text-transform:uppercase;">{{ $k['label'] }}</td>
                    <td align="right">@if($k['has'])<span style="font-size:10px;font-weight:bold;color:{{ $c2 }};background:{{ $c3 }};padding:2px 7px;border-radius:9px;">{{ $k['status'] }}</span>@endif</td>
                </tr></table>
                @if($k['has'])
                    <div style="font-size:22px;font-weight:bold;color:#0f1b4d;margin-top:4px;">{{ $k['value'] }} <span style="font-size:11px;font-weight:normal;color:#5d6a89;">{{ $k['of'] }}</span></div>
                    <div style="margin:7px 0 6px;">{!! $bar($k['bar'], $c1) !!}</div>
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                        <td style="font-size:11px;color:{{ $deltaColor($k['delta_tone']) }};">{{ $k['delta'] }}</td>
                        <td align="right" style="font-size:14px;font-weight:bold;color:{{ $c2 }};">{{ $k['pct'] }}</td>
                    </tr></table>
                    @if($k['note'] ?? null)<div style="font-size:11px;color:#5d6a89;margin-top:2px;">{{ $k['note'] }}</div>@endif
                @else
                    <div style="font-size:16px;font-weight:bold;color:#94a3b8;margin-top:6px;">No data</div>
                @endif
            </td></tr></table>
        </td>
    @endforeach
</tr>
@endforeach
</table>

{{-- Six smaller cards in one row: why lines stop next to the zero-output days --}}
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8f4;border-radius:8px;border-collapse:separate;margin-top:2px;"><tr>
    @foreach($cards['stats'] as $i => $st)
        <td width="{{ isset($st['dot']) ? 20 : 15 }}%" valign="top" style="padding:10px 8px;{{ $i ? 'border-left:1px solid #eef1f7;' : '' }}">
            <div style="font-size:11px;color:#5d6a89;">@isset($st['dot'])<span style="color:{{ $tc($st['dot'])[0] }};">●</span> @endisset{{ $st['label'] }}</div>
            <div style="font-size:14px;line-height:20px;font-weight:bold;color:#0f1b4d;">{{ $st['value'] }}</div>
            <div style="font-size:11px;color:{{ $deltaColor($st['sub_tone']) }};">{{ $st['sub'] }}</div>
        </td>
    @endforeach
</tr></table>
</td></tr>

{{-- Who is responsible: the result of the lines of each PM, then of each Head, two cards in a row --}}
@foreach(['Responsible Persons' => $cards['people'], 'Head-wise Summary' => $cards['heads']] as $title => $persons)
@continue(! $persons)
<tr><td style="padding:16px 26px 0;"><div style="{{ $h }}">{{ $title }} ({{ $o['range_label'] }})</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0">
@foreach(array_chunk($persons, 2) as $row)
<tr>
    @foreach($row as $i => $x)
        @php [$c1, $c2, $c3] = $tc($x['tone']); $isHead = $x['role'] === 'Head'; @endphp
        <td width="50%" valign="top" style="padding:{{ $i ? '0 0 10px 5px' : '0 5px 10px 0' }};">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:{{ $isHead ? '#f5f8ff' : '#ffffff' }};border:1px solid {{ $isHead ? '#d5e0f5' : '#e3e8f4' }};border-left:4px solid {{ $c1 }};border-radius:8px;border-collapse:separate;"><tr><td style="padding:10px 12px;">
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
                    <td width="42" valign="middle"><table role="presentation" cellpadding="0" cellspacing="0"><tr><td width="34" height="34" align="center" valign="middle" style="width:34px;height:34px;background:{{ $isHead ? '#1f5fa8' : '#0f1b4d' }};border-radius:17px;color:#ffffff;font-size:15px;font-weight:bold;">{{ mb_strtoupper(mb_substr($x['name'], 0, 1)) }}</td></tr></table></td>
                    <td valign="middle"><div style="font-size:15px;font-weight:bold;color:#0f1b4d;">{{ $x['name'] }} <span style="font-size:11px;font-weight:normal;color:#5d6a89;">{{ $x['role'] }}</span></div>@if($x['sub'])<div style="font-size:12px;color:#5d6a89;">{{ $x['sub'] }}</div>@endif</td>
                    <td align="right" valign="middle" style="white-space:nowrap;"><span style="font-size:11px;font-weight:bold;color:#1f4fa3;background:#eaf0fb;padding:3px 8px;border-radius:6px;">{{ $x['range'] }}</span></td>
                </tr></table>
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:8px;"><tr>
                    <td style="font-size:20px;font-weight:bold;color:{{ $c2 }};">{{ $x['pct'] }} <span style="font-size:11px;font-weight:normal;color:#5d6a89;">{{ $x['output'] }} of {{ $x['plan'] }}</span></td>
                    <td align="right"><span style="font-size:10px;font-weight:bold;color:{{ $c2 }};background:{{ $c3 }};padding:2px 7px;border-radius:9px;">{{ $x['status'] }}</span></td>
                </tr></table>
                <div style="margin:6px 0;">{!! $bar($x['bar'], $c1) !!}</div>
                <div style="font-size:11px;color:#5d6a89;">Efficiency <b style="color:#0f1b4d;">{{ $x['eff'] }}</b> &nbsp;·&nbsp; Zero days <b style="color:#0f1b4d;">{{ $x['zero'] }}</b> &nbsp;·&nbsp; {{ \Carbon\Carbon::parse($s['date'])->format('j M') }} <b style="color:{{ $tc($x['last_tone'])[1] }};">{{ $x['last_pct'] }}</b></div>
            </td></tr></table>
        </td>
    @endforeach
    @if(count($row) === 1)<td width="50%"></td>@endif
</tr>
@endforeach
</table></td></tr>
@endforeach

<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Daily Sewing Output, pcs</div><div style="{{ $say }}">{{ $says['output'] }}</div>
{!! $columns(collect($o['daily'])->map(fn ($r) => [(int) substr($r['date'], 8), $r['output'], $tc(\App\Services\ProductionOverviewService::status($r['pct'])[1])[0]]), (float) collect($o['daily'])->max('output')) !!}
<div style="font-size:11px;color:#5d6a89;margin-top:4px;">Green: 95% of plan or more. Amber: 85–95%. Red: below 85%.</div></td></tr>

@if($m['has_data'])
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Efficiency, % ({{ $m['range_label'] }})</div><div style="{{ $say }}">{{ $says['efficiency'] }}</div>
{!! $columns($m['daily']->map(fn ($r) => [$r['day'], $r['eff'], $r['eff'] >= $m['target'] ? '#0f1b4d' : \App\Support\ProductionCharts::ORANGE]), max($m['target'], (float) $m['daily']->max('eff'))) !!}</td></tr>
@if($m['kpi']['zero'] > 0)
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Zero-output Reasons ({{ $m['range_label'] }})</div><div style="{{ $say }}">{{ $says['reasons'] }} {{ $says['stopped'] }}</div>
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td width="32%">Reason</td><td>Share</td><td align="right">Line-days</td><td align="right">Lines</td><td align="right">Est. loss, pcs</td></tr>
@foreach($m['reasons'] as $r)
<tr><td style="{{ $td }}">{{ $r['name'] }}</td><td style="{{ $td }}">{!! $bar($r['share'], $r['color']) !!}</td><td align="right" style="{{ $td }}"><b>{{ $r['count'] }}</b> ({{ $r['share'] }}%)</td><td align="right" style="{{ $td }}">{{ $r['lines'] }}</td><td align="right" style="{{ $td }}">{{ $n($r['loss']) }}</td></tr>
@endforeach
<tr><td colspan="2" style="font-weight:bold;">Total</td><td align="right" style="font-weight:bold;">{{ $m['kpi']['zero'] }}</td><td align="right" style="font-weight:bold;">{{ $m['kpi']['lines_zero'] }}</td><td align="right" style="font-weight:bold;">{{ $n($m['kpi']['loss']) }}</td></tr>
</table></td></tr>
@endif
@endif

@if(count($cards['floors']))
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Floor-wise Performance ({{ $o['range_label'] }})</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Floor</td><td align="right">Plan</td><td align="right">Actual</td><td align="right">Variance</td><td align="right">Achieved</td><td align="right">Efficiency</td><td align="right">Zero days</td><td align="right">Status</td></tr>
@foreach($cards['floors'] as $f)
@php [$c1, $c2, $c3] = $tc($f['tone']); @endphp
<tr><td style="{{ $td }}"><b>{{ $f['label'] }}</b> <span style="color:#8a94ad;">{{ $f['range'] }}</span></td><td align="right" style="{{ $td }}">{{ $f['plan'] }}</td><td align="right" style="{{ $td }}">{{ $f['output'] }}</td><td align="right" style="{{ $td }}color:{{ $deltaColor($f['var_tone']) }};">{{ $f['var'] }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $c2 }};">{{ $f['pct'] }}</td><td align="right" style="{{ $td }}">{{ $f['eff'] }}</td><td align="right" style="{{ $td }}">{{ $f['zero'] }}</td><td align="right" style="{{ $td }}"><span style="font-size:10px;font-weight:bold;color:{{ $c2 }};background:{{ $c3 }};padding:2px 7px;border-radius:9px;">{{ $f['status'] }}</span></td></tr>
@endforeach
</table></td></tr>
@endif

@if($o['ship']['has'] && $o['ship']['by_date']->isNotEmpty())
@php $sn = $o['ship']['next']; @endphp
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Upcoming Shipments ({{ $sn['from'] }} – {{ $sn['to'] }}) · {{ $n($sn['order']) }} pcs to ship</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Ex-factory</td><td align="right">Order</td><td align="right">Cutting</td><td align="right">Sewn</td><td align="right">Packed</td><td align="right">Packed %</td><td align="right">Left</td></tr>
@foreach($o['ship']['by_date']->take(5) as $sd)
<tr><td style="{{ $td }}">{{ $sd['label'] }}</td><td align="right" style="{{ $td }}">{{ $n($sd['order']) }}</td><td align="right" style="{{ $td }}">{{ $n($sd['cutting']) }}</td><td align="right" style="{{ $td }}">{{ $n($sd['output']) }}</td><td align="right" style="{{ $td }}">{{ $n($sd['pack']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($sd['pack_pct']) }};">{{ $p($sd['pack_pct']) }}</td><td align="right" style="{{ $td }}">{{ $n($sd['left']) }}</td></tr>
@endforeach
</table></td></tr>
@endif

@if(count($o['attention']))
<tr><td style="padding:16px 26px 4px;font-size:12px;"><div style="{{ $h }}">Needs Attention</div>@foreach($o['attention'] as $a)<div style="padding:4px 0;border-bottom:1px solid #f0f3f9;"><span style="color:{{ $a['level'] === 'danger' ? '#dc2626' : '#f59e0b' }};">●</span> {{ $a['text'] }}</div>@endforeach</td></tr>
@endif
@endif

{{-- Today --}}
<tr><td style="padding:18px 26px 4px;"><div style="{{ $h }}">Production of the Day ({{ \Carbon\Carbon::parse($s['date'])->format('d M Y') }})</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border:1px solid #e3e8f4;border-radius:8px;border-collapse:separate;"><tr>
    @foreach([['Output', $n($t['output']), 'of '.$n($t['dpr_plan']), $p($t['pct']), $tc($todayTone[1])[1]], ['Running lines', $t['running'], '', '', ''], ['Zero-output lines', $t['zero'], '', '', $t['zero'] > 0 ? '#b42318' : ''], ['DHU', $p($s['dhu_today']['dhu'] ?? null), 'target '.$s['dhu_target'].'%', '', '']] as $i => [$l, $v, $sub, $pc, $col])
        <td width="25%" valign="top" style="padding:12px 14px;{{ $i ? 'border-left:1px solid #eef1f7;' : '' }}">
            <div style="font-size:11px;color:#5d6a89;text-transform:uppercase;">{{ $l }}</div>
            <div style="font-size:20px;font-weight:bold;color:{{ $col && ! $pc ? $col : '#0f1b4d' }};">{{ $v }}@if($pc) <span style="font-size:13px;color:{{ $col }};">{{ $pc }}</span>@endif</div>
            @if($sub)<div style="font-size:11px;color:#5d6a89;">{{ $sub }}</div>@endif
        </td>
    @endforeach
</tr></table></td></tr>

@if(count($s['all_lines']))
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Line-wise Production Today ({{ \Carbon\Carbon::parse($s['date'])->format('d M Y') }})</div>
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Line</td><td>PM</td><td>Style</td><td align="right">Plan</td><td align="right">Output</td><td align="right">%</td>@if($m['has_data'])<td>Zero-output reason</td>@endif</tr>
@foreach($s['all_lines'] as $l)
<tr><td style="{{ $td }}">{{ $ln($l['line']) }}</td><td style="{{ $td }}">{{ $l['pm'] ?? '—' }}</td><td style="{{ $td }}">{{ \Illuminate\Support\Str::limit($l['style'], 34) }}</td><td align="right" style="{{ $td }}">{{ $n($l['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($l['output']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($l['pct']) }};">{{ $p($l['pct']) }}</td>@if($m['has_data'])<td style="{{ $td }}color:#5d6a89;">{{ $l['reason'] }}</td>@endif</tr>
@endforeach
<tr><td colspan="3" style="font-weight:bold;">Total</td><td align="right" style="font-weight:bold;">{{ $n($t['dpr_plan']) }}</td><td align="right" style="font-weight:bold;">{{ $n($t['output']) }}</td><td align="right" style="font-weight:bold;">{{ $p($t['pct']) }}</td>@if($m['has_data'])<td></td>@endif</tr>
</table></td></tr>
@endif

@if($has && count($o['daily']))
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Daily Production This Month ({{ $o['range_label'] }})</div>
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Date</td><td align="right">Plan</td><td align="right">Output</td><td align="right">Variance</td><td align="right">%</td><td align="right">Running</td><td align="right">Zero</td><td align="right">Eff.</td></tr>
@foreach($o['daily'] as $r)
<tr><td style="{{ $td }}">{{ $r['label'] }}</td><td align="right" style="{{ $td }}">{{ $n($r['dpr_plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($r['output']) }}</td><td align="right" style="{{ $td }}color:{{ $r['variance'] < 0 ? '#b42318' : '#0b6b4a' }};">{{ $sg($r['variance']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($r['pct']) }};">{{ $p($r['pct']) }}</td><td align="right" style="{{ $td }}">{{ $r['running'] }}</td><td align="right" style="{{ $td }}">{{ $r['zero'] }}</td><td align="right" style="{{ $td }}">{{ $p($r['eff']) }}</td></tr>
@endforeach
</table></td></tr>
@endif

@if($has && count($o['lines']))
<tr><td style="padding:16px 26px 4px;"><div style="{{ $h }}">Line-wise Production This Month ({{ $o['range_label'] }})</div>
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Line</td><td>PM</td><td align="right">Plan</td><td align="right">Output</td><td align="right">%</td><td align="right">Run days</td><td align="right">Zero days</td><td align="right">Style chg.</td><td align="right">Avg / day</td><td align="right">Eff.</td></tr>
@foreach($o['lines'] as $l)
<tr><td style="{{ $td }}">{{ $ln($l['line']) }}</td><td style="{{ $td }}">{{ $l['pm'] ?? '—' }}</td><td align="right" style="{{ $td }}">{{ $n($l['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($l['output']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($l['pct']) }};">{{ $p($l['pct']) }}</td><td align="right" style="{{ $td }}">{{ $l['run'] }}</td><td align="right" style="{{ $td }}">{{ $l['zero'] }}</td><td align="right" style="{{ $td }}">{{ $l['changes'] }}</td><td align="right" style="{{ $td }}">{{ $n($l['avg']) }}</td><td align="right" style="{{ $td }}">{{ $p($l['eff']) }}</td></tr>
@endforeach
</table></td></tr>
@endif

<tr><td style="padding:12px 26px;border-top:1px solid #eef1f8;font-size:11px;color:#8a94ad;">The same report is attached as PDF and Excel. Sent automatically by HAPL Threadloop. Status: On track 95% of plan or more, Watch 85–95%, Behind below 85%.</td></tr>
</table></td></tr></table></body></html>
