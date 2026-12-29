<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One table of the production report: navy heading row that stays in view, filter buttons, real dates
 * and numbers, and the same green / amber / red as the dashboard on the columns that compare with plan.
 * Headings stay in row 1 and data starts in row 2, so filters and pivot tables work as before.
 */
class ProductionTableSheet implements WithEvents, WithTitle
{
    /** Columns coloured by "95% or more / 85-95% / below 85%". */
    private const STATUS_COLUMNS = ['Achieved %', 'Packed %'];

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows  a zero is written as 0; only null leaves a cell empty
     */
    public function __construct(private string $title, private array $headings, private array $rows, private string $tab = '1F5FA8')
    {
    }

    public function title(): string
    {
        return $this->title;
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->write($e->sheet->getDelegate())];
    }

    private function write(Worksheet $ws): void
    {
        $last = Coordinate::stringFromColumnIndex(count($this->headings));
        $end = count($this->rows) + 1;
        $ws->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $ws->getTabColor()->setRGB($this->tab);
        $ws->setShowGridlines(false);

        foreach ($this->headings as $i => $heading) {
            $this->column($ws, $i, $heading, $end);
        }

        $ws->getStyle("A1:{$last}1")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '0F1B4D']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
        ]);
        $ws->getRowDimension(1)->setRowHeight(24);
        if ($end > 1) {
            $ws->getStyle("A2:{$last}{$end}")->applyFromArray(['borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3E8F4']],
                'horizontal' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3E8F4']],
            ]]);
            $ws->setAutoFilter("A1:{$last}{$end}");
        }
        $ws->freezePane('B2');
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, 1);
    }

    private function column(Worksheet $ws, int $i, string $heading, int $end): void
    {
        $col = Coordinate::stringFromColumnIndex($i + 1);
        $isDate = in_array($heading, ['Date', 'Ex-factory Date'], true);
        $isStatus = in_array($heading, self::STATUS_COLUMNS, true);
        $numbers = false;
        $decimals = false;
        $width = mb_strlen($heading) + 4; // room for the filter button

        $ws->setCellValueExplicit($col.'1', $heading, DataType::TYPE_STRING);
        foreach ($this->rows as $r => $row) {
            $v = $row[$i] ?? null;
            $at = $col.($r + 2);
            if ($v === null || $v === '') {
                continue;
            }
            if ($isDate) {
                $ws->setCellValue($at, Date::PHPToExcel(Carbon::parse($v)->startOfDay()));
                $width = max($width, 14);
            } elseif (is_int($v) || is_float($v)) {
                $ws->setCellValueExplicit($at, $v, DataType::TYPE_NUMERIC);
                $numbers = true;
                $decimals = $decimals || is_float($v) && floor($v) !== $v;
                if ($isStatus) {
                    [$dark, $light] = ProductionDashboardSheet::textAndFill((float) $v);
                    $ws->getStyle($at)->applyFromArray(['font' => ['bold' => true, 'color' => ['rgb' => $dark]], 'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $light]]]);
                }
            } else {
                $ws->setCellValueExplicit($at, (string) $v, DataType::TYPE_STRING);
                if (is_numeric($v)) {
                    $ws->getCell($at)->getIgnoredErrors()->setNumberStoredAsText(true); // a style code such as 814144
                }
                $width = max($width, min(90, mb_strlen((string) $v) * 1.1 + 4));
            }
        }

        $ws->getColumnDimension($col)->setWidth(max(10, $width));
        $style = $ws->getStyle("{$col}2:{$col}".max(2, $end));
        if ($isDate) {
            $style->getNumberFormat()->setFormatCode('dd mmm yyyy');
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        } elseif ($heading === 'Value') { // Key Figures: words, pieces and percentages in one column
            foreach ($this->rows as $r => $row) {
                $ws->getStyle($col.($r + 2))->getNumberFormat()->setFormatCode(is_float($row[$i]) && floor($row[$i]) !== $row[$i] ? '0.0#' : '#,##0');
            }
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            $ws->getStyle($col.'1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        } elseif ($numbers) {
            $style->getNumberFormat()->setFormatCode($heading === 'Variance' ? '#,##0;[Red]-#,##0;0' : ($decimals || str_contains($heading, '%') ? '0.0' : '#,##0'));
            $ws->getStyle($col.'1')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        } else {
            $ws->getStyle("{$col}1:{$col}".max(2, $end))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        }
    }
}
