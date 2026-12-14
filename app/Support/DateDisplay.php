<?php

namespace App\Support;

use Carbon\Carbon;

/**
 * The one date style of the application: 01-JAN-2026.
 * Display only - stored values and form values stay Y-m-d.
 */
class DateDisplay
{
    /** A Y-m-d (or Y-m-d H:i:s) string or date as 01-JAN-2026; anything else is returned untouched. */
    public static function dmy($value): string
    {
        if ($value instanceof \DateTimeInterface) {
            return strtoupper($value->format('d-M-Y'));
        }

        $text = trim((string) $value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:[ T].*)?$/', $text, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return strtoupper(Carbon::createFromDate((int) $m[1], (int) $m[2], (int) $m[3])->format('d-M-Y'));
        }

        return $text;
    }
}
