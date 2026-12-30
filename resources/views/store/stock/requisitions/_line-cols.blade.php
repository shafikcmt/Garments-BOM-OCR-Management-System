{{--
    Column widths of the on-screen items table (Monthly Report and a
    requisition's page). Left to itself the browser gave every spare pixel to
    the one column holding a long text: a single long remark left a wide empty
    area on the right when only 1 month was shown.

    Each column gets a share instead, so the table fills its box and stays
    balanced for any number of planning groups, and scrolls sideways only when
    the box is narrower than the columns need.

    $groups        how many extra "To Be Procured for N months" groups
    $withCategory  a Category column after Type (a requisition's page)
    $scale         for a page with larger type
--}}
@php
    $widths = array_merge(
        [44, 105, 230, 60, 140, 60],                          // SL, SKU, Item, Uom, Specification, Type
        ($withCategory ?? false) ? [110] : [],
        [162],                                                // User Dept. / Section
        [98, 80, 80, 90],                                     // Requested, Stock, Safety, Consumption
        [65, 75, 110],                                        // Last purchase: Qty, Rate, Date
        [75, 78, 118],                                        // To Be Procured: Qty, Rate, Amount
        ...array_fill(0, $groups ?? 0, [75, 78, 118]),
    );
    $widths[] = 150;                                          // Remarks
    $total = array_sum($widths);
@endphp
<colgroup>
    @foreach($widths as $width)<col style="width: {{ round($width / $total * 100, 3) }}%;">@endforeach
</colgroup>
<style>
    .gx-line-table { table-layout: fixed; width: 100%; min-width: {{ (int) round($total * ($scale ?? 1)) }}px !important; }
    .gx-line-table thead th { white-space: normal !important; overflow-wrap: normal; word-break: normal; }
    .gx-line-table tbody td { overflow-wrap: anywhere; }
    .gx-line-table tbody td.text-end, .gx-line-table tbody td.text-nowrap { overflow-wrap: normal; }
</style>
