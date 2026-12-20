<?php

namespace App\Services;

use XMLReader;
use ZipArchive;

/**
 * A small, fast reader for the saved values of an .xlsx file.
 *
 * It streams the sheet XML and reads only the value Excel last saved in each cell (formulas are
 * not recalculated), so a workbook with charts and thousands of styled cells costs seconds and a
 * few MB instead of minutes and hundreds of MB. Dates are NOT recognised: numbers come back as
 * numbers. Use it only for sheets whose date is known another way (such as the sheet name).
 */
class XlsxLite
{
    private ZipArchive $zip;

    /** @var list<string>|null */
    private ?array $strings = null;

    public function __construct(private string $path)
    {
        $this->zip = new ZipArchive;

        if ($this->zip->open($path) !== true) {
            throw new \RuntimeException('The file is not a readable .xlsx workbook.');
        }
    }

    public function __destruct()
    {
        $this->zip->close();
    }

    /** @return array<string, string> sheet name => path of its XML inside the zip */
    public function sheets(): array
    {
        $rels = [];
        $relXml = $this->zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($relXml !== false) {
            foreach (simplexml_load_string($relXml)->Relationship ?? [] as $r) {
                $target = (string) $r['Target'];
                $rels[(string) $r['Id']] = ltrim(str_starts_with($target, '/') ? $target : 'xl/'.$target, '/');
            }
        }

        $out = [];
        $wb = simplexml_load_string((string) $this->zip->getFromName('xl/workbook.xml'));
        foreach ($wb->sheets->sheet ?? [] as $sheet) {
            $id = (string) $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships')['id'];
            if (isset($rels[$id])) {
                $out[(string) $sheet['name']] = $rels[$id];
            }
        }

        return $out;
    }

    /**
     * Rows of one sheet as [rowIndex (0-based) => [colIndex (0-based) => value]].
     *
     * @return array<int, array<int, mixed>>
     */
    public function grid(string $sheetPath, int $maxCol = 90, int $maxRow = 400): array
    {
        $strings = $this->strings();
        $reader = new XMLReader;
        $reader->open('zip://'.$this->path.'#'.$sheetPath, null, LIBXML_NONET | LIBXML_COMPACT);
        $grid = [];

        while ($reader->read()) {
            if ($reader->nodeType !== XMLReader::ELEMENT || $reader->name !== 'row') {
                continue;
            }

            $rowNo = (int) $reader->getAttribute('r');
            if ($rowNo > $maxRow) {
                break;
            }

            $row = simplexml_import_dom($reader->expand(new \DOMDocument));
            foreach ($row->c as $c) {
                $col = $this->colIndex((string) $c['r']);
                if ($col >= $maxCol || ! isset($c->v) && ! isset($c->is)) {
                    continue;
                }

                $type = (string) $c['t'];
                $raw = isset($c->is) ? (string) $c->is->t : (string) $c->v;
                $grid[$rowNo - 1][$col] = match ($type) {
                    's' => $strings[(int) $raw] ?? '',
                    'b' => $raw === '1',
                    'e', 'str', 'inlineStr' => $raw,
                    default => is_numeric($raw) ? $raw + 0 : $raw,
                };
            }
        }

        $reader->close();

        // Dense, so a row's position equals its row number minus one.
        $dense = [];
        for ($i = 0, $last = $grid ? max(array_keys($grid)) : -1; $i <= $last; $i++) {
            $dense[$i] = $grid[$i] ?? [];
        }

        return $dense;
    }

    /** @return list<string> */
    private function strings(): array
    {
        if ($this->strings !== null) {
            return $this->strings;
        }

        $this->strings = [];
        if ($this->zip->locateName('xl/sharedStrings.xml') === false) {
            return $this->strings;
        }

        $reader = new XMLReader;
        $reader->open('zip://'.$this->path.'#xl/sharedStrings.xml', null, LIBXML_NONET | LIBXML_COMPACT);
        while ($reader->read()) {
            if ($reader->nodeType === XMLReader::ELEMENT && $reader->name === 'si') {
                $si = simplexml_import_dom($reader->expand(new \DOMDocument));
                $text = '';
                foreach ($si->xpath('.//*[local-name()="t"]') ?: [] as $t) {
                    $text .= (string) $t;
                }
                $this->strings[] = $text;
            }
        }
        $reader->close();

        return $this->strings;
    }

    private function colIndex(string $ref): int
    {
        $n = 0;
        foreach (str_split(preg_replace('/\d+/', '', $ref)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return $n - 1;
    }
}
