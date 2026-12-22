<?php

namespace App\Services\PoPdf;

/**
 * "Master Contract" with "Division Orders" pages. One PDF can hold several
 * contracts, and one page prints several POs side by side; a colour and size
 * comes back once per prepack, so quantities are added up.
 */
class MasterContractLayout extends PoLayout
{
    private const SIZES = ['SMALL' => 'S', 'MEDIUM' => 'M', 'LARGE' => 'L', 'X-LARGE' => 'XL', 'XX-LARGE' => 'XXL', 'X-SMALL' => 'XS'];

    public function matches(string $text): bool
    {
        return str_contains($text, 'Master Contract No:') && str_contains($text, 'Total Division Order Qty:');
    }

    public function read(string $text): array
    {
        $contracts = [];   // contract no => what its first page says
        $orders = [];      // PO no => contract, stated, lines[style|colour]

        foreach (explode("\f", $text) as $page) {
            $contract = $this->find('/Master Contract No:\s*(\S+)/', $page);
            if ($contract === null) {
                continue;
            }
            $contracts[$contract] = array_merge($contracts[$contract] ?? ['items' => []], $this->contract($page, $contracts[$contract]['items'] ?? []));

            if (preg_match('/Purchase Order:\s+(\d[\d ]+)/', $page, $m)) {
                $this->orders($page, preg_split('/\s+/', trim($m[1])), $contract, $orders);
            }
        }

        $drafts = [];
        foreach ($orders as $no => $order) {
            $contract = $contracts[$order['contract']];
            $drafts[] = $this->draft([
                'po_no' => (string) $no, 'contract_no' => $order['contract'], 'po_date' => $contract['date'] ?? null,
                'currency' => $contract['currency'] ?? null, 'stated_qty' => $order['stated'] ?? null,
            ], array_values(array_map(fn ($line) => [
                'style_no' => $line['style'], 'style_name' => $contract['items'][$line['style']]['name'] ?? null,
                'color' => $line['color'], 'destination' => $contract['destination'] ?? null,
                'ship_mode' => $contract['ship_mode'] ?? null, 'ihod' => $line['ihod'],
                'unit_price' => $contract['items'][$line['style']]['price'] ?? null,
                'qty' => array_sum($line['sizes']), 'sizes' => $line['sizes'],
            ], $order['lines'])));
        }

        return $drafts;
    }

    /** The "Master Contract" page: destination, price per item, dates. */
    private function contract(string $page, array $items): array
    {
        $found = ['items' => $items];
        if (preg_match('/^([^\S\n]*FOB Point\s.*Destination.*Commodity.*Ship Via.*)\R(.+)$/m', $page, $m)) {
            // Cut under the headings: a long port name can leave only one space between two cells.
            $found['destination'] = $this->country($this->under($m[1], $m[2], 'Destination', 'Commodity'));
            $found['ship_mode'] = $this->shipMode($this->under($m[1], $m[2], 'Ship Via', 'Label'));
        }
        if (preg_match('/MC Create Date.*\R\s*(.+)$/m', $page, $m) && preg_match('/\d{2}-[A-Z]{3}-\d{4}/', $m[1], $d)) {
            $found['date'] = $this->date('d-M-Y', $d[0]);
        }
        // style  name  10-digit tariff code  category  1,000  EA  5.00  5,000.00  USD
        preg_match_all('/^\s*(\S+)\s{2,}(\S.*?)\s{2,}\d{10}\s.*?[\d,]+\s+[A-Z]{2,3}\s+([\d,]+\.\d+)\s+[\d,]+\.\d+\s+([A-Z]{3})\s*$/m', $page, $rows, PREG_SET_ORDER);
        foreach ($rows as $row) {
            $found['items'][$row[1]] = ['name' => $row[2], 'price' => str_replace(',', '', $row[3])];
            $found['currency'] = $row[4];
        }

        return $found;
    }

    /** The left-aligned value printed under a heading, up to where the next heading starts. */
    private function under(string $headings, string $values, string $heading, string $next): string
    {
        $from = mb_strpos($headings, $heading);
        $to = mb_strpos($headings, $next, $from);

        return trim(mb_substr($values, $from, $to === false ? null : $to - $from));
    }

    /** One "Division Orders" page. */
    private function orders(string $page, array $numbers, string $contract, array &$orders): void
    {
        foreach ($numbers as $no) {
            $orders[$no] ??= ['contract' => $contract, 'lines' => []];
        }
        $style = null;
        $dates = [];
        $ihod = [];

        foreach (preg_split('/\R/', $page) as $row) {
            if (preg_match('/^\s*PID\s*:\s*(\S+)/', $row, $m)) {
                $style = $m[1];
                preg_match_all('/\d{2}-[A-Z]{3}-\d{4}/', $row, $d);
                $dates = $d[0];
                $ihod = [];
            } elseif (preg_match('/^\s*Qty per Prepack:\s+([\d, ]+)$/', $row, $m)) {
                // A date is printed only for the POs that take this prepack, in the same order.
                $takes = array_keys(array_filter(preg_split('/\s+/', trim($m[1])), fn ($q) => (int) $q > 0));
                $same = count(array_unique($dates)) === 1;
                foreach ($takes as $i => $column) {
                    $ihod[$column] = $same ? $dates[0] : (count($dates) === count($takes) ? $dates[$i] : null);
                }
            } elseif ($style !== null && preg_match('/^\s*\d{12,13}\s+(\d{3}\s+\S.*?)\s{2,}\d{4,6}\s+(\S.*?)\s{2,}\d+\s+([\d, ]+)$/', $row, $m)) {
                $quantities = preg_split('/\s+/', trim($m[3]));
                if (count($quantities) < count($numbers)) {
                    continue;   // not every PO column is there: leave it to the total check
                }
                $color = preg_replace('/\s+/', ' ', $m[1]);
                $size = self::SIZES[strtoupper($m[2])] ?? $m[2];
                foreach ($numbers as $column => $no) {
                    if (($qty = $this->pieces($quantities[$column])) > 0) {
                        $line = &$orders[$no]['lines'][$style . '|' . $color . '|' . ($ihod[$column] ?? '')];
                        $line ??= ['style' => $style, 'color' => $color, 'ihod' => $this->date('d-M-Y', $ihod[$column] ?? null), 'sizes' => []];
                        $line['sizes'][$size] = ($line['sizes'][$size] ?? 0) + $qty;
                        unset($line);
                    }
                }
            } elseif (preg_match('/Total Division Order Qty:\s+([\d, ]+)$/', $row, $m)) {
                $totals = preg_split('/\s+/', trim($m[1]));
                foreach ($numbers as $column => $no) {
                    $orders[$no]['stated'] = $this->pieces($totals[$column] ?? null);
                }
            }
        }
    }
}
