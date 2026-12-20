<?php

namespace App\Support;

/**
 * Which sewing lines stand on which floor. This is how the factory report groups them
 * (Lines 1-6 on the 8th floor, 7-17 on the 9th, 18-24 on the 6th). Change the ranges here
 * if the floors are ever re-arranged.
 */
final class ProductionFloors
{
    public const MAP = [
        '8th' => ['label' => '8th Floor', 'from' => 1, 'to' => 6],
        '9th' => ['label' => '9th Floor', 'from' => 7, 'to' => 17],
        '6th' => ['label' => '6th Floor', 'from' => 18, 'to' => 24],
    ];

    /** @return array<string, string> key => label, for filters */
    public static function options(): array
    {
        return array_map(fn ($f) => $f['label'], self::MAP);
    }

    /** Line numbers of one floor, or null for "all floors" (also for an unknown key). @return list<int>|null */
    public static function lines(?string $key): ?array
    {
        $f = self::MAP[$key ?? ''] ?? null;

        return $f ? range($f['from'], $f['to']) : null;
    }

    public static function of(int $line): ?string
    {
        foreach (self::MAP as $key => $f) {
            if ($line >= $f['from'] && $line <= $f['to']) {
                return $key;
            }
        }

        return null;
    }

    public static function label(?string $key): string
    {
        return self::MAP[$key ?? '']['label'] ?? 'All floors';
    }

    public static function range(string $key): string
    {
        $f = self::MAP[$key];

        return "Lines {$f['from']}–{$f['to']}";
    }
}
