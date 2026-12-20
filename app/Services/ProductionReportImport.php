<?php

namespace App\Services;

use Carbon\Carbon;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Reads the two Excel files the production team keeps today (the Line Plan and
 * the daily DPR workbook) into plain rows, WITHOUT saving anything.
 *
 * It reads the value Excel last saved for a formula, never recalculates, so a
 * #REF! left in some other column cannot stop an import. Anything it cannot
 * use is reported as a warning rather than guessed at.
 *
 * @phpstan-type Result array{rows: list<array<string, mixed>>, warnings: list<string>, from: ?string, to: ?string}
 */
class ProductionReportImport
{
    /** @return Result */
    public function parse(string $type, string $path): array
    {
        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false); // date formats are needed to tell a date from a number
        $book = $reader->load($path);

        try {
            return $type === 'line_plan' ? $this->linePlan($book->getSheet(0)) : $this->dpr($book);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /** @return Result */
    private function linePlan(Worksheet $sheet): array
    {
        $grid = $this->grid($sheet);
        $warnings = [];
        $headRow = null;

        foreach (array_slice($grid, 0, 8, true) as $i => $row) {
            if ($this->norm($row[0] ?? '') === 'line' && $this->norm($row[2] ?? '') === 'style') {
                $headRow = $i;
                break;
            }
        }

        if ($headRow === null) {
            return $this->result([], ['This does not look like a Line Plan file: no "Line / Buyer / Style" heading row was found.']);
        }

        $dateCols = [];
        foreach ($grid[$headRow] as $col => $value) {
            if ($col >= 3 && ($date = $this->asDate($value))) {
                $dateCols[$col] = $date;
            }
        }

        if ($dateCols === []) {
            return $this->result([], ['No date columns were found in the heading row.']);
        }

        $rows = [];
        $badCells = 0;

        foreach (array_slice($grid, $headRow + 1, null, true) as $row) {
            $line = $this->lineNo($row[0] ?? null);
            $style = trim((string) ($row[2] ?? ''));

            if ($line === null || $style === '') {
                continue; // floor total rows and blanks
            }

            foreach ($dateCols as $col => $date) {
                $cell = $row[$col] ?? null;

                if ($cell === null || $cell === '' || $cell === '-') {
                    continue;
                }

                if (! is_numeric($cell)) {
                    $badCells++;

                    continue;
                }

                if ((int) round((float) $cell) > 0) {
                    $rows[] = [
                        'plan_date' => $date, 'line_no' => $line, 'buyer' => $this->text($row[1] ?? null),
                        'style' => mb_substr($style, 0, 255), 'plan_qty' => (int) round((float) $cell),
                    ];
                }
            }
        }

        if ($badCells > 0) {
            $warnings[] = "{$badCells} plan cell(s) were not numbers and were skipped.";
        }

        return $this->result($rows, $warnings, 'plan_date');
    }

    /** @return Result */
    private function dpr(\PhpOffice\PhpSpreadsheet\Spreadsheet $book): array
    {
        $rows = [];
        $warnings = [];
        $sheets = 0;

        foreach ($book->getWorksheetIterator() as $sheet) {
            $grid = $this->grid($sheet);
            $headRow = null;

            foreach (array_slice($grid, 0, 10, true) as $i => $row) {
                if (in_array('line no.', array_map(fn ($v) => $this->norm($v), $row), true)) {
                    $headRow = $i;
                    break;
                }
            }

            if ($headRow === null) {
                continue; // a summary or build-up sheet, not a daily one
            }

            $date = null;
            foreach (array_slice($grid, 0, $headRow, true) as $row) {
                foreach ($row as $value) {
                    $date = $date ?: $this->asDate($value);
                }
            }

            if (! $date) {
                $warnings[] = "Sheet \"{$sheet->getTitle()}\" has no report date and was skipped.";

                continue;
            }

            $col = [];
            foreach ($grid[$headRow] as $c => $label) {
                $col[$this->norm($label)] ??= $c; // first match wins: "Build up" before "Build-Up Hit Rate"
            }

            foreach (['line no.', 'style', 'production'] as $needed) {
                if (! isset($col[$needed])) {
                    $warnings[] = "Sheet \"{$sheet->getTitle()}\" has no \"{$needed}\" column and was skipped.";

                    continue 2;
                }
            }

            $sheets++;
            $bad = 0;
            $blankStyle = [];
            $get = fn (array $r, string $name) => isset($col[$name]) ? ($r[$col[$name]] ?? null) : null;
            $num = function ($v) use (&$bad) {
                if ($v === null || $v === '') {
                    return 0.0;
                }
                if (! is_numeric($v)) {
                    $bad++;

                    return 0.0;
                }

                return (float) $v;
            };

            foreach (array_slice($grid, $headRow + 1, null, true) as $r) {
                $line = $this->lineNo($get($r, 'line no.'));
                $style = trim((string) $get($r, 'style'));

                if ($line === null) {
                    continue; // floor subtotal rows
                }

                if ($style === '') {
                    // A real line with the style left blank must not vanish: its
                    // pieces still count. A row with nothing at all is just padding.
                    if ((float) $num($get($r, 'build up')) <= 0 && (float) $num($get($r, 'production')) <= 0) {
                        continue;
                    }

                    $style = '(style not entered)';
                    $blankStyle[] = $sheet->getTitle().' line '.$line;
                }

                $rows[] = [
                    'report_date' => $date, 'line_no' => $line, 'buyer' => $this->text($get($r, 'buyer')),
                    'style' => mb_substr($style, 0, 255),
                    'operators' => (int) round($num($get($r, 'actual op'))) ?: null,
                    'work_hours' => round($num($get($r, 'work hrs')), 2) ?: null,
                    'smv' => round($num($get($r, 'smv')), 2) ?: null,
                    'plan_qty' => (int) round($num($get($r, 'build up'))),
                    'output_qty' => (int) round($num($get($r, 'production'))),
                    'remarks' => $this->text($get($r, 'remarks')),
                ];
            }

            if ($bad > 0) {
                $warnings[] = "Sheet \"{$sheet->getTitle()}\": {$bad} cell(s) with an error such as #REF! were read as 0.";
            }

            foreach ($blankStyle as $where) {
                $warnings[] = "{$where}: style is blank in the Excel. It was imported as \"(style not entered)\".";
            }
        }

        if ($sheets === 0) {
            $warnings[] = 'No daily DPR sheet was found. Each sheet needs a report date and a "Line no." heading row.';
        }

        return $this->result($rows, $warnings, 'report_date');
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $warnings
     * @return Result
     */
    private function result(array $rows, array $warnings, ?string $dateKey = null): array
    {
        $dates = $dateKey ? array_column($rows, $dateKey) : [];
        sort($dates);

        return [
            'rows' => $rows, 'warnings' => $warnings,
            'from' => $dates[0] ?? null, 'to' => $dates ? end($dates) : null,
        ];
    }

    /**
     * The sheet as a row/column array of the values Excel saved. A formula gives
     * its stored result, a date-formatted number gives a Y-m-d string.
     *
     * @return array<int, array<int, mixed>>
     */
    private function grid(Worksheet $sheet): array
    {
        $grid = [];
        $maxRow = min($sheet->getHighestDataRow(), 400);
        $maxCol = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 60);

        for ($r = 1; $r <= $maxRow; $r++) {
            $row = [];
            for ($c = 1; $c <= $maxCol; $c++) {
                $cell = $sheet->getCell([$c, $r], false);
                $row[$c - 1] = $cell ? $this->value($cell) : null;
            }
            $grid[$r - 1] = $row;
        }

        return $grid;
    }

    private function value(Cell $cell): mixed
    {
        $value = $cell->isFormula() ? $cell->getOldCalculatedValue() : $cell->getValue();

        if (is_numeric($value) && ! is_string($value) && Date::isDateTime($cell)) {
            return Date::excelToDateTimeObject($value)->format('Y-m-d');
        }

        return $value;
    }

    private function asDate(mixed $value): ?string
    {
        if (is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return substr($value, 0, 10);
        }

        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value)->toDateString();
        }

        return null;
    }

    private function lineNo(mixed $value): ?int
    {
        if (is_numeric($value) && (int) $value > 0) {
            return (int) $value;
        }

        return is_string($value) && preg_match('/^\s*line\s*[-:]?\s*0*(\d{1,3})\s*$/i', $value, $m) ? (int) $m[1] : null;
    }

    private function text(mixed $value): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : mb_substr($value, 0, 255);
    }

    private function norm(mixed $value): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', (string) $value)));
    }
}
