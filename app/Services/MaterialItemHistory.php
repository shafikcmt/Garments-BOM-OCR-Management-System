<?php

namespace App\Services;

use App\Models\MaterialItem;
use App\Models\MaterialItemLog;
use App\Models\User;

/** Writes the history of a Material Item (create, edit with before/after, approval, verify, status). */
class MaterialItemHistory
{
    /** Details worth showing in a change line, with their labels. */
    private const WATCHED = [
        'name' => 'Name', 'supplier_article_no' => 'Supplier article no', 'sap_code' => 'SAP code', 'stock_uom' => 'Stock unit',
        'purchase_uom' => 'Purchase unit', 'default_wastage' => 'Wastage %', 'safety_level' => 'Safety level',
        'standard_price' => 'Standard price', 'remarks' => 'Remarks',
    ];

    public function record(MaterialItem $item, ?User $by, string $action, array $changes = []): void
    {
        MaterialItemLog::create(['material_item_id' => $item->id, 'user_id' => $by?->id, 'action' => $action, 'changes' => $changes ?: null]);
    }

    /** Values of the watched details, for a before/after comparison. */
    public function snapshot(MaterialItem $item): array
    {
        $out = [];
        foreach (self::WATCHED as $key => $label) {
            $out[$label] = $this->show($item->{$key});
        }
        foreach ((array) $item->specs as $key => $value) {
            $out[ucfirst(str_replace('_', ' ', (string) $key))] = $this->show($value);
        }

        return $out;
    }

    /** @return array<string, array{0: string, 1: string}> label => [before, after] */
    public function diff(array $before, array $after): array
    {
        $out = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $label) {
            $a = $before[$label] ?? '';
            $b = $after[$label] ?? '';
            if ($a !== $b) {
                $out[$label] = [$a, $b];
            }
        }

        return $out;
    }

    private function show(mixed $v): string
    {
        if ($v === null || $v === '') {
            return '';
        }
        if (is_numeric($v) && str_contains((string) $v, '.')) {
            return rtrim(rtrim((string) $v, '0'), '.');
        }

        return trim((string) $v);
    }
}
