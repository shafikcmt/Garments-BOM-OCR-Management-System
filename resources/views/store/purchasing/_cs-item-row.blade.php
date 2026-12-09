{{-- One item row of the Comparative Statement sheet. Vars: $item, $i, $suppliers, $fmt, $qty, $noTop. --}}
    <tr class="{{ trim((!empty($noTop) ? 'nt ' : '').(!empty($pageBreak) ? 'pb' : '')) }}">
        <td class="c">{{ $i + 1 }}</td>
        <td>{{ $item->item_name }}</td>
        <td class="c">{{ $item->uom }}</td>
        <td class="num">{{ $qty($item->qty) }}</td>
        <td>{{ $item->specification }}</td>
        <td>{{ $item->current_supplier }}</td>
        @php
            // The cell that is highlighted is the supplier CHOSEN for this item (the lowest
            // price by default, or the one the committee picked by hand). An item with no
            // choice saved yet falls back to the lowest price.
            $prices = $suppliers->map(fn ($s) => $item->quoteFor($s->id)?->unit_price)->filter(fn ($p) => $p !== null && (float) $p > 0);
            $lowest = $prices->isNotEmpty() ? (float) $prices->min() : null;
            $chosenId = $item->selected_supplier_id && $suppliers->contains('id', (int) $item->selected_supplier_id) ? (int) $item->selected_supplier_id : null;
        @endphp
        @foreach($suppliers as $s)
            @php
                $quote = $item->quoteFor($s->id);
                $isLowest = $chosenId
                    ? $chosenId === (int) $s->id && $quote?->unit_price !== null
                    : ($lowest !== null && $quote?->unit_price !== null && abs((float) $quote->unit_price - $lowest) < 0.00001);
            @endphp
            <td>{{ $quote?->specification }}</td>
            <td class="num {{ $isLowest ? 'lowest' : '' }}">{{ $quote?->unit_price !== null ? $fmt($quote->unit_price) : '' }}</td>
            <td class="num">{{ $quote?->unit_price !== null ? $fmt($item->qty * $quote->unit_price) : '' }}</td>
        @endforeach
        <td>{{ $item->remarks }}</td>
    </tr>
