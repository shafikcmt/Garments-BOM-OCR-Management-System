<?php

namespace App\Support;

use App\Models\Buyer;
use App\Models\PraExtraColumn;
use Illuminate\Support\Facades\Schema;

/**
 * Extra columns on the Payment Request Approval sheet (for example "Consolidator PI"),
 * set up by an Admin for all buyers or for one buyer. A column's value is read from the
 * Workspace column the Admin picked, on the source row of each PRA line.
 */
class PraExtraColumns
{
    /** @var array<int, string|null> */
    private static array $cellCache = [];

    /** Active columns that apply to the given buyer names (all-buyer columns always apply). */
    public static function forBuyers(array $buyerNames): \Illuminate\Support\Collection
    {
        if (! Schema::hasTable('pra_extra_columns')) {
            return collect();
        }

        $names = collect($buyerNames)->flatMap(fn ($n) => preg_split('/\s*,\s*/', (string) $n))
            ->map(fn ($n) => mb_strtolower(trim($n)))->filter()->unique()->all();
        $buyerIds = $names ? Buyer::query()->get(['id', 'buyer_name'])
            ->filter(fn ($b) => in_array(mb_strtolower(trim((string) $b->buyer_name)), $names, true))->pluck('id')->all() : [];

        return PraExtraColumn::query()
            ->where('is_active', true)
            ->where(fn ($q) => $q->whereNull('buyer_id')->orWhereIn('buyer_id', $buyerIds ?: [0]))
            ->orderBy('sort_order')->orderBy('id')
            ->get();
    }

    /** Columns for a set of approval rows (their buyer names decide which apply). */
    public static function forRows($rows): \Illuminate\Support\Collection
    {
        return static::forBuyers(collect($rows)->pluck('buyer_name')->all());
    }

    /** The value of every active column for one Workspace row: [column id => text]. */
    public static function valuesForRow(?int $rowId, \Illuminate\Support\Collection $columns): array
    {
        $out = [];
        foreach ($columns as $col) {
            if (! $rowId || ! $col->header_id) {
                $out[$col->id] = null;
                continue;
            }
            $key = $rowId . ':' . $col->header_id;
            if (! array_key_exists($key, self::$cellCache)) {
                $value = \App\Models\ExcelCell::where('row_id', $rowId)->where('header_id', $col->header_id)->value('value');
                self::$cellCache[$key] = filled($value) ? trim((string) $value) : null;
            }
            $out[$col->id] = self::$cellCache[$key];
        }

        return $out;
    }
}
