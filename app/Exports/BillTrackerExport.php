<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithTitle;

/** The Bill Tracker as an Excel sheet: the received-bill tracker's columns, with the days worked out. */
class BillTrackerExport implements FromView, ShouldAutoSize, WithTitle
{
    /** @param  Collection<int, \App\Models\GsBillTracking>  $bills */
    public function __construct(private readonly Collection $bills)
    {
    }

    public function view(): \Illuminate\Contracts\View\View
    {
        return view('store.purchasing.bill-tracker-excel', ['bills' => $this->bills]);
    }

    public function title(): string
    {
        return 'Received Bill Tracker';
    }
}
