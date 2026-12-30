{{--
    One section of the monthly Purchase Requisition report — the "ALL" list or
    a single category — column for column with the reference workbook's row
    9 / row 10 header pair.

    Shared by the PDF and the Excel export so a downloaded sheet can never
    disagree with the printed page.

    Expects: $rows, and the $qty / $money / $date formatters.

    $individualLayout: an Individual requisition has no planning columns and no
    acknowledgement blocks. Every other sheet (Monthly, Final, the monthly
    report) carries a "To Be Procured for N months" group (Qty, Rate, Value:
    App\Support\PlanningQty) per month in $planningMonths (2 and 3 by default),
    shown to the Store only.

    $withAdjustment (a Final Requisition, for the Store): an Adj. Qty column after
    To Be Procured Qty. It holds the quantity to buy, the calculated one until
    the Store changes it, and the Amount is Adj. Qty x Rate.

    $withCategory (the Final Requisition) adds a Category column after Type
    and groups the rows by category — largest spend first, the order of the
    Category Summary — each group closed by a highlighted "Category Sum" row.
--}}
@php
    $forExcel = $forExcel ?? false;
    $withCategory = $withCategory ?? false;
    $individualLayout = $individualLayout ?? false;
    $sectionTotal = $rows->sum('amount');
    $planningMonths = $individualLayout ? [] : ($planningMonths ?? \App\Support\PlanningMonths::DEFAULT);
    $adjust = ($withAdjustment ?? false) ? 1 : 0;
    $columns = 17 + $adjust + 3 * count($planningMonths) + ($withCategory ? 1 : 0);

    // Planning value of a set of rows, for N months (rows that hide it count 0).
    $planValue = fn ($set, int $months) => $set->sum(fn ($r) => \App\Support\PlanningQty::forRow($r, $months)['value'] ?? 0);
    // The Store's view only: for anyone else the planning cells and their totals stay empty.
    $planShown = $rows->contains(fn ($r) => empty($r['hide_planning']));
    $planMoney = fn ($v) => $planShown ? $money($v) : '';

    // The lines in print order, with a sum row after each category.
    $entries = [];
    if ($withCategory) {
        foreach (\App\Support\CategoryGroups::ofRows($rows) as $category => $group) {
            foreach ($group as $line) {
                $entries[] = ['row' => $line];
            }
            $entries[] = [
                'sum' => $category,
                'qty' => $group->sum('qty_requested'),
                'tbp' => $group->sum('to_be_procured'),
                'calculated' => $group->sum('calculated_procure'),
                'amount' => $group->sum('amount'),
                'plans' => array_map(fn (int $m) => $planValue($group, $m), $planningMonths),
            ];
        }
    } else {
        foreach ($rows as $line) {
            $entries[] = ['row' => $line];
        }
    }
    $serial = 0;

    // PDF column widths, in % of the page, one per printed column. Sized so a
    // date, a 1,234,567.00 amount and each header word fit on one line. What a
    // sheet leaves out (Category, the planning columns) goes to the text
    // columns. Excel sizes its own columns.
    //
    // The widths are drawn for two planning groups. Fewer give their room to
    // the text columns; more shrink every column, and the type with them, so
    // the sheet still fits one A4 page across.
    $widths = [];
    $shrink = 1;
    if (! $forExcel) {
        $spare = ($withCategory ? 0 : 5.2) + 11.7 * (2 - count($planningMonths)) - 2.9 * $adjust;
        $adjCol = $adjust ? [2.9] : [];
        $shrink = 100 / max(100, 100 - min(0, $spare));
        $spare = max(0, $spare);
        $widths = array_merge(
            [2, 9 + $spare * 0.4, 4.1, 5.7 + $spare * 0.25, 4],     // SL, Item, Uom, Specification, Type
            $withCategory ? [5.2] : [],
            [4.8 + $spare * 0.1],                                     // User Dept.
            [4, 2.9, 2.9, 4.7],                                       // Requested, Stock, Safety, Consumption
            [2.9, 3.7, 5.1],                                          // Last purchase: Qty, Rate, Date
            [2.9, ...$adjCol, 3.7, 5.1],                              // To be procured: Qty, (Adj. Qty), Rate, Amount
            array_merge(...array_fill(0, count($planningMonths), [2.9, 3.7, 5.1])), // each planning group: Qty, Rate, Value
            [3.9 + $spare * 0.25],                                    // Remarks
        );
        $widths = array_map(fn ($w) => $w * $shrink, $widths);
    }
@endphp

@if($shrink < 1)
    <style>
        .report-table.requisition-table th { font-size: {{ round(6.4 * $shrink, 2) }}px; }
        .report-table.requisition-table th.num { font-size: {{ round(5.8 * $shrink, 2) }}px; }
        .report-table.requisition-table td { font-size: {{ round(6.6 * $shrink, 2) }}px; padding-left: 1px; padding-right: 1px; }
        .report-table.requisition-table tr.widths th { font-size: 0; }
    </style>
@endif
<table class="report-table requisition-table">
    <thead>
        @if($widths)
            {{-- The PDF engine takes a fixed table's widths from its first row
                 only, and only from cells that span one column. The heading
                 row spans ("Stock Details"), so this empty row carries them. --}}
            <tr class="widths">@foreach($widths as $width)<th style="width: {{ round($width, 2) }}%;"></th>@endforeach</tr>
        @endif
        <tr>
            <th rowspan="2">SL</th>
            <th rowspan="2">Name of Item's</th>
            <th rowspan="2">Uom</th>
            <th rowspan="2">Specification / Brand &amp; Model</th>
            <th rowspan="2">Type (Replace/ New)</th>
            @if($withCategory)<th rowspan="2">Category</th>@endif
            <th rowspan="2">User Dept./ Section</th>
            <th colspan="4">Stock Details</th>
            <th colspan="3">Last Purchase Details</th>
            {{-- On a Monthly sheet the stock-based figure is the first horizon. --}}
            <th colspan="{{ 3 + $adjust }}">{{ $individualLayout ? 'To Be Procured' : 'To Be Procured for 1 month' }}</th>
            @foreach($planningMonths as $months)
                <th colspan="3">To Be Procured for {{ $months }} months</th>
            @endforeach
            <th rowspan="2">Remarks</th>
        </tr>
        <tr>
            <th class="num">Qty Requested</th>
            {{-- "Stock Allocated" on the Section-wise report: the part of the
                 item's stock given to that section. --}}
            <th class="num">{{ $stockLabel ?? 'Stock in Hand' }}</th>
            <th class="num">Safety Stock</th>
            <th class="num">Consumption (Last Month)</th>
            <th class="num">Qty</th>
            <th class="num">Approx Rate</th>
            <th class="num">Date</th>
            <th class="num">Qty</th>
            @if($adjust)<th class="num">Adj. Qty</th>@endif
            <th class="num">Rate Appx.</th>
            <th class="num">Amount</th>
            @foreach($planningMonths as $months)
                <th class="num">Qty</th>
                <th class="num">Rate</th>
                <th class="num">Value</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @forelse($entries as $entry)
            @if(isset($entry['sum']))
                {{-- Category Sum: the category's own figures, highlighted. --}}
                <tr class="cat-sum">
                    <td colspan="7" class="total-label">Category Sum: {{ $entry['sum'] }}</td>
                    <td class="num">{{ $qty($entry['qty']) }}</td>
                    <td colspan="6"></td>
                    @if($adjust)<td class="num">{{ $qty($entry['calculated']) }}</td>@endif
                    <td class="num">{{ $qty($entry['tbp']) }}</td>
                    <td></td>
                    <td class="num">{{ $money($entry['amount']) }}</td>
                    @foreach($entry['plans'] as $planTotal)
                        <td colspan="2"></td><td class="num">{{ $planMoney($planTotal) }}</td>
                    @endforeach
                    <td></td>
                </tr>
                @continue
            @endif
            @php($row = $entry['row'])
            <tr>
                <td class="num">{{ ++$serial }}</td>
                {{-- The item name only; the sheets a row came from are listed
                     in the header's Requisition No. A line naming something
                     not in the Item Master says so next to the name, on paper
                     and in the spreadsheet both — it tells Store the item has
                     still to be added before it can ever be received against. --}}
                @php($notInMaster = ($row['is_custom_item'] ?? false)
                    ? ' ('.\App\Models\PurchaseRequisitionItem::NOT_IN_MASTER_NOTE.')'
                    : '')
                <td>{{ $row['item_name'] }}{{ $notInMaster }}</td>
                <td class="one-line">{{ $row['uom'] ?: '—' }}</td>
                <td>{{ $row['specification'] ?: '-' }}</td>
                <td class="one-line">{{ $row['type'] ? ($typeLabels[$row['type']] ?? $row['type']) : '-' }}</td>
                @if($withCategory)<td>{{ $row['category'] ?: '-' }}</td>@endif
                <td>{{ $row['user_dept'] ?: '-' }}</td>

                <td class="num">{{ $qty($row['qty_requested']) }}</td>
                <td class="num">{{ $qty($row['stock_in_hand']) }}</td>
                {{-- Safety Stock: at most 2 decimals on paper; Excel keeps the real figure. --}}
                <td class="num">{{ ($forExcel ?? false) ? $qty($row['safety_stock']) : \App\Support\Quantity::safety($row['safety_stock'], '-') }}</td>
                <td class="num">{{ $qty($row['consumption_last_month']) }}</td>

                <td class="num">{{ $qty($row['last_purchase_qty']) }}</td>
                <td class="num">{{ $money($row['last_purchase_rate']) }}</td>
                <td class="num nowrap">{{ $date($row['last_purchase_date']) }}</td>

                @if($adjust)<td class="num">{{ $qty($row['calculated_procure']) }}</td>@endif
                <td class="num">{{ $qty($row['to_be_procured']) }}</td>
                <td class="num">{{ $money($row['rate_appx']) }}</td>
                <td class="num">{{ $money($row['amount']) }}</td>

                @foreach($planningMonths as $months)
                    @php($plan = \App\Support\PlanningQty::forRow($row, $months))
                    <td class="num">{{ $plan ? $qty($plan['qty']) : '' }}</td>
                    <td class="num">{{ $plan ? $money($plan['rate']) : '' }}</td>
                    <td class="num">{{ $plan ? $money($plan['value']) : '' }}</td>
                @endforeach

                <td>{{ $row['remarks'] ?: '-' }}</td>
            </tr>
        @empty
            <tr><td colspan="{{ $columns }}" class="empty">{{ $emptyMessage ?? 'No requisitions raised in this month.' }}</td></tr>
        @endforelse
    </tbody>
    @if($rows->isNotEmpty())
        <tfoot>
            {{-- "Total-" with the Amount sum, exactly where the reference
                 workbook puts it (column P). --}}
            <tr class="total">
                <td colspan="{{ ($withCategory ? 16 : 15) + $adjust }}" class="total-label">Total-</td>
                <td class="num">{{ $money($sectionTotal) }}</td>
                {{-- The value of each planning horizon, one under its own Value column. --}}
                @foreach($planningMonths as $months)
                    <td colspan="2"></td><td class="num">{{ $planMoney($planValue($rows, $months)) }}</td>
                @endforeach
                <td></td>
            </tr>
        </tfoot>
    @endif
</table>
