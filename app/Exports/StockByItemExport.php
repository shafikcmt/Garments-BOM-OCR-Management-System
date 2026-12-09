<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Exportable;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/** Stock by Item as a plain sheet with real numbers, the same figures as the screen. */
class StockByItemExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    use Exportable;

    /** @param  list<list<mixed>>  $rows */
    public function __construct(private readonly array $rows)
    {
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function headings(): array
    {
        return ['Item Code', 'Item', 'Lines', 'Received', 'Bulk Issue', 'Sample', 'Running', 'Liability', 'Dead', 'Total Closing'];
    }

    public function title(): string
    {
        return 'Stock by Item';
    }
}
