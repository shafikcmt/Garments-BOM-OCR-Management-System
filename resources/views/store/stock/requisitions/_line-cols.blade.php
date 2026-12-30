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
    $adjust        an Adj. Qty column after To Be Procured Qty
    $scale         for a page with larger type
--}}
@php
    $widths = array_merge(
        [44, 105, 230, 60, 140, 60],                          // SL, SKU, Item, Uom, Specification, Type
        ($withCategory ?? false) ? [110] : [],
        [162],                                                // User Dept. / Section
        [98, 80, 80, 90],                                     // Requested, Stock, Safety, Consumption
        [65, 75, 110],                                        // Last purchase: Qty, Rate, Date
        ($adjust ?? false) ? [75, 92, 78, 128] : [75, 78, 128], // To Be Procured: Qty, (Adj. Qty), Rate, Amount
        ...array_fill(0, $groups ?? 0, [75, 78, 128]),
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
    /* A total is the longest figure in its column: one line, at the size of the
       figures above it, so it never breaks ("12,221,138.3 / 4"). */
    .gx-line-table > tfoot > tr > td { white-space: nowrap; overflow-wrap: normal; }
    .gx-line-table > tfoot > tr > td.fw-bold { font-size: .875rem; }
</style>
@if($adjust ?? false)
    <style>
        .gx-line-table td.gx-adj .js-adj { font-weight: 700; padding-left: .3rem; padding-right: .4rem; }
        .gx-line-table td.gx-adj.is-adjusted { background: #fef3c7; }
        /* The item name stays in view while the table is moved sideways to Adj. Qty. */
        .gx-line-table thead tr:first-child th:nth-child(3),
        .gx-line-table tr[data-gx-row] td:nth-child(3) { position: sticky; left: 0; background: #f8fafc; box-shadow: 1px 0 0 #e2e8f0; }
        .gx-line-table tr[data-gx-row] td:nth-child(3) { z-index: 1; }
    </style>
@endif
