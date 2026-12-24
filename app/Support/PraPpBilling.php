<?php

namespace App\Support;

use App\Models\PaymentRequest;
use App\Models\PaymentRequestItem;
use Illuminate\Database\Eloquent\Builder;

/**
 * The PP quantity a live PRA billed on each Workspace row.
 *
 * Once a row is on a PRA, its PI Amount must be the amount of that PRA, so the
 * PRA's own Billed / Free outcome comes before the PP Qty Free column. A rejected
 * or cancelled PRA decides nothing: the column applies again.
 *
 * The outcome is taken from the saved amount, not from the stored pp_free flag:
 * older PRAs could store "free" on a line whose amount included the PP Qty.
 */
final class PraPpBilling
{
    /** @return array<int, float> excel row id => billed PP Qty (0 = free) */
    public static function forFile(int $excelFileId): array
    {
        return self::read(PaymentRequestItem::query()->where('excel_file_id', $excelFileId));
    }

    /**
     * @param  array<int, int>  $rowIds
     * @return array<int, float>
     */
    public static function forRows(array $rowIds): array
    {
        return $rowIds === [] ? [] : self::read(PaymentRequestItem::query()->whereIn('excel_row_id', $rowIds));
    }

    /** The billed PP Qty behind an amount, or null when the line cannot tell. */
    public static function billedQty(float $amount, float $rate, float $qty, float $ppQty): ?float
    {
        if ($ppQty <= 0 || $rate <= 0 || $amount <= 0) {
            return null;
        }

        return abs($amount - $rate * ($qty + $ppQty)) < abs($amount - $rate * $qty) ? $ppQty : 0.0;
    }

    /** @return array<int, float> */
    private static function read(Builder $items): array
    {
        $billed = [];

        $items->whereNotNull('excel_row_id')
            ->whereHas('paymentRequest', fn ($q) => $q->whereNotIn('status', [
                'preview', PaymentRequest::STATUS_REJECTED, PaymentRequest::STATUS_CANCELLED,
            ]))
            ->orderBy('id')
            ->get(['id', 'excel_row_id', 'pi_rate', 'pi_amount', 'qty', 'data'])
            ->each(function (PaymentRequestItem $item) use (&$billed) {
                $data = (array) $item->data;
                $pp = self::billedQty((float) $item->pi_amount, (float) ($data['pi_rate'] ?? $item->pi_rate),
                    (float) ($data['qty'] ?? $item->qty), (float) ($data['pp_qty_number'] ?? 0));

                if ($pp !== null) {
                    $billed[(int) $item->excel_row_id] = $pp;
                }
            });

        return $billed;
    }
}
