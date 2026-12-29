<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/** A day the factory worked instead of its usual off day (a duty Friday). Missing-data alerts ask for its data even without a Line Plan. */
class ProductionDutyDay extends Model
{
    protected $fillable = ['duty_date', 'reason', 'created_by'];

    protected $casts = ['duty_date' => 'date'];

    /** Duty days between two dates as a list of 'Y-m-d'. */
    public static function between(string $from, string $to): Collection
    {
        return static::whereDate('duty_date', '>=', $from)->whereDate('duty_date', '<=', $to)
            ->pluck('duty_date')->map(fn ($d) => Carbon::parse($d)->toDateString());
    }
}
