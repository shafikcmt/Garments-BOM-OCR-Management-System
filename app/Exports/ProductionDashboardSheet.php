<?php

namespace App\Exports;

use App\Services\ProductionOverviewService;
use Carbon\Carbon;
use Maatwebsite\Excel\Concerns\WithCharts;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Color;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * First sheet of the production report Excel: the daily mail as a dashboard. The boxes, cards, sentences
 * and colours are the ones the mail shows; the charts are real Excel charts that read the Chart Data sheet.
 *
 * The page is a grid of 12 blocks. Each block is one wide column and one thin gap column, so cards of
 * two, three, four or six blocks always line up.
 */
class ProductionDashboardSheet implements WithCharts, WithEvents, WithTitle
{
    /** tone => [strong, dark text, light fill], the same three colours as the mail */
    private const TONES = [
        'success' => ['16A34A', '0B6B4A', 'E8F6EE'], 'warning' => ['F59E0B', '8A5A00', 'FFF4DD'],
        'danger' => ['DC2626', 'B42318', 'FDECEC'], 'secondary' => ['94A3B8', '64748B', 'F1F4F9'],
    ];

    private const NAVY = '0F1B4D';

    private const INK = '1B2540';

    private const MUTED = '5D6A89';

    private const LINE = 'E3E8F4';

    private const BLOCKS = 12;

    private Worksheet $ws;

    private int $row = 1;

    private ?int $pageBreak = null;

    /**
     * @param  array<string, mixed>  $s  output of ProductionDailySummary::build()
     * @param  array<string, array{headings: list<string>, rows: list<list<mixed>>, col: int}>  $data  blocks of the Chart Data sheet
     */
    public function __construct(private array $s, private array $data)
    {
    }

    public function title(): string
    {
        return 'Summary';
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

    /** Dark text and light fill for a percentage of plan. @return array{0: string, 1: string} */
    public static function textAndFill(?float $pct): array
    {
        $t = self::TONES[ProductionOverviewService::status($pct)[1]];

        return [$t[1], $t[2]];
    }

    private function write(Worksheet $ws): void
    {
        $this->ws = $ws;
        $ws->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(10);
        $ws->setShowGridlines(false);
        $ws->getTabColor()->setRGB(self::NAVY);
        $ws->getColumnDimension('A')->setWidth(2);
        for ($b = 1; $b <= self::BLOCKS; $b++) {
            $ws->getColumnDimension($this->col($b))->setWidth(14.5);
            $ws->getColumnDimension(Coordinate::stringFromColumnIndex($b * 2 + 1))->setWidth(1.7);
        }

        $o = $this->s['overview'] ?? [];
        $has = $o['has_data'] ?? false;

        $this->header($has ? $o['mtd_label'].($o['machine']['has_data'] ? ' · Efficiency up to '.$o['machine']['last_label'] : '') : null);
        if ($has) {
            $this->heading('Whole Factory, Month to Date ('.$o['range_label'].')');
            $this->tiles($this->s['cards']['tiles']);
            $this->stats($this->s['cards']['stats']);
            $this->persons($this->s['cards']['people'], 4);
            $this->persons($this->s['cards']['heads'], max(2, min(4, count($this->s['cards']['heads']))));
        }
        $this->today();
        if ($has) {
            $this->space(4);
            $this->drawCharts($o);
            $this->floors($o);
            $this->shipments($o['ship']);
        }
        $this->notes($has ? $o['attention'] : [], $this->s['checks']);
        $this->text(1, self::BLOCKS, 'On track: 95% of plan or more.  Watch: 85–95%.  Behind: below 85%.  The full tables are on the next sheets.', ['size' => 9, 'color' => ['rgb' => self::MUTED]]);

        $ws->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)->setPaperSize(PageSetup::PAPERSIZE_A4)->setScale($this->scale())->setHorizontalCentered(true)
            ->setPrintArea('A1:'.$this->col(self::BLOCKS).$this->row);
        $ws->getPageMargins()->setTop(0.3)->setBottom(0.3)->setLeft(0.25)->setRight(0.25);
        $ws->setSelectedCell('A1');
    }

    /** Print scale: 58%, or smaller when the rows above the page break (more PM cards) would not fit one A4 landscape page. */
    private function scale(): int
    {
        $break = $this->pageBreak ?? 0;
        $height = 0.0;
        for ($r = 1; $r <= $break; $r++) {
            $height += $this->ws->getRowDimension($r)->getRowHeight();
        }

        return $height > 0 ? max(40, min(58, (int) floor(545 / $height * 100))) : 58; // 595 pt high, less the margins
    }

    // ------------------------------------------------------------- parts of the page

    private function header(?string $period): void
    {
        $lines = [
            ['HUMANA APPARELS · PRODUCTION', ['size' => 9, 'color' => ['rgb' => 'C9D3EE']], 20],
            ['Daily Production Report', ['size' => 18, 'bold' => true, 'color' => ['rgb' => 'FFFFFF']], 28],
            [$this->s['date_label'].($period ? ' · '.$period : ''), ['size' => 11, 'color' => ['rgb' => 'E3E8F4']], 22],
        ];
        foreach ($lines as [$text, $font, $height]) {
            $this->fill(1, self::BLOCKS, $this->row, self::NAVY);
            $this->text(1, self::BLOCKS, $text, $font);
            $this->ws->getRowDimension($this->row++)->setRowHeight($height);
        }
        $this->space(12);
    }

    /** The six month cards: label and status, the number, a progress bar, the gap and the percentage. */
    private function tiles(array $tiles): void
    {
        $r = $this->row;
        foreach ($tiles as $i => $k) {
            $b = $i * 2 + 1;
            [$strong, $dark, $light] = self::TONES[$k['tone']];
            $this->box($b, 2, $r, $r + 4, 'FFFFFF', self::LINE, $strong);
            $this->text($b, 1, mb_strtoupper($k['label']), ['size' => 9, 'bold' => true, 'color' => ['rgb' => self::MUTED]], $r);
            if (! $k['has']) {
                $this->text($b, 2, 'No data', ['size' => 14, 'bold' => true, 'color' => ['rgb' => '94A3B8']], $r + 1);

                continue;
            }
            $this->badge($b + 1, $r, $k['status'], $dark, $light);

            $value = new RichText;
            $this->run($value, $k['value'], self::NAVY, 19, true);
            $this->run($value, '  '.$k['of'], self::MUTED, 9);
            $this->text($b, 2, $value, [], $r + 1);
            $this->text($b, 2, $this->bar((float) $k['bar'], $strong, 32), [], $r + 2);
            $this->text($b, 1, $k['delta'], ['size' => 9, 'color' => ['rgb' => $k['delta_tone'] === 'neg' ? 'B42318' : ($k['delta_tone'] === 'pos' ? '0B6B4A' : self::MUTED)]], $r + 3);
            if ($k['pct'] !== null) {
                $this->text($b + 1, 1, $k['pct'], ['size' => 13, 'bold' => true, 'color' => ['rgb' => $dark]], $r + 3, Alignment::HORIZONTAL_RIGHT);
            }
            if ($k['note'] ?? null) {
                $this->text($b, 2, $k['note'], ['size' => 8, 'color' => ['rgb' => self::MUTED]], $r + 4);
            }
        }
        $this->heights([21, 31, 12, 20, 16]);
        $this->space(8);
    }

    /** The six smaller cards under the month cards: label, value and a note, each on its own line. */
    private function stats(array $stats): void
    {
        $r = $this->row;
        foreach ($stats as $i => $c) {
            $b = $i * 2 + 1;
            $this->box($b, 2, $r, $r + 2, 'FFFFFF', self::LINE);
            $label = new RichText;
            $this->run($label, isset($c['dot']) ? '● ' : '', self::TONES[$c['dot'] ?? 'secondary'][0], 9, true);
            $this->run($label, $c['label'], self::MUTED, 9, true);
            $this->text($b, 2, $label, [], $r);
            $this->text($b, 2, $c['value'], ['size' => mb_strlen($c['value']) > 20 ? 11 : 14, 'bold' => true, 'color' => ['rgb' => self::NAVY]], $r + 1);
            $this->text($b, 2, $c['sub'], ['size' => 8.5, 'color' => ['rgb' => ['neg' => 'B42318', 'pos' => '0B6B4A'][$c['sub_tone']] ?? self::MUTED]], $r + 2);
        }
        $this->heights([20, 25, 19]);
        $this->space(8);
    }

    /** One card for each PM or Head: name and lines, who belongs to them, percentage of plan, bar, and three small figures. */
    private function persons(array $persons, int $perRow): void
    {
        $span = intdiv(self::BLOCKS, $perRow);
        $day = Carbon::parse($this->s['date'])->format('j M');
        foreach (array_chunk($persons, $perRow) as $group) {
            $r = $this->row;
            foreach ($group as $i => $x) {
                $b = $i * $span + 1;
                [$strong, $dark, $light] = self::TONES[$x['tone']];
                $this->box($b, $span, $r, $r + 4, $x['role'] === 'Head' ? 'F5F8FF' : 'FFFFFF', self::LINE, $x['role'] === 'Head' ? '1F5FA8' : self::NAVY);
                $name = new RichText;
                $this->run($name, $x['name'], self::NAVY, 13, true);
                $this->run($name, '  '.$x['role'], self::MUTED, 9);
                $this->text($b, $span - 1, $name, [], $r);
                $this->text($b + $span - 1, 1, $x['range'], ['size' => 9, 'bold' => true, 'color' => ['rgb' => '1F4FA3']], $r, Alignment::HORIZONTAL_RIGHT);
                $this->text($b, $span, $x['sub'], ['size' => 9, 'color' => ['rgb' => self::MUTED]], $r + 1);
                $v = new RichText;
                $this->run($v, $x['pct'], $dark, 15, true);
                $this->run($v, '   '.$x['output'].' of '.$x['plan'], self::MUTED, 9);
                $this->text($b, $span - 1, $v, [], $r + 2);
                $this->badge($b + $span - 1, $r + 2, $x['status'], $dark, $light);
                $this->text($b, $span, $this->bar((float) $x['bar'], $strong, (int) round($span * 16.7)), [], $r + 3);
                $facts = new RichText;
                foreach (['Efficiency ' => [$x['eff'], self::NAVY], '   Zero days ' => [(string) $x['zero'], self::NAVY], '   '.$day.' ' => [$x['last_pct'], self::TONES[$x['last_tone']][1]]] as $label => [$value, $color]) {
                    $this->run($facts, $label, self::MUTED, 9);
                    $this->run($facts, $value, $color, 9, true);
                }
                $this->text($b, $span, $facts, [], $r + 4);
            }
            $this->heights([22, 15, 24, 12, 19]);
            $this->space(8);
        }
    }

    /** Four small boxes in one row. @param list<array{0: string, 1: string, 2: string, 3: string}> $cells label, value, note, tone */
    private function strip(array $cells): void
    {
        $r = $this->row;
        foreach ($cells as $i => [$label, $value, $note, $tone]) {
            $b = $i * 3 + 1;
            $this->box($b, 3, $r, $r + 1, 'FFFFFF', self::LINE);
            $this->text($b, 3, $label, ['size' => 9, 'color' => ['rgb' => self::MUTED]], $r);
            $v = new RichText;
            $this->run($v, $value, self::NAVY, 15, true);
            $this->run($v, $note === '' ? '' : '   '.$note, $tone ? self::TONES[$tone][1] : self::MUTED, 9);
            $this->text($b, 3, $v, [], $r + 1);
        }
        $this->heights([19, 26]);
        $this->space(8);
    }

    private function today(): void
    {
        $t = $this->s['today'];
        $dhu = $this->s['dhu_today']['dhu'] ?? null;
        $lines = $t['running'] + $t['zero'];
        $this->heading('Production of the Day ('.Carbon::parse($this->s['date'])->format('d M Y').')');
        $this->strip([
            ['Output', number_format($t['output']).' pcs', 'of '.number_format($t['dpr_plan']).($t['pct'] === null ? '' : ', '.$t['pct'].'%'), $t['pct'] === null ? '' : ProductionOverviewService::status($t['pct'])[1]],
            ['Running lines', (string) $t['running'], 'of '.$lines, ''],
            ['Zero-output lines', (string) $t['zero'], '', ''],
            ['DHU', $dhu === null ? '—' : $dhu.'%', 'target '.$this->s['dhu_target'].'%', $dhu !== null && $dhu > $this->s['dhu_target'] ? 'warning' : ''],
        ]);
    }

    private function drawCharts(array $o): void
    {
        $says = $o['says'];
        $m = $o['machine'];
        $day = Carbon::parse($this->s['date'])->format('d M Y');
        $status = [self::TONES['success'][0], self::TONES['warning'][0], self::TONES['danger'][0]];

        $charts = [['output', 'Daily Sewing Output, pcs', $says['output'], fn ($d) => ProductionReportChart::plot($d, $status, 3, ProductionReportChart::GREY)]];
        if (isset($this->data['efficiency'])) {
            $charts[] = ['efficiency', 'Efficiency, % ('.$m['range_label'].')', $says['efficiency'], fn ($d) => ProductionReportChart::plot($d, [ProductionReportChart::BLUE], 1, self::TONES['warning'][0], '0')];
        }
        if (isset($this->data['lines'])) {
            $charts[] = ['lines', 'Line-wise Achieved % This Month', $says['lines'], fn ($d) => ProductionReportChart::plot($d, $status, 3, ProductionReportChart::GREY, '0')];
        }
        if (isset($this->data['today'])) {
            $charts[] = ['today', 'Line-wise Production Today, pcs ('.$day.')', $says['last_day'], fn ($d) => ProductionReportChart::plot($d, [ProductionReportChart::GREY, ProductionReportChart::BLUE])];
        }
        $this->chartRows($charts, 2);
        $this->pageBreak = $this->row - 1;
        $this->ws->setBreak('A'.$this->pageBreak, Worksheet::BREAK_ROW); // prints on two pages

        $small = [];
        if (isset($this->data['floors'])) {
            $small[] = ['floors', 'Floor-wise Plan and Output, pcs', $says['floors'], fn ($d) => ProductionReportChart::plot($d, [ProductionReportChart::GREY, ProductionReportChart::BLUE])];
        }
        if (isset($this->data['reasons'])) {
            $small[] = ['reasons', 'Zero-output Reasons, line-days ('.$m['range_label'].')', $says['reasons'], fn ($d) => ProductionReportChart::plot($d, [ProductionReportChart::BLUE], bars: true)];
        }
        if (isset($this->data['shipments'])) {
            $small[] = ['shipments', 'Upcoming Shipments, pcs', $says['shipment'], fn ($d) => ProductionReportChart::plot($d, [ProductionReportChart::GREY, ProductionReportChart::BLUE])];
        }
        $this->chartRows($small, max(1, count($small)));
    }

    /** @param list<array{0: string, 1: string, 2: string, 3: callable}> $charts key, heading, sentence, what to draw */
    private function chartRows(array $charts, int $perRow): void
    {
        foreach (array_chunk($charts, $perRow) as $group) {
            $span = intdiv(self::BLOCKS, count($group));
            $r = $this->row;
            $end = $r + 14;
            foreach ($group as $i => [$key, $heading, $says, $draw]) {
                $b = $i * $span + 1;
                $this->box($b, $span, $r, $end, 'FFFFFF', self::LINE);
                $this->text($b, $span, $heading, ['size' => 11, 'bold' => true, 'color' => ['rgb' => self::INK]], $r);
                $this->text($b, $span, $says, ['size' => 9, 'color' => ['rgb' => '34456B']], $r + 1);
                $this->ws->getStyle($this->col($b).($r + 1))->getAlignment()->setWrapText(true)->setVertical(Alignment::VERTICAL_TOP);

                $chart = $draw($this->data[$key]);
                $chart->setTopLeftPosition($this->col($b).($r + 2), 4, 2);
                $chart->setBottomRightPosition($this->col($b + $span - 1).$end, 98, 12);
                $this->ws->addChart($chart);
            }
            $this->heights(array_merge([22, 27], array_fill(0, 13, 16)));
            $this->space(10);
        }
    }

    private function floors(array $o): void
    {
        if ($o['floors'] === []) {
            return;
        }
        $cards = collect($this->s['cards']['floors'])->keyBy('label');
        $reason = $o['machine']['has_data'];
        $this->heading('Floor-wise Performance ('.$o['range_label'].')');
        $cols = [['Floor', 1, 'l'], ['Lines', 1, 'l'], ['Plan', 1, 'n'], ['Output', 1, 'n'], ['Variance', 1, 'v'], ['Achieved %', 1, 's'], ['Status', 1, 'b'], ['Efficiency %', 1, 'p'], ['Zero-output Days', $reason ? 1 : 2, 'n'], [$reason ? 'Main Zero-output Reason' : 'Style Changes', $reason ? 3 : 2, $reason ? 'l' : 'n']];
        $this->table($cols, array_map(fn ($f) => [$f['label'], $f['range'], $f['plan'], $f['output'], $f['var'], $f['pct'], ProductionOverviewService::status($f['pct']), $f['eff'], $f['zero'], $reason ? ($cards[$f['label']]['reason'] ?? '—') : $f['changes']], array_values($o['floors'])));
    }

    private function shipments(array $ship): void
    {
        if (! $ship['has'] || $ship['by_date']->isEmpty()) {
            return;
        }
        $n = $ship['next'];
        $this->heading('Upcoming Shipments ('.$n['from'].' – '.$n['to'].') · '.number_format($n['order']).' pcs to ship');
        $this->table([['Ex-factory', 2, 'l'], ['Order', 1, 'n'], ['Cutting', 1, 'n'], ['Sewn', 1, 'n'], ['Packed', 1, 'n'], ['Left to Pack', 1, 'n'], ['Packed %', 1, 's'], ['Status', 1, 'b'], ['Packing Progress', 3, 'g']],
            $ship['by_date']->take(8)->map(fn ($d) => [$d['label'], $d['order'], $d['cutting'], $d['output'], $d['pack'], $d['left'], $d['pack_pct'], ProductionOverviewService::status($d['pack_pct']), $d['pack_pct']])->all());
    }

    private function notes(array $attention, array $checks): void
    {
        foreach (['Needs Attention' => array_map(fn ($a) => [$a['text'], $a['level']], $attention), 'Data Checks' => array_map(fn ($c) => [$c, 'secondary'], $checks)] as $title => $items) {
            if ($items === []) {
                continue;
            }
            $this->heading($title);
            foreach ($items as [$text, $tone]) {
                $t = new RichText;
                $this->run($t, '●  ', (self::TONES[$tone] ?? self::TONES['secondary'])[0], 10, true);
                $this->run($t, $text, self::INK, 10);
                $this->text(1, self::BLOCKS, $t);
                $this->underline($this->row);
                $this->heights([19]);
            }
            $this->space(10);
        }
    }

    /**
     * @param  list<array{0: string, 1: int, 2: string}>  $cols  heading, blocks wide, kind:
     *                                                           l text, n number, v signed number, p percent, s percent coloured by status, b status badge, g progress bar
     * @param  list<list<mixed>>  $rows
     */
    private function table(array $cols, array $rows): void
    {
        $this->fill(1, self::BLOCKS, $this->row, 'F3F5FA');
        $b = 1;
        foreach ($cols as [$heading, $span, $kind]) {
            $this->text($b, $span, $heading, ['size' => 9, 'bold' => true, 'color' => ['rgb' => self::MUTED]], $this->row, $this->align($kind));
            $b += $span;
        }
        $this->heights([20]);

        foreach ($rows as $row) {
            $b = 1;
            foreach ($cols as $i => [, $span, $kind]) {
                $v = $row[$i];
                $font = ['color' => ['rgb' => self::INK], 'bold' => $i === 0];
                if ($kind === 'b') {
                    [, $dark, $light] = self::TONES[$v[1]];
                    $this->badge($b, $this->row, $v[0], $dark, $light);
                } elseif ($kind === 'g') {
                    $this->text($b, $span, $this->bar(min(100, (float) ($v ?? 0)), self::TONES[ProductionOverviewService::status($v)[1]][0], 50), [], $this->row);
                } else {
                    if ($kind === 's') {
                        $font = ['bold' => true, 'color' => ['rgb' => self::textAndFill($v)[0]]];
                    } elseif ($kind === 'v') {
                        $font = ['color' => ['rgb' => $v < 0 ? 'B42318' : '0B6B4A']];
                    }
                    $this->text($b, $span, $v ?? '—', $font, $this->row, $this->align($kind));
                    $this->ws->getStyle($this->col($b).$this->row)->getNumberFormat()->setFormatCode(['n' => '#,##0', 'v' => '+#,##0;-#,##0;0', 'p' => '0.0"%"', 's' => '0.0"%"'][$kind] ?? 'General');
                }
                $b += $span;
            }
            $this->underline($this->row);
            $this->heights([20]);
        }
        $this->space(10);
    }

    // ------------------------------------------------------------- cells

    private function col(int $block): string
    {
        return Coordinate::stringFromColumnIndex($block * 2);
    }

    private function heading(string $text): void
    {
        $this->text(1, self::BLOCKS, $text, ['size' => 12, 'bold' => true, 'color' => ['rgb' => self::INK]]);
        $this->ws->getStyle($this->col(1).$this->row)->getAlignment()->setIndent(0);
        $this->heights([24]);
    }

    /** Text or a number in one cell joined over $span blocks. */
    private function text(int $b, int $span, RichText|string|int|float $value, array $font = [], ?int $row = null, string $align = Alignment::HORIZONTAL_LEFT): void
    {
        $row ??= $this->row;
        $cell = $this->col($b).$row;
        if ($span > 1) {
            $this->ws->mergeCells($cell.':'.$this->col($b + $span - 1).$row);
        }
        if ($value instanceof RichText) {
            $this->ws->getCell($cell)->setValue($value);
        } else {
            $this->ws->setCellValueExplicit($cell, $value, is_string($value) ? DataType::TYPE_STRING : DataType::TYPE_NUMERIC);
        }
        $this->ws->getStyle($cell)->applyFromArray(['font' => $font, 'alignment' => ['horizontal' => $align, 'vertical' => Alignment::VERTICAL_CENTER, 'indent' => $align === Alignment::HORIZONTAL_CENTER ? 0 : 1]]);
    }

    private function run(RichText $t, string $text, string $color, float $size, bool $bold = false): void
    {
        if ($text !== '') {
            $t->createTextRun($text)->getFont()->setName('Arial')->setSize($size)->setBold($bold)->setColor(new Color('FF'.$color));
        }
    }

    /** A progress bar made of block characters, so it looks the same in every Excel version. */
    private function bar(float $pct, string $color, int $length): RichText
    {
        $on = max($pct > 0 ? 1 : 0, (int) round($pct / 100 * $length));
        $t = new RichText;
        $this->run($t, str_repeat('█', $on), $color, 6);
        $this->run($t, str_repeat('█', $length - $on), 'E6EBF5', 6);

        return $t;
    }

    private function badge(int $b, int $row, string $text, string $dark, string $light): void
    {
        $this->text($b, 1, $text, ['size' => 9, 'bold' => true, 'color' => ['rgb' => $dark]], $row, Alignment::HORIZONTAL_CENTER);
        $this->fill($b, 1, $row, $light);
    }

    private function box(int $b, int $span, int $from, int $to, string $fill, string $border, ?string $top = null): void
    {
        $style = $this->ws->getStyle($this->col($b).$from.':'.$this->col($b + $span - 1).$to);
        $style->applyFromArray(['fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]], 'borders' => ['outline' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => $border]]]]);
        if ($top) {
            $style->applyFromArray(['borders' => ['top' => ['borderStyle' => Border::BORDER_THICK, 'color' => ['rgb' => $top]]]]);
        }
    }

    private function fill(int $b, int $span, int $row, string $color): void
    {
        $this->ws->getStyle($this->col($b).$row.':'.$this->col($b + $span - 1).$row)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }

    private function underline(int $row): void
    {
        $this->ws->getStyle($this->col(1).$row.':'.$this->col(self::BLOCKS).$row)->getBorders()->getBottom()->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::LINE);
    }

    private function align(string $kind): string
    {
        return match ($kind) {
            'l', 'g' => Alignment::HORIZONTAL_LEFT, 'b' => Alignment::HORIZONTAL_CENTER, default => Alignment::HORIZONTAL_RIGHT
        };
    }

    /** Set the height of the next rows and move below them. @param list<float> $heights */
    private function heights(array $heights): void
    {
        foreach ($heights as $h) {
            $this->ws->getRowDimension($this->row++)->setRowHeight($h);
        }
    }

    private function space(float $height): void
    {
        $this->heights([$height]);
    }
}
