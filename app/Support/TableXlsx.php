<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** A plain table as an .xlsx download: a title, a heading row, the rows, optional totals. */
final class TableXlsx
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<mixed>>  $rows  numbers stay numbers, dates are 'Y-m-d' strings
     * @param  array<int, string>  $formats  column index => number format code
     * @param  list<mixed>|null  $totals
     */
    public static function download(string $filename, string $title, array $headings, array $rows, array $formats = [], ?array $totals = null): StreamedResponse
    {
        $book = new Spreadsheet();
        $ws = $book->getActiveSheet();
        $ws->setTitle(mb_substr($title, 0, 30));
        $cols = count($headings);
        $last = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($cols);

        $ws->setCellValue('A1', $title);
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        foreach ($headings as $i => $heading) {
            $ws->setCellValue([$i + 1, 3], $heading);
        }
        $ws->getStyle("A3:{$last}3")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E5E7EB']],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $r = 3;
        foreach ($rows as $row) {
            $r++;
            foreach (array_values($row) as $i => $value) {
                self::put($ws, $i + 1, $r, $value);
            }
        }
        if ($totals !== null) {
            $r++;
            foreach (array_values($totals) as $i => $value) {
                self::put($ws, $i + 1, $r, $value);
            }
            $ws->getStyle("A{$r}:{$last}{$r}")->getFont()->setBold(true);
        }

        foreach ($formats as $i => $code) {
            $letter = \PhpOffice\PhpSpreadsheet\Cell\Coordinate::stringFromColumnIndex($i + 1);
            $ws->getStyle("{$letter}4:{$letter}{$r}")->getNumberFormat()->setFormatCode($code);
        }
        for ($i = 1; $i <= $cols; $i++) {
            $ws->getColumnDimensionByColumn($i)->setAutoSize(true);
        }
        $ws->freezePane('A4');

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $filename, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }

    private static function put($ws, int $col, int $row, mixed $value): void
    {
        if ($value === null || $value === '') {
            return;
        }
        if (is_int($value) || is_float($value)) {
            $ws->setCellValue([$col, $row], $value);
        } else {
            $ws->setCellValueExplicit([$col, $row], (string) $value, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
    }
}
