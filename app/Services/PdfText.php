<?php

namespace App\Services;

use Illuminate\Support\Facades\Process;

/**
 * The text of a PDF, read with pdftotext (poppler-utils). Null when the program
 * is not installed or the PDF holds no text (a scan); callers must work without it.
 */
class PdfText
{
    public function available(): bool
    {
        return rescue(fn () => Process::timeout(10)->run([config('po_tracking.pdftotext'), '-v'])->successful(), false, false);
    }

    /** Pages are separated by a form feed; runs of spaces are collapsed. */
    public function read(string $path): ?string
    {
        // -raw keeps the words of one cell together, which is what a search needs.
        $text = $this->run('-raw', $path);

        return $text === null ? null : preg_replace('/[^\S\n\f]+/u', ' ', $text);
    }

    /** The same text with every word in its printed place, for reading tables. */
    public function layout(string $path): ?string
    {
        return $this->run('-layout', $path);
    }

    private function run(string $mode, string $path): ?string
    {
        $result = rescue(fn () => Process::timeout(60)->run([config('po_tracking.pdftotext'), $mode, '-enc', 'UTF-8', $path, '-']), null, false);

        if ($result === null || ! $result->successful()) {
            return null;
        }

        // PostgreSQL refuses a NUL byte and broken UTF-8.
        $text = str_replace("\0", '', mb_scrub($result->output(), 'UTF-8'));

        return trim($text) === '' ? null : $text;
    }
}
