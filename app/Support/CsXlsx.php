<?php

namespace App\Support;

use App\Models\GsComparativeStatement;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A Comparative Statement as an .xlsx download, laid out like the printed form:
 * one column group (specification, unit price, total) per supplier, the chosen
 * supplier's price shaded green on each item, the totals, the supplier terms,
 * the recommendation and the sign-off names. Numbers stay numbers.
 */
final class CsXlsx
{
    private const GREEN = 'D9F0DF';
    private const GREY = 'ECEFF3';

    public static function download(GsComparativeStatement $cs): StreamedResponse
    {
        $cs->loadMissing(['items.quotes', 'suppliers', 'preparedBy', 'preparedAs', 'checkedBy', 'approvedBy']);
        $suppliers = $cs->suppliers->values();
        $nSup = $suppliers->count();
        $lastCol = 6 + 3 * $nSup + 1;
        $L = fn (int $c) => Coordinate::stringFromColumnIndex($c);

        $book = new Spreadsheet();
        $ws = $book->getActiveSheet();
        $ws->setTitle('Comparative Statement');
        $book->getDefaultStyle()->getFont()->setSize(9);

        $put = function (int $col, int $row, mixed $value, bool $numeric = false) use ($ws) {
            if ($value === null || $value === '') {
                return;
            }
            if ($numeric && is_numeric($value)) {
                $ws->setCellValue([$col, $row], (float) $value);
            } else {
                $ws->setCellValueExplicit([$col, $row], (string) $value, DataType::TYPE_STRING);
            }
        };

        // Title block.
        $ws->setCellValue('A1', 'Humana Apparels Pvt. Ltd.');
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(14);
        $ws->setCellValue('A2', 'Comparative Statement & PO Approval Form');
        $ws->getStyle('A2')->getFont()->setBold(true)->setSize(11);
        $categories = $cs->items->pluck('category')->filter(fn ($c) => filled($c))->unique()->implode(', ');
        $put(1, 3, 'CS No: '.$cs->cs_no.'    Date: '.$cs->cs_date?->format('d-m-Y').'    Status: '.$cs->statusLabel());
        if ($categories !== '') {
            $put(1, 4, 'Category: '.$categories);
        }

        // Two heading rows: supplier names over their three columns.
        $h1 = 6;
        $h2 = 7;
        foreach ([1 => 'Sl. No.', 2 => 'Item Name', 3 => 'UoM', 4 => 'Qty', 5 => 'Specification / Brand & Model', 6 => 'Current Supplier Details', $lastCol => 'Remarks'] as $col => $label) {
            $put($col, $h1, $label);
            $ws->mergeCells($L($col).$h1.':'.$L($col).$h2);
        }
        foreach ($suppliers as $i => $s) {
            $c = 7 + 3 * $i;
            $put($c, $h1, $s->name.($s->is_recommended ? ' *' : ''));
            $ws->mergeCells($L($c).$h1.':'.$L($c + 2).$h1);
            $put($c, $h2, 'Specification / Model');
            $put($c + 1, $h2, 'Unit Price');
            $put($c + 2, $h2, 'Total Amount');
        }
        $ws->getStyle('A'.$h1.':'.$L($lastCol).$h2)->applyFromArray([
            'font' => ['bold' => true],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::GREY]],
            'alignment' => ['wrapText' => true, 'vertical' => Alignment::VERTICAL_CENTER, 'horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        // Item rows.
        $r = $h2;
        foreach ($cs->items as $i => $item) {
            $r++;
            $put(1, $r, $i + 1, true);
            $put(2, $r, $item->item_name);
            $put(3, $r, $item->uom);
            $put(4, $r, $item->qty, true);
            $put(5, $r, $item->specification);
            $put(6, $r, $item->current_supplier);
            $put($lastCol, $r, $item->remarks);

            $real = $suppliers->map(fn ($s) => $item->quoteFor($s->id)?->unit_price)->filter(fn ($p) => $p !== null && (float) $p > 0);
            $lowest = $real->isNotEmpty() ? (float) $real->min() : null;
            $chosenId = $item->selected_supplier_id && $suppliers->contains('id', (int) $item->selected_supplier_id) ? (int) $item->selected_supplier_id : null;

            foreach ($suppliers as $k => $s) {
                $c = 7 + 3 * $k;
                $quote = $item->quoteFor($s->id);
                $put($c, $r, $quote?->specification);
                if ($quote?->unit_price !== null) {
                    $put($c + 1, $r, $quote->unit_price, true);
                    $put($c + 2, $r, (float) $item->qty * (float) $quote->unit_price, true);
                    $isChosen = $chosenId
                        ? $chosenId === (int) $s->id
                        : ($lowest !== null && abs((float) $quote->unit_price - $lowest) < 0.00001);
                    if ($isChosen) {
                        $ws->getStyle($L($c + 1).$r)->applyFromArray([
                            'font' => ['bold' => true],
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => self::GREEN]],
                        ]);
                    }
                }
            }
        }
        $firstItem = $h2 + 1;
        $lastItem = $r;

        // Totals per supplier.
        $r++;
        $put(6, $r, 'Total');
        foreach ($suppliers as $k => $s) {
            $put(7 + 3 * $k + 2, $r, $cs->totalFor($s), true);
        }
        $ws->getStyle('A'.$r.':'.$L($lastCol).$r)->getFont()->setBold(true);
        $ws->getStyle('A'.$r.':'.$L($lastCol).$r)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('DDE3EC');

        // Supplier comments (when any) and terms / address under each supplier.
        if ($suppliers->contains(fn ($s) => filled($s->comment))) {
            $r++;
            foreach ($suppliers as $k => $s) {
                $put(7 + 3 * $k, $r, $s->comment);
                $ws->mergeCells($L(7 + 3 * $k).$r.':'.$L(9 + 3 * $k).$r);
            }
            $ws->getStyle('A'.$r.':'.$L($lastCol).$r)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        }
        $r++;
        foreach ($suppliers as $k => $s) {
            $text = collect([$s->terms, $s->name, $s->address, filled($s->phone) ? 'Call: '.$s->phone : null])->filter(fn ($t) => filled($t))->implode("\n");
            $put(7 + 3 * $k, $r, $text);
            $ws->mergeCells($L(7 + 3 * $k).$r.':'.$L(9 + 3 * $k).$r);
        }
        $ws->getStyle('A'.$r.':'.$L($lastCol).$r)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
        $ws->getRowDimension($r)->setRowHeight(75);
        $tableEnd = $r;

        // Border round the whole table.
        $ws->getStyle('A'.$h1.':'.$L($lastCol).$tableEnd)->getBorders()->getAllBorders()->setBorderStyle(Border::BORDER_THIN);

        // Number formats and alignment of the item grid.
        $ws->getStyle('D'.$firstItem.':D'.$lastItem)->getNumberFormat()->setFormatCode('#,##0.####');
        foreach ($suppliers as $k => $s) {
            $c = 7 + 3 * $k;
            $ws->getStyle($L($c + 1).$firstItem.':'.$L($c + 2).($lastItem + 1))->getNumberFormat()->setFormatCode('#,##0.00');
        }
        $ws->getStyle('B'.$firstItem.':'.$L($lastCol).$lastItem)->getAlignment()->setVertical(Alignment::VERTICAL_CENTER)->setWrapText(true);

        // Chosen total, recommendation and sign-off names.
        $r = $tableEnd + 2;
        $put(1, $r, 'Total of the suppliers chosen: '.number_format($cs->chosenTotal(), 2).'   (green = chosen supplier, the lowest price unless picked by hand; * = recommended supplier)');
        $ws->getStyle('A'.$r)->getFont()->setBold(true);
        $r += 2;
        $put(1, $r, 'Recommendation From Committee Members:');
        $ws->getStyle('A'.$r)->getFont()->setBold(true)->setItalic(true);
        if (filled($cs->recommendation)) {
            $r++;
            $put(1, $r, $cs->recommendation);
            $ws->mergeCells('A'.$r.':'.$L(min($lastCol, 12)).$r);
            $ws->getStyle('A'.$r)->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);
            $ws->getRowDimension($r)->setRowHeight(40);
        }

        $r += 2;
        foreach ($cs->signBoxes() as $n => $box) {
            $who = match ($box['role']) {
                'prepared' => $cs->preparerShown() ? [$cs->preparerShown()->name, $cs->prepared_at] : null,
                'checked' => $cs->checkerShown() ? [$cs->checkerShown()->name, $cs->checked_at] : null,
                'approved' => $cs->approvedBy ? [$cs->approvedBy->name, $cs->approved_at] : null,
                default => null,
            };
            $col = 2 + $n * 3;
            $put($col, $r, $who ? $who[0].($who[1] ? ' ('.$who[1]->format('d-m-Y').')' : '') : '');
            $put($col, $r + 1, $box['label']);
            $ws->getStyle($L($col).($r + 1))->getFont()->setBold(true);
            $ws->getStyle($L($col).($r + 1))->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
        }

        // Column widths.
        foreach ([1 => 6, 2 => 30, 3 => 8, 4 => 9, 5 => 22, 6 => 24, $lastCol => 22] as $c => $w) {
            $ws->getColumnDimensionByColumn($c)->setWidth($w);
        }
        foreach ($suppliers as $k => $s) {
            $c = 7 + 3 * $k;
            $ws->getColumnDimensionByColumn($c)->setWidth(18);
            $ws->getColumnDimensionByColumn($c + 1)->setWidth(11);
            $ws->getColumnDimensionByColumn($c + 2)->setWidth(14);
        }
        $ws->freezePane('C'.($h2 + 1));
        $ws->getPageSetup()->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)->setFitToWidth(1)->setFitToHeight(0);
        $ws->getSheetView()->setZoomScale(90);

        $name = 'CS-'.str_replace(['/', '\\'], '-', $cs->cs_no).'.xlsx';

        return response()->streamDownload(function () use ($book) {
            (new Xlsx($book))->save('php://output');
        }, $name, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet']);
    }
}
