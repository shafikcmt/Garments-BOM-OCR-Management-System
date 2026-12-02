<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/**
 * Reading what people paste from Excel: tab-separated rows, dates and numbers in the
 * shapes Excel puts on the clipboard.
 */
final class SheetPaste
{
    /** @return array<int, array<int, string>> rows of cells; blank lines dropped */
    public static function rows(string $text): array
    {
        $rows = [];
        foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
            if (trim($line) === '') {
                continue;
            }
            $rows[] = array_map(fn ($cell) => trim($cell, " \t\"") , explode("\t", $line));
        }

        return $rows;
    }

    /** A number from "1,234.50", "$ 1,234", "55%" or "=55/100"; null when blank / not a number. */
    public static function number(?string $value): ?float
    {
        $value = trim((string) $value);
        if ($value === '' || $value === '-') {
            return null;
        }
        if (preg_match('/^=?\s*(-?[\d.]+)\s*\/\s*(-?[\d.]+)$/', $value, $m) && (float) $m[2] != 0.0) {
            return (float) $m[1] / (float) $m[2];
        }
        $clean = preg_replace('/[^0-9.\-]/', '', $value);

        return ($clean === '' || ! is_numeric($clean)) ? null : (float) $clean;
    }

    /** A date from ISO, "06-Apr-2026", "6/4/2026" (day first) or an Excel serial; null when blank / unreadable. */
    public static function date(?string $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{5}$/', $value)) { // Excel serial date
            return Carbon::create(1899, 12, 30)->addDays((int) $value)->toDateString();
        }
        foreach (['Y-m-d', 'Y-m-d H:i:s', 'd-M-Y', 'd-M-y', 'd/m/Y', 'd-m-Y', 'd M Y', 'jS M-Y', 'j-M-Y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $value);
                if ($parsed && $parsed->format($format) !== '' ) {
                    return $parsed->toDateString();
                }
            } catch (\Throwable $e) {
                // try the next shape
            }
        }

        return null;
    }
}
