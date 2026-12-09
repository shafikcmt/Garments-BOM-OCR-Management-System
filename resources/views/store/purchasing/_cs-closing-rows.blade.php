{{-- Rows under the items: totals, supplier comments, terms, chosen total, recommendation. Same markup on screen and in the PDF. --}}
            <tr class="tot">
                <td colspan="6" style="background:#fff;"></td>
                @foreach($suppliers as $s)
                    <td colspan="2" class="c">Total</td>
                    <td class="num">{{ $fmt($cs->totalFor($s)) }}</td>
                @endforeach
                <td style="background:#fff;"></td>
            </tr>
            {{-- The optional supplier comments, in a row of their own above
                 the details. Drawn only when at least one supplier has one. --}}
            @if($suppliers->contains(fn ($s) => filled($s->comment)))
                <tr>
                    <td colspan="6"></td>
                    @foreach($suppliers as $s)
                        <td colspan="3" class="terms {{ filled($s->comment) ? 'note' : '' }}">{!! nl2br(e($s->comment)) !!}</td>
                    @endforeach
                    <td></td>
                </tr>
            @endif
            <tr>
                <td colspan="6"></td>
                @foreach($suppliers as $s)
                    <td colspan="3" class="terms">
                        @if(filled($s->terms)){!! nl2br(e($s->terms)) !!}<br>@endif
                        <strong>{{ $s->name }}</strong><br>
                        @if(filled($s->address)){!! nl2br(e($s->address)) !!}<br>@endif
                        @if(filled($s->phone))Call: {{ $s->phone }}@endif
                    </td>
                @endforeach
                <td></td>
            </tr>
            <tr>
                <td colspan="{{ 6 + 3 * $nSup + 1 }}" class="num">Total of the suppliers chosen: <strong>{{ $fmt($cs->chosenTotal()) }}</strong>
                    <span class="muted">(highlighted = chosen supplier, the lowest price unless picked by hand; * = recommended supplier)</span></td>
            </tr>
            <tr>
                <td colspan="{{ 6 + 3 * $nSup + 1 }}" style="vertical-align:top;height:46px;padding:6px 8px;">
                    <strong><em>Recommendation From Committee Members:</em></strong><br>
                    {!! nl2br(e($cs->recommendation)) !!}
                </td>
            </tr>
