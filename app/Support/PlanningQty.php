<?php

namespace App\Support;

/**
 * "To Be Procured for 2 / 3 months" on the Monthly requisition: what the
 * department would need for that many months at last month's consumption, plus
 * 10%. For planning only: purchasing still follows To Be Procured.
 *
 *   Qty   = round(Consumption (Last Month) x months x 1.10)
 *   Rate  = Rate Appx., else the last purchase rate
 *   Value = Qty x Rate
 *
 * An item whose To Be Procured the Store adjusted (Adj. Qty, on a Final
 * Requisition) follows that instead: Qty = Adj. Qty x months (owner, 2026-12-30).
 */
class PlanningQty
{
    public const BUFFER = 1.10;

    public static function qty(?float $consumption, int $months): ?float
    {
        return $consumption === null ? null : round($consumption * $months * self::BUFFER);
    }

    /** @param  array<string, mixed>  $row  a requisition report row */
    public static function rate(array $row): ?float
    {
        $rate = $row['rate_appx'] ?? null;

        return $rate !== null ? (float) $rate : (($row['last_purchase_rate'] ?? null) !== null ? (float) $row['last_purchase_rate'] : null);
    }

    /**
     * Qty, rate and value for N months, or null when the row hides it (the
     * Store only sees these) or has no consumption.
     *
     * @param  array<string, mixed>  $row
     * @return array{qty: float, rate: ?float, value: float}|null
     */
    public static function forRow(array $row, int $months): ?array
    {
        if (! empty($row['hide_planning'])) {
            return null;
        }

        $adjustment = $row['adjustment_qty'] ?? null;
        $consumption = ($row['consumption_last_month'] ?? null) === null ? null : (float) $row['consumption_last_month'];
        $qty = $adjustment !== null ? (float) $adjustment * $months : self::qty($consumption, $months);

        if ($qty === null) {
            return null;
        }

        $rate = self::rate($row);

        return ['qty' => $qty, 'rate' => $rate, 'value' => $qty * ($rate ?? 0.0)];
    }
}
