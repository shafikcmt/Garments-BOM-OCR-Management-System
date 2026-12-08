<?php

namespace App\Support;

/**
 * Text the PO / WO / Booking format prints for a line.
 */
class BookingItemText
{
    /** Empty, "N/A", "-" and the like all mean "nothing here". */
    private static function blank(?string $value): bool
    {
        return in_array(mb_strtolower(trim((string) $value)), ['', 'n/a', 'na', 'n_a', 'none', 'nil', '-', '--', '0'], true);
    }

    /**
     * The Size column of the format: the Material Size when the workspace has one,
     * else the Width (a tape, an elastic or a fabric is sized by its width), else N/A.
     *
     * @param  array<string, mixed>  $item
     */
    public static function size(array $item): string
    {
        foreach (['size', 'width'] as $key) {
            $value = trim((string) ($item[$key] ?? ''));

            if (! self::blank($value)) {
                return $value;
            }
        }

        return 'N/A';
    }
}
