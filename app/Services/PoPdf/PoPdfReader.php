<?php

namespace App\Services\PoPdf;

use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Models\ExportPoLine;
use App\Services\PdfText;
use Illuminate\Support\Facades\Storage;

/** Reads the POs printed on a PDF, to open the entry form filled. Nothing is saved here. */
class PoPdfReader
{
    private const LAYOUTS = [MasterContractLayout::class, ConsolidatorPoLayout::class, DeliveryAddressPoLayout::class];

    public function __construct(private PdfText $pdf)
    {
    }

    /** @return list<array<string, mixed>>  empty when the layout is not known or the PDF is a scan */
    public function read(ExportPoFile $file): array
    {
        if (! Storage::disk('local')->exists($file->file_path)) {
            return [];
        }
        $text = $this->pdf->layout(Storage::disk('local')->path($file->file_path));

        // The form must open even when a PDF surprises the reader: the person types it then.
        return $text === null ? [] : rescue(fn () => $this->readText($text), []);
    }

    /** @return list<array<string, mixed>> */
    public function readText(string $text): array
    {
        foreach (self::LAYOUTS as $class) {
            $layout = new $class();
            if ($layout->matches($text)) {
                return array_values(array_filter($layout->read($text), fn ($draft) => $draft['lines'] !== []));
            }
        }

        return [];
    }

    /** Put what the PDF says on a PO for the form, without saving. What the PDF does not say stays as it is. */
    public function fill(ExportPo $po, array $draft): ExportPo
    {
        $header = array_intersect_key($draft, array_flip(['contract_no', 'season', 'po_date', 'buyer_version', 'currency']));
        $po->fill(array_filter($header, fn ($value) => $value !== null));
        $po->po_no = $po->exists ? $po->po_no : $draft['po_no'];

        return $po->setRelation('lines', collect($draft['lines'])->map(fn ($line) => new ExportPoLine([
            'sizes' => array_map(fn ($size, $qty) => ['size' => (string) $size, 'qty' => $qty], array_keys($line['sizes']), $line['sizes']),
        ] + $line)));
    }
}
