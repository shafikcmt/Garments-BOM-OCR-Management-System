<?php

namespace App\Services\PoPdf;

/** PO with an "At Consolidator Date" (the IHOD): one PO per PDF, one row per size. */
class ConsolidatorPoLayout extends PoLayout
{
    public function matches(string $text): bool
    {
        return str_contains($text, 'At Consolidator Date') && str_contains($text, 'Total Ordered Units:');
    }

    public function read(string $text): array
    {
        $no = $this->find('/Purchase Order:\s+(\S+)/', $text);
        if ($no === null) {
            return [];
        }
        $destination = preg_match('/^Final Destination:.*\R\s*(.+?)(?:\s*#|\s{2,}|$)/m', $text, $m) ? trim($m[1]) : null;

        // Style, name, colour code, colour, ship mode, AC date, DC date, reason, units, cost. Names go on in the next row.
        $lines = [];
        $rows = preg_split('/\R/', $text);
        foreach ($rows as $i => $row) {
            if (preg_match('/^\s*(\S+)\s{2,}(\S.*?)\s{2,}(\d+)\s{2,}(\S.*?)\s{2,}([A-Z]+)\s+(\d\d\/\d\d\/\d{4})\s+\d\d\/\d\d\/\d{4}\s+\S+\s+([\d,]+)\s+\$\s*([\d,.]+)\s+\$/', $row, $m)) {
                $more = preg_split('/\s{2,}/', trim($rows[$i + 1] ?? ''));
                $lines[$m[1] . '|' . $m[3] . '|' . $m[6]] = [
                    'style_no' => $m[1], 'style_name' => $m[2],
                    'color' => trim($m[3] . ' ' . $m[4] . ' ' . (count($more) > 1 ? end($more) : '')),
                    'destination' => $destination, 'ship_mode' => $this->shipMode($m[5]), 'ihod' => $this->date('m/d/Y', $m[6]),
                    'unit_price' => str_replace(',', '', $m[8]), 'qty' => $this->pieces($m[7]), 'sizes' => [],
                ];
            }
        }
        // The size rows: style, name, colour code, colour, size, AC date, DC date, units.
        preg_match_all('/^\s*(\S+)\s{2,}\S.*?\s{2,}(\d+)\s{2,}\S.*?\s{2,}(\S+)\s{2,}(\d\d\/\d\d\/\d{4})\s+\d\d\/\d\d\/\d{4}\s+([\d,]+)\s*$/m', $text, $sizes, PREG_SET_ORDER);
        foreach ($sizes as $m) {
            $key = $m[1] . '|' . $m[2] . '|' . $m[4];
            if (isset($lines[$key])) {
                $lines[$key]['sizes'][$m[3]] = ($lines[$key]['sizes'][$m[3]] ?? 0) + $this->pieces($m[5]);
            }
        }
        // Sizes that do not make the line's units were not all read: keep the units, leave the sizes to the person.
        $lines = array_map(fn ($line) => array_sum($line['sizes']) === $line['qty'] ? $line : array_merge($line, ['sizes' => []]), $lines);

        return [$this->draft([
            'po_no' => $no, 'po_date' => $this->date('m/d/Y', $this->find('/Initial Issue Date:\s+(\S+)/', $text)),
            'buyer_version' => $this->find('/Version No:\s+(\S+)/', $text), 
            'currency' => preg_match('/Total PO Cost:\s+\$/', $text) ? 'USD' : null,
            'stated_qty' => $this->pieces($this->find('/Total Ordered Units:\s+([\d,]+)/', $text)),
        ], array_values($lines))];
    }
}
