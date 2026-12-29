<?php

namespace App\Exports;

use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * One table of the production report in the style of the dashboard: a navy title band with one sentence, a
 * heading row that stays in view, filter buttons, real dates and numbers, and green / amber / red on the columns
 * that compare with plan. The charts of the table stand to its right.
 * Headings are in row 4 and data starts in row 5.
 */
class ProductionTableSheet implements WithCharts, WithEvents, WithTitle
{
    /** Columns coloured by "95% or more / 85-95% / below 85%". */
    private const STATUS_COLUMNS = ['Achieved %', 'Packed %'];

    private const HEAD = 4;

    private const CHART_WIDTH = 640;

    private const CHART_HEIGHT = 270;

    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows  a zero is written as 0; only null leaves a cell empty
     * @param  string  $heading  the title in the band, with $says as the sentence under it
     * @param  list<Chart>  $charts  drawn under each other
     */
    public function __construct(private string $title, private array $headings, private array $rows, private string $heading, private string $says = '', private array $charts = [], private string $tab = '1F5FA8')
    {
    }

    public function title(): string
    {
        return $this->title;
    }

    /** The charts are added while the sheet is drawn; the interface makes the writer include them. */
    public function charts(): array
    {
        return [];
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->write($e->sheet->getDelegate())];
    }

    private function write(Worksheet $ws): void
    {
        $count = count($this->headings);
        $last = Coordinate::stringFromColumnIndex($count);
        $head = self::HEAD;
        $end = count($this->rows) + $head;
        $ws->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $ws->getTabColor()->setRGB($this->tab);
        $ws->setShowGridlines(false);

        foreach ($this->headings as $i => $heading) {
            $this->column($ws, $i, $heading, $end);
        }

        $right = $this->charts === [] ? $last : $this->drawCharts($ws, $count);
        $this->band($ws, $right);

        $ws->getStyle("A{$head}:{$last}{$head}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F1B4D']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DCE6F7']],
            'alignment' => ['vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '1F5FA8']]],
        ]);
        $ws->getRowDimension($head)->setRowHeight(24);
        if ($end > $head) {
            $first = $head + 1;
            $ws->getStyle("A{$first}:{$last}{$end}")->applyFromArray(['borders' => [
                'bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3E8F4']],
                'horizontal' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E3E8F4']],
            ]]);
            $ws->setAutoFilter("A{$head}:{$last}{$end}");
            for ($r = $first; $r <= $end; $r++) {
                $ws->getRowDimension($r)->setRowHeight(17);
            }
        }
        $ws->freezePane('B'.($head + 1));
        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)
            ->setFitToWidth(1)->setFitToHeight(0)->setRowsToRepeatAtTopByStartAndEnd(1, $head);
        $ws->getPageMargins()->setTop(0.3)->setBottom(0.3)->setLeft(0.25)->setRight(0.25);
    }

    /** Title and sentence on navy, over the table and its charts. */
    private function band(Worksheet $ws, string $right): void
    {
        $ws->getStyle("A1:{$right}2")->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F1B4D');
        foreach ([1 => [$this->heading, 15, true, 'FFFFFF', 28], 2 => [$this->says, 10, false, 'C9D3EE', 20], 3 => ['', 10, false, 'FFFFFF', 10]] as $row => [$text, $size, $bold, $color, $height]) {
            $ws->setCellValueExplicit('A'.$row, $text, DataType::TYPE_STRING);
            $ws->getStyle('A'.$row)->applyFromArray(['font' => ['bold' => $bold, 'size' => $size, 'color' => ['rgb' => $color]], 'alignment' => ['vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_LEFT, 'indent' => 1]]);
            $ws->getRowDimension($row)->setRowHeight($height);
        }
    }

    /** One chart under the other, right of the table. Their size is fixed, so a filter that hides rows does not squeeze them. */
    private function drawCharts(Worksheet $ws, int $count): string
    {
        $ws->getColumnDimensionByColumn($count + 1)->setWidth(2);
        for ($i = 2; $i <= 9; $i++) {
            $ws->getColumnDimensionByColumn($count + $i)->setWidth(11);
        }
        $col = Coordinate::stringFromColumnIndex($count + 2);
        foreach ($this->charts as $i => $chart) {
            // Rows are 17 pt high, about 23 pixels, from the first data row down (rows 1 to 4 repeat on every printed page).
            $chart->setTopLeftPosition($col.(self::HEAD + 1 + $i * 13), 0, 0);
            $chart->setOneCellAnchor(true);
            $chart->setBottomRightPosition('', self::CHART_WIDTH, self::CHART_HEIGHT);
            $ws->addChart($chart);
        }
        for ($r = count($this->rows) + self::HEAD + 1; $r <= self::HEAD + count($this->charts) * 13; $r++) {
            $ws->getRowDimension($r)->setRowHeight(17);
        }

        return Coordinate::stringFromColumnIndex($count + 9);
    }

    private function column(Worksheet $ws, int $i, string $heading, int $end): void
    {
        $col = Coordinate::stringFromColumnIndex($i + 1);
        $isDate = in_array($heading, ['Date', 'Ex-factory Date'], true);
        $isStatus = in_array($heading, self::STATUS_COLUMNS, true);
        $numbers = false;
        $decimals = false;
        $width = mb_strlen($heading) + 4; // room for the filter button

        $ws->setCellValueExplicit($col.self::HEAD, $heading, DataType::TYPE_STRING);
        foreach ($this->rows as $r => $row) {
            $v = $row[$i] ?? null;
            $at = $col.($r + self::HEAD + 1);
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
        $style = $ws->getStyle($col.(self::HEAD + 1).":{$col}".max(self::HEAD + 1, $end));
        if ($isDate) {
            $style->getNumberFormat()->setFormatCode('dd mmm yyyy');
            $ws->getStyle($col.self::HEAD.":{$col}".max(self::HEAD + 1, $end))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        } elseif ($heading === 'Value') { // Key Figures: words, pieces and percentages in one column
            foreach ($this->rows as $r => $row) {
                $ws->getStyle($col.($r + self::HEAD + 1))->getNumberFormat()->setFormatCode(is_float($row[$i]) && floor($row[$i]) !== $row[$i] ? '0.0#' : '#,##0');
            }
            $style->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
            $ws->getStyle($col.self::HEAD)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        } elseif ($numbers) {
            $style->getNumberFormat()->setFormatCode($heading === 'Variance' ? '#,##0;[Red]-#,##0;0' : ($decimals || str_contains($heading, '%') ? '0.0' : '#,##0'));
            $ws->getStyle($col.self::HEAD)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        } else {
            $ws->getStyle($col.self::HEAD.":{$col}".max(self::HEAD + 1, $end))->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT)->setIndent(1);
        }
    }
}
