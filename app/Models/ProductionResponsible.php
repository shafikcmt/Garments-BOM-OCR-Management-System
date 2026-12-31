<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** The PM and the Head who answer for a range of sewing lines. Shown in the production report. */
class ProductionResponsible extends Model
{
    /** Two rows of four cards still fit on the first page of the PDF. */
    public const MAX_ROWS = 8;

    protected $fillable = ['from_line', 'to_line', 'pm_name', 'head_name'];

    protected $casts = ['from_line' => 'integer', 'to_line' => 'integer'];

    /** The Head cards stand in one row in the PDF. */
    public const MAX_HEADS = 4;

    /** @return Collection<int, self> in line order */
    public static function ordered(): Collection
    {
        return self::orderBy('from_line')->get();
    }

    public function covers(int $line): bool
    {
        return $line >= $this->from_line && $line <= $this->to_line;
    }

    public function range(): string
    {
        return self::rangeOf(collect([$this]));
    }

    /** One text for the lines of several rows; ranges that touch become one: 1–7 and 8–11 is "Lines 1–11". @param Collection<int, self> $rows */
    public static function rangeOf(Collection $rows): string
    {
        $spans = [];
        foreach ($rows->sortBy('from_line') as $r) {
            $last = array_key_last($spans);
            if ($last !== null && $r->from_line === $spans[$last][1] + 1) {
                $spans[$last][1] = $r->to_line;
            } else {
                $spans[] = [$r->from_line, $r->to_line];
            }
        }

        return (count($spans) === 1 && $spans[0][0] === $spans[0][1] ? 'Line ' : 'Lines ').implode(', ', array_map(fn ($s) => $s[0] === $s[1] ? $s[0] : $s[0].'–'.$s[1], $spans));
    }

    /** The rows of each Head who is named, in line order. "Liton" and "liton " are one person. @param Collection<int, self> $rows @return Collection<int, Collection<int, self>> */
    public static function byHead(Collection $rows): Collection
    {
        return $rows->filter(fn ($r) => trim((string) $r->head_name) !== '')->groupBy(fn ($r) => mb_strtolower(trim($r->head_name)))->values();
    }
}
