<?php

namespace App\Support;

use Barryvdh\DomPDF\PDF;
use Dompdf\Dompdf;
use Illuminate\Http\Response;

/**
 * The PDF writer behind Pdf::loadView(), able to draw very long tables.
 *
 * The PDF engine keeps every cell of a document in memory until the last page
 * is drawn: about 50 KB a cell, so a stock report of 1,200 items needed more
 * than 1 GB and a month of issues failed outright. A document above SPLIT_ABOVE
 * cells is therefore drawn in parts, one after another onto the same file, and
 * each part's memory is given back before the next begins.
 *
 * Each part starts on a new page with the table's heading repeated, so the page
 * before it can end short. Anything smaller is drawn exactly as before.
 */
class LongPdf extends PDF
{
    public const SPLIT_ABOVE = 15000;

    public const PART_CELLS = 6000;

    private ?string $html = null;

    public function loadHTML(string $string, ?string $encoding = null): self
    {
        $this->html = $this->convertEntities($string);

        return parent::loadHTML($string, $encoding);
    }

    public function loadFile(string $file): self
    {
        $this->html = null;

        return parent::loadFile($file);
    }

    /** A PO or PRA number can carry a "/", which a file name cannot. */
    public function stream(string $filename = 'document.pdf'): Response
    {
        return parent::stream(str_replace(['/', '\\'], '-', $filename));
    }

    public function render(): void
    {
        PdfLimits::raise();

        $parts = $this->html === null ? [] : self::split($this->html);

        if (count($parts) < 2) {
            parent::render();

            return;
        }

        $canvas = null;
        $page = 0;
        foreach ($parts as $part) {
            $drawer = new Dompdf($this->dompdf->getOptions());
            $drawer->setBasePath($this->dompdf->getBasePath());

            if ($canvas === null) {
                $drawer->setPaper($this->dompdf->getPaperSize());
            } else {
                $canvas->new_page();
                $drawer->setCanvas($canvas);
                $drawer->getFontMetrics()->setCanvas($canvas);
                // "Page 7" goes on counting from the part before.
                $part = preg_replace('/<\/head>/i', '<style>body { counter-reset: page '.$page.'; }</style></head>', $part, 1);
            }

            $drawer->loadHtml($part);
            $drawer->render();
            $canvas = $drawer->getCanvas();
            $page = $canvas->get_page_count();

            unset($drawer);
            gc_collect_cycles();
        }

        $this->dompdf->setCanvas($canvas);
        $this->rendered = true;
    }

    /**
     * The document as one or more complete documents, cut only between two rows
     * of a table body, and never inside a cell that spans rows.
     *
     * @return list<string>
     */
    public static function split(string $html, int $above = self::SPLIT_ABOVE, int $size = self::PART_CELLS): array
    {
        if (substr_count($html, '<td') <= $above) {
            return [$html];
        }

        $bodyAt = stripos($html, '<body');
        $start = $bodyAt === false ? false : strpos($html, '>', $bodyAt);
        $end = strripos($html, '</body>');
        if ($start === false || $end === false) {
            return [$html];
        }
        $head = substr($html, 0, $start + 1);
        $tail = substr($html, $end);
        $content = substr($html, $start + 1, $end - $start - 1);

        // A footer fixed to the foot of the page is printed on every page of a
        // document, so every part has to carry it.
        $footer = '';
        if (preg_match('/position:\s*fixed/i', $head) && ($at = strrpos($content, '<div class="footer"') ?: strrpos($content, '<div class="page-footer"'))) {
            $footer = substr($content, $at);
        }

        $parts = [];
        $part = '';
        $cells = 0;
        $offset = 0;

        while (($open = strpos($content, '<table', $offset)) !== false && ($close = strpos($content, '</table>', $open)) !== false) {
            $table = substr($content, $open, $close - $open);
            $bodyOpen = strpos($table, '<tbody');
            $bodyClose = strrpos($table, '</tbody>');

            // Only a plain table is cut: one body, no table inside a cell.
            if ($bodyOpen === false || $bodyClose === false || substr_count($table, '<tbody') > 1 || substr_count($table, '<table') > 1) {
                $part .= substr($content, $offset, $close - $offset);
                $cells += substr_count($table, '<td');
                $offset = $close;

                continue;
            }

            $rowsAt = strpos($table, '>', $bodyOpen) + 1;
            $heading = substr($table, 0, $rowsAt);
            $part .= substr($content, $offset, $open - $offset).$heading;

            $spanned = 0;
            $written = 0;
            foreach (preg_split('/(?=<tr\b)/', substr($table, $rowsAt, $bodyClose - $rowsAt)) as $row) {
                if ($cells >= $size && $spanned === 0 && $written > 0 && str_starts_with($row, '<tr')) {
                    $parts[] = $head.$part.'</tbody></table>'.$footer.$tail;
                    $part = $heading;
                    $cells = 0;
                }

                $part .= $row;
                if (str_starts_with($row, '<tr')) {
                    $written++;
                    $cells += substr_count($row, '<td');
                    preg_match_all('/rowspan="(\d+)"/', $row, $spans);
                    $spanned = max($spanned - 1, 0, ...array_map(fn ($n) => (int) $n - 1, $spans[1]));
                }
            }

            $part .= substr($table, $bodyClose);
            $offset = $close;
        }

        $parts[] = $head.$part.substr($content, $offset).$tail;

        return $parts;
    }
}
