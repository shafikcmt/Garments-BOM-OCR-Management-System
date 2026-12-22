<?php

namespace App\Services;

use App\Models\ExportPo;
use App\Models\ExportPoFile;
use App\Services\PoPdf\PoPdfReader;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * Finds which PDFs belong to POs that are already entered (from the old Excel, or by hand),
 * by the PO number in the PDF text or the file name. It only proposes: a person confirms.
 */
class PoPdfMatcher
{
    public const MAX_FILES = 60;

    /** Shorter numbers turn up on any page by chance. */
    private const MIN_LENGTH = 5;

    public function __construct(private PoPdfReader $reader)
    {
    }

    /**
     * @param  Builder<ExportPoFile>  $files
     * @return array{rows: list<array{file: ExportPoFile, pos: list<array{po: ExportPo, page: ?int, extra: bool, differences: ?list<array{field: string, po: string, pdf: string}>}>}>, more: bool}
     */
    public function find(Builder $files): array
    {
        $rows = [];
        $known = [];
        foreach ($files->with(['buyer:id,buyer_name', 'pos:id'])->lazyByIdDesc(100) as $file) {
            $known[$file->buyer_id] ??= $this->numbers((int) $file->buyer_id);
            $found = $this->matches($file, $known[$file->buyer_id]);
            if ($found === []) {
                continue;
            }
            if (count($rows) === self::MAX_FILES) {
                return ['rows' => $this->compareAll($rows), 'more' => true];
            }
            $rows[] = ['file' => $file, 'ids' => $found];
        }

        return ['rows' => $this->compareAll($rows), 'more' => false];
    }

    /** How many entered POs this one PDF could be linked to. */
    public function count(ExportPoFile $file): int
    {
        return count($this->matches($file, $this->numbers((int) $file->buyer_id)));
    }

    public function shows(ExportPoFile $file, ExportPo $po): bool
    {
        return isset($this->words($file)[$po->po_key]) || $file->pageOf($po->po_no) !== null;
    }

    /**
     * Where the PDF says something else than the PO. Totals and dates only: the lines of the old
     * Excel are cut differently, so comparing line by line would report every PO.
     *
     * @return list<array{field: string, po: string, pdf: string}>|null  null when the PO could not be read from the PDF
     */
    public function differences(ExportPo $po, array $drafts): ?array
    {
        $draft = collect($drafts)->first(fn ($d) => ExportPo::keyFor($d['po_no']) === $po->po_key);
        if ($draft === null) {
            return null;
        }
        $pdf = $this->reader->fill(new ExportPo(), $draft);
        // Lines that do not make the printed total were read wrongly: then only the printed total is sure.
        $sure = $draft['stated_qty'] === null || $draft['stated_qty'] === $pdf->totalQty();

        $facts = fn (ExportPo $p) => [
            'Season' => $p->season,
            'IHOD' => $p->lines->pluck('ihod')->filter()->map(fn ($d) => $d->toDateString())->unique()->sort()->map(fn ($d) => Carbon::parse($d)->dmy())->implode(', '),
            'Total value' => $p->lines->contains(fn ($l) => $l->unit_price === null) ? null : $p->currency . ' ' . number_format($p->totalValue(), 2),
        ];
        $ours = ['Total qty' => number_format($po->totalQty())] + $facts($po);
        $theirs = ['Total qty' => number_format($draft['stated_qty'] ?? $pdf->totalQty())] + ($sure ? $facts($pdf) : []);

        $out = [];
        foreach ($theirs as $field => $value) {
            // Empty on one side is not a contradiction.
            if ((string) $value !== '' && (string) $ours[$field] !== '' && mb_strtoupper($value) !== mb_strtoupper($ours[$field])) {
                $out[] = ['field' => $field, 'po' => $ours[$field], 'pdf' => $value];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------

    /** @return array<string, array{id: int, files: int}> po_key => PO of this buyer */
    private function numbers(int $buyerId): array
    {
        return ExportPo::where('buyer_id', $buyerId)->withCount('files')->get(['id', 'po_key'])
            ->filter(fn ($po) => mb_strlen($po->po_key) >= self::MIN_LENGTH)
            ->mapWithKeys(fn ($po) => [$po->po_key => ['id' => $po->id, 'files' => (int) $po->files_count]])->all();
    }

    /** @return array<int, bool> PO id => true when that PO has another PDF already (this one may be a revision) */
    private function matches(ExportPoFile $file, array $numbers): array
    {
        $words = $this->words($file);
        $linked = $file->pos->pluck('id')->all();
        $found = [];
        foreach ($numbers as $key => $po) {
            // A PDF in use is offered only for POs that have none; one not in use also as a revision.
            if (isset($words[$key]) && ! in_array($po['id'], $linked, true) && ($po['files'] === 0 || $linked === [])) {
                $found[$po['id']] = $po['files'] > 0;
            }
        }

        return $found;
    }

    /** Whole words of the file name and the text, so 12345 is not found inside 9912345. @return array<string, true> */
    private function words(ExportPoFile $file): array
    {
        $text = mb_strtoupper(preg_replace('/\.pdf$/i', '', $file->original_name) . ' ' . $file->text);

        return array_fill_keys(preg_split('/[^\pL\pN]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [], true)
            // Numbers written with signs, such as AB-123/4.
            + array_fill_keys(array_map(fn ($w) => trim($w, '.,:;()'), preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: []), true);
    }

    private function compareAll(array $rows): array
    {
        $pos = ExportPo::with('lines')->findMany(array_merge(...array_map(fn ($r) => array_keys($r['ids']), $rows ?: [['ids' => []]])))->keyBy('id');

        return array_map(function ($row) use ($pos) {
            $drafts = $this->reader->read($row['file']);

            return ['file' => $row['file'], 'pos' => collect($row['ids'])->map(fn ($extra, $id) => [
                'po' => $pos[$id], 'page' => $row['file']->pageOf($pos[$id]->po_no), 'extra' => $extra,
                'differences' => $this->differences($pos[$id], $drafts),
            ])->sortBy(fn ($m) => $m['po']->po_no)->values()->all()];
        }, $rows);
    }
}
