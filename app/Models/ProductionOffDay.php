<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A day the factory did not work. Missing-data alerts skip it; production numbers are not changed. */
class ProductionOffDay extends Model
{
    protected $fillable = ['off_date', 'reason', 'created_by'];

    protected $casts = ['off_date' => 'date'];

    /** Off days between two dates as 'Y-m-d' => true, for quick lookups. */
    public static function between(string $from, string $to): Collection
    {
        return static::whereDate('off_date', '>=', $from)->whereDate('off_date', '<=', $to)
            ->pluck('off_date')->mapWithKeys(fn ($d) => [\Carbon\Carbon::parse($d)->toDateString() => true]);
    }
}
