<?php

namespace App\Console\Commands;

use App\Models\ExportPoFile;
use App\Services\PdfText;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Reads the text of PO PDFs uploaded before pdftotext was installed. */
class ReadPoTrackingText extends Command
{
    protected $signature = 'po-tracking:read-text';

    protected $description = 'Read the text of the PO Tracking PDFs that have none yet, so the search finds them';

    public function handle(PdfText $pdf): int
    {
        if (! $pdf->available()) {
            $this->error('pdftotext was not found. Install poppler-utils first.');

            return self::FAILURE;
        }

        $read = 0;
        $empty = 0;
        foreach (ExportPoFile::whereNull('text')->select(['id', 'file_path'])->lazyById(100) as $file) {
            $text = Storage::disk('local')->exists($file->file_path) ? $pdf->read(Storage::disk('local')->path($file->file_path)) : null;
            $text === null ? $empty++ : $read++;
            if ($text !== null) {
                ExportPoFile::whereKey($file->id)->update(['text' => $text]);
            }
        }
        $this->info("{$read} PDF(s) read, {$empty} without text.");

        return self::SUCCESS;
    }
}
