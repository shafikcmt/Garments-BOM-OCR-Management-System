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
        return $this->from_line === $this->to_line ? 'Line '.$this->from_line : "Lines {$this->from_line}–{$this->to_line}";
    }
}
