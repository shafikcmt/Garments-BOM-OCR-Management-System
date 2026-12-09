{{-- Sign-off boxes and the approver note. --}}
    @php
        $boxes = $cs->signBoxes();
        $width = floor(100 / max(1, count($boxes)));
        $whoFor = fn ($role) => match ($role) {
            'prepared' => $cs->preparerShown() ? [$cs->preparerShown()->name, $cs->prepared_at, $cs->signatureSrc($cs->preparerShown(), $embedSignature ?? false)] : null,
            'checked' => $cs->checkerShown() ? [$cs->checkerShown()->name, $cs->checked_at, $cs->signatureSrc($cs->checkerShown(), $embedSignature ?? false)] : null,
            'approved' => $cs->approvedBy ? [$cs->approvedBy->name, $cs->approved_at, $cs->signatureSrc($cs->approvedBy, $embedSignature ?? false)] : null,
            default => null,
        };
    @endphp
    <table class="sig">
        <tr>
            @foreach($boxes as $box)
                @php $who = $whoFor($box['role']); @endphp
                <td style="width:{{ $width }}%;">
                    <div class="who">@if($who)@if($who[2])<img src="{{ $who[2] }}" alt="" style="max-height:34px;max-width:120px;display:block;margin:0 auto 1px;">@endif{{ $who[0] }}<br>{{ $who[1]?->format('d-m-Y') }}@endif</div>
                    <div class="line">{{ $box['label'] }}</div>
                </td>
            @endforeach
        </tr>
    </table>

    @if(filled($cs->approver_note))
        <div class="box" style="margin-top:8px;"><strong>Approver note:</strong> {!! nl2br(e($cs->approver_note)) !!}</div>
    @endif
