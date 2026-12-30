<?php

use App\Support\LongPdf;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Every PDF goes through App\Support\LongPdf: it has the memory a long document
 * needs, and a very long table is drawn in parts so it always finishes.
 */
function longPdfHtml(int $rows, int $cells = 10): string
{
    $body = '';
    for ($i = 1; $i <= $rows; $i++) {
        $body .= '<tr>'.str_repeat("<td>row{$i}x</td>", $cells).'</tr>';
    }

    return '<html><head><style>@page { size: A4 landscape; } .footer { position: fixed; bottom: 0; }</style></head><body>'
        .'<h1>Title</h1><table class="t"><thead><tr><th>Heading</th></tr></thead><tbody>'.$body.'</tbody>'
        .'<tfoot><tr><td>Total</td></tr></tfoot></table><p>Signature</p><div class="footer">Foot</div></body></html>';
}

it('draws every PDF through the long-document writer', function () {
    expect(Pdf::loadHTML('<p>x</p>'))->toBeInstanceOf(LongPdf::class);
});

it('raises a low memory limit and never lowers a higher one', function () {
    $before = ini_get('memory_limit');

    try {
        ini_set('memory_limit', '512M');
        \App\Support\PdfLimits::raise();
        expect(ini_get('memory_limit'))->toBe(\App\Support\PdfLimits::MEMORY);

        foreach (['2G', '-1'] as $higher) {
            ini_set('memory_limit', $higher);
            \App\Support\PdfLimits::raise();
            expect(ini_get('memory_limit'))->toBe($higher);
        }
    } finally {
        ini_set('memory_limit', $before);
    }
});

it('leaves a normal document in one piece', function () {
    $html = longPdfHtml(50);

    expect(LongPdf::split($html))->toBe([$html]);
});

it('cuts a long table between rows and loses nothing', function () {
    $parts = LongPdf::split(longPdfHtml(100), above: 500, size: 300);
    $all = implode('', $parts);

    expect($parts)->toHaveCount(4)
        ->and(substr_count($all, '<h1>'))->toBe(1)
        ->and(substr_count($all, 'Total'))->toBe(1)
        ->and(substr_count($all, 'Signature'))->toBe(1)
        ->and($parts[3])->toContain('Signature');

    foreach ($parts as $part) {
        expect($part)->toContain('<th>Heading</th>')->and(substr_count($part, 'Foot'))->toBe(1);
    }
    preg_match_all('/row(\d+)x/', $all, $m);
    expect(array_values(array_unique($m[1])))->toBe(array_map('strval', range(1, 100)))
        ->and($m[1])->toHaveCount(1000);
});

it('never cuts through a cell that spans rows', function () {
    $rows = '';
    for ($i = 0; $i < 20; $i++) {
        $rows .= '<tr><td rowspan="3">g</td><td>a</td></tr><tr><td>b</td></tr><tr><td>c</td></tr>';
    }
    $parts = LongPdf::split('<html><head></head><body><table><tbody>'.$rows.'</tbody></table></body></html>', above: 10, size: 5);

    expect(count($parts))->toBeGreaterThan(5);
    foreach ($parts as $part) {
        expect($part)->toContain('<tbody><tr><td rowspan="3">')
            ->and(substr_count($part, '<tr>') % 3)->toBe(0);
    }
});

it('joins the parts into one PDF', function () {
    $html = str_replace(
        ['</style>', '>Foot<'],
        ['.pno:after { content: counter(page); }</style>', '>Page <span class="pno"></span><'],
        longPdfHtml(420, 40),
    );

    $pdf = Pdf::loadHTML($html)->setPaper('a4', 'landscape')->setOption('compress', 0);
    $out = $pdf->output(['compress' => 0]);
    $pages = $pdf->getDomPDF()->getCanvas()->get_page_count();

    expect(count(LongPdf::split($html)))->toBeGreaterThan(1)
        ->and($out)->toStartWith('%PDF-')
        ->and(preg_match_all('/\/Type \/Page\b/', $out))->toBe($pages);
});

it('leaves room for the item name on the Receiving Report', function () {
    $view = file_get_contents(resource_path('views/store/stock/receiving-report-pdf.blade.php'));
    preg_match_all('/<th[^>]*width:([\d.]+)%/', $view, $m);

    // SL is 2.2%. At 100% the item name had no width and each row took a page.
    expect(array_sum($m[1]) + 2.2)->toBeLessThan(88);
});

it('opens the PDF of a number that carries a slash', function () {
    $response = Pdf::loadHTML('<p>x</p>')->stream('HA/12\\26_booking_format.pdf');

    expect($response->headers->get('content-disposition'))->toContain('inline')->toContain('HA-12-26_booking_format.pdf');
});
