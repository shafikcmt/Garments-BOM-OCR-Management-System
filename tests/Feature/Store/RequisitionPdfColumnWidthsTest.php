<?php

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * The requisition PDF's item table (owner, 2026-12-28: the last purchase date
 * printed over the rate, and amounts broke in two).
 *
 * The PDF engine reads a fixed table's column widths from its first row only,
 * so that row must carry one width per printed column.
 */
function pdfWidthsRow(array $options): array
{
    $html = view('store.stock.requisitions._report-rows', $options + [
        'rows' => collect(), 'qty' => fn ($v) => $v, 'money' => fn ($v) => $v, 'date' => fn ($v) => $v, 'typeLabels' => [],
    ])->render();

    preg_match('/<thead>\s*<tr class="widths">(.*?)<\/tr>/s', $html, $row);
    preg_match_all('/width: ([\d.]+)%/', $row[1] ?? '', $widths);

    return array_map('floatval', $widths[1]);
}

it('gives every printed column its width, adding up to the page', function (array $options, int $columns) {
    $widths = pdfWidthsRow($options);

    expect($widths)->toHaveCount($columns)
        ->and(array_sum($widths))->toEqualWithDelta(100, 0.05);
})->with([
    'final, with category' => [['withCategory' => true], 24],
    'monthly' => [[], 23],
    'individual' => [['individualLayout' => true], 17],
]);

it('fits a date, a rate and an amount on one line of the widest sheet', function () {
    $widths = pdfWidthsRow(['withCategory' => true]);
    $metrics = Pdf::getDomPDF()->getFontMetrics();
    $font = $metrics->getFont('DejaVu Sans');

    // A4 landscape less the 36px side margins; 6.6px type, 2px padding and a 1px border.
    $page = 841.89 - 72 * 0.75;
    $room = fn (int $column) => $page * $widths[$column] / 100 - 5 * 0.75;
    $needs = fn (string $text) => $metrics->getTextWidth($text, $font, 6.6 * 0.75);

    // Columns 0-6 are the item; 7-10 stock; 11-13 last purchase; then Qty, Rate, Amount three times.
    expect($needs('28-MAR-2026'))->toBeLessThan($room(13));
    foreach ([12, 15, 18, 21] as $rate) {
        expect($needs('12,345.00'))->toBeLessThan($room($rate));
    }
    foreach ([16, 19, 22] as $amount) {
        expect($needs('1,234,567.00'))->toBeLessThan($room($amount));
    }
});

it('leaves the widths row out of the Excel sheet', function () {
    expect(pdfWidthsRow(['forExcel' => true]))->toBe([]);
});
