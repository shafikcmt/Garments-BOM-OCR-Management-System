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
        if ($type === 'dhu') {
            return $this->dhu(new XlsxLite($path));
        }

        if ($type === 'machine') {
            return $this->merged($this->machine(new XlsxLite($path)), ['report_date', 'line_no', 'style'], ['output_qty', 'available_min']);
        }

        $this->allowLargeWorkbook();

        $reader = IOFactory::createReaderForFile($path);
        $reader->setReadDataOnly(false); // date formats are needed to tell a date from a number

        // The DHU and shipment workbooks are big (charts, thousands of styled cells). Read only
        // the sheets and the columns and rows that hold numbers, or one upload takes minutes.
        if (in_array($type, ['dhu', 'shipment'], true) && method_exists($reader, 'listWorksheetNames')) {
            $wanted = array_values(array_filter(
                $reader->listWorksheetNames($path),
                fn ($n) => $type === 'dhu' ? (bool) preg_match('/^\s*\d{1,2}-[A-Za-z]{3}\s*$/', $n) : in_array($n, ['Month wise', 'Summary'], true)
            ));
            $reader->setLoadSheetsOnly($wanted ?: null);
            $reader->setReadDataOnly(false);
            $reader->setReadFilter(new class($type === 'dhu' ? 64 : 12, $type === 'dhu' ? 340 : 1500) implements \PhpOffice\PhpSpreadsheet\Reader\IReadFilter
            {
                public function __construct(private int $maxCol, private int $maxRow)
                {
                }

                public function readCell($columnAddress, $row, $worksheetName = ""): bool
                {
                    return $row <= $this->maxRow && \PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($columnAddress) <= $this->maxCol;
                }
            });
        }

        $book = $reader->load($path);

        try {
            $result = match ($type) {
                'line_plan' => $this->linePlan($book->getSheet(0)),
                'dhu' => $this->dhu($book),
                'shipment' => $this->shipment($book),
                default => $this->dpr($book),
            };

            return $type === 'line_plan'
                ? $this->merged($result, ['plan_date', 'line_no', 'style'], ['plan_qty'])
                : ($type === 'dpr' ? $this->merged($result, ['report_date', 'line_no', 'style'], ['plan_qty', 'output_qty']) : $result);
        } finally {
            $book->disconnectWorksheets();
        }
    }

    /**
     * The DPR workbook gains a sheet every day and is read whole, so late in the month it
     * can need more than the 128 MB PHP gives a web request by default. Running out is a
     * fatal error (a 500 page), not an exception the upload could report. Raised for this
     * request only, and never lowered.
     */
    private function allowLargeWorkbook(): void
    {
        @set_time_limit(180);

        $limit = ini_parse_quantity((string) ini_get('memory_limit'));

        if ($limit > 0 && $limit < 768 * 1024 ** 2) {
            @ini_set('memory_limit', '768M');
        }
    }

    /**
     * Rows with the same key (say two lines of the same style on one day) are added together,
     * never overwritten when saved.
     *
     * @param  Result  $result
     * @param  list<string>  $keys
     * @param  list<string>  $sum
     * @return Result
     */
    private function merged(array $result, array $keys, array $sum): array
    {
        $out = [];
        foreach ($result['rows'] as $row) {
            $key = implode('|', array_map(fn ($k) => $row[$k], $keys));
            if (! isset($out[$key])) {
                $out[$key] = $row;

                continue;
            }
            foreach ($sum as $f) {
                $out[$key][$f] += $row[$f];
            }
        }
        $result['rows'] = array_values($out);

        return $result;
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
        $buildup = [];
        $buildupBlank = [];
        $totals = [];
        $sheets = 0;

        foreach ($book->getWorksheetIterator() as $sheet) {
            $grid = $this->grid($sheet);
            $headRow = null;

            if (preg_match('/build\s*-?\s*up/i', $sheet->getTitle())) {
                $buildup = array_merge($buildup, $this->buildup($grid, $buildupBlank));

                continue;
            }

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
                    // The sheet's own Total row carries the all-lines efficiency; keep it, skip other subtotal rows.
                    if ($this->norm($get($r, 'line no.')) === 'total' && ! isset($totals[$date])) {
                        $pe = $get($r, 'efficiency plan');
                        $ae = $get($r, 'efficiency achieved');
                        $al = $get($r, 'allocated hrs');
                        if (is_numeric($pe) && is_numeric($ae) && is_numeric($al)) {
                            $totals[$date] = ['report_date' => $date, 'plan_eff' => (float) $pe, 'actual_eff' => (float) $ae, 'allocated' => (float) $al];
                        }
                    }

                    continue;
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

        $result = $this->result($rows, $warnings, 'report_date');
        $result['buildup'] = $buildup;
        $result['buildup_blank'] = $buildupBlank;
        $result['day_totals'] = array_values($totals);

        return $result;
    }

    /**
     * The "Build up plan Vs. actual" sheet: blocks headed Cutting / Sewing / Finishing, dates across,
     * with a Plan row and an Actual row under each. Days with neither are left out,
     * and listed in $blank so a plan that was taken out of the Excel can be taken out here too.
     *
     * @param  list<array{report_date: string, stage: string}>  $blank
     * @return list<array{report_date: string, stage: string, plan_qty: int, actual_qty: int}>
     */
    private function buildup(array $grid, array &$blank = []): array
    {
        $out = [];
        $stages = ['cutting', 'sewing', 'finishing'];

        foreach ($grid as $i => $row) {
            $stage = $this->norm($row[0] ?? '');
            if (! in_array($stage, $stages, true) || ! str_starts_with($this->norm($row[1] ?? ''), 'opening')) {
                continue;
            }

            $dates = [];
            foreach ($row as $c => $v) {
                if ($c >= 2 && ($d = $this->asDate($v))) {
                    $dates[$c] = $d;
                }
            }

            $plan = $actual = $unread = [];
            $seen = 0;
            for ($j = $i + 1; $j <= $i + 4; $j++) {
                $label = $this->norm($grid[$j][0] ?? '');
                $seen += in_array($label, ['plan', 'actual'], true) ? 1 : 0;
                foreach ($dates as $c => $d) {
                    $n = $grid[$j][$c] ?? null;
                    if (in_array($label, ['plan', 'actual'], true) && ! is_numeric($n) && ! in_array(trim((string) $n), ['', '-'], true)) {
                        $unread[$d] = true; // #REF! or text: not the same as blank
                    }
                    if ($label === 'plan') {
                        $plan[$d] = is_numeric($n) ? (int) round($n) : 0;
                    } elseif ($label === 'actual') {
                        $actual[$d] = is_numeric($n) ? (int) round($n) : 0;
                    }
                }
            }

            foreach ($dates as $d) {
                if (($plan[$d] ?? 0) > 0 || ($actual[$d] ?? 0) > 0) {
                    $out[] = ['report_date' => $d, 'stage' => $stage, 'plan_qty' => $plan[$d] ?? 0, 'actual_qty' => $actual[$d] ?? 0];
                } elseif ($seen === 2 && ! isset($unread[$d])) {
                    $blank[] = ['report_date' => $d, 'stage' => $stage];
                }
            }
        }

        return $out;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<string>  $warnings
     * @return Result
     */
    /**
     * Daily DHU workbook: one sheet per day named like "13-Dec" (weekly summary sheets are
     * ignored). Defect names sit in the row under the heading, up to "Total Defects".
     *
     * @return Result
     */
    private function dhu(XlsxLite $book): array
    {
        $rows = [];
        $warnings = [];
        $now = Carbon::now('Asia/Dhaka');

        foreach ($book->sheets() as $title => $sheetPath) {
            if (! preg_match('/^\s*(\d{1,2})-([A-Za-z]{3})\s*$/', $title, $m)) {
                continue; // a weekly summary or other sheet
            }

            try {
                $date = Carbon::createFromFormat('!j-M-Y', $m[1].'-'.$m[2].'-'.$now->year);
            } catch (\Throwable) {
                continue;
            }

            if ($date->greaterThan($now->copy()->addMonths(2))) {
                $date->subYear(); // a December sheet read in January belongs to last year
            }

            $grid = $book->grid($sheetPath, 70, 340);
            $head = null;
            foreach (array_slice($grid, 0, 15, true) as $i => $r) {
                if ($this->norm($r[1] ?? '') === 'line' && str_contains($this->norm($r[5] ?? ''), 'total check')) {
                    $head = $i;
                    break;
                }
            }

            if ($head === null) {
                $warnings[] = "Sheet \"{$title}\" has no DHU heading row and was skipped.";

                continue;
            }

            $totalCol = null;
            foreach ($grid[$head] as $c => $label) {
                if ($this->norm($label) === 'total defects') {
                    $totalCol = $c;
                    break;
                }
            }

            if ($totalCol === null) {
                $warnings[] = "Sheet \"{$title}\" has no \"Total Defects\" column and was skipped.";

                continue;
            }

            $names = [];
            for ($c = 8; $c < $totalCol; $c++) {
                $label = trim((string) ($grid[$head + 1][$c] ?? ''));
                if ($label !== '') {
                    $names[$c] = $label;
                }
            }

            $floor = null;
            foreach (array_slice($grid, $head + 2, null, true) as $r) {
                if (trim((string) ($r[0] ?? '')) !== '' && ! str_starts_with($this->norm($r[0]), 'total')) {
                    $floor = $this->text($r[0]);
                }

                if ($this->norm($r[1] ?? '') === 'line') {
                    break; // a second table further down the sheet (a running total) starts with the same heading
                }

                $line = is_string($r[1] ?? null) ? $this->lineNo($r[1]) : null; // lines are written "Line: 07"; a bare number here is a date or a rank
                if ($line === null || $line > 99) {
                    continue; // floor totals and blanks
                }

                $check = (int) round((float) (is_numeric($r[5] ?? null) ? $r[5] : 0));
                $defects = [];
                foreach ($names as $c => $name) {
                    if (is_numeric($r[$c] ?? null) && (float) $r[$c] > 0) {
                        $defects[$name] = (int) round((float) $r[$c]);
                    }
                }

                if ($check === 0) {
                    if ($defects !== []) {
                        $warnings[] = $title.' line '.$line.': defects are written but no checked quantity, so the row was left out.';
                    }

                    continue; // nothing checked that day: DHU cannot be worked out
                }

                $style = trim((string) ($r[3] ?? ''));
                if ($style === '') {
                    $style = '(style not entered)';
                    $warnings[] = $title.' line '.$line.': style is blank in the Excel.';
                }

                $rows[] = [
                    'report_date' => $date->toDateString(), 'floor' => $floor, 'line_no' => $line,
                    'buyer' => $this->text($r[2] ?? null), 'style' => mb_substr($style, 0, 255),
                    'colour' => (string) $this->text($r[4] ?? null),
                    'check_qty' => $check, 'pass_qty' => (int) round((float) (is_numeric($r[6] ?? null) ? $r[6] : 0)),
                    'total_defects' => is_numeric($r[$totalCol] ?? null) ? (int) round((float) $r[$totalCol]) : array_sum($defects), 'defects' => $defects,
                ];
            }
        }

        if ($rows === []) {
            $warnings[] = 'No daily DHU sheet was found. Each day needs its own sheet named like "13-Dec".';
        }

        // Two rows with the same day, line, style and colour are added together, never overwritten.
        $merged = [];
        foreach ($rows as $r) {
            $key = $r['report_date'].'|'.$r['line_no'].'|'.$r['style'].'|'.$r['colour'];
            if (! isset($merged[$key])) {
                $merged[$key] = $r;

                continue;
            }
            foreach (['check_qty', 'pass_qty', 'total_defects'] as $f) {
                $merged[$key][$f] += $r[$f];
            }
            foreach ($r['defects'] as $name => $n) {
                $merged[$key]['defects'][$name] = ($merged[$key]['defects'][$name] ?? 0) + $n;
            }
        }

        return $this->result(array_values($merged), array_slice(array_unique($warnings), 0, 30), 'report_date');
    }

    /**
     * Machine shift Efficiency report: the month sheet (named like "Dec-26") has one row per
     * line and day. The other sheets are pivots and dashboards built from it, so they are skipped.
     *
     * @return Result
     */
    private function machine(XlsxLite $book): array
    {
        $rows = [];
        $warnings = [];
        $found = false;
        $number = fn ($v) => is_numeric($v) ? (float) $v : 0.0;

        foreach ($book->sheets() as $title => $sheetPath) {
            if (! preg_match("/^\s*[A-Za-z]{3,9}[-' ]*\d{2,4}\s*$/", $title)) {
                continue;
            }

            $grid = $book->grid($sheetPath, 40, 1500);
            $head = null;
            foreach (array_slice($grid, 0, 15, true) as $i => $r) {
                $labels = array_map(fn ($v) => $this->norm($v), $r);
                if (in_array('line', $labels, true) && in_array('machines used', $labels, true)) {
                    $head = $i;
                    break;
                }
            }

            if ($head === null) {
                continue;
            }

            $col = [];
            foreach ($grid[$head] as $c => $label) {
                $col[$this->norm($label)] ??= $c;
            }

            foreach (['date', 'style no', 'sewing smv', 'actual output qty', 'normal hours worked', 'remarks'] as $needed) {
                if (! isset($col[$needed])) {
                    $warnings[] = "Sheet \"{$title}\" has no \"{$needed}\" column and was skipped.";

                    continue 2;
                }
            }

            $found = true;
            foreach (array_slice($grid, $head + 1, null, true) as $r) {
                $get = fn (string $name) => isset($col[$name]) ? ($r[$col[$name]] ?? null) : null;
                $line = $this->lineNo($get('line'));
                $serial = $get('date');
                if ($line === null || $line > 99 || ! is_numeric($serial) || $serial < 36526) {
                    continue; // blank rows kept ready for the coming days, and totals (36526 = 1 Jan 2000)
                }

                $date = Date::excelToDateTimeObject($serial)->format('Y-m-d');
                $machines = (int) round($number($get('machines used')));
                $output = (int) round($number($get('actual output qty')));
                if ($machines === 0 && $output === 0) {
                    continue;
                }

                $style = trim((string) $get('style no'));
                if ($style === '') {
                    $style = '(style not entered)';
                    $warnings[] = Carbon::parse($date)->format('j M').' line '.$line.': style is blank in the Excel.';
                }

                // "Total work Min." is the sheet's own figure; the sum behind it is used if that cell is empty or an error.
                $minutes = $number($get('total work min.'))
                    ?: $machines * $number($get('normal hours worked')) * 60 + $number($get('ttl ot hour as per hr data')) * 60 - $number($get('deduct electricity unavality min.'));
                $remarks = $this->text($get('remarks'));
                if ($output === 0 && $remarks === null) {
                    $warnings[] = Carbon::parse($date)->format('j M').' line '.$line.': no output and no reason in Remarks.';
                }

                $rows[] = [
                    'report_date' => $date, 'line_no' => $line, 'buyer' => $this->text($get('buyer')), 'style' => mb_substr($style, 0, 255),
                    'season' => $this->text($get('season')), 'production_type' => mb_substr((string) $this->text($get('production type')), 0, 50) ?: null,
                    'machines' => $machines, 'smv' => round($number($get('sewing smv')) + $number($get('quilting smv')), 2),
                    'output_qty' => $output, 'available_min' => round(max(0, $minutes), 2), 'remarks' => $remarks,
                ];
            }
        }

        if (! $found) {
            $warnings[] = 'No month sheet was found. It must be named like "Dec-26" and have the headings Date, Line and Machines Used.';
        }

        return $this->result($rows, array_slice($warnings, 0, 30), 'report_date');
    }

    /**
     * Style Wise Shipment Plan: the "Month wise" sheet gives one row per style (date, buyer
     * and IHOD carry down from the row above); the "Summary" sheet gives FOB per date.
     *
     * @return Result
     */
    private function shipment(\PhpOffice\PhpSpreadsheet\Spreadsheet $book): array
    {
        $rows = [];
        $warnings = [];
        $monthSheet = $book->getSheetByName('Month wise');

        if ($monthSheet) {
            $grid = $this->grid($monthSheet);
            $head = null;
            foreach (array_slice($grid, 0, 12, true) as $i => $r) {
                if (str_contains($this->norm($r[0] ?? ''), 'ex-factory') && $this->norm($r[2] ?? '') === 'buyer') {
                    $head = $i;
                    break;
                }
            }

            if ($head === null) {
                $warnings[] = 'The "Month wise" sheet has no Ex-Factory Date / Buyer / Style heading row.';
            } else {
                $date = $ihod = null;
                $buyer = '';
                $int = fn ($v) => is_numeric($v) ? (int) round((float) $v) : 0;

                foreach (array_slice($grid, $head + 1, null, true) as $r) {
                    if ($d = $this->asDate($r[0] ?? null)) {
                        $date = $d;
                        $ihod = null;
                        $buyer = '';
                    } elseif (trim((string) ($r[0] ?? '')) !== '') {
                        continue; // "12/1/2026 Total" and the grand total
                    }

                    if ($i = $this->asDate($r[1] ?? null)) {
                        $ihod = $i;
                    }
                    if (trim((string) ($r[2] ?? '')) !== '') {
                        $buyer = (string) $this->text($r[2]);
                    }

                    $style = trim((string) ($r[3] ?? ''));
                    if (! $date || $style === '') {
                        continue;
                    }

                    $rows[] = [
                        'kind' => 'style', 'ex_factory_date' => $date, 'ihod_date' => $ihod, 'buyer' => $buyer,
                        'style' => mb_substr($style, 0, 255), 'ship_status' => $this->text($r[4] ?? null),
                        'order_qty' => $int($r[5] ?? null), 'cutting_qty' => $int($r[6] ?? null), 'input_qty' => $int($r[7] ?? null),
                        'output_qty' => $int($r[8] ?? null), 'pack_qty' => $int($r[9] ?? null), 'ship_qty' => $int($r[10] ?? null),
                    ];
                }
            }
        } else {
            $warnings[] = 'No "Month wise" sheet was found, so no style rows were read.';
        }

        $summary = $book->getSheetByName('Summary');
        if ($summary) {
            $grid = $this->grid($summary);
            $date = null;
            foreach ($grid as $r) {
                if ($d = $this->asDate($r[0] ?? null)) {
                    $date = $d;
                } elseif (trim((string) ($r[0] ?? '')) !== '') {
                    continue;
                }

                $plan = $r[3] ?? null;
                if (! $date || ! is_numeric($plan) || trim((string) ($r[1] ?? '')) === '') {
                    continue;
                }

                $ship = trim((string) ($r[2] ?? ''));
                $rows[] = [
                    'kind' => 'fob', 'ex_factory_date' => $date, 'order_status' => (string) $this->text($r[1]),
                    'ship_status' => $ship === '(blank)' ? '' : $ship,
                    'plan_fob' => round((float) $plan, 2), 'ship_fob' => round((float) (is_numeric($r[4] ?? null) ? $r[4] : 0), 2),
                ];
            }
        }

        $merged = [];
        foreach ($rows as $r) {
            $key = $r['kind'].'|'.$r['ex_factory_date'].'|'.($r['buyer'] ?? $r['order_status']).'|'.($r['style'] ?? $r['ship_status']);
            if (! isset($merged[$key])) {
                $merged[$key] = $r;

                continue;
            }
            foreach (['order_qty', 'cutting_qty', 'input_qty', 'output_qty', 'pack_qty', 'ship_qty', 'plan_fob', 'ship_fob'] as $f) {
                if (isset($r[$f])) {
                    $merged[$key][$f] += $r[$f];
                }
            }
        }

        return $this->result(array_values($merged), $warnings, 'ex_factory_date');
    }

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
        $maxRow = min($sheet->getHighestDataRow(), 1500);
        $maxCol = min(\PhpOffice\PhpSpreadsheet\Cell\Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), 90);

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
