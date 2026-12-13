<?php

namespace App\Support;

/**
 * One PO line per distinct material: source rows that share style, SAP code / article,
 * item, description, colour, size, width, fabric CW and UOM become a single line with the
 * quantities added up. Different size / width / CW / UOM stay on separate lines.
 */
class BookingLineMerger
{
    private const KEY_FIELDS = [
        'style_order', 'supplier_article', 'item_name', 'description', 'color',
        'size', 'width', 'size_width', 'fabric_cw', 'uom',
    ];

    private const SUM_FIELDS = ['booking_qty', 'tolerance_qty', 'pp_qty'];

    /**
     * @param  array<int, mixed>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function merge(array $items): array
    {
        $merged = [];
        $positionByKey = [];

        foreach (array_values($items) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $rowIds = self::rowIdsOf($item);
            $key = self::keyOf($item);

            if (! array_key_exists($key, $positionByKey)) {
                $item['row_ids'] = $rowIds;
                $positionByKey[$key] = count($merged);
                $merged[] = $item;

                continue;
            }

            $target = &$merged[$positionByKey[$key]];

            foreach (self::SUM_FIELDS as $field) {
                $target[$field] = self::add($target[$field] ?? null, $item[$field] ?? null);
            }

            $remarks = array_values(array_unique(array_filter([
                trim((string) ($target['remarks'] ?? '')),
                trim((string) ($item['remarks'] ?? '')),
            ], fn ($r) => $r !== '')));
            $target['remarks'] = implode('; ', $remarks);

            if (! empty($item['highlight'])) {
                $target['highlight'] = true;
            }

            $target['row_ids'] = array_values(array_unique(array_merge($target['row_ids'] ?? [], $rowIds)));
            unset($target);
        }

        return array_map(function (array $line) {
            $ids = $line['row_ids'] ?? [];
            if (empty($ids)) {
                unset($line['row_ids']);
            } else {
                $line['row_id'] = $ids[0];
            }

            return $line;
        }, $merged);
    }

    /** @return list<int> */
    private static function rowIdsOf(array $item): array
    {
        $ids = [];
        foreach ((array) ($item['row_ids'] ?? []) as $id) {
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }
        if (! empty($item['row_id']) && is_numeric($item['row_id'])) {
            $ids[] = (int) $item['row_id'];
        }

        return array_values(array_unique($ids));
    }

    private static function keyOf(array $item): string
    {
        $parts = [];
        foreach (self::KEY_FIELDS as $field) {
            $parts[] = mb_strtolower(preg_replace('/\s+/', ' ', trim((string) ($item[$field] ?? ''))));
        }

        // A line with no source row (a hand-made line) never merges into another.
        if (empty(self::rowIdsOf($item))) {
            $parts[] = 'unique-' . uniqid('', true);
        }

        return implode('|', $parts);
    }

    private static function add(mixed $a, mixed $b): mixed
    {
        $na = self::num($a);
        $nb = self::num($b);

        if ($na === null && $nb === null) {
            return $a !== null && trim((string) $a) !== '' ? $a : $b;
        }

        $sum = round(($na ?? 0) + ($nb ?? 0), 4);

        return $sum;
    }

    private static function num(mixed $value): ?float
    {
        if ($value === null) {
            return null;
        }
        $clean = str_replace(',', '', trim((string) $value));

        return $clean !== '' && is_numeric($clean) ? (float) $clean : null;
    }
}
