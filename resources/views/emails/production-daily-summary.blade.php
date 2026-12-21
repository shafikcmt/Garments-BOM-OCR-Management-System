@php
    $t = $s['today']; $m = $s['mtd'];
    $verdict = fn ($p) => $p === null ? ['No plan', '#6b7280'] : ($p >= 95 ? ['On track', '#0b6b4a'] : ($p >= 85 ? ['Watch', '#b45309'] : ['Behind', '#b42318']));
    [$vt, $vc] = $verdict($t['pct']);
    $n = fn ($v) => number_format((float) $v);
    $p = fn ($v) => $v === null ? '—' : $v.'%';
    $sg = fn ($v) => $v === null ? '—' : ($v > 0 ? '+' : '').number_format((float) $v);
    $ln = fn ($v) => 'Line '.str_pad($v, 2, '0', STR_PAD_LEFT);
    $o = $s['overview'] ?? []; $has = $o['has_data'] ?? false; $pdf = $pdf ?? false;
    $th = 'background:#f3f5fa;color:#4b5778;font-size:11px;text-transform:uppercase;';
    $td = 'border-bottom:1px solid #eef1f8;';
    $h = 'font-size:14px;font-weight:bold;margin-bottom:6px;';
    $small = $pdf ? 'font-size:10px;' : 'font-size:12px;';
@endphp
<!DOCTYPE html>
<html><head><meta charset="utf-8">@if($pdf)<style>@page{margin:24px 26px;}</style>@endif</head><body style="margin:0;background:{{ $pdf ? '#ffffff' : '#f3f5fa' }};font-family:Arial,Helvetica,sans-serif;color:#1b2540;">
{{-- The PDF keeps the main table at the top level, so its rows can run onto the next page. --}}
@unless($pdf)<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5fa;"><tr><td align="center" style="padding:20px 10px;">@endunless
<table role="presentation" width="{{ $pdf ? '100%' : '760' }}" cellpadding="0" cellspacing="0" style="{{ $pdf ? '' : 'max-width:760px;' }}width:100%;background:#ffffff;border-radius:8px;">
<tr><td style="padding:22px 26px;background:#0f1b4d;border-radius:8px 8px 0 0;color:#ffffff;"><div style="font-size:12px;letter-spacing:1px;opacity:.8;">HUMANA APPARELS · PRODUCTION</div><div style="font-size:21px;font-weight:bold;margin-top:4px;">Daily Production Report</div><div style="font-size:13px;opacity:.85;margin-top:2px;">{{ $s['date_label'] }}</div></td></tr>
<tr><td style="padding:20px 26px 6px;font-size:15px;line-height:1.5;"><b style="color:{{ $vc }};">{{ $vt }}.</b> Sewing made <b>{{ $n($t['output']) }}</b> pcs against a plan of <b>{{ $n($t['dpr_plan']) }}</b> ({{ $t['pct'] ?? '—' }}%). {{ $t['zero'] }} line(s) made nothing; {{ $t['running'] }} line(s) ran.</td></tr>
<tr><td style="padding:10px 26px;"><table role="presentation" width="100%" cellpadding="0" cellspacing="6"><tr>
    @foreach([['Output today', $n($t['output']), 'Plan '.$n($t['dpr_plan'])], ['Month to date', $n($m['output']), ($m['pct'] ?? '—').'% of '.$n($m['plan'])], ['DHU today', ($s['dhu_today']['dhu'] ?? '—').'%', 'Goal below '.$s['dhu_target'].'%'], ['Shipped (month)', $n($s['ship']['ship']), ($s['ship']['pct'] ?? '—').'% of '.$n($s['ship']['order'])]] as [$l, $v, $sub])
    <td width="25%" valign="top" style="border:1px solid #e3e8f4;border-radius:6px;padding:10px 12px;"><div style="font-size:11px;color:#5d6a89;text-transform:uppercase;">{{ $l }}</div><div style="font-size:21px;font-weight:bold;color:#0f1b4d;">{{ $v }}</div><div style="font-size:12px;color:#4b5778;">{{ $sub }}</div></td>
    @endforeach
</tr></table></td></tr>
<tr><td style="padding:8px 26px;"><div style="font-size:14px;font-weight:bold;margin-bottom:6px;">Month to date · {{ $s['month_label'] }}</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:13px;border-collapse:collapse;">
@foreach([['Short against plan', $n($m['short']).' pcs'], ['Zero-output line days', $m['zero_days'].' ('.$m['planned_zero'].' had a plan)'], ['Style changes', $m['style_changes']], ['Average output per running line', $n($m['avg_output']).' pcs a day'], ['Efficiency', ($m['eff'] ?? '—').'%'], ['DHU month to date', ($s['dhu_mtd']['dhu'] ?? '—').'%']] as [$a, $b])
<tr><td style="border-bottom:1px solid #eef1f8;color:#4b5778;">{{ $a }}</td><td align="right" style="border-bottom:1px solid #eef1f8;font-weight:bold;">{{ $b }}</td></tr>
@endforeach</table></td></tr>
@if(count($s['follow_up']))
<tr><td style="padding:14px 26px 6px;"><div style="font-size:14px;font-weight:bold;margin-bottom:6px;">Lines to follow up today</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:13px;border-collapse:collapse;"><tr style="background:#f3f5fa;color:#4b5778;font-size:11px;text-transform:uppercase;"><td>Line</td><td>Style</td><td align="right">Plan</td><td align="right">Output</td><td align="right">%</td></tr>
@foreach($s['follow_up'] as $l)<tr><td style="border-bottom:1px solid #eef1f8;">Line {{ str_pad($l['line'], 2, '0', STR_PAD_LEFT) }}</td><td style="border-bottom:1px solid #eef1f8;">{{ \Illuminate\Support\Str::limit($l['style'], 28) }}</td><td align="right" style="border-bottom:1px solid #eef1f8;">{{ $n($l['plan']) }}</td><td align="right" style="border-bottom:1px solid #eef1f8;">{{ $n($l['output']) }}</td><td align="right" style="border-bottom:1px solid #eef1f8;color:#b42318;font-weight:bold;">{{ $l['pct'] }}%</td></tr>@endforeach</table></td></tr>
@endif
@if(count($s['top_defects']))
<tr><td style="padding:14px 26px 6px;font-size:13px;"><b style="font-size:14px;">Top defects this month:</b> @foreach($s['top_defects'] as $x){{ $x['name'] }} ({{ $x['share'] }}%){{ $loop->last ? '' : ', ' }}@endforeach</td></tr>
@endif
@if(count($s['next_ship']))
<tr><td style="padding:10px 26px 6px;"><div style="font-size:14px;font-weight:bold;margin-bottom:6px;">Next ex-factory dates</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:13px;border-collapse:collapse;">@foreach($s['next_ship'] as $x)<tr><td style="border-bottom:1px solid #eef1f8;">{{ $x['label'] }}</td><td align="right" style="border-bottom:1px solid #eef1f8;">{{ $n($x['order']) }} pcs ordered · {{ $n($x['pack']) }} packed · ${{ $n($x['plan_fob']) }} FOB</td></tr>@endforeach</table></td></tr>
@endif
@if(count($s['checks']))
<tr><td style="padding:12px 26px;font-size:13px;color:#7a4b00;background:#fff7e6;"><b>Data checks:</b><br>@foreach($s['checks'] as $c){{ $c }}<br>@endforeach</td></tr>
@endif
@if($has)
<tr><td style="padding:14px 26px 6px;"><div style="{{ $h }}">Production by stage · {{ $o['range_label'] }}</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:13px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Stage</td><td align="right">Plan</td><td align="right">Actual</td><td align="right">Variance</td><td align="right">%</td><td align="right">Status</td></tr>
@php
    $sew = $o['sewing']; $su = $o['ship']['upto'];
    $stageRows = [];
    foreach (['cutting' => 'Cutting', 'sewing' => 'Sewing', 'finishing' => 'Finishing'] as $k => $label) {
        $st = $k === 'sewing' ? ['has' => true, 'plan' => $sew['plan'], 'actual' => $sew['output'], 'var' => $sew['var'], 'pct' => $sew['pct']] : ($o['stages'][$k] ?? ['has' => false]);
        $stageRows[] = [$label, $st];
    }
    $stageRows[] = ['Shipped (up to '.\Carbon\Carbon::parse($o['up_to'])->format('j M').')', ['has' => $su['order'] > 0, 'plan' => $su['order'], 'actual' => $su['ship'], 'var' => $su['var'], 'pct' => $su['pct']]];
@endphp
@foreach($stageRows as [$label, $st])
@php [$stt, $stc] = $st['has'] ? $verdict($st['pct']) : ['No data', '#6b7280']; @endphp
<tr><td style="{{ $td }}">{{ $label }}</td>@if($st['has'])<td align="right" style="{{ $td }}">{{ $n($st['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($st['actual']) }}</td><td align="right" style="{{ $td }}color:{{ $st['var'] < 0 ? '#b42318' : '#0b6b4a' }};">{{ $sg($st['var']) }}</td><td align="right" style="{{ $td }}font-weight:bold;">{{ $p($st['pct']) }}</td>@else<td colspan="4" align="right" style="{{ $td }}color:#6b7280;">No data uploaded</td>@endif<td align="right" style="{{ $td }}color:{{ $stc }};font-weight:bold;">{{ $stt }}</td></tr>
@endforeach
</table>
<div style="{{ $small }}color:#4b5778;margin-top:6px;">Efficiency <b>{{ $p($sew['eff']) }}</b> vs plan {{ $p($sew['eff_plan']) }} · Average sewing output <b>{{ $n($sew['avg_day']) }}</b> pcs a day vs plan {{ $n($sew['plan_day']) }} · Per running line <b>{{ $n($sew['avg_line']) }}</b> vs plan {{ $n($sew['plan_line']) }}@if($su['order'] > 0) · FOB shipped <b>${{ $n($su['fob_ship']) }}</b> of ${{ $n($su['fob_plan']) }}@endif</div>
</td></tr>

@if(count($o['floors']))
<tr><td style="padding:14px 26px 6px;"><div style="{{ $h }}">Floor-wise · {{ $o['range_label'] }}</div>
<table role="presentation" width="100%" cellpadding="6" cellspacing="0" style="font-size:13px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Floor</td><td align="right">Plan</td><td align="right">Actual</td><td align="right">Variance</td><td align="right">%</td><td align="right">Efficiency</td><td align="right">Zero days</td></tr>
@foreach($o['floors'] as $f)
<tr><td style="{{ $td }}">{{ $f['label'] }} <span style="color:#8a94ad;">{{ $f['range'] }}</span></td><td align="right" style="{{ $td }}">{{ $n($f['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($f['output']) }}</td><td align="right" style="{{ $td }}color:{{ $f['var'] < 0 ? '#b42318' : '#0b6b4a' }};">{{ $sg($f['var']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($f['pct'])[1] }};">{{ $p($f['pct']) }}</td><td align="right" style="{{ $td }}">{{ $p($f['eff']) }} <span style="color:#8a94ad;">/ {{ $p($f['eff_plan']) }}</span></td><td align="right" style="{{ $td }}">{{ $f['zero'] }}</td></tr>
@endforeach
</table></td></tr>
@endif

@if(count($o['attention']))
<tr><td style="padding:14px 26px 6px;font-size:13px;"><div style="{{ $h }}">Needs attention</div>@foreach($o['attention'] as $a)<div style="padding:3px 0;color:{{ $a['level'] === 'danger' ? '#b42318' : '#7a4b00' }};">• {{ $a['text'] }}</div>@endforeach</td></tr>
@endif
@endif

@if(count($s['all_lines']))
@foreach(collect($s['all_lines'])->chunk($pdf ? 24 : 10000) as $chunk)
<tr><td style="padding:14px 26px 6px;">@if($loop->first)<div style="{{ $h }}">All lines · {{ \Carbon\Carbon::parse($s['date'])->format('d M Y') }}</div>@endif
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Line</td><td>Style</td><td align="right">Plan</td><td align="right">Output</td><td align="right">%</td></tr>
@foreach($chunk as $l)
<tr><td style="{{ $td }}">{{ $ln($l['line']) }}</td><td style="{{ $td }}">{{ \Illuminate\Support\Str::limit($l['style'], 34) }}</td><td align="right" style="{{ $td }}">{{ $n($l['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($l['output']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($l['pct'])[1] }};">{{ $p($l['pct']) }}</td></tr>
@endforeach
@if($loop->last)<tr><td colspan="2" style="font-weight:bold;">Total</td><td align="right" style="font-weight:bold;">{{ $n($t['dpr_plan']) }}</td><td align="right" style="font-weight:bold;">{{ $n($t['output']) }}</td><td align="right" style="font-weight:bold;">{{ $p($t['pct']) }}</td></tr>@endif
</table></td></tr>
@endforeach
@endif

@if($has && count($o['daily']))
@foreach(collect($o['daily'])->chunk($pdf ? 24 : 10000) as $chunk)
<tr><td style="padding:14px 26px 6px;">@if($loop->first)<div style="{{ $h }}">Day by day · {{ $o['range_label'] }}</div>@endif
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Date</td><td align="right">Plan</td><td align="right">Output</td><td align="right">Variance</td><td align="right">%</td><td align="right">Running</td><td align="right">Zero</td><td align="right">Eff.</td></tr>
@foreach($chunk as $r)
<tr><td style="{{ $td }}">{{ $r['label'] }}</td><td align="right" style="{{ $td }}">{{ $n($r['dpr_plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($r['output']) }}</td><td align="right" style="{{ $td }}color:{{ $r['variance'] < 0 ? '#b42318' : '#0b6b4a' }};">{{ $sg($r['variance']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($r['pct'])[1] }};">{{ $p($r['pct']) }}</td><td align="right" style="{{ $td }}">{{ $r['running'] }}</td><td align="right" style="{{ $td }}">{{ $r['zero'] }}</td><td align="right" style="{{ $td }}">{{ $p($r['eff']) }}</td></tr>
@endforeach
</table></td></tr>
@endforeach
@endif

@if($has && count($o['lines']))
@foreach(collect($o['lines'])->chunk($pdf ? 24 : 10000) as $chunk)
<tr><td style="padding:14px 26px 6px;">@if($loop->first)<div style="{{ $h }}">Line-wise · {{ $o['range_label'] }}</div>@endif
<table role="presentation" width="100%" cellpadding="5" cellspacing="0" style="font-size:12px;border-collapse:collapse;"><tr style="{{ $th }}"><td>Line</td><td align="right">Plan</td><td align="right">Output</td><td align="right">%</td><td align="right">Run days</td><td align="right">Zero days</td><td align="right">Style chg.</td><td align="right">Avg / day</td><td align="right">Eff.</td></tr>
@foreach($chunk as $l)
<tr><td style="{{ $td }}">{{ $ln($l['line']) }}</td><td align="right" style="{{ $td }}">{{ $n($l['plan']) }}</td><td align="right" style="{{ $td }}">{{ $n($l['output']) }}</td><td align="right" style="{{ $td }}font-weight:bold;color:{{ $verdict($l['pct'])[1] }};">{{ $p($l['pct']) }}</td><td align="right" style="{{ $td }}">{{ $l['run'] }}</td><td align="right" style="{{ $td }}">{{ $l['zero'] }}</td><td align="right" style="{{ $td }}">{{ $l['changes'] }}</td><td align="right" style="{{ $td }}">{{ $n($l['avg']) }}</td><td align="right" style="{{ $td }}">{{ $p($l['eff']) }}</td></tr>
@endforeach
</table></td></tr>
@endforeach
@endif

<tr><td style="padding:12px 26px;border-top:1px solid #eef1f8;font-size:11px;color:#8a94ad;">@unless($pdf)The same report is attached as PDF and Excel. @endunless Sent automatically by HAPL Threadloop. Status: On track 95% of plan or more, Watch 85–95%, Behind below 85%.</td></tr>
</table>@unless($pdf)</td></tr></table>@endunless</body></html>
