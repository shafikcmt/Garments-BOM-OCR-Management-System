<?php

namespace App\Exports\Concerns;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Live formulas on the requisition sheets (single requisition, Final, and the
 * Monthly Report's tabs), so whoever opens the Excel can click a cell and see
 * how its figure is worked out, and a changed quantity carries through.
 *
 * Columns are found from the heading ("Qty Requested" starts the block), never
 * by fixed letters, so a Category column (the Final Requisition) does not move
 * anything. Relative to "Qty Requested" (c):
 *
 *   c      Qty Requested        c+1  Stock in Hand       c+2  Safety Stock
 *   c+3    Consumption (Last Month)
 *   c+4..6 Last Purchase Qty / Approx Rate / Date
 *   c+7    To Be Procured (for 1 month) Qty   c+8 Rate Appx.   c+9 Amount
 *   c+10..12  for the first chosen month count   Qty / Rate / Value   (Monthly sheets)
 *   c+13..15  for the next one, and so on (PlanningMonths; 2 and 3 by default)
 *
 * A Final Requisition with Adj. Qty has that column after To Be Procured Qty
 * (what follows moves one to the right). Adj. Qty follows the Qty beside it
 * until a figure is typed over it, and the Amount is Adj. Qty x Rate. On a
 * line the Store adjusted, Planning Qty = Adj. Qty x months.
 *
 * The formulas, as the system works them out:
 *   To Be Procured Qty = MAX(0, ROUND(Requested - Stock + ROUND(Safety)))   (no Safety on an Individual sheet)
 *   Amount             = To Be Procured Qty x Rate Appx.
 *   Planning Qty       = ROUND(Consumption x months x 1.1)
 *   Planning Rate      = Rate Appx., else the Last Purchase Rate
 *   Value              = Planning Qty x Rate
 *   Category Sum / Total = SUM of the lines above it
 *
 * N() turns a "-" (an empty figure printed as a dash) into 0, so a blank never
 * breaks a formula. Cells the Store alone sees stay empty for everyone else:
 * an empty planning cell gets no formula.
 */
trait RequisitionFormulas
{
    /**
     * @param  bool  $individual  an Individual sheet: no Safety Stock in the formula, no planning groups
     * @param  bool  $tbpFromStock  false on a Section-wise tab, whose stock is allocated across sections and cannot be re-derived by this formula (its Amount and planning cells still get theirs)
     * @param  list<int>  $months  the planning groups on the sheet, in printed order
     * @param  list<bool>  $adjusted  per item line, whether the Store adjusted it, on a sheet without Adj. Qty columns
     */
    protected function writeRequisitionFormulas(Worksheet $sheet, bool $individual = false, bool $tbpFromStock = true, array $months = \App\Support\PlanningMonths::DEFAULT, array $adjusted = []): void
    {
        $last = $sheet->getHighestRow();
        $head = null;

        for ($r = 1; $r <= $last; $r++) {
            if (trim((string) $sheet->getCell('A'.$r)->getValue()) === 'SL') {
                $head = $r;

                break;
            }
        }

        if ($head === null) {
            return;
        }

        $c0 = null;
        for ($c = 1; $c <= Coordinate::columnIndexFromString($sheet->getHighestColumn()); $c++) {
            if (trim((string) $sheet->getCell(Coordinate::stringFromColumnIndex($c).($head + 1))->getValue()) === 'Qty Requested') {
                $c0 = $c;

                break;
            }
        }

        if ($c0 === null) {
            return;
        }

        $col = fn (int $offset) => Coordinate::stringFromColumnIndex($c0 + $offset);
        [$req, $stock, $safety, $cons, $lastRate] = [$col(0), $col(1), $col(2), $col(3), $col(5)];
        // Adj. Qty beside each Qty, when the sheet has it.
        $a = trim((string) $sheet->getCell($col(8).($head + 1))->getValue()) === 'Adj. Qty' ? 1 : 0;
        [$tbp, $tbpAdj, $rateAppx, $amount] = [$col(7), $col(7 + $a), $col(8 + $a), $col(9 + $a)];
        $plans = [];
        foreach ($individual ? [] : array_values($months) as $i => $count) {
            $plans[$count] = [$col(10 + $a + $i * 3), $col(11 + $a + $i * 3), $col(12 + $a + $i * 3)];
        }
        $has = fn (string $cell) => ! in_array(trim((string) $sheet->getCell($cell)->getValue()), ['', '-'], true) || is_numeric($sheet->getCell($cell)->getValue());

        $itemRows = [];      // every item line
        $groupRows = [];     // the item lines since the last Category Sum
        $sumRows = [];       // Category Sum rows
        $totalRow = null;

        for ($r = $head + 2; $r <= $last; $r++) {
            $label = trim((string) $sheet->getCell('A'.$r)->getValue());

            if (is_numeric($sheet->getCell('A'.$r)->getValue()) && $label !== '') {
                $itemRows[] = $r;
                $groupRows[] = $r;

                // Read before any formula is written: a figure of its own is the Store's.
                $typed = $a
                    ? (string) $sheet->getCell($tbpAdj.$r)->getValue() !== (string) $sheet->getCell($tbp.$r)->getValue()
                    : ($adjusted[count($itemRows) - 1] ?? false);
                if ($a && ! $typed) {
                    $sheet->setCellValue($tbpAdj.$r, '='.$tbp.$r);
                }
                if ($tbpFromStock && ($a || ! $typed)) {
                    $safetyTerm = $individual ? '' : '+ROUND(N('.$safety.$r.'),0)';
                    $sheet->setCellValue($tbp.$r, '=MAX(0,ROUND(N('.$req.$r.')-N('.$stock.$r.')'.$safetyTerm.',0))');
                }
                $sheet->setCellValue($amount.$r, '=N('.$tbpAdj.$r.')*N('.$rateAppx.$r.')');

                foreach ($plans as $count => [$q, $rt, $v]) {
                    if (! $has($q.$r)) {
                        continue; // the Store's figures: empty for everyone else
                    }
                    $sheet->setCellValue($q.$r, $typed
                        ? '=N('.$tbpAdj.$r.')*'.$count
                        : '=ROUND(N('.$cons.$r.')*'.$count.'*1.1,0)');
                    $sheet->setCellValue($rt.$r, '=IF(ISNUMBER('.$rateAppx.$r.'),'.$rateAppx.$r.',N('.$lastRate.$r.'))');
                    $sheet->setCellValue($v.$r, '=N('.$q.$r.')*N('.$rt.$r.')');
                }

                continue;
            }

            if (str_starts_with($label, 'Category Sum')) {
                if ($groupRows) {
                    $range = fn (string $c) => $c.$groupRows[0].':'.$c.end($groupRows);
                    foreach (array_unique([$req, $tbp, $tbpAdj, $amount]) as $c) {
                        $sheet->setCellValue($c.$r, '=SUM('.$range($c).')');
                    }
                    foreach ($plans as [, , $v]) {
                        if ($has($v.$r)) {
                            $sheet->setCellValue($v.$r, '=SUM('.$range($v).')');
                        }
                    }
                }
                $sumRows[] = $r;
                $groupRows = [];

                continue;
            }

            if (str_starts_with($label, 'Total')) {
                $totalRow = $r;

                break;
            }
        }

        if ($totalRow === null || ! $itemRows) {
            return;
        }

        // The grand total sums the Category Sum rows when there are any, else every item line.
        $sumOf = function (string $c) use ($sumRows, $itemRows) {
            return $sumRows
                ? '=SUM('.implode(',', array_map(fn ($r) => $c.$r, $sumRows)).')'
                : '=SUM('.$c.$itemRows[0].':'.$c.end($itemRows).')';
        };

        $sheet->setCellValue($amount.$totalRow, $sumOf($amount));
        foreach ($plans as [, , $v]) {
            if ($has($v.$totalRow)) {
                $sheet->setCellValue($v.$totalRow, $sumOf($v));
            }
        }

        // The "Total Amount" in the header block points at the same total.
        for ($r = 1; $r < $head; $r++) {
            for ($c = 1; $c <= Coordinate::columnIndexFromString($sheet->getHighestColumn()); $c++) {
                $cell = Coordinate::stringFromColumnIndex($c).$r;

                if (trim((string) $sheet->getCell($cell)->getValue()) !== 'Total Amount') {
                    continue;
                }

                $valueCell = null;
                foreach ($sheet->getMergeCells() as $merged) {
                    if ($sheet->getCell($cell)->isInRange($merged)) {
                        $valueCell = Coordinate::stringFromColumnIndex(Coordinate::rangeBoundaries($merged)[1][0] + 1).$r;

                        break;
                    }
                }

                if ($valueCell) {
                    $sheet->setCellValue($valueCell, '='.$amount.$totalRow);
                }

                break 2;
            }
        }
    }
}
