<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** The numbers the dashboard charts read: one block per chart, title in row 1, headings in row 2, data from row 3. */
class ProductionChartDataSheet implements WithEvents, WithTitle
{
    /** @param array<string, array{title: string, headings: list<string>, rows: list<list<mixed>>, col: int}> $blocks */
    public function __construct(private array $blocks)
    {
    }

    public function title(): string
    {
        return 'Chart Data';
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->write($e->sheet->getDelegate())];
    }

    private function write(Worksheet $ws): void
    {
        $ws->getTabColor()->setRGB('94A3B8');
        foreach ($this->blocks as $b) {
            $ws->setCellValue([$b['col'], 1], $b['title']);
            foreach (array_merge([$b['headings']], $b['rows']) as $r => $row) {
                foreach ($row as $c => $v) {
                    if ($v !== null) {
                        $ws->setCellValueExplicit([$b['col'] + $c, $r + 2], $v, is_string($v) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
                    }
                }
            }
            foreach (array_keys($b['headings']) as $c) {
                $ws->getColumnDimension(Coordinate::stringFromColumnIndex($b['col'] + $c))->setWidth($c === 0 ? 24 : 12);
            }
        }
        $ws->getStyle('1:2')->getFont()->setBold(true);
        $ws->freezePane('A3');
    }
}
