@php
    use App\Models\GsBillTracking;
    $date = fn ($d) => $d ? $d->format('d-M-Y') : '';
@endphp
<table>
    <thead>
        <tr>
            <th>SL</th>
            <th>Challan Date</th>
            <th>Challan No / Invoice No</th>
            <th>Supplier Name</th>
            <th>GRN No</th>
            <th>PO No</th>
            <th>Amount</th>
            <th>Days Given</th>
            @foreach(GsBillTracking::STAGES as $label)
                <th>{{ $label }}</th>
                <th>{{ $label }} Days</th>
            @endforeach
            <th>Waiting At</th>
            <th>Waiting Days</th>
            <th>Remarks</th>
        </tr>
    </thead>
    <tbody>
        @foreach($bills as $i => $b)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $date($b->challan_date) }}</td>
                <td>{{ $b->challan_no }}</td>
                <td>{{ $b->supplier_name }}</td>
                <td>{{ $b->grn_nos }}</td>
                <td>{{ $b->po_nos }}</td>
                <td>{{ $b->amount() }}</td>
                <td>{{ $b->daysGiven() }}</td>
                @foreach(GsBillTracking::STAGES as $column => $label)
                    <td>{{ $date($b->{$column}) }}</td>
                    <td>{{ $b->daysAt($column) }}</td>
                @endforeach
                <td>{{ $b->currentStageLabel() }}</td>
                <td>{{ $b->waitingDays() }}</td>
                <td>{{ $b->remarks }}</td>
            </tr>
        @endforeach
    </tbody>
</table>
