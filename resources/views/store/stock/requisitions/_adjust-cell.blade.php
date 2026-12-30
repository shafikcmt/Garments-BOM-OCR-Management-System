{{--
    The Adj. Qty cell: a box for whoever may adjust, else the figure. An
    adjusted figure is highlighted.
    Expects: $line, $calculated, $value, $rate, $editable.
--}}
@php($isAdjusted = $value !== null && ($calculated === null || abs((float) $value - (float) $calculated) > 0.00005))
<td @class(['text-end fw-bold gx-adj', 'is-adjusted' => $isAdjusted])>
    @if($editable)
        <input type="text" inputmode="numeric" maxlength="10" autocomplete="off" class="form-control form-control-sm text-end js-adj"
               value="{{ \App\Support\Quantity::wholePlain($value) }}"
               data-line="{{ $line->id }}" data-rate="{{ (float) ($rate ?? 0) }}"
               data-calculated="{{ \App\Support\Quantity::wholePlain($calculated) }}" data-saved="{{ \App\Support\Quantity::wholePlain($value) }}"
               aria-label="Adj. Qty for {{ $line->displayName() }}">
    @else
        {{ $qty($value) }}
    @endif
</td>
