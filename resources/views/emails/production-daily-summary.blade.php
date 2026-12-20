@php
    $t = $s['today']; $m = $s['mtd'];
    $verdict = fn ($p) => $p === null ? ['No plan', '#6b7280'] : ($p >= 95 ? ['On track', '#0b6b4a'] : ($p >= 85 ? ['Watch', '#b45309'] : ['Behind', '#b42318']));
    [$vt, $vc] = $verdict($t['pct']);
    $n = fn ($v) => number_format($v);
@endphp
<!DOCTYPE html>
<html><body style="margin:0;background:#f3f5fa;font-family:Arial,Helvetica,sans-serif;color:#1b2540;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5fa;"><tr><td align="center" style="padding:20px 10px;">
<table role="presentation" width="680" cellpadding="0" cellspacing="0" style="max-width:680px;width:100%;background:#ffffff;border-radius:8px;">
<tr><td style="padding:22px 26px;background:#0f1b4d;border-radius:8px 8px 0 0;color:#ffffff;"><div style="font-size:12px;letter-spacing:1px;opacity:.8;">HUMANA APPARELS · PRODUCTION</div><div style="font-size:21px;font-weight:bold;margin-top:4px;">Daily Production Summary</div><div style="font-size:13px;opacity:.85;margin-top:2px;">{{ $s['date_label'] }}</div></td></tr>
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
<tr><td align="center" style="padding:20px 26px 26px;"><a href="{{ $url }}" style="background:#1f4e79;color:#ffffff;text-decoration:none;padding:11px 22px;border-radius:6px;font-size:14px;font-weight:bold;">Open full dashboard</a></td></tr>
<tr><td style="padding:12px 26px;border-top:1px solid #eef1f8;font-size:11px;color:#8a94ad;">Sent automatically by HAPL Threadloop. Status: On track 95% of plan or more, Watch 85–95%, Behind below 85%.</td></tr>
</table></td></tr></table></body></html>
