<?php

namespace App\Services\PoPdf;

/** "PO items" pages: one PO per PDF, a page per delivery address, a column per colour. */
class DeliveryAddressPoLayout extends PoLayout
{
    public function matches(string $text): bool
    {
        return str_contains($text, 'PO-No.') && str_contains($text, 'PO items') && str_contains($text, 'Delivery address:');
    }

    public function read(string $text): array
    {
        if (! preg_match('/PO-No\.\s+Creation date.*\R\s*(?:.*\s)?(\d{6,})\s+(\d\d\.\d\d\.\d{4})/', $text, $m)) {
            return [];
        }
        $shipMode = $this->shipMode($this->find('/Shipping mode:\s*(.+)$/m', $text));

        $lines = [];
        foreach (explode("\f", $text) as $page) {
            if (str_contains($page, 'PO items')) {
                array_push($lines, ...array_map(fn ($line) => $line + ['ship_mode' => $shipMode], $this->page($page)));
            }
        }

        return [$this->draft([
            'po_no' => $m[1], 'po_date' => $this->date('d.m.Y', $m[2]),
            'season' => $this->find('/^\s*([A-Z]\d{2}[A-Z]{2})\s+\w+\s*$/m', $text),
            'currency' => $this->find('/Total Value.*[\d.,]+\s+([A-Z]{3})\s*$/m', $text),
            'stated_qty' => $this->pieces($this->find('/Total Quantity\s+([\d.]+)/', $text)),
        ], $lines)];
    }

    /** @return list<array<string, mixed>> */
    private function page(string $page): array
    {
        $rows = preg_split('/\R/', $page);
        $columns = [];
        $address = [];
        $inAddress = false;
        $inSizes = false;
        $lines = [];

        foreach ($rows as $row) {
            if (preg_match('/^\s*Delivery address:\s*(.*)$/u', $row, $m)) {
                $inAddress = true;
                $address[] = $m[1];
            } elseif (preg_match('/^\s*Item\s+\d/', $row)) {
                $inAddress = false;
                foreach (array_slice($this->words($row), 1) as [$item, $end]) {
                    $columns[] = $end;
                    $lines[] = ['item_no' => $item, 'sizes' => []];
                }
            } elseif ($inAddress && trim($row) !== '' && ! str_contains($row, 'Sustainable')) {
                $address[] = trim($row);
            } elseif ($columns !== [] && preg_match('/^\s*(IHOD|Style|Formname|Color Description|Color|Price per unit)\s+(?:-.*?-\s+)?(.*)$/', $row, $m)) {
                foreach ($this->cells($row, $m[2], $columns) as $i => $value) {
                    $lines[$i][$m[1]] = $value;
                }
            } elseif ($columns !== [] && preg_match('/^\s*(Size\s+)?(\w{1,4})(\s+[\d.]+)*\s*$/', $row, $m) && ($inSizes || $m[1] !== '')) {
                $inSizes = true;
                $words = $this->words($row);
                foreach (array_slice($words, $m[1] !== '' ? 2 : 1) as [$qty, $end]) {
                    $lines[$this->nearest($end, $columns)]['sizes'][$m[2]] = $this->pieces($qty);
                }
            } elseif ($inSizes && preg_match('/^\s*Total\s+- PC -\s+(.*)$/', $row, $m)) {
                $inSizes = false;
                foreach ($this->cells($row, $m[1], $columns) as $i => $value) {
                    $lines[$i]['qty'] = $this->pieces($value);
                }
            }
        }
        $destination = $this->country(end($address) ?: null);

        return array_map(fn ($line) => [
            'item_no' => $line['item_no'], 'style_no' => $line['Style'] ?? null, 'style_name' => $line['Formname'] ?? null,
            'color' => trim(($line['Color'] ?? '') . ' ' . ($line['Color Description'] ?? '')) ?: null,
            'destination' => $destination, 'ihod' => $this->date('d.m.Y', $line['IHOD'] ?? null),
            // The comma is the decimal sign: 5,00.
            'unit_price' => isset($line['Price per unit']) ? str_replace(['.', ','], ['', '.'], $line['Price per unit']) : null,
            'qty' => $line['qty'] ?? array_sum($line['sizes']),
            // A size put in the wrong column would break its total: then keep the total only.
            'sizes' => ! isset($line['qty']) || array_sum($line['sizes']) === $line['qty'] ? $line['sizes'] : [],
        ], $lines);
    }

    /** The values of a row by column; a value may hold single spaces ("Dark Blue"). @return array<int, string> */
    private function cells(string $row, string $values, array $columns): array
    {
        $before = mb_strlen($row) - mb_strlen($values);
        $cells = [];
        foreach ($this->words($values, '/\S+(?: \S+)*/u') as [$value, $end]) {
            $cells[$this->nearest($before + $end, $columns)] = $value;
        }

        return $cells;
    }

    /** Values are right-aligned under each other. */
    private function nearest(int $end, array $columns): int
    {
        $distance = array_map(fn ($column) => abs($column - $end), $columns);

        return (int) array_search(min($distance), $distance, true);
    }
}
